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

use Cig\Security\Cipher;
use Cig\Tests\Support\DbHelper;
use PHPUnit\Framework\TestCase;
use RuntimeException;

final class CipherTest extends TestCase
{
    private Cipher $cipher;

    protected function setUp(): void
    {
        // Configuracion real con app_key de prueba inyectada por el helper.
        $this->cipher = new Cipher(DbHelper::config());
    }

    public function testRoundtrip(): void
    {
        $payload = $this->cipher->encrypt('secreto super secreto');
        self::assertNotSame('secreto super secreto', $payload);
        self::assertSame('secreto super secreto', $this->cipher->decrypt($payload));
    }

    public function testRoundtripConClaveExplicita(): void
    {
        $clave = Cipher::generateKey();
        $payload = $this->cipher->encrypt('dato confidencial', $clave);
        self::assertSame('dato confidencial', $this->cipher->decrypt($payload, $clave));
    }

    public function testNoncesAleatorios(): void
    {
        $a = $this->cipher->encrypt('mismo texto');
        $b = $this->cipher->encrypt('mismo texto');
        self::assertNotSame($a, $b, 'cada cifrado usa un nonce nuevo');
        self::assertSame($this->cipher->decrypt($a), $this->cipher->decrypt($b));
    }

    public function testPayloadEsBase64De28BytesMasTexto(): void
    {
        $payload = $this->cipher->encrypt('hola');
        $crudo = base64_decode($payload, true);
        self::assertNotFalse($crudo);
        // nonce(12) + texto(4) + tag(16)
        self::assertSame(32, strlen($crudo));
    }

    public function testClaveDistintaFalla(): void
    {
        $payload = $this->cipher->encrypt('dato', str_repeat('11', 32));
        $this->expectException(RuntimeException::class);
        $this->cipher->decrypt($payload, str_repeat('22', 32));
    }

    public function testClaveFaltanteLanza(): void
    {
        $cipher = new Cipher(DbHelper::config(['security.app_key' => '']));
        $this->expectException(RuntimeException::class);
        $cipher->encrypt('dato');
    }

    public function testClaveInvalidaLanza(): void
    {
        $cipher = new Cipher(DbHelper::config(['security.app_key' => 'no-es-hex']));
        $this->expectException(RuntimeException::class);
        $cipher->encrypt('dato');
    }

    public function testPayloadCorruptoLanza(): void
    {
        $this->expectException(RuntimeException::class);
        $this->cipher->decrypt(base64_encode('contenido insuficiente'));
    }

    public function testPayloadAdulteradoLanza(): void
    {
        $payload = $this->cipher->encrypt('dato integro');
        $crudo = base64_decode($payload, true);
        self::assertNotFalse($crudo);
        // GCM detecta la manipulacion del texto cifrado.
        $crudo[13] = $crudo[13] === 'A' ? 'B' : 'A';
        $this->expectException(RuntimeException::class);
        $this->cipher->decrypt(base64_encode($crudo));
    }

    public function testBase64InvalidoLanza(): void
    {
        $this->expectException(RuntimeException::class);
        $this->cipher->decrypt('***no-es-base64***');
    }

    public function testGenerateKey(): void
    {
        $k1 = Cipher::generateKey();
        $k2 = Cipher::generateKey();
        self::assertMatchesRegularExpression('/^[0-9a-f]{64}$/', $k1);
        self::assertNotSame($k1, $k2);
        // La clave generada es utilizable directamente.
        $payload = $this->cipher->encrypt('texto', $k1);
        self::assertSame('texto', $this->cipher->decrypt($payload, $k1));
    }
}
