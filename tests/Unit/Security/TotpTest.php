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

use Cig\Security\Totp;
use Cig\Tests\Support\DbHelper;
use PHPUnit\Framework\TestCase;

final class TotpTest extends TestCase
{
    private Totp $totp;

    protected function setUp(): void
    {
        $this->totp = new Totp(DbHelper::config());
    }

    /** Vector oficial RFC 6238: secreto '12345678901234567890' en t=59 con SHA1 y 6 digitos = '287082'. */
    public function testVectorOficialRfc6238(): void
    {
        $secreto = 'GEZDGNBVGY3TQOJQGEZDGNBVGY3TQOJQ';
        self::assertSame('287082', $this->totp->code($secreto, 59));
    }

    public function testDecodeBase32(): void
    {
        self::assertSame('12345678901234567890', Totp::decodeBase32('GEZDGNBVGY3TQOJQGEZDGNBVGY3TQOJQ'));
        // Tolerante a minúsculas y padding.
        self::assertSame('12345678901234567890', Totp::decodeBase32('gezdgnbvgy3tqojqgezdgnbvgy3tqojq'));
    }

    public function testGenerateSecret(): void
    {
        $secreto = $this->totp->generateSecret();
        self::assertSame(32, strlen($secreto));
        self::assertMatchesRegularExpression('/^[A-Z2-7]{32}$/', $secreto);
        self::assertNotSame($secreto, $this->totp->generateSecret(), 'cada secreto es aleatorio');
        // 32 caracteres base32 = 160 bits = 20 bytes decodificables.
        self::assertSame(20, strlen(Totp::decodeBase32($secreto)));
    }

    public function testCodeEsDeterministaYPorPasos(): void
    {
        $secreto = $this->totp->generateSecret();
        self::assertMatchesRegularExpression('/^[0-9]{6}$/', $this->totp->code($secreto, 1000));
        self::assertSame($this->totp->code($secreto, 1000), $this->totp->code($secreto, 1000));
        // 1000 y 1010 caen dentro del mismo paso de 30s.
        self::assertSame($this->totp->code($secreto, 1000), $this->totp->code($secreto, 1010));
        // 1030 inicia el paso siguiente.
        self::assertNotSame($this->totp->code($secreto, 1000), $this->totp->code($secreto, 1030));
    }

    public function testVerifyAceptaPasoActualYVentana(): void
    {
        $secreto = $this->totp->generateSecret();
        $ahora = time();
        self::assertTrue($this->totp->verify($secreto, $this->totp->code($secreto, $ahora)));
        // Reutilizacion del paso anterior permitida (ventana 1).
        self::assertTrue($this->totp->verify($secreto, $this->totp->code($secreto, $ahora - 30)));
        // Paso siguiente tambien dentro de la ventana.
        self::assertTrue($this->totp->verify($secreto, $this->totp->code($secreto, $ahora + 30)));
    }

    public function testVerifyRechazaCodigoLejano(): void
    {
        $secreto = $this->totp->generateSecret();
        // Codigo de 10 pasos adelante: fuera de la ventana.
        self::assertFalse($this->totp->verify($secreto, $this->totp->code($secreto, time() + 300)));
    }

    public function testVerifyVentanaCeroSoloPasoActual(): void
    {
        $secreto = $this->totp->generateSecret();
        $ahora = time();
        self::assertTrue($this->totp->verify($secreto, $this->totp->code($secreto, $ahora), 0));
        self::assertFalse($this->totp->verify($secreto, $this->totp->code($secreto, $ahora - 30), 0));
    }

    public function testVerifyAceptaCodigoConEspacios(): void
    {
        $secreto = $this->totp->generateSecret();
        $codigo = $this->totp->code($secreto);
        $conEspacios = ' ' . substr($codigo, 0, 3) . ' ' . substr($codigo, 3) . ' ';
        self::assertTrue($this->totp->verify($secreto, $conEspacios));
    }

    public function testVerifyRechazaFormatoInvalido(): void
    {
        $secreto = $this->totp->generateSecret();
        self::assertFalse($this->totp->verify($secreto, 'abcdef'));
        self::assertFalse($this->totp->verify($secreto, ''));
        self::assertFalse($this->totp->verify($secreto, '12'));
    }

    public function testUriFormatoOtpauth(): void
    {
        $secreto = 'GEZDGNBVGY3TQOJQGEZDGNBVGY3TQOJQ';
        $uri = $this->totp->uri($secreto, 'admin@cig.test');
        self::assertSame(
            'otpauth://totp/CIG%20RESTAURANT:admin%40cig.test'
            . '?secret=GEZDGNBVGY3TQOJQGEZDGNBVGY3TQOJQ'
            . '&issuer=CIG%20RESTAURANT&algorithm=SHA1&digits=6&period=30',
            $uri
        );
    }

    public function testUriEmisorExplicito(): void
    {
        $uri = $this->totp->uri('ABC234', 'a@b.mx', 'Mi Negocio');
        self::assertStringStartsWith('otpauth://totp/Mi%20Negocio:a%40b.mx?', $uri);
        self::assertStringContainsString('issuer=Mi%20Negocio', $uri);
    }
}
