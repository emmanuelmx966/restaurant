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

/**
 * Insignias (badges) de estado. Variantes: exito, error, advertencia, info, neutral.
 */

if (!function_exists('cig_insignia')) {
    /**
     * Renderiza una insignia de estado.
     *
     * @param string $texto Texto visible de la insignia.
     * @param string $tipo  exito | error | advertencia | info | neutral.
     */
    function cig_insignia(string $texto, string $tipo = 'neutral'): string
    {
        $tiposValidos = ['exito', 'error', 'advertencia', 'info', 'neutral'];
        $claseTipo = in_array($tipo, $tiposValidos, true) ? $tipo : 'neutral';

        return '<span class="insignia insignia-' . e($claseTipo) . '">' . e($texto) . '</span>';
    }
}
