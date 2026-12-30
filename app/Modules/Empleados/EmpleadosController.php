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

use Cig\Core\Request;
use Cig\Core\Response;
use Cig\Core\ValidationException;
use Cig\Security\Validator;

/**
 * Endpoints HTTP del módulo Empleados (mapa de rutas de DEVELOPMENT.md seccion 5).
 *
 * DELETE /api/empleados/{id} es BAJA LOGICA: el estado BAJA cumple el rol de
 * soft delete (no hay borrado físico), por lo que delega en cambiarEstado con
 * 'BAJA' y exige motivo_baja en el cuerpo.
 */
final class EmpleadosController
{
    public function __construct(private readonly EmpleadosService $service)
    {
    }

    /** GET /api/empleados: listado paginado con filtros. */
    public function index(Request $req, array $params): Response
    {
        return Response::json($this->service->listar($req->query()));
    }

    /** POST /api/empleados. */
    public function store(Request $req, array $params): Response
    {
        $validador = Validator::make($req->body(), self::reglasEmpleado());
        if ($validador->fails()) {
            throw new ValidationException('Datos de entrada inválidos.', $validador->errors());
        }
        $empleado = $this->service->crear($validador->validated(), self::usuarioId());
        return Response::json(['data' => $empleado, 'mensaje' => 'Empleado creado correctamente.'], 201);
    }

    /** GET /api/empleados/{id}. */
    public function show(Request $req, array $params): Response
    {
        return Response::json(['data' => $this->service->ver((string) $params['id'])]);
    }

    /** PUT /api/empleados/{id}: actualización parcial. */
    public function update(Request $req, array $params): Response
    {
        $id = (string) $params['id'];
        $validador = Validator::make($req->body(), self::reglasEmpleado(false));
        if ($validador->fails()) {
            throw new ValidationException('Datos de entrada inválidos.', $validador->errors());
        }
        $empleado = $this->service->actualizar($id, $validador->validated(), self::usuarioId());
        return Response::json(['data' => $empleado]);
    }

    /**
     * DELETE /api/empleados/{id}: baja lógica (estado BAJA). Requiere
     * motivo_baja en el cuerpo (JSON) porque BAJA siempre lo exige.
     */
    public function destroy(Request $req, array $params): Response
    {
        $id = (string) $params['id'];
        $validador = Validator::make($req->body(), ['motivo_baja' => 'required|max:255']);
        if ($validador->fails()) {
            throw new ValidationException(
                'Para eliminar un empleado se exige el motivo de baja (el estado BAJA cumple el rol de borrado).',
                $validador->errors()
            );
        }
        $datos = $validador->validated();
        $this->service->cambiarEstado($id, 'BAJA', (string) $datos['motivo_baja'], self::usuarioId());
        return Response::json(['data' => ['id' => $id, 'estado' => 'BAJA'], 'mensaje' => 'Empleado dado de baja.']);
    }

    /** POST /api/empleados/{id}/cambiar-estado {estado, motivo_baja?}. */
    public function cambiarEstado(Request $req, array $params): Response
    {
        $id = (string) $params['id'];
        $validador = Validator::make($req->body(), [
            'estado' => 'required|in:' . implode(',', EmpleadosRepository::ESTADOS),
            'motivo_baja' => 'max:255',
        ]);
        if ($validador->fails()) {
            throw new ValidationException('Datos de entrada inválidos.', $validador->errors());
        }
        $datos = $validador->validated();
        $this->service->cambiarEstado(
            $id,
            (string) $datos['estado'],
            isset($datos['motivo_baja']) && trim((string) $datos['motivo_baja']) !== '' ? (string) $datos['motivo_baja'] : null,
            self::usuarioId()
        );
        return Response::json([
            'data' => ['id' => $id, 'estado' => (string) $datos['estado']],
            'mensaje' => 'Estado actualizado.',
        ]);
    }

    // ==========================================================================
    // Puestos
    // ==========================================================================

    /** GET /api/empleados/puestos. */
    public function puestosIndex(Request $req, array $params): Response
    {
        return Response::json(['data' => $this->service->listarPuestos()]);
    }

    /** POST /api/empleados/puestos. */
    public function puestosStore(Request $req, array $params): Response
    {
        $validador = Validator::make($req->body(), self::reglasCatalogo());
        if ($validador->fails()) {
            throw new ValidationException('Datos de entrada inválidos.', $validador->errors());
        }
        $puesto = $this->service->crearPuesto($validador->validated(), self::usuarioId());
        return Response::json(['data' => $puesto, 'mensaje' => 'Puesto creado correctamente.'], 201);
    }

    /** PUT /api/empleados/puestos/{id}. */
    public function puestosUpdate(Request $req, array $params): Response
    {
        $reglas = self::reglasCatalogo(false);
        $reglas['nivel'] = 'max:255';
        $reglas['activo'] = 'boolean';
        $validador = Validator::make($req->body(), $reglas);
        if ($validador->fails()) {
            throw new ValidationException('Datos de entrada inválidos.', $validador->errors());
        }
        $puesto = $this->service->actualizarPuesto((string) $params['id'], $validador->validated(), self::usuarioId());
        return Response::json(['data' => $puesto]);
    }

    /** DELETE /api/empleados/puestos/{id}. */
    public function puestosDestroy(Request $req, array $params): Response
    {
        $id = (string) $params['id'];
        $this->service->eliminarPuesto($id, self::usuarioId());
        return Response::json(['data' => ['id' => $id, 'eliminado' => true]]);
    }

    // ==========================================================================
    // Departamentos
    // ==========================================================================

    /** GET /api/empleados/departamentos. */
    public function departamentosIndex(Request $req, array $params): Response
    {
        return Response::json(['data' => $this->service->listarDepartamentos()]);
    }

    /** POST /api/empleados/departamentos. */
    public function departamentosStore(Request $req, array $params): Response
    {
        $validador = Validator::make($req->body(), self::reglasCatalogo());
        if ($validador->fails()) {
            throw new ValidationException('Datos de entrada inválidos.', $validador->errors());
        }
        $departamento = $this->service->crearDepartamento($validador->validated(), self::usuarioId());
        return Response::json(['data' => $departamento, 'mensaje' => 'Departamento creado correctamente.'], 201);
    }

    /** PUT /api/empleados/departamentos/{id}. */
    public function departamentosUpdate(Request $req, array $params): Response
    {
        $reglas = self::reglasCatalogo(false);
        $reglas['activo'] = 'boolean';
        $validador = Validator::make($req->body(), $reglas);
        if ($validador->fails()) {
            throw new ValidationException('Datos de entrada inválidos.', $validador->errors());
        }
        $departamento = $this->service->actualizarDepartamento((string) $params['id'], $validador->validated(), self::usuarioId());
        return Response::json(['data' => $departamento]);
    }

    /** DELETE /api/empleados/departamentos/{id}. */
    public function departamentosDestroy(Request $req, array $params): Response
    {
        $id = (string) $params['id'];
        $this->service->eliminarDepartamento($id, self::usuarioId());
        return Response::json(['data' => ['id' => $id, 'eliminado' => true]]);
    }

    // ==========================================================================
    // Privados
    // ==========================================================================

    /**
     * Reglas de validación de empleado (requeridas en creación, opcionales en
     * actualización parcial).
     *
     * @return array<string, string>
     */
    private static function reglasEmpleado(bool $creacion = true): array
    {
        $requerido = static fn (string $reglas): string => $creacion ? 'required|' . $reglas : $reglas;
        return [
            'nombre' => $requerido('max:255'),
            'apellido_paterno' => $requerido('max:255'),
            'apellido_materno' => 'max:255',
            'fecha_nacimiento' => 'date',
            'telefono' => 'max:255',
            'email' => 'email|max:255',
            'direccion' => 'max:1000',
            'puesto_id' => 'max:24',
            'departamento_id' => 'max:24',
            'fecha_ingreso' => 'date',
            'notas' => 'max:2000',
        ];
    }

    /**
     * Reglas comunes de puestos/departamentos.
     *
     * @return array<string, string>
     */
    private static function reglasCatalogo(bool $creacion = true): array
    {
        return [
            'nombre' => $creacion ? 'required|max:255' : 'max:255',
            'descripcion' => 'max:1000',
        ];
    }

    /** Usuario autenticado de la sesión (auditoría de escrituras). */
    private static function usuarioId(): string
    {
        $id = $_SESSION['usuario']['id'] ?? null;
        return is_string($id) && $id !== '' ? $id : 'SISTEMA';
    }
}
