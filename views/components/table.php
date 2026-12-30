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

use function Cig\Core\e;

include_once __DIR__ . '/iconos.php';

/**
 * Tabla de datos server-rendered con encabezado sticky, acciones opcionales
 * y estado vacio. Toda la salida dinamica se escapa con e().
 */

/** @var array<int, array{clave: string, etiqueta: string, alineacion?: string}> $columnas */
$columnas = $columnas ?? [];
/** @var array<int, array<string, mixed>> $filas */
$filas = $filas ?? [];
/** @var Closure|null $acciones Closure que recibe la fila y devuelve HTML de acciones. */
$acciones = $acciones ?? null;
/** @var string $vacio Mensaje cuando no hay filas. */
$vacio = $vacio ?? 'Sin registros para mostrar.';
/** @var string|null $id id opcional para la tabla. */
$id = $id ?? null;
/** @var string|null $caption Leyenda accesible de la tabla. */
$caption = $caption ?? null;

$columnasAcciones = $acciones !== null ? 1 : 0;
$totalColumnas = count($columnas) + $columnasAcciones;
?>
<div class="tabla-envoltura">
    <table class="tabla"<?= $id !== null ? ' id="' . e($id) . '"' : '' ?>>
        <?php if ($caption !== null && $caption !== ''): ?>
            <caption class="sr-only"><?= e($caption) ?></caption>
        <?php endif; ?>
        <thead>
            <tr>
                <?php foreach ($columnas as $columna): ?>
                    <th scope="col"<?= ($columna['alineacion'] ?? '') === 'derecha' ? ' class="alineacion-derecha"' : '' ?>>
                        <?= e($columna['etiqueta']) ?>
                    </th>
                <?php endforeach; ?>
                <?php if ($acciones !== null): ?>
                    <th scope="col" class="tabla-acciones alineacion-derecha">Acciones</th>
                <?php endif; ?>
            </tr>
        </thead>
        <tbody>
            <?php if ($filas === []): ?>
                <tr>
                    <td colspan="<?= (string) $totalColumnas ?>">
                        <div class="estado-vacio">
                            <?= cig_icono('buscar', 'icono-grande') ?>
                            <p><?= e($vacio) ?></p>
                        </div>
                    </td>
                </tr>
            <?php else: ?>
                <?php foreach ($filas as $fila): ?>
                    <tr>
                        <?php foreach ($columnas as $columna): ?>
                            <td<?= ($columna['alineacion'] ?? '') === 'derecha' ? ' class="alineacion-derecha"' : '' ?>>
                                <?= e((string) ($fila[$columna['clave']] ?? '')) ?>
                            </td>
                        <?php endforeach; ?>
                        <?php if ($acciones !== null): ?>
                            <td class="tabla-acciones alineacion-derecha">
                                <div class="tabla-acciones-botones">
                                    <?= (string) $acciones($fila) ?>
                                </div>
                            </td>
                        <?php endif; ?>
                    </tr>
                <?php endforeach; ?>
            <?php endif; ?>
        </tbody>
    </table>
</div>
