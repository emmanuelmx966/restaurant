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
use Cig\Core\Database\DatabaseInterface;
use Cig\Core\NotFoundException;
use Cig\Core\ValidationException;
use function Cig\Core\now_utc;

/**
 * Servicio MFA (TOTP RFC 6238) sobre las tablas:
 * - user_mfa (usuario_id UNIQUE, secreto_cifrado, activo, creado_en):
 *   el secreto NUNCA se guarda en claro, solo cifrado con Cipher (AES-256-GCM).
 * - mfa_config (rol UNIQUE, requerido, actualizado_en): política por rol.
 *
 * El upsert se implementa como UPDATE + INSERT condicional (portable entre
 * MySQL, PostgreSQL y SQLite). Los booleanos se escriben como '0'/'1'.
 */
final class MfaService
{
    private readonly Totp $totp;

    /** @var array<int, array<string, mixed>>|null Cache en memoria de mfa_config. */
    private ?array $cachePoliticas = null;

    public function __construct(
        private readonly DatabaseInterface $db,
        private readonly Config $config,
        private readonly Cipher $cipher
    ) {
        $this->totp = new Totp($config);
    }

    /** true si la política mfa_config exige MFA para el rol (cacheada por instancia). */
    public function rolRequiereMfa(string $rol): bool
    {
        foreach ($this->politicas() as $fila) {
            if (($fila['rol'] ?? null) === $rol) {
                return self::verdadero($fila['requerido'] ?? false);
            }
        }
        return false;
    }

    /** true si el usuario tiene MFA ACTIVO (exige código TOTP en el login). */
    public function usuarioConMfa(string $usuarioId): bool
    {
        $fila = $this->db->queryOne(
            'SELECT activo FROM user_mfa WHERE usuario_id = :id',
            ['id' => $usuarioId]
        );
        return $fila !== null && self::verdadero($fila['activo'] ?? false);
    }

    /**
     * Genera un secreto pendiente: lo guarda CIFRADO en user_mfa con
     * activo=false (upsert: reemplaza cualquier secreto anterior) y devuelve
     * el secreto en claro junto con la URI otpauth para la app autenticadora.
     *
     * @return array{secreto: string, uri: string}
     */
    public function generarSecretPendiente(string $usuarioId): array
    {
        $usuario = $this->db->queryOne('SELECT id, email FROM usuarios WHERE id = :id', ['id' => $usuarioId]);
        if ($usuario === null) {
            throw new NotFoundException('Usuario no encontrado.');
        }
        $secreto = $this->totp->generateSecret();
        $cifrado = $this->cipher->encrypt($secreto);
        $afectadas = $this->db->execute(
            'UPDATE user_mfa SET secreto_cifrado = :cifrado, activo = :inactivo WHERE usuario_id = :id',
            ['cifrado' => $cifrado, 'inactivo' => '0', 'id' => $usuarioId]
        );
        if ($afectadas === 0) {
            $this->db->execute(
                'INSERT INTO user_mfa (usuario_id, secreto_cifrado, activo, creado_en)'
                . ' VALUES (:id, :cifrado, :inactivo, :creado_en)',
                ['id' => $usuarioId, 'cifrado' => $cifrado, 'inactivo' => '0', 'creado_en' => now_utc()]
            );
        }
        return [
            'secreto' => $secreto,
            'uri' => $this->totp->uri($secreto, (string) ($usuario['email'] ?? '')),
        ];
    }

    /**
     * Activa el MFA del usuario verificando el código TOTP contra el secreto
     * pendiente guardado (descifrado). Lanza ValidationException si el código
     * no verifica o si no hay secreto pendiente.
     */
    public function activar(string $usuarioId, string $codigoTotp): void
    {
        $fila = $this->db->queryOne(
            'SELECT secreto_cifrado FROM user_mfa WHERE usuario_id = :id',
            ['id' => $usuarioId]
        );
        if ($fila === null) {
            throw new ValidationException(
                'No hay un secreto MFA pendiente de activación.',
                ['codigo_totp' => ['Solicite un nuevo código de configuración antes de activar.']]
            );
        }
        $secreto = $this->cipher->decrypt((string) $fila['secreto_cifrado']);
        if (!$this->totp->verify($secreto, $codigoTotp, $this->ventanaPasos())) {
            throw new ValidationException(
                'El código TOTP no es válido.',
                ['codigo_totp' => ['El código TOTP no es válido. Verifique la hora de su dispositivo e inténtelo de nuevo.']]
            );
        }
        $this->db->execute(
            'UPDATE user_mfa SET activo = :activo WHERE usuario_id = :id',
            ['activo' => '1', 'id' => $usuarioId]
        );
    }

    /** Borra la fila de user_mfa del usuario (MFA desactivado). */
    public function desactivar(string $usuarioId): void
    {
        $this->db->execute('DELETE FROM user_mfa WHERE usuario_id = :id', ['id' => $usuarioId]);
    }

    /**
     * Verifica el código TOTP del login. Solo aplica si el usuario tiene MFA
     * activo; devuelve false en cualquier otro caso (nunca lanza).
     */
    public function verificarLogin(string $usuarioId, string $codigoTotp): bool
    {
        $fila = $this->db->queryOne(
            'SELECT secreto_cifrado, activo FROM user_mfa WHERE usuario_id = :id',
            ['id' => $usuarioId]
        );
        if ($fila === null || !self::verdadero($fila['activo'] ?? false)) {
            return false;
        }
        try {
            $secreto = $this->cipher->decrypt((string) $fila['secreto_cifrado']);
        } catch (\RuntimeException) {
            return false;
        }
        return $this->totp->verify($secreto, $codigoTotp, $this->ventanaPasos());
    }

    /** Upsert de la política MFA de un rol (la auditoría la registra el llamador). */
    public function setPolitica(string $rol, bool $requerido): void
    {
        $afectadas = $this->db->execute(
            'UPDATE mfa_config SET requerido = :requerido, actualizado_en = :ahora WHERE rol = :rol',
            ['requerido' => $requerido ? '1' : '0', 'ahora' => now_utc(), 'rol' => $rol]
        );
        if ($afectadas === 0) {
            $this->db->execute(
                'INSERT INTO mfa_config (rol, requerido, actualizado_en) VALUES (:rol, :requerido, :ahora)',
                ['rol' => $rol, 'requerido' => $requerido ? '1' : '0', 'ahora' => now_utc()]
            );
        }
        $this->cachePoliticas = null;
    }

    /** Todas las filas de mfa_config (cacheadas por instancia). @return array<int, array<string, mixed>> */
    public function politicas(): array
    {
        if ($this->cachePoliticas === null) {
            $this->cachePoliticas = $this->db->query('SELECT rol, requerido, actualizado_en FROM mfa_config');
        }
        return $this->cachePoliticas;
    }

    /** Ventana de tolerancia de pasos TOTP desde config. */
    private function ventanaPasos(): int
    {
        return (int) $this->config->get('security.mfa.ventana_pasos', 1);
    }

    /** Interpretación portable de booleanos de BD ('0'/'1', 0/1, true/false). */
    private static function verdadero(mixed $valor): bool
    {
        return filter_var($valor, FILTER_VALIDATE_BOOL);
    }
}
