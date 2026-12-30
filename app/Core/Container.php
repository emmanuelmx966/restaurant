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

use Closure;
use RuntimeException;

/**
 * Contenedor de inyección de dependencias mínimo y predecible (KISS).
 *
 * Cada módulo registra sus servicios en app/Modules/<Modulo>/bindings.php
 * devolviendo ['NombreDeClase' => Closure(Container): object]. El bootstrap
 * fusiona todos los bindings. Resolución por defecto: si no hay binding pero
 * la clase existe, se instancia sin constructor (útil para controladores).
 */
final class Container
{
    /** @var array<string, Closure> */
    private array $bindings = [];
    /** @var array<string, object> */
    private array $instances = [];

    public function bind(string $id, Closure $factory): void
    {
        $this->bindings[$id] = $factory;
        unset($this->instances[$id]);
    }

    public function instance(string $id, object $object): void
    {
        $this->instances[$id] = $object;
    }

    public function has(string $id): bool
    {
        return isset($this->bindings[$id]) || isset($this->instances[$id]) || class_exists($id);
    }

    public function make(string $id): object
    {
        if (isset($this->instances[$id])) {
            return $this->instances[$id];
        }
        if (isset($this->bindings[$id])) {
            $object = ($this->bindings[$id])($this);
            if (!is_object($object)) {
                throw new RuntimeException(sprintf('El binding de "%s" debe devolver un objeto.', $id));
            }
            $this->instances[$id] = $object;
            return $object;
        }
        if (class_exists($id)) {
            $object = new $id();
            $this->instances[$id] = $object;
            return $object;
        }
        throw new RuntimeException(sprintf('Servicio no registrado en el contenedor: "%s".', $id));
    }

    /** Registra en lote los bindings de un módulo. @param array<string, Closure> $bindings */
    public function register(array $bindings): void
    {
        foreach ($bindings as $id => $factory) {
            $this->bind($id, $factory);
        }
    }
}
