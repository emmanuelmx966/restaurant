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
 * Iconos SVG inline del sistema (trazos propios de 2px, 24x24, estilo lineal).
 * No se usa ninguna librería externa de iconografía.
 */

if (!function_exists('cig_icono')) {
    /**
     * Devuelve el SVG inline de un icono.
     *
     * @param string $nombre Nombre del icono (ver el catalogo inferior).
     * @param string $clase  Clases CSS extra para el elemento svg.
     */
    function cig_icono(string $nombre, string $clase = ''): string
    {
        $trazos = [
            'dashboard' => '<rect x="3" y="3" width="8" height="8" rx="1.5"/><rect x="13" y="3" width="8" height="5" rx="1.5"/><rect x="3" y="13" width="8" height="8" rx="1.5"/><rect x="13" y="10" width="8" height="11" rx="1.5"/>',
            'pos' => '<rect x="3" y="4" width="18" height="12" rx="2"/><path d="M8 20h8"/><path d="M12 16v4"/><path d="M7 8h4"/><path d="M7 11h2"/>',
            'pedidos' => '<rect x="4" y="5" width="16" height="16" rx="2"/><path d="M9 3h6v4H9z"/><path d="M8.5 11.5h7"/><path d="M8.5 15.5h7"/>',
            'kds' => '<path d="M5 2v6a3.5 3.5 0 0 0 7 0V2"/><path d="M8.5 2v20"/><path d="M18.5 2c-2 2.5-3.5 5.5-3.5 9v11"/>',
            'mesa' => '<path d="M3 4.5h18"/><path d="M3 7.5h18"/><path d="M5 7.5V20"/><path d="M19 7.5V20"/>',
            'reserva' => '<rect x="3" y="5" width="18" height="16" rx="2"/><path d="M8 3v4"/><path d="M16 3v4"/><path d="M3 10h18"/>',
            'venta' => '<path d="M12 2.5v19"/><path d="M16.5 6.5H9.5a3.25 3.25 0 0 0 0 6.5h5a3.25 3.25 0 0 1 0 6.5H7"/>',
            'caja' => '<path d="M3 7a2 2 0 0 1 2-2h14a2 2 0 0 1 2 2v10a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2z"/><path d="M15.5 11.5H21v4h-5.5a2 2 0 0 1 0-4z"/>',
            'catalogo' => '<path d="M12 6.5C10.5 5 8.5 4.5 6 4.5H3V19h3c2.5 0 4.5.5 6 2 1.5-1.5 3.5-2 6-2h3V4.5h-3c-2.5 0-4.5.5-6 2z"/><path d="M12 6.5V21"/>',
            'inventario' => '<path d="M21 8.5v7a2 2 0 0 1-1 1.7l-7 4a2 2 0 0 1-2 0l-7-4a2 2 0 0 1-1-1.7v-7a2 2 0 0 1 1-1.7l7-4a2 2 0 0 1 2 0l7 4a2 2 0 0 1 1 1.7z"/><path d="M3.7 7.3 12 12l8.3-4.7"/><path d="M12 12v9.5"/>',
            'compra' => '<path d="M2.5 3.5h2.2l2.4 11.7a1.3 1.3 0 0 0 1.3 1h9.3a1.3 1.3 0 0 0 1.3-1l1.7-7.2H6"/><circle cx="9.5" cy="20" r="1.7"/><circle cx="17.5" cy="20" r="1.7"/>',
            'proveedor' => '<rect x="1.5" y="7" width="12.5" height="9" rx="1"/><path d="M14 9.5h3.6l3.4 3.8v2.7H14"/><circle cx="6.5" cy="18.5" r="1.8"/><circle cx="17.5" cy="18.5" r="1.8"/>',
            'promocion' => '<path d="M19 5 5 19"/><circle cx="7" cy="7" r="2.5"/><circle cx="17" cy="17" r="2.5"/>',
            'cliente' => '<circle cx="12" cy="7.5" r="3.5"/><path d="M4.5 20.5v-1a5 5 0 0 1 5-5h5a5 5 0 0 1 5 5v1"/>',
            'empleado' => '<rect x="3" y="7.5" width="18" height="13" rx="2"/><path d="M8.5 7.5V6a2 2 0 0 1 2-2h3a2 2 0 0 1 2 2v1.5"/><path d="M3 12.5h18"/>',
            'turno' => '<circle cx="12" cy="12" r="9"/><path d="M12 7v5l3.5 2"/>',
            'usuario' => '<circle cx="9" cy="8" r="3.5"/><path d="M2.5 20.5v-1a5 5 0 0 1 5-5h3a5 5 0 0 1 5 5v1"/><path d="M16 4.8a3.5 3.5 0 0 1 0 6.4"/><path d="M17.8 14.6a5 5 0 0 1 3.7 4.4v1.5"/>',
            'reporte' => '<path d="M3.5 3.5v17h17"/><path d="M8 20.5V16"/><path d="M12.5 20.5V9.5"/><path d="M17 20.5v-7"/>',
            'configuracion' => '<circle cx="12" cy="12" r="7"/><circle cx="12" cy="12" r="2.8"/><path d="M12 2v2.5"/><path d="M12 19.5V22"/><path d="M2 12h2.5"/><path d="M19.5 12H22"/><path d="M4.9 4.9l1.8 1.8"/><path d="M17.3 17.3l1.8 1.8"/><path d="M19.1 4.9l-1.8 1.8"/><path d="M6.7 17.3l-1.8 1.8"/>',
            'perfil' => '<rect x="3" y="5" width="18" height="14" rx="2"/><circle cx="8.5" cy="10.5" r="2"/><path d="M5.5 16a3.2 3.2 0 0 1 6 0"/><path d="M14 9.5h4.5"/><path d="M14 13h4.5"/>',
            'salir' => '<path d="M14 3.5H6A1.5 1.5 0 0 0 4.5 5v14A1.5 1.5 0 0 0 6 20.5h8"/><path d="M10 12h10.5"/><path d="M17 8.5 20.5 12 17 15.5"/>',
            'tema' => '<circle cx="12" cy="12" r="4"/><path d="M12 2.5v2"/><path d="M12 19.5v2"/><path d="M2.5 12h2"/><path d="M19.5 12h2"/><path d="M5.2 5.2l1.4 1.4"/><path d="M17.4 17.4l1.4 1.4"/><path d="M18.8 5.2l-1.4 1.4"/><path d="M6.6 17.4l-1.4 1.4"/>',
            'mas' => '<path d="M12 5v14"/><path d="M5 12h14"/>',
            'editar' => '<path d="M12.5 20.5H21"/><path d="M16.5 3.5a2.12 2.12 0 0 1 3 3L7 19l-4 1 1-4z"/>',
            'borrar' => '<path d="M4 7h16"/><path d="M9.5 7V4.5A1.5 1.5 0 0 1 11 3h2a1.5 1.5 0 0 1 1.5 1.5V7"/><path d="M6.5 7l1 12.5a1.5 1.5 0 0 0 1.5 1.4h6a1.5 1.5 0 0 0 1.5-1.4l1-12.5"/><path d="M10 11v6"/><path d="M14 11v6"/>',
            'buscar' => '<circle cx="10.5" cy="10.5" r="6.5"/><path d="M15.3 15.3 21 21"/>',
            'alerta' => '<path d="M12 3.8 2.6 19.6a1 1 0 0 0 .9 1.5h17a1 1 0 0 0 .9-1.5z"/><path d="M12 9.5V14"/><path d="M12 17.2v.01"/>',
            'exito' => '<circle cx="12" cy="12" r="9"/><path d="M8 12.5l2.7 2.7 5.3-6"/>',
            'error' => '<circle cx="12" cy="12" r="9"/><path d="M9 9l6 6"/><path d="M15 9l-6 6"/>',
            'cerrar' => '<path d="M6 6l12 12"/><path d="M18 6 6 18"/>',
            'menu' => '<path d="M4 6.5h16"/><path d="M4 12h16"/><path d="M4 17.5h16"/>',
            'chevron' => '<path d="M9 5.5 16.5 12 9 18.5"/>',
            'imprimir' => '<path d="M6.5 8V3.5h11V8"/><rect x="3.5" y="8" width="17" height="8" rx="1.5"/><path d="M6.5 13.5h11v7h-11z"/>',
            'descargar' => '<path d="M12 3.5v11"/><path d="M7.5 10 12 14.5 16.5 10"/><path d="M4 16.5v2A1.5 1.5 0 0 0 5.5 20h13a1.5 1.5 0 0 0 1.5-1.5v-2"/>',
            'filtrar' => '<path d="M3.5 4.5h17l-6.8 8v6.2l-3.4-2v-4.2z"/>',
            'refrescar' => '<path d="M20 12a8 8 0 1 1-2.3-5.7"/><path d="M20.5 3.5v4.6h-4.6"/>',
            'qr' => '<rect x="3.5" y="3.5" width="7" height="7" rx="1"/><rect x="13.5" y="3.5" width="7" height="7" rx="1"/><rect x="3.5" y="13.5" width="7" height="7" rx="1"/><path d="M13.5 13.5h4v4h-4z"/><path d="M20.5 13.5v1.5"/><path d="M13.5 20.5h1.5"/><path d="M20.5 20.5v-.01"/>',
            'candado' => '<rect x="5" y="10.5" width="14" height="10" rx="2"/><path d="M8 10.5V7a4 4 0 0 1 8 0v3.5"/>',
            'copiar' => '<rect x="8.5" y="8.5" width="12" height="12" rx="2"/><path d="M15.5 8.5V5a2 2 0 0 0-2-2H5a2 2 0 0 0-2 2v8.5a2 2 0 0 0 2 2h3.5"/>',
            'eye' => '<path d="M2.5 12S6 5.5 12 5.5 21.5 12 21.5 12 18 18.5 12 18.5 2.5 12 2.5 12z"/><circle cx="12" cy="12" r="3"/>',
        ];

        $contenido = $trazos[$nombre] ?? '<circle cx="12" cy="12" r="9"/>';
        $clases = trim('icono ' . $clase);

        return '<svg class="' . e($clases) . '" viewBox="0 0 24 24" width="24" height="24"'
            . ' fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"'
            . ' stroke-linejoin="round" aria-hidden="true" focusable="false">'
            . $contenido . '</svg>';
    }
}
