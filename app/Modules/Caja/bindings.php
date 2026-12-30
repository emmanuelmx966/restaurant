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
use Cig\Modules\Caja\CajaController;
use Cig\Modules\Caja\CajaRepository;
use Cig\Modules\Caja\CajaService;
use Cig\Modules\Ventas\VentasRepository;
use Cig\Security\AuditLogger;
use Cig\Security\PasswordHasher;
use Cig\Security\SessionManager;

/**
 * Bindings del modulo Caja. DatabaseInterface, QueryBuilder, Config,
 * PasswordHasher, AuditLogger y SessionManager los registran el binding
 * central y el modulo Identidad; VentasRepository lo registra el modulo
 * Ventas (contrato interno de totales por cierre).
 *
 * @return array<string, Closure(Container): object>
 */
return [
    CajaRepository::class => static fn (Container $c): CajaRepository => new CajaRepository(
        $c->make(DatabaseInterface::class),
        $c->make(QueryBuilder::class),
        $c->make(VentasRepository::class)
    ),
    CajaService::class => static fn (Container $c): CajaService => new CajaService(
        $c->make(DatabaseInterface::class),
        $c->make(CajaRepository::class),
        $c->make(PasswordHasher::class),
        $c->make(Config::class),
        $c->make(AuditLogger::class)
    ),
    CajaController::class => static fn (Container $c): CajaController => new CajaController(
        $c->make(CajaService::class),
        $c->make(SessionManager::class)
    ),
];
