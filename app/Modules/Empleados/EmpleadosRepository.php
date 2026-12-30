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

namespace Cig\Modules\Empleados;

use Cig\Core\ConflictException;
use Cig\Core\Database\BaseRepository;
use Cig\Core\Database\DatabaseInterface;
use Cig\Core\Database\QueryBuilder;
use Cig\Core\NotFoundException;
use Cig\Core\ValidationException;
use PDOException;
use function Cig\Core\new_id;
use function Cig\Core\now_utc;

/**
 * Repositorio del módulo Empleados: dueño de las tablas empleados, puestos
 * y departamentos (migracion 001_identidad.sql).
 *
 * Los listados resuelven los nombres de puesto/departamento con una segunda
 * consulta IN (en lugar de JOIN) para que las condiciones de busqueda usen
 * SOLO columnas de empleados: asi el ilike() de QueryBuilder cita columnas
 * sin alias de tabla y el SQL sigue siendo agnóstico al driver.
 */
final class EmpleadosRepository extends BaseRepository
{
    /** Candado asesor de la secuencia codigo_empleado (protocolo de folios). */
    public const LOCK_CODIGO_EMPLEADO = 910001;

    /** Estados validos de empleado (espejo del CHECK chk_empleados_estado). */
    public const ESTADOS = ['ACTIVO', 'INACTIVO', 'BAJA'];

    public function __construct(DatabaseInterface $db, QueryBuilder $qb)
    {
        parent::__construct($db, $qb, 'empleados');
    }

    /**
     * Empleado con los nombres de puesto y departamento resueltos.
     *
     * @return array<string, mixed>|null
     */
    public function findConNombres(string $id): ?array
    {
        $fila = $this->find($id);
        if ($fila === null) {
            return null;
        }
        return $this->completarNombres([$fila])[0] ?? null;
    }

    /** Busca por id o lanza NotFoundException (404 del módulo). @return array<string, mixed> */
    public function findOrFailConNombres(string $id): array
    {
        $fila = $this->findConNombres($id);
        if ($fila === null) {
            throw new NotFoundException('El empleado indicado no existe.');
        }
        return $fila;
    }

    /**
     * Empleado ACTIVO por id (contrato público usado por el módulo Usuarios
     * para la regla de asociación obligatoria Usuario-Empleado) o null.
     *
     * @return array<string, mixed>|null
     */
    public function findActivo(string $id): ?array
    {
        return $this->findOneBy(['id' => $id, 'estado' => 'ACTIVO']);
    }

    /**
     * Listado paginado con filtros. Filtros admitidos:
     * buscar (nombre/codigo/apellido ilike), estado, departamento_id, puesto_id.
     *
     * @param array<string, mixed> $filtros
     * @return array{data: array<int, array<string, mixed>>, total: int, pagina: int, por_pagina: int}
     */
    public function buscar(array $filtros, int $pagina = 1, int $porPagina = 20): array
    {
        $condiciones = [];
        $params = [];

        $buscar = trim((string) ($filtros['buscar'] ?? ''));
        if ($buscar !== '') {
            $condiciones[] = '('
                . $this->qb->ilike('nombre', 'f_buscar') . ' OR '
                . $this->qb->ilike('apellido_paterno', 'f_buscar') . ' OR '
                . $this->qb->ilike('codigo_empleado', 'f_buscar')
                . ')';
            $params['f_buscar'] = '%' . $buscar . '%';
        }
        foreach (['estado', 'departamento_id', 'puesto_id'] as $columna) {
            $valor = trim((string) ($filtros[$columna] ?? ''));
            if ($valor !== '') {
                $condiciones[] = $this->db->quoteIdentifier($columna) . ' = :f_' . $columna;
                $params['f_' . $columna] = $valor;
            }
        }

        $where = $condiciones === [] ? '' : ' WHERE ' . implode(' AND ', $condiciones);
        $tabla = $this->db->quoteIdentifier('empleados');

        $pagina = max(1, $pagina);
        $porPagina = max(1, $porPagina);
        $offset = ($pagina - 1) * $porPagina; // aritmetica de paginacion, no de montos.

        $filas = $this->db->query(
            'SELECT * FROM ' . $tabla . $where
            . ' ORDER BY ' . $this->db->quoteIdentifier('codigo_empleado') . ' ASC'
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
     * Actualiza el estado (y el motivo de baja cuando aplica) de un empleado.
     *
     * @param string $id         Id del empleado.
     * @param string $estado     ACTIVO | INACTIVO | BAJA.
     * @param string|null $motivoBaja Motivo cuando $estado es BAJA; null limpia.
     */
    public function cambiarEstado(string $id, string $estado, ?string $motivoBaja): void
    {
        $this->update($id, [
            'estado' => $estado,
            'motivo_baja' => $estado === 'BAJA' ? $motivoBaja : null,
        ]);
    }

    /**
     * Siguiente codigo de empleado 'EMP-####'. PROTOCOLO: candado asesor
     * 910001 + COUNT(*) + 1, DENTRO de la transacción del servicio llamador
     * (condición del candado pgsql ligado a transacción). Salvaguarda: si el
     * candidato ya existe (codigos históricos fuera de secuencia), avanza
     * hasta el primer libre. La suma es de folio (entero), no monetaria.
     */
    public function siguienteCodigo(): string
    {
        $this->qb->advisoryLock(self::LOCK_CODIGO_EMPLEADO);

        $siguiente = $this->count() + 1;
        while (true) {
            $codigo = sprintf('EMP-%s', str_pad((string) $siguiente, 4, '0', STR_PAD_LEFT));
            if (!$this->exists(['codigo_empleado' => $codigo])) {
                return $codigo;
            }
            $siguiente++;
        }
    }

    /**
     * Traduce una violación de integridad del INSERT/UPDATE al error de
     * dominio correspondiente: FK de puesto/departamento -> ValidationException
     * amable; unicidad (codigo_empleado) -> ConflictException.
     */
    public static function traducirErrorIntegridad(PDOException $e): ConflictException|ValidationException
    {
        $info = $e->errorInfo ?? [];
        $codigoDriver = (int) ($info[1] ?? 0);
        $mensaje = $e->getMessage();

        // FK: pgsql 23503, mysql 1452, sqlite "FOREIGN KEY constraint failed".
        if ($codigoDriver === 23503 || $codigoDriver === 1452 || str_contains($mensaje, 'FOREIGN KEY')) {
            return new ValidationException(
                'El puesto o departamento indicado no existe.',
                ['puesto_id' => ['Verifique el puesto y el departamento indicados.']]
            );
        }
        return new ConflictException('La operación viola una restricción de unicidad; revise los datos.');
    }

    // ==========================================================================
    // Puestos
    // ==========================================================================

    /** @return array<int, array<string, mixed>> Puestos activos con conteo de empleados. */
    public function puestos(): array
    {
        [$sql, $params] = $this->qb->select('puestos', ['*'], ['activo' => 1], ['nombre' => 'ASC']);
        $filas = $this->db->query($sql, $params);
        return $this->completarConteo($filas, 'puestos', 'puesto_id');
    }

    /** @return array<string, mixed>|null */
    public function puestoFind(string $id): ?array
    {
        [$sql, $params] = $this->qb->select('puestos', ['*'], ['id' => $id]);
        return $this->db->queryOne($sql, $params);
    }

    /** @return array<string, mixed> */
    public function puestoFindOrFail(string $id): array
    {
        $fila = $this->puestoFind($id);
        if ($fila === null) {
            throw new NotFoundException('El puesto indicado no existe.');
        }
        return $fila;
    }

    /** @return array<string, mixed>|null Puesto por nombre exacto. */
    public function puestoPorNombre(string $nombre): ?array
    {
        [$sql, $params] = $this->qb->select('puestos', ['*'], ['nombre' => $nombre]);
        return $this->db->queryOne($sql, $params);
    }

    /**
     * Inserta un puesto y devuelve su id. Sin actualizado_en (la tabla no la
     * tiene): por eso no se usa BaseRepository::insert, que estampa creado_en.
     *
     * @param array<string, mixed> $data
     */
    public function puestoInsert(array $data): string
    {
        $data = ['id' => new_id(), 'creado_en' => now_utc()] + $data;
        [$sql, $params] = $this->qb->insert('puestos', $data);
        $this->db->execute($sql, $params);
        return (string) $data['id'];
    }

    /**
     * @param array<string, mixed> $data
     */
    public function puestoUpdate(string $id, array $data): void
    {
        [$sql, $params] = $this->qb->update('puestos', $data, ['id' => $id]);
        $this->db->execute($sql, $params);
    }

    /** Baja lógica del puesto (activo = 0). */
    public function puestoDesactivar(string $id): void
    {
        $this->puestoUpdate($id, ['activo' => 0]);
    }

    /** Empleados vinculados al puesto (cualquier estado). */
    public function countEmpleadosPorPuesto(string $puestoId): int
    {
        return (int) $this->db->scalar(
            'SELECT COUNT(*) FROM ' . $this->db->quoteIdentifier('empleados') . ' WHERE puesto_id = :puesto_id',
            ['puesto_id' => $puestoId]
        );
    }

    // ==========================================================================
    // Departamentos
    // ==========================================================================

    /** @return array<int, array<string, mixed>> Departamentos activos con conteo de empleados. */
    public function departamentos(): array
    {
        [$sql, $params] = $this->qb->select('departamentos', ['*'], ['activo' => 1], ['nombre' => 'ASC']);
        $filas = $this->db->query($sql, $params);
        return $this->completarConteo($filas, 'departamentos', 'departamento_id');
    }

    /** @return array<string, mixed>|null */
    public function departamentoFind(string $id): ?array
    {
        [$sql, $params] = $this->qb->select('departamentos', ['*'], ['id' => $id]);
        return $this->db->queryOne($sql, $params);
    }

    /** @return array<string, mixed> */
    public function departamentoFindOrFail(string $id): array
    {
        $fila = $this->departamentoFind($id);
        if ($fila === null) {
            throw new NotFoundException('El departamento indicado no existe.');
        }
        return $fila;
    }

    /** @return array<string, mixed>|null Departamento por nombre exacto. */
    public function departamentoPorNombre(string $nombre): ?array
    {
        [$sql, $params] = $this->qb->select('departamentos', ['*'], ['nombre' => $nombre]);
        return $this->db->queryOne($sql, $params);
    }

    /**
     * Inserta un departamento y devuelve su id (misma convención de puestos).
     *
     * @param array<string, mixed> $data
     */
    public function departamentoInsert(array $data): string
    {
        $data = ['id' => new_id(), 'creado_en' => now_utc()] + $data;
        [$sql, $params] = $this->qb->insert('departamentos', $data);
        $this->db->execute($sql, $params);
        return (string) $data['id'];
    }

    /**
     * @param array<string, mixed> $data
     */
    public function departamentoUpdate(string $id, array $data): void
    {
        [$sql, $params] = $this->qb->update('departamentos', $data, ['id' => $id]);
        $this->db->execute($sql, $params);
    }

    /** Baja lógica del departamento (activo = 0). */
    public function departamentoDesactivar(string $id): void
    {
        $this->departamentoUpdate($id, ['activo' => 0]);
    }

    /** Empleados vinculados al departamento (cualquier estado). */
    public function countEmpleadosPorDepartamento(string $departamentoId): int
    {
        return (int) $this->db->scalar(
            'SELECT COUNT(*) FROM ' . $this->db->quoteIdentifier('empleados') . ' WHERE departamento_id = :departamento_id',
            ['departamento_id' => $departamentoId]
        );
    }

    // ==========================================================================
    // Privados
    // ==========================================================================

    /**
     * Completa cada fila de empleados con puesto_nombre y departamento_nombre
     * usando consultas IN sobre puestos/departamentos (sin JOIN: mantiene las
     * condiciones de busqueda libres de alias de tabla).
     *
     * @param array<int, array<string, mixed>> $filas
     * @return array<int, array<string, mixed>>
     */
    private function completarNombres(array $filas): array
    {
        $nombresPuestos = $this->nombresPorId('puestos', array_values(array_filter(array_column($filas, 'puesto_id'))));
        $nombresDepartamentos = $this->nombresPorId('departamentos', array_values(array_filter(array_column($filas, 'departamento_id'))));

        foreach ($filas as $i => $fila) {
            $filas[$i]['puesto_nombre'] = $nombresPuestos[(string) ($fila['puesto_id'] ?? '')] ?? null;
            $filas[$i]['departamento_nombre'] = $nombresDepartamentos[(string) ($fila['departamento_id'] ?? '')] ?? null;
        }
        return $filas;
    }

    /**
     * Agrega a cada fila de catálogo el conteo de empleados vinculados.
     *
     * @param array<int, array<string, mixed>> $filas
     * @return array<int, array<string, mixed>>
     */
    private function completarConteo(array $filas, string $tablaCatalogo, string $columnaEmpleado): array
    {
        $conteos = [];
        $filasCompletas = $this->db->query(
            'SELECT ' . $this->db->quoteIdentifier($columnaEmpleado) . ' AS ref, COUNT(*) AS total'
            . ' FROM ' . $this->db->quoteIdentifier('empleados')
            . ' GROUP BY ' . $this->db->quoteIdentifier($columnaEmpleado)
        );
        foreach ($filasCompletas as $fila) {
            $conteos[(string) $fila['ref']] = (int) $fila['total'];
        }
        foreach ($filas as $i => $fila) {
            $filas[$i]['empleados_total'] = $conteos[(string) $fila['id']] ?? 0;
        }
        return $filas;
    }

    /**
     * Mapa id => nombre de las filas de un catálogo dado.
     *
     * @param array<int, string> $ids
     * @return array<string, string>
     */
    private function nombresPorId(string $tabla, array $ids): array
    {
        if ($ids === []) {
            return [];
        }
        [$sql, $params] = $this->qb->select($tabla, ['id', 'nombre'], ['id IN' => array_values(array_unique($ids))]);
        $mapa = [];
        foreach ($this->db->query($sql, $params) as $fila) {
            $mapa[(string) $fila['id']] = (string) $fila['nombre'];
        }
        return $mapa;
    }
}
