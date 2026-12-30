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

/**
 * DOUBLE de Cig\Modules\Inventario\InventarioService (seccion 7 de
 * DEVELOPMENT.md) con las firmas EXACTAS del contrato. Registra las llamadas
 * para que las pruebas de Compras verifiquen que la entrada de stock ocurre
 * UNICAMENTE por recepciones autorizadas.
 */
final class InventarioServiceDoble
{
    /** @var array<int, array{items: array<int, array<string, mixed>>, ref_tipo: string, ref_id: string, usuario_id: string, almacen_id: string|null}> */
    public array $entradas = [];

    /** @var array<int, array<int, array<string, mixed>>> */
    public array $salidas = [];

    /** @var array<int, string> */
    public array $restauraciones = [];

    /**
     * @param array<int, array<string, mixed>> $items
     */
    public function registrarEntrada(array $items, string $refTipo, string $refId, string $usuarioId, ?string $almacenId = null): void
    {
        $this->entradas[] = [
            'items' => $items,
            'ref_tipo' => $refTipo,
            'ref_id' => $refId,
            'usuario_id' => $usuarioId,
            'almacen_id' => $almacenId,
        ];
    }

    /**
     * @param array<int, array<string, mixed>> $items
     */
    public function registrarSalida(array $items, string $refTipo, string $refId, string $usuarioId, ?string $almacenId = null): void
    {
        $this->salidas[] = $items;
    }

    public function restaurarPorReferencia(string $refTipo, string $refId, string $usuarioId): void
    {
        $this->restauraciones[] = $refId;
    }

    /** @return array<int, array<string, mixed>> */
    public function existencias(?string $almacenId = null): array
    {
        return [];
    }

    /** Total de unidades registradas como entrada para un producto. */
    public function entradasDeProducto(string $productoId): int
    {
        $total = 0;
        foreach ($this->entradas as $entrada) {
            foreach ($entrada['items'] as $item) {
                if (($item['producto_id'] ?? '') === $productoId) {
                    $total += (int) $item['cantidad'];
                }
            }
        }
        return $total;
    }
}
