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

use Cig\Core\ValidationException;
use Cig\Security\PasswordHasher;
use Cig\Tests\Support\DbHelper;
use PHPUnit\Framework\TestCase;

final class PasswordHasherTest extends TestCase
{
    private PasswordHasher $hasher;

    protected function setUp(): void
    {
        // Configuración real de config/security.php (objetivo argon2id con
        // degradación automática según el runtime).
        $this->hasher = new PasswordHasher(DbHelper::config());
    }

    public function testHashYVerify(): void
    {
        $hash = $this->hasher->hash('PasswordSegura1');
        self::assertNotSame('PasswordSegura1', $hash);
        self::assertTrue($this->hasher->verify('PasswordSegura1', $hash));
        self::assertFalse($this->hasher->verify('PasswordIncorrecta', $hash));
    }

    public function testAlgoritmoEsValidoYDisponible(): void
    {
        $algoritmo = $this->hasher->algoritmo();
        self::assertContains($algoritmo, ['argon2id', 'argon2i', 'bcrypt']);
        $disponible = match ($algoritmo) {
            'argon2id' => defined('PASSWORD_ARGON2ID'),
            'argon2i' => defined('PASSWORD_ARGON2I'),
            default => true,
        };
        self::assertTrue($disponible, 'algoritmo() solo reporta algoritmos del runtime');
    }

    public function testDegradacionASegunConfiguracion(): void
    {
        $bcrypt = new PasswordHasher(DbHelper::config(['security.password.algo' => 'bcrypt']));
        self::assertSame('bcrypt', $bcrypt->algoritmo());
        $hash = $bcrypt->hash('PasswordSegura1');
        self::assertStringStartsWith('$2y$', $hash, 'bcrypt genera hashes $2y$');
    }

    public function testBcryptUsaCostDeConfig(): void
    {
        $hasher = new PasswordHasher(DbHelper::config([
            'security.password.algo' => 'bcrypt',
            'security.password.bcrypt_cost' => 12,
        ]));
        $hash = $hasher->hash('PasswordSegura1');
        self::assertStringContainsString('$2y$12$', $hash);
    }

    public function testHashValidaPoliticaAntesDeHashear(): void
    {
        $this->expectException(ValidationException::class);
        $this->hasher->hash('Corta1');
    }

    public function testValidaPasswordAceptaLimitesExactos(): void
    {
        $this->hasher->validaPassword('12345678'); // minimo exacto: 8
        $this->hasher->validaPassword(str_repeat('a', 72)); // maximo exacto: 72 bytes
        self::assertTrue(true, 'Los limites exactos de la politica pasan');
    }

    public function testValidaPasswordRechazaCorta(): void
    {
        try {
            $this->hasher->validaPassword('1234567'); // 7 caracteres
            self::fail('Se esperaba ValidationException para 7 caracteres.');
        } catch (ValidationException $e) {
            self::assertSame(['password'], array_keys($e->errors()));
            self::assertSame('La contraseña debe tener al menos 8 caracteres.', $e->errors()['password'][0]);
        }
    }

    public function testValidaPasswordRechazaExcesoDeBytes(): void
    {
        try {
            $this->hasher->validaPassword(str_repeat('a', 73)); // 73 bytes
            self::fail('Se esperaba ValidationException para 73 bytes.');
        } catch (ValidationException $e) {
            self::assertSame('La contraseña no debe exceder 72 bytes.', $e->errors()['password'][0]);
        }
    }

    public function testValidaPasswordCuentaCaracteresNoBytes(): void
    {
        // 8 caracteres multibyte (16 bytes): pasa el minimo de caracteres.
        $this->hasher->validaPassword('ñandú123');
        self::assertTrue(true);
    }

    public function testNeedsRehash(): void
    {
        $hash = $this->hasher->hash('PasswordSegura1');
        self::assertFalse($this->hasher->needsRehash($hash));

        // Hash bcrypt con cost 11 (el activo es 12 o superior): debe pedir rehash.
        $debil = password_hash('PasswordSegura1', PASSWORD_BCRYPT, ['cost' => 11]);
        self::assertTrue($this->hasher->needsRehash($debil));
    }

    public function testVerifyNoExigePolitica(): void
    {
        // Una contraseña legacy mas corta que la politica sigue verificando.
        $legacy = password_hash('legado', PASSWORD_BCRYPT, ['cost' => 12]);
        self::assertTrue($this->hasher->verify('legado', $legacy));
    }
}
