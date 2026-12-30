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
use Cig\Modules\Promociones\PromocionesController;

/**
 * Rutas del modulo Promociones (seccion 5 de DEVELOPMENT.md, EXACTAS).
 *
 * Matriz de la seccion 4 (Promociones): ADMIN R/E, GERENTE R/E, CAJERO R,
 * COCINA -, INVITADO_AUDITORIA R. La vista previa es una consulta (sin
 * escritura) disponible tambien al CAJERO; exige CSRF por ser POST.
 */
return static function (Router $router): void {
    $lectura = 'roles:ADMIN,GERENTE,CAJERO,INVITADO_AUDITORIA';
    $escritura = 'roles:ADMIN,GERENTE';

    $router->get('/api/promociones', [PromocionesController::class, 'index'], [AuthMiddleware::class, $lectura]);
    $router->post('/api/promociones', [PromocionesController::class, 'store'], [AuthMiddleware::class, $escritura, CsrfMiddleware::class]);
    $router->post('/api/promociones/vista-previa', [PromocionesController::class, 'vistaPrevia'], [AuthMiddleware::class, $lectura, CsrfMiddleware::class]);
    $router->get('/api/promociones/{id}', [PromocionesController::class, 'show'], [AuthMiddleware::class, $lectura]);
    $router->put('/api/promociones/{id}', [PromocionesController::class, 'update'], [AuthMiddleware::class, $escritura, CsrfMiddleware::class]);
    $router->delete('/api/promociones/{id}', [PromocionesController::class, 'destroy'], [AuthMiddleware::class, $escritura, CsrfMiddleware::class]);
};
