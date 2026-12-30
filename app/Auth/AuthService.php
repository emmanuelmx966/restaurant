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

namespace Cig\Auth;

use Cig\Core\Config;
use Cig\Core\Database\DatabaseInterface;
use Cig\Core\ForbiddenException;
use Cig\Core\HttpException;
use Cig\Core\RateLimitException;
use Cig\Core\UnauthorizedException;
use Cig\Core\ValidationException;
use Cig\Security\AuditLogger;
use Cig\Security\MfaService;
use Cig\Security\PasswordHasher;
use Cig\Security\RateLimiter;
use Cig\Security\SessionManager;
use function Cig\Core\now_utc;

/**
 * Lógica de autenticación: login con rate limiting, MFA TOTP y auditoría,
 * logout, usuario en sesión y cambio de tema del perfil.
 *
 * Flujo de attempt(): 1) rate limit; 2) credenciales (mensaje genérico, no
 * revela si el email existe); 3) estado de la cuenta; 4) MFA si aplica;
 * 5) éxito: limpia intentos, abre sesión, marca ultimo_acceso y audita.
 */
final class AuthService
{
    public function __construct(
        private readonly DatabaseInterface $db,
        private readonly PasswordHasher $hasher,
        private readonly MfaService $mfa,
        private readonly RateLimiter $rateLimiter,
        private readonly SessionManager $sesion,
        private readonly Config $config,
        private readonly AuditLogger $audit
    ) {
    }

    /**
     * Intento de login. Devuelve la fila del usuario SIN password_hash.
     *
     * Si el usuario tiene MFA activo pero no presentó código, lanza
     * HttpException 401 con details ['mfa_requerido' => true] (la clase
     * UnauthorizedException del núcleo es final y no transporta detalles,
     * por lo que se usa su clase padre con el mismo estado HTTP).
     *
     * @return array<string, mixed>
     */
    public function attempt(string $email, string $password, ?string $codigoTotp = null): array
    {
        $ip = (string) ($_SERVER['REMOTE_ADDR'] ?? '0.0.0.0');
        if ($this->rateLimiter->demasiadoIntentos($email, $ip)) {
            $minutos = (int) $this->config->get('security.rate_limit.bloqueo_minutos', 15);
            throw new RateLimitException(sprintf('Demasiados intentos fallidos. Intente de nuevo en %d minutos.', $minutos));
        }

        $usuario = $this->db->queryOne(
            'SELECT id, email, password_hash, nombre_completo, rol, empleado_id, tema, activo, bloqueado'
            . ' FROM usuarios WHERE email = :email',
            ['email' => $email]
        );
        if ($usuario === null || !$this->hasher->verify($password, (string) ($usuario['password_hash'] ?? ''))) {
            $this->rateLimiter->registrar($email, $ip, false);
            throw new UnauthorizedException('Credenciales inválidas.');
        }

        if (self::verdadero($usuario['bloqueado'] ?? false)) {
            throw new ForbiddenException('La cuenta está bloqueada. Contacte al administrador.');
        }
        if (!self::verdadero($usuario['activo'] ?? false)) {
            throw new ForbiddenException('La cuenta está inactiva.');
        }

        if ($this->mfa->usuarioConMfa((string) $usuario['id'])) {
            if ($codigoTotp === null || trim($codigoTotp) === '') {
                // Falta el código: NO cuenta como intento fallido (el flujo de
                // la UI pide el código después de validar email+password).
                throw new HttpException('Código MFA requerido.', 401, ['mfa_requerido' => true]);
            }
            if (!$this->mfa->verificarLogin((string) $usuario['id'], $codigoTotp)) {
                $this->rateLimiter->registrar($email, $ip, false);
                throw new UnauthorizedException('Código MFA inválido.');
            }
        }

        $this->rateLimiter->limpiar($email, $ip);
        $this->sesion->iniciarSesionUsuario([
            'id' => $usuario['id'],
            'email' => $usuario['email'],
            'nombre_completo' => $usuario['nombre_completo'],
            'rol' => $usuario['rol'],
            'empleado_id' => $usuario['empleado_id'],
            'tema' => $usuario['tema'],
        ]);
        $this->db->execute(
            'UPDATE usuarios SET ultimo_acceso = :ahora WHERE id = :id',
            ['ahora' => now_utc(), 'id' => (string) $usuario['id']]
        );
        $this->audit->log('LOGIN', 'usuarios', (string) $usuario['id'], null, null, [
            'ip' => $ip,
            'user_agent' => (string) ($_SERVER['HTTP_USER_AGENT'] ?? ''),
        ]);

        unset($usuario['password_hash']);
        return $usuario;
    }

    /** Cierra la sesión auditando el LOGOUT del usuario (si lo había). */
    public function logout(): void
    {
        $usuario = $this->sesion->usuario();
        if ($usuario !== null && !empty($usuario['id'])) {
            $this->audit->log('LOGOUT', 'usuarios', (string) $usuario['id']);
        }
        $this->sesion->logout();
    }

    /** Usuario autenticado en sesión (refresca la marca de actividad). @return array<string, mixed>|null */
    public function usuarioActual(): ?array
    {
        return $this->sesion->usuario();
    }

    /**
     * Cambia el tema visual del usuario autenticado (validado contra
     * themes.disponibles) y lo persiste en BD y en sesión.
     */
    public function cambiarTema(string $tema): void
    {
        $disponibles = (array) $this->config->get('themes.disponibles', []);
        if (!array_key_exists($tema, $disponibles)) {
            throw new ValidationException(
                'El tema seleccionado no está disponible.',
                ['tema' => ['El tema seleccionado no es válido.']]
            );
        }
        $usuario = $this->sesion->usuario();
        if ($usuario === null || empty($usuario['id'])) {
            throw new UnauthorizedException();
        }
        $this->db->execute(
            'UPDATE usuarios SET tema = :tema WHERE id = :id',
            ['tema' => $tema, 'id' => (string) $usuario['id']]
        );
        $this->sesion->actualizarUsuario(['tema' => $tema]);
    }

    /** Interpretación portable de booleanos de BD ('0'/'1', 0/1, true/false). */
    private static function verdadero(mixed $valor): bool
    {
        return filter_var($valor, FILTER_VALIDATE_BOOL);
    }
}
