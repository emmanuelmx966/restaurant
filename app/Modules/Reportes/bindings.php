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
use Cig\Modules\Caja\CajaRepository;
use Cig\Modules\Reportes\ReportController;
use Cig\Modules\Reportes\ReportService;
use Cig\Security\AuditLogger;
use Cig\Security\SessionManager;

/**
 * Bindings del modulo Reportes. DatabaseInterface, QueryBuilder, Config,
 * AuditLogger y SessionManager los resuelve el binding central / Identidad;
 * CajaRepository lo registra el modulo Caja (contrato publico para la
 * conciliacion de caja).
 *
 * @return array<string, Closure(Container): object>
 */
return [
    ReportService::class => static fn (Container $c): ReportService => new ReportService(
        $c->make(DatabaseInterface::class),
        $c->make(QueryBuilder::class),
        $c->make(Config::class),
        $c->make(AuditLogger::class),
        $c->make(CajaRepository::class)
    ),
    ReportController::class => static fn (Container $c): ReportController => new ReportController(
        $c->make(ReportService::class),
        $c->make(SessionManager::class)
    ),
];
