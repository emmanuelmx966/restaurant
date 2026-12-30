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
use InvalidArgumentException;
use PDO;
use PDOStatement;
use RuntimeException;
use Throwable;

/**
 * Base común de los tres drivers PDO del sistema: DatabaseMySQL,
 * DatabasePostgreSQL (producción) y DatabaseSQLite (pruebas).
 *
 * Garantías transversales de seguridad y comportamiento:
 * - Conexión LAZY: el PDO se construye en la primera consulta, no al instanciar
 *   (el instalador valida credenciales con una consulta explícita).
 * - Sentencias preparadas REALES (ATTR_EMULATE_PREPARES = false): el SQL llega
 *   al motor sin valores mezclados; la inyección vía valores queda estructuralmente
 *   imposibilitada. Los IDENTIFICADORES nunca van como parámetro: se citan con
 *   quoteIdentifier().
 * - ERRMODE_EXCEPTION: ningún error de base de datos se ignora en silencio.
 * - FETCH_ASSOC: toda fila se devuelve como array columna => valor.
 */
abstract class AbstractPdoDatabase implements DatabaseInterface
{
    /** PDO subyacente; null mientras no se conecte o tras disconnect(). */
    protected ?PDO $pdo = null;

    /**
     * @param array<string, mixed> $config Sección database.* de config (claves
     *                                     por driver: host, port, database,
     *                                     username, password, charset)
     */
    public function __construct(protected readonly array $config)
    {
    }

    /** Construye el PDO concreto del driver. Se invoca una vez por conexión. */
    abstract protected function createPdo(): PDO;

    abstract public function driver(): string;

    public function connect(): void
    {
        if ($this->pdo !== null) {
            return;
        }
        $pdo = $this->createPdo();
        $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        // Preparación real (no emulada): el motor analiza el SQL antes de
        // conocer los valores. Es la barrera anti-inyección del DBAL.
        $pdo->setAttribute(PDO::ATTR_EMULATE_PREPARES, false);
        $pdo->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);
        $this->pdo = $pdo;
    }

    public function isConnected(): bool
    {
        return $this->pdo !== null;
    }

    /** PDO garantizado (conecta por demanda si hace falta). */
    protected function pdo(): PDO
    {
        if ($this->pdo === null) {
            $this->connect();
        }
        return $this->pdo;
    }

    /**
     * Clave obligatoria de la sección database.*; falla rápido con un mensaje
     * accionable si el instalador o el .env dejaron la configuración incompleta.
     */
    protected function configValue(string $key): mixed
    {
        if (!array_key_exists($key, $this->config)) {
            throw new InvalidArgumentException(sprintf(
                'Falta la clave de configuración "database.%s" requerida por el driver "%s".',
                $key,
                $this->driver()
            ));
        }
        return $this->config[$key];
    }

    /**
     * Vincula parámetros nombrados de forma segura.
     *
     * PDO::PARAM_BOOL se usa SOLO en pgsql: PostgreSQL exige el tipo nativo en
     * columnas BOOLEAN (rechaza enteros/cadenas). En mysql/sqlite los valores
     * se vinculan tal cual (PARAM_STR) y la afinidad del motor los resuelve:
     * las columnas BOOLEAN del esquema persisten 1/0, por lo que la aplicación
     * pasa enteros o true (nunca false crudo) en esos drivers.
     *
     * @param array<string, mixed> $params
     */
    protected function bindParams(PDOStatement $statement, array $params): void
    {
        foreach ($params as $name => $value) {
            $type = PDO::PARAM_STR;
            if ($value === null) {
                $type = PDO::PARAM_NULL;
            } elseif (is_bool($value) && $this->driver() === 'pgsql') {
                $type = PDO::PARAM_BOOL;
            }
            $statement->bindValue(':' . ltrim((string) $name, ':'), $value, $type);
        }
    }

    /**
     * Normalización post-fetch SOLO para pgsql: PDO devuelve los BOOLEAN como
     * las cadenas 't'/'f'; el resto del sistema espera true/false nativos de PHP.
     *
     * @param array<int, array<string, mixed>> $rows
     * @return array<int, array<string, mixed>>
     */
    private function normalizeBooleanRows(array $rows): array
    {
        if ($this->driver() !== 'pgsql') {
            return $rows;
        }
        foreach ($rows as $i => $row) {
            foreach ($row as $column => $value) {
                if ($value === 't') {
                    $rows[$i][$column] = true;
                } elseif ($value === 'f') {
                    $rows[$i][$column] = false;
                }
            }
        }
        return $rows;
    }

    /**
     * {@inheritDoc}
     */
    public function query(string $sql, array $params = []): array
    {
        $statement = $this->pdo()->prepare($sql);
        $this->bindParams($statement, $params);
        $statement->execute();
        return $this->normalizeBooleanRows($statement->fetchAll(PDO::FETCH_ASSOC));
    }

    /**
     * {@inheritDoc}
     */
    public function queryOne(string $sql, array $params = []): ?array
    {
        $rows = $this->query($sql, $params);
        return $rows[0] ?? null;
    }

    /**
     * {@inheritDoc}
     *
     * Nota de contrato: si la consulta no devuelve filas, fetchColumn() entrega
     * false y se normaliza a null (los servicios distinguen "sin resultado" de
     * cualquier valor real, incluido false).
     */
    public function scalar(string $sql, array $params = []): mixed
    {
        $statement = $this->pdo()->prepare($sql);
        $this->bindParams($statement, $params);
        $statement->execute();
        $value = $statement->fetchColumn(0);
        if ($value === false) {
            return null;
        }
        if ($this->driver() === 'pgsql' && ($value === 't' || $value === 'f')) {
            // Misma normalización booleana que query(), para la primera columna.
            return $value === 't';
        }
        return $value;
    }

    /**
     * {@inheritDoc}
     *
     * Nota de dialecto: en MySQL rowCount() cuenta filas CAMBIADAS (no
     * coincidentes); PostgreSQL y SQLite cuentan filas afectadas por el WHERE.
     */
    public function execute(string $sql, array $params = []): int
    {
        $statement = $this->pdo()->prepare($sql);
        $this->bindParams($statement, $params);
        $statement->execute();
        return $statement->rowCount();
    }

    /**
     * {@inheritDoc}
     */
    public function lastInsertId(): string
    {
        return (string) $this->pdo()->lastInsertId();
    }

    public function beginTransaction(): void
    {
        if ($this->inTransaction()) {
            throw new RuntimeException(
                'Ya hay una transacción activa (use transactional() para anidar).'
            );
        }
        $this->pdo()->beginTransaction();
    }

    public function commit(): void
    {
        if (!$this->inTransaction()) {
            throw new RuntimeException('commit() sin una transacción activa.');
        }
        $this->pdo()->commit();
    }

    public function rollBack(): void
    {
        if (!$this->inTransaction()) {
            throw new RuntimeException('rollBack() sin una transacción activa.');
        }
        $this->pdo()->rollBack();
    }

    public function inTransaction(): bool
    {
        return $this->pdo !== null && $this->pdo->inTransaction();
    }

    /**
     * {@inheritDoc}
     *
     * Anidamiento: si ya hay transacción activa, $fn corre DENTRO de la externa
     * sin abrir ni comprometer nada propio; si $fn falla solo RELANZA (el
     * rollback lo decide la transacción más externa). Sin transacción previa:
     * begin + commit, o rollback + relanzamiento ante cualquier Throwable.
     *
     * Se pasa $this a $fn para permitir closures con firma fn(DatabaseInterface $db).
     */
    public function transactional(Closure $fn): mixed
    {
        if ($this->inTransaction()) {
            return $fn($this);
        }
        $this->beginTransaction();
        try {
            $result = $fn($this);
            $this->commit();
            return $result;
        } catch (Throwable $e) {
            try {
                $this->rollBack();
            } catch (Throwable) {
                // Un fallo al deshacer no debe ocultar la excepción original.
            }
            throw $e;
        }
    }

    /**
     * {@inheritDoc}
     *
     * mysql cita con comillas invertidas (duplicando la interna); pgsql y
     * sqlite con comillas dobles (estándar SQL, duplicando la interna).
     */
    public function quoteIdentifier(string $name): string
    {
        if ($name === '') {
            throw new InvalidArgumentException('quoteIdentifier() no acepta identificadores vacíos.');
        }
        if ($this->driver() === 'mysql') {
            return '`' . str_replace('`', '``', $name) . '`';
        }
        return '"' . str_replace('"', '""', $name) . '"';
    }

    /**
     * {@inheritDoc}
     *
     * PDO no tiene close(): soltar la referencia es la forma de cerrar. Con
     * ':memory:' la siguiente conexión empieza VACÍA (así se aíslan las pruebas).
     */
    public function disconnect(): void
    {
        $this->pdo = null;
    }
}
