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
use Cig\Modules\Reportes\ReportController;

/**
 * Rutas del modulo Reportes (matriz de roles de la seccion 4): lectura para
 * ADMIN, GERENTE, CAJERO e INVITADO_AUDITORIA; generacion (POST) solo
 * ADMIN y GERENTE. El ReadOnlyMiddleware global bloquea toda escritura del
 * invitado antes de llegar al controlador.
 *
 * ORDEN: /api/reportes/tipos se registra ANTES que /api/reportes/{id} para
 * que el segmento 'tipos' no sea capturado por el parametro dinamico.
 */
return static function (Router $router): void {
    $lectura = [AuthMiddleware::class, 'roles:ADMIN,GERENTE,CAJERO,INVITADO_AUDITORIA'];
    $generacion = [AuthMiddleware::class, 'roles:ADMIN,GERENTE', CsrfMiddleware::class];

    $router->get('/api/reportes', [ReportController::class, 'index'], $lectura);
    $router->post('/api/reportes', [ReportController::class, 'store'], $generacion);
    $router->get('/api/reportes/tipos', [ReportController::class, 'tipos'], $lectura);
    $router->get('/api/reportes/{id}', [ReportController::class, 'show'], $lectura);
    $router->get('/api/reportes/{id}/descargar', [ReportController::class, 'descargar'], $lectura);
};
