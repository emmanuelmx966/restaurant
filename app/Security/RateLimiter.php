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
use function Cig\Core\new_id;
use function Cig\Core\now_utc;

/**
 * Protección contra fuerza bruta en el login: cuenta los intentos FALLIDOS
 * por pareja email + IP dentro de la ventana configurada
 * (security.rate_limit.ventana_minutos) contra la tabla intentos_login.
 *
 * Los booleanos se escriben y comparan como '0'/'1' para ser portables entre
 * MySQL (TINYINT), PostgreSQL (BOOLEAN) y SQLite.
 */
final class RateLimiter
{
    public function __construct(
        private readonly DatabaseInterface $db,
        private readonly Config $config
    ) {
    }

    /** true si la pareja email+ip acumula >= max_intentos fallos en la ventana. */
    public function demasiadoIntentos(string $email, string $ip): bool
    {
        $ventana = (int) $this->config->get('security.rate_limit.ventana_minutos', 15);
        $maximo = (int) $this->config->get('security.rate_limit.max_intentos', 5);
        $desde = gmdate('Y-m-d H:i:s', time() - $ventana * 60);
        $fallidos = $this->db->scalar(
            'SELECT COUNT(*) FROM intentos_login'
            . ' WHERE email = :email AND ip = :ip AND exito = :falso AND intentado_en >= :desde',
            ['email' => $email, 'ip' => $ip, 'falso' => '0', 'desde' => $desde]
        );
        return (int) $fallidos >= $maximo;
    }

    /** Registra un intento de login (éxito o fallo) con timestamp UTC explícito. */
    public function registrar(string $email, string $ip, bool $exito): void
    {
        $this->db->execute(
            'INSERT INTO intentos_login (id, email, ip, exito, intentado_en)'
            . ' VALUES (:id, :email, :ip, :exito, :intentado_en)',
            [
                'id' => new_id(),
                'email' => $email,
                'ip' => $ip,
                'exito' => $exito ? '1' : '0',
                'intentado_en' => now_utc(),
            ]
        );
    }

    /** Borra los intentos fallidos de la pareja (login exitoso). */
    public function limpiar(string $email, string $ip): void
    {
        $this->db->execute(
            'DELETE FROM intentos_login WHERE email = :email AND ip = :ip AND exito = :falso',
            ['email' => $email, 'ip' => $ip, 'falso' => '0']
        );
    }
}
