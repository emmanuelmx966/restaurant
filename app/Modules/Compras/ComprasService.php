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
 * @latest edition 2026-12-30
 */

declare(strict_types=1);

namespace Cig\Modules\Compras;

use Cig\Modules\Proveedores\ProveedoresRepository;
use Cig\Core\Config;
use Cig\Core\ConflictException;
use Cig\Core\Database\DatabaseInterface;
use Cig\Core\Money;
use Cig\Core\NotFoundException;
use Cig\Core\ValidationException;
use Cig\Security\AuditLogger;
use DateTimeImmutable;
use InvalidArgumentException;
use Throwable;
use function Cig\Core\new_id;
use function Cig\Core\now_utc;

/**
 * Servicio del modulo Compras: ordenes de compra, recepcion de mercancia y
 * cuentas por pagar (migracion 010_compras.sql).
 *
 * REGLA DE ORO: la actualizacion de inventario solo ocurre mediante
 * recepciones autorizadas. El UNICO camino de entrada de stock por compras
 * es recibir(); crearOrden no toca inventario y cancelar() jamas revierte lo
 * ya recibido (una orden parcialmente recibida se cancela solo en su
 * remanente).
 *
 * Toda operacion monetaria usa Cig\Core\Money (BCMath). La aritmetica nativa
 * queda restringida a contadores enteros (cantidades, folios).
 *
 * Dependencias de modulos vecinos (seccion 7 de DEVELOPMENT.md), declaradas
 * por constructor sin tipo estatico para permitir DOUBLES con la misma firma
 * en las pruebas mientras los modulos se desarrollan en paralelo:
 * - Cig\Modules\Catalogo\CatalogoRepository: findActivo(productoId): array
 *   (producto + categoria; lanza NotFoundException).
 * - Cig\Modules\Inventario\InventarioService: registrarEntrada(items,
 *   refTipo, refId, usuarioId, almacenId = null): void, DENTRO de la
 *   transaccion del invocador.
 * - Cig\Modules\Caja\CajaRepository: sesionActiva(): ?array e
 *   insertaGasto(descripcion, monto, moneda, usuarioId): string (id del gasto).
 */
final class ComprasService
{
    /** Candado asesor del folio numero_orden (espacio propio del modulo). */
    private const LOCK_NUMERO_ORDEN = 910020;

    /** Dias de credito estandar de las cuentas generadas por recepcion completa. */
    private const DIAS_VENCIMIENTO_CUENTA = 30;

    public function __construct(
        private readonly DatabaseInterface $db,
        private readonly ComprasRepository $ordenes,
        private readonly ProveedoresRepository $proveedores,
        private $catalogo,
        private $inventario,
        private $caja,
        private readonly AuditLogger $auditor,
        private readonly Config $config
    ) {
    }

    // ------------------------------------------------------------------
    // Ordenes de compra
    // ------------------------------------------------------------------

    /**
     * Lista paginada de ordenes (filtro opcional por estado).
     *
     * @return array{data: array<int, array<string, mixed>>, total: int, pagina: int, por_pagina: int}
     */
    public function listarOrdenes(?string $estado = null, int $pagina = 1): array
    {
        $resultado = $this->ordenes->ordenesFiltradas(
            $estado,
            max(1, $pagina),
            (int) $this->config->get('app.por_pagina', 20)
        );
        return [
            'data' => $resultado['rows'],
            'total' => $resultado['total'],
            'pagina' => $resultado['pagina'],
            'por_pagina' => $resultado['por_pagina'],
        ];
    }

    /**
     * Detalle de una orden: datos, items y total (Money), cuenta asociada.
     *
     * @return array<string, mixed>
     */
    public function detalleOrden(string $ordenId): array
    {
        $orden = $this->ordenes->findOrFail($ordenId);
        $orden['items'] = $this->ordenes->itemsDeOrden($ordenId);
        $orden['total'] = $this->ordenes->totalDeOrden($ordenId)->amount();
        $orden['cuenta_por_pagar'] = $this->ordenes->cuentaPorOrden($ordenId);
        return $orden;
    }

    /**
     * Crea una orden de compra EMITIDA y devuelve su id.
     *
     * Validaciones:
     * - proveedor existente y ACTIVO (NotFoundException 404 si no).
     * - items no vacio; cada producto existe y esta activo
     *   (CatalogoRepository::findActivo lanza 404 si no).
     * - cantidad_ordenada entero > 0; precio_unitario monto > 0.
     * - subtotal item = precio x cantidad con Money; total = suma.
     *
     * El folio numero_orden se genera con candado asesor (910020) + MAX + 1
     * dentro de la transaccion. NO crea cuenta por pagar (se crea al recibir
     * la orden completa) ni toca inventario.
     *
     * @param array<int, array<string, mixed>> $items Cada item: producto_id, cantidad_ordenada (o cantidad), precio_unitario (Money-string).
     */
    public function crearOrden(string $proveedorId, array $items, ?string $notas, string $usuarioId): string
    {
        $proveedor = $this->proveedores->find($proveedorId);
        if ($proveedor === null || !self::esActivo($proveedor['activo'])) {
            throw new NotFoundException('El proveedor indicado no existe o está inactivo.');
        }

        $itemsValidados = $this->validarItemsOrden($items);

        [$ordenId, $total] = $this->db->transactional(
            function () use ($proveedorId, $itemsValidados, $notas, $usuarioId): array {
                $numeroOrden = $this->ordenes->nextFolio('numero_orden', self::LOCK_NUMERO_ORDEN);
                $ordenId = $this->ordenes->insert([
                    'numero_orden' => $numeroOrden,
                    'proveedor_id' => $proveedorId,
                    'estado' => 'EMITIDA',
                    'fecha_emision' => now_utc(),
                    'notas' => $notas,
                    'usuario_id' => $usuarioId,
                ]);

                $total = Money::zero();
                foreach ($itemsValidados as $item) {
                    $subtotal = $item['precio']->multiply((string) $item['cantidad']);
                    $total = $total->add($subtotal);
                    $this->ordenes->insertarItem([
                        'id' => new_id(),
                        'orden_id' => $ordenId,
                        'producto_id' => $item['producto_id'],
                        'cantidad_ordenada' => $item['cantidad'],
                        'cantidad_recibida' => 0,
                        'precio_unitario' => $item['precio']->amount(),
                        'subtotal' => $subtotal->amount(),
                    ]);
                }

                return [$ordenId, $total->amount()];
            }
        );

        $this->auditor->log('ORDEN_COMPRA_CREADA', 'ORDEN_COMPRA', $ordenId, null, [
            'numero_orden' => $this->ordenes->find($ordenId)['numero_orden'] ?? null,
            'proveedor_id' => $proveedorId,
            'items' => count($itemsValidados),
            'total' => $total,
        ], ['usuario_id' => $usuarioId]);

        return $ordenId;
    }

    /**
     * Recepcion de mercancia: el UNICO punto de entrada de stock por compras.
     *
     * 1. La orden debe estar EMITIDA o PARCIALMENTE_RECIBIDA (Conflict si ya
     *    esta RECIBIDA o CANCELADA).
     * 2. Cada item_orden_id debe pertenecer a la orden (ValidationException).
     * 3. La cantidad ACUMULADA (ya recibida + esta recepcion) no puede exceder
     *    la cantidad_ordenada; el mensaje es la regla exacta del negocio:
     *    'Se recibirían {n} unidades de {producto} pero la orden solo tiene {m}.'
     * 4. Transaccional: incrementa items, registra la recepcion (detalle en
     *    JSON) y llama InventarioService::registrarEntrada con referencia
     *    'RECEPCION' + recepcionId, todo dentro de la MISMA transaccion.
     * 5. Si TODOS los items quedan completos: estado RECIBIDA y se crea la
     *    cuenta por pagar (monto = total de la orden, PENDIENTE, vencimiento
     *    a 30 dias). Si no: PARCIALMENTE_RECIBIDA sin cuenta.
     *
     * @param array<int, array<string, mixed>> $recepciones Cada elemento: item_orden_id, cantidad_recibida (o cantidad), int > 0.
     * @return array{orden: array<string, mixed>, recepcion_id: string, cuenta_id: string|null}
     */
    public function recibir(string $ordenId, array $recepciones, ?string $notas, string $usuarioId): array
    {
        $orden = $this->ordenes->findOrFail($ordenId);
        if (!in_array((string) $orden['estado'], ['EMITIDA', 'PARCIALMENTE_RECIBIDA'], true)) {
            throw new ConflictException(sprintf(
                'La orden está %s; no se puede recibir mercancía.',
                (string) $orden['estado']
            ));
        }

        $recepcionesValidadas = $this->validarRecepciones($recepciones);

        $items = [];
        foreach ($this->ordenes->itemsDeOrden($ordenId) as $item) {
            $items[(string) $item['id']] = $item;
        }

        // Validacion de pertenencia y de cantidades acumuladas ANTES de
        // escribir: si una linea falla, la recepcion entera se rechaza sin
        // efectos parciales (y sin tocar inventario).
        $porProducto = [];
        foreach ($recepcionesValidadas as $recepcion) {
            $itemId = $recepcion['item_orden_id'];
            if (!isset($items[$itemId])) {
                throw new ValidationException('Datos de entrada inválidos.', [
                    'items' => [sprintf('El item %s no pertenece a la orden.', $itemId)],
                ]);
            }
            $item = $items[$itemId];
            $acumulada = (int) $item['cantidad_recibida'] + $recepcion['cantidad'];
            if ($acumulada > (int) $item['cantidad_ordenada']) {
                throw new ConflictException(sprintf(
                    'Se recibirían %d unidades de %s pero la orden solo tiene %d.',
                    $acumulada,
                    $this->nombreProducto((string) $item['producto_id']),
                    (int) $item['cantidad_ordenada']
                ));
            }
            $porProducto[(string) $item['producto_id']] =
                ($porProducto[(string) $item['producto_id']] ?? 0) + $recepcion['cantidad'];
        }

        [$recepcionId, $cuentaId] = $this->db->transactional(
            function () use ($ordenId, $orden, $recepcionesValidadas, $notas, $usuarioId, $porProducto): array {
                $recepcionId = $this->ordenes->insertarRecepcion([
                    'id' => new_id(),
                    'orden_id' => $ordenId,
                    'usuario_id' => $usuarioId,
                    'fecha' => now_utc(),
                    'notas' => $notas,
                    'items' => (string) json_encode(
                        array_map(
                            static fn (array $r): array => [
                                'item_orden_id' => $r['item_orden_id'],
                                'cantidad_recibida' => $r['cantidad'],
                            ],
                            $recepcionesValidadas
                        ),
                        JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES
                    ),
                ]);

                foreach ($recepcionesValidadas as $recepcion) {
                    $this->ordenes->incrementarRecibido($recepcion['item_orden_id'], $recepcion['cantidad']);
                }

                // Entrada de inventario con referencia a la recepcion, dentro
                // de la transaccion: si algo falla, recepcion y stock se
                // deshacen juntos.
                $itemsInventario = [];
                foreach ($porProducto as $productoId => $cantidad) {
                    $itemsInventario[] = ['producto_id' => $productoId, 'cantidad' => $cantidad];
                }
                $this->inventario->registrarEntrada($itemsInventario, 'RECEPCION', $recepcionId, $usuarioId);

                // Estado resultante con los items YA actualizados.
                $completa = true;
                foreach ($this->ordenes->itemsDeOrden($ordenId) as $item) {
                    if ((int) $item['cantidad_recibida'] < (int) $item['cantidad_ordenada']) {
                        $completa = false;
                        break;
                    }
                }

                $cuentaId = null;
                if ($completa) {
                    $this->ordenes->update($ordenId, [
                        'estado' => 'RECIBIDA',
                        'fecha_recepcion' => now_utc(),
                    ]);

                    // La cuenta se crea UNA sola vez por orden (idempotente
                    // ante recepciones sucesivas que completen la orden).
                    $existente = $this->ordenes->cuentaPorOrden($ordenId);
                    if ($existente !== null) {
                        $cuentaId = (string) $existente['id'];
                    } else {
                        $vencimiento = (new DateTimeImmutable('now'))
                            ->modify(sprintf('+%d days', self::DIAS_VENCIMIENTO_CUENTA))
                            ->format('Y-m-d H:i:s');
                        $cuentaId = $this->ordenes->insertarCuenta([
                            'id' => new_id(),
                            'proveedor_id' => $orden['proveedor_id'],
                            'orden_compra_id' => $ordenId,
                            'monto' => $this->ordenes->totalDeOrden($ordenId)->amount(),
                            'monto_pagado' => '0.00',
                            'estado' => 'PENDIENTE',
                            'fecha_emision' => now_utc(),
                            'fecha_vencimiento' => $vencimiento,
                            'notas' => sprintf(
                                'Cuenta generada por la recepción de la orden #%d.',
                                (int) $orden['numero_orden']
                            ),
                        ]);
                    }
                } else {
                    $this->ordenes->update($ordenId, [
                        'estado' => 'PARCIALMENTE_RECIBIDA',
                        'fecha_recepcion' => now_utc(),
                    ]);
                }

                return [$recepcionId, $cuentaId];
            }
        );

        // Auditoria post-commit: solicitado vs recibido por item.
        $diferencias = [];
        foreach ($this->ordenes->itemsDeOrden($ordenId) as $item) {
            $diferencias[] = [
                'producto_id' => $item['producto_id'],
                'solicitado' => (int) $item['cantidad_ordenada'],
                'recibido' => (int) $item['cantidad_recibida'],
            ];
        }
        $this->auditor->log('ORDEN_COMPRA_RECIBIDA', 'ORDEN_COMPRA', $ordenId, null, null, [
            'recepcion_id' => $recepcionId,
            'estado_orden' => $this->ordenes->find($ordenId)['estado'] ?? null,
            'items' => $diferencias,
            'cuenta_id' => $cuentaId,
            'usuario_id' => $usuarioId,
        ]);

        return [
            'orden' => $this->ordenes->find($ordenId),
            'recepcion_id' => $recepcionId,
            'cuenta_id' => $cuentaId,
        ];
    }

    /**
     * Cancela una orden (EMITIDA o PARCIALMENTE_RECIBIDA) por motivo.
     *
     * DOCUMENTADO: si la orden ya recibio mercancia, la cancelacion afecta
     * solo el REMANENTE; lo recibido NO se revierte (ni stock ni inventario):
     * esa mercancia entro al almacen mediante recepciones autorizadas y la
     * cuenta por pagar solo se genera al completar la orden, de modo que una
     * orden parcial cancelada no deja cuentas huerfanas.
     */
    public function cancelar(string $ordenId, string $motivo, string $usuarioId): void
    {
        $orden = $this->ordenes->findOrFail($ordenId);
        if (!in_array((string) $orden['estado'], ['EMITIDA', 'PARCIALMENTE_RECIBIDA'], true)) {
            throw new ConflictException(sprintf(
                'Solo se pueden cancelar órdenes EMITIDAS o PARCIALMENTE_RECIBIDAS; la orden está %s.',
                (string) $orden['estado']
            ));
        }

        $this->ordenes->update($ordenId, [
            'estado' => 'CANCELADA',
            'notas' => $motivo,
        ]);

        $this->auditor->log(
            'ORDEN_COMPRA_CANCELADA',
            'ORDEN_COMPRA',
            $ordenId,
            $orden,
            $this->ordenes->find($ordenId),
            ['motivo' => $motivo, 'usuario_id' => $usuarioId, 'no_revierte_inventario' => true]
        );
    }

    // ------------------------------------------------------------------
    // Cuentas por pagar
    // ------------------------------------------------------------------

    /**
     * Listado paginado de cuentas por pagar.
     *
     * @param array{estado?: string, proveedor_id?: string, vencidas?: bool} $filtros
     * @return array{data: array<int, array<string, mixed>>, total: int, pagina: int, por_pagina: int}
     */
    public function cuentasPorPagar(array $filtros = [], int $pagina = 1): array
    {
        $resultado = $this->ordenes->cuentasFiltradas(
            $filtros,
            max(1, $pagina),
            (int) $this->config->get('app.por_pagina', 20),
            now_utc()
        );
        return [
            'data' => $resultado['rows'],
            'total' => $resultado['total'],
            'pagina' => $resultado['pagina'],
            'por_pagina' => $resultado['por_pagina'],
        ];
    }

    /**
     * Detalle de una cuenta por pagar (incluye saldo_pendiente calculado).
     *
     * @return array<string, mixed>
     */
    public function detalleCuenta(string $cuentaId): array
    {
        $cuenta = $this->ordenes->findCuentaOrFail($cuentaId);
        $cuenta['saldo_pendiente'] = $this->saldo($cuenta)->amount();
        return $cuenta;
    }

    /**
     * Registra un pago de cuenta por pagar.
     *
     * - Estado exigido: PENDIENTE, PARCIALMENTE_PAGADA o VENCIDA (si ya esta
     *   PAGADA lanza Conflict).
     * - monto > 0 y <= saldo pendiente (monto - monto_pagado, con Money);
     *   exceder lanza ConflictException 'El monto excede el saldo pendiente
     *   ({saldo}).'.
     * - Transaccional: monto_pagado += monto (Money); saldo 0 => PAGADA +
     *   fecha_pago; si no => PARCIALMENTE_PAGADA.
     * - Integracion con caja: si hay sesion de caja abierta se registra el
     *   gasto operativo ('Pago proveedor {razon}: orden {n}') y se guarda su
     *   id en gasto_operativo_id. Si NO hay sesion abierta, el pago se
     *   registra igual SIN gasto y el id queda null (decision documentada: el
     *   campo queda para la integracion y la auditoria marca sin_caja = true).
     *
     * El metodo de pago se conserva en la auditoria: cuentas_por_pagar no
     * tiene columna metodo en el esquema.
     *
     * @return array<string, mixed> Cuenta actualizada con saldo_pendiente.
     */
    public function pagarCuenta(string $cuentaId, string $monto, string $metodo, ?string $notas, string $usuarioId): array
    {
        $cuenta = $this->ordenes->findCuentaOrFail($cuentaId);
        if ((string) $cuenta['estado'] === 'PAGADA') {
            throw new ConflictException('La cuenta ya está pagada.');
        }

        try {
            $montoPago = Money::fromString($monto);
        } catch (InvalidArgumentException) {
            throw new ValidationException('Datos de entrada inválidos.', [
                'monto' => ['El campo monto debe ser un monto decimal válido.'],
            ]);
        }
        if (!$montoPago->isPositive()) {
            throw new ValidationException('Datos de entrada inválidos.', [
                'monto' => ['El monto del pago debe ser mayor a cero.'],
            ]);
        }

        $saldo = $this->saldo($cuenta);
        if (Money::compare($montoPago, $saldo) > 0) {
            throw new ConflictException(sprintf('El monto excede el saldo pendiente (%s).', $saldo->amount()));
        }

        $total = Money::fromString((string) $cuenta['monto']);
        $nuevoPagado = Money::fromString((string) ($cuenta['monto_pagado'] ?? '0.00'))->add($montoPago);
        $quedaPagada = $nuevoPagado->equals($total);

        $gastoId = $this->db->transactional(
            function () use ($cuenta, $montoPago, $nuevoPagado, $quedaPagada, $notas, $usuarioId): ?string {
                $sesionCaja = $this->caja->sesionActiva();

                $gastoId = null;
                if ($sesionCaja !== null) {
                    $gastoId = $this->caja->insertaGasto(
                        $this->descripcionGasto($cuenta),
                        $montoPago->amount(),
                        'MXN',
                        $usuarioId
                    );
                }

                $cambios = [
                    'monto_pagado' => $nuevoPagado->amount(),
                    'estado' => $quedaPagada ? 'PAGADA' : 'PARCIALMENTE_PAGADA',
                    'fecha_pago' => $quedaPagada ? now_utc() : $cuenta['fecha_pago'],
                    'gasto_operativo_id' => $gastoId,
                ];
                if ($notas !== null && $notas !== '') {
                    $notasActuales = trim((string) ($cuenta['notas'] ?? ''));
                    $cambios['notas'] = $notasActuales === '' ? $notas : $notasActuales . "\n" . $notas;
                }
                $this->ordenes->actualizarCuenta((string) $cuenta['id'], $cambios);

                return $gastoId;
            }
        );

        $this->auditor->log(
            'CUENTA_PAGADA',
            'CUENTA_POR_PAGAR',
            $cuentaId,
            $cuenta,
            $this->ordenes->encontrarCuenta($cuentaId),
            [
                'monto' => $montoPago->amount(),
                'metodo' => $metodo,
                'gasto_operativo_id' => $gastoId,
                'sin_caja' => $gastoId === null,
                'usuario_id' => $usuarioId,
            ]
        );

        $cuentaNueva = $this->ordenes->encontrarCuenta($cuentaId);
        $cuentaNueva['saldo_pendiente'] = $this->saldo($cuentaNueva)->amount();
        return $cuentaNueva;
    }

    // ------------------------------------------------------------------
    // Privados
    // ------------------------------------------------------------------

    /**
     * Valida los items de una orden y devuelve la forma normalizada:
     * producto_id, cantidad (int > 0) y precio (Money > 0). Cada producto se
     * verifica contra el catalogo (findActivo lanza NotFoundException).
     *
     * @param array<int, array<string, mixed>> $items
     * @return array<int, array{producto_id: string, cantidad: int, precio: Money}>
     */
    private function validarItemsOrden(array $items): array
    {
        if ($items === []) {
            throw new ValidationException('Datos de entrada inválidos.', [
                'items' => ['La orden de compra debe incluir al menos un item.'],
            ]);
        }

        $errores = [];
        $validados = [];
        foreach (array_values($items) as $indice => $item) {
            if (!is_array($item)) {
                $errores[sprintf('items.%d', $indice)][] = 'Cada item debe ser un objeto.';
                continue;
            }

            $productoId = trim((string) ($item['producto_id'] ?? ''));
            if ($productoId === '') {
                $errores[sprintf('items.%d.producto_id', $indice)][] = 'El campo producto_id es obligatorio.';
            }

            $cantidad = $item['cantidad_ordenada'] ?? $item['cantidad'] ?? null;
            $cantidadValida = $cantidad !== null
                && (is_int($cantidad) || (is_string($cantidad) && filter_var($cantidad, FILTER_VALIDATE_INT) !== false))
                && (int) $cantidad > 0;
            if (!$cantidadValida) {
                $errores[sprintf('items.%d.cantidad_ordenada', $indice)][] =
                    'El campo cantidad_ordenada debe ser un entero mayor a cero.';
            }

            $precioRaw = $item['precio_unitario'] ?? null;
            $precio = null;
            if (!is_string($precioRaw) || trim($precioRaw) === '') {
                $errores[sprintf('items.%d.precio_unitario', $indice)][] =
                    'El campo precio_unitario es obligatorio (monto decimal).';
            } else {
                try {
                    $precio = Money::fromString($precioRaw);
                } catch (InvalidArgumentException) {
                    $errores[sprintf('items.%d.precio_unitario', $indice)][] =
                        'El campo precio_unitario debe ser un monto decimal válido.';
                }
                if ($precio !== null && !$precio->isPositive()) {
                    $errores[sprintf('items.%d.precio_unitario', $indice)][] =
                        'El campo precio_unitario debe ser mayor a cero.';
                }
            }

            if ($productoId !== '' && $cantidadValida && $precio !== null && $precio->isPositive()) {
                $this->catalogo->findActivo($productoId);
                $validados[] = [
                    'producto_id' => $productoId,
                    'cantidad' => (int) $cantidad,
                    'precio' => $precio,
                ];
            }
        }

        if ($errores !== []) {
            throw new ValidationException('Datos de entrada inválidos.', $errores);
        }

        return $validados;
    }

    /**
     * Valida las lineas de una recepcion: item_orden_id y cantidad > 0.
     *
     * @param array<int, array<string, mixed>> $recepciones
     * @return array<int, array{item_orden_id: string, cantidad: int}>
     */
    private function validarRecepciones(array $recepciones): array
    {
        if ($recepciones === []) {
            throw new ValidationException('Datos de entrada inválidos.', [
                'items' => ['La recepción debe incluir al menos un item.'],
            ]);
        }

        $errores = [];
        $validadas = [];
        foreach (array_values($recepciones) as $indice => $linea) {
            if (!is_array($linea)) {
                $errores[sprintf('items.%d', $indice)][] = 'Cada item de recepción debe ser un objeto.';
                continue;
            }

            $itemId = trim((string) ($linea['item_orden_id'] ?? ''));
            if ($itemId === '') {
                $errores[sprintf('items.%d.item_orden_id', $indice)][] = 'El campo item_orden_id es obligatorio.';
            }

            $cantidad = $linea['cantidad_recibida'] ?? $linea['cantidad'] ?? null;
            $cantidadValida = $cantidad !== null
                && (is_int($cantidad) || (is_string($cantidad) && filter_var($cantidad, FILTER_VALIDATE_INT) !== false))
                && (int) $cantidad > 0;
            if (!$cantidadValida) {
                $errores[sprintf('items.%d.cantidad', $indice)][] =
                    'La cantidad recibida debe ser un entero mayor a cero.';
            }

            if ($itemId !== '' && $cantidadValida) {
                $validadas[] = ['item_orden_id' => $itemId, 'cantidad' => (int) $cantidad];
            }
        }

        if ($errores !== []) {
            throw new ValidationException('Datos de entrada inválidos.', $errores);
        }

        return $validadas;
    }

    /**
     * Nombre legible del producto para mensajes de negocio; si el catalogo no
     * responde (producto inactivo o modulo ausente) se usa el id.
     */
    private function nombreProducto(string $productoId): string
    {
        try {
            $producto = $this->catalogo->findActivo($productoId);
            $nombre = trim((string) ($producto['nombre'] ?? ''));
            return $nombre === '' ? $productoId : $nombre;
        } catch (Throwable) {
            return $productoId;
        }
    }

    /** Saldo pendiente de una cuenta (monto - monto_pagado, con Money). @param array<string, mixed> $cuenta */
    private function saldo(array $cuenta): Money
    {
        return Money::fromString((string) $cuenta['monto'])
            ->subtract(Money::fromString((string) ($cuenta['monto_pagado'] ?? '0.00')));
    }

    /**
     * Descripcion del gasto de caja: 'Pago proveedor {razon}: orden {n}'
     * (o sin orden cuando la cuenta no proviene de una orden de compra).
     *
     * @param array<string, mixed> $cuenta
     */
    private function descripcionGasto(array $cuenta): string
    {
        $proveedor = $this->proveedores->find((string) $cuenta['proveedor_id']);
        $razon = $proveedor !== null ? (string) $proveedor['razon_social'] : (string) $cuenta['proveedor_id'];

        $ordenId = $cuenta['orden_compra_id'] ?? null;
        if (is_string($ordenId) && $ordenId !== '') {
            $orden = $this->ordenes->find($ordenId);
            return sprintf(
                'Pago proveedor %s: orden %d',
                $razon,
                $orden !== null ? (int) $orden['numero_orden'] : 0
            );
        }
        return sprintf('Pago proveedor %s', $razon);
    }

    /**
     * Normaliza el booleano activo tal como lo devuelven los tres drivers
     * (true de pgsql, 1/'1' de mysql/sqlite).
     */
    private static function esActivo(mixed $valor): bool
    {
        return $valor === true || $valor === 1 || $valor === '1';
    }
}
