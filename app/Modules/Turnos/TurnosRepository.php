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

namespace Cig\Modules\Turnos;

use Cig\Core\Database\BaseRepository;
use Cig\Core\Database\DatabaseInterface;
use Cig\Core\Database\QueryBuilder;
use function Cig\Core\new_id;
use function Cig\Core\now_utc;

/**
 * Repositorio del módulo Turnos: dueño de las tablas turnos, asistencias,
 * propinas y configuracion_propinas (migracion 009_turnos.sql).
 *
 * EXCEPCIONES DE LECTURA DOCUMENTADAS (regla de §7: un módulo no escribe SQL
 * de tablas de otros módulos): la distribución de propinas exige lecturas
 * dirigidas por el brief que cruzan módulos sin contrato público disponible
 * todavía (ventas) o propio de este agente (usuarios/empleados/departamentos):
 * - propinasDelTurno(): JOIN ventas (ventas del rango del turno).
 * - ventasPorUsuarioEnRango(): ventas por usuario (método POR_VENTAS).
 * - asistenciasDelTurno(): JOIN usuarios/empleados/departamentos (regla de
 *   cocina por departamento).
 * Ninguna de estas tablas se ESCRIBE desde aquí.
 */
final class TurnosRepository extends BaseRepository
{
    /** Estados validos de turno (espejo del CHECK chk_turnos_estado). */
    public const ESTADOS = ['PROGRAMADO', 'EN_CURSO', 'CERRADO', 'AUSENTE'];

    /** Estados que participan en la validación de traslapes. */
    public const ESTADOS_TRASLAPE = ['PROGRAMADO', 'EN_CURSO'];

    public function __construct(DatabaseInterface $db, QueryBuilder $qb)
    {
        parent::__construct($db, $qb, 'turnos');
    }

    /**
     * Turno por id con el nombre del usuario asignado resuelto.
     *
     * @return array<string, mixed>|null
     */
    public function findConUsuario(string $id): ?array
    {
        $fila = $this->find($id);
        if ($fila === null) {
            return null;
        }
        return $this->completarNombres([$fila])[0] ?? null;
    }

    /**
     * Listado paginado con filtros: usuario_id, estado, fecha.
     *
     * @param array<string, mixed> $filtros
     * @return array{data: array<int, array<string, mixed>>, total: int, pagina: int, por_pagina: int}
     */
    public function buscar(array $filtros, int $pagina = 1, int $porPagina = 20): array
    {
        $condiciones = [];
        $params = [];
        foreach (['usuario_id', 'estado', 'fecha'] as $columna) {
            $valor = trim((string) ($filtros[$columna] ?? ''));
            if ($valor !== '') {
                $condiciones[] = $this->db->quoteIdentifier($columna) . ' = :f_' . $columna;
                $params['f_' . $columna] = $valor;
            }
        }

        $where = $condiciones === [] ? '' : ' WHERE ' . implode(' AND ', $condiciones);
        $tabla = $this->db->quoteIdentifier('turnos');

        $pagina = max(1, $pagina);
        $porPagina = max(1, $porPagina);
        $offset = ($pagina - 1) * $porPagina; // aritmetica de paginacion, no de montos.

        $filas = $this->db->query(
            'SELECT * FROM ' . $tabla . $where
            . ' ORDER BY ' . $this->db->quoteIdentifier('hora_inicio') . ' DESC'
            . $this->qb->limitClause($porPagina, $offset),
            $params
        );
        $total = (int) $this->db->scalar('SELECT COUNT(*) FROM ' . $tabla . $where, $params);

        return [
            'data' => $this->completarNombres($filas),
            'total' => $total,
            'pagina' => $pagina,
            'por_pagina' => $porPagina,
        ];
    }

    /**
     * Turnos del usuario en PROGRAMADO/EN_CURSO que se traslapan con el rango
     * dado: nuevo.hora_inicio < t.hora_fin AND nuevo.hora_fin > t.hora_inicio.
     *
     * @return array<int, array<string, mixed>>
     */
    public function traslapes(string $usuarioId, string $horaInicio, string $horaFin, ?string $excluirTurnoId = null): array
    {
        [$sql, $params] = $this->qb->select('turnos', ['*'], [
            'usuario_id' => $usuarioId,
            'estado IN' => self::ESTADOS_TRASLAPE,
            'hora_inicio <' => $horaFin,
            'hora_fin >' => $horaInicio,
        ]);
        if ($excluirTurnoId !== null) {
            $sql .= ' AND ' . $this->db->quoteIdentifier('id') . ' != :excluir';
            $params['excluir'] = $excluirTurnoId;
        }
        return $this->db->query($sql, $params);
    }

    /**
     * Cambia el estado del turno.
     */
    public function cambiarEstado(string $id, string $estado): void
    {
        $this->update($id, ['estado' => $estado]);
    }

    // ==========================================================================
    // Asistencias
    // ==========================================================================

    /**
     * Inserta una asistencia y devuelve su id.
     *
     * @param array<string, mixed> $data
     */
    public function asistenciaInsert(array $data): string
    {
        $data = ['id' => new_id(), 'creado_en' => now_utc()] + $data;
        [$sql, $params] = $this->qb->insert('asistencias', $data);
        $this->db->execute($sql, $params);
        return (string) $data['id'];
    }

    /**
     * @param array<string, mixed> $data
     */
    public function asistenciaUpdate(string $id, array $data): void
    {
        [$sql, $params] = $this->qb->update('asistencias', $data, ['id' => $id]);
        $this->db->execute($sql, $params);
    }

    /**
     * Asistencia del turno sin salida registrada o null.
     *
     * @return array<string, mixed>|null
     */
    public function asistenciaAbierta(string $turnoId): ?array
    {
        [$sql, $params] = $this->qb->select('asistencias', ['*'], ['turno_id' => $turnoId, 'salida IS' => null]);
        return $this->db->queryOne($sql, $params);
    }

    /**
     * Asistencias del turno con nombre del usuario y departamento de su
     * empleado (excepción de lectura documentada en la clase).
     *
     * @return array<int, array<string, mixed>>
     */
    public function asistenciasDelTurno(string $turnoId): array
    {
        return $this->db->query(
            'SELECT a.usuario_id, a.entrada, a.salida, a.minutos_trabajados,'
            . ' u.nombre_completo, d.nombre AS departamento_nombre'
            . ' FROM ' . $this->db->quoteIdentifier('asistencias') . ' a'
            . ' JOIN ' . $this->db->quoteIdentifier('usuarios') . ' u ON u.id = a.usuario_id'
            . ' LEFT JOIN ' . $this->db->quoteIdentifier('empleados') . ' e ON e.id = u.empleado_id'
            . ' LEFT JOIN ' . $this->db->quoteIdentifier('departamentos') . ' d ON d.id = e.departamento_id'
            . ' WHERE a.turno_id = :turno_id'
            . ' ORDER BY a.entrada ASC',
            ['turno_id' => $turnoId]
        );
    }

    // ==========================================================================
    // Propinas del turno (lecturas de ventas: ver nota de clase)
    // ==========================================================================

    /**
     * Montos de propinas de las ventas cuya fecha_hora cae dentro del rango
     * del turno (JOIN ventas -> propinas por venta_id, BETWEEN). Se devuelven
     * como filas para sumarlas con Money en PHP (el SUM del motor degradaría
     * la precisión de centavos en SQLite/MySQL).
     *
     * @return array<int, array<string, mixed>>
     */
    public function propinasDelTurno(string $horaInicio, string $horaFin): array
    {
        return $this->db->query(
            'SELECT p.monto FROM ' . $this->db->quoteIdentifier('propinas') . ' p'
            . ' JOIN ' . $this->db->quoteIdentifier('ventas') . ' v ON v.id = p.venta_id'
            . ' WHERE v.fecha_hora BETWEEN :inicio AND :fin',
            ['inicio' => $horaInicio, 'fin' => $horaFin]
        );
    }

    /**
     * Ventas del rango por usuario (usuario_id + monto_total) para el método
     * POR_VENTAS. Filas sin agregar: la suma es con Money en PHP.
     *
     * @return array<int, array<string, mixed>>
     */
    public function ventasPorUsuarioEnRango(string $horaInicio, string $horaFin): array
    {
        return $this->db->query(
            'SELECT v.usuario_id, v.monto_total FROM ' . $this->db->quoteIdentifier('ventas') . ' v'
            . ' WHERE v.fecha_hora BETWEEN :inicio AND :fin',
            ['inicio' => $horaInicio, 'fin' => $horaFin]
        );
    }

    // ==========================================================================
    // Configuración de propinas
    // ==========================================================================

    /**
     * Configuración de propinas activa o null.
     *
     * @return array<string, mixed>|null
     */
    public function configActiva(): ?array
    {
        [$sql, $params] = $this->qb->select('configuracion_propinas', ['*'], ['activo' => 1]);
        return $this->db->queryOne($sql, $params);
    }

    /**
     * Inserta una nueva configuración de propinas y devuelve su id.
     *
     * @param array<string, mixed> $data
     */
    public function configInsert(array $data): string
    {
        $data = ['id' => new_id(), 'creado_en' => now_utc()] + $data;
        [$sql, $params] = $this->qb->insert('configuracion_propinas', $data);
        $this->db->execute($sql, $params);
        return (string) $data['id'];
    }

    /**
     * @param array<string, mixed> $data
     */
    public function configUpdate(string $id, array $data): void
    {
        $this->update($id, $data);
    }

    // ==========================================================================
    // Privados
    // ==========================================================================

    /**
     * Completa cada turno con usuario_nombre (consulta IN sobre usuarios).
     *
     * @param array<int, array<string, mixed>> $filas
     * @return array<int, array<string, mixed>>
     */
    private function completarNombres(array $filas): array
    {
        $ids = array_values(array_filter(array_column($filas, 'usuario_id')));
        if ($ids === []) {
            return $filas;
        }
        [$sql, $params] = $this->qb->select(
            'usuarios',
            ['id', 'nombre_completo'],
            ['id IN' => array_values(array_unique($ids))]
        );
        $nombres = [];
        foreach ($this->db->query($sql, $params) as $fila) {
            $nombres[(string) $fila['id']] = (string) $fila['nombre_completo'];
        }
        foreach ($filas as $i => $fila) {
            $filas[$i]['usuario_nombre'] = $nombres[(string) ($fila['usuario_id'] ?? '')] ?? null;
        }
        return $filas;
    }
}
