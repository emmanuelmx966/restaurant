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
 * es posible mediante procesos legales aplicados. El uso, copia, modificación o
 * distribución no autorizada está estrictamente prohibida.
 * @version 0.1.0
 * @creation date 2026-12-30
 * @latest edition 2026-12-30
 */

declare(strict_types=1);

use Cig\Core\Router;
use Cig\Middleware\AuthMiddleware;
use Cig\Modules\Paginas\PaginasController;

/**
 * Rutas de las páginas HTML de gestión (sección 5 de docs/DEVELOPMENT.md;
 * lectura por rol según la matriz de la sección 4). INVITADO_AUDITORIA
 * navega en solo lectura: el ReadOnlyMiddleware global bloquea sus
 * escrituras contra las APIs y las vistas ocultan los controles.
 *
 * POS, KDS y Reportes los registra el módulo Pantallas (otro agente).
 */
return static function (Router $router): void {
    $todos = 'roles:ADMIN,GERENTE,CAJERO,COCINA,INVITADO_AUDITORIA';

    $router->get('/', [PaginasController::class, 'dashboard'], [AuthMiddleware::class, $todos]);
    $router->get('/catalogo', [PaginasController::class, 'catalogo'], [AuthMiddleware::class, $todos]);
    $router->get('/empleados', [PaginasController::class, 'empleados'], [AuthMiddleware::class, 'roles:ADMIN,GERENTE,CAJERO,INVITADO_AUDITORIA']);
    $router->get('/usuarios', [PaginasController::class, 'usuarios'], [AuthMiddleware::class, 'roles:ADMIN,GERENTE,INVITADO_AUDITORIA']);
    $router->get('/turnos', [PaginasController::class, 'turnos'], [AuthMiddleware::class, 'roles:ADMIN,GERENTE,CAJERO,INVITADO_AUDITORIA']);
    $router->get('/clientes', [PaginasController::class, 'clientes'], [AuthMiddleware::class, 'roles:ADMIN,GERENTE,CAJERO,INVITADO_AUDITORIA']);
    $router->get('/mesas', [PaginasController::class, 'mesas'], [AuthMiddleware::class, $todos]);
    $router->get('/reservaciones', [PaginasController::class, 'reservaciones'], [AuthMiddleware::class, $todos]);
    $router->get('/pedidos', [PaginasController::class, 'pedidos'], [AuthMiddleware::class, $todos]);
    $router->get('/proveedores', [PaginasController::class, 'proveedores'], [AuthMiddleware::class, 'roles:ADMIN,GERENTE,INVITADO_AUDITORIA']);
    $router->get('/compras', [PaginasController::class, 'compras'], [AuthMiddleware::class, 'roles:ADMIN,GERENTE,INVITADO_AUDITORIA']);
    $router->get('/inventario', [PaginasController::class, 'inventario'], [AuthMiddleware::class, $todos]);
    $router->get('/promociones', [PaginasController::class, 'promociones'], [AuthMiddleware::class, 'roles:ADMIN,GERENTE,CAJERO,INVITADO_AUDITORIA']);
    $router->get('/ventas', [PaginasController::class, 'ventas'], [AuthMiddleware::class, 'roles:ADMIN,GERENTE,CAJERO,INVITADO_AUDITORIA']);
    $router->get('/caja', [PaginasController::class, 'caja'], [AuthMiddleware::class, 'roles:ADMIN,GERENTE,CAJERO,INVITADO_AUDITORIA']);
    $router->get('/configuracion', [PaginasController::class, 'configuracion'], [AuthMiddleware::class, 'roles:ADMIN,GERENTE,INVITADO_AUDITORIA']);
};
