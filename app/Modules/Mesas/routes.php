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
use Cig\Modules\Mesas\MesasController;

/**
 * Rutas del módulo Mesas y Reservas (matriz de roles de DEVELOPMENT.md
 * seccion 4: ADMIN R/E, GERENTE R/E, CAJERO R/E, COCINA R, INVITADO_AUDITORIA R).
 *
 * ORDEN: /api/mesas/zonas se registra ANTES que /api/mesas/{id} para que el
 * segmento 'zonas' no sea capturado por el parámetro dinámico.
 */
return static function (Router $router): void {
    $lectura = [AuthMiddleware::class, 'roles:ADMIN,GERENTE,CAJERO,COCINA,INVITADO_AUDITORIA'];
    $escritura = [AuthMiddleware::class, CsrfMiddleware::class, 'roles:ADMIN,GERENTE,CAJERO'];

    // Zonas (rutas estáticas primero).
    $router->get('/api/mesas/zonas', [MesasController::class, 'zonasIndex'], $lectura);
    $router->post('/api/mesas/zonas', [MesasController::class, 'zonasStore'], $escritura);
    $router->put('/api/mesas/zonas/{id}', [MesasController::class, 'zonasUpdate'], $escritura);
    $router->delete('/api/mesas/zonas/{id}', [MesasController::class, 'zonasDestroy'], $escritura);

    // Mesas.
    $router->get('/api/mesas', [MesasController::class, 'index'], $lectura);
    $router->post('/api/mesas', [MesasController::class, 'store'], $escritura);
    $router->get('/api/mesas/{id}', [MesasController::class, 'show'], $lectura);
    $router->put('/api/mesas/{id}', [MesasController::class, 'update'], $escritura);
    $router->delete('/api/mesas/{id}', [MesasController::class, 'destroy'], $escritura);
    $router->post('/api/mesas/{id}/estado', [MesasController::class, 'estado'], $escritura);
    $router->get('/api/mesas/{id}/comensales', [MesasController::class, 'comensalesShow'], $lectura);
    $router->post('/api/mesas/{id}/comensales', [MesasController::class, 'comensales'], $escritura);

    // Reservas.
    $router->get('/api/reservas', [MesasController::class, 'reservasIndex'], $lectura);
    $router->post('/api/reservas', [MesasController::class, 'reservasStore'], $escritura);
    $router->get('/api/reservas/{id}', [MesasController::class, 'reservasShow'], $lectura);
    $router->put('/api/reservas/{id}', [MesasController::class, 'reservasUpdate'], $escritura);
    $router->delete('/api/reservas/{id}', [MesasController::class, 'reservasDestroy'], $escritura);
    $router->post('/api/reservas/{id}/estado', [MesasController::class, 'reservasEstado'], $escritura);
};
