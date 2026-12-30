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

use Cig\Auth\AuthController;
use Cig\Auth\PerfilController;
use Cig\Core\Router;
use Cig\Middleware\AuthMiddleware;
use Cig\Middleware\CsrfMiddleware;

/**
 * Rutas del módulo Identidad: autenticación (páginas + API) y perfil propio.
 *
 * El middleware se referencia por clase: AuthMiddleware = 'auth',
 * CsrfMiddleware = 'csrf' y 'roles:...' lo instancia el Router con la lista
 * de roles. INVITADO_AUDITORIA queda excluido de toda escritura del perfil
 * (el ReadOnlyMiddleware global lo bloquea además en cualquier ruta).
 */
return static function (Router $router): void {
    // Autenticación (páginas). El login lleva CSRF: el formulario incluye _token
    // y la sesión se inicia en showLogin.
    $router->get('/login', [AuthController::class, 'showLogin']);
    $router->post('/login', [AuthController::class, 'login'], [CsrfMiddleware::class]);
    $router->post('/logout', [AuthController::class, 'logout'], [AuthMiddleware::class]);

    // Autenticación (API JSON).
    $router->post('/api/auth/login', [AuthController::class, 'apiLogin'], [CsrfMiddleware::class]);
    $router->post('/api/auth/logout', [AuthController::class, 'apiLogout'], [AuthMiddleware::class]);
    $router->get('/api/auth/me', [AuthController::class, 'me'], [AuthMiddleware::class]);

    // Perfil propio: lectura para todos los autenticados; escrituras solo
    // para roles convencionales (INVITADO_AUDITORIA es de solo lectura).
    $rolesPerfil = 'roles:ADMIN,GERENTE,CAJERO,COCINA';

    $router->get('/perfil', [PerfilController::class, 'index'], [AuthMiddleware::class]);
    $router->post('/perfil/tema', [PerfilController::class, 'cambiarTema'], [AuthMiddleware::class, CsrfMiddleware::class, $rolesPerfil]);
    $router->get('/perfil/mfa/setup', [PerfilController::class, 'mfaSetup'], [AuthMiddleware::class, $rolesPerfil]);
    $router->post('/perfil/mfa/activar', [PerfilController::class, 'mfaActivar'], [AuthMiddleware::class, CsrfMiddleware::class, $rolesPerfil]);
    $router->post('/perfil/mfa/desactivar', [PerfilController::class, 'mfaDesactivar'], [AuthMiddleware::class, CsrfMiddleware::class, $rolesPerfil]);
};
