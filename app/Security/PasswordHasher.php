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
use Cig\Core\ValidationException;
use RuntimeException;

/**
 * Hash de contraseñas según la política de config/security.php.
 *
 * Algoritmo objetivo: security.password.algo ('argon2id' por defecto). Si el
 * runtime no tiene la constante PASSWORD_ARGON2ID disponible (sin libargon2,
 * como ocurre en algunos sandboxes), degrada en cadena a Argon2i y por último
 * a bcrypt con cost security.password.bcrypt_cost (12 por defecto).
 * algoritmo() siempre reporta el algoritmo REAL elegido.
 */
final class PasswordHasher
{
    /** @var array{0: int, 1: string, 2: array<string, int>}|null [constante, nombre, opciones] */
    private ?array $resuelto = null;

    public function __construct(private readonly Config $config)
    {
    }

    /** Hashea la contraseña validando la política ANTES de hashear. */
    public function hash(string $password): string
    {
        $this->validaPassword($password);
        [$constante, , $opciones] = $this->resolverAlgoritmo();
        $hash = password_hash($password, $constante, $opciones);
        if (!is_string($hash)) {
            throw new RuntimeException('No fue posible generar el hash de la contraseña.');
        }
        return $hash;
    }

    /** Verifica una contraseña contra un hash existente (sin política: contraseñas legacy verifican). */
    public function verify(string $password, string $hash): bool
    {
        return password_verify($password, $hash);
    }

    /** true si el hash debe recalcularse con el algoritmo/opciones activos. */
    public function needsRehash(string $hash): bool
    {
        [$constante, , $opciones] = $this->resolverAlgoritmo();
        return password_needs_rehash($hash, $constante, $opciones);
    }

    /** Nombre real del algoritmo activo: 'argon2id' | 'argon2i' | 'bcrypt'. */
    public function algoritmo(): string
    {
        return $this->resolverAlgoritmo()[1];
    }

    /**
     * Política de contraseñas: longitud mínima security.password.min_length
     * (en caracteres) y máximo security.password.max_bytes (en bytes, límite
     * de la especificación). Lanza ValidationException con errors['password'].
     */
    public function validaPassword(string $password): void
    {
        $minimo = (int) $this->config->get('security.password.min_length', 8);
        $maximoBytes = (int) $this->config->get('security.password.max_bytes', 72);
        if (mb_strlen($password) < $minimo) {
            throw new ValidationException(
                'La contraseña no cumple la política de seguridad.',
                ['password' => [sprintf('La contraseña debe tener al menos %d caracteres.', $minimo)]]
            );
        }
        if (strlen($password) > $maximoBytes) {
            throw new ValidationException(
                'La contraseña no cumple la política de seguridad.',
                ['password' => [sprintf('La contraseña no debe exceder %d bytes.', $maximoBytes)]]
            );
        }
    }

    /**
     * Resuelve la cadena de degradación del algoritmo según configuración y
     * disponibilidad del runtime. Resultado cacheado por instancia.
     *
     * @return array{0: int, 1: string, 2: array<string, int>}
     */
    private function resolverAlgoritmo(): array
    {
        if ($this->resuelto !== null) {
            return $this->resuelto;
        }
        $objetivo = strtolower(trim((string) $this->config->get('security.password.algo', 'argon2id')));
        // Cadena de degradación: algoritmo objetivo -> argon2i -> bcrypt.
        $cadena = match ($objetivo) {
            'argon2id' => ['argon2id', 'argon2i', 'bcrypt'],
            'argon2i' => ['argon2i', 'bcrypt'],
            default => ['bcrypt'],
        };
        foreach ($cadena as $nombre) {
            $constante = match ($nombre) {
                'argon2id' => defined('PASSWORD_ARGON2ID') ? PASSWORD_ARGON2ID : null,
                'argon2i' => defined('PASSWORD_ARGON2I') ? PASSWORD_ARGON2I : null,
                default => PASSWORD_BCRYPT,
            };
            if ($constante !== null) {
                return $this->resuelto = [$constante, $nombre, $this->opciones($nombre)];
            }
        }
        // Inalcanzable: PASSWORD_BCRYPT siempre está definido en PHP.
        throw new RuntimeException('No hay un algoritmo de hash de contraseñas disponible.');
    }

    /** @return array<string, int> */
    private function opciones(string $nombre): array
    {
        if ($nombre === 'bcrypt') {
            return ['cost' => (int) $this->config->get('security.password.bcrypt_cost', 12)];
        }
        $seccion = (array) $this->config->get('security.password.' . $nombre, []);
        $opciones = [];
        foreach (['memory_cost', 'time_cost', 'threads'] as $clave) {
            if (isset($seccion[$clave])) {
                $opciones[$clave] = (int) $seccion[$clave];
            }
        }
        return $opciones;
    }
}
