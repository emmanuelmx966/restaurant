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
 * @latest edition 2026-12-31
 */

declare(strict_types=1);

/**
 * Configuración de la aplicación. El instalador web reescribe este archivo con
 * los valores reales de la instalación (config/installed.php indica el estado).
 */
return [
    // Estado de instalación: false hasta que el instalador web lo complete.
    'installed' => false,

    // Nombre visible del sistema.
    'name' => 'CIG RESTAURANT',

    // URL publica del sistema, usada solo para referencias externas (documentos,
    // manuales, enlaces absolutos). NO se usa para enrutar: base_url() siempre
    // devuelve rutas relativas a la raiz del dominio (correccion TASK-PENTEST-001).
    // Valores validos: '' (vacio) o una URL COMPLETA con esquema.
    // Ejemplos validos: '', 'http://localhost', 'http://192.168.1.10:8080', 'https://cig.midominio.com'
    // PROHIBIDO un hostname suelto ('localhost', 'cig.midominio.com'): produce
    // rutas rotas si se concatena a rutas internas.
    'url' => '',

    // Zona horaria de la instalación (IANA). Se usa para presentacion y para
    // agrupar reportes diarios. America/Tijuana es el valor por defecto del negocio.
    'timezone' => 'America/Tijuana',

    // Moneda base del negocio: MXN o USD.
    'moneda' => 'MXN',

    // Impuesto al valor agregado (IVA) configurble del negocio.
    'iva' => [
        // Tasa porcentual aplicable (Mexico: 16.00 en la mayoria de los casos).
        'tasa' => '16.00',
        // true  => los precios del catalogo YA incluyen IVA (comun en restauracion en Mexico).
        // false => los precios son netos y el IVA se agrega al total.
        'incluido_en_precio' => true,
    ],

    // Tema visual activo: theme-light | theme-dark | theme-corporate.
    'tema' => 'theme-light',

    // Elementos por pagina en listados paginados.
    'por_pagina' => 20,

    // Politica de folios iniciales.
    'folio_inicial' => 1,

    // Cierre de caja: tolerancia de diferencia permitida sin autorizacion de gerencia.
    'caja' => [
        'tolerancia_porcentaje' => '1.00',
    ],

    // Propina sugerida por defecto en POS (porcentaje, '0' para desactivar).
    'propina_sugerida' => '0.00',

    // Duracion de reserva por defecto en minutos (para validar traslapes).
    'reserva_duracion_minutos' => 90,
];
