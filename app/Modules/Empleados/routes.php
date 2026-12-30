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
use Cig\Modules\Empleados\EmpleadosController;
use Cig\Core\Router;

/**
 * Rutas del módulo Empleados (matriz de roles de DEVELOPMENT.md seccion 4:
 * ADMIN R/E, GERENTE R/E, CAJERO R, COCINA sin acceso, INVITADO_AUDITORIA R).
 *
 * ORDEN: las rutas estaticas (puestos, departamentos) se registran ANTES que
 * /api/empleados/{id} para que el segmento 'puestos' no sea capturado por el
 * parámetro dinámico.
 */
return static function (Router $router): void {
    $lectura = [AuthMiddleware::class, 'roles:ADMIN,GERENTE,CAJERO,INVITADO_AUDITORIA'];
    $escritura = [AuthMiddleware::class, CsrfMiddleware::class, 'roles:ADMIN,GERENTE'];

    // Puestos (rutas estáticas primero).
    $router->get('/api/empleados/puestos', [EmpleadosController::class, 'puestosIndex'], $lectura);
    $router->post('/api/empleados/puestos', [EmpleadosController::class, 'puestosStore'], $escritura);
    $router->put('/api/empleados/puestos/{id}', [EmpleadosController::class, 'puestosUpdate'], $escritura);
    $router->delete('/api/empleados/puestos/{id}', [EmpleadosController::class, 'puestosDestroy'], $escritura);

    // Departamentos.
    $router->get('/api/empleados/departamentos', [EmpleadosController::class, 'departamentosIndex'], $lectura);
    $router->post('/api/empleados/departamentos', [EmpleadosController::class, 'departamentosStore'], $escritura);
    $router->put('/api/empleados/departamentos/{id}', [EmpleadosController::class, 'departamentosUpdate'], $escritura);
    $router->delete('/api/empleados/departamentos/{id}', [EmpleadosController::class, 'departamentosDestroy'], $escritura);

    // Empleados.
    $router->get('/api/empleados', [EmpleadosController::class, 'index'], $lectura);
    $router->post('/api/empleados', [EmpleadosController::class, 'store'], $escritura);
    $router->get('/api/empleados/{id}', [EmpleadosController::class, 'show'], $lectura);
    $router->put('/api/empleados/{id}', [EmpleadosController::class, 'update'], $escritura);
    $router->delete('/api/empleados/{id}', [EmpleadosController::class, 'destroy'], $escritura);
    $router->post('/api/empleados/{id}/cambiar-estado', [EmpleadosController::class, 'cambiarEstado'], $escritura);
};
