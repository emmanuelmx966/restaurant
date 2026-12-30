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
use Cig\Modules\Caja\CajaController;

/**
 * Rutas del modulo Caja (matriz de la seccion 4: escritura
 * ADMIN/GERENTE/CAJERO; la tolerancia del cierre exige internamente
 * contrasena de GERENTE/ADMIN; lectura para todos incluido INVITADO_AUDITORIA).
 */
return static function (Router $router): void {
    $lectura = [AuthMiddleware::class, 'roles:ADMIN,GERENTE,CAJERO,INVITADO_AUDITORIA'];
    $escritura = [AuthMiddleware::class, 'roles:ADMIN,GERENTE,CAJERO', CsrfMiddleware::class];

    $router->post('/api/caja/apertura', [CajaController::class, 'apertura'], $escritura);
    $router->get('/api/caja/actual', [CajaController::class, 'actual'], $lectura);
    $router->get('/api/caja/gastos', [CajaController::class, 'gastos'], $lectura);
    $router->post('/api/caja/gastos', [CajaController::class, 'registrarGasto'], $escritura);
    $router->get('/api/caja/resumen', [CajaController::class, 'resumen'], $lectura);
    $router->post('/api/caja/cierre', [CajaController::class, 'cierre'], $escritura);
};
