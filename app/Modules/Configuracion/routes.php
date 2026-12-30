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
use Cig\Modules\Configuracion\ConfiguracionController;

/**
 * Rutas del modulo Configuracion (matriz de roles de la seccion 4):
 * lectura ADMIN, GERENTE, INVITADO_AUDITORIA; escritura (PUT) solo ADMIN.
 * ReadOnlyMiddleware global bloquea toda escritura del invitado antes del
 * controlador.
 */
return static function (Router $router): void {
    $lectura = [AuthMiddleware::class, 'roles:ADMIN,GERENTE,INVITADO_AUDITORIA'];
    $escritura = [AuthMiddleware::class, 'roles:ADMIN', CsrfMiddleware::class];

    $router->get('/api/configuracion', [ConfiguracionController::class, 'index'], $lectura);
    $router->put('/api/configuracion', [ConfiguracionController::class, 'update'], $escritura);
    $router->get('/api/configuracion/mfa', [ConfiguracionController::class, 'mfaIndex'], $lectura);
    $router->put('/api/configuracion/mfa', [ConfiguracionController::class, 'mfaUpdate'], $escritura);
};
