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

namespace Cig\Core;

use RuntimeException;

/**
 * Reescritura segura de archivos de configuración PHP (config/*.php).
 *
 * Conserva SIEMPRE el encabezado legal del proyecto y aplica permisos 0600
 * cuando el sistema de archivos lo permite. Lo usan el instalador web y el
 * módulo de Configuración (valores de despliegue: base de datos, instalación).
 */
final class ConfigWriter
{
    private const HEADER = <<<'PHP'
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

PHP;

    public function __construct(private readonly string $configDir)
    {
        if (!is_dir($configDir)) {
            throw new RuntimeException(sprintf('Directorio de configuración inexistente: %s', $configDir));
        }
    }

    /**
     * Escribe config/<name>.php con el array plano $data.
     *
     * @param array<string, mixed> $data
     */
    public function write(string $name, array $data): void
    {
        $file = rtrim($this->configDir, '/') . '/' . basename($name, '.php') . '.php';
        $export = var_export($data, true);
        $body = self::HEADER . "return " . $export . ";\n";
        if (@file_put_contents($file, $body, LOCK_EX) === false) {
            throw new RuntimeException(sprintf('No se pudo escribir el archivo de configuración: %s', $file));
        }
        @chmod($file, 0600);
    }

    /**
     * Mezcla cambios sobre un archivo existente y lo reescribe.
     *
     * @param array<string, mixed> $overrides
     * @return array<string, mixed> el array final escrito
     */
    public function merge(string $name, array $overrides): array
    {
        $file = rtrim($this->configDir, '/') . '/' . basename($name, '.php') . '.php';
        $current = is_file($file) ? (array) require $file : [];
        $final = array_replace_recursive($current, $overrides);
        $this->write($name, $final);
        return $final;
    }
}
