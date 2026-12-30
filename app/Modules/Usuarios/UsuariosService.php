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

namespace Cig\Modules\Usuarios;

use Cig\Core\ConflictException;
use Cig\Core\ValidationException;
use Cig\Modules\Empleados\EmpleadosRepository;
use Cig\Security\AuditLogger;
use Cig\Security\PasswordHasher;

/**
 * Reglas de negocio del módulo Usuarios.
 *
 * REGLA CRITICA DE ASOCIACIÓN USUARIO-EMPLEADO (DEVELOPMENT.md seccion 4):
 * - Toda cuenta convencional (ADMIN, GERENTE, CAJERO, COCINA) EXIGE
 *   empleado_id asociado a un empleado ACTIVO (relación 1:1 por la UNIQUE de
 *   la migración).
 * - INVITADO_AUDITORIA es la única excepción: su empleado_id DEBE ser null.
 *
 * Reglas adicionales:
 * - El correo es único (ConflictException si ya existe).
 * - password: obligatoria al crear (política de PasswordHasher: 8-72 bytes);
 *   opcional al actualizar (ausente = no cambia; presente = se valida y
 *   rehashea SIEMPRE con PasswordHasher).
 * - No se puede desactivar (DELETE) ni cambiar el rol del último ADMIN
 *   activo (ConflictException).
 * - No se puede bloquear a uno mismo (el usuario actual llega por parámetro).
 * - DELETE es desactivación (activo = 0): no existe borrado físico, para
 *   preservar la trazabilidad de auditoría.
 */
final class UsuariosService
{
    public function __construct(
        private readonly UsuariosRepository $repo,
        private readonly EmpleadosRepository $empleados,
        private readonly PasswordHasher $hasher,
        private readonly AuditLogger $audit
    ) {
    }

    /**
     * Listado paginado con filtros (rol, buscar email/nombre, activo,
     * bloqueado). Nunca devuelve password_hash.
     *
     * @param array<string, mixed> $params
     * @return array{data: array<int, array<string, mixed>>, total: int, pagina: int, por_pagina: int}
     */
    public function listar(array $params): array
    {
        $rol = trim((string) ($params['rol'] ?? ''));
        if ($rol !== '' && !in_array($rol, UsuariosRepository::ROLES, true)) {
            throw new ValidationException('El rol indicado no es válido.', ['rol' => ['El rol indicado no es válido.']]);
        }

        $filtros = array_intersect_key($params, array_flip(['rol', 'buscar', 'activo', 'bloqueado']));
        return $this->repo->buscar(
            $filtros,
            max(1, (int) ($params['pagina'] ?? 1)),
            max(1, (int) ($params['por_pagina'] ?? 20))
        );
    }

    /** Detalle SIN password_hash. @return array<string, mixed> */
    public function ver(string $id): array
    {
        return $this->repo->findSeguroOrFail($id);
    }

    /**
     * Crea un usuario. Reglas de asociación y password ver clase.
     *
     * @param array<string, mixed> $datos
     * @return array<string, mixed> Usuario creado (sin password_hash).
     */
    public function crear(array $datos, string $usuarioId): array
    {
        $email = strtolower(trim((string) ($datos['email'] ?? '')));
        $rol = (string) ($datos['rol'] ?? '');
        $password = (string) ($datos['password'] ?? '');
        if ($email === '' || $rol === '' || $password === '') {
            throw new ValidationException('email, rol y password son obligatorios.', [
                'email' => ['El campo email es obligatorio.'],
                'rol' => ['El campo rol es obligatorio.'],
                'password' => ['El campo password es obligatorio.'],
            ]);
        }
        if (!in_array($rol, UsuariosRepository::ROLES, true)) {
            throw new ValidationException('El rol indicado no es válido.', ['rol' => ['El rol indicado no es válido.']]);
        }
        if ($this->repo->existeEmail($email)) {
            throw new ConflictException('Ya existe una cuenta con ese correo.');
        }

        $empleadoId = $this->normalizarAsociacion($rol, $this->idONull($datos['empleado_id'] ?? null));
        if ($empleadoId !== null && $this->repo->existeUsuarioPorEmpleado($empleadoId)) {
            // Relación 1:1 (uq_usuarios_empleado_id de la migración).
            throw new ConflictException('El empleado indicado ya tiene una cuenta de usuario vinculada.');
        }

        // La política de contraseña (8-72 bytes) la valida PasswordHasher
        // ANTES de hashear; el hash SIEMPRE se genera con PasswordHasher.
        $hash = $this->hasher->hash($password);

        $id = $this->repo->insertar([
            'email' => $email,
            'password_hash' => $hash,
            'nombre_completo' => trim((string) ($datos['nombre_completo'] ?? '')),
            'rol' => $rol,
            'empleado_id' => $empleadoId,
            'activo' => 1,
            'bloqueado' => 0,
        ]);

        $usuario = $this->repo->findSeguroOrFail($id);
        $this->audit->log('CREAR', 'usuarios', $id, null, $usuario);
        return $usuario;
    }

    /**
     * Actualización parcial: email, nombre_completo, rol, empleado_id,
     * password (opcional: ausente = no cambia) y activo.
     *
     * @param array<string, mixed> $datos
     * @return array<string, mixed> Usuario actualizado (sin password_hash).
     */
    public function actualizar(string $id, array $datos, string $usuarioActualId): array
    {
        $usuario = $this->repo->findSeguroOrFail($id);

        $cambios = [];

        if (array_key_exists('email', $datos)) {
            $email = strtolower(trim((string) $datos['email']));
            if ($email === '') {
                throw new ValidationException('El correo es obligatorio.', ['email' => ['El campo email es obligatorio.']]);
            }
            if ($this->repo->existeEmail($email, $id)) {
                throw new ConflictException('Ya existe una cuenta con ese correo.');
            }
            $cambios['email'] = $email;
        }
        if (array_key_exists('nombre_completo', $datos)) {
            $nombre = trim((string) $datos['nombre_completo']);
            if ($nombre === '') {
                throw new ValidationException('El nombre completo es obligatorio.', ['nombre_completo' => ['El campo nombre_completo es obligatorio.']]);
            }
            $cambios['nombre_completo'] = $nombre;
        }

        // Rol y empleado se validan CONJUNTAMENTE con el estado final.
        $rolFinal = array_key_exists('rol', $datos) ? (string) $datos['rol'] : (string) $usuario['rol'];
        if (array_key_exists('rol', $datos) && !in_array($rolFinal, UsuariosRepository::ROLES, true)) {
            throw new ValidationException('El rol indicado no es válido.', ['rol' => ['El rol indicado no es válido.']]);
        }
        $empleadoFinal = array_key_exists('empleado_id', $datos)
            ? $this->idONull($datos['empleado_id'])
            : $this->idONull($usuario['empleado_id']);
        if (array_key_exists('rol', $datos) || array_key_exists('empleado_id', $datos)) {
            $empleadoFinal = $this->normalizarAsociacion($rolFinal, $empleadoFinal);
            if ($empleadoFinal !== null && $this->repo->existeUsuarioPorEmpleado($empleadoFinal, $id)) {
                // Relación 1:1 (uq_usuarios_empleado_id de la migración).
                throw new ConflictException('El empleado indicado ya tiene una cuenta de usuario vinculada.');
            }
            $cambios['rol'] = $rolFinal;
            $cambios['empleado_id'] = $empleadoFinal;
        }

        $activoFinal = array_key_exists('activo', $datos)
            ? filter_var($datos['activo'], FILTER_VALIDATE_BOOL)
            : self::verdadero($usuario['activo']);
        if (array_key_exists('activo', $datos)) {
            $cambios['activo'] = $activoFinal ? 1 : 0;
        }

        // Regla del último administrador activo: no degradar su rol ni
        // desactivarlo si no queda otro ADMIN activo.
        if ((string) $usuario['rol'] === 'ADMIN' && self::verdadero($usuario['activo'])
            && ($rolFinal !== 'ADMIN' || !$activoFinal)
            && $this->repo->countAdminsActivos($id) === 0
        ) {
            throw new ConflictException(
                $rolFinal !== 'ADMIN'
                    ? 'No se puede cambiar el rol del último administrador activo.'
                    : 'No se puede desactivar al último administrador activo.'
            );
        }

        // Password: ausente = no cambia (la columna no se toca); presente =
        // valida política y rehashea SIEMPRE con PasswordHasher.
        if (array_key_exists('password', $datos) && (string) $datos['password'] !== '') {
            $cambios['password_hash'] = $this->hasher->hash((string) $datos['password']);
        }

        if ($cambios === []) {
            return $usuario;
        }

        $this->repo->actualizar($id, $cambios);
        $actualizado = $this->repo->findSeguroOrFail($id);
        $this->audit->log('ACTUALIZAR', 'usuarios', $id, $usuario, $actualizado);
        return $actualizado;
    }

    /**
     * Bloquea/desbloquea una cuenta. El usuario ACTUAL llega por parámetro:
     * nadie puede bloquearse a sí mismo.
     */
    public function bloquear(string $id, bool $bloquear, ?string $motivo, string $usuarioActualId): void
    {
        $usuario = $this->repo->findSeguroOrFail($id);
        if ($id === $usuarioActualId) {
            throw new ConflictException('No puede bloquear su propio usuario.');
        }
        if ($bloquear && ($motivo === null || trim((string) $motivo) === '')) {
            throw new ValidationException(
                'Debe indicar el motivo del bloqueo.',
                ['motivo' => ['El motivo del bloqueo es obligatorio.']]
            );
        }

        $this->repo->actualizar($id, [
            'bloqueado' => $bloquear ? 1 : 0,
            'motivo_bloqueo' => $bloquear ? trim((string) $motivo) : null,
        ]);
        $this->audit->log(
            $bloquear ? 'BLOQUEAR' : 'DESBLOQUEAR',
            'usuarios',
            $id,
            ['bloqueado' => (bool) self::verdadero($usuario['bloqueado'])],
            ['bloqueado' => $bloquear, 'motivo' => $bloquear ? $motivo : null]
        );
    }

    /**
     * DELETE = desactivación (activo = 0). Protegido por la regla del último
     * administrador activo. No existe borrado físico de usuarios.
     */
    public function eliminar(string $id, string $usuarioActualId): void
    {
        $usuario = $this->repo->findSeguroOrFail($id);
        if ((string) $usuario['rol'] === 'ADMIN' && self::verdadero($usuario['activo'])
            && $this->repo->countAdminsActivos($id) === 0
        ) {
            throw new ConflictException('No se puede desactivar al último administrador activo.');
        }

        $this->repo->actualizar($id, ['activo' => 0]);
        $this->audit->log('ELIMINAR', 'usuarios', $id, $usuario, ['activo' => 0]);
    }

    // ==========================================================================
    // Privados
    // ==========================================================================

    /**
     * REGLA CRITICA: valida la asociación usuario-empleado del estado final.
     * - rol convencional: empleado_id obligatorio y de un empleado ACTIVO
     *   (consulta al Repository público del módulo Empleados).
     * - INVITADO_AUDITORIA: empleado_id DEBE ser null.
     *
     * @return string|null El empleado_id normalizado.
     */
    private function normalizarAsociacion(string $rol, ?string $empleadoId): ?string
    {
        if ($rol === 'INVITADO_AUDITORIA') {
            if ($empleadoId !== null) {
                throw new ValidationException(
                    'El Invitado de Auditoría no se asocia a un empleado.',
                    ['empleado_id' => ['El Invitado de Auditoría no admite empleado asociado.']]
                );
            }
            return null;
        }

        if ($empleadoId === null) {
            throw new ValidationException(
                'Los usuarios operativos deben asociarse a un empleado activo.',
                ['empleado_id' => ['Los usuarios operativos deben asociarse a un empleado activo.']]
            );
        }
        if ($this->empleados->findActivo($empleadoId) === null) {
            throw new ValidationException(
                'Los usuarios operativos deben asociarse a un empleado activo.',
                ['empleado_id' => ['Los usuarios operativos deben asociarse a un empleado activo.']]
            );
        }
        return $empleadoId;
    }

    /** @param mixed $valor */
    private function idONull(mixed $valor): ?string
    {
        if ($valor === null || (is_string($valor) && trim($valor) === '')) {
            return null;
        }
        return (string) $valor;
    }

    /** Interpretación portable de booleanos de BD ('0'/'1', 0/1, true/false). */
    private static function verdadero(mixed $valor): bool
    {
        return filter_var($valor, FILTER_VALIDATE_BOOL);
    }
}
