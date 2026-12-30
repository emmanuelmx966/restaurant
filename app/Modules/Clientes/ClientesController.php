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

namespace Cig\Modules\Clientes;

use Cig\Core\Request;
use Cig\Core\Response;
use Cig\Core\UnauthorizedException;
use Cig\Core\ValidationException;
use Cig\Security\Validator;

/**
 * API JSON del modulo Clientes y Lealtad (rutas de la seccion 5 de
 * DEVELOPMENT.md): CRUD de clientes, historial por cliente y redencion de
 * recompensas.
 */
final class ClientesController
{
    public function __construct(private readonly ClientesService $clientes)
    {
    }

    /** GET /api/clientes?buscar=&activo=&pagina= */
    public function index(Request $req, array $params): Response
    {
        $validador = Validator::make($req->query(), [
            'buscar' => 'max:255',
            'activo' => 'boolean',
            'pagina' => 'integer|min:1',
        ]);
        if ($validador->fails()) {
            throw new ValidationException('Datos de entrada inválidos.', $validador->errors());
        }
        $datos = $validador->validated();

        $filtros = [];
        if (isset($datos['buscar'])) {
            $filtros['buscar'] = (string) $datos['buscar'];
        }
        if (isset($datos['activo'])) {
            $filtros['activo'] = in_array($datos['activo'], [true, 1, '1', 'true'], true);
        }

        return Response::json($this->clientes->listar((int) ($datos['pagina'] ?? 1), $filtros));
    }

    /** POST /api/clientes {nombre, telefono?, email?, direccion?, fecha_nacimiento?, consentimiento_datos?, consentimiento_canal?, notas?} */
    public function store(Request $req, array $params): Response
    {
        $datos = $this->validarFormulario($req->body());

        $clienteId = $this->clientes->crear($datos);
        return Response::json([
            'data' => $this->clientes->detalle($clienteId),
            'mensaje' => 'Cliente creado.',
        ], 201);
    }

    /** GET /api/clientes/{id} */
    public function show(Request $req, array $params): Response
    {
        return Response::json(['data' => $this->clientes->detalle((string) $params['id'])]);
    }

    /** GET /api/clientes/{id}/historial */
    public function historial(Request $req, array $params): Response
    {
        return Response::json(['data' => $this->clientes->historial((string) $params['id'])]);
    }

    /** POST /api/clientes/{id}/recompensas {recompensa_id, venta_id?} */
    public function redimir(Request $req, array $params): Response
    {
        $validador = Validator::make($req->body(), [
            'recompensa_id' => 'required|max:24',
            'venta_id' => 'max:24',
        ]);
        if ($validador->fails()) {
            throw new ValidationException('Datos de entrada inválidos.', $validador->errors());
        }
        $datos = $validador->validated();

        $this->clientes->redimirRecompensa(
            (string) $params['id'],
            (string) $datos['recompensa_id'],
            isset($datos['venta_id']) ? (string) $datos['venta_id'] : null,
            $this->usuarioId($req)
        );

        return Response::json(['data' => $this->clientes->detalle((string) $params['id'])]);
    }

    /** PUT /api/clientes/{id} */
    public function update(Request $req, array $params): Response
    {
        $datos = $this->validarFormulario($req->body(), false);

        return Response::json([
            'data' => $this->clientes->actualizar((string) $params['id'], $datos),
        ]);
    }

    /** DELETE /api/clientes/{id} (soft delete). */
    public function destroy(Request $req, array $params): Response
    {
        $this->usuarioId($req);
        $this->clientes->eliminar((string) $params['id']);
        return Response::json(['data' => ['eliminado' => true]]);
    }

    /**
     * Validacion de forma de los campos (la validacion de negocio, incluida
     * la unicidad de email y el consentimiento LFPDPPP, vive en el servicio).
     *
     * @param array<string, mixed> $cuerpo
     * @return array<string, mixed>
     */
    private function validarFormulario(array $cuerpo, bool $creacion = true): array
    {
        $reglas = [
            'nombre' => ($creacion ? 'required|' : '') . 'max:255',
            'telefono' => 'max:255',
            'email' => 'email|max:255',
            'direccion' => 'max:2000',
            'fecha_nacimiento' => 'date',
            'consentimiento_datos' => 'in:PENDIENTE,ACEPTADO,RECHAZADO',
            'consentimiento_canal' => 'max:255',
            'notas' => 'max:2000',
            'activo' => 'boolean',
        ];
        $validador = Validator::make($cuerpo, $reglas);
        if ($validador->fails()) {
            throw new ValidationException('Datos de entrada inválidos.', $validador->errors());
        }
        return $validador->validated();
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
