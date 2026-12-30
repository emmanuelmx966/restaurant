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

namespace Cig\Tests\Unit\Modules\Compras;

use Cig\Core\ConflictException;
use Cig\Core\Database\DatabaseInterface;
use Cig\Core\NotFoundException;
use Cig\Core\ValidationException;
use Cig\Tests\Support\CajaRepositoryDoble;
use Cig\Tests\Support\CatalogoRepositoryDoble;
use Cig\Tests\Support\InventarioServiceDoble;
use Cig\Tests\Support\NegocioEsquema;
use Cig\Modules\Compras\ComprasService;
use DateTimeImmutable;
use PHPUnit\Framework\TestCase;
use function Cig\Core\new_id;

/**
 * Pruebas del servicio de Compras: ordenes, recepciones (regla de oro del
 * inventario), cancelaciones, cuentas por pagar y su pago con/sin caja.
 */
final class ComprasServiceTest extends TestCase
{
    private DatabaseInterface $db;
    private CatalogoRepositoryDoble $catalogo;
    private InventarioServiceDoble $inventario;
    private CajaRepositoryDoble $caja;
    private ComprasService $compras;
    private string $proveedorId;
    private string $carneId;
    private string $tortillaId;

    protected function setUp(): void
    {
        $this->db = NegocioEsquema::crear();
        $this->catalogo = new CatalogoRepositoryDoble();
        $this->carneId = $this->catalogo->agregar(['nombre' => 'Carne Molida', 'categoria_id' => 'cat-insumos', 'precio_base_mxn' => '25.50']);
        $this->tortillaId = $this->catalogo->agregar(['nombre' => 'Tortilla de Maiz', 'categoria_id' => 'cat-insumos', 'precio_base_mxn' => '10.00']);
        $this->inventario = new InventarioServiceDoble();
        $this->caja = new CajaRepositoryDoble();
        $this->compras = NegocioEsquema::compras($this->db, $this->catalogo, $this->inventario, $this->caja);
        $this->proveedorId = NegocioEsquema::proveedor($this->db, ['razon_social' => 'Insumos del Norte']);
    }

    public function testCrearOrdenAsignaFolioConsecutivoYSubtotalesExactos(): void
    {
        $orden1 = $this->crearOrdenCarneYTortilla();
        $orden2 = $this->crearOrdenCarneYTortilla();

        $detalle1 = $this->compras->detalleOrden($orden1);
        $detalle2 = $this->compras->detalleOrden($orden2);

        self::assertSame(1, (int) $detalle1['numero_orden']);
        self::assertSame(2, (int) $detalle2['numero_orden']);
        self::assertSame('EMITIDA', (string) $detalle1['estado']);

        // Subtotales calculados con Money: 25.50 x 4 = 102.00, 10.00 x 2 = 20.00.
        $itemCarne = $this->itemDe($detalle1, $this->carneId);
        $itemTortilla = $this->itemDe($detalle1, $this->tortillaId);
        self::assertSame('102.00', (string) $itemCarne['subtotal']);
        self::assertSame('20.00', (string) $itemTortilla['subtotal']);
        self::assertSame('25.50', (string) $itemCarne['precio_unitario']);
        self::assertSame('122.00', (string) $detalle1['total']);

        // La orden EMITIDA no genera cuenta por pagar ni toca inventario.
        self::assertNull($detalle1['cuenta_por_pagar']);
        self::assertSame([], $this->inventario->entradas);
    }

    public function testCrearOrdenConPrecioConDecimalesCalculaMoneyExacto(): void
    {
        $ordenId = $this->compras->crearOrden(
            $this->proveedorId,
            [['producto_id' => $this->carneId, 'cantidad_ordenada' => 3, 'precio_unitario' => '33.33']],
            null,
            'usuario1'
        );
        $detalle = $this->compras->detalleOrden($ordenId);
        self::assertSame('99.99', (string) $detalle['total']);
    }

    public function testCrearOrdenExigeProveedorActivo(): void
    {
        $inactivoId = NegocioEsquema::proveedor($this->db, ['razon_social' => 'Proveedor Muerto', 'activo' => 0]);

        $this->expectException(NotFoundException::class);
        $this->compras->crearOrden($inactivoId, [['producto_id' => $this->carneId, 'cantidad_ordenada' => 1, 'precio_unitario' => '1.00']], null, 'usuario1');
    }

    public function testCrearOrdenConProductoInexistenteLanza404(): void
    {
        $this->expectException(NotFoundException::class);
        $this->compras->crearOrden($this->proveedorId, [['producto_id' => 'producto-fantasma', 'cantidad_ordenada' => 1, 'precio_unitario' => '1.00']], null, 'usuario1');
    }

    public function testCrearOrdenConCantidadInvalidaLanza422(): void
    {
        $this->expectException(ValidationException::class);
        $this->compras->crearOrden($this->proveedorId, [['producto_id' => $this->carneId, 'cantidad_ordenada' => 0, 'precio_unitario' => '1.00']], null, 'usuario1');
    }

    public function testRecibirCompletoActualizaInventarioYCreaCuentaPorPagar(): void
    {
        $ordenId = $this->crearOrdenCarneYTortilla();
        $detalle = $this->compras->detalleOrden($ordenId);
        $itemCarne = $this->itemDe($detalle, $this->carneId);
        $itemTortilla = $this->itemDe($detalle, $this->tortillaId);

        $resultado = $this->compras->recibir($ordenId, [
            ['item_orden_id' => $itemCarne['id'], 'cantidad_recibida' => 4],
            ['item_orden_id' => $itemTortilla['id'], 'cantidad_recibida' => 2],
        ], 'Bultos completos', 'usuario1');

        self::assertSame('RECIBIDA', (string) $resultado['orden']['estado']);
        self::assertNotNull($resultado['orden']['fecha_recepcion']);

        // Inventario: UNA entrada con referencia RECEPCION + id de la recepcion.
        self::assertCount(1, $this->inventario->entradas);
        $entrada = $this->inventario->entradas[0];
        self::assertSame('RECEPCION', $entrada['ref_tipo']);
        self::assertSame($resultado['recepcion_id'], $entrada['ref_id']);
        self::assertSame('usuario1', $entrada['usuario_id']);
        $porProducto = [];
        foreach ($entrada['items'] as $item) {
            $porProducto[(string) $item['producto_id']] = (int) $item['cantidad'];
        }
        self::assertSame(4, $porProducto[$this->carneId]);
        self::assertSame(2, $porProducto[$this->tortillaId]);

        // Cuenta por pagar: monto exacto del total, PENDIENTE, vencimiento +30 dias.
        self::assertNotNull($resultado['cuenta_id']);
        $cuenta = $this->compras->detalleCuenta($resultado['cuenta_id']);
        self::assertSame('122.00', (string) $cuenta['monto']);
        self::assertSame('0.00', (string) $cuenta['monto_pagado']);
        self::assertSame('PENDIENTE', (string) $cuenta['estado']);
        self::assertSame('122.00', (string) $cuenta['saldo_pendiente']);
        $vencimientoEsperado = (new DateTimeImmutable('now'))->modify('+30 days')->format('Y-m-d H:i:s');
        self::assertSame($vencimientoEsperado, (string) $cuenta['fecha_vencimiento']);
    }

    public function testRecibirParcialDejaOrdenParcialSinCuenta(): void
    {
        $ordenId = $this->crearOrdenCarneYTortilla();
        $itemCarne = $this->itemDe($this->compras->detalleOrden($ordenId), $this->carneId);

        $resultado = $this->compras->recibir($ordenId, [
            ['item_orden_id' => $itemCarne['id'], 'cantidad_recibida' => 2],
        ], null, 'usuario1');

        self::assertSame('PARCIALMENTE_RECIBIDA', (string) $resultado['orden']['estado']);
        self::assertNull($resultado['cuenta_id']);
        self::assertNull($this->compras->detalleOrden($ordenId)['cuenta_por_pagar']);
        self::assertSame(2, $this->inventario->entradasDeProducto($this->carneId));
        self::assertSame(0, $this->inventario->entradasDeProducto($this->tortillaId));
    }

    public function testRecibirDeMasLanza409ConMensajeDeSolicitadoVsRecibido(): void
    {
        $ordenId = $this->compras->crearOrden(
            $this->proveedorId,
            [['producto_id' => $this->carneId, 'cantidad_ordenada' => 5, 'precio_unitario' => '20.00']],
            null,
            'usuario1'
        );
        $itemId = $this->itemDe($this->compras->detalleOrden($ordenId), $this->carneId)['id'];

        $this->compras->recibir($ordenId, [['item_orden_id' => $itemId, 'cantidad_recibida' => 2]], null, 'usuario1');

        try {
            $this->compras->recibir($ordenId, [['item_orden_id' => $itemId, 'cantidad_recibida' => 4]], null, 'usuario1');
            self::fail('Se esperaba ConflictException.');
        } catch (ConflictException $e) {
            self::assertSame(409, $e->status());
            self::assertSame(
                'Se recibirían 6 unidades de Carne Molida pero la orden solo tiene 5.',
                $e->getMessage()
            );
        }

        // La recepcion rechazada no deja efectos: lo recibido sigue en 2.
        $itemCarne = $this->itemDe($this->compras->detalleOrden($ordenId), $this->carneId);
        self::assertSame(2, (int) $itemCarne['cantidad_recibida']);
    }

    public function testRecibirItemDeOtraOrdenLanza422(): void
    {
        $ordenA = $this->crearOrdenCarneYTortilla();
        $ordenB = $this->crearOrdenCarneYTortilla();
        $itemDeB = $this->compras->detalleOrden($ordenB)['items'][0]['id'];

        try {
            $this->compras->recibir($ordenA, [['item_orden_id' => $itemDeB, 'cantidad_recibida' => 1]], null, 'usuario1');
            self::fail('Se esperaba ValidationException.');
        } catch (ValidationException $e) {
            self::assertSame(422, $e->status());
            self::assertArrayHasKey('items', $e->errors());
        }
    }

    public function testDobleRecepcionAcumulaYCreaCuentaAlCompletar(): void
    {
        $ordenId = $this->compras->crearOrden(
            $this->proveedorId,
            [['producto_id' => $this->carneId, 'cantidad_ordenada' => 5, 'precio_unitario' => '20.00']],
            null,
            'usuario1'
        );
        $itemId = $this->itemDe($this->compras->detalleOrden($ordenId), $this->carneId)['id'];

        $this->compras->recibir($ordenId, [['item_orden_id' => $itemId, 'cantidad_recibida' => 2]], null, 'usuario1');
        $resultado = $this->compras->recibir($ordenId, [['item_orden_id' => $itemId, 'cantidad_recibida' => 3]], null, 'usuario1');

        self::assertSame('RECIBIDA', (string) $resultado['orden']['estado']);
        self::assertSame(5, $this->inventario->entradasDeProducto($this->carneId));
        self::assertNotNull($resultado['cuenta_id']);
        self::assertSame('100.00', (string) $this->compras->detalleCuenta($resultado['cuenta_id'])['monto']);
    }

    public function testRecibirSobreOrdenRecibidaLanza409(): void
    {
        $ordenId = $this->crearOrdenCarneYTortilla();
        $this->recibirTodo($ordenId);

        $itemCarne = $this->itemDe($this->compras->detalleOrden($ordenId), $this->carneId);
        $this->expectException(ConflictException::class);
        $this->expectExceptionMessage('La orden está RECIBIDA; no se puede recibir mercancía.');
        $this->compras->recibir($ordenId, [['item_orden_id' => $itemCarne['id'], 'cantidad_recibida' => 1]], null, 'usuario1');
    }

    public function testCancelarTrasRecepcionParcialNoRevierteLoRecibido(): void
    {
        $ordenId = $this->compras->crearOrden(
            $this->proveedorId,
            [['producto_id' => $this->carneId, 'cantidad_ordenada' => 5, 'precio_unitario' => '20.00']],
            null,
            'usuario1'
        );
        $itemId = $this->itemDe($this->compras->detalleOrden($ordenId), $this->carneId)['id'];
        $this->compras->recibir($ordenId, [['item_orden_id' => $itemId, 'cantidad_recibida' => 3]], null, 'usuario1');

        $this->compras->cancelar($ordenId, 'El proveedor no tendra el resto', 'usuario1');

        $detalle = $this->compras->detalleOrden($ordenId);
        self::assertSame('CANCELADA', (string) $detalle['estado']);
        self::assertSame('El proveedor no tendra el resto', (string) $detalle['notas']);
        // Lo recibido permanece: ni el item ni la entrada de inventario se revierten.
        self::assertSame(3, (int) $this->itemDe($detalle, $this->carneId)['cantidad_recibida']);
        self::assertSame(3, $this->inventario->entradasDeProducto($this->carneId));
        self::assertSame([], $this->inventario->restauraciones);
        // Orden parcial cancelada: sin cuenta por pagar huerfana.
        self::assertNull($detalle['cuenta_por_pagar']);
    }

    public function testCancelarOrdenRecibidaLanza409(): void
    {
        $ordenId = $this->crearOrdenCarneYTortilla();
        $this->recibirTodo($ordenId);

        $this->expectException(ConflictException::class);
        $this->compras->cancelar($ordenId, 'ya no aplica', 'usuario1');
    }

    public function testPagarCuentaParcialYTotalConMoney(): void
    {
        $cuentaId = $this->crearCuentaPendiente('122.00');

        $parcial = $this->compras->pagarCuenta($cuentaId, '50.00', 'EFECTIVO', 'Primera parte', 'usuario1');
        self::assertSame('PARCIALMENTE_PAGADA', (string) $parcial['estado']);
        self::assertSame('50.00', (string) $parcial['monto_pagado']);
        self::assertNull($parcial['fecha_pago']);
        self::assertSame('72.00', (string) $parcial['saldo_pendiente']);

        $total = $this->compras->pagarCuenta($cuentaId, '72.00', 'TRANSFERENCIA', null, 'usuario1');
        self::assertSame('PAGADA', (string) $total['estado']);
        self::assertSame('122.00', (string) $total['monto_pagado']);
        self::assertNotNull($total['fecha_pago']);
        self::assertSame('0.00', (string) $total['saldo_pendiente']);
    }

    public function testPagarCuentaConMontoExcedidoLanza409(): void
    {
        $cuentaId = $this->crearCuentaPendiente('100.00');

        try {
            $this->compras->pagarCuenta($cuentaId, '100.01', 'EFECTIVO', null, 'usuario1');
            self::fail('Se esperaba ConflictException.');
        } catch (ConflictException $e) {
            self::assertSame(409, $e->status());
            self::assertSame('El monto excede el saldo pendiente (100.00).', $e->getMessage());
        }
    }

    public function testPagarCuentaYaPagadaLanza409(): void
    {
        $cuentaId = $this->crearCuentaPendiente('100.00');
        $this->compras->pagarCuenta($cuentaId, '100.00', 'EFECTIVO', null, 'usuario1');

        $this->expectException(ConflictException::class);
        $this->expectExceptionMessage('La cuenta ya está pagada.');
        $this->compras->pagarCuenta($cuentaId, '1.00', 'EFECTIVO', null, 'usuario1');
    }

    public function testPagoConCajaAbiertaRegistraGastoYVinculaElId(): void
    {
        $this->caja->sesionActiva = ['id' => new_id(), 'usuario_id' => 'usuario1'];
        $ordenId = $this->crearOrdenCarneYTortilla();
        $cuentaId = $this->crearCuentaDesdeOrden($ordenId);

        $cuenta = $this->compras->pagarCuenta($cuentaId, '122.00', 'EFECTIVO', null, 'usuario1');

        self::assertCount(1, $this->caja->gastos);
        self::assertSame('Pago proveedor Insumos del Norte: orden 1', $this->caja->gastos[0]['descripcion']);
        self::assertSame('122.00', $this->caja->gastos[0]['monto']);
        self::assertSame('MXN', $this->caja->gastos[0]['moneda']);
        self::assertSame('usuario1', $this->caja->gastos[0]['usuario_id']);
        self::assertSame($this->caja->gastos[0]['id'], (string) $cuenta['gasto_operativo_id']);
    }

    public function testPagoSinCajaAbiertaSeRegistraSinGasto(): void
    {
        $cuentaId = $this->crearCuentaPendiente('80.00');

        $cuenta = $this->compras->pagarCuenta($cuentaId, '80.00', 'TARJETA', 'Sin sesion de caja', 'usuario1');

        self::assertSame('PAGADA', (string) $cuenta['estado']);
        self::assertNull($cuenta['gasto_operativo_id']);
        self::assertSame([], $this->caja->gastos);

        // La auditoria documenta el pago sin caja.
        $audits = $this->db->query(
            "SELECT metadatos FROM registro_auditoria WHERE accion = 'CUENTA_PAGADA' AND entidad_id = :cuenta",
            ['cuenta' => $cuentaId]
        );
        self::assertCount(1, $audits);
        $metadatos = (array) json_decode((string) $audits[0]['metadatos'], true);
        self::assertTrue((bool) $metadatos['sin_caja']);
    }

    public function testCuentasPorPagarFiltroVencidas(): void
    {
        $vencidaId = $this->crearCuentaPendiente('50.00', ['fecha_vencimiento' => '2020-01-01 00:00:00']);
        $pagadaVencidaId = $this->crearCuentaPendiente('60.00', ['fecha_vencimiento' => '2020-01-01 00:00:00']);
        $this->db->execute(
            'UPDATE cuentas_por_pagar SET estado = :estado, fecha_pago = :fecha WHERE id = :id',
            ['estado' => 'PAGADA', 'fecha' => '2020-01-02 00:00:00', 'id' => $pagadaVencidaId]
        );
        $vigenteId = $this->crearCuentaPendiente('70.00');

        $vencidas = $this->compras->cuentasPorPagar(['vencidas' => true]);
        self::assertSame(1, $vencidas['total']);
        self::assertSame($vencidaId, (string) $vencidas['data'][0]['id']);

        $todas = $this->compras->cuentasPorPagar();
        self::assertSame(3, $todas['total']);

        $porEstado = $this->compras->cuentasPorPagar(['estado' => 'PENDIENTE']);
        self::assertSame(2, $porEstado['total']);
    }

    // ------------------------------------------------------------------
    // Helpers
    // ------------------------------------------------------------------

    /** Item de una orden por producto (el orden de items no es parte del contrato). @param array<string, mixed> $detalle @return array<string, mixed> */
    private function itemDe(array $detalle, string $productoId): array
    {
        foreach ($detalle['items'] as $item) {
            if ((string) $item['producto_id'] === $productoId) {
                return $item;
            }
        }
        self::fail(sprintf('La orden no tiene un item del producto %s.', $productoId));
    }

    private function recibirTodo(string $ordenId): array
    {
        $detalle = $this->compras->detalleOrden($ordenId);
        return $this->compras->recibir($ordenId, array_map(
            static fn (array $item): array => [
                'item_orden_id' => $item['id'],
                'cantidad_recibida' => (int) $item['cantidad_ordenada'],
            ],
            $detalle['items']
        ), null, 'usuario1');
    }

    private function crearOrdenCarneYTortilla(): string
    {
        return $this->compras->crearOrden($this->proveedorId, [
            ['producto_id' => $this->carneId, 'cantidad_ordenada' => 4, 'precio_unitario' => '25.50'],
            ['producto_id' => $this->tortillaId, 'cantidad_ordenada' => 2, 'precio_unitario' => '10.00'],
        ], 'Orden semanal', 'usuario1');
    }

    /** @param array<string, mixed> $sobrescribir */
    private function crearCuentaPendiente(string $monto, array $sobrescribir = []): string
    {
        $id = new_id();
        $this->db->execute(
            'INSERT INTO cuentas_por_pagar (id, proveedor_id, orden_compra_id, monto, monto_pagado, estado,'
            . ' fecha_emision, fecha_vencimiento, notas, creado_en)'
            . ' VALUES (:id, :proveedor_id, NULL, :monto, \'0.00\', \'PENDIENTE\', :fecha_emision, :fecha_vencimiento, NULL, :creado_en)',
            [
                'id' => $id,
                'proveedor_id' => $this->proveedorId,
                'monto' => $monto,
                'fecha_emision' => (string) ($sobrescribir['fecha_emision'] ?? '2026-01-01 00:00:00'),
                'fecha_vencimiento' => (string) ($sobrescribir['fecha_vencimiento'] ?? '2099-12-31 23:59:59'),
                'creado_en' => '2026-01-01 00:00:00',
            ]
        );
        return $id;
    }

    private function crearCuentaDesdeOrden(string $ordenId): string
    {
        $resultado = $this->recibirTodo($ordenId);
        self::assertNotNull($resultado['cuenta_id']);
        return (string) $resultado['cuenta_id'];
    }
}
