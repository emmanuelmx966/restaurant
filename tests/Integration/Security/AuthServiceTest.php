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

namespace Cig\Tests\Integration\Security;

use Cig\Auth\AuthService;
use Cig\Core\Config;
use Cig\Core\Database\DatabaseInterface;
use Cig\Core\ForbiddenException;
use Cig\Core\HttpException;
use Cig\Core\RateLimitException;
use Cig\Core\UnauthorizedException;
use Cig\Core\ValidationException;
use Cig\Security\AuditLogger;
use Cig\Security\Cipher;
use Cig\Security\MfaService;
use Cig\Security\PasswordHasher;
use Cig\Security\RateLimiter;
use Cig\Security\SessionManager;
use Cig\Security\Totp;
use Cig\Tests\Support\DbHelper;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunInSeparateProcess;
use PHPUnit\Framework\TestCase;

final class AuthServiceTest extends TestCase
{
    private DatabaseInterface $db;
    private Config $config;
    private AuthService $auth;
    private Totp $totp;
    private array $seed;

    protected function setUp(): void
    {
        $this->config = DbHelper::config();
        $this->db = DbHelper::crear();
        $this->totp = new Totp($this->config);
        $this->auth = new AuthService(
            $this->db,
            new PasswordHasher($this->config),
            new MfaService($this->db, $this->config, new Cipher($this->config)),
            new RateLimiter($this->db, $this->config),
            new SessionManager($this->config),
            $this->config,
            new AuditLogger($this->db, $this->config, new SessionManager($this->config))
        );
        $this->seed = DbHelper::seedUsuario($this->db, $this->config);
        $_SESSION = [];
        $_SERVER['REMOTE_ADDR'] = '10.0.0.5';
        $_SERVER['HTTP_USER_AGENT'] = 'PHPUnit-Agent';
    }

    protected function tearDown(): void
    {
        $_SESSION = [];
    }

    private function email(): string
    {
        return (string) $this->seed['email'];
    }

    private function intentosFallidos(?string $email = null): int
    {
        return (int) $this->db->scalar(
            'SELECT COUNT(*) FROM intentos_login WHERE email = :email AND ip = :ip AND exito = :falso',
            ['email' => $email ?? $this->email(), 'ip' => '10.0.0.5', 'falso' => '0']
        );
    }

    public function testLoginExitoso(): void
    {
        $usuario = $this->auth->attempt($this->email(), 'PasswordSegura1');
        self::assertSame($this->seed['id'], $usuario['id']);
        self::assertSame('ADMIN', $usuario['rol']);
        self::assertArrayNotHasKey('password_hash', $usuario);
        // Sesion abierta con los datos del usuario.
        self::assertSame($this->seed['id'], $_SESSION['usuario']['id'] ?? null);
        // ultimo_acceso marcado.
        $ultimo = $this->db->scalar('SELECT ultimo_acceso FROM usuarios WHERE id = :id', ['id' => (string) $this->seed['id']]);
        self::assertNotNull($ultimo);
        self::assertNotSame('', (string) $ultimo);
        // Auditoria LOGIN.
        $audit = $this->db->queryOne("SELECT * FROM registro_auditoria WHERE accion = 'LOGIN'");
        self::assertNotNull($audit);
        self::assertSame((string) $this->seed['id'], $audit['usuario_id']);
        self::assertSame('usuarios', $audit['tipo_entidad']);
    }

    public function testLoginExitosoLimpiaIntentosFallidos(): void
    {
        try {
            $this->auth->attempt($this->email(), 'MalaClave1');
            self::fail('Se esperaba UnauthorizedException.');
        } catch (UnauthorizedException) {
            // esperado
        }
        self::assertSame(1, $this->intentosFallidos());
        $this->auth->attempt($this->email(), 'PasswordSegura1');
        self::assertSame(0, $this->intentosFallidos(), 'el exito limpia los fallidos');
    }

    public function testCredencialesInvalidasMensajeGenerico(): void
    {
        // Password incorrecta.
        try {
            $this->auth->attempt($this->email(), 'MalaClave1');
            self::fail('Se esperaba UnauthorizedException.');
        } catch (UnauthorizedException $e) {
            self::assertSame('Credenciales inválidas.', $e->getMessage());
        }
        // Email inexistente: MISMO mensaje (no revela si el email existe).
        try {
            $this->auth->attempt('nadie@cig.test', 'PasswordSegura1');
            self::fail('Se esperaba UnauthorizedException.');
        } catch (UnauthorizedException $e) {
            self::assertSame('Credenciales inválidas.', $e->getMessage());
        }
        self::assertSame(1, $this->intentosFallidos(), 'el fallo del email conocido registra intento');
        self::assertSame(1, $this->intentosFallidos('nadie@cig.test'), 'el fallo del email desconocido tambien registra');
    }

    public function testCuentaBloqueadaRechazada(): void
    {
        $config = $this->config;
        DbHelper::seedUsuario($this->db, $config, ['id' => 'bloqueado1234567890ab', 'email' => 'bloq@cig.test', 'bloqueado' => '1']);
        try {
            $this->auth->attempt('bloq@cig.test', 'PasswordSegura1');
            self::fail('Se esperaba ForbiddenException.');
        } catch (ForbiddenException $e) {
            self::assertSame('La cuenta está bloqueada. Contacte al administrador.', $e->getMessage());
        }
    }

    public function testCuentaInactivaRechazada(): void
    {
        DbHelper::seedUsuario($this->db, $this->config, ['id' => 'inactivo1234567890a', 'email' => 'inact@cig.test', 'activo' => '0']);
        try {
            $this->auth->attempt('inact@cig.test', 'PasswordSegura1');
            self::fail('Se esperaba ForbiddenException.');
        } catch (ForbiddenException $e) {
            self::assertSame('La cuenta está inactiva.', $e->getMessage());
        }
    }

    public function testRateLimitTrasMaximoIntentos(): void
    {
        // max_intentos de config real: 5 intentos fallidos por ventana.
        for ($i = 0; $i < 5; $i++) {
            try {
                $this->auth->attempt($this->email(), 'MalaClave' . $i);
                self::fail('Se esperaba UnauthorizedException.');
            } catch (UnauthorizedException) {
                // esperado
            }
        }
        self::assertSame(5, $this->intentosFallidos());
        $this->expectException(RateLimitException::class);
        $this->auth->attempt($this->email(), 'PasswordSegura1');
    }

    private function activarMfaSeed(): string
    {
        $mfa = new MfaService($this->db, $this->config, new Cipher($this->config));
        $pendiente = $mfa->generarSecretPendiente((string) $this->seed['id']);
        $mfa->activar((string) $this->seed['id'], $this->totp->code($pendiente['secreto']));
        return $pendiente['secreto'];
    }

    public function testMfaActivoExigeCodigo(): void
    {
        $secreto = $this->activarMfaSeed();
        try {
            $this->auth->attempt($this->email(), 'PasswordSegura1');
            self::fail('Se esperaba exigencia de codigo MFA.');
        } catch (HttpException $e) {
            self::assertSame(401, $e->status());
            self::assertSame('Código MFA requerido.', $e->getMessage());
            self::assertTrue($e->details()['mfa_requerido'] ?? false, 'detalle mfa_requerido para la UI');
        }
        // El faltante de codigo NO cuenta como intento fallido.
        self::assertSame(0, $this->intentosFallidos());
        self::assertEmpty($_SESSION['usuario'] ?? [], 'no abre sesion sin codigo');
    }

    public function testLoginConMfaCorrectoPasa(): void
    {
        $secreto = $this->activarMfaSeed();
        $usuario = $this->auth->attempt($this->email(), 'PasswordSegura1', $this->totp->code($secreto));
        self::assertSame($this->seed['id'], $usuario['id']);
        self::assertSame($this->seed['id'], $_SESSION['usuario']['id'] ?? null);
    }

    public function testMfaIncorrectoRechazaYCuentaFallo(): void
    {
        $secreto = $this->activarMfaSeed();
        $correcto = $this->totp->code($secreto);
        $incorrecto = sprintf('%06d', ((int) $correcto + 1) % 1000000);
        try {
            $this->auth->attempt($this->email(), 'PasswordSegura1', $incorrecto);
            self::fail('Se esperaba UnauthorizedException.');
        } catch (UnauthorizedException $e) {
            self::assertSame('Código MFA inválido.', $e->getMessage());
        }
        self::assertSame(1, $this->intentosFallidos(), 'codigo MFA errado cuenta como intento fallido');
        self::assertEmpty($_SESSION['usuario'] ?? []);
    }

    public function testUsuarioActual(): void
    {
        self::assertNull($this->auth->usuarioActual());
        $this->auth->attempt($this->email(), 'PasswordSegura1');
        $actual = $this->auth->usuarioActual();
        self::assertNotNull($actual);
        self::assertSame($this->seed['id'], $actual['id']);
        self::assertArrayNotHasKey('password_hash', $actual);
    }

    public function testCambiarTema(): void
    {
        $this->auth->attempt($this->email(), 'PasswordSegura1');
        $this->auth->cambiarTema('theme-dark');
        $tema = $this->db->scalar('SELECT tema FROM usuarios WHERE id = :id', ['id' => (string) $this->seed['id']]);
        self::assertSame('theme-dark', $tema);
        self::assertSame('theme-dark', $_SESSION['usuario']['tema'] ?? null);
    }

    public function testCambiarTemaInvalidoLanza(): void
    {
        $this->auth->attempt($this->email(), 'PasswordSegura1');
        try {
            $this->auth->cambiarTema('theme-no-existe');
            self::fail('Se esperaba ValidationException.');
        } catch (ValidationException $e) {
            self::assertArrayHasKey('tema', $e->errors());
        }
    }

    public function testCambiarTemaSinSesionLanza(): void
    {
        $this->expectException(UnauthorizedException::class);
        $this->auth->cambiarTema('theme-dark');
    }

    #[RunInSeparateProcess]
    #[PreserveGlobalState(false)]
    public function testLogoutCierraSesionYAudita(): void
    {
        $this->auth->attempt($this->email(), 'PasswordSegura1');
        self::assertNotEmpty($_SESSION['usuario'] ?? []);
        $this->auth->logout();
        self::assertEmpty($_SESSION['usuario'] ?? []);
        self::assertFalse(session_status() === PHP_SESSION_ACTIVE);
        $audit = $this->db->queryOne("SELECT * FROM registro_auditoria WHERE accion = 'LOGOUT'");
        self::assertNotNull($audit);
        self::assertSame((string) $this->seed['id'], $audit['usuario_id']);
    }

    #[RunInSeparateProcess]
    #[PreserveGlobalState(false)]
    public function testLogoutSinSesionNoAudita(): void
    {
        $this->auth->logout();
        $audit = $this->db->queryOne("SELECT * FROM registro_auditoria WHERE accion = 'LOGOUT'");
        self::assertNull($audit);
    }
}

// La sesión debe iniciarse al CARGAR este archivo: PHPUnit imprime su
// encabezado después de cargar las clases de prueba y, una vez enviada la
// salida, PHP ya no puede fijar la cookie de sesión.
if (session_status() !== PHP_SESSION_ACTIVE) {
    @session_start();
}
