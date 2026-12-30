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
use Cig\Modules\Compras\ComprasController;

/**
 * Rutas del modulo Compras (seccion 5 de DEVELOPMENT.md, EXACTAS).
 *
 * Matriz de la seccion 4 (Proveedores / Compras / Cuentas por pagar):
 * ADMIN R/E, GERENTE R/E, CAJERO y COCINA sin acceso, INVITADO_AUDITORIA R.
 * Las escrituras (crear/recibir/cancelar/pagar) exigen CSRF como el resto
 * del sistema; INVITADO_AUDITORIA queda ademas bloqueado por el
 * ReadOnlyMiddleware global.
 */
return static function (Router $router): void {
    $lectura = 'roles:ADMIN,GERENTE,INVITADO_AUDITORIA';
    $escritura = 'roles:ADMIN,GERENTE';

    // Ordenes de compra.
    $router->get('/api/compras/ordenes', [ComprasController::class, 'index'], [AuthMiddleware::class, $lectura]);
    $router->post('/api/compras/ordenes', [ComprasController::class, 'store'], [AuthMiddleware::class, $escritura, CsrfMiddleware::class]);
    $router->get('/api/compras/ordenes/{id}', [ComprasController::class, 'show'], [AuthMiddleware::class, $lectura]);
    $router->post('/api/compras/ordenes/{id}/recibir', [ComprasController::class, 'recibir'], [AuthMiddleware::class, $escritura, CsrfMiddleware::class]);
    $router->post('/api/compras/ordenes/{id}/cancelar', [ComprasController::class, 'cancelar'], [AuthMiddleware::class, $escritura, CsrfMiddleware::class]);

    // Cuentas por pagar.
    $router->get('/api/compras/cuentas-pagar', [ComprasController::class, 'cuentas'], [AuthMiddleware::class, $lectura]);
    $router->get('/api/compras/cuentas-pagar/{id}', [ComprasController::class, 'mostrarCuenta'], [AuthMiddleware::class, $lectura]);
    $router->post('/api/compras/cuentas-pagar/{id}/pagar', [ComprasController::class, 'pagar'], [AuthMiddleware::class, $escritura, CsrfMiddleware::class]);
};
