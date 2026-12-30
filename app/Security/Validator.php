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

use DateTimeImmutable;
use InvalidArgumentException;

/**
 * Validación de datos de entrada con reglas separadas por '|'.
 *
 * Reglas: required, email, min:n (longitud en strings, valor en numéricos),
 * max:n, numeric (acepta '-12.50'), integer, date (YYYY-MM-DD o
 * YYYY-MM-DD HH:MM:SS), date_format:formato, in:a,b,c, boolean (true/false,
 * 1/0, 'true'/'false'), money (decimal de 1 a 4 decimales, sin comas),
 * max_bytes:n y regex:/patron/.
 *
 * Mensajes en español, específicos por campo. validated() devuelve SOLO los
 * campos con reglas declaradas que pasaron; los strings se sanean con
 * trim + strip_tags. Un valor null/ausente pasa si el campo no es required.
 */
final class Validator
{
    /** @var array<string, array<int, string>> */
    private array $errores = [];

    /** @var array<string, mixed> */
    private array $validados = [];

    /** @param array<string, mixed> $datos @param array<string, string> $reglas */
    private function __construct(private readonly array $datos, private readonly array $reglas)
    {
        $this->ejecutar();
    }

    /** @param array<string, mixed> $datos @param array<string, string> $reglas */
    public static function make(array $datos, array $reglas): self
    {
        return new self($datos, $reglas);
    }

    public function fails(): bool
    {
        return $this->errores !== [];
    }

    /** @return array<string, array<int, string>> Mapa campo -> lista de mensajes. */
    public function errors(): array
    {
        return $this->errores;
    }

    /** @return array<string, mixed> Campos declarados que pasaron, saneados. */
    public function validated(): array
    {
        return $this->validados;
    }

    private function ejecutar(): void
    {
        foreach ($this->reglas as $campo => $cadena) {
            $campo = (string) $campo;
            $reglas = array_values(array_filter(array_map('trim', explode('|', (string) $cadena)), static fn (string $r): bool => $r !== ''));
            $existe = array_key_exists($campo, $this->datos);
            $valor = $this->datos[$campo] ?? null;
            $vacio = !$existe || $valor === null || $valor === '';
            foreach ($reglas as $regla) {
                [$nombre, $parametro] = $this->partirRegla($regla);
                if ($nombre === 'required') {
                    if ($vacio) {
                        $this->error($campo, sprintf('El campo %s es obligatorio.', $campo));
                    }
                    continue;
                }
                if ($vacio) {
                    continue; // reglas no-required se saltan con valor vacío
                }
                $this->aplicar($campo, $nombre, $parametro, $valor);
            }
            if ($existe && !isset($this->errores[$campo])) {
                $this->validados[$campo] = is_string($valor) ? trim(strip_tags($valor)) : $valor;
            }
        }
    }

    /** @return array{0: string, 1: string|null} */
    private function partirRegla(string $regla): array
    {
        $posicion = strpos($regla, ':');
        if ($posicion === false) {
            return [$regla, null];
        }
        return [substr($regla, 0, $posicion), substr($regla, $posicion + 1)];
    }

    private function aplicar(string $campo, string $nombre, ?string $parametro, mixed $valor): void
    {
        switch ($nombre) {
            case 'email':
                if (!is_string($valor) || filter_var($valor, FILTER_VALIDATE_EMAIL) === false) {
                    $this->error($campo, sprintf('El campo %s debe ser un correo electrónico válido.', $campo));
                }
                return;
            case 'min':
                $n = (int) $parametro;
                if (is_string($valor)) {
                    if (mb_strlen($valor) < $n) {
                        $this->error($campo, sprintf('El campo %s debe tener al menos %d caracteres.', $campo, $n));
                    }
                } elseif (is_numeric($valor)) {
                    if ((float) $valor < (float) $n) {
                        $this->error($campo, sprintf('El campo %s debe ser mayor o igual que %s.', $campo, (string) $n));
                    }
                } else {
                    $this->error($campo, sprintf('El campo %s debe ser numérico.', $campo));
                }
                return;
            case 'max':
                $n = (int) $parametro;
                if (is_string($valor)) {
                    if (mb_strlen($valor) > $n) {
                        $this->error($campo, sprintf('El campo %s no debe exceder %d caracteres.', $campo, $n));
                    }
                } elseif (is_numeric($valor)) {
                    if ((float) $valor > (float) $n) {
                        $this->error($campo, sprintf('El campo %s debe ser menor o igual que %s.', $campo, (string) $n));
                    }
                } else {
                    $this->error($campo, sprintf('El campo %s debe ser numérico.', $campo));
                }
                return;
            case 'numeric':
                if (!is_numeric($valor)) {
                    $this->error($campo, sprintf('El campo %s debe ser numérico.', $campo));
                }
                return;
            case 'integer':
                if (!is_int($valor) && !(is_string($valor) && filter_var($valor, FILTER_VALIDATE_INT) !== false)) {
                    $this->error($campo, sprintf('El campo %s debe ser un número entero.', $campo));
                }
                return;
            case 'date':
                if (!is_string($valor) || !$this->fechaValida($valor, ['Y-m-d', 'Y-m-d H:i:s'])) {
                    $this->error($campo, sprintf('El campo %s debe ser una fecha válida (YYYY-MM-DD o YYYY-MM-DD HH:MM:SS).', $campo));
                }
                return;
            case 'date_format':
                if (!is_string($valor) || $parametro === null || !$this->fechaValida($valor, [$parametro])) {
                    $this->error($campo, sprintf('El campo %s no coincide con el formato %s.', $campo, (string) $parametro));
                }
                return;
            case 'in':
                $permitidos = array_values(array_filter(array_map('trim', explode(',', (string) $parametro)), static fn (string $v): bool => $v !== ''));
                if (!in_array($this->aTexto($valor), $permitidos, true)) {
                    $this->error($campo, sprintf('El campo %s debe ser uno de: %s.', $campo, implode(', ', $permitidos)));
                }
                return;
            case 'boolean':
                if (!in_array($valor, [true, false, 1, 0, '1', '0', 'true', 'false'], true)) {
                    $this->error($campo, sprintf('El campo %s debe ser verdadero o falso.', $campo));
                }
                return;
            case 'money':
                if (!$this->montoValido($valor)) {
                    $this->error($campo, sprintf('El campo %s debe ser un monto decimal válido (hasta 4 decimales, sin comas).', $campo));
                }
                return;
            case 'max_bytes':
                if (strlen((string) $valor) > (int) $parametro) {
                    $this->error($campo, sprintf('El campo %s no debe exceder %s bytes.', $campo, (string) $parametro));
                }
                return;
            case 'regex':
                if (!is_string($parametro) || @preg_match($parametro, (string) $valor) !== 1) {
                    $this->error($campo, sprintf('El formato del campo %s es inválido.', $campo));
                }
                return;
            default:
                throw new InvalidArgumentException(sprintf('Regla de validación desconocida: "%s".', $nombre));
        }
    }

    private function error(string $campo, string $mensaje): void
    {
        $this->errores[$campo][] = $mensaje;
    }

    /** Fecha válida por round-trip de formato (rechaza '2026-02-31'). @param array<int, string> $formatos */
    private function fechaValida(string $valor, array $formatos): bool
    {
        foreach ($formatos as $formato) {
            $fecha = DateTimeImmutable::createFromFormat($formato, $valor);
            if ($fecha instanceof DateTimeImmutable && $fecha->format($formato) === $valor) {
                return true;
            }
        }
        return false;
    }

    /** Monto decimal: sin comas ni notación científica, 0 a 4 decimales. */
    private function montoValido(mixed $valor): bool
    {
        if (is_int($valor)) {
            return true;
        }
        if (is_float($valor)) {
            return is_finite($valor) && preg_match('/^-?\d+(\.\d{1,4})?$/', (string) $valor) === 1;
        }
        return is_string($valor) && preg_match('/^-?\d+(\.\d{1,4})?$/', trim($valor)) === 1;
    }

    /** Representación textual comparable para la regla in:. */
    private function aTexto(mixed $valor): string
    {
        if (is_bool($valor)) {
            return $valor ? 'true' : 'false';
        }
        return (string) $valor;
    }
}
