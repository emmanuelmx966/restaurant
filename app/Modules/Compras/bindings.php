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
use Cig\Modules\Catalogo\CatalogoRepository;
use Cig\Modules\Compras\ComprasController;
use Cig\Modules\Compras\ComprasRepository;
use Cig\Modules\Compras\ComprasService;
use Cig\Modules\Inventario\InventarioService;
use Cig\Modules\Proveedores\ProveedoresRepository;
use Cig\Security\AuditLogger;

/**
 * Bindings del modulo Compras.
 *
 * El QueryBuilder del modulo se construye con la conexion INYECTADA (ademas
 * del driver): asi el candado asesor del folio numero_orden (910020) funciona
 * en mysql (GET_LOCK) y pgsql (pg_advisory_xact_lock exige transaccion activa
 * sobre la misma conexion).
 *
 * CatalogoRepository, InventarioService y CajaRepository son servicios de
 * modulos vecinos (seccion 7 de DEVELOPMENT.md) registrados por sus propios
 * bindings; aqui solo se resuelven desde el contenedor.
 *
 * @return array<string, Closure(Container): object>
 */
return [
    ComprasRepository::class => static fn (Container $c): ComprasRepository => new ComprasRepository(
        $c->make(DatabaseInterface::class),
        new QueryBuilder(
            (string) $c->make(Config::class)->get('database.driver', 'mysql'),
            $c->make(DatabaseInterface::class)
        )
    ),
    ComprasService::class => static fn (Container $c): ComprasService => new ComprasService(
        $c->make(DatabaseInterface::class),
        $c->make(ComprasRepository::class),
        $c->make(ProveedoresRepository::class),
        $c->make(CatalogoRepository::class),
        $c->make(InventarioService::class),
        $c->make(CajaRepository::class),
        $c->make(AuditLogger::class),
        $c->make(Config::class)
    ),
    ComprasController::class => static fn (Container $c): ComprasController => new ComprasController(
        $c->make(ComprasService::class)
    ),
];
