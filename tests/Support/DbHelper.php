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

use Cig\Core\Config;
use Cig\Core\Database\DatabaseInterface;
use Cig\Core\Database\DatabaseSQLite;
use Closure;
use PDO;
use ReflectionClass;
use Throwable;
use function Cig\Core\new_id;
use function Cig\Core\now_utc;

/**
 * Helper de pruebas del subsistema de seguridad: base de datos SQLite en
 * memoria autónoma y configuración real del proyecto.
 *
 * crear() intenta usar Cig\Core\Database\DatabaseSQLite (la crea otro agente
 * en paralelo y puede no existir aún); si no existe o no es utilizable,
 * degrada a la implementación propia SqliteEnMemoria. Las tablas mínimas
 * (usuarios, user_mfa, mfa_config, intentos_login, registro_auditoria)
 * replican las columnas snake_case de las migraciones de DEVELOPMENT.md.
 */
final class DbHelper
{
    /** Clave de cifrado de prueba (64 hex = 32 bytes) para security.app_key. */
    private const CLAVE_PRUEBA = '0123456789abcdef0123456789abcdef0123456789abcdef0123456789abcdef';

    public static function crear(): DatabaseInterface
    {
        $db = self::intentarDatabaseSqlite() ?? new SqliteEnMemoria();
        self::crearTablas($db);
        return $db;
    }

    /**
     * Configuración real de config/*.php con app_key de prueba inyectada.
     * $sobrescribir usa notación de punto, p.ej. ['security.session.timeout_minutes' => 1].
     *
     * @param array<string, mixed> $sobrescribir
     */
    public static function config(array $sobrescribir = []): Config
    {
        $datos = [];
        foreach (glob(dirname(__DIR__, 2) . '/config/*.php') ?: [] as $archivo) {
            $datos[basename($archivo, '.php')] = require $archivo;
        }
        $datos['security'] = array_merge((array) ($datos['security'] ?? []), ['app_key' => self::CLAVE_PRUEBA]);
        foreach ($sobrescribir as $ruta => $valor) {
            $segmentos = explode('.', (string) $ruta);
            $nodo = &$datos;
            $ultimo = count($segmentos) - 1;
            foreach ($segmentos as $i => $segmento) {
                if ($i === $ultimo) {
                    $nodo[$segmento] = $valor;
                    break;
                }
                if (!isset($nodo[$segmento]) || !is_array($nodo[$segmento])) {
                    $nodo[$segmento] = [];
                }
                $nodo = &$nodo[$segmento];
            }
            unset($nodo);
        }
        return Config::fromArray($datos);
    }

    /**
     * Inserta un usuario de prueba (hash real de 'PasswordSegura1' por
     * defecto) y devuelve la fila insertada.
     *
     * @param array<string, mixed> $sobrescribir
     * @return array<string, mixed>
     */
    public static function seedUsuario(DatabaseInterface $db, Config $config, array $sobrescribir = []): array
    {
        $hasher = new \Cig\Security\PasswordHasher($config);
        $fila = array_merge([
            'id' => new_id(),
            'email' => 'admin@cig.test',
            'password_hash' => $hasher->hash('PasswordSegura1'),
            'nombre_completo' => 'Administrador de Prueba',
            'rol' => 'ADMIN',
            'empleado_id' => null,
            'tema' => 'theme-light',
            'activo' => '1',
            'bloqueado' => '0',
        ], $sobrescribir);
        $db->execute(
            'INSERT INTO usuarios (id, email, password_hash, nombre_completo, rol, empleado_id, tema, activo, bloqueado, creado_en)'
            . ' VALUES (:id, :email, :password_hash, :nombre_completo, :rol, :empleado_id, :tema, :activo, :bloqueado, :creado_en)',
            [
                'id' => (string) $fila['id'],
                'email' => (string) $fila['email'],
                'password_hash' => (string) $fila['password_hash'],
                'nombre_completo' => (string) $fila['nombre_completo'],
                'rol' => (string) $fila['rol'],
                'empleado_id' => $fila['empleado_id'],
                'tema' => (string) $fila['tema'],
                'activo' => (string) $fila['activo'],
                'bloqueado' => (string) $fila['bloqueado'],
                'creado_en' => now_utc(),
            ]
        );
        return $fila;
    }

    private static function intentarDatabaseSqlite(): ?DatabaseInterface
    {
        if (!class_exists(DatabaseSQLite::class)) {
            return null;
        }
        try {
            $reflexion = new ReflectionClass(DatabaseSQLite::class);
            $constructor = $reflexion->getConstructor();
            if ($constructor === null || $constructor->getNumberOfRequiredParameters() === 0) {
                $db = $reflexion->newInstance();
            } else {
                // Formas de constructor conocidas: array de configuracion
                // (['database' => ':memory:']) o DSN/ruta en string.
                $db = null;
                foreach ([['database' => ':memory:'], 'sqlite::memory:'] as $argumento) {
                    try {
                        $db = $reflexion->newInstance($argumento);
                        break;
                    } catch (Throwable) {
                        continue;
                    }
                }
                if ($db === null) {
                    return null;
                }
            }
            if (!$db instanceof DatabaseInterface) {
                return null;
            }
            $db->query('SELECT 1 AS ok'); // humo: la conexión debe responder ya.
            return $db;
        } catch (Throwable) {
            return null; // degradar a la implementación propia
        }
    }

    private static function crearTablas(DatabaseInterface $db): void
    {
        $db->execute(
            'CREATE TABLE IF NOT EXISTS usuarios ('
            . ' id VARCHAR(24) PRIMARY KEY,'
            . ' email VARCHAR(255) NOT NULL UNIQUE,'
            . ' password_hash VARCHAR(255) NOT NULL,'
            . ' nombre_completo VARCHAR(150) NOT NULL,'
            . ' rol VARCHAR(30) NOT NULL,'
            . ' empleado_id VARCHAR(24) NULL,'
            . ' tema VARCHAR(30) NULL,'
            . ' activo BOOLEAN NOT NULL DEFAULT 1,'
            . ' bloqueado BOOLEAN NOT NULL DEFAULT 0,'
            . ' ultimo_acceso TIMESTAMP NULL,'
            . ' creado_en TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP)'
        );
        $db->execute(
            'CREATE TABLE IF NOT EXISTS user_mfa ('
            . ' usuario_id VARCHAR(24) PRIMARY KEY,'
            . ' secreto_cifrado VARCHAR(512) NOT NULL,'
            . ' activo BOOLEAN NOT NULL DEFAULT 0,'
            . ' creado_en TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP)'
        );
        $db->execute(
            'CREATE TABLE IF NOT EXISTS mfa_config ('
            . ' rol VARCHAR(30) PRIMARY KEY,'
            . ' requerido BOOLEAN NOT NULL DEFAULT 0,'
            . ' actualizado_en TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP)'
        );
        $db->execute(
            'CREATE TABLE IF NOT EXISTS intentos_login ('
            . ' id VARCHAR(24) PRIMARY KEY,'
            . ' email VARCHAR(255) NOT NULL,'
            . ' ip VARCHAR(45) NOT NULL,'
            . ' exito BOOLEAN NOT NULL DEFAULT 0,'
            . ' intentado_en TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP)'
        );
        $db->execute(
            'CREATE TABLE IF NOT EXISTS registro_auditoria ('
            . ' id VARCHAR(24) PRIMARY KEY,'
            . ' usuario_id VARCHAR(24) NOT NULL,'
            . ' accion VARCHAR(60) NOT NULL,'
            . ' tipo_entidad VARCHAR(60) NOT NULL,'
            . ' entidad_id VARCHAR(64) NOT NULL,'
            . ' estado_anterior TEXT NOT NULL,'
            . ' estado_nuevo TEXT NOT NULL,'
            . ' metadatos TEXT NOT NULL,'
            . ' ip_address VARCHAR(45) NULL,'
            . ' user_agent VARCHAR(255) NULL,'
            . ' fecha_hora TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP)'
        );
    }
}

/**
 * Implementación mínima de DatabaseInterface sobre PDO SQLite en memoria,
 * usada como respaldo cuando DatabaseSQLite aún no existe. Sigue el mismo
 * contrato (parámetros nombrados, filas asociativas).
 */
final class SqliteEnMemoria implements DatabaseInterface
{
    private PDO $pdo;

    public function __construct()
    {
        $this->pdo = new PDO('sqlite::memory:');
        $this->pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        $this->pdo->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);
    }

    public function connect(): void
    {
    }

    public function isConnected(): bool
    {
        return true;
    }

    public function query(string $sql, array $params = []): array
    {
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute($params);
        $filas = $stmt->fetchAll();
        return is_array($filas) ? $filas : [];
    }

    public function queryOne(string $sql, array $params = []): ?array
    {
        return $this->query($sql, $params)[0] ?? null;
    }

    public function scalar(string $sql, array $params = []): mixed
    {
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute($params);
        return $stmt->fetchColumn();
    }

    public function execute(string $sql, array $params = []): int
    {
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute($params);
        return $stmt->rowCount();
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
            return $fn();
        }
        $this->beginTransaction();
        try {
            $resultado = $fn();
            $this->commit();
            return $resultado;
        } catch (Throwable $e) {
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
}
