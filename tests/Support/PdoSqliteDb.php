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

namespace Cig\Tests\Support;

use Closure;
use Cig\Core\Database\DatabaseInterface;
use PDO;
use PDOStatement;

/**
 * DatabaseInterface sobre un PDO SQLite preexistente (pruebas de negocio).
 *
 * Permite correr las MIGRACIONES REALES del proyecto con SqlRunner sobre la
 * MISMA conexion que usan los repositorios (FK activas, DECIMAL como texto
 * exacto). Misma semantica que AbstractPdoDatabase: parametros nombrados,
 * filas asociativas, scalar() normaliza false a null y transactional()
 * reutiliza la transaccion externa cuando se anida (el rollback lo decide
 * la transaccion mas externa).
 */
final class PdoSqliteDb implements DatabaseInterface
{
    public function __construct(private readonly PDO $pdo)
    {
    }

    public function connect(): void
    {
    }

    public function isConnected(): bool
    {
        return true;
    }

    /** @param array<string, mixed> $params @return array<int, array<string, mixed>> */
    public function query(string $sql, array $params = []): array
    {
        $statement = $this->pdo->prepare($sql);
        $this->bind($statement, $params);
        $statement->execute();
        $filas = $statement->fetchAll(PDO::FETCH_ASSOC);
        return is_array($filas) ? $filas : [];
    }

    /** @param array<string, mixed> $params @return array<string, mixed>|null */
    public function queryOne(string $sql, array $params = []): ?array
    {
        return $this->query($sql, $params)[0] ?? null;
    }

    /** @param array<string, mixed> $params */
    public function scalar(string $sql, array $params = []): mixed
    {
        $statement = $this->pdo->prepare($sql);
        $this->bind($statement, $params);
        $statement->execute();
        $valor = $statement->fetchColumn();
        return $valor === false ? null : $valor;
    }

    /** @param array<string, mixed> $params */
    public function execute(string $sql, array $params = []): int
    {
        $statement = $this->pdo->prepare($sql);
        $this->bind($statement, $params);
        $statement->execute();
        return $statement->rowCount();
    }

    public function lastInsertId(): string
    {
        return (string) $this->pdo->lastInsertId();
    }

    public function beginTransaction(): void
    {
        $this->pdo->beginTransaction();
    }

    public function commit(): void
    {
        $this->pdo->commit();
    }

    public function rollBack(): void
    {
        $this->pdo->rollBack();
    }

    public function inTransaction(): bool
    {
        return $this->pdo->inTransaction();
    }

    public function transactional(Closure $fn): mixed
    {
        if ($this->inTransaction()) {
            return $fn($this);
        }
        $this->beginTransaction();
        try {
            $resultado = $fn($this);
            $this->commit();
            return $resultado;
        } catch (\Throwable $e) {
            $this->rollBack();
            throw $e;
        }
    }

    public function driver(): string
    {
        return 'sqlite';
    }

    public function quoteIdentifier(string $name): string
    {
        return '"' . str_replace('"', '""', $name) . '"';
    }

    public function disconnect(): void
    {
    }

    /** @param array<string, mixed> $params */
    private function bind(PDOStatement $statement, array $params): void
    {
        foreach ($params as $nombre => $valor) {
            $statement->bindValue(
                ':' . ltrim((string) $nombre, ':'),
                $valor,
                $valor === null ? PDO::PARAM_NULL : PDO::PARAM_STR
            );
        }
    }
}
