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

use Cig\Core\Container;
use Cig\Core\Database\DatabaseInterface;
use Cig\Core\Database\QueryBuilder;
use Cig\Modules\Turnos\TurnosController;
use Cig\Modules\Turnos\TurnosRepository;
use Cig\Modules\Turnos\TurnosService;
use Cig\Modules\Usuarios\UsuariosRepository;
use Cig\Security\AuditLogger;

/**
 * Bindings del módulo Turnos. TurnosService usa el Repository público del
 * módulo Usuarios para validar que el usuario del turno existe y está activo
 * (regla de §7: no se escribe SQL de tablas ajenas).
 *
 * @return array<string, Closure(Container): object>
 */
return [
    TurnosRepository::class => static fn (Container $c): TurnosRepository => new TurnosRepository(
        $c->make(DatabaseInterface::class),
        $c->make(QueryBuilder::class)
    ),
    TurnosService::class => static fn (Container $c): TurnosService => new TurnosService(
        $c->make(DatabaseInterface::class),
        $c->make(TurnosRepository::class),
        $c->make(UsuariosRepository::class),
        $c->make(AuditLogger::class)
    ),
    TurnosController::class => static fn (Container $c): TurnosController => new TurnosController(
        $c->make(TurnosService::class)
    ),
];
