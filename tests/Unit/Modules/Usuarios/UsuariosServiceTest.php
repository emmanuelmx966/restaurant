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

use Cig\Core\ConflictException;
use Cig\Core\Database\DatabaseInterface;
use Cig\Core\NotFoundException;
use Cig\Core\ValidationException;
use Cig\Modules\Usuarios\UsuariosService;
use Cig\Security\PasswordHasher;
use Cig\Tests\Support\ModulosDbHelper;
use PHPUnit\Framework\TestCase;

/**
 * Pruebas del servicio de Usuarios: asociación obligatoria
 * Usuario-Empleado, unicidad de correo, política de contraseñas con
 * PasswordHasher, reglas de último administrador y de autobloqueo, y la
 * exclusión de password_hash de toda respuesta.
 */
final class UsuariosServiceTest extends TestCase
{
    private DatabaseInterface $db;

    private UsuariosService $service;

    private PasswordHasher $hasher;

    protected function setUp(): void
    {
        $this->db = ModulosDbHelper::db();
        $this->service = ModulosDbHelper::usuariosService($this->db);
        $this->hasher = new PasswordHasher(ModulosDbHelper::config());
    }

    /**
     * Datos base de creación con sobrescrituras (array_merge: el operador +
     * NO sobrescribe claves existentes y romperia las pruebas).
     *
     * @param array<string, mixed> $sobrescribir
     * @return array<string, mixed>
     */
    private function datosBase(array $sobrescribir = []): array
    {
        return array_merge([
            'email' => 'cajero-' . bin2hex(random_bytes(4)) . '@cig.test',
            'password' => 'PasswordSegura1',
            'nombre_completo' => 'Cajero De Prueba',
            'rol' => 'CAJERO',
        ], $sobrescribir);
    }

    public function testCrearCajeroSinEmpleadoFalla(): void
    {
        $this->expectException(ValidationException::class);
        $this->expectExceptionMessage('Los usuarios operativos deben asociarse a un empleado activo.');
        $this->service->crear($this->datosBase(), 'u-admin');
    }

    public function testCrearConEmpleadoInactivoFalla(): void
    {
        $empleado = ModulosDbHelper::seedEmpleado($this->db, ['estado' => 'INACTIVO']);

        $this->expectException(ValidationException::class);
        $this->expectExceptionMessage('Los usuarios operativos deben asociarse a un empleado activo.');
        $this->service->crear($this->datosBase(['empleado_id' => $empleado['id']]), 'u-admin');
    }

    public function testCrearInvitadoConEmpleadoFalla(): void
    {
        $empleado = ModulosDbHelper::seedEmpleado($this->db);

        $this->expectException(ValidationException::class);
        $this->expectExceptionMessage('El Invitado de Auditoría no se asocia a un empleado.');
        $this->service->crear($this->datosBase([
            'rol' => 'INVITADO_AUDITORIA',
            'empleado_id' => $empleado['id'],
        ]), 'u-admin');
    }

    public function testCrearInvitadoSinEmpleadoOk(): void
    {
        $usuario = $this->service->crear($this->datosBase([
            'email' => 'auditor@cig.test',
            'rol' => 'INVITADO_AUDITORIA',
        ]), 'u-admin');

        self::assertSame('INVITADO_AUDITORIA', (string) $usuario['rol']);
        self::assertNull($usuario['empleado_id']);
        self::assertArrayNotHasKey('password_hash', $usuario);
    }

    public function testCrearConEmpleadoActivoOkYResuelveNombre(): void
    {
        $empleado = ModulosDbHelper::seedEmpleado($this->db, ['nombre' => 'Rosa', 'apellido_paterno' => 'Diaz']);

        $usuario = $this->service->crear($this->datosBase(['empleado_id' => $empleado['id']]), 'u-admin');
        self::assertSame('Rosa Diaz', (string) $usuario['empleado_nombre']);
    }

    public function testEmpleadoNoPuedeTenerDosUsuarios(): void
    {
        $empleado = ModulosDbHelper::seedEmpleado($this->db);
        $this->service->crear($this->datosBase(['empleado_id' => $empleado['id']]), 'u-admin');

        $this->expectException(ConflictException::class);
        $this->expectExceptionMessage('ya tiene una cuenta de usuario vinculada');
        $this->service->crear($this->datosBase(['empleado_id' => $empleado['id']]), 'u-admin');
    }

    public function testEmailDuplicadoLanza409(): void
    {
        $empleado = ModulosDbHelper::seedEmpleado($this->db);
        $datos = $this->datosBase(['empleado_id' => $empleado['id']]);
        $this->service->crear($datos, 'u-admin');

        $otro = ModulosDbHelper::seedEmpleado($this->db);
        $this->expectException(ConflictException::class);
        $this->expectExceptionMessage('Ya existe una cuenta con ese correo.');
        $this->service->crear($this->datosBase([
            'email' => (string) $datos['email'],
            'empleado_id' => $otro['id'],
        ]), 'u-admin');
    }

    public function testPasswordSeHasheaConPasswordHasherYVerifica(): void
    {
        $empleado = ModulosDbHelper::seedEmpleado($this->db);
        $usuario = $this->service->crear($this->datosBase(['empleado_id' => $empleado['id']]), 'u-admin');

        $fila = $this->db->queryOne('SELECT password_hash FROM usuarios WHERE id = :id', ['id' => $usuario['id']]);
        $hash = (string) $fila['password_hash'];

        self::assertNotSame('PasswordSegura1', $hash);
        self::assertTrue($this->hasher->verify('PasswordSegura1', $hash));
        self::assertTrue(password_verify('PasswordSegura1', $hash));
        self::assertFalse(password_verify('OtraPassword99', $hash));
        self::assertContains($this->hasher->algoritmo(), ['argon2id', 'argon2i', 'bcrypt']);
    }

    public function testPasswordCortaRechazadaPorPolitica(): void
    {
        $empleado = ModulosDbHelper::seedEmpleado($this->db);

        $this->expectException(ValidationException::class);
        $this->service->crear($this->datosBase([
            'empleado_id' => $empleado['id'],
            'password' => 'corta',
        ]), 'u-admin');
    }

    public function testActualizarSinPasswordNoCambiaElHash(): void
    {
        $empleado = ModulosDbHelper::seedEmpleado($this->db);
        $usuario = $this->service->crear($this->datosBase(['empleado_id' => $empleado['id']]), 'u-admin');
        $hashOriginal = (string) $this->db->queryOne(
            'SELECT password_hash FROM usuarios WHERE id = :id',
            ['id' => $usuario['id']]
        )['password_hash'];

        $this->service->actualizar((string) $usuario['id'], ['nombre_completo' => 'Nuevo Nombre'], 'u-admin');

        $hashDespues = (string) $this->db->queryOne(
            'SELECT password_hash FROM usuarios WHERE id = :id',
            ['id' => $usuario['id']]
        )['password_hash'];
        self::assertSame($hashOriginal, $hashDespues);
    }

    public function testActualizarConPasswordRehashea(): void
    {
        $empleado = ModulosDbHelper::seedEmpleado($this->db);
        $usuario = $this->service->crear($this->datosBase(['empleado_id' => $empleado['id']]), 'u-admin');
        $hashOriginal = (string) $this->db->queryOne(
            'SELECT password_hash FROM usuarios WHERE id = :id',
            ['id' => $usuario['id']]
        )['password_hash'];

        $this->service->actualizar((string) $usuario['id'], ['password' => 'PasswordNueva9'], 'u-admin');

        $hashNuevo = (string) $this->db->queryOne(
            'SELECT password_hash FROM usuarios WHERE id = :id',
            ['id' => $usuario['id']]
        )['password_hash'];
        self::assertNotSame($hashOriginal, $hashNuevo);
        self::assertTrue($this->hasher->verify('PasswordNueva9', $hashNuevo));
    }

    public function testNoSePuedeDesactivarAlUltimoAdministradorActivo(): void
    {
        $empleado = ModulosDbHelper::seedEmpleado($this->db);
        $admin = $this->service->crear($this->datosBase([
            'email' => 'admin@cig.test',
            'rol' => 'ADMIN',
            'empleado_id' => $empleado['id'],
        ]), 'u-sistema');

        try {
            $this->service->eliminar((string) $admin['id'], 'u-sistema');
            self::fail('Debio lanzar ConflictException.');
        } catch (ConflictException $e) {
            self::assertSame('No se puede desactivar al último administrador activo.', $e->getMessage());
        }
        // Sigue activo.
        self::assertSame(1, (int) $this->db->queryOne(
            'SELECT activo FROM usuarios WHERE id = :id',
            ['id' => $admin['id']]
        )['activo']);
    }

    public function testDesactivarAdminConOtroAdminOk(): void
    {
        $empleado1 = ModulosDbHelper::seedEmpleado($this->db);
        $empleado2 = ModulosDbHelper::seedEmpleado($this->db);
        $admin1 = $this->service->crear($this->datosBase([
            'email' => 'admin1@cig.test', 'rol' => 'ADMIN', 'empleado_id' => $empleado1['id'],
        ]), 'u');
        $admin2 = $this->service->crear($this->datosBase([
            'email' => 'admin2@cig.test', 'rol' => 'ADMIN', 'empleado_id' => $empleado2['id'],
        ]), 'u');

        $this->service->eliminar((string) $admin1['id'], 'u');
        self::assertSame(0, (int) $this->db->queryOne(
            'SELECT activo FROM usuarios WHERE id = :id',
            ['id' => $admin1['id']]
        )['activo']);
        self::assertNotNull($admin2);
    }

    public function testNoSePuedeCambiarRolDelUltimoAdministrador(): void
    {
        $empleado = ModulosDbHelper::seedEmpleado($this->db);
        $admin = $this->service->crear($this->datosBase([
            'email' => 'admin@cig.test', 'rol' => 'ADMIN', 'empleado_id' => $empleado['id'],
        ]), 'u');

        $this->expectException(ConflictException::class);
        $this->expectExceptionMessage('No se puede cambiar el rol del último administrador activo.');
        $this->service->actualizar((string) $admin['id'], ['rol' => 'GERENTE'], 'u');
    }

    public function testActualizarARolConvencionalExigeEmpleadoActivo(): void
    {
        $empleado = ModulosDbHelper::seedEmpleado($this->db);
        $invitado = $this->service->crear($this->datosBase([
            'email' => 'auditor@cig.test', 'rol' => 'INVITADO_AUDITORIA',
        ]), 'u');

        // Invitado -> CAJERO sin empleado: rechazado.
        try {
            $this->service->actualizar((string) $invitado['id'], ['rol' => 'CAJERO'], 'u');
            self::fail('Debio lanzar ValidationException.');
        } catch (ValidationException $e) {
            self::assertSame('Los usuarios operativos deben asociarse a un empleado activo.', $e->getMessage());
        }

        // Invitado -> CAJERO con empleado activo: permitido.
        $actualizado = $this->service->actualizar((string) $invitado['id'], [
            'rol' => 'CAJERO',
            'empleado_id' => $empleado['id'],
        ], 'u');
        self::assertSame('CAJERO', (string) $actualizado['rol']);
        self::assertSame($empleado['id'], $actualizado['empleado_id']);
    }

    public function testNoSePuedeBloquearAUnoMismo(): void
    {
        $empleado = ModulosDbHelper::seedEmpleado($this->db);
        $usuario = $this->service->crear($this->datosBase(['empleado_id' => $empleado['id']]), 'u');

        $this->expectException(ConflictException::class);
        $this->expectExceptionMessage('No puede bloquear su propio usuario.');
        $this->service->bloquear((string) $usuario['id'], true, 'Prueba', (string) $usuario['id']);
    }

    public function testBloquearExigeMotivoYLoRegistra(): void
    {
        $empleado = ModulosDbHelper::seedEmpleado($this->db);
        $usuario = $this->service->crear($this->datosBase(['empleado_id' => $empleado['id']]), 'u');
        $otro = ModulosDbHelper::seedUsuario($this->db, ['rol' => 'ADMIN']);

        try {
            $this->service->bloquear((string) $usuario['id'], true, null, (string) $otro['id']);
            self::fail('Debio lanzar ValidationException.');
        } catch (ValidationException $e) {
            self::assertSame('Debe indicar el motivo del bloqueo.', $e->getMessage());
        }

        $this->service->bloquear((string) $usuario['id'], true, 'Uso indebido', (string) $otro['id']);
        $fila = $this->db->queryOne('SELECT bloqueado, motivo_bloqueo FROM usuarios WHERE id = :id', ['id' => $usuario['id']]);
        self::assertSame(1, (int) $fila['bloqueado']);
        self::assertSame('Uso indebido', (string) $fila['motivo_bloqueo']);

        // Desbloquear limpia el motivo.
        $this->service->bloquear((string) $usuario['id'], false, null, (string) $otro['id']);
        $fila = $this->db->queryOne('SELECT bloqueado, motivo_bloqueo FROM usuarios WHERE id = :id', ['id' => $usuario['id']]);
        self::assertSame(0, (int) $fila['bloqueado']);
        self::assertNull($fila['motivo_bloqueo']);
    }

    public function testListadoYNuncaExponePasswordHash(): void
    {
        $empleado = ModulosDbHelper::seedEmpleado($this->db);
        $this->service->crear($this->datosBase(['empleado_id' => $empleado['id']]), 'u');
        ModulosDbHelper::seedUsuario($this->db, ['email' => 'invitado@cig.test', 'rol' => 'INVITADO_AUDITORIA']);

        $listado = $this->service->listar([]);
        self::assertSame(2, $listado['total']);
        foreach ($listado['data'] as $fila) {
            self::assertArrayNotHasKey('password_hash', $fila);
        }

        // Filtros.
        self::assertSame(1, $this->service->listar(['rol' => 'CAJERO'])['total']);
        self::assertSame(1, $this->service->listar(['buscar' => 'cajero'])['total']);
        self::assertSame(0, $this->service->listar(['bloqueado' => 'true'])['total']);
    }

    public function testVerUsuarioInexistenteLanza404(): void
    {
        $this->expectException(NotFoundException::class);
        $this->service->ver('usuario-inexistente-000000000');
    }
}
