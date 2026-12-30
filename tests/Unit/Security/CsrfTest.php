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

use Cig\Security\Csrf;
use Cig\Security\SessionManager;
use Cig\Tests\Support\DbHelper;
use PHPUnit\Framework\TestCase;

final class CsrfTest extends TestCase
{
    private Csrf $csrf;
    private SessionManager $sesion;

    protected function setUp(): void
    {
        $this->sesion = new SessionManager(DbHelper::config());
        $this->sesion->start();
        $_SESSION = [];
        $this->csrf = new Csrf($this->sesion);
    }

    protected function tearDown(): void
    {
        $_SESSION = [];
    }

    public function testTokenEsHex64YEstable(): void
    {
        $token = $this->csrf->token();
        self::assertMatchesRegularExpression('/^[0-9a-f]{64}$/', $token);
        self::assertSame($token, $this->csrf->token());
    }

    public function testVerifyAceptaTokenValido(): void
    {
        $token = $this->csrf->token();
        self::assertTrue($this->csrf->verify($token));
    }

    public function testVerifyRechazaTokenInvalido(): void
    {
        $this->csrf->token();
        self::assertFalse($this->csrf->verify('token-falso-' . str_repeat('0', 48)));
    }

    public function testVerifyRechazaNullOVacio(): void
    {
        $this->csrf->token();
        self::assertFalse($this->csrf->verify(null));
        self::assertFalse($this->csrf->verify(''));
    }

    public function testTokensDistintosEntreSesiones(): void
    {
        $token1 = $this->csrf->token();
        $_SESSION = []; // sesión nueva: token nuevo
        $token2 = $this->csrf->token();
        self::assertNotSame($token1, $token2);
    }
}

// La sesión debe iniciarse al CARGAR este archivo: PHPUnit imprime su
// encabezado después de cargar las clases de prueba y, una vez enviada la
// salida, PHP ya no puede fijar la cookie de sesión.
if (session_status() !== PHP_SESSION_ACTIVE) {
    @session_start();
}
