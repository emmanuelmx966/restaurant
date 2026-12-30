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

namespace Cig\Core;

/**
 * Funciones auxiliares globales usadas por controladores y plantillas.
 * Se cargan siempre vía bootstrap/autoload.php (require único).
 */

if (!function_exists('Cig\Core\e')) {
    /** Escapa HTML para prevenir XSS. TODA salida dinámica en plantillas la usa. */
    function e(mixed $value): string
    {
        return htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }
}

if (!function_exists('Cig\Core\base_url')) {
    /**
     * Ruta absoluta relativa a la raiz del dominio para $path (ej. '/ventas').
     *
     * Correccion de seguridad (TASK-PENTEST-001-30-12-2026): devuelve SIEMPRE
     * una ruta con '/' inicial. Nunca se concatena app.url aqui: el host vivo
     * de la peticion HTTP resuelve el dominio. Versiones anteriores pegaban el
     * valor de config app.url (un hostname suelto como 'localhost'), lo que
     * producia rutas relativas rotas ('localhost/ventas' resuelto por el
     * navegador como /localhost/ventas) en TODOS los enlaces y redirecciones.
     * app.url ('' o URL completa valida) queda reservada para usos externos
     * (documentacion, enlaces absolutos), nunca para enrutar.
     */
    function base_url(string $path = ''): string
    {
        return '/' . ltrim($path, '/');
    }
}

if (!function_exists('Cig\Core\asset_url')) {
    /** URL de un asset estático con cache-busting por versión. */
    function asset_url(string $path): string
    {
        static $version = null;
        if ($version === null) {
            $composer = dirname(__DIR__, 2) . '/composer.json';
            $version = '0.1.0';
            if (is_file($composer)) {
                $decoded = json_decode((string) file_get_contents($composer), true);
                $version = (string) ($decoded['version'] ?? '0.1.0');
            }
        }
        return base_url('/assets/' . ltrim($path, '/')) . '?v=' . rawurlencode($version);
    }
}

if (!function_exists('Cig\Core\csrf_token')) {
    /** Token CSRF de la sesión actual (lo genera si no existe). */
    function csrf_token(): string
    {
        if (session_status() !== PHP_SESSION_ACTIVE) {
            return '';
        }
        if (empty($_SESSION['_csrf_token'])) {
            $_SESSION['_csrf_token'] = bin2hex(random_bytes(32));
        }
        return (string) $_SESSION['_csrf_token'];
    }
}

if (!function_exists('Cig\Core\csrf_field')) {
    /** Campo oculto de formulario con el token CSRF. */
    function csrf_field(): string
    {
        return '<input type="hidden" name="_token" value="' . e(csrf_token()) . '">';
    }
}

if (!function_exists('Cig\Core\flash')) {
    /** Lee (y limpia) mensajes flash: ['tipo' => 'exito|error|aviso', 'mensaje' => string]. */
    function flash(?array $set = null): ?array
    {
        if ($set !== null) {
            $_SESSION['_flash'] = $set;
            return null;
        }
        $value = $_SESSION['_flash'] ?? null;
        unset($_SESSION['_flash']);
        return $value;
    }
}

if (!function_exists('Cig\Core\money_format_es')) {
    /** Formatea un monto string ('1234.5') o Money para presentación en es_MX. */
    function money_format_es(string|Money $amount, string $currency = 'MXN'): string
    {
        $money = $amount instanceof Money ? $amount : Money::fromString($amount);
        return $money->format($currency);
    }
}

if (!function_exists('Cig\Core\format_datetime_es')) {
    /** Formatea 'YYYY-MM-DD HH:MM:SS' a 'DD/MM/YYYY HH:MM'. */
    function format_datetime_es(?string $value): string
    {
        if ($value === null || $value === '') {
            return '';
        }
        $dt = strtotime($value);
        return $dt === false ? $value : date('d/m/Y H:i', $dt);
    }
}

if (!function_exists('Cig\Core\format_date_es')) {
    /** Formatea 'YYYY-MM-DD' a 'DD/MM/YYYY'. */
    function format_date_es(?string $value): string
    {
        if ($value === null || $value === '') {
            return '';
        }
        $dt = strtotime($value);
        return $dt === false ? $value : date('d/m/Y', $dt);
    }
}

if (!function_exists('Cig\Core\now_utc')) {
    /** Fecha/hora actual en UTC como string 'YYYY-MM-DD HH:MM:SS' (formato de BD). */
    function now_utc(): string
    {
        return gmdate('Y-m-d H:i:s');
    }
}

if (!function_exists('Cig\Core\new_id')) {
    /** Identificador único de 24 caracteres hexadecimales (politica del sistema). */
    function new_id(): string
    {
        return bin2hex(random_bytes(12));
    }
}
