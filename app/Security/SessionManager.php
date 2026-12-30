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

namespace Cig\Security;

use Cig\Core\Config;
use RuntimeException;

/**
 * Gestión de la sesión PHP: cookie endurecida (httponly, SameSite, secure),
 * timeout por inactividad, regeneración de ID al autenticar y token CSRF.
 * Toda la política sale de config/security.php (sección session).
 */
final class SessionManager
{
    public function __construct(private readonly Config $config)
    {
    }

    /** Inicia la sesión (idempotente) e inicializa la marca de actividad si no existe. */
    public function start(): void
    {
        if ($this->activa()) {
            // Solo inicializa: NO refresca una marca existente, o el timeout
            // de inactividad que valida usuario() nunca expiraría.
            if (!isset($_SESSION['_last_activity'])) {
                $_SESSION['_last_activity'] = time();
            }
            return;
        }
        // Tras enviarse la salida PHP no puede fijar la cookie de sesión. En
        // una petición HTTP real esto no ocurre (el front controller despacha
        // los middlewares antes de emitir un solo byte); sí ocurre en
        // herramientas CLI (PHPUnit) una vez impreso su encabezado.
        if (headers_sent()) {
            return;
        }
        session_name((string) $this->config->get('security.session.name', 'CIGSESSID'));
        session_set_cookie_params([
            'lifetime' => 0,
            'path' => '/',
            'domain' => '',
            'secure' => (bool) $this->config->get('security.session.secure_cookie', false),
            'httponly' => true,
            'samesite' => (string) $this->config->get('security.session.same_site', 'Strict'),
        ]);
        if (!session_start()) {
            throw new RuntimeException('No fue posible iniciar la sesión.');
        }
        $_SESSION['_last_activity'] = time();
    }

    /**
     * Autentica la sesión: regenera el ID ANTES de escribir (mitiga fijación
     * de sesión) y guarda solo los campos permitidos del usuario.
     *
     * @param array<string, mixed> $usuario
     */
    public function iniciarSesionUsuario(array $usuario): void
    {
        $this->start();
        if ($this->activa() && !headers_sent() && session_id() !== '') {
            session_regenerate_id(true);
        }
        $_SESSION['usuario'] = [
            'id' => $usuario['id'] ?? null,
            'email' => $usuario['email'] ?? null,
            'nombre_completo' => $usuario['nombre_completo'] ?? null,
            'rol' => $usuario['rol'] ?? null,
            'empleado_id' => $usuario['empleado_id'] ?? null,
            'tema' => $usuario['tema'] ?? null,
        ];
        if (!isset($_SESSION['_csrf_token']) || !is_string($_SESSION['_csrf_token']) || $_SESSION['_csrf_token'] === '') {
            $_SESSION['_csrf_token'] = bin2hex(random_bytes(32));
        }
        $_SESSION['_last_activity'] = time();
    }

    /**
     * Usuario de la sesión o null. Valida el timeout por inactividad
     * (security.session.timeout_minutes): si expiró hace logout y devuelve
     * null; si no, refresca la marca de actividad.
     *
     * @return array<string, mixed>|null
     */
    public function usuario(): ?array
    {
        if (!$this->activa()) {
            return null;
        }
        if (!isset($_SESSION['usuario']) || !is_array($_SESSION['usuario'])) {
            return null;
        }
        $timeout = (int) $this->config->get('security.session.timeout_minutes', 30) * 60;
        $ultima = (int) ($_SESSION['_last_activity'] ?? time());
        if ($ultima + $timeout < time()) {
            $this->logout();
            return null;
        }
        $_SESSION['_last_activity'] = time();
        return $_SESSION['usuario'];
    }

    /** Mezcla $datos sobre el usuario de sesión. @param array<string, mixed> $datos */
    public function actualizarUsuario(array $datos): void
    {
        if (!$this->activa()) {
            return;
        }
        $_SESSION['usuario'] = array_merge($_SESSION['usuario'] ?? [], $datos);
    }

    /** Cierra la sesión: limpia datos, regenera el ID y destruye. */
    public function logout(): void
    {
        if (!$this->activa()) {
            return;
        }
        $_SESSION = [];
        if (session_id() !== '' && !headers_sent()) {
            session_regenerate_id(true);
        }
        session_destroy();
    }

    /** Token CSRF de la sesión (lo genera si no existe). */
    public function csrfToken(): string
    {
        $this->start();
        if (!isset($_SESSION['_csrf_token']) || !is_string($_SESSION['_csrf_token']) || $_SESSION['_csrf_token'] === '') {
            $_SESSION['_csrf_token'] = bin2hex(random_bytes(32));
        }
        return (string) $_SESSION['_csrf_token'];
    }

    /** true si hay una sesión PHP activa. */
    public function activa(): bool
    {
        return session_status() === PHP_SESSION_ACTIVE;
    }
}
