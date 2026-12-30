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
 * Guarda anti-acceso directo (TASK-PENTEST-001-30-12-2026): si un despliegue
 * apuntara el docroot a la raiz del proyecto, evita ejecutar este archivo por
 * HTTP. En CLI (pruebas) y en inclusiones normales no tiene efecto.
 */
if (PHP_SAPI !== 'cli' && isset($_SERVER['SCRIPT_FILENAME'])
    && realpath($_SERVER['SCRIPT_FILENAME']) === __FILE__) {
    http_response_code(404);
    exit('No encontrado.');
}

/**
 * Cargador PSR-4 de respaldo para entornos sin `composer install`.
 *
 * Preferencia: si existe vendor/autoload.php (generado por Composer), se usa.
 * En caso contrario se registra un autoloader PSR-4 equivalente para los
 * espacios de nombres del sistema (Cig\) y de las pruebas (Cig\Tests\).
 */
$composerAutoload = dirname(__DIR__) . '/vendor/autoload.php';
if (is_file($composerAutoload)) {
    require_once $composerAutoload;
} else {
    spl_autoload_register(static function (string $class): void {
        $prefixes = [
            'Cig\\Tests\\' => dirname(__DIR__) . '/tests/',
            'Cig\\'       => dirname(__DIR__) . '/app/',
        ];
        foreach ($prefixes as $prefix => $baseDir) {
            if (str_starts_with($class, $prefix)) {
                $relative = str_replace('\\', '/', substr($class, strlen($prefix)));
                $file = $baseDir . $relative . '.php';
                if (is_file($file)) {
                    require_once $file;
                }
                return;
            }
        }
    });
}

require_once dirname(__DIR__) . '/app/Core/helpers.php';

// Excepciones del sistema: archivo multi-clase intencional (no PSR-4 puro),
// se carga siempre porque núcleo, middlewares y módulos las comparten.
require_once dirname(__DIR__) . '/app/Core/Exceptions.php';

spl_autoload_register(static function (string $class): void {
    $prefixes = [
        'Cig\\Tests\\' => dirname(__DIR__) . '/tests/',
        'Cig\\'       => dirname(__DIR__) . '/app/',
    ];
    foreach ($prefixes as $prefix => $baseDir) {
        if (str_starts_with($class, $prefix)) {
            $relative = str_replace('\\', '/', substr($class, strlen($prefix)));
            $file = $baseDir . $relative . '.php';
            if (is_file($file)) {
                require_once $file;
            }
            return;
        }
    }
});
