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

namespace Cig\Middleware;

use Cig\Core\MiddlewareInterface;
use Cig\Core\Request;
use Cig\Core\Response;
use Cig\Security\AuditLogger;

/**
 * Middleware global de auditoría HTTP: todo acceso de ESCRITURA bajo /api/*
 * se registra en registro_auditoria como ACCESO_ESCRITURA (entidad 'ruta',
 * entidadId = "METODO /ruta", metadatos con ip y user_agent). Best-effort:
 * AuditLogger nunca lanza hacia arriba.
 */
final class AuditMiddleware implements MiddlewareInterface
{
    public function __construct(private readonly AuditLogger $audit)
    {
    }

    public function process(Request $request, callable $next): Response
    {
        if (in_array($request->method(), ['POST', 'PUT', 'DELETE', 'PATCH'], true)
            && str_starts_with($request->path(), '/api/')
        ) {
            $this->audit->log(
                'ACCESO_ESCRITURA',
                'ruta',
                $request->method() . ' ' . $request->path(),
                null,
                null,
                ['ip' => $request->ip(), 'user_agent' => $request->userAgent()]
            );
        }
        return $next($request);
    }
}
