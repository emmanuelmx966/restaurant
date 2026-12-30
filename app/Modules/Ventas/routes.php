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
use Cig\Modules\Ventas\PosController;
use Cig\Modules\Ventas\VentasController;

/**
 * Rutas del modulo Ventas (matriz de roles de la seccion 4: escritura
 * ADMIN/GERENTE/CAJERO, anulacion solo ADMIN/GERENTE, lectura para todos
 * incluido INVITADO_AUDITORIA; el ReadOnlyMiddleware global bloquea toda
 * escritura del invitado antes de llegar al controlador).
 */
return static function (Router $router): void {
    $lectura = [AuthMiddleware::class, 'roles:ADMIN,GERENTE,CAJERO,INVITADO_AUDITORIA'];
    $escritura = [AuthMiddleware::class, 'roles:ADMIN,GERENTE,CAJERO', CsrfMiddleware::class];
    $anulacion = [AuthMiddleware::class, 'roles:ADMIN,GERENTE', CsrfMiddleware::class];

    $router->get('/api/ventas', [VentasController::class, 'index'], $lectura);
    $router->post('/api/ventas', [VentasController::class, 'store'], $escritura);
    $router->get('/api/ventas/{id}', [VentasController::class, 'show'], $lectura);
    $router->post('/api/ventas/{id}/anular', [VentasController::class, 'anular'], $anulacion);

    // POS (SA-006): catalogo del punto de venta en el modulo consumidor del
    // catalogo (roles ADMIN/GERENTE/CAJERO; COCINA e INVITADO sin POS).
    $router->get('/api/pos/catalogo', [PosController::class, 'catalogo'], [AuthMiddleware::class, 'roles:ADMIN,GERENTE,CAJERO']);
};
