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

namespace Cig\Modules\Compras;

use Cig\Core\Database\BaseRepository;
use Cig\Core\Database\DatabaseInterface;
use Cig\Core\Database\QueryBuilder;
use Cig\Core\Money;
use Cig\Core\NotFoundException;

/**
 * Repositorio del modulo Compras. Tabla principal: ordenes_compra; tambien
 * administra items_orden_compra, recepciones_mercancia y cuentas_por_pagar
 * (las cuatro tablas de la migracion 010_compras.sql, todas del modulo).
 *
 * Los montos NUNCA se agregan con SUM() del motor: los subtotales viajan como
 * strings de Money y las sumas se hacen en PHP con BCMath (Cig\Core\Money),
 * que es la regla del sistema para calculo monetario exacto.
 */
final class ComprasRepository extends BaseRepository
{
    public function __construct(DatabaseInterface $db, QueryBuilder $qb)
    {
        parent::__construct($db, $qb, 'ordenes_compra');
    }

    // ------------------------------------------------------------------
    // Items de orden (items_orden_compra, sin timestamps propios)
    // ------------------------------------------------------------------

    /**
     * Items de una orden.
     *
     * @return array<int, array<string, mixed>>
     */
    public function itemsDeOrden(string $ordenId): array
    {
        [$sql, $params] = $this->qb->select(
            'items_orden_compra',
            ['*'],
            ['orden_id' => $ordenId],
            ['cantidad_ordenada' => 'ASC']
        );
        return $this->db->query($sql, $params);
    }

    /** @return array<string, mixed>|null */
    public function encontrarItem(string $itemOrdenId): ?array
    {
        [$sql, $params] = $this->qb->select('items_orden_compra', ['*'], ['id' => $itemOrdenId], null, 1);
        return $this->db->query($sql, $params)[0] ?? null;
    }

    /**
     * Inserta un item de orden (subtotal ya calculado con Money por el
     * servicio; el repositorio no hace aritmetica de montos).
     *
     * @param array<string, mixed> $data
     */
    public function insertarItem(array $data): string
    {
        [$sql, $params] = $this->qb->insert('items_orden_compra', $data);
        $this->db->execute($sql, $params);
        return (string) $data['id'];
    }

    /**
     * Suma la cantidad recibida de un item (UPDATE ... cantidad_recibida =
     * cantidad_recibida + :n). La suma es de UNIDADES enteras, no de montos:
     * se realiza en el motor como incremento atomico.
     */
    public function incrementarRecibido(string $itemOrdenId, int $cantidad): void
    {
        $this->db->execute(
            sprintf(
                'UPDATE %s SET %s = %s + :incremento WHERE %s = :item_id',
                $this->db->quoteIdentifier('items_orden_compra'),
                $this->db->quoteIdentifier('cantidad_recibida'),
                $this->db->quoteIdentifier('cantidad_recibida'),
                $this->db->quoteIdentifier('id')
            ),
            ['incremento' => $cantidad, 'item_id' => $itemOrdenId]
        );
    }

    /**
     * Total de una orden: suma de subtotales de items con Money (exacta).
     * Se usa la escala completa de cada string y Money redondea a 2 decimales
     * por operacion, como en el resto del sistema.
     */
    public function totalDeOrden(string $ordenId): Money
    {
        $total = Money::zero();
        foreach ($this->itemsDeOrden($ordenId) as $item) {
            $total = $total->add(Money::fromString((string) $item['subtotal']));
        }
        return $total;
    }

    // ------------------------------------------------------------------
    // Recepciones de mercancia (recepciones_mercancia)
    // ------------------------------------------------------------------

    /**
     * Registra una recepcion. $items es el detalle en JSON de esta recepcion
     * (item_orden_id + cantidad recibida por item).
     *
     * @param array<string, mixed> $data
     */
    public function insertarRecepcion(array $data): string
    {
        [$sql, $params] = $this->qb->insert('recepciones_mercancia', $data);
        $this->db->execute($sql, $params);
        return (string) $data['id'];
    }

    /**
     * Recepciones de una orden (auditoria de entradas de mercancia).
     *
     * @return array<int, array<string, mixed>>
     */
    public function recepcionesDeOrden(string $ordenId): array
    {
        [$sql, $params] = $this->qb->select(
            'recepciones_mercancia',
            ['*'],
            ['orden_id' => $ordenId],
            ['fecha' => 'ASC']
        );
        return $this->db->query($sql, $params);
    }

    // ------------------------------------------------------------------
    // Cuentas por pagar (cuentas_por_pagar)
    // ------------------------------------------------------------------

    /** @return array<string, mixed>|null */
    public function encontrarCuenta(string $cuentaId): ?array
    {
        [$sql, $params] = $this->qb->select('cuentas_por_pagar', ['*'], ['id' => $cuentaId], null, 1);
        return $this->db->query($sql, $params)[0] ?? null;
    }

    /** @return array<string, mixed> */
    public function findCuentaOrFail(string $cuentaId): array
    {
        $cuenta = $this->encontrarCuenta($cuentaId);
        if ($cuenta === null) {
            throw new NotFoundException('La cuenta por pagar indicada no existe.');
        }
        return $cuenta;
    }

    /** Cuenta por pagar asociada a una orden (una sola por orden) o null. @return array<string, mixed>|null */
    public function cuentaPorOrden(string $ordenId): ?array
    {
        [$sql, $params] = $this->qb->select('cuentas_por_pagar', ['*'], ['orden_compra_id' => $ordenId], null, 1);
        return $this->db->query($sql, $params)[0] ?? null;
    }

    /**
     * @param array<string, mixed> $data
     */
    public function insertarCuenta(array $data): string
    {
        [$sql, $params] = $this->qb->insert('cuentas_por_pagar', $data);
        $this->db->execute($sql, $params);
        return (string) $data['id'];
    }

    /**
     * @param array<string, mixed> $data
     */
    public function actualizarCuenta(string $cuentaId, array $data): void
    {
        [$sql, $params] = $this->qb->update('cuentas_por_pagar', $data, ['id' => $cuentaId]);
        $this->db->execute($sql, $params);
    }

    /**
     * Listado paginado de cuentas por pagar.
     *
     * Filtros: estado (exacto), proveedor_id (exacto) y vencidas (bool):
     * una cuenta esta vencida cuando fecha_vencimiento < $corte Y su estado
     * es distinto de PAGADA. $corte lo aporta el servicio con el reloj de la
     * aplicacion (now_utc), no el reloj del motor.
     *
     * @param array{estado?: string, proveedor_id?: string, vencidas?: bool} $filtros
     * @return array{rows: array<int, array<string, mixed>>, total: int, pagina: int, por_pagina: int}
     */
    public function cuentasFiltradas(array $filtros, int $pagina, int $porPagina, string $corte): array
    {
        $pagina = max(1, $pagina);
        $porPagina = max(1, $porPagina);

        $condiciones = [];
        $params = [];
        if (!empty($filtros['estado'])) {
            $condiciones[] = sprintf('%s = :estado', $this->db->quoteIdentifier('estado'));
            $params['estado'] = (string) $filtros['estado'];
        }
        if (!empty($filtros['proveedor_id'])) {
            $condiciones[] = sprintf('%s = :proveedor_id', $this->db->quoteIdentifier('proveedor_id'));
            $params['proveedor_id'] = (string) $filtros['proveedor_id'];
        }
        if (!empty($filtros['vencidas'])) {
            $condiciones[] = sprintf(
                '%s < :corte AND %s != :no_pagada',
                $this->db->quoteIdentifier('fecha_vencimiento'),
                $this->db->quoteIdentifier('estado')
            );
            $params['corte'] = $corte;
            $params['no_pagada'] = 'PAGADA';
        }
        $whereSql = $condiciones === [] ? '' : ' WHERE ' . implode(' AND ', $condiciones);

        $tabla = $this->db->quoteIdentifier('cuentas_por_pagar');
        $orden = sprintf(' ORDER BY %s ASC', $this->db->quoteIdentifier('fecha_vencimiento'));

        $rows = $this->db->query(
            sprintf('SELECT * FROM %s%s%s', $tabla, $whereSql, $orden)
                . $this->qb->limitClause($porPagina, ($pagina - 1) * $porPagina),
            $params
        );
        $total = (int) $this->db->scalar(sprintf('SELECT COUNT(*) FROM %s%s', $tabla, $whereSql), $params);

        return ['rows' => $rows, 'total' => $total, 'pagina' => $pagina, 'por_pagina' => $porPagina];
    }

    /**
     * Cuentas por pagar de un proveedor (todas, con estado) para el detalle
     * del modulo Proveedores.
     *
     * @return array<int, array<string, mixed>>
     */
    public function cuentasPorProveedor(string $proveedorId): array
    {
        [$sql, $params] = $this->qb->select(
            'cuentas_por_pagar',
            ['*'],
            ['proveedor_id' => $proveedorId],
            ['fecha_vencimiento' => 'ASC']
        );
        return $this->db->query($sql, $params);
    }

    // ------------------------------------------------------------------
    // Ordenes de compra: listados
    // ------------------------------------------------------------------

    /**
     * Listado paginado de ordenes con filtro opcional de estado.
     *
     * @return array{rows: array<int, array<string, mixed>>, total: int, pagina: int, por_pagina: int}
     */
    public function ordenesFiltradas(?string $estado, int $pagina, int $porPagina): array
    {
        $where = $estado !== null && $estado !== '' ? ['estado' => $estado] : [];
        return $this->paginate($pagina, $porPagina, $where, ['numero_orden' => 'DESC']);
    }

    /**
     * Resumen de ordenes de un proveedor: numero, estado, fecha emision y
     * monto total (suma Money de subtotales de items). El calculo del monto
     * se hace en dos consultas y se agrega en PHP con Money.
     *
     * @return array<int, array<string, mixed>> Cada fila: id, numero_orden, estado, fecha_emision, monto_total (Money-string).
     */
    public function resumenOrdenesPorProveedor(string $proveedorId): array
    {
        $ordenes = $this->findBy(['proveedor_id' => $proveedorId], ['numero_orden' => 'DESC']);
        if ($ordenes === []) {
            return [];
        }

        $ids = array_map(static fn (array $o): string => (string) $o['id'], $ordenes);
        [$sql, $params] = $this->qb->select('items_orden_compra', ['orden_id', 'subtotal'], ['orden_id IN' => $ids]);
        $porOrden = [];
        foreach ($this->db->query($sql, $params) as $item) {
            $porOrden[(string) $item['orden_id']][] = (string) $item['subtotal'];
        }

        $resumen = [];
        foreach ($ordenes as $orden) {
            $total = Money::zero();
            foreach ($porOrden[(string) $orden['id']] ?? [] as $subtotal) {
                $total = $total->add(Money::fromString($subtotal));
            }
            $resumen[] = [
                'id' => $orden['id'],
                'numero_orden' => (int) $orden['numero_orden'],
                'estado' => (string) $orden['estado'],
                'fecha_emision' => $orden['fecha_emision'],
                'monto_total' => $total->amount(),
            ];
        }
        return $resumen;
    }
}
