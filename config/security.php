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
 * Configuración de seguridad del sistema. Nada de esto es hardcodeado en el
 * código: todo se lee desde aquí.
 */
return [
    // Clave maestra de cifrado (AES-256-GCM) para secretos en reposo (MFA).
    // El instalador la genera; en despliegues manuales use .env APP_KEY.
    'app_key' => Env::get('APP_KEY', ''),

    // Politica de contraseñas. Argon2id es el algoritmo objetivo cuando el
    // runtime lo soporta (extensión standard en PHP 8.1+ de Debian/Ubuntu/RHEL);
    // si el runtime carece de él, PasswordHasher degrada a Argon2i y luego a
    // bcrypt, registrando el algoritmo real elegido.
    'password' => [
        'algo' => Env::get('PASSWORD_ALGO', 'argon2id'),
        'min_length' => 8,
        // Limite de 72 bytes de la especificación del proyecto.
        'max_bytes' => 72,
        // Costo de bcrypt cuando el runtime carece de Argon2 (ver PasswordHasher).
        'bcrypt_cost' => 12,
        'argon2id' => [
            'memory_cost' => 65536,
            'time_cost' => 4,
            'threads' => 2,
        ],
        'argon2i' => [
            'memory_cost' => 65536,
            'time_cost' => 4,
            'threads' => 2,
        ],
    ],

    // Politica de sesiones.
    'session' => [
        // Nombre de la cookie de sesión.
        'name' => 'CIGSESSID',
        // Timeout por inactividad en minutos.
        'timeout_minutes' => 30,
        // SameSite de la cookie.
        'same_site' => 'Strict',
        // true solo cuando el sistema se sirva por HTTPS.
        'secure_cookie' => false,
    ],

    // Protección contra fuerza bruta en login.
    'rate_limit' => [
        // Intentos fallidos maximos por ventana (clave email + IP).
        'max_intentos' => 5,
        // Ventana en minutos.
        'ventana_minutos' => 15,
        // Bloqueo en minutos al superar el limite.
        'bloqueo_minutos' => 15,
    ],

    // MFA (TOTP RFC 6238).
    'mfa' => [
        // Ventena de tolerancia de pasos de 30s (antes/ahora/despues).
        'ventana_pasos' => 1,
        // Emisor que muestra la app autenticadora.
        'emisor' => 'CIG RESTAURANT',
        // Longitud del código TOTP.
        'digitos' => 6,
        // Periodo de validez del paso en segundos.
        'periodo' => 30,
    ],

    // Auditoría: acciones que SIEMPRE se registran (además de las anotadas por
    // cada módulo). El logger sanea claves sensibles automáticamente.
    'audit' => [
        'claves_sensibles' => ['password', 'password_confirmacion', 'secret', 'token', '_token', 'codigo_totp', 'authorization', 'api_key'],
    ],
];
