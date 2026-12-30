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

use Cig\Middleware\AuthMiddleware;
use Cig\Middleware\CsrfMiddleware;
use Cig\Core\Router;
use Cig\Modules\Turnos\TurnosController;

/**
 * Rutas del módulo Turnos (matriz de roles de DEVELOPMENT.md seccion 4:
 * ADMIN R/E, GERENTE R/E, CAJERO R, COCINA sin acceso, INVITADO_AUDITORIA R).
 *
 * Las transiciones de turno (iniciar/cerrar/marcar ausente) se exponen como
 * acciones POST explícitas porque cada una tiene efectos distintos sobre las
 * asistencias (§5 no define un endpoint genérico de transición para turnos).
 * Las rutas estáticas de propinas van antes que /api/turnos/{id}.
 */
return static function (Router $router): void {
    $lectura = [AuthMiddleware::class, 'roles:ADMIN,GERENTE,CAJERO,INVITADO_AUDITORIA'];
    $escritura = [AuthMiddleware::class, CsrfMiddleware::class, 'roles:ADMIN,GERENTE'];

    // Propinas (rutas estáticas primero).
    $router->get('/api/turnos/propinas/config', [TurnosController::class, 'configIndex'], $lectura);
    $router->put('/api/turnos/propinas/config', [TurnosController::class, 'configUpdate'], $escritura);
    $router->get('/api/turnos/propinas/distribucion', [TurnosController::class, 'distribucion'], $lectura);

    // Turnos.
    $router->get('/api/turnos', [TurnosController::class, 'index'], $lectura);
    $router->post('/api/turnos', [TurnosController::class, 'store'], $escritura);
    $router->get('/api/turnos/{id}', [TurnosController::class, 'show'], $lectura);
    $router->put('/api/turnos/{id}', [TurnosController::class, 'update'], $escritura);
    $router->delete('/api/turnos/{id}', [TurnosController::class, 'destroy'], $escritura);
    $router->post('/api/turnos/{id}/iniciar', [TurnosController::class, 'iniciar'], $escritura);
    $router->post('/api/turnos/{id}/cerrar', [TurnosController::class, 'cerrar'], $escritura);
    $router->post('/api/turnos/{id}/marcar-ausente', [TurnosController::class, 'marcarAusente'], $escritura);
    $router->post('/api/turnos/{id}/asistencia', [TurnosController::class, 'asistencia'], $escritura);
};
