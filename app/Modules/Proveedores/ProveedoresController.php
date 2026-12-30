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

namespace Cig\Modules\Proveedores;

use Cig\Core\Request;
use Cig\Core\Response;
use Cig\Core\UnauthorizedException;
use Cig\Core\ValidationException;
use Cig\Security\Validator;

/**
 * API JSON del catalogo de proveedores (rutas de la seccion 5 de
 * DEVELOPMENT.md). GET /api/proveedores/{id} incluye el resumen de ordenes
 * de compra y cuentas por pagar del proveedor.
 */
final class ProveedoresController
{
    public function __construct(private readonly ProveedoresService $proveedores)
    {
    }

    /** GET /api/proveedores?buscar=&activo=&pagina= */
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

        return Response::json($this->proveedores->listar((int) ($datos['pagina'] ?? 1), $filtros));
    }

    /** POST /api/proveedores {razon_social, contacto?, email?, telefono?, direccion?} */
    public function store(Request $req, array $params): Response
    {
        $datos = $this->validarFormulario($req->body());

        $id = $this->proveedores->crear($datos);
        return Response::json([
            'data' => $this->proveedores->detalle($id),
            'mensaje' => 'Proveedor creado.',
        ], 201);
    }

    /** GET /api/proveedores/{id} (incluye ordenes de compra y cuentas por pagar). */
    public function show(Request $req, array $params): Response
    {
        return Response::json(['data' => $this->proveedores->detalle((string) $params['id'])]);
    }

    /** PUT /api/proveedores/{id} */
    public function update(Request $req, array $params): Response
    {
        $datos = $this->validarFormulario($req->body(), false);

        return Response::json([
            'data' => $this->proveedores->actualizar((string) $params['id'], $datos),
        ]);
    }

    /** DELETE /api/proveedores/{id} (soft delete). */
    public function destroy(Request $req, array $params): Response
    {
        $this->usuarioId($req);
        $this->proveedores->eliminar((string) $params['id']);
        return Response::json(['data' => ['eliminado' => true]]);
    }

    /**
     * Validacion de forma de los campos (la validacion de negocio, incluida
     * la unicidad de razon_social, vive en el servicio). Devuelve SOLO los
     * campos declarados presentes en el cuerpo, saneados por el Validator.
     *
     * @param array<string, mixed> $cuerpo
     * @return array<string, mixed>
     */
    private function validarFormulario(array $cuerpo, bool $creacion = true): array
    {
        $reglas = [
            'razon_social' => ($creacion ? 'required|' : '') . 'max:255',
            'contacto' => 'max:255',
            'email' => 'email|max:255',
            'telefono' => 'max:255',
            'direccion' => 'max:2000',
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
