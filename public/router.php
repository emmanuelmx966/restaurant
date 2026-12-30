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

/*
 * Router para el servidor embebido de PHP (desarrollo y pruebas E2E):
 *   php -S 127.0.0.1:8080 -t public public/router.php
 * Sirve archivos estáticos directamente y envía el resto a index.php.
 *
 * Correccion TASK-PENTEST-001-30-12-2026: contencion realpath obligatoria.
 * Antes se concatenaba __DIR__ . $path sin verificar que el resultado siguiera
 * dentro de public/, lo que permitia lecturas tipo /../.env o /../composer.json
 * en el servidor embebido.
 */
$path = parse_url((string) ($_SERVER['REQUEST_URI'] ?? '/'), PHP_URL_PATH);
$file = __DIR__ . ($path === '/' ? '/index.php' : $path);
$real = realpath($file);
$dentroDePublic = $real !== false
    && str_starts_with($real, __DIR__ . DIRECTORY_SEPARATOR);
if ($path !== null && $dentroDePublic && is_file($real) && pathinfo($real, PATHINFO_EXTENSION) !== 'php') {
    return false; // archivo estático dentro de public/
}

// Paridad de desarrollo con Apache (TASK-PENTEST-001): el instalador tiene su
// propio front controller; .htaccess se lo sirve directamente, pero el router
// anterior lo redirigia SIEMPRE al index.php principal y quedaba inalcanzable
// bajo php -S. Se despacha aqui igual que en produccion.
if ($path !== null && ($path === '/install' || str_starts_with($path, '/install/'))) {
    require __DIR__ . '/install/index.php';
    return true;
}

require __DIR__ . '/index.php';
