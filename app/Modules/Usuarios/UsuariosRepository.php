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

namespace Cig\Modules\Usuarios;

use Cig\Core\Database\BaseRepository;
use Cig\Core\Database\DatabaseInterface;
use Cig\Core\Database\QueryBuilder;
use Cig\Core\NotFoundException;
use function Cig\Core\new_id;
use function Cig\Core\now_utc;

/**
 * Repositorio del módulo Usuarios: dueño de la tabla usuarios
 * (migracion 001_identidad.sql).
 *
 * SEGURIDAD: NUNCA se selecciona password_hash en los listados/detalle; solo
 * findConHash() lo lee, y únicamente lo usa el propio servicio para decidir
 * si debe recalcular el hash en actualizaciones.
 */
final class UsuariosRepository extends BaseRepository
{
    /** Columnas públicas de usuario (SIN password_hash). */
    private const COLUMNAS_SEGURAS = 'id, email, nombre_completo, rol, activo, bloqueado, motivo_bloqueo,'
        . ' ultimo_acceso, empleado_id, tema, creado_en, actualizado_en';

    /** Roles validos (espejo del CHECK chk_usuarios_rol). */
    public const ROLES = ['ADMIN', 'GERENTE', 'CAJERO', 'COCINA', 'INVITADO_AUDITORIA'];

    public function __construct(DatabaseInterface $db, QueryBuilder $qb)
    {
        parent::__construct($db, $qb, 'usuarios');
    }

    /**
     * Usuario por id SIN password_hash, con empleado_nombre resuelto.
     *
     * @return array<string, mixed>|null
     */
    public function findSeguro(string $id): ?array
    {
        $fila = $this->db->queryOne(
            'SELECT ' . self::COLUMNAS_SEGURAS . ' FROM ' . $this->db->quoteIdentifier('usuarios')
            . ' WHERE id = :id',
            ['id' => $id]
        );
        return $fila === null ? null : $this->completarNombres([$fila])[0] ?? null;
    }

    /** Busca por id o lanza NotFoundException (404 del módulo). @return array<string, mixed> */
    public function findSeguroOrFail(string $id): array
    {
        $fila = $this->findSeguro($id);
        if ($fila === null) {
            throw new NotFoundException('El usuario indicado no existe.');
        }
        return $fila;
    }

    /**
     * Usuario por id INCLUYENDO password_hash. Uso interno del servicio.
     *
     * @return array<string, mixed>|null
     */
    public function findConHash(string $id): ?array
    {
        return $this->findOneBy(['id' => $id]);
    }

    /**
     * Listado paginado con filtros: rol, buscar (email/nombre ilike),
     * activo, bloqueado. Nunca expone password_hash.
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
                . $this->qb->ilike('email', 'f_buscar') . ' OR '
                . $this->qb->ilike('nombre_completo', 'f_buscar')
                . ')';
            $params['f_buscar'] = '%' . $buscar . '%';
        }
        foreach (['rol'] as $columna) {
            $valor = trim((string) ($filtros[$columna] ?? ''));
            if ($valor !== '') {
                $condiciones[] = $this->db->quoteIdentifier($columna) . ' = :f_' . $columna;
                $params['f_' . $columna] = $valor;
            }
        }
        foreach (['activo', 'bloqueado'] as $columna) {
            if (array_key_exists($columna, $filtros) && $filtros[$columna] !== null && $filtros[$columna] !== '') {
                $condiciones[] = $this->db->quoteIdentifier($columna) . ' = :f_' . $columna;
                $params['f_' . $columna] = filter_var($filtros[$columna], FILTER_VALIDATE_BOOL) ? 1 : 0;
            }
        }

        $where = $condiciones === [] ? '' : ' WHERE ' . implode(' AND ', $condiciones);
        $tabla = $this->db->quoteIdentifier('usuarios');

        $pagina = max(1, $pagina);
        $porPagina = max(1, $porPagina);
        $offset = ($pagina - 1) * $porPagina; // aritmetica de paginacion, no de montos.

        $filas = $this->db->query(
            'SELECT ' . self::COLUMNAS_SEGURAS . ' FROM ' . $tabla . $where
            . ' ORDER BY ' . $this->db->quoteIdentifier('email') . ' ASC'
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
     * Inserta un usuario y devuelve su id.
     *
     * @param array<string, mixed> $data
     */
    public function insertar(array $data): string
    {
        return $this->insert($data);
    }

    /**
     * Actualiza por id (columnas dadas).
     *
     * @param array<string, mixed> $data
     */
    public function actualizar(string $id, array $data): void
    {
        $this->update($id, $data);
    }

    /** ¿Existe otro usuario con ese correo? (excluye $excluirId). */
    public function existeEmail(string $email, ?string $excluirId = null): bool
    {
        $fila = $this->db->queryOne(
            'SELECT id FROM ' . $this->db->quoteIdentifier('usuarios') . ' WHERE email = :email',
            ['email' => $email]
        );
        return $fila !== null && (string) $fila['id'] !== $excluirId;
    }

    /** ¿Tiene el empleado otro usuario vinculado (excluye $excluirId)? */
    public function existeUsuarioPorEmpleado(string $empleadoId, ?string $excluirId = null): bool
    {
        $fila = $this->db->queryOne(
            'SELECT id FROM ' . $this->db->quoteIdentifier('usuarios') . ' WHERE empleado_id = :empleado_id',
            ['empleado_id' => $empleadoId]
        );
        return $fila !== null && (string) $fila['id'] !== $excluirId;
    }

    /**
     * Contrato público usado por el módulo Empleados: usuarios ACTIVOS
     * asociados a un empleado (regla de la baja de empleado).
     */
    public function countActivosPorEmpleado(string $empleadoId): int
    {
        return (int) $this->db->scalar(
            'SELECT COUNT(*) FROM ' . $this->db->quoteIdentifier('usuarios')
            . ' WHERE empleado_id = :empleado_id AND activo = 1',
            ['empleado_id' => $empleadoId]
        );
    }

    /**
     * Administradores activos, opcionalmente excluyendo un id (regla del
     * último administrador activo).
     */
    public function countAdminsActivos(?string $excluirId = null): int
    {
        $sql = 'SELECT COUNT(*) FROM ' . $this->db->quoteIdentifier('usuarios')
            . ' WHERE rol = :rol AND activo = 1';
        $params = ['rol' => 'ADMIN'];
        if ($excluirId !== null) {
            $sql .= ' AND id != :excluir';
            $params['excluir'] = $excluirId;
        }
        return (int) $this->db->scalar($sql, $params);
    }

    /**
     * Resuelve empleado_nombre de cada fila con una consulta IN sobre
     * empleados (sin JOIN: mantiene las condiciones de busqueda sin alias).
     *
     * @param array<int, array<string, mixed>> $filas
     * @return array<int, array<string, mixed>>
     */
    private function completarNombres(array $filas): array
    {
        $ids = array_values(array_filter(array_column($filas, 'empleado_id')));
        if ($ids === []) {
            foreach ($filas as $i => $fila) {
                $filas[$i]['empleado_nombre'] = null;
            }
            return $filas;
        }

        [$sql, $params] = $this->qb->select(
            'empleados',
            ['id', 'nombre', 'apellido_paterno'],
            ['id IN' => array_values(array_unique($ids))]
        );
        $nombres = [];
        foreach ($this->db->query($sql, $params) as $fila) {
            $nombres[(string) $fila['id']] = trim((string) $fila['nombre'] . ' ' . (string) $fila['apellido_paterno']);
        }
        foreach ($filas as $i => $fila) {
            $filas[$i]['empleado_nombre'] = $nombres[(string) ($fila['empleado_id'] ?? '')] ?? null;
        }
        return $filas;
    }
}
