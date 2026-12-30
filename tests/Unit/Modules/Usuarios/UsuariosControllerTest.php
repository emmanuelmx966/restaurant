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

namespace Cig\Tests\Unit\Modules\Usuarios;

use Cig\Core\Database\DatabaseInterface;
use Cig\Core\HttpException;
use Cig\Core\Request;
use Cig\Core\ValidationException;
use Cig\Modules\Usuarios\UsuariosController;
use Cig\Tests\Support\ModulosDbHelper;
use PHPUnit\Framework\TestCase;

/**
 * Pruebas HTTP del controlador de Usuarios: forma de respuesta {'data':...}
 * sin password_hash, y errores 422/404/409.
 */
final class UsuariosControllerTest extends TestCase
{
    private DatabaseInterface $db;

    private UsuariosController $controller;

    /** Usuario admin de sesión (el que ejecuta las escrituras). */
    private string $adminSesionId;

    protected function setUp(): void
    {
        $this->db = ModulosDbHelper::db();
        $this->controller = new UsuariosController(ModulosDbHelper::usuariosService($this->db));
        $admin = ModulosDbHelper::seedUsuario($this->db, ['rol' => 'ADMIN', 'email' => 'admin@cig.test']);
        $this->adminSesionId = (string) $admin['id'];
        $_SESSION['usuario'] = ['id' => $this->adminSesionId, 'rol' => 'ADMIN'];
    }

    protected function tearDown(): void
    {
        unset($_SESSION['usuario']);
    }

    public function testIndexDevuelveDataSinPasswordHash(): void
    {
        ModulosDbHelper::seedUsuario($this->db, ['email' => 'cajero@cig.test']);

        $respuesta = $this->controller->index(Request::make('GET', '/api/usuarios', ['pagina' => '1']), []);
        self::assertSame(200, $respuesta->status());

        $cuerpo = json_decode($respuesta->body(), true);
        self::assertArrayHasKey('data', $cuerpo);
        self::assertSame(2, $cuerpo['total']);
        foreach ($cuerpo['data'] as $fila) {
            self::assertArrayNotHasKey('password_hash', $fila);
            self::assertArrayHasKey('empleado_nombre', $fila);
        }
    }

    public function testStoreConEmailInvalidoLanza422(): void
    {
        $peticion = Request::make('POST', '/api/usuarios', [], [
            'email' => 'no-es-correo',
            'password' => 'PasswordSegura1',
            'nombre_completo' => 'Prueba',
            'rol' => 'INVITADO_AUDITORIA',
        ]);

        try {
            $this->controller->store($peticion, []);
            self::fail('Debio lanzar ValidationException.');
        } catch (ValidationException $e) {
            self::assertSame(422, $e->status());
            self::assertArrayHasKey('email', $e->errors());
        }
    }

    public function testStoreCreaInvitado201ConData(): void
    {
        $respuesta = $this->controller->store(Request::make('POST', '/api/usuarios', [], [
            'email' => 'auditor@cig.test',
            'password' => 'PasswordSegura1',
            'nombre_completo' => 'Auditor Externo',
            'rol' => 'INVITADO_AUDITORIA',
        ]), []);

        self::assertSame(201, $respuesta->status());
        $cuerpo = json_decode($respuesta->body(), true);
        self::assertArrayHasKey('data', $cuerpo);
        self::assertSame('INVITADO_AUDITORIA', $cuerpo['data']['rol']);
        self::assertArrayNotHasKey('password_hash', $cuerpo['data']);
    }

    public function testShowInexistenteLanza404(): void
    {
        try {
            $this->controller->show(Request::make('GET', '/api/usuarios/no-existe'), ['id' => 'no-existe']);
            self::fail('Debio lanzar HttpException 404.');
        } catch (HttpException $e) {
            self::assertSame(404, $e->status());
            self::assertSame('El usuario indicado no existe.', $e->getMessage());
        }
    }

    public function testEmailDuplicadoLanza409(): void
    {
        ModulosDbHelper::seedUsuario($this->db, ['email' => 'dup@cig.test']);

        try {
            $this->controller->store(Request::make('POST', '/api/usuarios', [], [
                'email' => 'dup@cig.test',
                'password' => 'PasswordSegura1',
                'nombre_completo' => 'Duplicado',
                'rol' => 'INVITADO_AUDITORIA',
            ]), []);
            self::fail('Debio lanzar ConflictException 409.');
        } catch (HttpException $e) {
            self::assertSame(409, $e->status());
            self::assertSame('Ya existe una cuenta con ese correo.', $e->getMessage());
        }
    }

    public function testBloquearASiMismoLanza409(): void
    {
        $peticion = Request::make('POST', '/api/usuarios/' . $this->adminSesionId . '/bloquear', [], [
            'bloquear' => true,
            'motivo' => 'Autobloqueo',
        ]);

        try {
            $this->controller->bloquear($peticion, ['id' => $this->adminSesionId]);
            self::fail('Debio lanzar ConflictException 409.');
        } catch (HttpException $e) {
            self::assertSame(409, $e->status());
            self::assertSame('No puede bloquear su propio usuario.', $e->getMessage());
        }
    }

    public function testBloquearDevuelveJsonConData(): void
    {
        $objetivo = ModulosDbHelper::seedUsuario($this->db, ['email' => 'objetivo@cig.test']);

        $respuesta = $this->controller->bloquear(
            Request::make('POST', '/api/usuarios/' . $objetivo['id'] . '/bloquear', [], [
                'bloquear' => true,
                'motivo' => 'Prueba de bloqueo',
            ]),
            ['id' => (string) $objetivo['id']]
        );

        self::assertSame(200, $respuesta->status());
        $cuerpo = json_decode($respuesta->body(), true);
        self::assertTrue($cuerpo['data']['bloqueado']);
        self::assertSame((string) $objetivo['id'], $cuerpo['data']['id']);
    }

    public function testBloquearSinMotivoLanza422(): void
    {
        $objetivo = ModulosDbHelper::seedUsuario($this->db, ['email' => 'objetivo@cig.test']);

        try {
            $this->controller->bloquear(
                Request::make('POST', '/api/usuarios/' . $objetivo['id'] . '/bloquear', [], [
                    'bloquear' => true,
                ]),
                ['id' => (string) $objetivo['id']]
            );
            self::fail('Debio lanzar ValidationException.');
        } catch (ValidationException $e) {
            self::assertSame(422, $e->status());
            self::assertArrayHasKey('motivo', $e->errors());
        }
    }
}
