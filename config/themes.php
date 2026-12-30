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

/**
 * Temas visuales disponibles. Cada tema es un archivo CSS en public/assets/css/
 * que define las mismas variables CSS (:root { --cig-primary: ... }) con valores
 distintos. El layout inyecta la hoja activa según config app.tema o la
 * preferencia del usuario (tabla usuarios.tema).
 */
return [
    'activo' => 'theme-light',
    'disponibles' => [
        'theme-light' => 'Claro (por defecto)',
        'theme-dark' => 'Oscuro',
        'theme-corporate' => 'Corporativo',
    ],
];
