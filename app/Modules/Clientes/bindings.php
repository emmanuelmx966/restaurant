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
use Cig\Core\Database\DatabaseInterface;
use Cig\Core\Database\QueryBuilder;
use Cig\Modules\Clientes\ClientesController;
use Cig\Modules\Clientes\ClientesRepository;
use Cig\Modules\Clientes\ClientesService;
use Cig\Security\AuditLogger;

/**
 * Bindings del modulo Clientes (Lealtad). DatabaseInterface, AuditLogger y
 * Config los registran el nucleo y el modulo Identidad.
 *
 * @return array<string, Closure(Container): object>
 */
return [
    ClientesRepository::class => static fn (Container $c): ClientesRepository => new ClientesRepository(
        $c->make(DatabaseInterface::class),
        new QueryBuilder(
            (string) $c->make(Config::class)->get('database.driver', 'mysql'),
            $c->make(DatabaseInterface::class)
        )
    ),
    ClientesService::class => static fn (Container $c): ClientesService => new ClientesService(
        $c->make(DatabaseInterface::class),
        $c->make(ClientesRepository::class),
        $c->make(AuditLogger::class),
        $c->make(Config::class)
    ),
    ClientesController::class => static fn (Container $c): ClientesController => new ClientesController(
        $c->make(ClientesService::class)
    ),
];
