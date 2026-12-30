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

namespace Cig\Modules\Caja;

use Cig\Core\Request;
use Cig\Core\Response;
use Cig\Core\UnauthorizedException;
use Cig\Core\ValidationException;
use Cig\Security\SessionManager;
use Cig\Security\Validator;

/**
 * Endpoints HTTP del modulo Caja (seccion 5 de DEVELOPMENT.md):
 * apertura, sesion actual, gastos, resumen y cierre.
 */
final class CajaController
{
    public function __construct(
        private readonly CajaService $caja,
        private readonly SessionManager $sesion
    ) {
    }

    /** POST /api/caja/apertura {apertura_mxn, apertura_usd, tipo_cambio_dia} */
    public function apertura(Request $req, array $params): Response
    {
        $validador = Validator::make($req->body(), [
            'apertura_mxn' => 'required|money',
            'apertura_usd' => 'required|money',
            'tipo_cambio_dia' => 'required|money',
        ]);
        if ($validador->fails()) {
            throw new ValidationException('Datos de apertura de caja inválidos.', $validador->errors());
        }
        $datos = $validador->validated();
        $cierre = $this->caja->apertura(
            (string) $datos['apertura_mxn'],
            (string) $datos['apertura_usd'],
            (string) $datos['tipo_cambio_dia'],
            $this->usuarioId()
        );
        return Response::json(['data' => $cierre, 'mensaje' => 'Caja abierta.'], 201);
    }

    /** GET /api/caja/actual: sesion activa o null. */
    public function actual(Request $req, array $params): Response
    {
        return Response::json(['data' => $this->caja->sesionActual()]);
    }

    /** GET /api/caja/gastos: gastos del turno activo (paginado). */
    public function gastos(Request $req, array $params): Response
    {
        $pagina = max(1, (int) ($req->queryParam('pagina', 1)));
        $porPagina = (int) ($req->queryParam('por_pagina', 0));
        $listado = $this->caja->gastos($pagina, $porPagina > 0 ? $porPagina : null);
        return Response::json([
            'data' => $listado['rows'],
            'total' => $listado['total'],
            'pagina' => $listado['pagina'],
            'por_pagina' => $listado['por_pagina'],
        ]);
    }

    /** POST /api/caja/gastos {descripcion, monto, moneda} */
    public function registrarGasto(Request $req, array $params): Response
    {
        $validador = Validator::make($req->body(), [
            'descripcion' => 'required|max_bytes:500',
            'monto' => 'required|money',
            'moneda' => 'required|in:MXN,USD',
        ]);
        if ($validador->fails()) {
            throw new ValidationException('Datos del gasto inválidos.', $validador->errors());
        }
        $datos = $validador->validated();
        $this->caja->registrarGasto(
            (string) $datos['descripcion'],
            (string) $datos['monto'],
            (string) $datos['moneda'],
            $this->usuarioId()
        );
        return Response::json(['data' => null, 'mensaje' => 'Gasto registrado.'], 201);
    }

    /** GET /api/caja/resumen: totales parciales del turno (para la pantalla). */
    public function resumen(Request $req, array $params): Response
    {
        return Response::json(['data' => $this->caja->resumenActual()]);
    }

    /**
     * POST /api/caja/cierre {efectivo_real_mxn, efectivo_real_usd, notas?,
     * autorizacion_password? (obligatoria si la diferencia excede tolerancia)}.
     */
    public function cierre(Request $req, array $params): Response
    {
        $validador = Validator::make($req->body(), [
            'efectivo_real_mxn' => 'required|money',
            'efectivo_real_usd' => 'required|money',
            'notas' => 'max_bytes:2000',
            'autorizacion_password' => 'max_bytes:200',
        ]);
        if ($validador->fails()) {
            throw new ValidationException('Datos de cierre de caja inválidos.', $validador->errors());
        }
        $datos = $validador->validated();
        $cierre = $this->caja->cierre(
            (string) $datos['efectivo_real_mxn'],
            (string) $datos['efectivo_real_usd'],
            isset($datos['notas']) ? (string) $datos['notas'] : null,
            isset($datos['autorizacion_password']) ? (string) $datos['autorizacion_password'] : null,
            $this->usuarioId()
        );
        return Response::json(['data' => $cierre, 'mensaje' => 'Caja cerrada.']);
    }

    /** Usuario autenticado de la sesion (auth middleware ya valido acceso). */
    private function usuarioId(): string
    {
        $usuario = $this->sesion->usuario();
        $id = $usuario['id'] ?? null;
        if (!is_string($id) || $id === '') {
            throw new UnauthorizedException();
        }
        return $id;
    }
}
