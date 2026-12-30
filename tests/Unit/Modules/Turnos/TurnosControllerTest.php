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

namespace Cig\Tests\Unit\Modules\Turnos;

use Cig\Core\Database\DatabaseInterface;
use Cig\Core\HttpException;
use Cig\Core\Request;
use Cig\Core\ValidationException;
use Cig\Modules\Turnos\TurnosController;
use Cig\Tests\Support\ModulosDbHelper;
use PHPUnit\Framework\TestCase;

/**
 * Pruebas HTTP del controlador de Turnos: forma de respuesta {'data':...}
 * y errores 422/404/409 (incluida la distribución de propinas).
 */
final class TurnosControllerTest extends TestCase
{
    private DatabaseInterface $db;

    private TurnosController $controller;

    private array $usuario;

    protected function setUp(): void
    {
        $this->db = ModulosDbHelper::db();
        $this->controller = new TurnosController(ModulosDbHelper::turnosService($this->db));
        $this->usuario = ModulosDbHelper::seedUsuario($this->db, ['rol' => 'CAJERO']);
        // Admin de sesión REAL: las escrituras (config de propinas) llevan
        // FK de usuario_id y un id falso violaria la integridad.
        $admin = ModulosDbHelper::seedUsuario($this->db, ['rol' => 'ADMIN', 'email' => 'admin@cig.test']);
        $_SESSION['usuario'] = ['id' => (string) $admin['id'], 'rol' => 'ADMIN'];
    }

    protected function tearDown(): void
    {
        unset($_SESSION['usuario']);
    }

    private function cuerpoTurno(string $inicio, string $fin): array
    {
        return [
            'usuario_id' => $this->usuario['id'],
            'fecha' => substr($inicio, 0, 10),
            'hora_inicio' => $inicio,
            'hora_fin' => $fin,
        ];
    }

    public function testStoreSinCamposLanza422(): void
    {
        try {
            $this->controller->store(Request::make('POST', '/api/turnos', [], []), []);
            self::fail('Debio lanzar ValidationException.');
        } catch (ValidationException $e) {
            self::assertSame(422, $e->status());
            self::assertArrayHasKey('usuario_id', $e->errors());
            self::assertArrayHasKey('hora_inicio', $e->errors());
        }
    }

    public function testStoreHoraFinInvalidaLanza422(): void
    {
        $peticion = Request::make('POST', '/api/turnos', [], $this->cuerpoTurno(
            '2027-01-15 12:00:00',
            '2027-01-15 10:00:00'
        ));

        try {
            $this->controller->store($peticion, []);
            self::fail('Debio lanzar ValidationException.');
        } catch (ValidationException $e) {
            self::assertSame(422, $e->status());
            self::assertSame('La hora de fin debe ser posterior a la hora de inicio.', $e->getMessage());
        }
    }

    public function testStoreTraslapeLanza409(): void
    {
        $this->controller->store(Request::make('POST', '/api/turnos', [], $this->cuerpoTurno(
            '2027-01-15 10:00:00',
            '2027-01-15 12:00:00'
        )), []);

        try {
            $this->controller->store(Request::make('POST', '/api/turnos', [], $this->cuerpoTurno(
                '2027-01-15 11:00:00',
                '2027-01-15 13:00:00'
            )), []);
            self::fail('Debio lanzar ConflictException 409.');
        } catch (HttpException $e) {
            self::assertSame(409, $e->status());
            self::assertStringContainsString('se traslapa', $e->getMessage());
        }
    }

    public function testStoreCrea201ConData(): void
    {
        $respuesta = $this->controller->store(Request::make('POST', '/api/turnos', [], $this->cuerpoTurno(
            '2027-01-15 22:00:00',
            '2027-01-16 06:00:00'
        )), []);

        self::assertSame(201, $respuesta->status());
        $cuerpo = json_decode($respuesta->body(), true);
        self::assertArrayHasKey('data', $cuerpo);
        self::assertSame('PROGRAMADO', $cuerpo['data']['estado']);
    }

    public function testIndexDevuelveData(): void
    {
        ModulosDbHelper::seedTurno($this->db, (string) $this->usuario['id'], '2027-01-15 10:00:00', '2027-01-15 18:00:00');

        $respuesta = $this->controller->index(Request::make('GET', '/api/turnos', ['pagina' => '1']), []);
        self::assertSame(200, $respuesta->status());

        $cuerpo = json_decode($respuesta->body(), true);
        self::assertArrayHasKey('data', $cuerpo);
        self::assertSame(1, $cuerpo['total']);
        self::assertSame('Usuario De Prueba', $cuerpo['data'][0]['usuario_nombre']);
    }

    public function testShowInexistenteLanza404(): void
    {
        try {
            $this->controller->show(Request::make('GET', '/api/turnos/no-existe'), ['id' => 'no-existe']);
            self::fail('Debio lanzar HttpException 404.');
        } catch (HttpException $e) {
            self::assertSame(404, $e->status());
            self::assertSame('El turno indicado no existe.', $e->getMessage());
        }
    }

    public function testAsistenciaRespuestaJsonConData(): void
    {
        $turno = ModulosDbHelper::seedTurno($this->db, (string) $this->usuario['id'], '2027-01-15 10:00:00', '2027-01-15 18:00:00');
        $this->db->execute('UPDATE turnos SET estado = :estado WHERE id = :id', ['estado' => 'EN_CURSO', 'id' => $turno['id']]);

        $respuesta = $this->controller->asistencia(
            Request::make('POST', '/api/turnos/' . $turno['id'] . '/asistencia', [], ['accion' => 'entrada']),
            ['id' => (string) $turno['id']]
        );

        self::assertSame(200, $respuesta->status());
        $cuerpo = json_decode($respuesta->body(), true);
        self::assertArrayHasKey('data', $cuerpo);
        self::assertNull($cuerpo['data']['salida']);
    }

    public function testAsistenciaAccionInvalidaLanza422(): void
    {
        $turno = ModulosDbHelper::seedTurno($this->db, (string) $this->usuario['id'], '2027-01-15 10:00:00', '2027-01-15 18:00:00');

        try {
            $this->controller->asistencia(
                Request::make('POST', '/api/turnos/' . $turno['id'] . '/asistencia', [], ['accion' => 'pausa']),
                ['id' => (string) $turno['id']]
            );
            self::fail('Debio lanzar ValidationException.');
        } catch (ValidationException $e) {
            self::assertSame(422, $e->status());
            self::assertArrayHasKey('accion', $e->errors());
        }
    }

    public function testDistribucionSinTurnoIdLanza422(): void
    {
        try {
            $this->controller->distribucion(Request::make('GET', '/api/turnos/propinas/distribucion'), []);
            self::fail('Debio lanzar ValidationException.');
        } catch (ValidationException $e) {
            self::assertSame(422, $e->status());
            self::assertArrayHasKey('turno_id', $e->errors());
        }
    }

    public function testDistribucionDevuelveDataConTotalYDesglose(): void
    {
        $turno = ModulosDbHelper::seedTurno($this->db, (string) $this->usuario['id'], '2027-01-15 10:00:00', '2027-01-15 18:00:00', ['estado' => 'CERRADO']);
        ModulosDbHelper::seedConfigPropinas($this->db, (string) $this->usuario['id']);
        ModulosDbHelper::seedAsistencia($this->db, (string) $turno['id'], (string) $this->usuario['id'], '2027-01-15 10:00:00', [
            'salida' => '2027-01-15 18:00:00',
            'minutos_trabajados' => 480,
        ]);
        $venta = ModulosDbHelper::seedVenta($this->db, (string) $this->usuario['id'], '300.00', '2027-01-15 13:00:00');
        ModulosDbHelper::seedPropina($this->db, (string) $venta['id'], (string) $this->usuario['id'], '45.50');

        $respuesta = $this->controller->distribucion(
            Request::make('GET', '/api/turnos/propinas/distribucion', ['turno_id' => (string) $turno['id']]),
            []
        );

        self::assertSame(200, $respuesta->status());
        $cuerpo = json_decode($respuesta->body(), true);
        self::assertSame('45.50', $cuerpo['data']['total_propinas']);
        self::assertSame('IGUAL', $cuerpo['data']['metodo']);
        self::assertCount(1, $cuerpo['data']['desglose']);
        self::assertSame('45.50', $cuerpo['data']['desglose'][0]['monto']);
    }

    public function testConfigUpdateConPorcentajesInvalidosLanza422(): void
    {
        $peticion = Request::make('PUT', '/api/turnos/propinas/config', [], [
            'metodo' => 'IGUAL',
            'porcentaje_cocina' => '30.00',
            'porcentaje_servicio' => '50.00',
        ]);

        try {
            $this->controller->configUpdate($peticion, []);
            self::fail('Debio lanzar ValidationException.');
        } catch (ValidationException $e) {
            self::assertSame(422, $e->status());
            self::assertSame('Los porcentajes de cocina y servicio deben sumar exactamente 100.', $e->getMessage());
        }
    }

    public function testConfigIndexSinConfigLanza404YPutLaCrea(): void
    {
        try {
            $this->controller->configIndex(Request::make('GET', '/api/turnos/propinas/config'), []);
            self::fail('Debio lanzar HttpException 404.');
        } catch (HttpException $e) {
            self::assertSame(404, $e->status());
        }

        $respuesta = $this->controller->configUpdate(Request::make('PUT', '/api/turnos/propinas/config', [], [
            'metodo' => 'POR_HORAS',
            'porcentaje_cocina' => '40.00',
            'porcentaje_servicio' => '60.00',
        ]), []);

        self::assertSame(200, $respuesta->status());
        $cuerpo = json_decode($respuesta->body(), true);
        self::assertSame('POR_HORAS', $cuerpo['data']['metodo']);
    }
}
