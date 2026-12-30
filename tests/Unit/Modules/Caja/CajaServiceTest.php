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
use Cig\Core\Database\DatabaseInterface;
use Cig\Core\Database\QueryBuilder;
use Cig\Core\ForbiddenException;
use Cig\Core\ValidationException;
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
 * Ciclo de vida de la caja: apertura, gastos, resumen, tolerancia del cierre
 * y autorizacion de gerencia (contrasena de ADMIN/GERENTE activo con hash
 * real). Sobre SQLite en memoria con las migraciones reales.
 */
final class CajaServiceTest extends TestCase
{
    private DatabaseInterface $db;
    private Config $config;
    private CajaService $service;
    private CajaRepository $repo;
    private VentasRepository $ventasRepo;
    /** @var array<string, mixed> */
    private array $cajero;
    /** @var array<string, mixed> */
    private array $gerente;
    private string $cajeroId;
    private string $gerenteId;

    protected function setUp(): void
    {
        $this->db = NegocioDb::crear();
        $this->config = DbHelper::config();
        $this->cajero = DbHelper::seedUsuario($this->db, $this->config, [
            'rol' => 'CAJERO',
            'email' => 'cajero@cig.test',
        ]);
        // Cajero con OTRA contrasena: no debe autorizar cierres.
        $this->gerente = DbHelper::seedUsuario($this->db, $this->config, [
            'rol' => 'GERENTE',
            'email' => 'gerente@cig.test',
        ]);
        $this->cajeroId = (string) $this->cajero['id'];
        $this->gerenteId = (string) $this->gerente['id'];
        $_SESSION = [
            'usuario' => ['id' => $this->cajeroId, 'email' => 'cajero@cig.test', 'rol' => 'CAJERO'],
            '_last_activity' => time(),
        ];

        $audit = new AuditLogger($this->db, $this->config, new SessionManager($this->config));
        $ventasRepo = new VentasRepository($this->db, new QueryBuilder('sqlite'));
        $this->ventasRepo = $ventasRepo;
        $this->repo = new CajaRepository($this->db, new QueryBuilder('sqlite'), $ventasRepo);
        $this->service = new CajaService(
            $this->db,
            $this->repo,
            new PasswordHasher($this->config),
            $this->config,
            $audit
        );
    }

    protected function tearDown(): void
    {
        $_SESSION = [];
    }

    private function abrir(): array
    {
        return $this->service->apertura('1000.00', '50.00', '17.25', $this->cajeroId);
    }

    public function testAperturaOk(): void
    {
        $cierre = $this->abrir();

        self::assertSame('1000.00', (string) $cierre['apertura_mxn']);
        self::assertSame('50.00', (string) $cierre['apertura_usd']);
        self::assertSame('17.25', (string) $cierre['tipo_cambio_dia']);
        self::assertSame('1000.00', (string) $cierre['efectivo_esperado_mxn'], 'en apertura esperado = apertura');
        self::assertSame('50.00', (string) $cierre['efectivo_esperado_usd']);
        self::assertSame('0.00', (string) $cierre['total_ventas_efectivo_mxn']);
        self::assertNull($cierre['fecha_cierre']);
        self::assertSame($this->cajeroId, (string) $cierre['usuario_id']);

        $sesion = $this->service->sesionActual();
        self::assertNotNull($sesion);
        self::assertSame((string) $cierre['id'], (string) $sesion['id']);
    }

    public function testAperturaConTipoDeCambioInvalidoRechazada(): void
    {
        $this->expectException(ValidationException::class);
        $this->expectExceptionMessage('El tipo de cambio del día debe ser mayor a cero.');
        $this->service->apertura('1000.00', '50.00', '0.00', $this->cajeroId);
    }

    public function testDobleAperturaDa409(): void
    {
        $this->abrir();
        try {
            $this->service->apertura('500.00', '0.00', '17.25', $this->cajeroId);
            self::fail('La doble apertura debe fallar.');
        } catch (ConflictException $e) {
            self::assertSame(409, $e->status());
            self::assertSame('Ya existe una caja abierta.', $e->getMessage());
        }
    }

    public function testGastoSinCajaDa409(): void
    {
        try {
            $this->service->registrarGasto('Gas', '200.00', 'MXN', $this->cajeroId);
            self::fail('Gasto sin sesion debe fallar.');
        } catch (ConflictException $e) {
            self::assertSame('No hay una sesión de caja abierta.', $e->getMessage());
        }
    }

    public function testGastoInvalidoRechazado(): void
    {
        $this->abrir();
        try {
            $this->service->registrarGasto('Gas', '0.00', 'MXN', $this->cajeroId);
            self::fail('Monto de gasto cero debe fallar.');
        } catch (ValidationException $e) {
            self::assertSame('El monto del gasto debe ser mayor a cero.', $e->getMessage());
        }
        try {
            $this->service->registrarGasto('Gas', '10.00', 'EUR', $this->cajeroId);
            self::fail('Moneda invalida debe fallar.');
        } catch (ValidationException $e) {
            self::assertSame('Moneda del gasto inválida.', $e->getMessage());
        }
    }

    public function testGastoDescuentaDelEsperado(): void
    {
        $cierre = $this->abrir();
        // Venta en efectivo mixta: 500 MXN + 10 USD.
        NegocioDb::seedVentaDirecta($this->db, $this->cajeroId, (string) $cierre['id'], [
            ['metodo' => 'EFECTIVO', 'moneda' => 'MXN', 'monto' => '500.00'],
            ['metodo' => 'EFECTIVO', 'moneda' => 'USD', 'monto' => '10.00'],
        ]);
        $this->service->registrarGasto('Gas de la estufa', '200.00', 'MXN', $this->cajeroId);
        $this->service->registrarGasto('Detergente', '25.00', 'USD', $this->cajeroId);

        $resumen = $this->service->resumenActual();
        self::assertSame('500.00', $resumen['ventas_efectivo_mxn']);
        self::assertSame('10.00', $resumen['ventas_efectivo_usd']);
        self::assertSame('200.00', $resumen['gastos_mxn']);
        self::assertSame('25.00', $resumen['gastos_usd']);
        // esperado = apertura + ventas efectivo - gastos (Money exacto).
        self::assertSame('1300.00', $resumen['esperado_mxn']);
        self::assertSame('35.00', $resumen['esperado_usd']);

        // Las ventas del cierre quedan consultables (conciliacion/auditoria).
        $ventasDelCierre = $this->ventasRepo->ventasPorCierre((string) $cierre['id']);
        self::assertCount(1, $ventasDelCierre);
    }

    public function testInsertaGastoContratoParaOtrosModulos(): void
    {
        $this->expectException(ConflictException::class);
        $this->expectExceptionMessage('No hay una sesión de caja abierta.');
        $this->repo->insertaGasto('Sin sesion', '10.00', 'MXN', $this->cajeroId);
    }

    public function testCierreCuadradoSinPassword(): void
    {
        $cierre = $this->abrir();
        NegocioDb::seedVentaDirecta($this->db, $this->cajeroId, (string) $cierre['id'], [
            ['metodo' => 'EFECTIVO', 'moneda' => 'MXN', 'monto' => '100.00'],
        ]);
        // Esperado MXN = 1000 + 100 = 1100.
        $cerrado = $this->service->cierre('1100.00', '50.00', 'Turno normal', null, $this->cajeroId);

        self::assertNotNull($cerrado['fecha_cierre']);
        self::assertSame('1100.00', (string) $cerrado['efectivo_esperado_mxn']);
        self::assertSame('1100.00', (string) $cerrado['efectivo_real_mxn']);
        self::assertSame('0.00', (string) $cerrado['diferencia_mxn']);
        self::assertSame('0.00', (string) $cerrado['diferencia_usd']);
        self::assertSame('100.00', (string) $cerrado['total_ventas_efectivo_mxn'], 'totales congelados al cerrar');
        self::assertSame('Turno normal', (string) $cerrado['notas_cierre']);
        self::assertNull($this->service->sesionActual(), 'la sesion ya no esta activa');
        self::assertSame('1100.00', $cerrado['desglose']['esperado_mxn']);
    }

    public function testCierreDiferenciaDentroDeToleranciaSinPassword(): void
    {
        $this->abrir();
        // Esperado 1000.00; tolerancia 1% = 10.00; diferencia 5.00 pasa.
        $cerrado = $this->service->cierre('1005.00', '50.00', null, null, $this->cajeroId);
        self::assertSame('5.00', (string) $cerrado['diferencia_mxn']);
        self::assertNotNull($cerrado['fecha_cierre']);
    }

    public function testCierreDiferenciaExcedidaSinPasswordDa403(): void
    {
        $this->abrir();
        try {
            $this->service->cierre('1100.00', '50.00', null, null, $this->cajeroId);
            self::fail('La diferencia excedida sin autorizacion debe fallar con 403.');
        } catch (ForbiddenException $e) {
            self::assertSame(403, $e->status());
            self::assertSame(
                'La diferencia excede la tolerancia; se requiere autorización de gerencia (contraseña de un administrador o gerente activo).',
                $e->getMessage()
            );
        }
        self::assertNotNull($this->service->sesionActual(), 'el cierre no se aplico');
    }

    public function testCierreExcedidaConPasswordDeGerenteAutoriza(): void
    {
        $this->abrir();
        // DbHelper hashea 'PasswordSegura1' para el gerente.
        $cerrado = $this->service->cierre('1100.00', '50.00', 'Faltante registrado', 'PasswordSegura1', $this->cajeroId);

        self::assertNotNull($cerrado['fecha_cierre']);
        self::assertSame('100.00', (string) $cerrado['diferencia_mxn']);
        // No repudio: sello en notas_cierre + auditoria con la identidad.
        self::assertStringContainsString('Autorizado por gerente@cig.test (GERENTE)', (string) $cerrado['notas_cierre']);
        self::assertStringContainsString('Faltante registrado', (string) $cerrado['notas_cierre']);

        $auditoria = $this->db->queryOne(
            'SELECT * FROM registro_auditoria WHERE accion = :accion AND entidad_id = :id',
            ['accion' => 'CAJA_CIERRE', 'id' => (string) $cerrado['id']]
        );
        self::assertNotNull($auditoria);
        self::assertStringContainsString('gerente@cig.test', (string) $auditoria['metadatos']);
    }

    public function testCierreExcedidaConPasswordDeCajeroDa403(): void
    {
        // Cajero con su propia contrasena valida: NO es autorizador.
        $hasher = new PasswordHasher($this->config);
        DbHelper::seedUsuario($this->db, $this->config, [
            'rol' => 'CAJERO',
            'email' => 'cajero2@cig.test',
            'password_hash' => $hasher->hash('ClaveDeCajero9'),
        ]);
        $this->abrir();

        try {
            $this->service->cierre('1100.00', '50.00', null, 'ClaveDeCajero9', $this->cajeroId);
            self::fail('La contrasena de un cajero no debe autorizar.');
        } catch (ForbiddenException $e) {
            self::assertSame(403, $e->status());
        }
    }

    public function testCierreSinSesionDa409(): void
    {
        try {
            $this->service->cierre('100.00', '0.00', null, null, $this->cajeroId);
            self::fail('Cierre sin sesion debe fallar.');
        } catch (ConflictException $e) {
            self::assertSame('No hay una sesión de caja abierta para cerrar.', $e->getMessage());
        }
    }

    public function testTotalesExactosConPagosUsdYElectronicosExcluidos(): void
    {
        $cierre = $this->abrir();
        // Solo el EFECTIVO entra al cajon; TARJETA no cuenta.
        NegocioDb::seedVentaDirecta($this->db, $this->cajeroId, (string) $cierre['id'], [
            ['metodo' => 'EFECTIVO', 'moneda' => 'USD', 'monto' => '10.00'],
            ['metodo' => 'EFECTIVO', 'moneda' => 'MXN', 'monto' => '50.00'],
            ['metodo' => 'TARJETA', 'moneda' => 'MXN', 'monto' => '30.00'],
        ]);
        // Esperado: MXN 1000 + 50 = 1050; USD 50 + 10 = 60.
        $cerrado = $this->service->cierre('1050.00', '60.00', null, null, $this->cajeroId);

        self::assertSame('1050.00', (string) $cerrado['efectivo_esperado_mxn']);
        self::assertSame('60.00', (string) $cerrado['efectivo_esperado_usd']);
        self::assertSame('0.00', (string) $cerrado['diferencia_mxn']);
        self::assertSame('0.00', (string) $cerrado['diferencia_usd']);
        self::assertSame('50.00', (string) $cerrado['total_ventas_efectivo_mxn']);
        self::assertSame('10.00', (string) $cerrado['total_ventas_efectivo_usd']);
    }

    public function testGastosPaginadosDelTurno(): void
    {
        $this->abrir();
        $this->service->registrarGasto('Uno', '10.00', 'MXN', $this->cajeroId);
        $this->service->registrarGasto('Dos', '20.00', 'MXN', $this->cajeroId);

        $gastos = $this->service->gastos(1, 1);
        self::assertSame(2, $gastos['total']);
        self::assertCount(1, $gastos['rows']);
        self::assertSame(1, $gastos['pagina']);
    }
}

// La sesión debe iniciarse al CARGAR este archivo (el AuditLogger de las
// pruebas necesita un usuario real para el FK de registro_auditoria).
if (session_status() !== PHP_SESSION_ACTIVE) {
    @session_start();
}
