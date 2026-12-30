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
use Cig\Modules\Catalogo\CatalogoController;
use Cig\Modules\Catalogo\CatalogoRepository;
use Cig\Modules\Catalogo\CatalogoService;
use Cig\Security\AuditLogger;
use Cig\Security\SessionManager;

/**
 * Bindings del módulo Catálogo. DatabaseInterface y QueryBuilder los resuelve
 * el binding central app/bindings.php; AuditLogger se registra identico al
 * del módulo Identidad (misma fabrica, registro idempotente en el contenedor).
 *
 * @return array<string, Closure(Container): object>
 */
return [
    AuditLogger::class => static fn (Container $c): AuditLogger => new AuditLogger(
        $c->make(DatabaseInterface::class),
        $c->make(Config::class),
        $c->make(SessionManager::class)
    ),
    CatalogoRepository::class => static fn (Container $c): CatalogoRepository => new CatalogoRepository(
        $c->make(DatabaseInterface::class),
        $c->make(QueryBuilder::class)
    ),
    CatalogoService::class => static fn (Container $c): CatalogoService => new CatalogoService(
        $c->make(CatalogoRepository::class),
        $c->make(AuditLogger::class),
        $c->make(Config::class)
    ),
    CatalogoController::class => static fn (Container $c): CatalogoController => new CatalogoController(
        $c->make(CatalogoService::class)
    ),
];
