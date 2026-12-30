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

namespace Cig\Tests\Unit\Security;

use Cig\Security\SessionManager;
use Cig\Tests\Support\DbHelper;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunInSeparateProcess;
use PHPUnit\Framework\TestCase;

final class SessionManagerTest extends TestCase
{
    private SessionManager $sesion;

    protected function setUp(): void
    {
        $this->sesion = new SessionManager(DbHelper::config());
        $this->sesion->start();
        $_SESSION = [];
    }

    protected function tearDown(): void
    {
        $_SESSION = [];
    }

    public function testStartEsIdempotente(): void
    {
        $this->sesion->start();
        self::assertTrue($this->sesion->activa());
        $this->sesion->start();
        self::assertTrue($this->sesion->activa());
    }

    public function testIniciarSesionUsuarioGuardaSoloCamposPermitidos(): void
    {
        $this->sesion->iniciarSesionUsuario([
            'id' => 'abc123',
            'email' => 'ana@cig.test',
            'nombre_completo' => 'Ana Prueba',
            'rol' => 'ADMIN',
            'empleado_id' => 'emp1',
            'tema' => 'theme-dark',
            'password_hash' => 'NO-DEBE-PASAR',
            'campo_extra' => 'tampoco',
        ]);
        $usuario = $this->sesion->usuario();
        self::assertNotNull($usuario);
        self::assertSame(
            [
                'id' => 'abc123',
                'email' => 'ana@cig.test',
                'nombre_completo' => 'Ana Prueba',
                'rol' => 'ADMIN',
                'empleado_id' => 'emp1',
                'tema' => 'theme-dark',
            ],
            $usuario
        );
        self::assertArrayNotHasKey('password_hash', $usuario);
    }

    public function testIniciarSesionUsuarioGeneraTokenCsrf(): void
    {
        $this->sesion->iniciarSesionUsuario(['id' => 'abc123', 'rol' => 'ADMIN']);
        self::assertMatchesRegularExpression('/^[0-9a-f]{64}$/', (string) ($_SESSION['_csrf_token'] ?? ''));
    }

    public function testCsrfTokenEsEstable(): void
    {
        $token = $this->sesion->csrfToken();
        self::assertMatchesRegularExpression('/^[0-9a-f]{64}$/', $token);
        self::assertSame($token, $this->sesion->csrfToken(), 'no regenera si ya existe');
    }

    public function testUsuarioNullSinDatos(): void
    {
        self::assertNull($this->sesion->usuario());
    }

    public function testUsuarioRefrescaMarcaDeActividad(): void
    {
        $this->sesion->iniciarSesionUsuario(['id' => 'abc123', 'rol' => 'ADMIN']);
        $_SESSION['_last_activity'] = time() - 60;
        $marcaPrevia = (int) $_SESSION['_last_activity'];
        self::assertNotNull($this->sesion->usuario());
        self::assertGreaterThanOrEqual($marcaPrevia, (int) $_SESSION['_last_activity']);
    }

    #[RunInSeparateProcess]
    #[PreserveGlobalState(false)]
    public function testTimeoutPorInactividadConfigurable(): void
    {
        // Timeout de 1 minuto: una marca de hace 61s debe expirar.
        $sesion = new SessionManager(DbHelper::config(['security.session.timeout_minutes' => 1]));
        $sesion->start();
        $sesion->iniciarSesionUsuario(['id' => 'abc123', 'rol' => 'ADMIN']);
        $_SESSION['_last_activity'] = time() - 61;
        self::assertNull($sesion->usuario());
    }

    public function testActualizarUsuarioMezcla(): void
    {
        $this->sesion->iniciarSesionUsuario(['id' => 'abc123', 'rol' => 'CAJERO', 'tema' => 'theme-light']);
        $this->sesion->actualizarUsuario(['tema' => 'theme-corporate']);
        $usuario = $this->sesion->usuario();
        self::assertSame('theme-corporate', $usuario['tema']);
        self::assertSame('CAJERO', $usuario['rol']);
    }

    #[RunInSeparateProcess]
    #[PreserveGlobalState(false)]
    public function testActualizarUsuarioSinSesionNoHaceNada(): void
    {
        // Proceso limpio: cerrar la sesión arrancada al cargar el archivo.
        if (session_status() === PHP_SESSION_ACTIVE) {
            session_destroy();
        }
        $sesion = new SessionManager(DbHelper::config());
        $sesion->actualizarUsuario(['tema' => 'theme-dark']);
        self::assertNull($sesion->usuario());
        self::assertTrue(true, 'no lanza sin sesión activa');
    }

    #[RunInSeparateProcess]
    #[PreserveGlobalState(false)]
    public function testTimeoutHaceLogout(): void
    {
        $sesion = new SessionManager(DbHelper::config());
        $sesion->start();
        $sesion->iniciarSesionUsuario(['id' => 'abc123', 'rol' => 'ADMIN']);
        self::assertTrue($sesion->activa());
        // Timeout real de config (30 min): marca de hace 31 min.
        $_SESSION['_last_activity'] = time() - (30 * 60) - 1;
        self::assertNull($sesion->usuario(), 'sesión expirada devuelve null');
        self::assertFalse($sesion->activa(), 'la sesión expirada se destruye');
    }

    #[RunInSeparateProcess]
    #[PreserveGlobalState(false)]
    public function testLogoutLimpiaYDestruye(): void
    {
        $sesion = new SessionManager(DbHelper::config());
        $sesion->start();
        $sesion->iniciarSesionUsuario(['id' => 'abc123', 'rol' => 'ADMIN']);
        self::assertTrue($sesion->activa());
        $sesion->logout();
        self::assertFalse($sesion->activa());
        self::assertSame([], $_SESSION);
    }

    #[RunInSeparateProcess]
    #[PreserveGlobalState(false)]
    public function testLogoutSinSesionNoLanza(): void
    {
        $sesion = new SessionManager(DbHelper::config());
        $sesion->logout();
        self::assertFalse($sesion->activa());
    }
}

// La sesión debe iniciarse al CARGAR este archivo: PHPUnit imprime su
// encabezado después de cargar las clases de prueba y, una vez enviada la
// salida, PHP ya no puede fijar la cookie de sesión.
if (session_status() !== PHP_SESSION_ACTIVE) {
    @session_start();
}
