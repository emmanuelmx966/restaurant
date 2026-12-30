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
 * @latest edition 2026-12-31
 */

declare(strict_types=1);

/*
 * Front controller único del sistema (PHP nativo).
 * Todo el trafico HTTP (excepto el instalador) entra por aquí.
 */

require_once dirname(__DIR__) . '/bootstrap/autoload.php';

use Cig\Core\Config;
use Cig\Core\Container;
use Cig\Core\Env;
// Correccion TASK-PENTEST-001 (H-11): la excepcion vive en Cig\Core (el
// archivo app/Core/Exceptions.php declara namespace Cig\Core), NO en
// Cig\Core\Exceptions. Con el import anterior el catch (HttpException) nunca
// coincidia y toda excepcion manejable (401/403/404/409/422/429) terminaba
// en el catch (Throwable) como error 500 generico.
use Cig\Core\HttpException;
use Cig\Core\Request;
use Cig\Core\Response;
use Cig\Core\Router;

$baseDir = dirname(__DIR__);
Env::load($baseDir . '/.env');
$config = new Config($baseDir . '/config');
$GLOBALS['__cig_config'] = $config;

// Zona horaria de la instalación para presentacion y operaciones de PHP.
$tz = (string) $config->get('app.timezone', 'America/Tijuana');
if (in_array($tz, timezone_identifiers_list(), true)) {
    date_default_timezone_set($tz);
}

// Reporte de errores: nunca exponer detalles al cliente en producción.
$debug = (bool) Env::get('APP_DEBUG', '0');
ini_set('display_errors', $debug ? '1' : '0');
error_reporting($debug ? E_ALL : E_ALL & ~E_DEPRECATED & ~E_NOTICE);

// Redirigir al instalador si el sistema aún no está instalado.
if (!$config->get('app.installed')) {
    $requestEarly = Request::fromGlobals();
    if (!str_starts_with($requestEarly->path(), '/install')) {
        Response::redirect('/install/')->send();
        exit;
    }
    unset($requestEarly);
}

// --- Contenedor de dependencias ---------------------------------------------
$container = new Container();
$container->instance(Config::class, $config);
$container->bind(Request::class, static fn (): Request => Request::fromGlobals());

// Enrutador con middleware global (sesión + CSRF para peticiones con estado).
$router = new Router();

// Regla de oro 12: el Invitado de Auditoria Externa es de SOLO LECTURA total.
// Este middleware global rechaza explicitamente toda peticion con estado
// (POST/PUT/DELETE/PATCH) de ese rol ANTES de llegar a cualquier controlador.
$router->use(\Cig\Middleware\ReadOnlyMiddleware::class);

// Bindings del núcleo primero, luego los de cada módulo (sin conflictos).
$container->register(require $baseDir . '/app/bindings.php');
foreach (glob($baseDir . '/app/Modules/*/bindings.php') ?: [] as $bindingsFile) {
    $container->register(require $bindingsFile);
}
foreach (glob($baseDir . '/app/Modules/*/routes.php') ?: [] as $routesFile) {
    (require $routesFile)($router);
}

// --- Despacho ----------------------------------------------------------------
try {
    $request = Request::fromGlobals();
    $response = $router->dispatch($request, $container);
} catch (HttpException $e) {
    $request = $request ?? Request::fromGlobals();
    $response = error_response($request, $e->status(), $e->getMessage(), $e->details());
} catch (Throwable $e) {
    // Error interno: registrar sin exponer detalles técnicos al cliente.
    error_log('[CIG] ' . $e->getMessage() . ' en ' . $e->getFile() . ':' . $e->getLine());
    $request = $request ?? Request::fromGlobals();
    $response = error_response($request, 500, 'Error interno del servidor.');
}
$response->send();

/**
 * Respuesta de error uniforme: JSON para rutas /api, HTML visual para páginas.
 *
 * @param array<string, mixed> $details
 */
function error_response(Request $request, int $status, string $message, array $details = []): Response
{
    if ($request->expectsJson()) {
        $payload = ['error' => $message, 'status' => $status];
        if ($details !== []) {
            $payload['detalles'] = $details;
        }
        return Response::json($payload, $status);
    }
    $title = match ($status) {
        401 => 'No autenticado',
        403 => 'Acceso denegado',
        404 => 'Página no encontrada',
        405 => 'Método no permitido',
        422 => 'Datos inválidos',
        429 => 'Demasiados intentos',
        default => 'Error del servidor',
    };
    $safeTitle = htmlspecialchars($title, ENT_QUOTES, 'UTF-8');
    $safeMessage = htmlspecialchars($message, ENT_QUOTES, 'UTF-8');
    $html = '<!DOCTYPE html><html lang="es"><head><meta charset="utf-8">'
        . '<meta name="viewport" content="width=device-width, initial-scale=1">'
        . '<title>' . $safeTitle . ' - CIG RESTAURANT</title>'
        . '<style>body{font-family:system-ui,sans-serif;background:#f4f5f7;color:#1f2937;display:flex;min-height:100vh;align-items:center;justify-content:center;margin:0}'
        . '.card{background:#fff;border-radius:12px;box-shadow:0 8px 30px rgba(0,0,0,.08);padding:48px 56px;text-align:center;max-width:420px}'
        . 'h1{font-size:56px;margin:0 0 8px;color:#b91c1c}h2{font-size:20px;margin:0 0 12px}p{color:#6b7280;margin:0}a{color:#1d4ed8;text-decoration:none;margin-top:18px;display:inline-block}</style></head>'
        . '<body><div class="card"><h1>' . $status . '</h1><h2>' . $safeTitle . '</h2>'
        . '<p>' . $safeMessage . '</p><a href="/">Volver al inicio</a></div></body></html>';
    return Response::html($html, $status);
}
