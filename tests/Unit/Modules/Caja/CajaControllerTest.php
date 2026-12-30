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

namespace Cig\Tests\Unit\Modules\Caja;

use Cig\Core\Config;
use Cig\Core\ConflictException;
use Cig\Core\Database\QueryBuilder;
use Cig\Core\Request;
use Cig\Core\ValidationException;
use Cig\Modules\Caja\CajaController;
use Cig\Modules\Caja\CajaRepository;
use Cig\Modules\Caja\CajaService;
use Cig\Modules\Ventas\VentasRepository;
use Cig\Security\AuditLogger;
use Cig\Security\PasswordHasher;
use Cig\Security\SessionManager;
use Cig\Tests\Support\DbHelper;
use Cig\Tests\Support\NegocioDb;
use PHPUnit\Framework\TestCase;

/**
 * Controller de Caja: validaciones 422, forma JSON y el flujo
 * apertura -> gasto -> resumen -> cierre.
 */
final class CajaControllerTest extends TestCase
{
    private CajaController $controller;
    private CajaService $service;
    private string $usuarioId;

    protected function setUp(): void
    {
        $db = NegocioDb::crear();
        $config = DbHelper::config();
        $cajero = DbHelper::seedUsuario($db, $config, ['rol' => 'CAJERO', 'email' => 'cajero@cig.test']);
        $this->usuarioId = (string) $cajero['id'];
        $_SESSION = [
            'usuario' => ['id' => $this->usuarioId, 'email' => 'cajero@cig.test', 'rol' => 'CAJERO'],
            '_last_activity' => time(),
        ];

        $audit = new AuditLogger($db, $config, new SessionManager($config));
        $ventasRepo = new VentasRepository($db, new QueryBuilder('sqlite'));
        $cajaRepo = new CajaRepository($db, new QueryBuilder('sqlite'), $ventasRepo);
        $this->service = new CajaService($db, $cajaRepo, new PasswordHasher($config), $config, $audit);
        $this->controller = new CajaController($this->service, new SessionManager($config));
    }

    protected function tearDown(): void
    {
        $_SESSION = [];
    }

    /**
     * @param array<string, mixed> $cuerpo
     */
    private function post(string $ruta, array $cuerpo): Request
    {
        return Request::make('POST', $ruta, [], $cuerpo);
    }

    public function testAperturaConMontosInvalidosDa422(): void
    {
        try {
            $this->controller->apertura($this->post('/api/caja/apertura', [
                'apertura_mxn' => 'abc',
                'apertura_usd' => '50.00',
            ]), []);
            self::fail('Montos invalidos deben dar 422.');
        } catch (ValidationException $e) {
            self::assertArrayHasKey('apertura_mxn', $e->errors());
            self::assertArrayHasKey('tipo_cambio_dia', $e->errors(), 'tipo_cambio_dia es obligatorio');
        }
    }

    public function testFlujoAperturaGastoResumenCierre(): void
    {
        $apertura = $this->controller->apertura($this->post('/api/caja/apertura', [
            'apertura_mxn' => '500.00',
            'apertura_usd' => '0.00',
            'tipo_cambio_dia' => '17.25',
        ]), []);
        self::assertSame(201, $apertura->status());
        $cierreId = json_decode($apertura->body(), true)['data']['id'];

        $gasto = $this->controller->registrarGasto($this->post('/api/caja/gastos', [
            'descripcion' => 'Gas',
            'monto' => '100.00',
            'moneda' => 'MXN',
        ]), []);
        self::assertSame(201, $gasto->status());
        self::assertSame('Gasto registrado.', json_decode($gasto->body(), true)['mensaje']);

        $actual = $this->controller->actual(Request::make('GET', '/api/caja/actual'), []);
        self::assertSame($cierreId, json_decode($actual->body(), true)['data']['id']);

        $resumen = $this->controller->resumen(Request::make('GET', '/api/caja/resumen'), []);
        $dataResumen = json_decode($resumen->body(), true)['data'];
        self::assertSame('100.00', $dataResumen['gastos_mxn']);
        self::assertSame('400.00', $dataResumen['esperado_mxn']);

        $gastos = $this->controller->gastos(Request::make('GET', '/api/caja/gastos', ['pagina' => '1']), []);
        $jsonGastos = json_decode($gastos->body(), true);
        self::assertSame(1, $jsonGastos['total']);
        self::assertSame('Gas', $jsonGastos['data'][0]['descripcion']);

        $cierre = $this->controller->cierre($this->post('/api/caja/cierre', [
            'efectivo_real_mxn' => '400.00',
            'efectivo_real_usd' => '0.00',
            'notas' => 'Cuadrado',
        ]), []);
        self::assertSame(200, $cierre->status());
        self::assertSame('Caja cerrada.', json_decode($cierre->body(), true)['mensaje']);
        self::assertNull(json_decode($this->controller->actual(Request::make('GET', '/api/caja/actual'), [])->body(), true)['data']);
    }

    public function testCierreSinSesionDa409(): void
    {
        $this->expectException(ConflictException::class);
        $this->expectExceptionMessage('No hay una sesión de caja abierta para cerrar.');
        $this->controller->cierre($this->post('/api/caja/cierre', [
            'efectivo_real_mxn' => '0.00',
            'efectivo_real_usd' => '0.00',
        ]), []);
    }
}

// La sesión debe iniciarse al CARGAR este archivo (los controladores leen el
// usuario autenticado con SessionManager).
if (session_status() !== PHP_SESSION_ACTIVE) {
    @session_start();
}
