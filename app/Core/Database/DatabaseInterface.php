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

use Closure;

/**
 * Contrato del DBAL agnóstico a base de datos.
 *
 * Implementaciones incluidas: DatabaseMySQL, DatabasePostgreSQL (producción)
 * y DatabaseSQLite (pruebas de integración sin servidor). Todas usan PDO con
 * sentencias preparadas exclusivamente (protección contra inyección SQL).
 */
interface DatabaseInterface
{
    public function connect(): void;

    public function isConnected(): bool;

    /**
     * Ejecuta un SELECT y devuelve TODAS las filas (array asociativo por fila).
     * Parámetros con nombre: ['email' => $valor] y :email en el SQL.
     *
     * @param array<string, mixed> $params
     * @return array<int, array<string, mixed>>
     */
    public function query(string $sql, array $params = []): array;

    /**
     * Ejecuta un SELECT y devuelve la primera fila o null.
     *
     * @param array<string, mixed> $params
     * @return array<string, mixed>|null
     */
    public function queryOne(string $sql, array $params = []): ?array;

    /**
     * Ejecuta un SELECT de una sola columna y devuelve el primer valor escalar.
     *
     * @param array<string, mixed> $params
     */
    public function scalar(string $sql, array $params = []): mixed;

    /**
     * Ejecuta INSERT/UPDATE/DELETE y devuelve el número de filas afectadas.
     *
     * @param array<string, mixed> $params
     */
    public function execute(string $sql, array $params = []): int;

    /** Devuelve el ID del último INSERT (requiere secuencia/valor insertado). */
    public function lastInsertId(): string;

    public function beginTransaction(): void;

    public function commit(): void;

    public function rollBack(): void;

    public function inTransaction(): bool;

    /**
     * Ejecuta $fn dentro de una transacción con commit/rollback automático.
     * Si ya hay una transacción activa (llamada anidada), reutiliza la externa
     * y NO hace commit propio (savepoint semántico: el rollback lo decide la
     * transacción más externa). Las reglas de negocio multi-tabla SIEMPRE usan
     * este método.
     */
    public function transactional(Closure $fn): mixed;

    /** Nombre del driver: 'mysql' | 'pgsql' | 'sqlite'. */
    public function driver(): string;

    /** Identificador citado de forma segura para el driver. */
    public function quoteIdentifier(string $name): string;

    /** Cierra la conexión PDO subyacente. */
    public function disconnect(): void;
}
