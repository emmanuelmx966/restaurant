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

namespace Cig\Modules\Proveedores;

use Cig\Core\Database\BaseRepository;
use Cig\Core\Database\DatabaseInterface;
use Cig\Core\Database\QueryBuilder;

/**
 * Repositorio de la tabla proveedores (migracion 010_compras.sql).
 *
 * El CRUD basico lo hereda de BaseRepository (find/findOrFail/insert/update/
 * delete/paginate). Aqui viven solo las consultas de dominio propias del
 * catalogo de proveedores: la busqueda paginada con filtro insensible a
 * mayusculas por razon social y filtro de estado activo.
 */
final class ProveedoresRepository extends BaseRepository
{
    public function __construct(DatabaseInterface $db, QueryBuilder $qb)
    {
        parent::__construct($db, $qb, 'proveedores');
    }

    /**
     * Busqueda paginada de proveedores.
     *
     * $buscar filtra por razon social de forma insensible a mayuscululas via
     * QueryBuilder::ilike (ILIKE nativo en pgsql, UPPER() en mysql/sqlite);
     * $activo restringe a activos/inactivos (el soft-delete del modulo es
     * activo = 0). Devuelve el contrato de listas de la API: rows/total/
     * pagina/por_pagina (el servicio lo traduce a data/total/...).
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
            $condiciones[] = $this->qb->ilike('razon_social', 'buscar');
            $params['buscar'] = '%' . $buscar . '%';
        }
        if ($activo !== null) {
            // Booleano como entero 1/0: portable en mysql/pgsql/sqlite y evita
            // que PDO convierta false a cadena vacia (ver AbstractPdoDatabase).
            $condiciones[] = sprintf('%s = :activo', $this->db->quoteIdentifier('activo'));
            $params['activo'] = $activo ? 1 : 0;
        }
        $whereSql = $condiciones === [] ? '' : ' WHERE ' . implode(' AND ', $condiciones);

        $tabla = $this->db->quoteIdentifier($this->table);
        $orden = sprintf(
            ' ORDER BY %s ASC',
            $this->db->quoteIdentifier('razon_social')
        );

        $filas = $this->db->query(
            sprintf('SELECT * FROM %s%s%s', $tabla, $whereSql, $orden)
                . $this->qb->limitClause($porPagina, ($pagina - 1) * $porPagina),
            $params
        );
        $total = (int) $this->db->scalar(
            sprintf('SELECT COUNT(*) FROM %s%s', $tabla, $whereSql),
            $params
        );

        return [
            'rows' => $filas,
            'total' => $total,
            'pagina' => $pagina,
            'por_pagina' => $porPagina,
        ];
    }

    /**
     * Proveedor por razon social exacta (unicidad de negocio) o null.
     *
     * @return array<string, mixed>|null
     */
    public function porRazonSocial(string $razonSocial): ?array
    {
        return $this->findOneBy(['razon_social' => $razonSocial]);
    }
}
