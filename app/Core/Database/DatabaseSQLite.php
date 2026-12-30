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

use InvalidArgumentException;
use PDO;

/**
 * Driver SQLite para PRUEBAS de integración sin servidor (DEVELOPMENT.md
 * seccion 10). database.database es la ruta del archivo o ':memory:'.
 *
 * Las llaves foráneas se activan al conectar: SQLite las trae desactivadas
 * por defecto y el esquema del sistema depende de ellas, así que las pruebas
 * deben ver el mismo comportamiento de integridad que producción.
 */
final class DatabaseSQLite extends AbstractPdoDatabase
{
    protected function createPdo(): PDO
    {
        $ruta = (string) $this->configValue('database');
        if ($ruta === '') {
            throw new InvalidArgumentException(
                'database.database debe ser la ruta del archivo SQLite o \':memory:\'.'
            );
        }

        $pdo = new PDO('sqlite:' . $ruta);
        // Integridad referencial real (desactivada por defecto en SQLite).
        $pdo->exec('PRAGMA foreign_keys = ON');

        return $pdo;
    }

    public function driver(): string
    {
        return 'sqlite';
    }
}
