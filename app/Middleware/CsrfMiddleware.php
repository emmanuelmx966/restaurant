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
use Cig\Security\SessionManager;

/**
 * Middleware 'csrf': GET/HEAD/OPTIONS pasan directo. El resto de métodos
 * debe presentar el token de sesión vía campo _token del formulario (body)
 * o cabecera X-CSRF-Token (fetch JS). Token inválido: 419 JSON para rutas
 * /api o página HTML "Sesión expirada" (mismo estilo del front controller).
 */
final class CsrfMiddleware implements MiddlewareInterface
{
    public function __construct(private readonly SessionManager $sesion)
    {
    }

    public function process(Request $request, callable $next): Response
    {
        if (in_array($request->method(), ['GET', 'HEAD', 'OPTIONS'], true)) {
            return $next($request);
        }
        $token = $request->input('_token');
        if (!is_string($token) || $token === '') {
            $token = (string) ($request->header('x-csrf-token') ?? '');
        }
        if ($token === '' || !hash_equals($this->sesion->csrfToken(), $token)) {
            if ($request->expectsJson()) {
                return Response::json(['error' => 'Token CSRF inválido.'], 419);
            }
            return self::paginaError(419, 'Sesión expirada', 'Token CSRF inválido. Vuelva a cargar la página e inténtelo de nuevo.');
        }
        return $next($request);
    }

    /** Página de error HTML con el mismo estilo visual del front controller. */
    private static function paginaError(int $status, string $titulo, string $mensaje): Response
    {
        $safeTitulo = htmlspecialchars($titulo, ENT_QUOTES, 'UTF-8');
        $safeMensaje = htmlspecialchars($mensaje, ENT_QUOTES, 'UTF-8');
        $html = '<!DOCTYPE html><html lang="es"><head><meta charset="utf-8">'
            . '<meta name="viewport" content="width=device-width, initial-scale=1">'
            . '<title>' . $safeTitulo . ' - CIG RESTAURANT</title>'
            . '<style>body{font-family:system-ui,sans-serif;background:#f4f5f7;color:#1f2937;display:flex;min-height:100vh;align-items:center;justify-content:center;margin:0}'
            . '.card{background:#fff;border-radius:12px;box-shadow:0 8px 30px rgba(0,0,0,.08);padding:48px 56px;text-align:center;max-width:420px}'
            . 'h1{font-size:56px;margin:0 0 8px;color:#b91c1c}h2{font-size:20px;margin:0 0 12px}p{color:#6b7280;margin:0}a{color:#1d4ed8;text-decoration:none;margin-top:18px;display:inline-block}</style></head>'
            . '<body><div class="card"><h1>' . $status . '</h1><h2>' . $safeTitulo . '</h2>'
            . '<p>' . $safeMensaje . '</p><a href="/">Volver al inicio</a></div></body></html>';
        return Response::html($html, $status);
    }
}
