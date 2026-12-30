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

use Cig\Core\Router;
use Cig\Middleware\AuthMiddleware;
use Cig\Middleware\CsrfMiddleware;
use Cig\Modules\Clientes\ClientesController;

/**
 * Rutas del modulo Clientes y Lealtad (seccion 5 de DEVELOPMENT.md, EXACTAS).
 *
 * Matriz de la seccion 4 (Clientes / Lealtad): ADMIN R/E, GERENTE R/E,
 * CAJERO R/E, COCINA -, INVITADO_AUDITORIA R. Escrituras con CSRF;
 * INVITADO_AUDITORIA queda ademas bloqueado por el ReadOnlyMiddleware global.
 */
return static function (Router $router): void {
    $lectura = 'roles:ADMIN,GERENTE,CAJERO,INVITADO_AUDITORIA';
    $escritura = 'roles:ADMIN,GERENTE,CAJERO';

    $router->get('/api/clientes', [ClientesController::class, 'index'], [AuthMiddleware::class, $lectura]);
    $router->post('/api/clientes', [ClientesController::class, 'store'], [AuthMiddleware::class, $escritura, CsrfMiddleware::class]);
    $router->get('/api/clientes/{id}', [ClientesController::class, 'show'], [AuthMiddleware::class, $lectura]);
    $router->get('/api/clientes/{id}/historial', [ClientesController::class, 'historial'], [AuthMiddleware::class, $lectura]);
    $router->post('/api/clientes/{id}/recompensas', [ClientesController::class, 'redimir'], [AuthMiddleware::class, $escritura, CsrfMiddleware::class]);
    $router->put('/api/clientes/{id}', [ClientesController::class, 'update'], [AuthMiddleware::class, $escritura, CsrfMiddleware::class]);
    $router->delete('/api/clientes/{id}', [ClientesController::class, 'destroy'], [AuthMiddleware::class, $escritura, CsrfMiddleware::class]);
};
