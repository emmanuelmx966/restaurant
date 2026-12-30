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

namespace Cig\Modules\Pedidos;

use Cig\Core\ConflictException;
use Cig\Core\Database\DatabaseInterface;
use Cig\Core\ForbiddenException;
use Cig\Core\Money;
use Cig\Core\NotFoundException;
use Cig\Core\ValidationException;
use Cig\Modules\Catalogo\CatalogoRepository;
use Cig\Security\AuditLogger;
use DateTimeImmutable;
use function Cig\Core\now_utc;

/**
 * Pedidos multicanal (POS/WHATSAPP/TELEFONO/OTRO) y multimodalidad
 * (LOCAL/RECOGER/DOMICILIO).
 *
 * - COMANDA SIN STOCK: el pedido NO descuenta inventario; lo hace la VENTA
 *   al cobrar (InventarioService corre en la transaccion de la venta). El
 *   pedido es la comanda de cocina sin afectar existencias.
 * - Precios congelados con CatalogoRepository::precioUnitario (autoridad de
 *   precios: JAMAS el cliente). items_pedido no tiene columna variante_id:
 *   una variante en el item de entrada solo ajusta el precio congelado, no
 *   se persiste (limitacion del esquema, documentada).
 * - Maquina de estados con mapa de transiciones como UNICA autoridad;
 *   LISTO_PARA_RECOGER -> EN_CAMINO solo para DOMICILIO; ENTREGADO y
 *   CANCELADO son finales. El rol COCINA solo puede marcar EN_PREPARACION y
 *   LISTO_PARA_RECOGER (regla de la seccion 4; el service filtra porque la
 *   ruta de transicion lleva tambien a COCINA).
 */
final class PedidosService
{
    /** Transiciones validas del ciclo de vida (autoridad unica). */
    private const TRANSICIONES = [
        'PENDIENTE' => ['EN_PREPARACION', 'CANCELADO'],
        'EN_PREPARACION' => ['LISTO_PARA_RECOGER', 'CANCELADO'],
        'LISTO_PARA_RECOGER' => ['EN_CAMINO', 'ENTREGADO', 'CANCELADO'],
        'EN_CAMINO' => ['ENTREGADO', 'CANCELADO'],
        'ENTREGADO' => [],
        'CANCELADO' => [],
    ];

    private const CANALES = ['POS', 'WHATSAPP', 'TELEFONO', 'OTRO'];
    private const MODALIDADES = ['LOCAL', 'RECOGER', 'DOMICILIO'];
    private const ESTADOS = ['PENDIENTE', 'EN_PREPARACION', 'LISTO_PARA_RECOGER', 'EN_CAMINO', 'ENTREGADO', 'CANCELADO'];

    public function __construct(
        private readonly DatabaseInterface $db,
        private readonly PedidosRepository $pedidos,
        private readonly CatalogoRepository $catalogo,
        private readonly AuditLogger $audit
    ) {
    }

    /**
     * Creacion de pedido (canal manual: telefono, WhatsApp, etc.).
     *
     * @param array<string, mixed> $datos
     * @return string id del pedido creado
     */
    public function crear(array $datos, string $usuarioId): string
    {
        $canal = strtoupper(trim((string) ($datos['canal'] ?? 'POS')));
        if (!in_array($canal, self::CANALES, true)) {
            throw new ValidationException('Canal de pedido inválido.', [
                'canal' => ['El canal debe ser POS, WHATSAPP, TELEFONO u OTRO.'],
            ]);
        }
        $modalidad = strtoupper(trim((string) ($datos['modalidad'] ?? '')));
        if (!in_array($modalidad, self::MODALIDADES, true)) {
            throw new ValidationException('Modalidad de pedido inválida.', [
                'modalidad' => ['La modalidad debe ser LOCAL, RECOGER o DOMICILIO.'],
            ]);
        }

        $itemsEntrada = $datos['items'] ?? [];
        if (!is_array($itemsEntrada) || $itemsEntrada === []) {
            throw new ValidationException('El pedido no contiene items.', [
                'items' => ['El pedido debe incluir al menos un producto.'],
            ]);
        }

        $nombreCliente = trim((string) ($datos['nombre_cliente'] ?? ''));
        if ($nombreCliente === '') {
            throw new ValidationException('El nombre del cliente es obligatorio.', [
                'nombre_cliente' => ['El nombre del cliente es obligatorio.'],
            ]);
        }
        $telefono = trim((string) ($datos['telefono_cliente'] ?? ''));
        if (in_array($canal, ['WHATSAPP', 'TELEFONO'], true) && $telefono === '') {
            throw new ValidationException('Los pedidos recibidos por canal externo requieren el teléfono del cliente.', [
                'telefono_cliente' => ['Los pedidos recibidos por canal externo requieren el teléfono del cliente.'],
            ]);
        }
        $direccion = trim((string) ($datos['direccion_entrega'] ?? ''));
        if ($modalidad === 'DOMICILIO' && $direccion === '') {
            throw new ValidationException('Los pedidos a DOMICILIO requieren la dirección de entrega.', [
                'direccion_entrega' => ['Los pedidos a DOMICILIO requieren la dirección de entrega.'],
            ]);
        }
        $consentimiento = filter_var($datos['consentimiento_contacto'] ?? false, FILTER_VALIDATE_BOOL);
        if ($canal !== 'POS' && !$consentimiento) {
            throw new ValidationException('Se requiere el consentimiento del cliente para tratar sus datos de contacto.', [
                'consentimiento_contacto' => ['Se requiere el consentimiento del cliente para tratar sus datos de contacto.'],
            ]);
        }
        $horaProgramada = null;
        if (isset($datos['hora_programada']) && $datos['hora_programada'] !== null && trim((string) $datos['hora_programada']) !== '') {
            $horaProgramada = $this->validarHoraFutura((string) $datos['hora_programada']);
        }
        $clienteId = $this->idOpcional($datos['cliente_id'] ?? null);

        // Items: producto activo + precio congelado (subtotal Money).
        $itemsResueltos = [];
        $total = Money::zero();
        foreach (array_values($itemsEntrada) as $indice => $itemEntrada) {
            $itemEntrada = is_array($itemEntrada) ? $itemEntrada : [];
            $productoId = trim((string) ($itemEntrada['producto_id'] ?? ''));
            if ($productoId === '') {
                throw new ValidationException('Falta el producto del item.', [
                    'items.' . $indice . '.producto_id' => ['El campo producto_id es obligatorio.'],
                ]);
            }
            try {
                $this->catalogo->findActivo($productoId);
            } catch (NotFoundException) {
                throw new NotFoundException(sprintf('El producto "%s" no existe o está inactivo.', $productoId));
            }
            $varianteId = $this->idOpcional($itemEntrada['variante_id'] ?? null);
            if ($varianteId !== null) {
                $this->catalogo->findVarianteActiva($productoId, $varianteId);
            }
            $cantidad = (int) ($itemEntrada['cantidad'] ?? 0);
            if ($cantidad < 1) {
                throw new ValidationException('Cantidad de item inválida.', [
                    'items.' . $indice . '.cantidad' => ['La cantidad debe ser un entero mayor o igual a 1.'],
                ]);
            }
            $precio = Money::fromString($this->catalogo->precioUnitario($productoId, $varianteId, []));
            $subtotal = $precio->multiply((string) $cantidad);
            $total = $total->add($subtotal);
            $notas = $itemEntrada['notas'] ?? null;
            $itemsResueltos[] = [
                'producto_id' => $productoId,
                'cantidad' => $cantidad,
                'precio_unitario' => $precio->amount(),
                'subtotal' => $subtotal->amount(),
                'notas' => is_string($notas) && trim($notas) !== '' ? trim($notas) : null,
            ];
        }

        $pedidoId = $this->db->transactional(function () use (
            $datos, $usuarioId, $canal, $modalidad, $nombreCliente, $telefono, $direccion,
            $consentimiento, $horaProgramada, $clienteId, $itemsResueltos
        ): string {
            $numeroPedido = $this->pedidos->siguienteNumeroPedido();
            $id = $this->pedidos->insertarPedido([
                'numero_pedido' => $numeroPedido,
                'canal' => $canal,
                'modalidad' => $modalidad,
                'estado' => 'PENDIENTE',
                'cliente_id' => $clienteId,
                'nombre_cliente' => $nombreCliente,
                'telefono_cliente' => $telefono,
                'direccion_entrega' => $direccion !== '' ? $direccion : null,
                'consentimiento_contacto' => $consentimiento ? 1 : 0,
                'hora_programada' => $horaProgramada,
                'instrucciones_especiales' => $this->textoOpcional($datos['instrucciones_especiales'] ?? null),
                'notas' => $this->textoOpcional($datos['notas'] ?? null),
                'venta_id' => null,
                'usuario_id' => $usuarioId,
            ]);
            foreach ($itemsResueltos as $item) {
                $this->pedidos->insertarItemPedido(['pedido_id' => $id] + $item);
            }
            return $id;
        });

        $this->audit->log(
            'PEDIDO_CREADO',
            'PEDIDO',
            $pedidoId,
            null,
            ['estado' => 'PENDIENTE', 'canal' => $canal, 'modalidad' => $modalidad],
            ['total' => $total->amount(), 'items' => count($itemsResueltos), 'usuario_id' => $usuarioId]
        );

        return $pedidoId;
    }

    /**
     * CONTRATO (seccion 7): pedido canal POS modalidad LOCAL vinculado a la
     * venta (uq_pedidos_venta_id). Idempotente por venta: si la venta ya
     * tiene pedido, devuelve el id existente.
     *
     * Forma esperada de $venta (la produce VentasService al registrar):
     * ['id' => string, 'numero_venta' => int, 'cliente_id' => ?string,
     *  'items' => [['producto_id', 'cantidad', 'precio_unitario', 'subtotal', 'notas'?]]]
     *
     * @param array<string, mixed> $venta
     */
    public function crearDesdeVenta(array $venta, string $usuarioId): string
    {
        $ventaId = trim((string) ($venta['id'] ?? ''));
        if ($ventaId === '') {
            throw new ValidationException('La venta no tiene id para vincular el pedido.', [
                'venta' => ['La venta no tiene id para vincular el pedido.'],
            ]);
        }
        $existente = $this->pedidos->porVentaId($ventaId);
        if ($existente !== null) {
            return (string) $existente['id'];
        }

        $items = [];
        $total = Money::zero();
        foreach (($venta['items'] ?? []) as $itemEntrada) {
            if (!is_array($itemEntrada)) {
                continue;
            }
            $precio = Money::fromString((string) ($itemEntrada['precio_unitario'] ?? $itemEntrada['precio_unitario_congelado'] ?? '0.00'));
            $subtotal = Money::fromString((string) ($itemEntrada['subtotal'] ?? '0.00'));
            $total = $total->add($subtotal);
            $items[] = [
                'producto_id' => (string) ($itemEntrada['producto_id'] ?? ''),
                'cantidad' => (int) ($itemEntrada['cantidad'] ?? 0),
                'precio_unitario' => $precio->amount(),
                'subtotal' => $subtotal->amount(),
                'notas' => $this->textoOpcional($itemEntrada['notas'] ?? null),
            ];
        }

        $nombreCliente = 'Mostrador (Venta #' . (string) ($venta['numero_venta'] ?? $ventaId) . ')';
        $pedidoId = $this->db->transactional(function () use ($venta, $ventaId, $usuarioId, $items, $nombreCliente): string {
            $numeroPedido = $this->pedidos->siguienteNumeroPedido();
            $id = $this->pedidos->insertarPedido([
                'numero_pedido' => $numeroPedido,
                'canal' => 'POS',
                'modalidad' => 'LOCAL',
                'estado' => 'PENDIENTE',
                'cliente_id' => $this->idOpcional($venta['cliente_id'] ?? null),
                'nombre_cliente' => $nombreCliente,
                'telefono_cliente' => '',
                'direccion_entrega' => null,
                'consentimiento_contacto' => 0,
                'hora_programada' => null,
                'instrucciones_especiales' => null,
                'notas' => null,
                'venta_id' => $ventaId,
                'usuario_id' => $usuarioId,
            ]);
            foreach ($items as $item) {
                $this->pedidos->insertarItemPedido(['pedido_id' => $id] + $item);
            }
            return $id;
        });

        $this->audit->log(
            'PEDIDO_CREADO',
            'PEDIDO',
            $pedidoId,
            null,
            ['estado' => 'PENDIENTE', 'canal' => 'POS', 'modalidad' => 'LOCAL'],
            ['desde_venta' => true, 'venta_id' => $ventaId, 'total' => $total->amount(), 'usuario_id' => $usuarioId]
        );

        return $pedidoId;
    }

    /**
     * Transicion de estado con la maquina exacta. El ROL filtra las
     * transiciones de cocina (COCINA solo -> EN_PREPARACION y
     * -> LISTO_PARA_RECOGER).
     */
    public function transicion(string $pedidoId, string $nuevoEstado, string $usuarioId, string $rolUsuario): void
    {
        $pedido = $this->pedidos->find($pedidoId);
        if ($pedido === null) {
            throw new NotFoundException('El pedido indicado no existe.');
        }
        $actual = (string) $pedido['estado'];
        $nuevoEstado = strtoupper(trim($nuevoEstado));
        $permitidas = self::TRANSICIONES[$actual] ?? [];
        if (!in_array($nuevoEstado, $permitidas, true)) {
            throw new ConflictException(sprintf('Transición de estado inválida: %s → %s.', $actual, $nuevoEstado));
        }
        if ($rolUsuario === 'COCINA' && !in_array($nuevoEstado, ['EN_PREPARACION', 'LISTO_PARA_RECOGER'], true)) {
            throw new ForbiddenException('El rol COCINA solo puede marcar pedidos en preparación o listos para recoger.');
        }
        if ($nuevoEstado === 'EN_CAMINO' && (string) $pedido['modalidad'] !== 'DOMICILIO') {
            throw new ConflictException('Solo los pedidos a DOMICILIO pueden pasar a EN_CAMINO.');
        }

        $datos = ['estado' => $nuevoEstado];
        if ($nuevoEstado === 'ENTREGADO') {
            $datos['hora_entrega'] = now_utc();
        }
        $this->pedidos->update($pedidoId, $datos);

        $this->audit->log(
            'PEDIDO_' . $nuevoEstado,
            'PEDIDO',
            $pedidoId,
            ['estado' => $actual],
            ['estado' => $nuevoEstado],
            ['usuario_id' => $usuarioId, 'rol' => $rolUsuario]
        );
    }

    /**
     * Reprogramar la hora de entrega: solo PENDIENTE o EN_PREPARACION y
     * siempre a una hora futura.
     */
    public function reprogramar(string $pedidoId, string $nuevaHora): void
    {
        $pedido = $this->pedidos->find($pedidoId);
        if ($pedido === null) {
            throw new NotFoundException('El pedido indicado no existe.');
        }
        if (!in_array((string) $pedido['estado'], ['PENDIENTE', 'EN_PREPARACION'], true)) {
            throw new ConflictException('Solo se pueden reprogramar pedidos pendientes o en preparación.');
        }
        $hora = $this->validarHoraFutura($nuevaHora);
        $this->pedidos->update($pedidoId, ['hora_programada' => $hora]);
        $this->audit->log(
            'PEDIDO_REPROGRAMADO',
            'PEDIDO',
            $pedidoId,
            ['hora_programada' => (string) ($pedido['hora_programada'] ?? '')],
            ['hora_programada' => $hora]
        );
    }

    /**
     * Actualizacion de datos de contacto/notas/direccion: solo PENDIENTE
     * (una vez en preparacion la comanda ya esta en cocina).
     *
     * @param array<string, mixed> $datos
     */
    public function actualizar(string $pedidoId, array $datos): void
    {
        $pedido = $this->pedidos->find($pedidoId);
        if ($pedido === null) {
            throw new NotFoundException('El pedido indicado no existe.');
        }
        if ((string) $pedido['estado'] !== 'PENDIENTE') {
            throw new ConflictException('Solo se pueden modificar pedidos pendientes.');
        }

        $campos = [];
        foreach (['nombre_cliente', 'telefono_cliente'] as $campo) {
            if (array_key_exists($campo, $datos)) {
                $valor = trim((string) ($datos[$campo] ?? ''));
                if ($campo === 'nombre_cliente' && $valor === '') {
                    throw new ValidationException('El nombre del cliente es obligatorio.', [
                        $campo => ['El nombre del cliente es obligatorio.'],
                    ]);
                }
                $campos[$campo] = $valor;
            }
        }
        foreach (['direccion_entrega', 'instrucciones_especiales', 'notas'] as $campo) {
            if (array_key_exists($campo, $datos)) {
                $campos[$campo] = $this->textoOpcional($datos[$campo] ?? null);
            }
        }
        if ($campos === []) {
            return;
        }

        // Un pedido DOMICILIO jamas pierde su direccion de entrega.
        if ((string) $pedido['modalidad'] === 'DOMICILIO') {
            $direccion = array_key_exists('direccion_entrega', $campos)
                ? (string) ($campos['direccion_entrega'] ?? '')
                : (string) ($pedido['direccion_entrega'] ?? '');
            if (trim($direccion) === '') {
                throw new ValidationException('Los pedidos a DOMICILIO requieren la dirección de entrega.', [
                    'direccion_entrega' => ['Los pedidos a DOMICILIO requieren la dirección de entrega.'],
                ]);
            }
        }

        $estadoAnterior = $pedido;
        $this->pedidos->update($pedidoId, $campos);
        $this->audit->log('PEDIDO_ACTUALIZADO', 'PEDIDO', $pedidoId, $estadoAnterior, $campos);
    }

    /**
     * Eliminacion logica: solo PENDIENTE -> CANCELADO (nunca delete fisico;
     * el historial se conserva).
     */
    public function eliminar(string $pedidoId, string $usuarioId): void
    {
        $pedido = $this->pedidos->find($pedidoId);
        if ($pedido === null) {
            throw new NotFoundException('El pedido indicado no existe.');
        }
        if ((string) $pedido['estado'] !== 'PENDIENTE') {
            throw new ConflictException('Solo se pueden eliminar pedidos pendientes.');
        }
        $this->pedidos->update($pedidoId, ['estado' => 'CANCELADO']);
        $this->audit->log(
            'PEDIDO_CANCELADO',
            'PEDIDO',
            $pedidoId,
            ['estado' => 'PENDIENTE'],
            ['estado' => 'CANCELADO'],
            ['via' => 'eliminar', 'usuario_id' => $usuarioId]
        );
    }

    /**
     * Listado con filtros [estado, canal, modalidad, buscar, retrasados].
     *
     * @param array<string, mixed> $filtros
     * @return array{rows: array<int, array<string, mixed>>, total: int, pagina: int, por_pagina: int}
     */
    public function listado(array $filtros, int $pagina = 1, ?int $porPagina = null): array
    {
        return $this->pedidos->listado($filtros, $pagina, $porPagina ?? 20);
    }

    /** Detalle con items. */
    public function detalle(string $pedidoId): array
    {
        $pedido = $this->pedidos->porId($pedidoId);
        if ($pedido === null) {
            throw new NotFoundException('El pedido indicado no existe.');
        }
        return $pedido;
    }

    /** Estados validos del dominio (para validacion del controller). */
    public function estadosValidos(): array
    {
        return self::ESTADOS;
    }

    // =========================================================================
    // Privados
    // =========================================================================

    /** Hora programada valida (YYYY-MM-DD [HH:MM:SS]) y futura. */
    private function validarHoraFutura(string $valor): string
    {
        $valor = trim($valor);
        $fecha = DateTimeImmutable::createFromFormat('Y-m-d H:i:s', $valor)
            ?: DateTimeImmutable::createFromFormat('Y-m-d', $valor);
        if (!$fecha instanceof DateTimeImmutable) {
            throw new ValidationException('La hora programada debe ser una fecha válida (YYYY-MM-DD o YYYY-MM-DD HH:MM:SS).', [
                'hora_programada' => ['La hora programada debe ser una fecha válida (YYYY-MM-DD o YYYY-MM-DD HH:MM:SS).'],
            ]);
        }
        if ($fecha->getTimestamp() <= time()) {
            throw new ValidationException('La hora programada debe ser posterior al momento actual.', [
                'hora_programada' => ['La hora programada debe ser posterior al momento actual.'],
            ]);
        }
        return $fecha->format('Y-m-d H:i:s');
    }

    /** Id opcional: null cuando viene vacio o ausente. */
    private function idOpcional(mixed $valor): ?string
    {
        if ($valor === null || $valor === '' || (is_string($valor) && trim($valor) === '')) {
            return null;
        }
        return trim((string) $valor);
    }

    /** Texto opcional saneado: null cuando viene vacio. */
    private function textoOpcional(mixed $valor): ?string
    {
        if ($valor === null || !is_string($valor) || trim($valor) === '') {
            return null;
        }
        return trim($valor);
    }
}
