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

namespace Cig\Modules\Promociones;

use Cig\Core\Request;
use Cig\Core\Response;
use Cig\Core\UnauthorizedException;
use Cig\Core\ValidationException;
use Cig\Security\Validator;

/**
 * API JSON del modulo Promociones (rutas de la seccion 5 de DEVELOPMENT.md).
 * Incluye el endpoint de vista previa POST /api/promociones/vista-previa
 * {items, promocion_id}.
 */
final class PromocionesController
{
    public function __construct(private readonly PromocionesService $promociones)
    {
    }

    /** GET /api/promociones */
    public function index(Request $req, array $params): Response
    {
        return Response::json(['data' => $this->promociones->listar()]);
    }

    /** POST /api/promociones {nombre, tipo, valor, fecha_inicio, fecha_fin, reglas?} */
    public function store(Request $req, array $params): Response
    {
        $validador = Validator::make($req->body(), [
            'nombre' => 'required|max:255',
            'descripcion' => 'max:2000',
            'tipo' => 'required|in:PORCENTAJE,MONTO_FIJO,NXD',
            'valor' => 'required|money',
            'fecha_inicio' => 'required|date',
            'fecha_fin' => 'required|date',
        ]);
        if ($validador->fails()) {
            throw new ValidationException('Datos de entrada inválidos.', $validador->errors());
        }
        $datos = $validador->validated();
        $datos['reglas'] = $req->input('reglas') ?? [];

        $promocionId = $this->promociones->crear($datos);
        return Response::json([
            'data' => $this->promociones->detalle($promocionId),
            'mensaje' => 'Promoción creada.',
        ], 201);
    }

    /** GET /api/promociones/{id} */
    public function show(Request $req, array $params): Response
    {
        return Response::json(['data' => $this->promociones->detalle((string) $params['id'])]);
    }

    /** PUT /api/promociones/{id} */
    public function update(Request $req, array $params): Response
    {
        $validador = Validator::make($req->body(), [
            'nombre' => 'max:255',
            'descripcion' => 'max:2000',
            'tipo' => 'in:PORCENTAJE,MONTO_FIJO,NXD',
            'valor' => 'money',
            'fecha_inicio' => 'date',
            'fecha_fin' => 'date',
            'estado' => 'in:ACTIVA,INACTIVA',
        ]);
        if ($validador->fails()) {
            throw new ValidationException('Datos de entrada inválidos.', $validador->errors());
        }
        $datos = $validador->validated();
        if ($req->has('reglas')) {
            $reglas = $req->input('reglas');
            if (!is_array($reglas)) {
                throw new ValidationException('Datos de entrada inválidos.', [
                    'reglas' => ['El campo reglas debe ser una lista de reglas.'],
                ]);
            }
            $datos['reglas'] = $reglas;
        }
        if ($req->has('activo')) {
            $datos['activo'] = $req->input('activo');
        }

        return Response::json([
            'data' => $this->promociones->actualizar((string) $params['id'], $datos),
        ]);
    }

    /** DELETE /api/promociones/{id} (soft delete). */
    public function destroy(Request $req, array $params): Response
    {
        $this->usuarioId($req);
        $this->promociones->eliminar((string) $params['id']);
        return Response::json(['data' => ['eliminado' => true]]);
    }

    /** POST /api/promociones/vista-previa {items, promocion_id} */
    public function vistaPrevia(Request $req, array $params): Response
    {
        $validador = Validator::make($req->body(), [
            'promocion_id' => 'required|max:24',
        ]);
        if ($validador->fails()) {
            throw new ValidationException('Datos de entrada inválidos.', $validador->errors());
        }
        $items = $req->input('items');
        if (!is_array($items) || $items === []) {
            throw new ValidationException('Datos de entrada inválidos.', [
                'items' => ['La vista previa exige al menos un item.'],
            ]);
        }

        return Response::json([
            'data' => $this->promociones->vistaPrevia($items, (string) $validador->validated()['promocion_id']),
        ]);
    }

    /**
     * Usuario autenticado de la sesion (el middleware 'auth' garantiza que
     * exista; aqui se defiende el caso de configuracion de ruta erronea).
     */
    private function usuarioId(Request $req): string
    {
        $usuario = $req->session()['usuario'] ?? null;
        if (!is_array($usuario) || !is_string($usuario['id'] ?? null) || $usuario['id'] === '') {
            throw new UnauthorizedException('No autenticado.');
        }
        return $usuario['id'];
    }
}
