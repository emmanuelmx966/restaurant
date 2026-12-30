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

namespace Cig\Modules\Mesas;

use Cig\Core\Database\BaseRepository;
use Cig\Core\Database\DatabaseInterface;
use Cig\Core\Database\QueryBuilder;
use Cig\Core\NotFoundException;
use Cig\Core\ValidationException;
use Cig\Security\AuditLogger;
use function Cig\Core\new_id;
use function Cig\Core\now_utc;

/**
 * Repositorio del módulo Mesas y Reservas: dueño de las tablas zonas_mesa,
 * mesas, reservas, reserva_mesa y comensales (migracion 007_mesas.sql).
 *
 * CONTRATO §7 (DEVELOPMENT.md): cambiarEstado(string $mesaId, string $estado): void
 * valida el estado contra la lista del CHECK, actualiza y AUDITA el cambio
 * (estado_anterior/estado_nuevo en registro_auditoria). Otros módulos lo
 * usan resuelto por el contenedor; no deben escribir SQL sobre mesas.
 */
final class MesasRepository extends BaseRepository
{
    /** Estados validos de mesa (espejo del CHECK chk_mesas_estado). */
    public const ESTADOS_MESA = ['DISPONIBLE', 'OCUPADA', 'RESERVADA', 'FUERA_SERVICIO'];

    /** Candado asesor del folio numero_reserva (protocolo de folios). */
    public const LOCK_NUMERO_RESERVA = 910004;

    public function __construct(
        DatabaseInterface $db,
        QueryBuilder $qb,
        private readonly AuditLogger $audit
    ) {
        parent::__construct($db, $qb, 'mesas');
    }

    // ==========================================================================
    // Zonas
    // ==========================================================================

    /** @return array<int, array<string, mixed>> Zonas activas ordenadas. */
    public function zonas(): array
    {
        [$sql, $params] = $this->qb->select('zonas_mesa', ['*'], ['activo' => 1], ['orden' => 'ASC', 'nombre' => 'ASC']);
        return $this->db->query($sql, $params);
    }

    /** @return array<string, mixed>|null */
    public function zonaFind(string $id): ?array
    {
        [$sql, $params] = $this->qb->select('zonas_mesa', ['*'], ['id' => $id]);
        return $this->db->queryOne($sql, $params);
    }

    /** @return array<string, mixed> */
    public function zonaFindOrFail(string $id): array
    {
        $fila = $this->zonaFind($id);
        if ($fila === null) {
            throw new NotFoundException('La zona indicada no existe.');
        }
        return $fila;
    }

    /** @return array<string, mixed>|null Zona por nombre exacto. */
    public function zonaPorNombre(string $nombre): ?array
    {
        [$sql, $params] = $this->qb->select('zonas_mesa', ['*'], ['nombre' => $nombre]);
        return $this->db->queryOne($sql, $params);
    }

    /**
     * Inserta una zona y devuelve su id. zonas_mesa no tiene actualizado_en:
     * por eso no se usa BaseRepository::insert para ella.
     *
     * @param array<string, mixed> $data
     */
    public function zonaInsert(array $data): string
    {
        $data = ['id' => new_id(), 'creado_en' => now_utc()] + $data;
        [$sql, $params] = $this->qb->insert('zonas_mesa', $data);
        $this->db->execute($sql, $params);
        return (string) $data['id'];
    }

    /**
     * @param array<string, mixed> $data
     */
    public function zonaUpdate(string $id, array $data): void
    {
        [$sql, $params] = $this->qb->update('zonas_mesa', $data, ['id' => $id]);
        $this->db->execute($sql, $params);
    }

    /** Mesas activas de la zona. */
    public function countMesasActivasPorZona(string $zonaId): int
    {
        return (int) $this->db->scalar(
            'SELECT COUNT(*) FROM ' . $this->db->quoteIdentifier('mesas') . ' WHERE zona_id = :zona_id AND activo = 1',
            ['zona_id' => $zonaId]
        );
    }

    // ==========================================================================
    // Mesas
    // ==========================================================================

    /**
     * Mesas activas con zona_nombre y comensales actuales (última fila
     * registrada en comensales: registrado_en DESC LIMIT 1).
     *
     * @return array<int, array<string, mixed>>
     */
    public function mesasActivas(): array
    {
        [$sql, $params] = $this->qb->select('mesas', ['*'], ['activo' => 1], ['etiqueta' => 'ASC']);
        $filas = $this->db->query($sql, $params);

        $zonas = [];
        foreach ($this->zonas() as $zona) {
            $zonas[(string) $zona['id']] = (string) $zona['nombre'];
        }
        foreach ($filas as $i => $fila) {
            $filas[$i]['zona_nombre'] = $zonas[(string) ($fila['zona_id'] ?? '')] ?? null;
            $filas[$i]['comensales'] = $this->comensalesActuales((string) $fila['id']);
        }
        return $filas;
    }

    /** @return array<string, mixed>|null */
    public function mesaFind(string $id): ?array
    {
        [$sql, $params] = $this->qb->select('mesas', ['*'], ['id' => $id]);
        return $this->db->queryOne($sql, $params);
    }

    /** @return array<string, mixed> */
    public function mesaFindOrFail(string $id): array
    {
        $fila = $this->mesaFind($id);
        if ($fila === null) {
            throw new NotFoundException('La mesa indicada no existe.');
        }
        return $fila;
    }

    /** @return array<string, mixed>|null Mesa activa por etiqueta exacta. */
    public function mesaPorEtiqueta(string $etiqueta): ?array
    {
        [$sql, $params] = $this->qb->select('mesas', ['*'], ['etiqueta' => $etiqueta]);
        return $this->db->queryOne($sql, $params);
    }

    /**
     * CONTRATO §7: cambio de estado de mesa con validación y auditoría.
     *
     * @param string $mesaId  Id de la mesa.
     * @param string $estado  DISPONIBLE | OCUPADA | RESERVADA | FUERA_SERVICIO.
     */
    public function cambiarEstado(string $mesaId, string $estado): void
    {
        if (!in_array($estado, self::ESTADOS_MESA, true)) {
            throw new ValidationException(
                'El estado de la mesa debe ser DISPONIBLE, OCUPADA, RESERVADA o FUERA_SERVICIO.',
                ['estado' => ['El estado de la mesa debe ser DISPONIBLE, OCUPADA, RESERVADA o FUERA_SERVICIO.']]
            );
        }
        $mesa = $this->mesaFindOrFail($mesaId);
        $anterior = (string) $mesa['estado'];
        if ($anterior === $estado) {
            return; // sin cambio de estado.
        }
        $this->update($mesaId, ['estado' => $estado]);
        $this->audit->log('CAMBIO_ESTADO', 'mesas', $mesaId, ['estado' => $anterior], ['estado' => $estado]);
    }

    // ==========================================================================
    // Comensales
    // ==========================================================================

    /**
     * Registra una fila de comensales de la mesa y devuelve su id.
     *
     * @param array<string, mixed> $data
     */
    public function comensalesInsert(array $data): string
    {
        $data = ['id' => new_id(), 'registrado_en' => now_utc()] + $data;
        [$sql, $params] = $this->qb->insert('comensales', $data);
        $this->db->execute($sql, $params);
        return (string) $data['id'];
    }

    /**
     * Conteo actual de comensales de la mesa: la ÚLTIMA fila registrada
     * (registrado_en DESC LIMIT 1, desempate por id DESC). Decision tomada
     * frente a SUM(): cada registro es una fotografía del conteo, no un
     * incremento acumulable.
     */
    public function comensalesActuales(string $mesaId): int
    {
        $fila = $this->db->queryOne(
            'SELECT cantidad FROM ' . $this->db->quoteIdentifier('comensales')
            . ' WHERE mesa_id = :mesa_id'
            . ' ORDER BY ' . $this->db->quoteIdentifier('registrado_en') . ' DESC,'
            . ' ' . $this->db->quoteIdentifier('id') . ' DESC'
            . $this->qb->limitClause(1, null),
            ['mesa_id' => $mesaId]
        );
        return $fila === null ? 0 : (int) $fila['cantidad'];
    }

    // ==========================================================================
    // Reservas
    // ==========================================================================

    /**
     * Siguiente numero_reserva: candado asesor 910004 + MAX+1, DENTRO de la
     * transacción del servicio llamador (protocolo de folios de §8).
     */
    public function siguienteNumeroReserva(): int
    {
        $this->qb->advisoryLock(self::LOCK_NUMERO_RESERVA);
        return (int) $this->db->scalar(
            'SELECT COALESCE(MAX(' . $this->db->quoteIdentifier('numero_reserva') . '), 0) + 1 AS siguiente'
            . ' FROM ' . $this->db->quoteIdentifier('reservas')
        );
    }

    /**
     * Inserta una reserva y devuelve su id (INSERT explícito sobre reservas:
     * la tabla principal del repositorio es mesas).
     *
     * @param array<string, mixed> $data
     */
    public function reservaInsert(array $data): string
    {
        $data = ['id' => new_id(), 'creado_en' => now_utc()] + $data;
        [$sql, $params] = $this->qb->insert('reservas', $data);
        $this->db->execute($sql, $params);
        return (string) $data['id'];
    }

    /**
     * @param array<string, mixed> $data
     */
    public function reservaUpdate(string $id, array $data): void
    {
        [$sql, $params] = $this->qb->update('reservas', $data, ['id' => $id]);
        $this->db->execute($sql, $params);
    }

    /** @return array<string, mixed>|null */
    public function reservaFind(string $id): ?array
    {
        $fila = $this->reservaFindRaw($id);
        return $fila === null ? null : $this->reservaConMesas($fila);
    }

    /** @return array<string, mixed> */
    public function reservaFindOrFail(string $id): array
    {
        $fila = $this->reservaFindRaw($id);
        if ($fila === null) {
            throw new NotFoundException('La reserva indicada no existe.');
        }
        return $this->reservaConMesas($fila);
    }

    /**
     * Listado de reservas (opcionalmente por estado) con sus mesas.
     *
     * @return array<int, array<string, mixed>>
     */
    public function reservas(?string $estado = null): array
    {
        $where = $estado === null ? [] : ['estado' => $estado];
        [$sql, $params] = $this->qb->select('reservas', ['*'], $where, ['fecha_hora' => 'ASC']);
        $filas = $this->db->query($sql, $params);
        foreach ($filas as $i => $fila) {
            $filas[$i] = $this->reservaConMesas($fila);
        }
        return $filas;
    }

    /**
     * Fila cruda de reservas por id (la tabla principal del repositorio es
     * mesas: las consultas de reservas son SIEMPRE explícitas).
     *
     * @return array<string, mixed>|null
     */
    private function reservaFindRaw(string $id): ?array
    {
        [$sql, $params] = $this->qb->select('reservas', ['*'], ['id' => $id]);
        return $this->db->queryOne($sql, $params);
    }

    /**
     * Reservas CONFIRMADAs que ocupan una mesa (via mesa_id o reserva_mesa).
     *
     * @return array<int, array<string, mixed>>
     */
    public function reservasConfirmadasPorMesa(string $mesaId): array
    {
        return $this->db->query(
            'SELECT r.* FROM ' . $this->db->quoteIdentifier('reservas') . ' r'
            . ' WHERE r.estado = :estado AND (r.mesa_id = :mesa_id OR r.id IN ('
            . ' SELECT rm.reserva_id FROM ' . $this->db->quoteIdentifier('reserva_mesa') . ' rm'
            . ' WHERE rm.mesa_id = :mesa_id_join))',
            ['estado' => 'CONFIRMADA', 'mesa_id' => $mesaId, 'mesa_id_join' => $mesaId]
        );
    }

    /**
     * Vincula una reserva con una mesa (tabla N:M reserva_mesa).
     */
    public function vincularMesa(string $reservaId, string $mesaId): void
    {
        $this->db->execute(
            'INSERT INTO ' . $this->db->quoteIdentifier('reserva_mesa') . ' (reserva_id, mesa_id, fecha)'
            . ' VALUES (:reserva_id, :mesa_id, :fecha)',
            ['reserva_id' => $reservaId, 'mesa_id' => $mesaId, 'fecha' => now_utc()]
        );
    }

    /** Elimina la reserva y sus vínculos N:M (DELETE explícito sobre reservas). */
    public function reservaDelete(string $id): void
    {
        $this->db->execute(
            'DELETE FROM ' . $this->db->quoteIdentifier('reserva_mesa') . ' WHERE reserva_id = :reserva_id',
            ['reserva_id' => $id]
        );
        [$sql, $params] = $this->qb->delete('reservas', ['id' => $id]);
        $this->db->execute($sql, $params);
    }

    /**
     * Agrega 'mesas' (ids) a la fila de reserva.
     *
     * @param array<string, mixed> $fila
     * @return array<string, mixed>
     */
    private function reservaConMesas(array $fila): array
    {
        $filas = $this->db->query(
            'SELECT mesa_id FROM ' . $this->db->quoteIdentifier('reserva_mesa') . ' WHERE reserva_id = :reserva_id',
            ['reserva_id' => (string) $fila['id']]
        );
        $fila['mesas'] = array_map(static fn (array $m): string => (string) $m['mesa_id'], $filas);
        return $fila;
    }
}
