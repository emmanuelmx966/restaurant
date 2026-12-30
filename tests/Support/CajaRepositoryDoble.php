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

use function Cig\Core\new_id;

/**
 * DOUBLE de Cig\Modules\Caja\CajaRepository (seccion 7 de DEVELOPMENT.md):
 * sesionActiva(): ?array e insertaGasto(descripcion, monto, moneda, usuarioId): string.
 * La sesion se controla con $sesionActiva (null = caja cerrada) y los gastos
 * quedan registrados para verificar la integracion de pagos de proveedores.
 */
final class CajaRepositoryDoble
{
    /** @var array<string, mixed>|null Fila de cierres_caja abierta, o null. */
    public ?array $sesionActiva = null;

    /** @var array<int, array{id: string, descripcion: string, monto: string, moneda: string, usuario_id: string}> */
    public array $gastos = [];

    /** @return array<string, mixed>|null */
    public function sesionActiva(): ?array
    {
        return $this->sesionActiva;
    }

    public function insertaGasto(string $descripcion, string $monto, string $moneda, string $usuarioId): string
    {
        $id = new_id();
        $this->gastos[] = [
            'id' => $id,
            'descripcion' => $descripcion,
            'monto' => $monto,
            'moneda' => $moneda,
            'usuario_id' => $usuarioId,
        ];
        return $id;
    }
}
