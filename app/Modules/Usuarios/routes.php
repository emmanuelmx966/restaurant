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
use Cig\Core\Router;
use Cig\Modules\Usuarios\UsuariosController;

/**
 * Rutas del módulo Usuarios (matriz de roles de DEVELOPMENT.md seccion 4:
 * ADMIN R/E, GERENTE R, CAJERO/COCINA sin acceso, INVITADO_AUDITORIA R).
 * Toda escritura (incluido bloquear) es exclusiva de ADMIN.
 */
return static function (Router $router): void {
    $lectura = [AuthMiddleware::class, 'roles:ADMIN,GERENTE,INVITADO_AUDITORIA'];
    $escritura = [AuthMiddleware::class, CsrfMiddleware::class, 'roles:ADMIN'];

    $router->get('/api/usuarios', [UsuariosController::class, 'index'], $lectura);
    $router->post('/api/usuarios', [UsuariosController::class, 'store'], $escritura);
    $router->get('/api/usuarios/{id}', [UsuariosController::class, 'show'], $lectura);
    $router->put('/api/usuarios/{id}', [UsuariosController::class, 'update'], $escritura);
    $router->delete('/api/usuarios/{id}', [UsuariosController::class, 'destroy'], $escritura);
    $router->post('/api/usuarios/{id}/bloquear', [UsuariosController::class, 'bloquear'], $escritura);
};
