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

namespace Cig\Tests\Unit\Modules\Empleados;

use Cig\Core\Database\DatabaseInterface;
use Cig\Core\HttpException;
use Cig\Core\Request;
use Cig\Core\Response;
use Cig\Core\ValidationException;
use Cig\Modules\Empleados\EmpleadosController;
use Cig\Tests\Support\ModulosDbHelper;
use PHPUnit\Framework\TestCase;

/**
 * Pruebas HTTP del controlador de Empleados: forma de respuesta {'data':...}
 * y errores 422 (validación), 404 (no encontrado) y 409 (conflicto).
 */
final class EmpleadosControllerTest extends TestCase
{
    private DatabaseInterface $db;

    private EmpleadosController $controller;

    protected function setUp(): void
    {
        $this->db = ModulosDbHelper::db();
        $this->controller = new EmpleadosController(ModulosDbHelper::empleadosService($this->db));
    }

    protected function tearDown(): void
    {
        unset($_SESSION['usuario']);
    }

    private function sesionAdmin(): void
    {
        $_SESSION['usuario'] = ['id' => 'admin-sesion-000000000001', 'rol' => 'ADMIN'];
    }

    public function testIndexDevuelveListaPaginadaConData(): void
    {
        $this->sesionAdmin();
        ModulosDbHelper::seedEmpleado($this->db, ['nombre' => 'Maria']);
        ModulosDbHelper::seedEmpleado($this->db, ['nombre' => 'Juan']);

        $respuesta = $this->controller->index(Request::make('GET', '/api/empleados', ['pagina' => '1']), []);
        self::assertSame(200, $respuesta->status());

        $cuerpo = json_decode($respuesta->body(), true);
        self::assertArrayHasKey('data', $cuerpo);
        self::assertCount(2, $cuerpo['data']);
        self::assertSame(2, $cuerpo['total']);
        self::assertSame(1, $cuerpo['pagina']);
        self::assertArrayHasKey('por_pagina', $cuerpo);
    }

    public function testStoreSinNombreLanza422(): void
    {
        $this->sesionAdmin();
        $peticion = Request::make('POST', '/api/empleados', [], [
            'apellido_paterno' => 'Lopez',
        ]);

        try {
            $this->controller->store($peticion, []);
            self::fail('Debio lanzar ValidationException.');
        } catch (ValidationException $e) {
            self::assertSame(422, $e->status());
            self::assertArrayHasKey('nombre', $e->errors());
            self::assertSame('Datos de entrada inválidos.', $e->getMessage());
        }
    }

    public function testStoreCreaEmpleadoYDevuelve201ConData(): void
    {
        $this->sesionAdmin();
        $respuesta = $this->controller->store(Request::make('POST', '/api/empleados', [], [
            'nombre' => 'Maria',
            'apellido_paterno' => 'Lopez',
        ]), []);

        self::assertSame(201, $respuesta->status());
        $cuerpo = json_decode($respuesta->body(), true);
        self::assertArrayHasKey('data', $cuerpo);
        self::assertSame('EMP-0001', $cuerpo['data']['codigo_empleado']);
        self::assertSame('Empleado creado correctamente.', $cuerpo['mensaje']);
    }

    public function testShowInexistenteLanza404(): void
    {
        $this->sesionAdmin();
        $peticion = Request::make('GET', '/api/empleados/no-existe');

        try {
            $this->controller->show($peticion, ['id' => 'no-existe']);
            self::fail('Debio lanzar HttpException 404.');
        } catch (HttpException $e) {
            self::assertSame(404, $e->status());
            self::assertSame('El empleado indicado no existe.', $e->getMessage());
        }
    }

    public function testPuestoDuplicadoLanza409(): void
    {
        $this->sesionAdmin();
        $this->controller->puestosStore(Request::make('POST', '/api/empleados/puestos', [], [
            'nombre' => 'Mesero',
        ]), []);

        try {
            $this->controller->puestosStore(Request::make('POST', '/api/empleados/puestos', [], [
                'nombre' => 'Mesero',
            ]), []);
            self::fail('Debio lanzar ConflictException 409.');
        } catch (HttpException $e) {
            self::assertSame(409, $e->status());
            self::assertSame('Ya existe un puesto con ese nombre.', $e->getMessage());
        }
    }

    public function testCambiarEstadoDevuelveJsonConData(): void
    {
        $this->sesionAdmin();
        $empleado = ModulosDbHelper::seedEmpleado($this->db);

        $respuesta = $this->controller->cambiarEstado(
            Request::make('POST', '/api/empleados/' . $empleado['id'] . '/cambiar-estado', [], [
                'estado' => 'INACTIVO',
            ]),
            ['id' => (string) $empleado['id']]
        );

        self::assertSame(200, $respuesta->status());
        $cuerpo = json_decode($respuesta->body(), true);
        self::assertSame('INACTIVO', $cuerpo['data']['estado']);
        self::assertSame((string) $empleado['id'], $cuerpo['data']['id']);
    }

    public function testDestroyExigeMotivoDeBaja(): void
    {
        $this->sesionAdmin();
        $empleado = ModulosDbHelper::seedEmpleado($this->db);

        try {
            $this->controller->destroy(
                Request::make('DELETE', '/api/empleados/' . $empleado['id'], [], []),
                ['id' => (string) $empleado['id']]
            );
            self::fail('Debio lanzar ValidationException.');
        } catch (ValidationException $e) {
            self::assertSame(422, $e->status());
            self::assertArrayHasKey('motivo_baja', $e->errors());
        }
    }

    public function testCambiarEstadoConBajaReglasDeNegocio(): void
    {
        $this->sesionAdmin();
        $empleado = ModulosDbHelper::seedEmpleado($this->db);

        // BAJA sin motivo: 422.
        try {
            $this->controller->cambiarEstado(
                Request::make('POST', '/api/empleados/' . $empleado['id'] . '/cambiar-estado', [], [
                    'estado' => 'BAJA',
                ]),
                ['id' => (string) $empleado['id']]
            );
            self::fail('Debio lanzar ValidationException.');
        } catch (ValidationException $e) {
            self::assertSame(422, $e->status());
        }

        // BAJA con motivo: 200.
        $respuesta = $this->controller->cambiarEstado(
            Request::make('POST', '/api/empleados/' . $empleado['id'] . '/cambiar-estado', [], [
                'estado' => 'BAJA',
                'motivo_baja' => 'Renuncia',
            ]),
            ['id' => (string) $empleado['id']]
        );
        self::assertSame(200, $respuesta->status());
        self::assertInstanceOf(Response::class, $respuesta);
    }
}
