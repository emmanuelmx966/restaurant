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
use Cig\Modules\Dashboard\DashboardController;

/**
 * Rutas del modulo Dashboard (matriz de roles de la seccion 4: lectura para
 * TODOS los roles, incluido INVITADO_AUDITORIA; el modulo es de solo lectura).
 */
return static function (Router $router): void {
    $lectura = [
        AuthMiddleware::class,
        'roles:ADMIN,GERENTE,CAJERO,COCINA,INVITADO_AUDITORIA',
    ];
    $router->get('/api/dashboard/kpis', [DashboardController::class, 'kpis'], $lectura);
};
