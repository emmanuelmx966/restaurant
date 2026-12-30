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
 * Gestión de configuración centralizada.
 *
 * Carga todos los archivos PHP del directorio config/ (cada archivo devuelve un
 * array plano). El nombre del archivo es el primer segmento de la clave con
 * notación de punto: app.timezone, database.driver, security.password.min_length.
 *
 * get/set/has con notación de punto. Ningún componente puede tener valores
 * hardcodeados: SIEMPRE se lee de aquí.
 */
final class Config
{
    /** @var array<string, mixed> */
    private array $data = [];

    public function __construct(string $configDir)
    {
        if (!is_dir($configDir)) {
            throw new RuntimeException(sprintf('El directorio de configuración no existe: %s', $configDir));
        }
        foreach (glob(rtrim($configDir, '/') . '/*.php') ?: [] as $file) {
            $key = basename($file, '.php');
            $loaded = require $file;
            if (!is_array($loaded)) {
                throw new RuntimeException(sprintf('El archivo de configuración %s debe devolver un array.', $file));
            }
            $this->data[$key] = $loaded;
        }
    }

    /** @param array<string, mixed> $data */
    public static function fromArray(array $data): self
    {
        $config = new self(dirname(__DIR__) . '/../config');
        $config->data = $data;
        return $config;
    }

    public function get(string $key, mixed $default = null): mixed
    {
        $segments = explode('.', $key);
        $node = $this->data;
        foreach ($segments as $segment) {
            if (!is_array($node) || !array_key_exists($segment, $node)) {
                return $default;
            }
            $node = $node[$segment];
        }
        return $node;
    }

    public function has(string $key): bool
    {
        return $this->get($key, '__MISSING__') !== '__MISSING__';
    }

    /**
     * Modifica la configuración EN MEMORIA (no persiste). Para persistir se usa
     * ConfigWriter (instalador / módulo Configuración) que reescribe archivos.
     */
    public function set(string $key, mixed $value): void
    {
        $segments = explode('.', $key);
        $node = &$this->data;
        foreach ($segments as $i => $segment) {
            if ($i === count($segments) - 1) {
                $node[$segment] = $value;
                return;
            }
            if (!isset($node[$segment]) || !is_array($node[$segment])) {
                $node[$segment] = [];
            }
            $node = &$node[$segment];
        }
    }

    /** @return array<string, mixed> */
    public function all(): array
    {
        return $this->data;
    }

    public function section(string $name): array
    {
        return is_array($this->data[$name] ?? null) ? $this->data[$name] : [];
    }
}
