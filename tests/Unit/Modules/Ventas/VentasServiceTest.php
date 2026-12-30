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

namespace Cig\Tests\Unit\Modules\Ventas;

use Cig\Core\Config;
use Cig\Core\ConflictException;
use Cig\Core\Database\DatabaseInterface;
use Cig\Core\Database\QueryBuilder;
use Cig\Core\NotFoundException;
use Cig\Core\ValidationException;
use Cig\Modules\Caja\CajaRepository;
use Cig\Modules\Caja\CajaService;
use Cig\Modules\Catalogo\CatalogoRepository;
use Cig\Modules\Clientes\ClientesRepository;
use Cig\Modules\Clientes\ClientesService;
use Cig\Modules\Inventario\InventarioRepository;
use Cig\Modules\Inventario\InventarioService;
use Cig\Modules\Mesas\MesasRepository;
use Cig\Modules\Pedidos\PedidosRepository;
use Cig\Modules\Pedidos\PedidosService;
use Cig\Modules\Promociones\PromocionesRepository;
use Cig\Modules\Promociones\PromocionesService;
use Cig\Modules\Ventas\VentasRepository;
use Cig\Modules\Ventas\VentasService;
use Cig\Security\AuditLogger;
use Cig\Security\PasswordHasher;
use Cig\Security\SessionManager;
use Cig\Tests\Support\DbHelper;
use Cig\Tests\Support\NegocioDb;
use PHPUnit\Framework\TestCase;

/**
 * LA TRANSACCION MAESTRA: pruebas de VentasService sobre SQLite en memoria
 * con las MIGRACIONES REALES (FK activas) y el grafo REAL de contratos de la
 * seccion 7 (Catalogo, Inventario, Promociones, Clientes, Mesas y mis
 * propios Caja/Pedidos): integracion completa del flujo de venta.
 */
final class VentasServiceTest extends TestCase
{
    private DatabaseInterface $db;
    private Config $config;
    private VentasService $service;
    private VentasRepository $ventasRepo;
    private CajaService $cajaService;
    /** @var array<string, mixed> */
    private array $cajero;
    private string $usuarioId;

    protected function setUp(): void
    {
        $this->db = NegocioDb::crear();
        $this->config = DbHelper::config();
        NegocioDb::seedCatalogo($this->db);
        $this->cajero = DbHelper::seedUsuario($this->db, $this->config, [
            'rol' => 'CAJERO',
            'email' => 'cajero@cig.test',
        ]);
        $this->usuarioId = (string) $this->cajero['id'];
        // Sesion del cajero: el AuditLogger escribe registro_auditoria con
        // usuario_id real (FK a usuarios; 'SISTEMA' no existiria).
        $_SESSION = [
            'usuario' => [
                'id' => $this->usuarioId,
                'email' => 'cajero@cig.test',
                'nombre_completo' => 'Cajero de Prueba',
                'rol' => 'CAJERO',
            ],
            '_last_activity' => time(),
        ];
        $this->armarServicio();
    }

    protected function tearDown(): void
    {
        $_SESSION = [];
    }

    /**
     * Cuerpo base de venta: 2 refrescos de 50.00 = 100.00 MXN con IVA
     * incluido (iva = 100 * 16/116 = 13.79) pagados en efectivo exacto.
     *
     * @param array<string, mixed> $sobrescribir
     * @return array<string, mixed>
     */
    private function ventaBase(array $sobrescribir = []): array
    {
        return array_merge([
            'cliente_id' => null,
            'mesa_id' => null,
            'moneda' => 'MXN',
            'propina' => '0.00',
            'promocion_id' => null,
            'descuento' => null,
            'crear_pedido' => false,
            'items' => [
                [
                    'producto_id' => NegocioDb::PRODUCTO_REFRESCO,
                    'variante_id' => null,
                    'cantidad' => 2,
                    'modificador_ids' => [],
                    'notas' => null,
                ],
            ],
            'pagos' => [
                [
                    'metodo' => 'EFECTIVO',
                    'moneda' => 'MXN',
                    'monto' => '100.00',
                    'monto_recibido' => '100.00',
                    'codigo_autorizacion' => null,
                    'folio_operacion' => null,
                ],
            ],
        ], $sobrescribir);
    }

    private function abrirCaja(): void
    {
        $this->cajaService->apertura('1000.00', '50.00', '17.25', $this->usuarioId);
    }

    /** @return int stock_general actual del refresco */
    private function stockRefresco(): int
    {
        return (int) $this->db->scalar(
            'SELECT stock_general FROM productos WHERE id = :id',
            ['id' => NegocioDb::PRODUCTO_REFRESCO]
        );
    }

    // =========================================================================
    // Camino feliz y totales Money exactos
    // =========================================================================

    public function testVentaSimpleEfectivoExacto(): void
    {
        $this->abrirCaja();
        $resultado = $this->service->registrar($this->ventaBase(), $this->usuarioId);

        self::assertSame('100.00', $resultado['monto_subtotal']);
        self::assertSame('0.00', $resultado['monto_descuento']);
        self::assertSame('13.79', $resultado['monto_iva'], 'IVA incluido: 100 * 16/116 = 13.79');
        self::assertSame('100.00', $resultado['monto_total']);
        self::assertSame('0.00', $resultado['cambio']);
        self::assertSame(1, $resultado['numero_venta']);
        self::assertArrayNotHasKey('puntos_ganados', $resultado, 'sin cliente no hay puntos');
        self::assertArrayNotHasKey('pedido_id', $resultado, 'sin crear_pedido no hay pedido');

        $venta = $this->ventasRepo->porId($resultado['venta_id']);
        self::assertNotNull($venta);
        self::assertSame('COMPLETADA', (string) $venta['estado']);
        self::assertSame('100.00', (string) $venta['monto_total']);
        self::assertCount(1, $venta['items']);
        self::assertSame('50.00', (string) $venta['items'][0]['precio_unitario_congelado']);
        self::assertSame('100.00', (string) $venta['items'][0]['subtotal']);
        self::assertSame('Refresco', (string) $venta['items'][0]['nombre_producto']);
        self::assertCount(1, $venta['pagos']);

        // La salida de inventario corrio dentro de la transaccion (contrato
        // real de InventarioService): stock 100 -> 98 y movimiento SALIDA.
        self::assertSame(98, $this->stockRefresco());
        $movimiento = $this->db->queryOne(
            'SELECT * FROM movimientos_inventario WHERE referencia_tipo = :tipo AND referencia_id = :ref',
            ['tipo' => 'VENTA', 'ref' => $resultado['venta_id']]
        );
        self::assertNotNull($movimiento);
        self::assertSame('SALIDA', (string) $movimiento['tipo']);
        self::assertSame('2', (string) $movimiento['cantidad']);
        self::assertSame(100, (int) $movimiento['stock_antes']);
        self::assertSame(98, (int) $movimiento['stock_despues']);
    }

    public function testVentaConVarianteYModificadoresCongelaPrecio(): void
    {
        $this->abrirCaja();
        // Hamburguesa 95.00 + Doble 25.00 + Tocino 15.00 = 135.00.
        $datos = $this->ventaBase([
            'items' => [
                [
                    'producto_id' => NegocioDb::PRODUCTO_HAMBURGUESA,
                    'variante_id' => NegocioDb::VARIANTE_DOBLE,
                    'cantidad' => 1,
                    'modificador_ids' => [NegocioDb::MOD_TOCINO],
                    'notas' => 'sin cebolla',
                ],
            ],
            'pagos' => [
                ['metodo' => 'EFECTIVO', 'moneda' => 'MXN', 'monto' => '135.00', 'monto_recibido' => '135.00', 'codigo_autorizacion' => null, 'folio_operacion' => null],
            ],
        ]);
        $resultado = $this->service->registrar($datos, $this->usuarioId);

        self::assertSame('135.00', $resultado['monto_subtotal']);
        self::assertSame('18.62', $resultado['monto_iva'], '135 * 16/116 = 18.62');
        self::assertSame('135.00', $resultado['monto_total']);

        $venta = $this->ventasRepo->porId($resultado['venta_id']);
        self::assertSame('135.00', (string) $venta['items'][0]['precio_unitario_congelado']);
        self::assertSame('Doble', (string) $venta['items'][0]['nombre_variante']);
        self::assertCount(1, $venta['items'][0]['modificadores']);
        $modificador = $venta['items'][0]['modificadores'][0];
        self::assertSame(NegocioDb::MOD_TOCINO, (string) $modificador['modificador_id_original']);
        self::assertSame('Tocino', (string) $modificador['nombre_modificador_copia']);
        self::assertSame('15.00', (string) $modificador['precio_cobrado_copia']);
    }

    public function testVentaTresPagosMixtosMxnUsdConConversion(): void
    {
        $this->abrirCaja();
        // Hamburguesa con tocino y queso (120.00) + refresco (50.00) = 170.00 MXN.
        $datos = $this->ventaBase([
            'items' => [
                [
                    'producto_id' => NegocioDb::PRODUCTO_HAMBURGUESA,
                    'variante_id' => null,
                    'cantidad' => 1,
                    'modificador_ids' => [NegocioDb::MOD_TOCINO, NegocioDb::MOD_QUESO],
                    'notas' => null,
                ],
                [
                    'producto_id' => NegocioDb::PRODUCTO_REFRESCO,
                    'variante_id' => null,
                    'cantidad' => 1,
                    'modificador_ids' => [],
                    'notas' => null,
                ],
            ],
            'pagos' => [
                // 101.00 MXN + 2.00 USD * 17.25 + 2.00 USD * 17.25 = 170.00 exacto.
                ['metodo' => 'EFECTIVO', 'moneda' => 'MXN', 'monto' => '101.00', 'monto_recibido' => '150.00', 'codigo_autorizacion' => null, 'folio_operacion' => null],
                ['metodo' => 'EFECTIVO', 'moneda' => 'USD', 'monto' => '2.00', 'monto_recibido' => null, 'codigo_autorizacion' => null, 'folio_operacion' => null],
                ['metodo' => 'EFECTIVO', 'moneda' => 'USD', 'monto' => '2.00', 'monto_recibido' => null, 'codigo_autorizacion' => null, 'folio_operacion' => null],
            ],
        ]);
        $resultado = $this->service->registrar($datos, $this->usuarioId);

        self::assertSame('170.00', $resultado['monto_total']);
        self::assertSame('49.00', $resultado['cambio'], 'cambio del pago en efectivo MXN: 150 - 101');

        $venta = $this->ventasRepo->porId($resultado['venta_id']);
        self::assertCount(3, $venta['pagos']);
        $usd = array_values(array_filter($venta['pagos'], static fn (array $p): bool => (string) $p['moneda'] === 'USD'));
        self::assertCount(2, $usd);
        self::assertSame('2.00', (string) $usd[0]['monto_pagado']);
        self::assertSame('0.00', (string) $usd[0]['cambio'], 'recibido ausente = cobro exacto');
    }

    public function testVentaEnUsdUsaTipoDeCambioDeLaCaja(): void
    {
        $this->abrirCaja();
        // Bruto 100.00 MXN -> venta USD: 100 / 17.25 = 5.80 (HALF_UP).
        $datos = $this->ventaBase([
            'moneda' => 'USD',
            'pagos' => [
                // 34.50 MXN / 17.25 = 2.00 USD + 3.80 USD = 5.80 exacto.
                ['metodo' => 'EFECTIVO', 'moneda' => 'MXN', 'monto' => '34.50', 'monto_recibido' => '34.50', 'codigo_autorizacion' => null, 'folio_operacion' => null],
                ['metodo' => 'EFECTIVO', 'moneda' => 'USD', 'monto' => '3.80', 'monto_recibido' => null, 'codigo_autorizacion' => null, 'folio_operacion' => null],
            ],
        ]);
        $resultado = $this->service->registrar($datos, $this->usuarioId);

        self::assertSame('5.80', $resultado['monto_subtotal']);
        self::assertSame('0.80', $resultado['monto_iva'], '5.80 * 16/116 = 0.80');
        self::assertSame('5.80', $resultado['monto_total']);

        $venta = $this->ventasRepo->porId($resultado['venta_id']);
        self::assertSame('USD', (string) $venta['moneda']);
        self::assertSame('17.25', (string) $venta['tipo_cambio'], 'la venta USD congela el tipo de cambio de la caja');
    }

    public function testCambioCorrectoConRecibidoMayor(): void
    {
        $this->abrirCaja();
        $datos = $this->ventaBase([
            'pagos' => [
                ['metodo' => 'EFECTIVO', 'moneda' => 'MXN', 'monto' => '100.00', 'monto_recibido' => '500.00', 'codigo_autorizacion' => null, 'folio_operacion' => null],
            ],
        ]);
        $resultado = $this->service->registrar($datos, $this->usuarioId);
        self::assertSame('400.00', $resultado['cambio']);

        $venta = $this->ventasRepo->porId($resultado['venta_id']);
        self::assertSame('400.00', (string) $venta['pagos'][0]['cambio']);
    }

    public function testFoliosConsecutivosSinDuplicar(): void
    {
        $this->abrirCaja();
        $primera = $this->service->registrar($this->ventaBase(), $this->usuarioId);
        $segunda = $this->service->registrar($this->ventaBase(), $this->usuarioId);
        self::assertSame(1, $primera['numero_venta']);
        self::assertSame(2, $segunda['numero_venta']);
    }

    public function testPropinaSumaAlTotalDespuesDelIva(): void
    {
        $this->abrirCaja();
        $datos = $this->ventaBase([
            'propina' => '15.00',
            'pagos' => [
                ['metodo' => 'EFECTIVO', 'moneda' => 'MXN', 'monto' => '115.00', 'monto_recibido' => '115.00', 'codigo_autorizacion' => null, 'folio_operacion' => null],
            ],
        ]);
        $resultado = $this->service->registrar($datos, $this->usuarioId);

        self::assertSame('13.79', $resultado['monto_iva'], 'el IVA no cambia por la propina');
        self::assertSame('115.00', $resultado['monto_total'], 'total = base 100.00 + propina 15.00');

        $propina = $this->db->queryOne('SELECT * FROM propinas WHERE venta_id = :venta', ['venta' => $resultado['venta_id']]);
        self::assertNotNull($propina);
        self::assertSame('15.00', (string) $propina['monto']);
        self::assertSame('MXN', (string) $propina['moneda']);
        self::assertSame('VENTA', (string) $propina['origen']);
        self::assertSame($this->usuarioId, (string) $propina['usuario_id']);
    }

    public function testPuntosDelClienteConMontoExacto(): void
    {
        $this->abrirCaja();
        NegocioDb::seedProgramaLealtad($this->db);
        $clienteId = NegocioDb::seedCliente($this->db);
        $resultado = $this->service->registrar($this->ventaBase(['cliente_id' => $clienteId]), $this->usuarioId);

        // Contrato real de ClientesService: 1 punto por moneda sobre 100.00.
        $cliente = $this->db->queryOne('SELECT puntos, nivel FROM clientes WHERE id = :id', ['id' => $clienteId]);
        self::assertSame(100, (int) $cliente['puntos']);
        self::assertSame('BRONCE', (string) $cliente['nivel']);
        $historial = $this->db->queryOne(
            'SELECT * FROM historial_clientes WHERE cliente_id = :id AND tipo_evento = :tipo',
            ['id' => $clienteId, 'tipo' => 'COMPRA']
        );
        self::assertNotNull($historial, 'acumularPuntos dejo historial COMPRA con la marca de la venta');
        self::assertStringContainsString($resultado['venta_id'], (string) $historial['descripcion']);
    }

    public function testCobroLiberaMesaYGeneraPedidoPos(): void
    {
        $this->abrirCaja();
        $mesaId = NegocioDb::seedMesa($this->db, 'OCUPADA');
        $datos = $this->ventaBase(['mesa_id' => $mesaId, 'crear_pedido' => true]);
        $resultado = $this->service->registrar($datos, $this->usuarioId);

        // Contrato real de MesasRepository: el cobro liberó la mesa.
        $mesa = $this->db->queryOne('SELECT estado FROM mesas WHERE id = :id', ['id' => $mesaId]);
        self::assertSame('DISPONIBLE', (string) $mesa['estado']);

        self::assertArrayHasKey('pedido_id', $resultado);
        $pedido = $this->db->queryOne('SELECT * FROM pedidos WHERE id = :id', ['id' => $resultado['pedido_id']]);
        self::assertNotNull($pedido);
        self::assertSame($resultado['venta_id'], (string) $pedido['venta_id']);
        self::assertSame('POS', (string) $pedido['canal']);
        self::assertSame('LOCAL', (string) $pedido['modalidad']);
        self::assertSame('PENDIENTE', (string) $pedido['estado']);

        $items = $this->db->query('SELECT * FROM items_pedido WHERE pedido_id = :id', ['id' => $resultado['pedido_id']]);
        self::assertCount(1, $items);
        self::assertSame(NegocioDb::PRODUCTO_REFRESCO, (string) $items[0]['producto_id']);
        self::assertSame(2, (int) $items[0]['cantidad']);
        self::assertSame('50.00', (string) $items[0]['precio_unitario']);
    }

    // =========================================================================
    // Descuentos: promocion y manual
    // =========================================================================

    public function testPromocionAplicaDescuento(): void
    {
        $promoId = NegocioDb::seedPromocion($this->db, NegocioDb::PRODUCTO_REFRESCO, '20.00');

        $this->abrirCaja();
        $datos = $this->ventaBase([
            'promocion_id' => $promoId,
            'pagos' => [
                ['metodo' => 'EFECTIVO', 'moneda' => 'MXN', 'monto' => '80.00', 'monto_recibido' => '80.00', 'codigo_autorizacion' => null, 'folio_operacion' => null],
            ],
        ]);
        $resultado = $this->service->registrar($datos, $this->usuarioId);

        self::assertSame('20.00', $resultado['monto_descuento'], '20% de 100.00');
        self::assertSame('80.00', $resultado['monto_subtotal'], 'neto tras descuento');
        self::assertSame('11.03', $resultado['monto_iva'], '80 * 16/116 = 11.03');
        self::assertSame('80.00', $resultado['monto_total']);

        $descuento = $this->db->queryOne('SELECT * FROM descuentos_aplicados WHERE venta_id = :venta', ['venta' => $resultado['venta_id']]);
        self::assertNotNull($descuento);
        self::assertSame('PROMOCION', (string) $descuento['tipo']);
        self::assertSame($promoId, (string) $descuento['promocion_id']);
        self::assertSame('20.00', (string) $descuento['monto']);
        self::assertNull($descuento['autorizado_por_id']);
    }

    public function testPromocionNoAplicableBloqueaLaVenta(): void
    {
        // La promocion aplica a la hamburguesa pero la venta lleva refrescos.
        $promoId = NegocioDb::seedPromocion($this->db, NegocioDb::PRODUCTO_HAMBURGUESA, '20.00');

        $this->abrirCaja();
        $datos = $this->ventaBase(['promocion_id' => $promoId]);

        try {
            $this->service->registrar($datos, $this->usuarioId);
            self::fail('La promocion no aplicable debio bloquear la venta.');
        } catch (ValidationException $e) {
            self::assertSame(422, $e->status());
            self::assertSame('La promoción no es aplicable a estos productos.', $e->getMessage());
        }
    }

    public function testDescuentoManualSeAplicaConMotivo(): void
    {
        $this->abrirCaja();
        $datos = $this->ventaBase([
            'descuento' => ['monto' => '10.00', 'motivo' => 'Cortesía'],
            'pagos' => [
                ['metodo' => 'EFECTIVO', 'moneda' => 'MXN', 'monto' => '90.00', 'monto_recibido' => '90.00', 'codigo_autorizacion' => null, 'folio_operacion' => null],
            ],
        ]);
        $resultado = $this->service->registrar($datos, $this->usuarioId);

        self::assertSame('10.00', $resultado['monto_descuento']);
        self::assertSame('90.00', $resultado['monto_subtotal']);
        self::assertSame('12.41', $resultado['monto_iva'], '90 * 16/116 = 12.41');
        self::assertSame('90.00', $resultado['monto_total']);

        $descuento = $this->db->queryOne('SELECT * FROM descuentos_aplicados WHERE venta_id = :venta', ['venta' => $resultado['venta_id']]);
        self::assertNotNull($descuento);
        self::assertSame('MANUAL', (string) $descuento['tipo']);
        self::assertSame('Cortesía', (string) $descuento['motivo']);
        self::assertNull($descuento['autorizado_por_id'], 'la autorizacion por contrasena vive en el cierre/gerencia, el registro queda auditado');
    }

    public function testDescuentoManualSinMotivoRechazado(): void
    {
        $this->abrirCaja();
        $datos = $this->ventaBase(['descuento' => ['monto' => '10.00', 'motivo' => '']]);
        $this->expectException(ValidationException::class);
        $this->expectExceptionMessage('El motivo del descuento es obligatorio.');
        $this->service->registrar($datos, $this->usuarioId);
    }

    public function testDescuentoQueExcedeSubtotalRechazado(): void
    {
        $this->abrirCaja();
        $datos = $this->ventaBase(['descuento' => ['monto' => '100.01', 'motivo' => 'Error de captura']]);
        $this->expectException(ValidationException::class);
        $this->expectExceptionMessage('El descuento no puede exceder el subtotal de la venta.');
        $this->service->registrar($datos, $this->usuarioId);
    }

    // =========================================================================
    // Validaciones de items y pagos (422/404/409)
    // =========================================================================

    public function testSinCajaAbiertaDa409(): void
    {
        try {
            $this->service->registrar($this->ventaBase(), $this->usuarioId);
            self::fail('Sin caja abierta la venta debe fallar con 409.');
        } catch (ConflictException $e) {
            self::assertSame(409, $e->status());
            self::assertSame('Debe abrir caja antes de registrar ventas.', $e->getMessage());
        }
        self::assertSame(0, (int) $this->db->scalar('SELECT COUNT(*) FROM ventas'));
    }

    public function testMasDeTresPagosRechazado(): void
    {
        $this->abrirCaja();
        $pago = static fn (string $monto): array => [
            'metodo' => 'EFECTIVO', 'moneda' => 'MXN', 'monto' => $monto, 'monto_recibido' => $monto,
            'codigo_autorizacion' => null, 'folio_operacion' => null,
        ];
        $datos = $this->ventaBase(['pagos' => [$pago('25.00'), $pago('25.00'), $pago('25.00'), $pago('25.00')]]);

        try {
            $this->service->registrar($datos, $this->usuarioId);
            self::fail('Mas de 3 pagos debe fallar con 422.');
        } catch (ValidationException $e) {
            self::assertSame(422, $e->status());
            self::assertSame('Máximo 3 pagos por venta.', $e->getMessage());
        }
    }

    public function testGrupoObligatorioSinSeleccion(): void
    {
        $this->abrirCaja();
        $datos = $this->ventaBase([
            'items' => [
                ['producto_id' => NegocioDb::PRODUCTO_HAMBURGUESA, 'variante_id' => null, 'cantidad' => 1, 'modificador_ids' => [], 'notas' => null],
            ],
            'pagos' => [
                ['metodo' => 'EFECTIVO', 'moneda' => 'MXN', 'monto' => '95.00', 'monto_recibido' => '95.00', 'codigo_autorizacion' => null, 'folio_operacion' => null],
            ],
        ]);
        try {
            $this->service->registrar($datos, $this->usuarioId);
            self::fail('El grupo obligatorio sin seleccion debe fallar.');
        } catch (ValidationException $e) {
            self::assertSame('El grupo Extras es obligatorio.', $e->getMessage());
        }
    }

    public function testMaxSeleccionExcedido(): void
    {
        $this->abrirCaja();
        $datos = $this->ventaBase([
            'items' => [
                [
                    'producto_id' => NegocioDb::PRODUCTO_HAMBURGUESA,
                    'variante_id' => null,
                    'cantidad' => 1,
                    // Extras (obligatorio) satisfecho con tocino; Salsas (max 1)
                    // recibe dos seleccionados.
                    'modificador_ids' => [NegocioDb::MOD_TOCINO, NegocioDb::MOD_SALSA, NegocioDb::MOD_CHIPOTLE],
                    'notas' => null,
                ],
            ],
        ]);
        try {
            $this->service->registrar($datos, $this->usuarioId);
            self::fail('Exceder max_seleccion debe fallar.');
        } catch (ValidationException $e) {
            self::assertSame('El grupo Salsas admite como máximo 1 modificadores.', $e->getMessage());
        }
    }

    public function testModificadorAjenoAlProductoRechazado(): void
    {
        $this->abrirCaja();
        $datos = $this->ventaBase([
            'items' => [
                [
                    'producto_id' => NegocioDb::PRODUCTO_REFRESCO,
                    'variante_id' => null,
                    'cantidad' => 1,
                    'modificador_ids' => [NegocioDb::MOD_TOCINO],
                    'notas' => null,
                ],
            ],
        ]);
        $this->expectException(ValidationException::class);
        $this->expectExceptionMessage('no pertenece a ninguno de los grupos del producto');
        $this->service->registrar($datos, $this->usuarioId);
    }

    public function testProductoInexistenteDa404(): void
    {
        $this->abrirCaja();
        $datos = $this->ventaBase([
            'items' => [
                ['producto_id' => 'ffffffffff0000000000ffff', 'variante_id' => null, 'cantidad' => 1, 'modificador_ids' => [], 'notas' => null],
            ],
        ]);
        try {
            $this->service->registrar($datos, $this->usuarioId);
            self::fail('Producto inexistente debe fallar con 404.');
        } catch (NotFoundException $e) {
            self::assertSame(404, $e->status());
        }
    }

    public function testPagoInsuficienteRechazado(): void
    {
        $this->abrirCaja();
        $datos = $this->ventaBase([
            'pagos' => [
                ['metodo' => 'EFECTIVO', 'moneda' => 'MXN', 'monto' => '150.00', 'monto_recibido' => '150.00', 'codigo_autorizacion' => null, 'folio_operacion' => null],
            ],
        ]);
        try {
            $this->service->registrar($datos, $this->usuarioId);
            self::fail('La suma de pagos distinta al total debe fallar.');
        } catch (ValidationException $e) {
            self::assertSame(422, $e->status());
            self::assertSame('La suma de los pagos (150.00) no cubre exactamente el total (100.00).', $e->getMessage());
        }
    }

    public function testPagoEfectivoConRecibidoMenorRechazado(): void
    {
        $this->abrirCaja();
        $datos = $this->ventaBase([
            'pagos' => [
                ['metodo' => 'EFECTIVO', 'moneda' => 'MXN', 'monto' => '100.00', 'monto_recibido' => '99.00', 'codigo_autorizacion' => null, 'folio_operacion' => null],
            ],
        ]);
        $this->expectException(ValidationException::class);
        $this->expectExceptionMessage('El monto recibido no puede ser menor al monto a cobrar.');
        $this->service->registrar($datos, $this->usuarioId);
    }

    public function testTarjetaSinCodigoAutorizacionRechazada(): void
    {
        $this->abrirCaja();
        $datos = $this->ventaBase([
            'pagos' => [
                ['metodo' => 'TARJETA', 'moneda' => 'MXN', 'monto' => '100.00', 'monto_recibido' => null, 'codigo_autorizacion' => null, 'folio_operacion' => null],
            ],
        ]);
        $this->expectException(ValidationException::class);
        $this->expectExceptionMessage('Los pagos con TARJETA requieren el código de autorización.');
        $this->service->registrar($datos, $this->usuarioId);
    }

    public function testTransferenciaSinFolioRechazada(): void
    {
        $this->abrirCaja();
        $datos = $this->ventaBase([
            'pagos' => [
                ['metodo' => 'TRANSFERENCIA', 'moneda' => 'MXN', 'monto' => '100.00', 'monto_recibido' => null, 'codigo_autorizacion' => null, 'folio_operacion' => ''],
            ],
        ]);
        $this->expectException(ValidationException::class);
        $this->expectExceptionMessage('Los pagos por TRANSFERENCIA requieren el folio de operación.');
        $this->service->registrar($datos, $this->usuarioId);
    }

    public function testPagoElectronicoConRecibidoDistintoRechazado(): void
    {
        $this->abrirCaja();
        $datos = $this->ventaBase([
            'pagos' => [
                ['metodo' => 'TARJETA', 'moneda' => 'MXN', 'monto' => '100.00', 'monto_recibido' => '150.00', 'codigo_autorizacion' => 'AUTH-1', 'folio_operacion' => null],
            ],
        ]);
        $this->expectException(ValidationException::class);
        $this->expectExceptionMessage('Los pagos electrónicos deben cobrar el monto exacto.');
        $this->service->registrar($datos, $this->usuarioId);
    }

    public function testItemsVaciosRechazados(): void
    {
        $this->abrirCaja();
        $this->expectException(ValidationException::class);
        $this->expectExceptionMessage('La venta no contiene productos.');
        $this->service->registrar($this->ventaBase(['items' => []]), $this->usuarioId);
    }

    // =========================================================================
    // Inventario y rollback real
    // =========================================================================

    public function testStockInsuficienteRevientaLaVentaYRollbackReal(): void
    {
        // Stock real insuficiente: el InventarioService real lanza
        // ConflictException DENTRO de la transaccion de la venta.
        $this->db->execute(
            'UPDATE productos SET stock_general = 1 WHERE id = :id',
            ['id' => NegocioDb::PRODUCTO_REFRESCO]
        );
        $this->abrirCaja();

        try {
            $this->service->registrar($this->ventaBase(), $this->usuarioId);
            self::fail('El stock insuficiente debe abortar la venta.');
        } catch (ConflictException $e) {
            self::assertSame(409, $e->status());
            self::assertSame('Stock insuficiente de Refresco: disponible 1, requerido 2.', $e->getMessage());
        }

        // ROLLBACK REAL: no queda venta parcial alguna.
        self::assertSame(0, (int) $this->db->scalar('SELECT COUNT(*) FROM ventas'));
        self::assertSame(0, (int) $this->db->scalar('SELECT COUNT(*) FROM items_venta'));
        self::assertSame(0, (int) $this->db->scalar('SELECT COUNT(*) FROM pagos_venta'));
        self::assertSame(0, (int) $this->db->scalar('SELECT COUNT(*) FROM propinas'));
        self::assertSame(0, (int) $this->db->scalar('SELECT COUNT(*) FROM descuentos_aplicados'));
    }

    // =========================================================================
    // Anulacion
    // =========================================================================

    public function testAnulacionRestauraInventarioYDeshacePuntos(): void
    {
        $this->abrirCaja();
        NegocioDb::seedProgramaLealtad($this->db);
        $clienteId = NegocioDb::seedCliente($this->db);
        $resultado = $this->service->registrar($this->ventaBase(['cliente_id' => $clienteId]), $this->usuarioId);
        self::assertSame(98, $this->stockRefresco());
        self::assertSame(100, (int) $this->db->scalar('SELECT puntos FROM clientes WHERE id = :id', ['id' => $clienteId]));

        $this->service->anular($resultado['venta_id'], 'Error de captura', $this->usuarioId);

        $venta = $this->ventasRepo->find($resultado['venta_id']);
        self::assertSame('ANULADA', (string) $venta['estado']);

        // Inventario restaurado (ENTRADA espejo) y puntos devueltos.
        self::assertSame(100, $this->stockRefresco());
        $entrada = $this->db->queryOne(
            'SELECT * FROM movimientos_inventario WHERE referencia_tipo = :tipo AND referencia_id = :ref AND tipo = :t',
            ['tipo' => 'VENTA', 'ref' => $resultado['venta_id'], 't' => 'ENTRADA']
        );
        self::assertNotNull($entrada);
        self::assertSame(0, (int) $this->db->scalar('SELECT puntos FROM clientes WHERE id = :id', ['id' => $clienteId]));

        $auditoria = $this->db->queryOne(
            'SELECT * FROM registro_auditoria WHERE accion = :accion AND entidad_id = :id',
            ['accion' => 'VENTA_ANULADA', 'id' => $resultado['venta_id']]
        );
        self::assertNotNull($auditoria);
    }

    public function testAnularVentaDeCajaCerradaDa409(): void
    {
        $this->abrirCaja();
        $resultado = $this->service->registrar($this->ventaBase(), $this->usuarioId);
        // Esperado MXN = 1000 de apertura + 100 de la venta en efectivo.
        $this->cajaService->cierre('1100.00', '50.00', null, null, $this->usuarioId);

        try {
            $this->service->anular($resultado['venta_id'], 'Tarde', $this->usuarioId);
            self::fail('Anular una venta de caja cerrada debe fallar.');
        } catch (ConflictException $e) {
            self::assertSame(409, $e->status());
            self::assertSame('No se puede anular una venta de una caja ya cerrada.', $e->getMessage());
        }
    }

    public function testAnularDosVecesDa409(): void
    {
        $this->abrirCaja();
        $resultado = $this->service->registrar($this->ventaBase(), $this->usuarioId);
        $this->service->anular($resultado['venta_id'], 'Primera', $this->usuarioId);

        try {
            $this->service->anular($resultado['venta_id'], 'Segunda', $this->usuarioId);
            self::fail('Anular dos veces debe fallar.');
        } catch (ConflictException $e) {
            self::assertSame('La venta ya está anulada.', $e->getMessage());
        }
    }

    public function testAnularVentaInexistenteDa404(): void
    {
        $this->expectException(NotFoundException::class);
        $this->service->anular('ffffffffffff000000000000', 'Motivo', $this->usuarioId);
    }

    // =========================================================================
    // Listado y detalle
    // =========================================================================

    public function testListadoFiltraPorEstado(): void
    {
        $this->abrirCaja();
        $primera = $this->service->registrar($this->ventaBase(), $this->usuarioId);
        $this->service->registrar($this->ventaBase(), $this->usuarioId);
        $this->service->anular($primera['venta_id'], 'Prueba', $this->usuarioId);

        $todas = $this->service->listado([]);
        self::assertSame(2, $todas['total']);

        $anuladas = $this->service->listado(['estado' => 'ANULADA']);
        self::assertSame(1, $anuladas['total']);
        self::assertSame('ANULADA', (string) $anuladas['rows'][0]['estado']);

        $detalle = $this->service->detalle($primera['venta_id']);
        self::assertSame('ANULADA', (string) $detalle['estado']);
        self::assertArrayHasKey('items', $detalle);
        self::assertArrayHasKey('pagos', $detalle);
        self::assertArrayHasKey('descuentos', $detalle);
    }

    /**
     * Grafo REAL de dependencias: contratos de la seccion 7 tal como los
     * registran los bindings de produccion.
     */
    private function armarServicio(): void
    {
        $qb = new QueryBuilder('sqlite');
        $audit = new AuditLogger($this->db, $this->config, new SessionManager($this->config));
        $catalogo = new CatalogoRepository($this->db, $qb);
        $inventario = new InventarioService($this->db, new InventarioRepository($this->db, $qb), $audit, $this->config);
        $clientes = new ClientesService($this->db, new ClientesRepository($this->db, $qb), $audit, $this->config);
        $mesas = new MesasRepository($this->db, $qb, $audit);
        $promociones = new PromocionesService($this->db, new PromocionesRepository($this->db, $qb), $catalogo, $audit);

        $this->ventasRepo = new VentasRepository($this->db, $qb);
        $cajaRepo = new CajaRepository($this->db, $qb, $this->ventasRepo);
        $this->cajaService = new CajaService($this->db, $cajaRepo, new PasswordHasher($this->config), $this->config, $audit);
        $pedidosService = new PedidosService($this->db, new PedidosRepository($this->db, $qb), $catalogo, $audit);

        $this->service = new VentasService(
            $this->db,
            $this->ventasRepo,
            $cajaRepo,
            $catalogo,
            $inventario,
            $promociones,
            $clientes,
            $mesas,
            $pedidosService,
            $this->config,
            $audit
        );
    }
}

// La sesión debe iniciarse al CARGAR este archivo: PHPUnit imprime su
// encabezado después de cargar las clases de prueba y, una vez enviada la
// salida, el SessionManager del AuditLogger ya no podría arrancarla.
if (session_status() !== PHP_SESSION_ACTIVE) {
    @session_start();
}
