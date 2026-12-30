<?php
/**
 * CIG RESTAURANT - Sistema de Gestión Integral
 * Copyright (c) 2026-Emmanuel Caballero De La Rosa. Todos los derechos reservados.
 * Ubicación: Tijuana, Baja California, México.
 * Contacto: caballeroemanuel966@gmail.com | emmanuel@emmanuel-mx.com
 * ADVERTENCIA LEGAL DE PROPIEDAD EXCLUSIVA: El uso de la denominación "CIG" o cualquier
 * mención a esta organización no figura en una cesión directa de derechos. Emmanuel
 * Caballero De La Rosa es el único y absoluto propietario de todos los derechos de autor,
 * propiedad intelectual y activos derivados de este sistema. Cualquier transferencia solo
 * es posible mediante procesos legales aplicables. El uso, copia, modificación o
 * distribución no autorizada está estrictamente prohibida.
 * @version 0.1.0
 * @creation date 2026-12-30
 * @latest edition 2026-12-31
 */

declare(strict_types=1);

namespace Cig\Modules\Ventas;

use Cig\Core\Config;
use Cig\Core\ConflictException;
use Cig\Core\Database\DatabaseInterface;
use Cig\Core\Money;
use Cig\Core\NotFoundException;
use Cig\Core\ValidationException;
use Cig\Modules\Caja\CajaRepository;
use Cig\Modules\Catalogo\CatalogoRepository;
use Cig\Modules\Clientes\ClientesService;
use Cig\Modules\Inventario\InventarioService;
use Cig\Modules\Mesas\MesasRepository;
use Cig\Modules\Pedidos\PedidosService;
use Cig\Modules\Promociones\PromocionesService;
use Cig\Security\AuditLogger;
use function Cig\Core\new_id;
use function Cig\Core\now_utc;

/**
 * LA TRANSACCION MAESTRA del sistema: la venta POS.
 *
 * Reglas heredadas del sistema anterior (work/old-system sales.service.ts)
 * y vinculantes aqui:
 * - La venta exige sesion de caja abierta; de ella se toma el tipo de cambio
 *   con el que se convierte cada pago a la divisa base de la venta.
 * - Folio numero_venta con candado asesor DENTRO de la transaccion (jamas
 *   duplicado entre cajeros concurrentes).
 * - Cada pago declara SU divisa y se convierte a la divisa base de la venta
 *   (MXN->USD divide, USD->MXN multiplica); la suma de los pagos convertidos
 *   debe ser EXACTAMENTE el monto_total (comparacion Money a centavos).
 * - monto_recibido >= monto por pago; cambio = recibido - monto solo en
 *   EFECTIVO; TARJETA/TRANSFERENCIA cobran exacto y cambio 0.
 * - Maximo 3 pagos por venta.
 * - Precios congelados al momento del cobro: precioUnitario del catalogo.
 * - Inventario: registrarSalida corre DENTRO de la transaccion (rollback
 *   automatico si no hay stock); anular restaura por referencia.
 * - La propina SIEMPRE se suma DESPUES del IVA y se registra en propinas
 *   (tabla del dominio Turnos; sin contrato en la seccion 7, el registro
 *   transaccional vive aqui por decision de diseno documentada).
 * - Monto_subtotal se persiste NETO de descuento (monto_subtotal =
 *   bruto de items - descuento), coherente con el desglose fiscal donde
 *   monto_descuento conserva el monto descontado.
 *
 * Todo calculo monetario usa Cig\Core\Money (BCMath); los enteros de
 * cantidad y folios son int nativos (no son montos).
 */
final class VentasService
{
    private const METODOS_PAGO = ['EFECTIVO', 'TARJETA', 'TRANSFERENCIA'];
    private const MONEDAS = ['MXN', 'USD'];
    private const MAX_PAGOS = 3;

    public function __construct(
        private readonly DatabaseInterface $db,
        private readonly VentasRepository $ventas,
        private readonly CajaRepository $caja,
        private readonly CatalogoRepository $catalogo,
        private readonly InventarioService $inventario,
        private readonly PromocionesService $promociones,
        private readonly ClientesService $clientes,
        private readonly MesasRepository $mesas,
        private readonly PedidosService $pedidos,
        private readonly Config $config,
        private readonly AuditLogger $audit
    ) {
    }

    /**
     * Registro transaccional de una venta (POST /api/ventas, cuerpo de la
     * seccion 12 de DEVELOPMENT.md). Los campos escalares ya pasaron el
     * Validator del controller; aqui viven las reglas de negocio.
     *
     * @param array<string, mixed> $datos
     * @return array<string, mixed> contrato de respuesta 201 (seccion 12)
     */
    public function registrar(array $datos, string $usuarioId): array
    {
        // 1) Sesion de caja activa: la venta se vincula a ella y de ella se
        //    toma el tipo de cambio del dia.
        $sesion = $this->caja->sesionActiva();
        if ($sesion === null) {
            throw new ConflictException('Debe abrir caja antes de registrar ventas.');
        }

        // 2) Reglas basicas (defensa en profundidad ademas del controller).
        $itemsEntrada = $datos['items'] ?? [];
        if (!is_array($itemsEntrada) || $itemsEntrada === []) {
            throw new ValidationException('La venta no contiene productos.', [
                'items' => ['La venta debe incluir al menos un producto.'],
            ]);
        }
        $pagosEntrada = $datos['pagos'] ?? [];
        if (!is_array($pagosEntrada) || $pagosEntrada === []) {
            throw new ValidationException('La venta no incluye pagos.', [
                'pagos' => ['La venta debe incluir al menos un pago.'],
            ]);
        }
        if (count($pagosEntrada) > self::MAX_PAGOS) {
            throw new ValidationException('Máximo 3 pagos por venta.', [
                'pagos' => ['Máximo 3 pagos por venta.'],
            ]);
        }
        $moneda = strtoupper(trim((string) ($datos['moneda'] ?? '')));
        if (!in_array($moneda, self::MONEDAS, true)) {
            throw new ValidationException('Moneda de venta inválida.', [
                'moneda' => ['La moneda de la venta debe ser MXN o USD.'],
            ]);
        }
        $propina = $this->montoOpcional($datos['propina'] ?? null);
        if ($propina->isNegative()) {
            throw new ValidationException('La propina no puede ser negativa.', [
                'propina' => ['La propina no puede ser negativa.'],
            ]);
        }

        // 3) Resolucion de items contra el catalogo: producto activo, variante,
        //    grupos de modificadores (obligatorios y max_seleccion) y precio
        //    congelado. Los duplicados de modificador se cobran una sola vez.
        //    Los precios del catalogo son MXN; si la venta se cobra en USD el
        //    subtotal se convierte con el tipo de cambio de la caja (regla del
        //    sistema anterior: totalMXN / tipoCambio).
        $tipoCambio = Money::fromString((string) $sesion['tipo_cambio_dia']);
        $itemsResueltos = [];
        $subtotalBruto = Money::zero();
        foreach (array_values($itemsEntrada) as $indice => $itemEntrada) {
            $itemEntrada = is_array($itemEntrada) ? $itemEntrada : [];
            $resuelto = $this->resolverItem($itemEntrada, $indice);
            $itemsResueltos[] = $resuelto;
            $subtotalBruto = $subtotalBruto->add($resuelto['subtotal']);
        }
        if ($moneda === 'USD') {
            if (!$tipoCambio->isPositive()) {
                throw new ConflictException('El tipo de cambio de la sesión de caja no es válido.');
            }
            $subtotalBruto = $subtotalBruto->divide($tipoCambio->amount());
        }

        // 4) Descuentos: promocion (via PromocionesService) y/o manual.
        [$montoDescuento, $descuentoPromocion, $descuentoManual] = $this->resolverDescuentos(
            $datos,
            $itemsResueltos,
            $subtotalBruto,
            $moneda,
            $tipoCambio
        );

        // 5) IVA: config app.iva.tasa + app.iva.incluido_en_precio.
        $tasa = (string) $this->config->get('app.iva.tasa', '16.00');
        $incluido = (bool) $this->config->get('app.iva.incluido_en_precio', true);
        $montoSubtotal = $subtotalBruto->subtract($montoDescuento);
        if ($incluido) {
            // IVA contenido en el precio: base * tasa / (100 + tasa).
            $montoIva = $montoSubtotal->multiply($tasa)->divide(bcadd('100', $tasa, 2));
            $montoTotal = $montoSubtotal;
        } else {
            // Precio neto: IVA agregado al total.
            $montoIva = $montoSubtotal->percentage($tasa);
            $montoTotal = $montoSubtotal->add($montoIva);
        }

        // 6) Propina SIEMPRE despues del IVA.
        if ($propina->isPositive()) {
            $montoTotal = $montoTotal->add($propina);
        }

        // 7+8) Pagos: validacion y conversion a la divisa base con el tipo de
        //      cambio de la caja. La salida de inventario (paso 7 de la regla)
        //      corre DENTRO de la transaccion del paso 9.
        $pagosResueltos = $this->resolverPagos($pagosEntrada, $moneda, $montoTotal, $tipoCambio);

        // 9) Persistencia transaccional: folio con candado, venta, items
        //    congelados, pagos, descuentos, inventario, propina, puntos,
        //    mesa y pedido espejo. Cualquier fallo revierte TODO.
        $clienteId = $this->idOpcional($datos['cliente_id'] ?? null);
        $mesaId = $this->idOpcional($datos['mesa_id'] ?? null);
        $crearPedido = filter_var($datos['crear_pedido'] ?? false, FILTER_VALIDATE_BOOL);

        $resultado = $this->db->transactional(function () use (
            $usuarioId, $itemsResueltos, $pagosResueltos, $descuentoPromocion,
            $descuentoManual, $montoDescuento, $montoSubtotal, $montoIva, $montoTotal, $moneda,
            $tipoCambio, $propina, $clienteId, $mesaId, $crearPedido, $subtotalBruto
        ): array {
            // Correccion TASK-PENTEST-001-30-12-2026: candado de caja + re-verificacion
            // DENTRO de la transaccion. Serializa la venta contra un cierre de caja
            // concurrente (que lee el resumen de efectivo y congela totales); sin
            // esto, una venta confirmada entre el resumen y el UPDATE del cierre
            // quedaria fisicamente en el cajon sin reflejarse en el esperado.
            $this->caja->tomarCandado();
            $sesionTx = $this->caja->sesionActiva();
            if ($sesionTx === null) {
                throw new ConflictException('Debe abrir caja antes de registrar ventas.');
            }
            $numeroVenta = $this->ventas->siguienteNumeroVenta();
            $ventaId = $this->ventas->insertarVenta([
                'numero_venta' => $numeroVenta,
                'usuario_id' => $usuarioId,
                'cierre_caja_id' => (string) $sesionTx['id'],
                'monto_subtotal' => $montoSubtotal->amount(),
                'monto_descuento' => $montoDescuento->amount(),
                'monto_iva' => $montoIva->amount(),
                'monto_total' => $montoTotal->amount(),
                'moneda' => $moneda,
                'tipo_cambio' => $moneda === 'USD' ? $tipoCambio->amount() : null,
                'estado' => 'COMPLETADA',
                'fecha_hora' => now_utc(),
                'mesa_id' => $mesaId,
                'cliente_id' => $clienteId,
            ]);

            $itemsParaPedido = [];
            foreach ($itemsResueltos as $item) {
                $itemId = $this->ventas->insertarItem([
                    'venta_id' => $ventaId,
                    'producto_id' => $item['producto_id'],
                    'variante_id' => $item['variante_id'],
                    'cantidad' => $item['cantidad'],
                    'precio_unitario_congelado' => $item['precio']->amount(),
                    'subtotal' => $item['subtotal']->amount(),
                    'notas' => $item['notas'],
                ]);
                $itemsParaPedido[] = [
                    'producto_id' => $item['producto_id'],
                    'cantidad' => $item['cantidad'],
                    'precio_unitario' => $item['precio']->amount(),
                    'subtotal' => $item['subtotal']->amount(),
                    'notas' => $item['notas'],
                ];
                foreach ($item['modificadores'] as $modificador) {
                    $this->ventas->insertarModificadorAplicado([
                        'item_venta_id' => $itemId,
                        'modificador_id_original' => $modificador['id'],
                        'nombre_modificador_copia' => $modificador['nombre'],
                        'precio_cobrado_copia' => Money::fromString($modificador['precio_adicional'])->amount(),
                    ]);
                }
            }

            foreach ($pagosResueltos as $pago) {
                $this->ventas->insertarPago([
                    'venta_id' => $ventaId,
                    'metodo' => $pago['metodo'],
                    'moneda' => $pago['moneda'],
                    'monto_pagado' => $pago['monto']->amount(),
                    'monto_recibido' => $pago['monto_recibido']->amount(),
                    'cambio' => $pago['cambio']->amount(),
                    'codigo_autorizacion' => $pago['codigo_autorizacion'],
                    'folio_operacion' => $pago['folio_operacion'],
                ]);
            }

            $porcentajeDescuento = $this->porcentajeSobre($montoDescuento, $subtotalBruto);
            if ($descuentoPromocion !== null) {
                $this->ventas->insertarDescuento([
                    'venta_id' => $ventaId,
                    'promocion_id' => $descuentoPromocion['promocion_id'],
                    'monto' => $descuentoPromocion['monto']->amount(),
                    'porcentaje' => $porcentajeDescuento,
                    'motivo' => $descuentoPromocion['etiqueta'],
                    'autorizado_por_id' => null,
                    'tipo' => 'PROMOCION',
                    'fecha' => now_utc(),
                ]);
            }
            if ($descuentoManual !== null) {
                $this->ventas->insertarDescuento([
                    'venta_id' => $ventaId,
                    'promocion_id' => null,
                    'monto' => $descuentoManual['monto']->amount(),
                    'porcentaje' => $this->porcentajeSobre($descuentoManual['monto'], $subtotalBruto),
                    'motivo' => $descuentoManual['motivo'],
                    'autorizado_por_id' => null,
                    'tipo' => 'MANUAL',
                    'fecha' => now_utc(),
                ]);
            }

            // Salida de inventario DENTRO de la transaccion: si no hay stock
            // lanza ConflictException y el rollback es automatico.
            $this->inventario->registrarSalida(
                array_map(
                    static fn (array $item): array => [
                        'producto_id' => $item['producto_id'],
                        'variante_id' => $item['variante_id'],
                        'cantidad' => $item['cantidad'],
                    ],
                    $itemsResueltos
                ),
                'VENTA',
                $ventaId,
                $usuarioId
            );

            // Propina de la venta: registro transaccional (dominio Turnos;
            // sin contrato en la seccion 7, documentado en la clase).
            if ($propina->isPositive()) {
                $this->db->execute(
                    'INSERT INTO propinas (id, venta_id, usuario_id, monto, moneda, origen, fecha)'
                    . ' VALUES (:id, :venta_id, :usuario_id, :monto, :moneda, :origen, :fecha)',
                    [
                        'id' => new_id(),
                        'venta_id' => $ventaId,
                        'usuario_id' => $usuarioId,
                        'monto' => $propina->amount(),
                        'moneda' => $moneda,
                        'origen' => 'VENTA',
                        'fecha' => now_utc(),
                    ]
                );
            }

            // Puntos de lealtad del cliente. El contrato de la seccion 7 es
            // void; si una evolucion futura devuelve los puntos ganados (int)
            // se reflejan en la respuesta (seccion 12) sin romper nada.
            $puntosGanados = null;
            if ($clienteId !== null) {
                $retorno = $this->clientes->acumularPuntos($clienteId, $montoTotal->amount(), $ventaId);
                $puntosGanados = is_int($retorno) ? $retorno : null;
            }

            // Cobro libera la mesa.
            if ($mesaId !== null) {
                $this->mesas->cambiarEstado($mesaId, 'DISPONIBLE');
            }

            // Pedido espejo (modalidad LOCAL, canal POS) para cocina/KDS.
            $pedidoId = null;
            if ($crearPedido) {
                $pedidoId = $this->pedidos->crearDesdeVenta([
                    'id' => $ventaId,
                    'numero_venta' => $numeroVenta,
                    'cliente_id' => $clienteId,
                    'items' => $itemsParaPedido,
                ], $usuarioId);
            }

            return [
                'venta_id' => $ventaId,
                'numero_venta' => $numeroVenta,
                'monto_subtotal' => $montoSubtotal->amount(),
                'monto_descuento' => $montoDescuento->amount(),
                'monto_iva' => $montoIva->amount(),
                'monto_total' => $montoTotal->amount(),
                'cambio' => $this->cambioTotal($pagosResueltos)->amount(),
                'puntos_ganados' => $puntosGanados,
                'pedido_id' => $pedidoId,
            ];
        });

        // 10) Auditoria (fuera de la transaccion: best-effort por contrato).
        $this->audit->log(
            'VENTA_REGISTRADA',
            'VENTA',
            (string) $resultado['venta_id'],
            null,
            [
                'numero_venta' => $resultado['numero_venta'],
                'monto_total' => $resultado['monto_total'],
                'moneda' => $moneda,
                'estado' => 'COMPLETADA',
            ],
            [
                'cierre_caja_id' => (string) $sesion['id'],
                'items' => count($itemsResueltos),
                'pagos' => count($pagosResueltos),
                'cliente_id' => $clienteId,
                'mesa_id' => $mesaId,
                'pedido_id' => $resultado['pedido_id'],
            ]
        );

        // La respuesta 201 omite claves nulas (puntos_ganados/pedido_id solo
        // cuando aplican), igual que el contrato de la seccion 12.
        return array_filter($resultado, static fn (mixed $valor): bool => $valor !== null);
    }

    /**
     * Anulacion de venta (solo ADMIN/GERENTE via ruta propia): la venta pasa
     * a ANULADA (nunca se borra), se restaura el inventario por referencia y
     * se devuelven los puntos del cliente. La propina queda registrada pero
     * los reportes la excluyen por JOIN a ventas.estado (el esquema no tiene
     * estado en propinas). Ventas de una caja ya cerrada NO se anulan
     * (romperian la conciliacion persistida).
     */
    public function anular(string $ventaId, string $motivo, string $usuarioId): void
    {
        $venta = $this->ventas->find($ventaId);
        if ($venta === null) {
            throw new NotFoundException('La venta indicada no existe.');
        }
        if ((string) $venta['estado'] === 'ANULADA') {
            throw new ConflictException('La venta ya está anulada.');
        }
        $cierre = $venta['cierre_caja_id'] !== null ? $this->caja->find((string) $venta['cierre_caja_id']) : null;
        if ($cierre !== null && $cierre['fecha_cierre'] !== null) {
            throw new ConflictException('No se puede anular una venta de una caja ya cerrada.');
        }

        $estadoAnterior = ['estado' => (string) $venta['estado']];
        $this->db->transactional(function () use ($venta, $ventaId, $motivo, $usuarioId): void {
            // Correccion TASK-PENTEST-001-30-12-2026: el chequeo de arriba vive
            // fuera de la transaccion (ventana TOCTOU). DENTRO, con el candado de
            // caja tomado, se re-verifica que la sesion de la venta siga abierta.
            $this->caja->tomarCandado();
            $cierreTx = $venta['cierre_caja_id'] !== null ? $this->caja->find((string) $venta['cierre_caja_id']) : null;
            if ($cierreTx !== null && $cierreTx['fecha_cierre'] !== null) {
                throw new ConflictException('No se puede anular una venta de una caja ya cerrada.');
            }
            $this->ventas->update($ventaId, ['estado' => 'ANULADA']);
            $this->inventario->restaurarPorReferencia('VENTA', $ventaId, $usuarioId);
            if ($venta['cliente_id'] !== null && (string) $venta['cliente_id'] !== '') {
                $this->clientes->deshacerPuntos($ventaId, $usuarioId);
            }
        });

        $this->audit->log(
            'VENTA_ANULADA',
            'VENTA',
            $ventaId,
            $estadoAnterior,
            ['estado' => 'ANULADA'],
            ['motivo' => $motivo, 'usuario_id' => $usuarioId]
        );
    }

    /**
     * Listado de ventas con filtros y paginacion.
     *
     * @param array<string, mixed> $filtros
     * @return array{rows: array<int, array<string, mixed>>, total: int, pagina: int, por_pagina: int}
     */
    public function listado(array $filtros, int $pagina = 1, ?int $porPagina = null): array
    {
        return $this->ventas->listado($filtros, $pagina, $porPagina ?? (int) $this->config->get('app.por_pagina', 20));
    }

    /** Detalle completo de la venta (desglose para la vista). */
    public function detalle(string $ventaId): array
    {
        $venta = $this->ventas->porId($ventaId);
        if ($venta === null) {
            throw new NotFoundException('La venta indicada no existe.');
        }
        return $venta;
    }

    // =========================================================================
    // Privados: resolucion de items, descuentos y pagos
    // =========================================================================

    /**
     * Resuelve un item de venta contra el catalogo y valida sus grupos.
     *
     * @param array<string, mixed> $itemEntrada
     * @param int $indice posicion en items (para claves de error anidadas)
     * @return array<string, mixed> item resuelto con Money y modificadores
     */
    private function resolverItem(array $itemEntrada, int $indice): array
    {
        $productoId = trim((string) ($itemEntrada['producto_id'] ?? ''));
        if ($productoId === '') {
            throw new ValidationException('Falta el producto del item.', [
                'items.' . $indice . '.producto_id' => ['El campo producto_id es obligatorio.'],
            ]);
        }
        try {
            $producto = $this->catalogo->findActivo($productoId);
        } catch (NotFoundException) {
            throw new NotFoundException(sprintf('El producto "%s" no existe o está inactivo.', $productoId));
        }

        $varianteId = $this->idOpcional($itemEntrada['variante_id'] ?? null);
        if ($varianteId !== null) {
            // NotFoundException (404) si la variante no pertenece al producto.
            $this->catalogo->findVarianteActiva($productoId, $varianteId);
        }

        $grupos = $this->catalogo->gruposConModificadores($productoId);

        // Un modificador repetido se cobra una sola vez (dedupe preservando orden).
        $seleccionados = [];
        $entradas = $itemEntrada['modificador_ids'] ?? [];
        if (!is_array($entradas)) {
            $entradas = [];
        }
        foreach ($entradas as $modificadorId) {
            $modificadorId = trim((string) $modificadorId);
            if ($modificadorId !== '' && !in_array($modificadorId, $seleccionados, true)) {
                $seleccionados[] = $modificadorId;
            }
        }

        // Mapa modificador => (grupo, modificador) para validar pertenencia.
        $porGrupo = [];
        $validos = [];
        foreach ($grupos as $grupo) {
            $grupoId = (string) ($grupo['id'] ?? '');
            foreach (($grupo['modificadores'] ?? []) as $modificador) {
                $validos[(string) $modificador['id']] = $grupo;
                if (in_array((string) $modificador['id'], $seleccionados, true)) {
                    $porGrupo[$grupoId][] = (string) $modificador['id'];
                }
            }
        }
        foreach ($seleccionados as $modificadorId) {
            if (!array_key_exists($modificadorId, $validos)) {
                throw new ValidationException(
                    sprintf('El modificador "%s" no pertenece a ninguno de los grupos del producto.', $modificadorId),
                    ['items.' . $indice . '.modificador_ids' => [sprintf(
                        'El modificador "%s" no pertenece a ninguno de los grupos del producto "%s".',
                        $modificadorId,
                        (string) ($producto['nombre'] ?? $productoId)
                    )]]
                );
            }
        }
        foreach ($grupos as $grupo) {
            $nombreGrupo = (string) ($grupo['nombre'] ?? '');
            $seleccionGrupo = $porGrupo[(string) ($grupo['id'] ?? '')] ?? [];
            if (!empty($grupo['es_obligatorio']) && $seleccionGrupo === []) {
                throw new ValidationException(
                    sprintf('El grupo %s es obligatorio.', $nombreGrupo),
                    ['items.' . $indice . '.modificador_ids' => [sprintf('El grupo %s es obligatorio.', $nombreGrupo)]]
                );
            }
            $maxSeleccion = (int) ($grupo['max_seleccion'] ?? 0);
            if ($seleccionGrupo !== [] && $maxSeleccion > 0 && count($seleccionGrupo) > $maxSeleccion) {
                throw new ValidationException(
                    sprintf('El grupo %s admite como máximo %d modificadores.', $nombreGrupo, $maxSeleccion),
                    ['items.' . $indice . '.modificador_ids' => [sprintf(
                        'El grupo %s admite como máximo %d modificadores.',
                        $nombreGrupo,
                        $maxSeleccion
                    )]]
                );
            }
        }

        $cantidad = (int) ($itemEntrada['cantidad'] ?? 0);
        if ($cantidad < 1) {
            throw new ValidationException('Cantidad de item inválida.', [
                'items.' . $indice . '.cantidad' => ['La cantidad debe ser un entero mayor o igual a 1.'],
            ]);
        }

        // Precio congelado: base + variante + modificadores (Money-string).
        $precio = Money::fromString($this->catalogo->precioUnitario($productoId, $varianteId, $seleccionados));
        $modificadores = [];
        foreach ($seleccionados as $modificadorId) {
            foreach ($grupos as $grupo) {
                foreach (($grupo['modificadores'] ?? []) as $modificador) {
                    if ((string) $modificador['id'] === $modificadorId) {
                        $modificadores[] = [
                            'id' => (string) $modificador['id'],
                            'nombre' => (string) $modificador['nombre'],
                            'precio_adicional' => (string) $modificador['precio_adicional'],
                        ];
                    }
                }
            }
        }

        $notas = $itemEntrada['notas'] ?? null;
        return [
            'producto_id' => $productoId,
            'variante_id' => $varianteId,
            'cantidad' => $cantidad,
            'precio' => $precio,
            'subtotal' => $precio->multiply((string) $cantidad),
            'modificadores' => $modificadores,
            'notas' => is_string($notas) && trim($notas) !== '' ? trim($notas) : null,
        ];
    }

    /**
     * Resuelve promocion y descuento manual. $subtotalBruto llega YA en la
     * divisa de la venta; el monto de la promocion (calculado por
     * PromocionesService sobre precios MXN del catalogo) se convierte a la
     * divisa de la venta cuando esta es USD. El descuento manual se recibe
     * directamente en la divisa de la venta.
     *
     * @param array<string, mixed> $datos
     * @param array<int, array<string, mixed>> $itemsResueltos
     * @return array{0: Money, 1: array<string, mixed>|null, 2: array<string, mixed>|null}
     */
    private function resolverDescuentos(
        array $datos,
        array $itemsResueltos,
        Money $subtotalBruto,
        string $moneda,
        Money $tipoCambio
    ): array {
        $montoDescuento = Money::zero();
        $descuentoPromocion = null;
        $descuentoManual = null;

        $promocionId = $this->idOpcional($datos['promocion_id'] ?? null);
        if ($promocionId !== null) {
            // Contrato de PromocionesService: items con producto_id, cantidad
            // y precio_unitario congelado (Money-string, MXN), variante opcional.
            $itemsPromocion = array_map(
                static fn (array $item): array => [
                    'producto_id' => $item['producto_id'],
                    'variante_id' => $item['variante_id'],
                    'cantidad' => $item['cantidad'],
                    'precio_unitario' => $item['precio']->amount(),
                ],
                $itemsResueltos
            );
            $promocion = null;
            foreach ($this->promociones->aplicables($itemsPromocion) as $candidata) {
                if (is_array($candidata) && (string) ($candidata['id'] ?? '') === $promocionId) {
                    $promocion = $candidata;
                    break;
                }
            }
            $calculo = null;
            if ($promocion !== null) {
                $calculo = $this->promociones->calcularDescuento($itemsPromocion, $promocion);
            }
            // Politica cerrada: si la promocion no aplica a estos productos la
            // venta NO se registra con descuento silencioso; el cajero debe
            // confirmar el ticket real (vista previa del POS) o quitarla.
            if ($calculo === null) {
                throw new ValidationException('La promoción no es aplicable a estos productos.', [
                    'promocion_id' => ['La promoción no es aplicable a estos productos.'],
                ]);
            }
            $monto = Money::fromString((string) ($calculo['monto'] ?? '0.00'));
            if ($moneda === 'USD') {
                $monto = $monto->divide($tipoCambio->amount());
            }
            if ($monto->isPositive()) {
                $descuentoPromocion = [
                    'promocion_id' => $promocionId,
                    'monto' => $monto,
                    'etiqueta' => (string) ($calculo['etiqueta'] ?? $this->promociones->etiqueta($promocion)),
                ];
                $montoDescuento = $montoDescuento->add($monto);
            }
        }

        $descuentoEntrada = $datos['descuento'] ?? null;
        if (is_array($descuentoEntrada) && $descuentoEntrada !== []) {
            $montoManual = $this->montoOpcional($descuentoEntrada['monto'] ?? null);
            $motivo = trim((string) ($descuentoEntrada['motivo'] ?? ''));
            if ($montoManual->isNegative()) {
                throw new ValidationException('El descuento manual no puede ser negativo.', [
                    'descuento.monto' => ['El descuento manual no puede ser negativo.'],
                ]);
            }
            if (!$montoManual->isZero() && $motivo === '') {
                throw new ValidationException('El motivo del descuento es obligatorio.', [
                    'descuento.motivo' => ['El motivo del descuento es obligatorio.'],
                ]);
            }
            if ($montoManual->isPositive()) {
                $descuentoManual = ['monto' => $montoManual, 'motivo' => $motivo];
                $montoDescuento = $montoDescuento->add($montoManual);
            }
        }

        if ($montoDescuento->isGreaterThanOrEqual($subtotalBruto) && $subtotalBruto->isPositive()) {
            throw new ValidationException('El descuento no puede exceder el subtotal de la venta.', [
                'descuento.monto' => ['El descuento no puede exceder el subtotal de la venta.'],
            ]);
        }

        return [$montoDescuento, $descuentoPromocion, $descuentoManual];
    }

    /**
     * Valida y normaliza los pagos: metodo, divisa, monto > 0, datos de
     * autorizacion (TARJETA/TRANSFERENCIA), recibido >= monto, cambio solo
     * en EFECTIVO y conversion a la divisa base de la venta con el tipo de
     * cambio de la caja. La suma convertida debe ser EXACTA al total.
     *
     * @param array<int, mixed> $pagosEntrada
     * @return array<int, array<string, mixed>>
     */
    private function resolverPagos(array $pagosEntrada, string $moneda, Money $montoTotal, Money $tipoCambio): array
    {
        $requiereConversion = false;
        foreach ($pagosEntrada as $pago) {
            $monedaPago = strtoupper(trim((string) ((is_array($pago) ? $pago['moneda'] : '') ?? '')));
            if ($monedaPago !== '' && $monedaPago !== $moneda) {
                $requiereConversion = true;
                break;
            }
        }
        if ($requiereConversion && !$tipoCambio->isPositive()) {
            throw new ConflictException('El tipo de cambio de la sesión de caja no es válido.');
        }

        $pagos = [];
        $suma = Money::zero();
        foreach (array_values($pagosEntrada) as $indice => $pagoEntrada) {
            $pagoEntrada = is_array($pagoEntrada) ? $pagoEntrada : [];
            $metodo = strtoupper(trim((string) ($pagoEntrada['metodo'] ?? '')));
            if (!in_array($metodo, self::METODOS_PAGO, true)) {
                throw new ValidationException('Método de pago inválido.', [
                    'pagos.' . $indice . '.metodo' => ['El método de pago debe ser EFECTIVO, TARJETA o TRANSFERENCIA.'],
                ]);
            }
            $monedaPago = strtoupper(trim((string) ($pagoEntrada['moneda'] ?? '')));
            if (!in_array($monedaPago, self::MONEDAS, true)) {
                throw new ValidationException('Moneda de pago inválida.', [
                    'pagos.' . $indice . '.moneda' => ['La moneda del pago debe ser MXN o USD.'],
                ]);
            }
            $monto = $this->montoOpcional($pagoEntrada['monto'] ?? null);
            if (!$monto->isPositive()) {
                throw new ValidationException('Cada pago debe ser mayor a cero.', [
                    'pagos.' . $indice . '.monto' => ['Cada pago debe ser mayor a cero.'],
                ]);
            }

            $codigoAutorizacion = null;
            $folioOperacion = null;
            if ($metodo === 'TARJETA') {
                $codigoAutorizacion = trim((string) ($pagoEntrada['codigo_autorizacion'] ?? ''));
                if ($codigoAutorizacion === '') {
                    throw new ValidationException('Los pagos con TARJETA requieren el código de autorización.', [
                        'pagos.' . $indice . '.codigo_autorizacion' => ['Los pagos con TARJETA requieren el código de autorización.'],
                    ]);
                }
            } elseif ($metodo === 'TRANSFERENCIA') {
                $folioOperacion = trim((string) ($pagoEntrada['folio_operacion'] ?? ''));
                if ($folioOperacion === '') {
                    throw new ValidationException('Los pagos por TRANSFERENCIA requieren el folio de operación.', [
                        'pagos.' . $indice . '.folio_operacion' => ['Los pagos por TRANSFERENCIA requieren el folio de operación.'],
                    ]);
                }
            }

            // Recibido ausente = cobro exacto (regla del sistema anterior).
            $montoRecibido = $this->montoOpcional($pagoEntrada['monto_recibido'] ?? null, $monto);
            if ($metodo === 'EFECTIVO') {
                if ($montoRecibido->isLessThan($monto)) {
                    throw new ValidationException('El monto recibido no puede ser menor al monto a cobrar.', [
                        'pagos.' . $indice . '.monto_recibido' => [sprintf(
                            'El monto recibido (%s %s) no puede ser menor al monto a cobrar (%s %s).',
                            $montoRecibido->amount(),
                            $monedaPago,
                            $monto->amount(),
                            $monedaPago
                        )],
                    ]);
                }
                $cambio = $montoRecibido->subtract($monto);
            } else {
                // Electronicos: cargo exacto, cambio 0.
                if (!$montoRecibido->equals($monto)) {
                    throw new ValidationException('Los pagos electrónicos deben cobrar el monto exacto.', [
                        'pagos.' . $indice . '.monto_recibido' => [sprintf(
                            'El monto recibido (%s %s) debe ser igual al monto a cobrar (%s %s).',
                            $montoRecibido->amount(),
                            $monedaPago,
                            $monto->amount(),
                            $monedaPago
                        )],
                    ]);
                }
                $cambio = Money::zero();
            }

            // Conversion a la divisa base de la venta con el tipo de cambio
            // del cierre activo: USD->MXN multiplica, MXN->USD divide.
            $montoEnBase = $monto;
            if ($monedaPago !== $moneda) {
                $montoEnBase = ($monedaPago === 'MXN' && $moneda === 'USD')
                    ? $monto->divide($tipoCambio->amount())
                    : $monto->multiply($tipoCambio->amount());
            }
            $suma = $suma->add($montoEnBase);

            $pagos[] = [
                'metodo' => $metodo,
                'moneda' => $monedaPago,
                'monto' => $monto,
                'monto_recibido' => $montoRecibido,
                'monto_en_base' => $montoEnBase,
                'cambio' => $cambio,
                'codigo_autorizacion' => $codigoAutorizacion,
                'folio_operacion' => $folioOperacion,
            ];
        }

        if (!$suma->equals($montoTotal)) {
            throw new ValidationException(
                sprintf('La suma de los pagos (%s) no cubre exactamente el total (%s).', $suma->amount(), $montoTotal->amount()),
                ['pagos' => [sprintf(
                    'La suma de los pagos (%s) no cubre exactamente el total (%s).',
                    $suma->amount(),
                    $montoTotal->amount()
                )]]
            );
        }

        return $pagos;
    }

    /** Suma Money de los cambios de los pagos en efectivo. */
    private function cambioTotal(array $pagos): Money
    {
        $cambio = Money::zero();
        foreach ($pagos as $pago) {
            if ($pago['metodo'] === 'EFECTIVO') {
                $cambio = $cambio->add($pago['cambio']);
            }
        }
        return $cambio;
    }

    /** Monto Money opcional con respaldo (ausente/null = exacto/0). */
    private function montoOpcional(mixed $valor, ?Money $respaldo = null): Money
    {
        if ($valor === null || $valor === '' || (is_string($valor) && trim($valor) === '')) {
            return $respaldo ?? Money::zero();
        }
        return Money::fromString((string) $valor);
    }

    /** Id opcional: null cuando viene vacio o ausente. */
    private function idOpcional(mixed $valor): ?string
    {
        if ($valor === null || $valor === '' || (is_string($valor) && trim($valor) === '')) {
            return null;
        }
        return trim((string) $valor);
    }

    /** Porcentaje que representa $monto sobre $base (2 decimales, Money). */
    private function porcentajeSobre(Money $monto, Money $base): ?string
    {
        if ($base->isZero() || $monto->isZero()) {
            return null;
        }
        return $monto->multiply('100')->divide($base->amount())->amount();
    }
}
