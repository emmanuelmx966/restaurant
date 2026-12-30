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
 * @latest edition 2026-12-31
 */

declare(strict_types=1);

use Cig\Core\Config;
use Cig\Core\Container;
use Cig\Core\Database\ConnectionFactory;
use Cig\Core\Database\DatabaseInterface;
use Cig\Core\Database\QueryBuilder;
use Cig\Core\View\View;

/**
 * Bindings del núcleo. Se registran ANTES que los bindings de módulos
 * (app/Modules/{Modulo}/bindings.php).
 *
 * @return array<string, Closure(Container): object>
 */
return [
    View::class => static fn (Container $c): View => new View(
        dirname(__DIR__) . '/views',
        $c->make(Config::class)
    ),
    DatabaseInterface::class => static fn (Container $c): DatabaseInterface => (new ConnectionFactory())->create(
        $c->make(Config::class)
    ),
    QueryBuilder::class => static fn (Container $c): QueryBuilder => new QueryBuilder(
        (string) $c->make(Config::class)->get('database.driver', 'mysql'),
        // Correccion TASK-PENTEST-001 (H-10): sin la conexion inyectada,
        // advisoryLock()/advisoryUnlock() lanzan RuntimeException en MySQL y
        // PostgreSQL: los candados asesores de folios de venta (protocolo
        // preexistente) y de caja quedaban inoperativos en produccion.
        $c->make(DatabaseInterface::class)
    ),
];
