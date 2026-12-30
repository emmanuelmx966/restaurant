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

namespace Cig\Core\Database;

use Cig\Core\Config;
use RuntimeException;

/**
 * Fábrica de conexiones según config/database.php.
 *
 * La conexión creada es LAZY (no abre socket ni archivo): el instalador la
 * valida con una consulta real (SELECT 1) y las pruebas la materializan
 * contra ':memory:' sin reescribir la configuración de producción.
 */
final class ConnectionFactory
{
    /**
     * @param string|null $driverOverride Fuerza el driver ('mysql'|'pgsql'|
     *                                    'sqlite') por encima de
     *                                    database.driver (pruebas/mantenimiento).
     */
    public function create(Config $config, ?string $driverOverride = null): DatabaseInterface
    {
        $driver = $driverOverride ?? (string) $config->get('database.driver', '');
        $seccion = $config->section('database');

        return match ($driver) {
            'mysql' => new DatabaseMySQL($seccion),
            'pgsql' => new DatabasePostgreSQL($seccion),
            // Pruebas: database.database es la ruta del archivo o ':memory:'.
            'sqlite' => new DatabaseSQLite($seccion),
            default => throw new RuntimeException(sprintf(
                'Driver de base de datos no soportado: "%s" (soportados: mysql, pgsql, sqlite).',
                $driver
            )),
        };
    }
}
