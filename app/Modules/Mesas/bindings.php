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
use Cig\Modules\Mesas\MesasController;
use Cig\Modules\Mesas\MesasRepository;
use Cig\Modules\Mesas\MesasService;
use Cig\Security\AuditLogger;

/**
 * Bindings del módulo Mesas. MesasRepository lleva AuditLogger inyectado por
 * el contrato §7 (cambiarEstado valida, actualiza y audita); MesasService
 * lee app.reserva_duracion_minutos desde Config (nada hardcodeado).
 *
 * @return array<string, Closure(Container): object>
 */
return [
    MesasRepository::class => static fn (Container $c): MesasRepository => new MesasRepository(
        $c->make(DatabaseInterface::class),
        $c->make(QueryBuilder::class),
        $c->make(AuditLogger::class)
    ),
    MesasService::class => static fn (Container $c): MesasService => new MesasService(
        $c->make(DatabaseInterface::class),
        $c->make(MesasRepository::class),
        $c->make(Config::class),
        $c->make(AuditLogger::class)
    ),
    MesasController::class => static fn (Container $c): MesasController => new MesasController(
        $c->make(MesasService::class)
    ),
];
