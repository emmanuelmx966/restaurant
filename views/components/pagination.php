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
 * Paginacion para paginas server-rendered. Los enlaces usan ?pagina=N.
 */

/**
 * @param int    $total     Total de registros.
 * @param int    $pagina    Pagina actual (base 1).
 * @param int    $porPagina Registros por pagina.
 * @param string $baseRuta  Ruta base (sin query string).
 */
function cig_paginacion(int $total, int $pagina, int $porPagina, string $baseRuta): string
{
    $porPagina = max(1, $porPagina);
    $totalPaginas = (int) max(1, (int) ceil($total / $porPagina));
    $pagina = min(max(1, $pagina), $totalPaginas);

    $enlace = static function (int $destino) use ($baseRuta): string {
        $separador = str_contains($baseRuta, '?') ? '&' : '?';
        return e($baseRuta . $separador . 'pagina=' . $destino);
    };

    $salida = '<nav class="paginacion" aria-label="Paginación de resultados">';
    $salida .= '<p class="paginacion-info texto-chico">'
        . 'Página ' . e((string) $pagina) . ' de ' . e((string) $totalPaginas)
        . ' (' . e((string) $total) . ' registros)</p>';
    $salida .= '<ul class="paginacion-lista">';

    // Anterior
    $salida .= '<li>';
    if ($pagina > 1) {
        $salida .= '<a class="paginacion-enlace" href="' . $enlace($pagina - 1) . '"'
            . ' aria-label="Página anterior">' . cig_icono('chevron', 'icono-chica paginacion-anterior')
            . '<span class="sr-only">Página anterior</span></a>';
    } else {
        $salida .= '<span class="paginacion-enlace paginacion-deshabilitada" aria-disabled="true">'
            . cig_icono('chevron', 'icono-chica paginacion-anterior')
            . '<span class="sr-only">Página anterior (no disponible)</span></span>';
    }
    $salida .= '</li>';

    // Numeros: primera, ventana de la actual, ultima, con elipsis.
    $numeros = [1, $pagina - 2, $pagina - 1, $pagina, $pagina + 1, $pagina + 2, $totalPaginas];
    $numeros = array_values(array_unique(array_filter($numeros, static fn (int $n): bool => $n >= 1 && $n <= $totalPaginas)));
    sort($numeros);

    $previo = 0;
    foreach ($numeros as $numero) {
        if ($previo > 0 && $numero - $previo > 1) {
            $salida .= '<li><span class="paginacion-elipsis" aria-hidden="true">&hellip;</span></li>';
        }
        $salida .= '<li>';
        if ($numero === $pagina) {
            $salida .= '<span class="paginacion-enlace paginacion-actual" aria-current="page">'
                . e((string) $numero) . '</span>';
        } else {
            $salida .= '<a class="paginacion-enlace" href="' . $enlace($numero) . '"'
                . ' aria-label="Ir a la página ' . e((string) $numero) . '">'
                . e((string) $numero) . '</a>';
        }
        $salida .= '</li>';
        $previo = $numero;
    }

    // Siguiente
    $salida .= '<li>';
    if ($pagina < $totalPaginas) {
        $salida .= '<a class="paginacion-enlace" href="' . $enlace($pagina + 1) . '"'
            . ' aria-label="Página siguiente">' . cig_icono('chevron', 'icono-chica')
            . '<span class="sr-only">Página siguiente</span></a>';
    } else {
        $salida .= '<span class="paginacion-enlace paginacion-deshabilitada" aria-disabled="true">'
            . cig_icono('chevron', 'icono-chica')
            . '<span class="sr-only">Página siguiente (no disponible)</span></span>';
    }
    $salida .= '</li>';

    $salida .= '</ul>';
    $salida .= '</nav>';

    return $salida;
}
