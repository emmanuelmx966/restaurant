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

use Cig\Core\Env;

/**
 * Configuración de conexión a base de datos. El instalador web reescribe este
 * archivo tras validar credenciales con una consulta real (SELECT 1).
 */
return [
    // Driver: 'mysql' | 'pgsql'. (Las pruebas usan 'sqlite' sin reescribir este archivo.)
    'driver' => Env::get('DB_DRIVER', 'mysql'),

    'host' => Env::get('DB_HOST', '127.0.0.1'),
    'port' => (int) Env::get('DB_PORT', '3306'),
    'database' => Env::get('DB_NAME', 'cig_restaurant'),
    'username' => Env::get('DB_USER', 'cig_app'),
    'password' => Env::get('DB_PASSWORD', ''),

    // Juego de caracteres de la conexión.
    'charset' => 'utf8mb4',

    // Modo de errores PDO: excepciones SIEMPRE.
    'errmode' => PDO::ERRMODE_EXCEPTION,
];
