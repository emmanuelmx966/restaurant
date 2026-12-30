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

use Cig\Core\Config;

/**
 * TOTP RFC 6238 puro (HMAC-SHA1, sin librerías).
 *
 * Parametros fijos del RFC usados como constantes de clase (KISS): paso de
 * 30 segundos, T0 = época Unix y códigos de 6 dígitos. La ventana de
 * tolerancia sí es configurable (security.mfa.ventana_pasos) y la aplica
 * MfaService al llamar a verify().
 */
final class Totp
{
    /** Duración del paso en segundos (RFC 6238, parámetro X por defecto). */
    public const PASO = 30;
    /** Longitud del código en dígitos (RFC 6238, Digitos por defecto). */
    public const DIGITOS = 6;
    /** Inicio de la cuenta de tiempo: época Unix (T0 = 0). */
    private const T0 = 0;
    /** Alfabeto base32 de RFC 4648 usado por las apps autenticadoras. */
    private const ALFABETO32 = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ234567';

    public function __construct(private readonly Config $config)
    {
    }

    /**
     * Secreto nuevo de 160 bits: 20 bytes aleatorios codificados en base32
     * (32 caracteres A-Z2-7, sin padding).
     */
    public function generateSecret(): string
    {
        return self::encodeBase32(random_bytes(20));
    }

    /** Código TOTP del paso que contiene $timestamp (null = ahora). */
    public function code(string $secret, ?int $timestamp = null): string
    {
        $momento = $timestamp ?? time();
        $contador = intdiv(max(0, $momento - self::T0), self::PASO);
        return $this->codeEnContador(self::decodeBase32($secret), $contador);
    }

    /**
     * Verifica un código contra el paso actual y la ventana +/-ventanaPasos
     * (permite reutilizar el código del paso anterior). Compara con
     * hash_equals (tiempo constante) y tolera espacios en el código.
     */
    public function verify(string $secret, string $codigo, int $ventanaPasos = 1): bool
    {
        $limpio = str_replace(' ', '', trim($codigo));
        if (preg_match('/^[0-9]{' . self::DIGITOS . '}$/', $limpio) !== 1) {
            return false;
        }
        $clave = self::decodeBase32($secret);
        $paso = intdiv(max(0, time() - self::T0), self::PASO);
        $ventana = max(0, $ventanaPasos);
        for ($desfase = -$ventana; $desfase <= $ventana; $desfase++) {
            if (hash_equals($this->codeEnContador($clave, $paso + $desfase), $limpio)) {
                return true;
            }
        }
        return false;
    }

    /**
     * URI otpauth para la app autenticadora (QR). El emisor por defecto sale
     * de security.mfa.emisor. Formato:
     * otpauth://totp/{issuer}:{email}?secret={secret}&issuer={issuer}&algorithm=SHA1&digits=6&period=30
     */
    public function uri(string $secret, string $email, ?string $issuer = null): string
    {
        $emisor = $issuer ?? (string) $this->config->get('security.mfa.emisor', 'CIG RESTAURANT');
        return 'otpauth://totp/' . rawurlencode($emisor) . ':' . rawurlencode($email)
            . '?secret=' . rawurlencode($secret)
            . '&issuer=' . rawurlencode($emisor)
            . '&algorithm=SHA1&digits=' . self::DIGITOS . '&period=' . self::PASO;
    }

    /** Decodifica base32 (tolera minúsculas, espacios, guiones y padding '='). */
    public static function decodeBase32(string $secret): string
    {
        $limpio = strtoupper(str_replace([' ', '-', '='], '', $secret));
        $valor = 0;
        $bits = 0;
        $salida = '';
        foreach (str_split($limpio) as $caracter) {
            $posicion = strpos(self::ALFABETO32, $caracter);
            if ($posicion === false) {
                continue;
            }
            $valor = ($valor << 5) | $posicion;
            $bits += 5;
            if ($bits >= 8) {
                $bits -= 8;
                $salida .= chr(($valor >> $bits) & 255);
            }
        }
        return $salida;
    }

    /** Codifica bytes a base32 sin padding. */
    private static function encodeBase32(string $bytes): string
    {
        $valor = 0;
        $bits = 0;
        $salida = '';
        foreach (str_split($bytes) as $byte) {
            $valor = ($valor << 8) | ord($byte);
            $bits += 8;
            while ($bits >= 5) {
                $bits -= 5;
                $salida .= self::ALFABETO32[($valor >> $bits) & 31];
            }
        }
        return $salida;
    }

    /**
     * HOTP RFC 4226 sobre un contador concreto. El contador se empaqueta en
     * 8 bytes big-endian como exige el RFC 4226 seccion 5.3 (lo confirma el
     * vector oficial: secreto '12345678901234567890' en t=59 -> '287082').
     */
    private function codeEnContador(string $clave, int $contador): string
    {
        $hash = hash_hmac('sha1', pack('J', $contador), $clave, true);
        $desplazamiento = ord($hash[19]) & 0x0F;
        $valor = ((ord($hash[$desplazamiento]) & 0x7F) << 24)
            | (ord($hash[$desplazamiento + 1]) << 16)
            | (ord($hash[$desplazamiento + 2]) << 8)
            | ord($hash[$desplazamiento + 3]);
        return str_pad((string) ($valor % (10 ** self::DIGITOS)), self::DIGITOS, '0', STR_PAD_LEFT);
    }
}
