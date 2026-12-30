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

use Cig\Core\Config;
use Cig\Core\Container;
use Cig\Core\View\View;
use Cig\Modules\Pantallas\PantallasController;
use Cig\Security\SessionManager;

/**
 * Bindings del modulo Pantallas. View, SessionManager y Config los registran
 * el nucleo y el modulo Identidad.
 *
 * @return array<string, Closure(Container): object>
 */
return [
    PantallasController::class => static fn (Container $c): PantallasController => new PantallasController(
        $c->make(View::class),
        $c->make(SessionManager::class),
        $c->make(Config::class)
    ),
];
