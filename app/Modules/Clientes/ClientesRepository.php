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

namespace Cig\Modules\Clientes;

use Cig\Core\Database\BaseRepository;
use Cig\Core\Database\DatabaseInterface;
use Cig\Core\Database\QueryBuilder;
use function Cig\Core\new_id;
use function Cig\Core\now_utc;

/**
 * Repositorio del modulo Clientes. Tabla principal: clientes; tambien
 * administra historial_clientes, programas_lealtad, recompensas y
 * recompensas_redimidas (las cinco tablas de la migracion 008_clientes.sql).
 */
final class ClientesRepository extends BaseRepository
{
    public function __construct(DatabaseInterface $db, QueryBuilder $qb)
    {
        parent::__construct($db, $qb, 'clientes');
    }

    /**
     * Busqueda paginada de clientes por nombre, telefono o email (ilike OR).
     *
     * @return array{rows: array<int, array<string, mixed>>, total: int, pagina: int, por_pagina: int}
     */
    public function buscar(int $pagina, int $porPagina, string $buscar = '', ?bool $activo = null): array
    {
        $pagina = max(1, $pagina);
        $porPagina = max(1, $porPagina);

        $condiciones = [];
        $params = [];
        if ($buscar !== '') {
            $condiciones[] = sprintf(
                '(%s OR %s OR %s)',
                $this->qb->ilike('nombre', 'b_nombre'),
                $this->qb->ilike('telefono', 'b_telefono'),
                $this->qb->ilike('email', 'b_email')
            );
            $patron = '%' . $buscar . '%';
            $params['b_nombre'] = $patron;
            $params['b_telefono'] = $patron;
            $params['b_email'] = $patron;
        }
        if ($activo !== null) {
            $condiciones[] = sprintf('%s = :activo', $this->db->quoteIdentifier('activo'));
            $params['activo'] = $activo ? 1 : 0;
        }
        $whereSql = $condiciones === [] ? '' : ' WHERE ' . implode(' AND ', $condiciones);

        $tabla = $this->db->quoteIdentifier($this->table);
        $orden = sprintf(' ORDER BY %s ASC', $this->db->quoteIdentifier('nombre'));

        $rows = $this->db->query(
            sprintf('SELECT * FROM %s%s%s', $tabla, $whereSql, $orden)
                . $this->qb->limitClause($porPagina, ($pagina - 1) * $porPagina),
            $params
        );
        $total = (int) $this->db->scalar(sprintf('SELECT COUNT(*) FROM %s%s', $tabla, $whereSql), $params);

        return ['rows' => $rows, 'total' => $total, 'pagina' => $pagina, 'por_pagina' => $porPagina];
    }

    // ------------------------------------------------------------------
    // Historial (historial_clientes)
    // ------------------------------------------------------------------

    /**
     * Inserta un evento de historial del cliente.
     *
     * @param array<string, mixed> $data
     */
    public function insertarHistorial(array $data): string
    {
        [$sql, $params] = $this->qb->insert('historial_clientes', $data);
        $this->db->execute($sql, $params);
        return (string) $data['id'];
    }

    /**
     * Eventos del historial de un cliente, mas recientes primero.
     *
     * @return array<int, array<string, mixed>>
     */
    public function historial(string $clienteId, int $limite = 100): array
    {
        [$sql, $params] = $this->qb->select(
            'historial_clientes',
            ['*'],
            ['cliente_id' => $clienteId],
            ['fecha_evento' => 'DESC'],
            $limite
        );
        return $this->db->query($sql, $params);
    }

    /**
     * Evento COMPRA de una venta especifica. TRADE-OFF DOCUMENTADO: el
     * esquema de historial_clientes NO tiene columna venta_id, asi que la
     * vinculo vive en la descripcion del evento ('... (venta {id})') y se
     * busca por LIKE. Los ids de venta son hexadecimales de 24 caracteres sin
     * los comodines de LIKE, por lo que el patron es seguro.
     *
     * @return array<string, mixed>|null
     */
    public function compraPorVenta(string $ventaId): ?array
    {
        [$sql, $params] = $this->qb->select(
            'historial_clientes',
            ['*'],
            ['tipo_evento' => 'COMPRA', 'descripcion LIKE' => '%venta ' . $ventaId . '%'],
            ['fecha_evento' => 'ASC'],
            1
        );
        return $this->db->query($sql, $params)[0] ?? null;
    }

    /**
     * Totales del historial de un cliente (puntos ganados/gastados y eventos).
     *
     * @return array{eventos: int, puntos_ganados: int, puntos_gastados: int}
     */
    public function resumenHistorial(string $clienteId): array
    {
        $fila = $this->db->queryOne(
            sprintf(
                'SELECT COUNT(*) AS eventos, COALESCE(SUM(%s), 0) AS puntos_ganados,'
                . ' COALESCE(SUM(%s), 0) AS puntos_gastados FROM %s WHERE %s = :cliente_id',
                $this->db->quoteIdentifier('puntos_ganados'),
                $this->db->quoteIdentifier('puntos_gastados'),
                $this->db->quoteIdentifier('historial_clientes'),
                $this->db->quoteIdentifier('cliente_id')
            ),
            ['cliente_id' => $clienteId]
        ) ?? [];

        return [
            'eventos' => (int) ($fila['eventos'] ?? 0),
            'puntos_ganados' => (int) ($fila['puntos_ganados'] ?? 0),
            'puntos_gastados' => (int) ($fila['puntos_gastados'] ?? 0),
        ];
    }

    // ------------------------------------------------------------------
    // Programa de lealtad y recompensas
    // ------------------------------------------------------------------

    /**
     * Primer programa de lealtad activo (politica del negocio: un solo
     * programa activo a la vez) o null.
     *
     * @return array<string, mixed>|null
     */
    public function programaActivo(): ?array
    {
        [$sql, $params] = $this->qb->select(
            'programas_lealtad',
            ['*'],
            ['activo' => 1],
            ['creado_en' => 'ASC'],
            1
        );
        return $this->db->query($sql, $params)[0] ?? null;
    }

    /** @return array<string, mixed>|null */
    public function encontrarRecompensa(string $recompensaId): ?array
    {
        [$sql, $params] = $this->qb->select('recompensas', ['*'], ['id' => $recompensaId], null, 1);
        return $this->db->query($sql, $params)[0] ?? null;
    }

    /**
     * Recompensas activas de un programa (ordenadas por puntos requeridos).
     *
     * @return array<int, array<string, mixed>>
     */
    public function recompensasDePrograma(string $programaId): array
    {
        [$sql, $params] = $this->qb->select(
            'recompensas',
            ['*'],
            ['programa_id' => $programaId, 'activo' => 1],
            ['puntos_requeridos' => 'ASC']
        );
        return $this->db->query($sql, $params);
    }

    /**
     * Registra la redencion de una recompensa.
     *
     * @param array<string, mixed> $data
     */
    public function insertarRedencion(array $data): string
    {
        [$sql, $params] = $this->qb->insert('recompensas_redimidas', $data);
        $this->db->execute($sql, $params);
        return (string) $data['id'];
    }

    // ------------------------------------------------------------------
    // Helpers de siembra/auditoria usados por el servicio y las pruebas
    // ------------------------------------------------------------------

    /**
     * Agrega un evento de historial con los valores por defecto del modulo.
     *
     * @param array<string, mixed> $evento cliente_id, tipo_evento, descripcion, puntos_ganados?, puntos_gastados?
     */
    public function registrarEvento(string $clienteId, string $tipoEvento, string $descripcion, int $puntosGanados = 0, int $puntosGastados = 0): string
    {
        return $this->insertarHistorial([
            'id' => new_id(),
            'cliente_id' => $clienteId,
            'tipo_evento' => $tipoEvento,
            'descripcion' => $descripcion,
            'puntos_ganados' => $puntosGanados,
            'puntos_gastados' => $puntosGastados,
            'fecha_evento' => now_utc(),
        ]);
    }
}
