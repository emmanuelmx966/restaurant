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

namespace Cig\Tests\Support;

use Cig\Core\NotFoundException;

/**
 * DOUBLE de Cig\Modules\Catalogo\CatalogoRepository (seccion 7 de
 * DEVELOPMENT.md) con las firmas EXACTAS del contrato. Los productos viven en
 * memoria: cada uno con id, nombre y categoria_id (lo que findActivo devuelve
 * como 'producto + categoria').
 */
final class CatalogoRepositoryDoble
{
    /** @param array<string, array<string, mixed>> $productos id => fila */
    public function __construct(private array $productos = [])
    {
    }

    /** Agrega un producto al catalogo double y devuelve su id. @param array<string, mixed> $datos */
    public function agregar(array $datos): string
    {
        $id = (string) ($datos['id'] ?? bin2hex(random_bytes(12)));
        $this->productos[$id] = $datos + ['id' => $id];
        return $id;
    }

    /** Producto + categoria; lanza NotFoundException si no existe o esta inactivo. */
    public function findActivo(string $id): array
    {
        $producto = $this->productos[$id] ?? null;
        if ($producto === null || ($producto['activo'] ?? true) !== true) {
            throw new NotFoundException(sprintf('El producto "%s" no existe o está inactivo.', $id));
        }
        return $producto;
    }

    /** @return array<string, mixed> */
    public function findVarianteActiva(string $productoId, string $varianteId): array
    {
        throw new NotFoundException('El double de catalogo no implementa variantes.');
    }

    /** @return array<int, array<string, mixed>> */
    public function gruposConModificadores(string $productoId): array
    {
        return [];
    }

    public function precioUnitario(string $productoId, ?string $varianteId, array $modificadorIds): string
    {
        return '0.00';
    }
}
