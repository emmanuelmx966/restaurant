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

namespace Cig\Core\Database;

use Cig\Core\NotFoundException;
use function Cig\Core\new_id;
use function Cig\Core\now_utc;

/*
 * Las excepciones de dominio viven en un archivo multi-clase
 * (app/Core/Exceptions.php) que el autoloader PSR-4 no puede resolver por
 * su cuenta. Este require_once garantiza que el contrato "findOrFail lanza
 * NotFoundException" se cumpla aunque el bootstrap aún no lo haya cargado;
 * cuando el cargador lo incluya formalmente, el require_once es no-op.
 */
require_once dirname(__DIR__) . '/Exceptions.php';

/**
 * Repositorio base de TODOS los módulos (tabla única, clave 'id' VARCHAR(24)
 * generada por la aplicación). Los <M>Repository heredan de aquí y añaden
 * sus consultas de dominio; también se instancia directo en pruebas con
 * tablas de prueba.
 *
 * Convenciones que asume de la tabla:
 * - clave primaria 'id' (Cig\Core\new_id()).
 * - columnas creado_en / actualizado_en TIMESTAMP cuando $conTimestamps
 *   es true (todas las tablas del esquema); un módulo cuya tabla no las
 *   tenga las desactiva redeclarando la propiedad en false.
 */
class BaseRepository
{
    /** Marca las tablas con creado_en/actualizado_en gestionadas aquí. */
    protected bool $conTimestamps = true;

    public function __construct(
        protected readonly DatabaseInterface $db,
        protected readonly QueryBuilder $qb,
        protected readonly string $table
    ) {
    }

    /** Busca por clave primaria. @return array<string, mixed>|null */
    public function find(string $id): ?array
    {
        return $this->findOneBy(['id' => $id]);
    }

    /** Busca por clave primaria o lanza NotFoundException (404 del modulo). */
    public function findOrFail(string $id): array
    {
        $fila = $this->find($id);
        if ($fila === null) {
            throw new NotFoundException(sprintf(
                'No existe el registro "%s" en la tabla "%s".',
                $id,
                $this->table
            ));
        }
        return $fila;
    }

    /**
     * Busqueda por condiciones (sintaxis where de QueryBuilder).
     *
     * @param array<string, mixed> $where
     * @param array<string, string>|null $orderBy
     * @return array<int, array<string, mixed>>
     */
    public function findBy(array $where = [], ?array $orderBy = null, ?int $limit = null, ?int $offset = null): array
    {
        [$sql, $params] = $this->qb->select($this->table, ['*'], $where, $orderBy, $limit, $offset);
        return $this->db->query($sql, $params);
    }

    /** Primera fila que cumpla las condiciones o null.
     * @param array<string, mixed> $where */
    public function findOneBy(array $where): ?array
    {
        [$sql, $params] = $this->qb->select($this->table, ['*'], $where, null, 1);
        return $this->db->query($sql, $params)[0] ?? null;
    }

    /** Todas las filas de la tabla. @return array<int, array<string, mixed>> */
    public function all(): array
    {
        return $this->findBy();
    }

    /**
     * Inserta una fila y devuelve el id generado.
     *
     * - id: si el llamador no lo trae, se genera con Cig\Core\new_id().
     * - creado_en = now(): se materializa con el reloj UTC de la APLICACIÓN
     *   (helpers now_utc) en lugar del CURRENT_TIMESTAMP del motor, para que
     *   los tres drivers compartan la MISMA semántica de instante (el
     *   CURRENT_TIMESTAMP del motor depende de su zona local de
     *   configuración). Es la implementación portable de "creado_en = now()".
     *
     * @param array<string, mixed> $data
     */
    public function insert(array $data): string
    {
        if (!array_key_exists('id', $data) || $data['id'] === null || $data['id'] === '') {
            // Union con precedencia izquierda: el id queda como PRIMERA
            // columna y el orden de columnas del INSERT es determinista.
            $data = ['id' => new_id()] + $data;
        }
        if ($this->conTimestamps && !array_key_exists('creado_en', $data)) {
            $data['creado_en'] = now_utc();
        }

        [$sql, $params] = $this->qb->insert($this->table, $data);
        $this->db->execute($sql, $params);

        return (string) $data['id'];
    }

    /**
     * Actualiza por clave primaria. Agrega actualizado_en = now() (mismo
     * reloj UTC portable de insert()) solo si la tabla usa timestamps y el
     * llamador no lo trae.
     *
     * @param array<string, mixed> $data
     */
    public function update(string $id, array $data): void
    {
        $this->aplicarActualizadoEn($data);
        [$sql, $params] = $this->qb->update($this->table, $data, ['id' => $id]);
        $this->db->execute($sql, $params);
    }

    /**
     * Actualización por condiciones; devuelve las filas afectadas.
     *
     * Exige al menos una condición (guarda de QueryBuilder::update): una
     * actualizacion masiva sin WHERE se escribe como SQL explícito auditable.
     * Tambien estampa actualizado_en salvo que el llamador lo traiga.
     *
     * @param array<string, mixed> $where
     * @param array<string, mixed> $data
     */
    public function updateWhere(array $where, array $data): int
    {
        $this->aplicarActualizadoEn($data);
        [$sql, $params] = $this->qb->update($this->table, $data, $where);
        return $this->db->execute($sql, $params);
    }

    /**
     * Borrado FISICO por clave primaria. El soft-delete no vive aquí: los
     * servicios lo aplican filtrando activo = true en sus consultas y
     * desactivando la fila con update().
     */
    public function delete(string $id): void
    {
        [$sql, $params] = $this->qb->delete($this->table, ['id' => $id]);
        $this->db->execute($sql, $params);
    }

    /** Total de filas que cumplen las condiciones. @param array<string, mixed> $where */
    public function count(array $where = []): int
    {
        [$sql, $params] = $this->qb->count($this->table, $where);
        return (int) $this->db->scalar($sql, $params);
    }

    /** ¿Existe al menos una fila con esas condiciones? @param array<string, mixed> $where */
    public function exists(array $where): bool
    {
        return $this->count($where) > 0;
    }

    /**
     * Paginacion con el contrato de listas de la API (DEVELOPMENT.md
     * seccion 5): {'data', 'total', 'pagina', 'por_pagina'}. pagina se
     * ajusta a >= 1; el offset es aritmetica de paginación, no de montos.
     *
     * @param array<string, mixed> $where
     * @param array<string, string>|null $orderBy
     * @return array{rows: array<int, array<string, mixed>>, total: int, pagina: int, por_pagina: int}
     */
    public function paginate(int $pagina, int $porPagina, array $where = [], ?array $orderBy = null): array
    {
        $pagina = max(1, $pagina);
        $porPagina = max(1, $porPagina);
        $offset = ($pagina - 1) * $porPagina;

        return [
            'rows' => $this->findBy($where, $orderBy, $porPagina, $offset),
            'total' => $this->count($where),
            'pagina' => $pagina,
            'por_pagina' => $porPagina,
        ];
    }

    /**
     * Siguiente folio de negocio (numero_venta, numero_pedido, numero_orden,
     * numero_reserva): candado asesor + COALESCE(MAX(col), 0) + 1.
     *
     * DEBE llamarse DENTRO de la transacción del servicio llamador (no abre
     * la suya): es la condición para que el candado pgsql se retenga hasta
     * el commit y para que el MAX vea los folios de la propia transacción.
     *
     * La suma +1 ocurre en el motor sobre un entero de folio; no es cálculo
     * monetario, por lo que no rige la regla de BCMath.
     */
    public function nextFolio(string $columna, int $lockKey): int
    {
        $this->qb->advisoryLock($lockKey);

        $sql = sprintf(
            'SELECT COALESCE(MAX(%s), 0) + 1 AS siguiente FROM %s',
            $this->db->quoteIdentifier($columna),
            $this->db->quoteIdentifier($this->table)
        );

        return (int) $this->db->scalar($sql);
    }

    /**
     * Estampa actualizado_en si la tabla usa timestamps y no viene en $data.
     *
     * @param array<string, mixed> $data
     */
    private function aplicarActualizadoEn(array &$data): void
    {
        if ($this->conTimestamps && !array_key_exists('actualizado_en', $data)) {
            $data['actualizado_en'] = now_utc();
        }
    }
}
