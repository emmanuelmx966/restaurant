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

use PDO;

/**
 * Driver MySQL 8.0+ (producción).
 *
 * Acepta la sección database.* de config: host, port, database, username,
 * password y charset. El charset viaja en el DSN para que la CONEXIÓN ya
 * nazca con la codificación correcta (sin SET NAMES posterior).
 */
final class DatabaseMySQL extends AbstractPdoDatabase
{
    protected function createPdo(): PDO
    {
        $dsn = sprintf(
            'mysql:host=%s;port=%s;dbname=%s;charset=%s',
            (string) $this->configValue('host'),
            (string) $this->configValue('port'),
            (string) $this->configValue('database'),
            (string) $this->configValue('charset')
        );

        return new PDO(
            $dsn,
            (string) $this->configValue('username'),
            (string) $this->configValue('password')
        );
    }

    public function driver(): string
    {
        return 'mysql';
    }
}
