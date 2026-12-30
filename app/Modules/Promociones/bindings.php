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
use Cig\Modules\Catalogo\CatalogoRepository;
use Cig\Modules\Promociones\PromocionesController;
use Cig\Modules\Promociones\PromocionesRepository;
use Cig\Modules\Promociones\PromocionesService;
use Cig\Security\AuditLogger;

/**
 * Bindings del modulo Promociones.
 *
 * CatalogoRepository es un servicio del modulo Catalogo (seccion 7 de
 * DEVELOPMENT.md) registrado por sus propios bindings: aqui solo se resuelve
 * desde el contenedor (se usa para resolver la categoria de un item cuando el
 * consumidor no la envia).
 *
 * @return array<string, Closure(Container): object>
 */
return [
    PromocionesRepository::class => static fn (Container $c): PromocionesRepository => new PromocionesRepository(
        $c->make(DatabaseInterface::class),
        new QueryBuilder(
            (string) $c->make(Config::class)->get('database.driver', 'mysql'),
            $c->make(DatabaseInterface::class)
        )
    ),
    PromocionesService::class => static fn (Container $c): PromocionesService => new PromocionesService(
        $c->make(DatabaseInterface::class),
        $c->make(PromocionesRepository::class),
        $c->make(CatalogoRepository::class),
        $c->make(AuditLogger::class)
    ),
    PromocionesController::class => static fn (Container $c): PromocionesController => new PromocionesController(
        $c->make(PromocionesService::class)
    ),
];
