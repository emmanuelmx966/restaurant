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

use Cig\Core\Request;
use Cig\Core\Response;
use Cig\Core\ValidationException;
use Cig\Security\Validator;

/**
 * Endpoints HTTP del módulo Usuarios (mapa de rutas de DEVELOPMENT.md seccion 5).
 */
final class UsuariosController
{
    public function __construct(private readonly UsuariosService $service)
    {
    }

    /** GET /api/usuarios: listado paginado con filtros. */
    public function index(Request $req, array $params): Response
    {
        return Response::json($this->service->listar($req->query()));
    }

    /** POST /api/usuarios. */
    public function store(Request $req, array $params): Response
    {
        $validador = Validator::make($req->body(), [
            'email' => 'required|email|max:255',
            'password' => 'required|min:8|max_bytes:72',
            'nombre_completo' => 'required|max:255',
            'rol' => 'required|in:' . implode(',', UsuariosRepository::ROLES),
            'empleado_id' => 'max:24',
            'tema' => 'max:30',
        ]);
        if ($validador->fails()) {
            throw new ValidationException('Datos de entrada inválidos.', $validador->errors());
        }

        $datos = $validador->validated();
        $usuario = $this->service->crear($datos, self::usuarioId());
        return Response::json(['data' => $usuario, 'mensaje' => 'Usuario creado correctamente.'], 201);
    }

    /** GET /api/usuarios/{id}. */
    public function show(Request $req, array $params): Response
    {
        return Response::json(['data' => $this->service->ver((string) $params['id'])]);
    }

    /** PUT /api/usuarios/{id}: actualización parcial. */
    public function update(Request $req, array $params): Response
    {
        $id = (string) $params['id'];
        $validador = Validator::make($req->body(), [
            'email' => 'email|max:255',
            'password' => 'min:8|max_bytes:72',
            'nombre_completo' => 'max:255',
            'rol' => 'in:' . implode(',', UsuariosRepository::ROLES),
            'empleado_id' => 'max:24',
            'activo' => 'boolean',
        ]);
        if ($validador->fails()) {
            throw new ValidationException('Datos de entrada inválidos.', $validador->errors());
        }

        $datos = $validador->validated();
        // empleado_id vacío se interpreta como desasociación explícita (null).
        if (array_key_exists('empleado_id', $datos) && (is_string($datos['empleado_id']) && trim($datos['empleado_id']) === '')) {
            $datos['empleado_id'] = null;
        }
        $usuario = $this->service->actualizar($id, $datos, self::usuarioId());
        return Response::json(['data' => $usuario]);
    }

    /** DELETE /api/usuarios/{id}: desactivación (soft) con regla del último admin. */
    public function destroy(Request $req, array $params): Response
    {
        $id = (string) $params['id'];
        $this->service->eliminar($id, self::usuarioId());
        return Response::json(['data' => ['id' => $id, 'eliminado' => true], 'mensaje' => 'Usuario desactivado.']);
    }

    /** POST /api/usuarios/{id}/bloquear {bloquear: boolean, motivo?}. */
    public function bloquear(Request $req, array $params): Response
    {
        $id = (string) $params['id'];
        $validador = Validator::make($req->body(), [
            'bloquear' => 'required|boolean',
            'motivo' => 'max:500',
        ]);
        if ($validador->fails()) {
            throw new ValidationException('Datos de entrada inválidos.', $validador->errors());
        }

        $datos = $validador->validated();
        $this->service->bloquear(
            $id,
            filter_var($datos['bloquear'], FILTER_VALIDATE_BOOL),
            isset($datos['motivo']) && trim((string) $datos['motivo']) !== '' ? (string) $datos['motivo'] : null,
            self::usuarioId()
        );
        return Response::json([
            'data' => ['id' => $id, 'bloqueado' => filter_var($datos['bloquear'], FILTER_VALIDATE_BOOL)],
            'mensaje' => 'Estado de bloqueo actualizado.',
        ]);
    }

    /** Usuario autenticado de la sesión (auditoría y regla de autobloqueo). */
    private static function usuarioId(): string
    {
        $id = $_SESSION['usuario']['id'] ?? null;
        return is_string($id) && $id !== '' ? $id : 'SISTEMA';
    }
}
