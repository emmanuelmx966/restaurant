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
use Cig\Modules\Pedidos\PedidosController;

/**
 * Rutas del modulo Pedidos (seccion 4: escritura ADMIN/GERENTE/CAJERO; la
 * RUTA de transicion admite tambien COCINA y el service filtra que solo
 * pueda marcar EN_PREPARACION/LISTO_PARA_RECOGER; lectura para todos,
 * incluido INVITADO_AUDITORIA).
 */
return static function (Router $router): void {
    $lectura = [AuthMiddleware::class, 'roles:ADMIN,GERENTE,CAJERO,COCINA,INVITADO_AUDITORIA'];
    $escritura = [AuthMiddleware::class, 'roles:ADMIN,GERENTE,CAJERO', CsrfMiddleware::class];
    $transicion = [AuthMiddleware::class, 'roles:ADMIN,GERENTE,CAJERO,COCINA', CsrfMiddleware::class];

    $router->get('/api/pedidos', [PedidosController::class, 'index'], $lectura);
    $router->post('/api/pedidos', [PedidosController::class, 'store'], $escritura);
    $router->get('/api/pedidos/{id}', [PedidosController::class, 'show'], $lectura);
    $router->put('/api/pedidos/{id}', [PedidosController::class, 'update'], $escritura);
    $router->delete('/api/pedidos/{id}', [PedidosController::class, 'destroy'], $escritura);
    $router->post('/api/pedidos/{id}/transicion', [PedidosController::class, 'transicion'], $transicion);
    $router->post('/api/pedidos/{id}/reprogramar', [PedidosController::class, 'reprogramar'], $escritura);
};
