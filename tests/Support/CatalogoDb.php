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
use Cig\Core\Database\QueryBuilder;
use Cig\Modules\Instalador\SqlRunner;
use Closure;
use PDO;
use Throwable;
use function Cig\Core\new_id;
use function Cig\Core\now_utc;

/**
 * Helper de pruebas de los módulos Catálogo e Inventario: PARTE de
 * DbHelper (reutiliza su Config real) y agrega una base SQLite en memoria
 * con las 14 MIGRACIONES REALES ejecutadas con el SqlRunner del instalador
 * (DECIMAL -> VARCHAR para SQLite, integridad referencial activada), mas
 * semillas minimas de fixtures (usuarios, categorias, productos, variantes,
 * almacenes y un item de venta).
 */
final class CatalogoDb
{
    /** Usuario de sistema que satisface la FK de registro_auditoria sin sesion. */
    public const USUARIO_SISTEMA = 'SISTEMA';

    /**
     * Base SQLite en memoria con el esquema completo del sistema.
     */
    public static function crear(): DatabaseInterface
    {
        $pdo = new PDO('sqlite::memory:', null, null, [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        ]);
        // Integridad referencial real (igual que DatabaseSQLite en produccion de pruebas).
        $pdo->exec('PRAGMA foreign_keys = ON');

        $runner = new SqlRunner();
        $directorio = dirname(__DIR__, 2) . '/database/migrations';
        $archivos = glob($directorio . '/*.sql') ?: [];
        sort($archivos);
        foreach ($archivos as $ruta) {
            $runner->ejecutarArchivo($pdo, $ruta);
        }
        return new SqliteCompartido($pdo);
    }

    /** QueryBuilder del driver sqlite (mismo dialecto de la base de crear()). */
    public static function queryBuilder(): QueryBuilder
    {
        return new QueryBuilder('sqlite');
    }

    /**
     * Config real del proyecto (reutiliza DbHelper), con sobrescrituras.
     *
     * @param array<string, mixed> $sobrescribir
     */
    public static function config(array $sobrescribir = []): Config
    {
        return DbHelper::config($sobrescribir);
    }

    /**
     * Semilla de usuarios: un admin (id devuelto, queda en $_SESSION) y el
     * usuario 'SISTEMA' que la auditoria usa cuando no hay sesion (satisface
     * la FK de registro_auditoria y movimientos_inventario).
     */
    public static function seedUsuarios(DatabaseInterface $db): string
    {
        self::insertarUsuario($db, self::USUARIO_SISTEMA, 'sistema@cig.test', 'Sistema', 'ADMIN');
        $adminId = new_id();
        self::insertarUsuario($db, $adminId, 'admin@cig.test', 'Admin de Prueba', 'ADMIN');
        $_SESSION['usuario'] = [
            'id' => $adminId,
            'rol' => 'ADMIN',
            'nombre_completo' => 'Admin de Prueba',
        ];
        return $adminId;
    }

    /** Inserta una categoria de fixture y devuelve su id (nombre unico por defecto: categorias.nombre es UNIQUE). */
    public static function seedCategoria(DatabaseInterface $db, string $nombre = ''): string
    {
        static $contador = 0;
        $contador++;
        $id = new_id();
        $nombre = $nombre !== '' ? $nombre : sprintf('Categoria General %d', $contador);
        $db->execute(
            'INSERT INTO categorias (id, nombre, activo) VALUES (:id, :nombre, 1)',
            ['id' => $id, 'nombre' => $nombre]
        );
        return $id;
    }

    /**
     * Inserta un producto de fixture y devuelve su id.
     *
     * @param array<string, mixed> $sobrescribir
     */
    public static function seedProducto(DatabaseInterface $db, ?string $categoriaId = null, array $sobrescribir = []): string
    {
        $id = new_id();
        $fila = array_merge([
            'id' => $id,
            'categoria_id' => $categoriaId ?? self::seedCategoria($db),
            'nombre' => 'Producto de prueba',
            'descripcion' => null,
            'precio_base_mxn' => '95.00',
            'costo' => '40.00',
            'stock_general' => 10,
            'stock_minimo' => 5,
            'tiempo_preparacion_seg' => 300,
            'tiene_variantes' => 0,
            'activo' => 1,
        ], $sobrescribir);
        $db->execute(
            'INSERT INTO productos (id, categoria_id, nombre, descripcion, precio_base_mxn, costo,'
            . ' stock_general, stock_minimo, tiempo_preparacion_seg, tiene_variantes, activo)'
            . ' VALUES (:id, :categoria_id, :nombre, :descripcion, :precio_base_mxn, :costo,'
            . ' :stock_general, :stock_minimo, :tiempo_preparacion_seg, :tiene_variantes, :activo)',
            $fila
        );
        return (string) $fila['id'];
    }

    /** Inserta una variante de fixture y devuelve su id. */
    public static function seedVariante(
        DatabaseInterface $db,
        string $productoId,
        string $nombre = 'Variante de prueba',
        string $ajustePrecio = '25.00',
        int $stockEspecifico = 4
    ): string {
        $id = new_id();
        $db->execute(
            'INSERT INTO variantes (id, producto_id, nombre, ajuste_precio, stock_especifico)'
            . ' VALUES (:id, :producto_id, :nombre, :ajuste_precio, :stock_especifico)',
            [
                'id' => $id,
                'producto_id' => $productoId,
                'nombre' => $nombre,
                'ajuste_precio' => $ajustePrecio,
                'stock_especifico' => $stockEspecifico,
            ]
        );
        return $id;
    }

    /** Inserta un almacen de fixture y devuelve su id. */
    public static function seedAlmacen(DatabaseInterface $db, string $codigo, string $nombre): string
    {
        $id = new_id();
        $db->execute(
            'INSERT INTO almacenes (id, codigo, nombre, descripcion, activo, creado_en)'
            . ' VALUES (:id, :codigo, :nombre, NULL, 1, :creado_en)',
            ['id' => $id, 'codigo' => $codigo, 'nombre' => $nombre, 'creado_en' => now_utc()]
        );
        return $id;
    }

    /**
     * Inserta una venta minima con un item (para probar la proteccion de
     * borrado de variantes con items_venta referenciando).
     */
    public static function seedItemVenta(
        DatabaseInterface $db,
        string $usuarioId,
        string $productoId,
        ?string $varianteId = null
    ): void {
        $ventaId = new_id();
        $db->execute(
            'INSERT INTO ventas (id, numero_venta, usuario_id, monto_subtotal, monto_total, moneda, estado, fecha_hora)'
            . ' VALUES (:id, :numero_venta, :usuario_id, :subtotal, :total, \'MXN\', \'COMPLETADA\', :fecha)',
            [
                'id' => $ventaId,
                'numero_venta' => random_int(1, 1000000),
                'usuario_id' => $usuarioId,
                'subtotal' => '95.00',
                'total' => '95.00',
                'fecha' => now_utc(),
            ]
        );
        $db->execute(
            'INSERT INTO items_venta (id, venta_id, producto_id, variante_id, cantidad, precio_unitario_congelado, subtotal)'
            . ' VALUES (:id, :venta_id, :producto_id, :variante_id, 1, \'95.00\', \'95.00\')',
            [
                'id' => new_id(),
                'venta_id' => $ventaId,
                'producto_id' => $productoId,
                'variante_id' => $varianteId,
            ]
        );
    }

    /** @param array<string, mixed> $fila */
    private static function insertarUsuario(DatabaseInterface $db, string $id, string $email, string $nombre, string $rol): void
    {
        $db->execute(
            'INSERT INTO usuarios (id, email, password_hash, nombre_completo, rol, activo, bloqueado, tema, creado_en)'
            . ' VALUES (:id, :email, :hash, :nombre, :rol, 1, 0, \'theme-light\', :creado_en)',
            [
                'id' => $id,
                'email' => $email,
                'hash' => 'hash-de-prueba',
                'nombre' => $nombre,
                'rol' => $rol,
                'creado_en' => now_utc(),
            ]
        );
    }
}

/**
 * Adaptador DatabaseInterface sobre un PDO inyectado (mismo contrato que
 * DbHelper::SqliteEnMemoria, pero compartiendo la conexion donde ya se
 * corrieron las migraciones reales). Sigue la semantica de
 * AbstractPdoDatabase: parametros nombrados, bool como strings salvo
 * PARAM_NULL y transactional() con anidamiento reutilizando la externa.
 */
final class SqliteCompartido implements DatabaseInterface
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

    /** @param array<string, mixed> $params */
    private function preparar(string $sql, array $params): \PDOStatement
    {
        $statement = $this->pdo->prepare($sql);
        foreach ($params as $name => $value) {
            $tipo = PDO::PARAM_STR;
            if ($value === null) {
                $tipo = PDO::PARAM_NULL;
            }
            $statement->bindValue(':' . ltrim((string) $name, ':'), $value, $tipo);
        }
        return $statement;
    }

    /** @param array<string, mixed> $params @return array<int, array<string, mixed>> */
    public function query(string $sql, array $params = []): array
    {
        $statement = $this->preparar($sql, $params);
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
        $statement = $this->preparar($sql, $params);
        $statement->execute();
        $valor = $statement->fetchColumn();
        return $valor === false ? null : $valor;
    }

    /** @param array<string, mixed> $params */
    public function execute(string $sql, array $params = []): int
    {
        $statement = $this->preparar($sql, $params);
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
