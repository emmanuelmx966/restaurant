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
use Cig\Modules\Pantallas\PantallasController;

/**
 * Rutas del modulo Pantallas (paginas operativas, mapa de la seccion 5 de
 * DEVELOPMENT.md). Solo GET HTML; los datos los consumen las paginas por
 * JSON contra las rutas /api de sus modulos.
 *
 * Matriz de la seccion 4:
 * - /pos:      ADMIN, GERENTE, CAJERO (POS/Ventas: escritura de esos roles).
 * - /kds:      ADMIN, GERENTE, CAJERO, COCINA (Pedidos: cocina cambia el
 *              estado de preparacion; INVITADO_AUDITORIA no ve KDS).
 * - /reportes: ADMIN, GERENTE, CAJERO, INVITADO_AUDITORIA (Reportes: la
 *              generacion solo ADMIN/GERENTE; la pagina la filtra por rol).
 */
return static function (Router $router): void {
    $router->get('/pos', [PantallasController::class, 'pos'], [AuthMiddleware::class, 'roles:ADMIN,GERENTE,CAJERO']);
    $router->get('/kds', [PantallasController::class, 'kds'], [AuthMiddleware::class, 'roles:ADMIN,GERENTE,CAJERO,COCINA']);
    $router->get('/reportes', [PantallasController::class, 'reportes'], [AuthMiddleware::class, 'roles:ADMIN,GERENTE,CAJERO,INVITADO_AUDITORIA']);
};
