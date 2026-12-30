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
use RuntimeException;

/**
 * Cifrado autenticado AES-256-GCM para secretos en reposo (secreto TOTP de MFA).
 *
 * Clave maestra: security.app_key (64 caracteres hexadecimales = 32 bytes).
 * Formato del payload: base64(nonce(12) . cifrado . tag(16)). Cada cifrado
 * usa un nonce aleatorio nuevo, por lo que el mismo texto produce salidas
 * distintas.
 */
final class Cipher
{
    private const NONCE_BYTES = 12;
    private const TAG_BYTES = 16;

    public function __construct(private readonly Config $config)
    {
    }

    /** Cifra $texto y devuelve base64(nonce.cifrado.tag). */
    public function encrypt(string $texto, ?string $claveHex = null): string
    {
        $clave = $this->resolverClave($claveHex);
        $nonce = random_bytes(self::NONCE_BYTES);
        $tag = '';
        $cifrado = openssl_encrypt($texto, 'aes-256-gcm', $clave, OPENSSL_RAW_DATA, $nonce, $tag, '', self::TAG_BYTES);
        if ($cifrado === false || $tag === '') {
            throw new RuntimeException('No fue posible cifrar el dato.');
        }
        return base64_encode($nonce . $cifrado . $tag);
    }

    /**
     * Descifra un payload producido por encrypt(). Lanza RuntimeException si
     * la clave falta o es inválida, o si el payload está corrupto/adulterado.
     */
    public function decrypt(string $payload, ?string $claveHex = null): string
    {
        $clave = $this->resolverClave($claveHex);
        $crudo = base64_decode($payload, true);
        if ($crudo === false || strlen($crudo) < self::NONCE_BYTES + self::TAG_BYTES) {
            throw new RuntimeException('El payload cifrado está corrupto.');
        }
        $nonce = substr($crudo, 0, self::NONCE_BYTES);
        $tag = substr($crudo, -self::TAG_BYTES);
        $cifrado = substr($crudo, self::NONCE_BYTES, strlen($crudo) - self::NONCE_BYTES - self::TAG_BYTES);
        $texto = openssl_decrypt($cifrado, 'aes-256-gcm', $clave, OPENSSL_RAW_DATA, $nonce, $tag);
        if ($texto === false) {
            throw new RuntimeException('No fue posible descifrar el payload: clave incorrecta o dato alterado.');
        }
        return $texto;
    }

    /** Clave nueva de 64 caracteres hexadecimales (32 bytes). */
    public static function generateKey(): string
    {
        return bin2hex(random_bytes(32));
    }

    /** Valida y decodifica la clave hex (64 chars = 32 bytes). */
    private function resolverClave(?string $claveHex): string
    {
        $hex = $claveHex ?? (string) $this->config->get('security.app_key', '');
        if ($hex === '' || preg_match('/^[0-9a-fA-F]{64}$/', $hex) !== 1) {
            throw new RuntimeException(
                'La clave de cifrado falta o es inválida: se esperan 64 caracteres hexadecimales (security.app_key).'
            );
        }
        return hex2bin($hex);
    }
}
