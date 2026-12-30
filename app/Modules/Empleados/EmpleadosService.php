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

namespace Cig\Modules\Empleados;

use Cig\Core\ConflictException;
use Cig\Core\Database\DatabaseInterface;
use Cig\Core\ValidationException;
use Cig\Modules\Usuarios\UsuariosRepository;
use Cig\Security\AuditLogger;
use PDOException;
use function Cig\Core\now_utc;

/**
 * Reglas de negocio del módulo Empleados.
 *
 * DECISIONES DOCUMENTADAS:
 *
 * 1. HISTORIAL POR AUDITORÍA: el modelo de datos NO tiene tabla de historial
 *    para empleados. El historial de cambios lo deja la auditoría: cada cambio
 *    de estado registra en registro_auditoria una fila CAMBIO_ESTADO con
 *    estado_anterior y estado_nuevo (mas motivo_baja cuando aplica). No existe
 *    otra bitácora de cambios de empleado.
 *
 * 2. BAJA COMO SOFT DELETE: no hay borrado físico ni mecanismo de soft delete
 *    separado; el estado BAJA cumple ese rol (los empleados se conservan para
 *    la trazabilidad histórica de ventas/turnos).
 *
 * 3. TRANSICIONES: BAJA es terminal (un empleado dado de baja no puede
 *    reactivarse; se registra uno nuevo), espejo de la regla del sistema
 *    anterior. El paso a BAJA exige motivo y que el empleado NO tenga
 *    usuarios activos asociados (los usuarios se desactivan primero).
 *
 * 4. CODIGO AUTOGENERADO: 'EMP-' + secuencial de 4 dígitos generado con
 *    candado asesor 910001 dentro de la transacción de alta (ver Repository).
 */
final class EmpleadosService
{
    public function __construct(
        private readonly DatabaseInterface $db,
        private readonly EmpleadosRepository $repo,
        private readonly UsuariosRepository $usuarios,
        private readonly AuditLogger $audit
    ) {
    }

    /**
     * Listado paginado con filtros (buscar/estado/departamento_id/puesto_id).
     *
     * @param array<string, mixed> $params
     * @return array{data: array<int, array<string, mixed>>, total: int, pagina: int, por_pagina: int}
     */
    public function listar(array $params): array
    {
        $estado = trim((string) ($params['estado'] ?? ''));
        if ($estado !== '' && !in_array($estado, EmpleadosRepository::ESTADOS, true)) {
            throw new ValidationException(
                'El estado debe ser ACTIVO, INACTIVO o BAJA.',
                ['estado' => ['El estado debe ser ACTIVO, INACTIVO o BAJA.']]
            );
        }

        return $this->repo->buscar(
            $params,
            max(1, (int) ($params['pagina'] ?? 1)),
            max(1, (int) ($params['por_pagina'] ?? 20))
        );
    }

    /**
     * Detalle de un empleado con nombres de puesto y departamento resueltos.
     *
     * @return array<string, mixed>
     */
    public function ver(string $id): array
    {
        return $this->repo->findOrFailConNombres($id);
    }

    /**
     * Crea un empleado con codigo autogenerado. La existencia de puesto y
     * departamento la garantiza la FK del INSERT: una violación se captura y
     * traduce a ValidationException amable.
     *
     * @param array<string, mixed> $datos
     * @return array<string, mixed> Empleado creado con nombres resueltos.
     */
    public function crear(array $datos, string $usuarioId): array
    {
        $fila = [
            'nombre' => trim((string) ($datos['nombre'] ?? '')),
            'apellido_paterno' => trim((string) ($datos['apellido_paterno'] ?? '')),
            'apellido_materno' => $this->opcional($datos, 'apellido_materno'),
            'fecha_nacimiento' => $this->opcional($datos, 'fecha_nacimiento'),
            'telefono' => $this->opcional($datos, 'telefono'),
            'email' => $this->opcional($datos, 'email'),
            'direccion' => $this->opcional($datos, 'direccion'),
            'puesto_id' => $this->opcional($datos, 'puesto_id'),
            'departamento_id' => $this->opcional($datos, 'departamento_id'),
            'fecha_ingreso' => trim((string) ($datos['fecha_ingreso'] ?? '')) !== ''
                ? (string) $datos['fecha_ingreso']
                : now_utc(), // fecha de ingreso por defecto: ahora.
            'notas' => $this->opcional($datos, 'notas'),
        ];
        if ($fila['nombre'] === '' || $fila['apellido_paterno'] === '') {
            throw new ValidationException('El nombre y el apellido paterno son obligatorios.', [
                'nombre' => ['El campo nombre es obligatorio.'],
                'apellido_paterno' => ['El campo apellido_paterno es obligatorio.'],
            ]);
        }

        try {
            $id = $this->db->transactional(function () use ($fila): string {
                $fila['codigo_empleado'] = $this->repo->siguienteCodigo();
                return $this->repo->insert($fila);
            });
        } catch (PDOException $e) {
            throw EmpleadosRepository::traducirErrorIntegridad($e);
        }

        $empleado = $this->repo->findOrFailConNombres($id);
        $this->audit->log('CREAR', 'empleados', $id, null, $empleado);
        return $empleado;
    }

    /**
     * Actualización parcial: solo se modifican los campos presentes.
     *
     * @param array<string, mixed> $datos
     * @return array<string, mixed> Empleado actualizado con nombres resueltos.
     */
    public function actualizar(string $id, array $datos, string $usuarioId): array
    {
        $empleado = $this->repo->findOrFailConNombres($id);

        $campos = ['nombre', 'apellido_paterno', 'apellido_materno', 'fecha_nacimiento', 'telefono',
            'email', 'direccion', 'puesto_id', 'departamento_id', 'fecha_ingreso', 'notas'];
        $cambios = [];
        foreach ($campos as $campo) {
            if (array_key_exists($campo, $datos)) {
                $valor = $datos[$campo];
                $cambios[$campo] = is_string($valor) && trim($valor) === '' ? null : $valor;
            }
        }
        if (isset($cambios['nombre']) && trim((string) $cambios['nombre']) === '') {
            throw new ValidationException('El nombre es obligatorio.', ['nombre' => ['El campo nombre es obligatorio.']]);
        }
        if (isset($cambios['apellido_paterno']) && trim((string) $cambios['apellido_paterno']) === '') {
            throw new ValidationException(
                'El apellido paterno es obligatorio.',
                ['apellido_paterno' => ['El campo apellido_paterno es obligatorio.']]
            );
        }
        if ($cambios === []) {
            return $empleado;
        }

        try {
            $this->repo->update($id, $cambios);
        } catch (PDOException $e) {
            throw EmpleadosRepository::traducirErrorIntegridad($e);
        }

        $actualizado = $this->repo->findOrFailConNombres($id);
        $this->audit->log('ACTUALIZAR', 'empleados', $id, $empleado, $actualizado);
        return $actualizado;
    }

    /**
     * Cambio de estado con reglas (ver decisions 1-3 de la clase).
     *
     * @param string $id           Id del empleado.
     * @param string $estado       ACTIVO | INACTIVO | BAJA.
     * @param string|null $motivoBaja Obligatorio cuando $estado es BAJA.
     */
    public function cambiarEstado(string $id, string $estado, ?string $motivoBaja, string $usuarioId): void
    {
        if (!in_array($estado, EmpleadosRepository::ESTADOS, true)) {
            throw new ValidationException(
                'El estado debe ser ACTIVO, INACTIVO o BAJA.',
                ['estado' => ['El estado debe ser ACTIVO, INACTIVO o BAJA.']]
            );
        }

        $empleado = $this->repo->findOrFail($id);
        $anterior = (string) $empleado['estado'];
        if ($anterior === $estado) {
            return; // sin cambio de estado: no hay nada que validar ni auditar.
        }
        if ($anterior === 'BAJA') {
            throw new ConflictException(
                'Un empleado dado de baja no puede reactivarse; registre un nuevo empleado.'
            );
        }
        if ($estado === 'BAJA') {
            if ($motivoBaja === null || trim($motivoBaja) === '') {
                throw new ValidationException(
                    'El motivo de baja es obligatorio para dar de baja a un empleado.',
                    ['motivo_baja' => ['El motivo de baja es obligatorio.']]
                );
            }
            if ($this->usuarios->countActivosPorEmpleado($id) > 0) {
                throw new ConflictException('El empleado tiene usuarios asociados; desactívelos primero.');
            }
        }

        $motivo = $estado === 'BAJA' ? trim((string) $motivoBaja) : null;
        $this->repo->cambiarEstado($id, $estado, $motivo);

        // HISTORIAL POR AUDITORÍA (decisión 1): el registro de este cambio
        // vive en registro_auditoria con estado_anterior/estado_nuevo.
        $this->audit->log('CAMBIO_ESTADO', 'empleados', $id, ['estado' => $anterior], [
            'estado' => $estado,
            'motivo_baja' => $motivo,
        ]);
    }

    // ==========================================================================
    // Puestos
    // ==========================================================================

    /** @return array<int, array<string, mixed>> */
    public function listarPuestos(): array
    {
        return $this->repo->puestos();
    }

    /**
     * @param array<string, mixed> $datos
     * @return array<string, mixed>
     */
    public function crearPuesto(array $datos, string $usuarioId): array
    {
        $nombre = trim((string) ($datos['nombre'] ?? ''));
        if ($nombre === '') {
            throw new ValidationException('El nombre del puesto es obligatorio.', ['nombre' => ['El campo nombre es obligatorio.']]);
        }
        if ($this->repo->puestoPorNombre($nombre) !== null) {
            throw new ConflictException('Ya existe un puesto con ese nombre.');
        }

        $id = $this->repo->puestoInsert([
            'nombre' => $nombre,
            'descripcion' => $this->opcional($datos, 'descripcion'),
            'nivel' => $this->opcional($datos, 'nivel'),
            'activo' => 1,
        ]);
        $puesto = $this->repo->puestoFindOrFail($id);
        $this->audit->log('CREAR', 'puestos', $id, null, $puesto);
        return $puesto;
    }

    /**
     * @param array<string, mixed> $datos
     * @return array<string, mixed>
     */
    public function actualizarPuesto(string $id, array $datos, string $usuarioId): array
    {
        $puesto = $this->repo->puestoFindOrFail($id);

        $cambios = [];
        foreach (['nombre', 'descripcion', 'nivel'] as $campo) {
            if (array_key_exists($campo, $datos)) {
                $cambios[$campo] = $datos[$campo];
            }
        }
        if (array_key_exists('activo', $datos)) {
            $cambios['activo'] = filter_var($datos['activo'], FILTER_VALIDATE_BOOL) ? 1 : 0;
        }
        if (isset($cambios['nombre'])) {
            $nombre = trim((string) $cambios['nombre']);
            if ($nombre === '') {
                throw new ValidationException('El nombre del puesto es obligatorio.', ['nombre' => ['El campo nombre es obligatorio.']]);
            }
            $duplicado = $this->repo->puestoPorNombre($nombre);
            if ($duplicado !== null && (string) $duplicado['id'] !== $id) {
                throw new ConflictException('Ya existe un puesto con ese nombre.');
            }
        }
        if ($cambios === []) {
            return $puesto;
        }

        $this->repo->puestoUpdate($id, $cambios);
        $actualizado = $this->repo->puestoFindOrFail($id);
        $this->audit->log('ACTUALIZAR', 'puestos', $id, $puesto, $actualizado);
        return $actualizado;
    }

    /**
     * Baja lógica del puesto. Si tiene empleados vinculados se rechaza: hay
     * que reasignarlos primero (los históricos conservan la referencia).
     */
    public function eliminarPuesto(string $id, string $usuarioId): void
    {
        $puesto = $this->repo->puestoFindOrFail($id);
        if ($this->repo->countEmpleadosPorPuesto($id) > 0) {
            throw new ConflictException('El puesto tiene empleados asociados; reasigne o dé de baja a los empleados primero.');
        }
        $this->repo->puestoDesactivar($id);
        $this->audit->log('ELIMINAR', 'puestos', $id, $puesto, ['activo' => 0]);
    }

    // ==========================================================================
    // Departamentos
    // ==========================================================================

    /** @return array<int, array<string, mixed>> */
    public function listarDepartamentos(): array
    {
        return $this->repo->departamentos();
    }

    /**
     * @param array<string, mixed> $datos
     * @return array<string, mixed>
     */
    public function crearDepartamento(array $datos, string $usuarioId): array
    {
        $nombre = trim((string) ($datos['nombre'] ?? ''));
        if ($nombre === '') {
            throw new ValidationException('El nombre del departamento es obligatorio.', ['nombre' => ['El campo nombre es obligatorio.']]);
        }
        if ($this->repo->departamentoPorNombre($nombre) !== null) {
            throw new ConflictException('Ya existe un departamento con ese nombre.');
        }

        $id = $this->repo->departamentoInsert([
            'nombre' => $nombre,
            'descripcion' => $this->opcional($datos, 'descripcion'),
            'activo' => 1,
        ]);
        $departamento = $this->repo->departamentoFindOrFail($id);
        $this->audit->log('CREAR', 'departamentos', $id, null, $departamento);
        return $departamento;
    }

    /**
     * @param array<string, mixed> $datos
     * @return array<string, mixed>
     */
    public function actualizarDepartamento(string $id, array $datos, string $usuarioId): array
    {
        $departamento = $this->repo->departamentoFindOrFail($id);

        $cambios = [];
        foreach (['nombre', 'descripcion'] as $campo) {
            if (array_key_exists($campo, $datos)) {
                $cambios[$campo] = $datos[$campo];
            }
        }
        if (array_key_exists('activo', $datos)) {
            $cambios['activo'] = filter_var($datos['activo'], FILTER_VALIDATE_BOOL) ? 1 : 0;
        }
        if (isset($cambios['nombre'])) {
            $nombre = trim((string) $cambios['nombre']);
            if ($nombre === '') {
                throw new ValidationException('El nombre del departamento es obligatorio.', ['nombre' => ['El campo nombre es obligatorio.']]);
            }
            $duplicado = $this->repo->departamentoPorNombre($nombre);
            if ($duplicado !== null && (string) $duplicado['id'] !== $id) {
                throw new ConflictException('Ya existe un departamento con ese nombre.');
            }
        }
        if ($cambios === []) {
            return $departamento;
        }

        $this->repo->departamentoUpdate($id, $cambios);
        $actualizado = $this->repo->departamentoFindOrFail($id);
        $this->audit->log('ACTUALIZAR', 'departamentos', $id, $departamento, $actualizado);
        return $actualizado;
    }

    /**
     * Baja lógica del departamento. Si tiene empleados vinculados se rechaza
     * (misma política que puestos).
     */
    public function eliminarDepartamento(string $id, string $usuarioId): void
    {
        $departamento = $this->repo->departamentoFindOrFail($id);
        if ($this->repo->countEmpleadosPorDepartamento($id) > 0) {
            throw new ConflictException('El departamento tiene empleados asociados; reasigne o dé de baja a los empleados primero.');
        }
        $this->repo->departamentoDesactivar($id);
        $this->audit->log('ELIMINAR', 'departamentos', $id, $departamento, ['activo' => 0]);
    }

    // ==========================================================================
    // Privados
    // ==========================================================================

    /**
     * Valor opcional: null cuando viene ausente o vacío.
     *
     * @param array<string, mixed> $datos
     */
    private function opcional(array $datos, string $campo): mixed
    {
        $valor = $datos[$campo] ?? null;
        if ($valor === null) {
            return null;
        }
        return is_string($valor) && trim($valor) === '' ? null : $valor;
    }
}
