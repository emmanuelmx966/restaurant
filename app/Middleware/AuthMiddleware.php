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

use Cig\Core\Config;
use Cig\Core\MiddlewareInterface;
use Cig\Core\Request;
use Cig\Core\Response;
use Cig\Security\SessionManager;

/**
 * Middleware 'auth': exige sesión autenticada.
 * Sin sesión: JSON 401 para rutas /api, redirección a /login para páginas.
 */
final class AuthMiddleware implements MiddlewareInterface
{
    private readonly SessionManager $sesion;

    public function __construct(Config $config)
    {
        $this->sesion = new SessionManager($config);
    }

    public function process(Request $request, callable $next): Response
    {
        $this->sesion->start();
        if ($this->sesion->usuario() === null) {
            if ($request->expectsJson()) {
                return Response::json(['error' => 'No autenticado.'], 401);
            }
            return Response::redirect('/login');
        }
        return $next($request);
    }
}
