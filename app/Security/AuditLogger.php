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
use Throwable;

/**
 * Auditoría de acciones sobre registro_auditoria.
 *
 * Los estados se guardan como JSON saneado: las claves listadas en
 * security.audit.claves_sensibles (comparación insensible a mayúsculas) se
 * sustituyen por '***' de forma recursiva. Un estado null se guarda como '{}'
 * (nunca como cadena vacía). La auditoría NUNCA rompe la operación que la
 * invoca: todo fallo se registra en error_log y se traga.
 */
final class AuditLogger
{
    public function __construct(
        private readonly DatabaseInterface $db,
        private readonly Config $config,
        private readonly ?SessionManager $sesion = null
    ) {
    }

    /**
     * @param array<string, mixed>|null $estadoAnterior
     * @param array<string, mixed>|null $estadoNuevo
     * @param array<string, mixed> $metadatos
     */
    public function log(
        string $accion,
        string $entidad,
        string $entidadId,
        ?array $estadoAnterior = null,
        ?array $estadoNuevo = null,
        array $metadatos = []
    ): void {
        try {
            $usuario = $this->sesion?->usuario();
            $usuarioId = $usuario['id'] ?? null;
            $this->db->execute(
                'INSERT INTO registro_auditoria'
                . ' (id, usuario_id, accion, tipo_entidad, entidad_id, estado_anterior, estado_nuevo,'
                . ' metadatos, ip_address, user_agent, fecha_hora)'
                . ' VALUES (:id, :usuario_id, :accion, :tipo_entidad, :entidad_id, :estado_anterior,'
                . ' :estado_nuevo, :metadatos, :ip, :user_agent, :fecha_hora)',
                [
                    'id' => new_id(),
                    'usuario_id' => is_string($usuarioId) && $usuarioId !== '' ? $usuarioId : 'SISTEMA',
                    'accion' => $accion,
                    'tipo_entidad' => $entidad,
                    'entidad_id' => $entidadId,
                    'estado_anterior' => $this->aJson($estadoAnterior),
                    'estado_nuevo' => $this->aJson($estadoNuevo),
                    'metadatos' => $this->aJson($metadatos),
                    'ip' => (string) ($_SERVER['REMOTE_ADDR'] ?? ''),
                    'user_agent' => (string) ($_SERVER['HTTP_USER_AGENT'] ?? ''),
                    'fecha_hora' => now_utc(),
                ]
            );
        } catch (Throwable $e) {
            // La auditoría es best-effort: nunca interrumpe la operación auditada.
            error_log('[CIG Auditoria] ' . $e->getMessage());
        }
    }

    /**
     * Sanea un array de estado: sustituye por '***' (recursivamente) el valor
     * de toda clave listada en security.audit.claves_sensibles.
     *
     * @param array<string, mixed> $datos
     * @return array<string, mixed>
     */
    public function sanear(array $datos): array
    {
        return $this->sanearRecursivo($datos, $this->clavesSensibles());
    }

    /** @return array<string, true> Claves sensibles en minúsculas. */
    private function clavesSensibles(): array
    {
        $claves = [];
        foreach ((array) $this->config->get('security.audit.claves_sensibles', []) as $clave) {
            $claves[strtolower(trim((string) $clave))] = true;
        }
        return $claves;
    }

    /** @param array<string, mixed> $datos @param array<string, true> $claves @return array<string, mixed> */
    private function sanearRecursivo(array $datos, array $claves): array
    {
        $sano = [];
        foreach ($datos as $clave => $valor) {
            if (is_string($clave) && isset($claves[strtolower($clave)])) {
                $sano[$clave] = '***';
                continue;
            }
            $sano[$clave] = is_array($valor) ? $this->sanearRecursivo($valor, $claves) : $valor;
        }
        return $sano;
    }

    /**
     * JSON del estado saneado. Un estado null o un array vacío producen '{}'
     * (objeto JSON vacío, nunca cadena vacía ni '[]').
     *
     * @param array<string, mixed>|null $estado
     */
    private function aJson(?array $estado): string
    {
        if ($estado === null || $estado === []) {
            return '{}';
        }
        $json = json_encode($this->sanear($estado), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        return is_string($json) && $json !== '' ? $json : '{}';
    }
}
