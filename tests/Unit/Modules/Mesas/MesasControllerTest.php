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

namespace Cig\Tests\Unit\Modules\Mesas;

use Cig\Core\Database\DatabaseInterface;
use Cig\Core\HttpException;
use Cig\Core\Request;
use Cig\Core\ValidationException;
use Cig\Modules\Mesas\MesasController;
use Cig\Tests\Support\ModulosDbHelper;
use PHPUnit\Framework\TestCase;

/**
 * Pruebas HTTP del controlador de Mesas y Reservas: forma de respuesta
 * {'data':...} (mapa por zonas) y errores 422/404/409.
 */
final class MesasControllerTest extends TestCase
{
    private DatabaseInterface $db;

    private MesasController $controller;

    private array $zona;

    private array $usuario;

    protected function setUp(): void
    {
        $this->db = ModulosDbHelper::db();
        $this->controller = new MesasController(ModulosDbHelper::mesasService($this->db));
        $this->zona = ModulosDbHelper::seedZona($this->db);
        $this->usuario = ModulosDbHelper::seedUsuario($this->db, ['rol' => 'ADMIN']);
        $_SESSION['usuario'] = ['id' => (string) $this->usuario['id'], 'rol' => 'ADMIN'];
    }

    protected function tearDown(): void
    {
        unset($_SESSION['usuario']);
    }

    public function testIndexDevuelveMapaPorZonas(): void
    {
        ModulosDbHelper::seedMesa($this->db, ['zona_id' => $this->zona['id'], 'etiqueta' => 'A1']);

        $respuesta = $this->controller->index(Request::make('GET', '/api/mesas'), []);
        self::assertSame(200, $respuesta->status());

        $cuerpo = json_decode($respuesta->body(), true);
        self::assertArrayHasKey('data', $cuerpo);
        self::assertCount(1, $cuerpo['data']);
        self::assertSame('Salon principal', $cuerpo['data'][0]['zona']['nombre']);
        self::assertCount(1, $cuerpo['data'][0]['mesas']);
        self::assertSame('A1', $cuerpo['data'][0]['mesas'][0]['etiqueta']);
        self::assertSame(0, (int) $cuerpo['data'][0]['mesas'][0]['comensales']);
    }

    public function testStoreConCapacidadInvalidaLanza422(): void
    {
        $peticion = Request::make('POST', '/api/mesas', [], [
            'etiqueta' => 'A1',
            'zona_id' => $this->zona['id'],
            'capacidad' => 0,
        ]);

        try {
            $this->controller->store($peticion, []);
            self::fail('Debio lanzar ValidationException.');
        } catch (ValidationException $e) {
            self::assertSame(422, $e->status());
            self::assertArrayHasKey('capacidad', $e->errors());
        }
    }

    public function testStoreCreaMesa201ConData(): void
    {
        $respuesta = $this->controller->store(Request::make('POST', '/api/mesas', [], [
            'etiqueta' => 'A1',
            'zona_id' => $this->zona['id'],
            'capacidad' => 4,
        ]), []);

        self::assertSame(201, $respuesta->status());
        $cuerpo = json_decode($respuesta->body(), true);
        self::assertArrayHasKey('data', $cuerpo);
        self::assertSame('DISPONIBLE', $cuerpo['data']['estado']);
    }

    public function testShowInexistenteLanza404(): void
    {
        try {
            $this->controller->show(Request::make('GET', '/api/mesas/no-existe'), ['id' => 'no-existe']);
            self::fail('Debio lanzar HttpException 404.');
        } catch (HttpException $e) {
            self::assertSame(404, $e->status());
            self::assertSame('La mesa indicada no existe.', $e->getMessage());
        }
    }

    public function testEstadoInvalidoLanza422(): void
    {
        $mesa = ModulosDbHelper::seedMesa($this->db, ['zona_id' => $this->zona['id']]);

        try {
            $this->controller->estado(
                Request::make('POST', '/api/mesas/' . $mesa['id'] . '/estado', [], ['estado' => 'ROTA']),
                ['id' => (string) $mesa['id']]
            );
            self::fail('Debio lanzar ValidationException.');
        } catch (ValidationException $e) {
            self::assertSame(422, $e->status());
            self::assertArrayHasKey('estado', $e->errors());
        }
    }

    public function testEstadoDevuelveJsonConData(): void
    {
        $mesa = ModulosDbHelper::seedMesa($this->db, ['zona_id' => $this->zona['id']]);

        $respuesta = $this->controller->estado(
            Request::make('POST', '/api/mesas/' . $mesa['id'] . '/estado', [], ['estado' => 'OCUPADA']),
            ['id' => (string) $mesa['id']]
        );

        self::assertSame(200, $respuesta->status());
        $cuerpo = json_decode($respuesta->body(), true);
        self::assertSame('OCUPADA', $cuerpo['data']['estado']);
    }

    public function testComensalesDevuelve201ConData(): void
    {
        $mesa = ModulosDbHelper::seedMesa($this->db, ['zona_id' => $this->zona['id']]);

        $respuesta = $this->controller->comensales(
            Request::make('POST', '/api/mesas/' . $mesa['id'] . '/comensales', [], ['cantidad' => 3]),
            ['id' => (string) $mesa['id']]
        );

        self::assertSame(201, $respuesta->status());
        $cuerpo = json_decode($respuesta->body(), true);
        self::assertSame(3, $cuerpo['data']['cantidad']);

        $consulta = $this->controller->comensalesShow(
            Request::make('GET', '/api/mesas/' . $mesa['id'] . '/comensales'),
            ['id' => (string) $mesa['id']]
        );
        $cuerpoConsulta = json_decode($consulta->body(), true);
        self::assertSame(3, $cuerpoConsulta['data']['cantidad']);
    }

    public function testReservaConflictoLanza409(): void
    {
        $mesa = ModulosDbHelper::seedMesa($this->db, ['zona_id' => $this->zona['id']]);

        $this->controller->reservasStore(Request::make('POST', '/api/reservas', [], [
            'nombre_cliente' => 'Cliente Uno',
            'comensales' => 2,
            'fecha_hora' => '2027-06-01 20:00:00',
            'mesa_id' => (string) $mesa['id'],
        ]), []);

        try {
            $this->controller->reservasStore(Request::make('POST', '/api/reservas', [], [
                'nombre_cliente' => 'Cliente Dos',
                'comensales' => 2,
                'fecha_hora' => '2027-06-01 20:30:00',
                'mesa_id' => (string) $mesa['id'],
            ]), []);
            self::fail('Debio lanzar ConflictException 409.');
        } catch (HttpException $e) {
            self::assertSame(409, $e->status());
            self::assertSame('La mesa ya tiene una reserva confirmada en ese horario.', $e->getMessage());
        }
    }

    public function testReservasStoreSinNombreLanza422(): void
    {
        try {
            $this->controller->reservasStore(Request::make('POST', '/api/reservas', [], [
                'comensales' => 2,
                'fecha_hora' => '2027-06-01 20:00:00',
            ]), []);
            self::fail('Debio lanzar ValidationException.');
        } catch (ValidationException $e) {
            self::assertSame(422, $e->status());
            self::assertArrayHasKey('nombre_cliente', $e->errors());
        }
    }

    public function testReservasIndexDevuelveDataConMesas(): void
    {
        $mesa = ModulosDbHelper::seedMesa($this->db, ['zona_id' => $this->zona['id']]);
        $this->controller->reservasStore(Request::make('POST', '/api/reservas', [], [
            'nombre_cliente' => 'Cliente Uno',
            'comensales' => 2,
            'fecha_hora' => '2027-06-01 20:00:00',
            'mesa_id' => (string) $mesa['id'],
        ]), []);

        $respuesta = $this->controller->reservasIndex(Request::make('GET', '/api/reservas'), []);
        $cuerpo = json_decode($respuesta->body(), true);
        self::assertArrayHasKey('data', $cuerpo);
        self::assertCount(1, $cuerpo['data']);
        self::assertSame([(string) $mesa['id']], $cuerpo['data'][0]['mesas']);
        self::assertSame(1, (int) $cuerpo['data'][0]['numero_reserva']);
    }

    public function testReservasEstadoDevuelveJson(): void
    {
        $mesa = ModulosDbHelper::seedMesa($this->db, ['zona_id' => $this->zona['id']]);
        $respuesta = $this->controller->reservasStore(Request::make('POST', '/api/reservas', [], [
            'nombre_cliente' => 'Cliente Uno',
            'comensales' => 2,
            'fecha_hora' => '2027-06-01 20:00:00',
            'mesa_id' => (string) $mesa['id'],
        ]), []);
        $reserva = json_decode($respuesta->body(), true)['data'];

        $cambio = $this->controller->reservasEstado(
            Request::make('POST', '/api/reservas/' . $reserva['id'] . '/estado', [], ['estado' => 'COMPLETADA']),
            ['id' => (string) $reserva['id']]
        );

        self::assertSame(200, $cambio->status());
        $cuerpo = json_decode($cambio->body(), true);
        self::assertSame('COMPLETADA', $cuerpo['data']['estado']);
    }

    public function testZonasIndexYStore(): void
    {
        $respuesta = $this->controller->zonasStore(Request::make('POST', '/api/mesas/zonas', [], [
            'nombre' => 'Terraza',
            'orden' => 2,
        ]), []);
        self::assertSame(201, $respuesta->status());

        $listado = $this->controller->zonasIndex(Request::make('GET', '/api/mesas/zonas'), []);
        $cuerpo = json_decode($listado->body(), true);
        self::assertCount(2, $cuerpo['data']); // la semilla + Terraza
    }
}
