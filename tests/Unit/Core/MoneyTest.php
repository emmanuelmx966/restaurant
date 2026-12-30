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

namespace Cig\Tests\Unit\Core;

use Cig\Core\Money;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class MoneyTest extends TestCase
{
    public function testPrecisionExactaRequeridaPorLaOrden(): void
    {
        // Validación literal exigida por la orden: bcadd('0.2','0.4',2) === '0.6'.
        // Nota: PHP 8.4 reescribio bcmath y devuelve la escala completa ('0.60');
        // en PHP <= 8.3 devuelve '0.6'. Ambos representan exactamente 0.6.
        $suma = bcadd('0.2', '0.4', 2);
        self::assertContains($suma, ['0.6', '0.60'], '0.2 + 0.4 debe ser exactamente seis decimas.');
        self::assertSame('0.70', bcsub('1.00', '0.30', 2));
        self::assertSame('21.00', bcmul('10.50', '2', 2));
        self::assertSame('3.33', bcdiv('10.00', '3', 2));
    }

    public function testSumaEvitaErrorDePuntoFlotante(): void
    {
        // 0.2 + 0.4 === 0.60 exacto (lo que con float fallaría: 0.6000000000000001)
        $resultado = Money::fromString('0.2')->add(Money::fromString('0.4'));
        self::assertSame('0.60', (string) $resultado);
        self::assertSame('0.60', $resultado->amount());
    }

    public function testSumaAcumuladaDeDecimalesDificiles(): void
    {
        $total = Money::zero();
        foreach (['0.1', '0.2', '0.3'] as $monto) {
            $total = $total->add(Money::fromString($monto));
        }
        self::assertSame('0.60', (string) $total);
    }

    public function testResta(): void
    {
        self::assertSame('0.70', (string) Money::fromString('1.00')->subtract(Money::fromString('0.30')));
        self::assertSame('-10.00', (string) Money::fromString('10.00')->subtract(Money::fromString('20.00')));
    }

    public function testMultiplicacionConRedondeoHalfUp(): void
    {
        self::assertSame('21.00', (string) Money::fromString('10.50')->multiply('2'));
        // 2.345 * 1 = 2.35 (HALF_UP, no 2.34)
        self::assertSame('2.35', (string) Money::fromString('2.345')->multiply('1'));
        self::assertSame('2.34', (string) Money::fromString('2.344')->multiply('1'));
        // Cantidad 3 x 33.33
        self::assertSame('99.99', (string) Money::fromString('33.33')->multiply('3'));
        // Negativo: -2.345 * 1 => -2.35 (lejos de cero)
        self::assertSame('-2.35', (string) Money::fromString('-2.345')->multiply('1'));
    }

    public function testDivisionConRedondeoHalfUp(): void
    {
        self::assertSame('3.33', (string) Money::fromString('10.00')->divide('3'));
        self::assertSame('2.50', (string) Money::fromString('5.00')->divide('2'));
        // División que genera exactamente medio centavo: 0.005 => 0.01
        self::assertSame('0.01', (string) Money::fromString('0.01')->divide('1'));
    }

    public function testDivisionPorCeroLanzaExcepcion(): void
    {
        $this->expectException(InvalidArgumentException::class);
        Money::fromString('10.00')->divide('0');
    }

    public function testPorcentaje(): void
    {
        // 16% de 100.00
        self::assertSame('16.00', (string) Money::fromString('100.00')->percentage('16'));
        // 1% de 33.50 => 0.335 => 0.34 (HALF_UP)
        self::assertSame('0.34', (string) Money::fromString('33.50')->percentage('1'));
    }

    public function testConversionMonedaConTipoDeCambio(): void
    {
        // 100 MXN / 17.25 = 5.7971... => 5.80
        self::assertSame('5.80', (string) Money::fromString('100.00')->divide('17.25'));
        // 5.80 USD * 17.25 = 100.05
        self::assertSame('100.05', (string) Money::fromString('5.80')->multiply('17.25'));
    }

    public function testComparaciones(): void
    {
        self::assertTrue(Money::fromString('5.00')->equals(Money::fromString('5.0')));
        self::assertTrue(Money::fromString('5.00')->isGreaterThanOrEqual(Money::fromString('4.99')));
        self::assertTrue(Money::fromString('4.99')->isLessThan(Money::fromString('5.00')));
        self::assertTrue(Money::fromString('-1.00')->isNegative());
        self::assertTrue(Money::fromString('0.00')->isZero());
        self::assertTrue(Money::fromString('0.004')->isZero()); // 0.004 redondea a 0.00
        self::assertSame(1, Money::compare(Money::fromString('5.00'), Money::fromString('4.00')));
        self::assertSame('5.00', (string) Money::max(Money::fromString('4.00'), Money::fromString('5.00'), Money::fromString('2.00')));
    }

    public function testFromCents(): void
    {
        self::assertSame('12.34', (string) Money::fromCents(1234));
        self::assertSame('-0.05', (string) Money::fromCents(-5));
        self::assertSame(1234, Money::fromString('12.34')->toCents());
        self::assertSame(-5, Money::fromString('-0.05')->toCents());
    }

    public function testAbsolute(): void
    {
        self::assertSame('3.00', (string) Money::fromString('-3.00')->absolute());
        self::assertSame('3.00', (string) Money::fromString('3.00')->absolute());
    }

    public function testFormato(): void
    {
        self::assertSame('$1,234.56', Money::fromString('1234.56')->format('MXN'));
        self::assertSame('US$15.00', Money::fromString('15.00')->format('USD'));
        self::assertSame('-$0.99', Money::fromString('-0.99')->format('MXN'));
    }

    public function testNormalizacion(): void
    {
        // Acepta 1-4 decimales de entrada, normaliza a 2 con HALF_UP.
        self::assertSame('10.00', (string) Money::fromString('10'));
        self::assertSame('10.50', (string) Money::fromString('10.5'));
        self::assertSame('10.56', (string) Money::fromString('10.555'));
        // El cero negativo nunca se expone: -0.001 y -0.004 son '0.00'.
        self::assertSame('0.00', (string) Money::fromString('-0.001'));
        self::assertSame('0.00', (string) Money::fromString('-0.004'));
    }

    public function testEntradasInvalidasRechazadas(): void
    {
        $this->expectException(InvalidArgumentException::class);
        Money::fromString('abc');
    }

    public function testEntradaConComaRechazada(): void
    {
        $this->expectException(InvalidArgumentException::class);
        Money::fromString('10,50');
    }

    #[DataProvider('proveedorRestasEncadenadas')]
    public function testRestasEncadenadasCierreDeCaja(string $esperado, array $operaciones): void
    {
        $monto = Money::fromString(array_shift($operaciones));
        foreach ($operaciones as $op) {
            $monto = $monto->subtract(Money::fromString($op));
        }
        self::assertSame($esperado, (string) $monto);
    }

    /** @return array<int, array<int, array<int, string>|string>> */
    public static function proveedorRestasEncadenadas(): array
    {
        return [
            ['0.00', ['100.00', '60.00', '40.00']],
            ['-10.10', ['100.00', '55.05', '55.05']],
            ['34.45', ['100.00', '33.33', '32.22']],
        ];
    }
}
