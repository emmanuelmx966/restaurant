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

namespace Cig\Core;

use InvalidArgumentException;
use Stringable;

/**
 * Valor monetario inmutable con precisión exacta mediante BCMath.
 *
 * Regla de oro del sistema: PROHIBIDO usar operadores aritméticos nativos
 * (+, -, *, /) para cálculos monetarios. Toda operación pasa por esta clase,
 * que usa exclusivamente bcadd/bcsub/bcmul/bcdiv con escala de 2 decimales
 * y redondeo HALF_UP (medio hacia arriba, medio lejos de cero para negativos).
 *
 * El monto interno se almacena SIEMPRE normalizado como string con 2 decimales
 * (ej. '0.60', '-12.05', '100.00').
 */
final class Money implements Stringable
{
    public const SCALE = 2;

    private function __construct(private readonly string $amount)
    {
    }

    public static function fromString(string $value): self
    {
        $value = trim($value);
        if (!preg_match('/^-?\d+(\.\d{1,4})?$/', $value)) {
            throw new InvalidArgumentException(
                sprintf('Monto monetario inválido: "%s". Se espera decimal con hasta 4 decimales.', $value)
            );
        }
        return new self(self::normalize($value));
    }

    public static function fromCents(int $cents): self
    {
        $negative = $cents < 0;
        $abs = abs($cents);
        $str = bcdiv((string) $abs, '100', self::SCALE);
        return new self($negative ? '-' . $str : $str);
    }

    public static function zero(): self
    {
        return new self('0.00');
    }

    public function add(self $other): self
    {
        return new self(self::normalize(bcadd($this->amount, $other->amount, self::SCALE + 2)));
    }

    public function subtract(self $other): self
    {
        return new self(self::normalize(bcsub($this->amount, $other->amount, self::SCALE + 2)));
    }

    /**
     * Multiplica por un factor decimal (ej. cantidad, tipo de cambio, porcentaje).
     * El factor admite hasta 6 decimales. Redondeo HALF_UP a 2 decimales.
     */
    public function multiply(string $factor): self
    {
        $factor = self::compactDecimal(trim($factor));
        if (!preg_match('/^-?\d+(\.\d{1,6})?$/', $factor)) {
            throw new InvalidArgumentException(sprintf('Factor de multiplicación inválido: "%s".', $factor));
        }
        $product = bcmul($this->amount, $factor, 12);
        return new self(self::roundHalfUp($product, self::SCALE));
    }

    /**
     * Divide entre un divisor decimal distinto de cero. Redondeo HALF_UP a 2 decimales.
     */
    public function divide(string $divisor): self
    {
        $divisor = self::compactDecimal(trim($divisor));
        if (!preg_match('/^-?\d+(\.\d{1,6})?$/', $divisor) || bccomp($divisor, '0', 6) === 0) {
            throw new InvalidArgumentException(sprintf('Divisor inválido o cero: "%s".', $divisor));
        }
        $quotient = bcdiv($this->amount, $divisor, 12);
        return new self(self::roundHalfUp($quotient, self::SCALE));
    }

    /**
     * Porcentaje HALF_UP: monto * (porcentaje / 100).
     */
    public function percentage(string $percent): self
    {
        return $this->multiply(bcdiv(trim($percent), '100', 6));
    }

    /** Elimina ceros decimales sobrantes para validar factores ('0.160000' => '0.16'). */
    private static function compactDecimal(string $value): string
    {
        if (str_contains($value, '.')) {
            $value = rtrim(rtrim($value, '0'), '.');
        }
        return $value === '' || $value === '-' ? '0' : $value;
    }

    public function equals(self $other): bool
    {
        return bccomp($this->amount, $other->amount, self::SCALE) === 0;
    }

    public function isZero(): bool
    {
        return bccomp($this->amount, '0', self::SCALE) === 0;
    }

    public function isNegative(): bool
    {
        return bccomp($this->amount, '0', self::SCALE) < 0;
    }

    public function isPositive(): bool
    {
        return bccomp($this->amount, '0', self::SCALE) > 0;
    }

    public function isGreaterThanOrEqual(self $other): bool
    {
        return bccomp($this->amount, $other->amount, self::SCALE) >= 0;
    }

    public function isLessThan(self $other): bool
    {
        return bccomp($this->amount, $other->amount, self::SCALE) < 0;
    }

    public function absolute(): self
    {
        return $this->isNegative() ? new self(self::normalize(ltrim($this->amount, '-'))) : $this;
    }

    public function toCents(): int
    {
        $negative = $this->isNegative();
        $abs = $this->absolute()->amount;
        $cents = (int) bcmul($abs, '100', 0);
        return $negative ? -$cents : $cents;
    }

    public static function compare(self $a, self $b): int
    {
        return bccomp($a->amount, $b->amount, self::SCALE);
    }

    public static function max(self ...$values): self
    {
        if ($values === []) {
            throw new InvalidArgumentException('max() requiere al menos un valor.');
        }
        $max = $values[0];
        foreach ($values as $value) {
            if ($value->isGreaterThanOrEqual($max)) {
                $max = $value;
            }
        }
        return $max;
    }

    /**
     * Formatea para presentación: 1234.5 (MXN) => "$1,234.50", USD usa prefijo "US$".
     */
    public function format(string $currency = 'MXN'): string
    {
        $negative = $this->isNegative();
        $abs = $this->absolute()->amount;
        [$int, $dec] = explode('.', $abs);
        $int = preg_replace_callback('/\B(?=(\d{3})+(?!\d))/', static fn () => ',', $int);
        $prefix = $currency === 'USD' ? 'US$' : '$';
        return sprintf('%s%s%s%s.%s', $negative ? '-' : '', $prefix, '', $int, $dec);
    }

    public function amount(): string
    {
        return $this->amount;
    }

    public function __toString(): string
    {
        return $this->amount;
    }

    private static function normalize(string $value): string
    {
        $rounded = self::roundHalfUp($value, self::SCALE);
        if (bccomp($rounded, '0', self::SCALE) === 0) {
            return '0.00';
        }
        return $rounded;
    }

    /**
     * Redondeo HALF_UP (medio hacia arriba; para negativos, medio lejos de cero).
     * bcmath trunca al escalar, por lo que se suma/resta media unidad del último
     * dígito antes de truncar a la escala objetivo.
     */
    private static function roundHalfUp(string $value, int $scale): string
    {
        $value = bcadd($value, '0', $scale + 4);
        $negative = str_starts_with($value, '-');
        $half = '0.' . str_repeat('0', $scale) . '5';
        $shifted = $negative ? bcsub($value, $half, $scale + 4) : bcadd($value, $half, $scale + 4);
        $truncated = self::truncateTowardsZero($shifted, $scale);
        if (bccomp($truncated, '0', $scale) === 0) {
            return $negative ? '-0.00' : '0.00';
        }
        return $truncated;
    }

    private static function truncateTowardsZero(string $value, int $scale): string
    {
        $dot = strpos($value, '.');
        if ($dot === false) {
            return $scale > 0 ? $value . '.' . str_repeat('0', $scale) : $value;
        }
        $int = substr($value, 0, $dot);
        $dec = substr($value, $dot + 1, $scale);
        $dec = str_pad($dec, $scale, '0');
        if ($scale === 0) {
            return $int;
        }
        if ($int === '-0' && rtrim($dec, '0') === '') {
            $int = '0';
        }
        return $int . '.' . $dec;
    }
}
