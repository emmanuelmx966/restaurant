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
use Cig\Modules\Inventario\InventarioController;

/**
 * Rutas del módulo Inventario (DEVELOPMENT.md seccion 5, matriz de la
 * seccion 4: Inventario es R/E para ADMIN y GERENTE, R para CAJERO, COCINA
 * e INVITADO_AUDITORIA). El middleware se referencia por class-string;
 * 'roles:...' lo instancia el Router con la lista de roles permitidos.
 */
return static function (Router $router): void {
    $lectura = [AuthMiddleware::class, 'roles:ADMIN,GERENTE,CAJERO,COCINA,INVITADO_AUDITORIA'];
    $escritura = [AuthMiddleware::class, 'roles:ADMIN,GERENTE', CsrfMiddleware::class];

    // Almacenes.
    $router->get('/api/inventario/almacenes', [InventarioController::class, 'indexAlmacenes'], $lectura);
    $router->post('/api/inventario/almacenes', [InventarioController::class, 'storeAlmacen'], $escritura);
    $router->get('/api/inventario/almacenes/{id}', [InventarioController::class, 'showAlmacen'], $lectura);
    $router->put('/api/inventario/almacenes/{id}', [InventarioController::class, 'updateAlmacen'], $escritura);
    $router->delete('/api/inventario/almacenes/{id}', [InventarioController::class, 'destroyAlmacen'], $escritura);

    // Existencias (por almacén y producto) y bitácora de movimientos.
    $router->get('/api/inventario/existencias', [InventarioController::class, 'existencias'], $lectura);
    $router->get('/api/inventario/movimientos', [InventarioController::class, 'indexMovimientos'], $lectura);
    $router->post('/api/inventario/movimientos', [InventarioController::class, 'storeMovimiento'], $escritura);

    // Ajustes, transferencias y mermas.
    $router->post('/api/inventario/ajustes', [InventarioController::class, 'storeAjuste'], $escritura);
    $router->post('/api/inventario/transferencias', [InventarioController::class, 'storeTransferencia'], $escritura);
    $router->post('/api/inventario/mermas', [InventarioController::class, 'storeMerma'], $escritura);
};
