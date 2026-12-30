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

namespace Cig\Modules\Reportes;

use Cig\Core\Request;
use Cig\Core\Response;
use Cig\Core\UnauthorizedException;
use Cig\Core\ValidationException;
use Cig\Security\SessionManager;
use Cig\Security\Validator;

/**
 * Endpoints HTTP del modulo Reportes (seccion 5 de DEVELOPMENT.md):
 * listado paginado, generacion, detalle, descarga con verificacion de
 * integridad y catalogo de tipos.
 */
final class ReportController
{
    public function __construct(
        private readonly ReportService $reportes,
        private readonly SessionManager $sesion
    ) {
    }

    /** GET /api/reportes?pagina=&tipo=&estado=: listado paginado (sin contenido). */
    public function index(Request $req, array $params): Response
    {
        $pagina = max(1, (int) ($req->queryParam('pagina', 1)));
        $porPagina = (int) ($req->queryParam('por_pagina', 0));
        $filtros = [
            'tipo' => (string) ($req->queryParam('tipo', '')),
            'estado' => (string) ($req->queryParam('estado', '')),
        ];
        $listado = $this->reportes->listado($pagina, $filtros, $porPagina > 0 ? $porPagina : null);
        return Response::json([
            'data' => $listado['data'],
            'total' => $listado['total'],
            'pagina' => $listado['pagina'],
            'por_pagina' => $listado['por_pagina'],
        ]);
    }

    /** POST /api/reportes {tipo, formato, parametros}: genera y devuelve el id. */
    public function store(Request $req, array $params): Response
    {
        $cuerpo = $req->body();
        $validador = Validator::make($cuerpo, [
            'tipo' => 'required|max_bytes:40',
            'formato' => 'required|in:PDF,CSV,XLSX',
        ]);
        if ($validador->fails()) {
            throw new ValidationException('Datos del reporte inválidos.', $validador->errors());
        }
        $datos = $validador->validated();
        $parametros = [];
        if (array_key_exists('parametros', $cuerpo)) {
            if (!is_array($cuerpo['parametros'])) {
                throw new ValidationException('Datos del reporte inválidos.', [
                    'parametros' => ['parametros debe ser un objeto.'],
                ]);
            }
            $parametros = $cuerpo['parametros'];
        }
        $id = $this->reportes->generar(
            (string) $datos['tipo'],
            (string) $datos['formato'],
            $parametros,
            $this->usuarioId()
        );
        return Response::json([
            'data' => $this->reportes->detalle($id),
            'mensaje' => 'Reporte generado correctamente.',
        ], 201);
    }

    /** GET /api/reportes/tipos: catalogo de tipos disponibles. */
    public function tipos(Request $req, array $params): Response
    {
        return Response::json(['data' => array_values($this->reportes->tipos())]);
    }

    /** GET /api/reportes/{id}: detalle (sin contenido). */
    public function show(Request $req, array $params): Response
    {
        return Response::json(['data' => $this->reportes->detalle((string) ($params['id'] ?? ''))]);
    }

    /**
     * GET /api/reportes/{id}/descargar: Response::download con el mime del
     * formato, filename 'reporte-{tipo}-{fecha}.{ext}' y cabecera
     * X-Integrity-SHA256 con el hash del archivo (Response::download lo agrega).
     */
    public function descargar(Request $req, array $params): Response
    {
        $id = (string) ($params['id'] ?? '');
        $descarga = $this->reportes->descargar($id, $this->usuarioId());
        $detalle = $this->reportes->detalle($id);
        $fecha = date('Ymd-His');
        $archivo = sprintf(
            'reporte-%s-%s.%s',
            strtolower((string) $detalle['tipo']),
            $fecha,
            $descarga['extension']
        );
        return Response::download($descarga['bytes'], $archivo, $descarga['mime'], $descarga['hash']);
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
