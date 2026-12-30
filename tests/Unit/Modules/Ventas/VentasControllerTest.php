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
use Cig\Core\Database\QueryBuilder;
use Cig\Core\NotFoundException;
use Cig\Core\Request;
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
use Cig\Modules\Ventas\VentasController;
use Cig\Modules\Ventas\VentasRepository;
use Cig\Modules\Ventas\VentasService;
use Cig\Security\AuditLogger;
use Cig\Security\PasswordHasher;
use Cig\Security\SessionManager;
use Cig\Tests\Support\DbHelper;
use Cig\Tests\Support\NegocioDb;
use PHPUnit\Framework\TestCase;

/**
 * Controller de Ventas: validacion 422 con errores ANIDADOS (items.N.campo),
 * 404 de detalle, forma JSON de las respuestas y flujo completo 201.
 */
final class VentasControllerTest extends TestCase
{
    private Config $config;
    private VentasController $controller;
    private CajaService $cajaService;
    private string $usuarioId;

    protected function setUp(): void
    {
        $db = NegocioDb::crear();
        $this->config = DbHelper::config();
        NegocioDb::seedCatalogo($db);
        $cajero = DbHelper::seedUsuario($db, $this->config, ['rol' => 'CAJERO', 'email' => 'cajero@cig.test']);
        $this->usuarioId = (string) $cajero['id'];
        $_SESSION = [
            'usuario' => ['id' => $this->usuarioId, 'email' => 'cajero@cig.test', 'nombre_completo' => 'Cajero', 'rol' => 'CAJERO'],
            '_last_activity' => time(),
        ];

        $qb = new QueryBuilder('sqlite');
        $audit = new AuditLogger($db, $this->config, new SessionManager($this->config));
        $catalogo = new CatalogoRepository($db, $qb);
        $inventario = new InventarioService($db, new InventarioRepository($db, $qb), $audit, $this->config);
        $clientes = new ClientesService($db, new ClientesRepository($db, $qb), $audit, $this->config);
        $mesas = new MesasRepository($db, $qb, $audit);
        $promociones = new PromocionesService($db, new PromocionesRepository($db, $qb), $catalogo, $audit);
        $ventasRepo = new VentasRepository($db, $qb);
        $cajaRepo = new CajaRepository($db, $qb, $ventasRepo);
        $this->cajaService = new CajaService($db, $cajaRepo, new PasswordHasher($this->config), $this->config, $audit);
        $pedidos = new PedidosService($db, new PedidosRepository($db, $qb), $catalogo, $audit);
        $service = new VentasService(
            $db,
            $ventasRepo,
            $cajaRepo,
            $catalogo,
            $inventario,
            $promociones,
            $clientes,
            $mesas,
            $pedidos,
            $this->config,
            $audit
        );
        $this->controller = new VentasController($service, new SessionManager($this->config));
        $this->cajaService->apertura('1000.00', '50.00', '17.25', $this->usuarioId);
    }

    protected function tearDown(): void
    {
        $_SESSION = [];
    }

    /**
     * @param array<string, mixed> $cuerpo
     */
    private function post(array $cuerpo): Request
    {
        return Request::make('POST', '/api/ventas', [], $cuerpo);
    }

    /**
     * @return array<string, mixed>
     */
    private function cuerpoValido(): array
    {
        return [
            'cliente_id' => null,
            'mesa_id' => null,
            'moneda' => 'MXN',
            'propina' => '0.00',
            'items' => [
                ['producto_id' => NegocioDb::PRODUCTO_REFRESCO, 'variante_id' => null, 'cantidad' => 2, 'modificador_ids' => [], 'notas' => null],
            ],
            'pagos' => [
                ['metodo' => 'EFECTIVO', 'moneda' => 'MXN', 'monto' => '100.00', 'monto_recibido' => '100.00', 'codigo_autorizacion' => null, 'folio_operacion' => null],
            ],
        ];
    }

    public function testStoreConItemsInvalidosDa422ConErroresAnidados(): void
    {
        $cuerpo = $this->cuerpoValido();
        $cuerpo['items'][0]['cantidad'] = 'abc';
        $cuerpo['pagos'][0]['metodo'] = 'CHEQUE';

        try {
            $this->controller->store($this->post($cuerpo), []);
            self::fail('Los datos invalidos deben dar 422.');
        } catch (ValidationException $e) {
            self::assertSame(422, $e->status());
            $errores = $e->errors();
            self::assertArrayHasKey('items.0.cantidad', $errores, 'clave anidada items.0.cantidad');
            self::assertArrayHasKey('pagos.0.metodo', $errores, 'clave anidada pagos.0.metodo');
        }
    }

    public function testStoreSinItemsNiPagosDa422(): void
    {
        $cuerpo = $this->cuerpoValido();
        unset($cuerpo['items'], $cuerpo['pagos'], $cuerpo['moneda']);

        try {
            $this->controller->store($this->post($cuerpo), []);
            self::fail('Faltan items, pagos y moneda.');
        } catch (ValidationException $e) {
            $errores = $e->errors();
            self::assertArrayHasKey('moneda', $errores);
            self::assertArrayHasKey('items', $errores);
            self::assertArrayHasKey('pagos', $errores);
        }
    }

    public function testStoreValidoDevuelve201ConLaFormaDelContrato(): void
    {
        $respuesta = $this->controller->store($this->post($this->cuerpoValido()), []);

        self::assertSame(201, $respuesta->status());
        $json = json_decode($respuesta->body(), true);
        self::assertArrayHasKey('data', $json);
        self::assertSame('Venta registrada.', $json['mensaje']);
        self::assertArrayHasKey('venta_id', $json['data']);
        self::assertArrayHasKey('numero_venta', $json['data']);
        self::assertSame('100.00', $json['data']['monto_total']);
        self::assertSame('13.79', $json['data']['monto_iva']);
        self::assertSame('0.00', $json['data']['cambio']);
        self::assertIsString($json['data']['venta_id']);
    }

    public function testShowInexistenteDa404(): void
    {
        $this->expectException(NotFoundException::class);
        $this->controller->show(Request::make('GET', '/api/ventas/ffffffffffff000000000000'), ['id' => 'ffffffffffff000000000000']);
    }

    public function testShowDevuelveDesglose(): void
    {
        $creada = $this->controller->store($this->post($this->cuerpoValido()), []);
        $ventaId = json_decode($creada->body(), true)['data']['venta_id'];

        $respuesta = $this->controller->show(Request::make('GET', '/api/ventas/' . $ventaId), ['id' => $ventaId]);
        self::assertSame(200, $respuesta->status());
        $data = json_decode($respuesta->body(), true)['data'];
        self::assertSame('COMPLETADA', $data['estado']);
        self::assertArrayHasKey('items', $data);
        self::assertArrayHasKey('pagos', $data);
        self::assertSame('Refresco', $data['items'][0]['nombre_producto']);
    }

    public function testAnularSinMotivoDa422(): void
    {
        try {
            $this->controller->anular($this->post([]), ['id' => 'x']);
            self::fail('Anular sin motivo debe dar 422.');
        } catch (ValidationException $e) {
            self::assertArrayHasKey('motivo', $e->errors());
        }
    }

    public function testIndexDevuelveFormaPaginada(): void
    {
        $this->controller->store($this->post($this->cuerpoValido()), []);
        $this->controller->store($this->post($this->cuerpoValido()), []);

        $respuesta = $this->controller->index(Request::make('GET', '/api/ventas', ['pagina' => '1']), []);
        self::assertSame(200, $respuesta->status());
        $json = json_decode($respuesta->body(), true);
        self::assertSame(2, $json['total']);
        self::assertSame(1, $json['pagina']);
        self::assertArrayHasKey('por_pagina', $json);
        self::assertCount(2, $json['data']);
    }
}

// La sesión debe iniciarse al CARGAR este archivo (los controladores leen el
// usuario autenticado con SessionManager).
if (session_status() !== PHP_SESSION_ACTIVE) {
    @session_start();
}
