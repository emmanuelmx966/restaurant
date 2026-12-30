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

namespace Cig\Modules\Pedidos;

use Cig\Core\Database\BaseRepository;
use Cig\Core\Database\DatabaseInterface;
use Cig\Core\Database\QueryBuilder;
use function Cig\Core\new_id;
use function Cig\Core\now_utc;

/**
 * Repositorio de pedidos multicanal (pedidos + items_pedido).
 *
 * porId() resuelve el nombre ACTUAL del producto via JOIN (lectura ajena
 * documentada, igual que VentasRepository::porId: solo presentacion). El
 * pedido NO congelar el nombre del producto porque items_pedido no tiene
 * columna de copia; el precio SI se congela (precio_unitario).
 */
final class PedidosRepository extends BaseRepository
{
    /** Candado asesor del folio numero_pedido (DEVELOPMENT.md seccion 8). */
    public const LOCK_NUMERO_PEDIDO = 910013;

    public function __construct(DatabaseInterface $db, QueryBuilder $qb)
    {
        parent::__construct($db, $qb, 'pedidos');
    }

    /**
     * Siguiente folio de pedido: candado asesor + MAX+1, DENTRO de la
     * transaccion del servicio llamador.
     */
    public function siguienteNumeroPedido(): int
    {
        return $this->nextFolio('numero_pedido', self::LOCK_NUMERO_PEDIDO);
    }

    /** @param array<string, mixed> $datos INSERT INTO pedidos @return string id */
    public function insertarPedido(array $datos): string
    {
        return $this->insert($datos);
    }

    /** @param array<string, mixed> $datos INSERT INTO items_pedido */
    public function insertarItemPedido(array $datos): void
    {
        if (!array_key_exists('id', $datos) || $datos['id'] === null || $datos['id'] === '') {
            $datos = ['id' => new_id()] + $datos;
        }
        [$sql, $params] = $this->qb->insert('items_pedido', $datos);
        $this->db->execute($sql, $params);
    }

    /**
     * Pedido con sus items (nombre ACTUAL de producto por JOIN).
     *
     * @return array<string, mixed>|null
     */
    public function porId(string $id): ?array
    {
        $pedido = $this->find($id);
        if ($pedido === null) {
            return null;
        }
        $pedido['items'] = $this->db->query(
            'SELECT ip.*, p.nombre AS nombre_producto'
            . ' FROM items_pedido ip'
            . ' LEFT JOIN productos p ON p.id = ip.producto_id'
            . ' WHERE ip.pedido_id = :pedido_id',
            ['pedido_id' => $id]
        );
        return $pedido;
    }

    /** Pedido vinculado a una venta (uq_pedidos_venta_id: a lo sumo uno). */
    public function porVentaId(string $ventaId): ?array
    {
        return $this->findOneBy(['venta_id' => $ventaId]);
    }

    /**
     * Listado paginado con filtros: estado, canal, modalidad, buscar
     * (nombre/telefono del cliente, insensible a mayusculas) y retrasados
     * (hora_programada ya vencida y estado no final).
     *
     * @param array<string, mixed> $filtros
     * @return array{rows: array<int, array<string, mixed>>, total: int, pagina: int, por_pagina: int}
     */
    public function listado(array $filtros, int $pagina = 1, int $porPagina = 20): array
    {
        $condiciones = [];
        $params = [];

        $estado = strtoupper(trim((string) ($filtros['estado'] ?? '')));
        if ($estado !== '') {
            $condiciones[] = 'estado = :estado';
            $params['estado'] = $estado;
        }
        $canal = strtoupper(trim((string) ($filtros['canal'] ?? '')));
        if ($canal !== '') {
            $condiciones[] = 'canal = :canal';
            $params['canal'] = $canal;
        }
        $modalidad = strtoupper(trim((string) ($filtros['modalidad'] ?? '')));
        if ($modalidad !== '') {
            $condiciones[] = 'modalidad = :modalidad';
            $params['modalidad'] = $modalidad;
        }
        $buscar = trim((string) ($filtros['buscar'] ?? ''));
        if ($buscar !== '') {
            // ILIKE/UPPER por dialecto via QueryBuilder; el patron en MAYUSCULAS
            // para que la emulacion UPPER(...) de mysql/sqlite coincida.
            $condiciones[] = '(' . $this->qb->ilike('nombre_cliente', 'buscar_nombre')
                . ' OR ' . $this->qb->ilike('telefono_cliente', 'buscar_telefono') . ')';
            $patron = '%' . strtoupper($buscar) . '%';
            $params['buscar_nombre'] = $patron;
            $params['buscar_telefono'] = $patron;
        }
        if (filter_var($filtros['retrasados'] ?? false, FILTER_VALIDATE_BOOL)) {
            $condiciones[] = 'hora_programada IS NOT NULL AND hora_programada < :ahora'
                . ' AND estado NOT IN (:estado_entregado, :estado_cancelado)';
            $params['ahora'] = now_utc();
            $params['estado_entregado'] = 'ENTREGADO';
            $params['estado_cancelado'] = 'CANCELADO';
        }

        $where = $condiciones === [] ? '' : ' WHERE ' . implode(' AND ', $condiciones);
        $pagina = max(1, $pagina);
        $porPagina = max(1, $porPagina);
        $offset = ($pagina - 1) * $porPagina; // aritmetica de paginacion, no de montos

        $tabla = $this->db->quoteIdentifier('pedidos');
        $total = (int) $this->db->scalar('SELECT COUNT(*) FROM ' . $tabla . $where, $params);
        $rows = $this->db->query(
            'SELECT * FROM ' . $tabla . $where . ' ORDER BY creado_en DESC, numero_pedido DESC'
            . $this->qb->limitClause($porPagina, $offset),
            $params
        );

        return ['rows' => $rows, 'total' => $total, 'pagina' => $pagina, 'por_pagina' => $porPagina];
    }
}
