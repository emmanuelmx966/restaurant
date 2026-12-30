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

namespace Cig\Tests\Unit\Core\Database;

use Cig\Core\Config;
use Cig\Core\Database\ConnectionFactory;
use Cig\Core\Database\DatabaseInterface;
use Cig\Core\Database\DatabaseMySQL;
use Cig\Core\Database\DatabasePostgreSQL;
use Cig\Core\Database\DatabaseSQLite;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;
use ReflectionClass;
use RuntimeException;

/**
 * Selección de driver según config/database.php. Las conexiones son LAZY:
 * instanciar mysql/pgsql no abre socket, por lo que no hace falta servidor.
 */
final class ConnectionFactoryTest extends TestCase
{
    /**
     * @param array<string, mixed> $sobrescrituras
     * @return array<string, mixed>
     */
    private function seccionDatabase(array $sobrescrituras): array
    {
        return array_merge([
            'driver' => 'mysql',
            'host' => '127.0.0.1',
            'port' => 3306,
            'database' => 'cig_restaurant',
            'username' => 'cig_app',
            'password' => 'secreto',
            'charset' => 'utf8mb4',
        ], $sobrescrituras);
    }

    /**
     * Config de prueba SIN leer config/: config/database.php pasa hoy un
     * default entero a Env::get(?string) (bug reportado a la tarea
     * propietaria de Env/config) y rompe todo "new Config($directorio)".
     * Se replica exactamente lo que hace Config::fromArray, sin tocar el
     * directorio; cuando aquel bug se corrija, ambas rutas son equivalentes.
     *
     * @param array<string, mixed> $data
     */
    private function configDesdeArray(array $data): Config
    {
        $refleccion = new ReflectionClass(Config::class);
        $config = $refleccion->newInstanceWithoutConstructor();
        $refleccion->getProperty('data')->setValue($config, $data);

        return $config;
    }

    /** @param array<string, mixed> $sobrescrituras */
    private function config(array $sobrescrituras = []): Config
    {
        return $this->configDesdeArray(['database' => $this->seccionDatabase($sobrescrituras)]);
    }

    public function testCreaMysqlDesdeConfig(): void
    {
        $db = (new ConnectionFactory())->create($this->config(['driver' => 'mysql']));

        self::assertInstanceOf(DatabaseMySQL::class, $db);
        self::assertInstanceOf(DatabaseInterface::class, $db);
        self::assertSame('mysql', $db->driver());
        self::assertFalse($db->isConnected());
        self::assertSame('`usuarios`', $db->quoteIdentifier('usuarios'));
    }

    public function testCreaPgsqlDesdeConfig(): void
    {
        $db = (new ConnectionFactory())->create($this->config(['driver' => 'pgsql']));

        self::assertInstanceOf(DatabasePostgreSQL::class, $db);
        self::assertSame('pgsql', $db->driver());
        self::assertFalse($db->isConnected());
        self::assertSame('"usuarios"', $db->quoteIdentifier('usuarios'));
    }

    public function testCreaSqliteEnMemoriaDesdeConfig(): void
    {
        $db = (new ConnectionFactory())->create($this->config(['driver' => 'sqlite', 'database' => ':memory:']));

        self::assertInstanceOf(DatabaseSQLite::class, $db);
        self::assertSame('sqlite', $db->driver());
        self::assertFalse($db->isConnected());

        $db->connect();
        self::assertTrue($db->isConnected());
        $db->disconnect();
    }

    public function testDriverOverrideTomaPrecedenciaSobreConfig(): void
    {
        $db = (new ConnectionFactory())->create($this->config(['driver' => 'mysql']), 'sqlite');

        self::assertInstanceOf(DatabaseSQLite::class, $db);
        self::assertSame('sqlite', $db->driver());
    }

    public function testDriverDesconocidoLanzaRuntimeException(): void
    {
        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('Driver de base de datos no soportado');
        (new ConnectionFactory())->create($this->config(['driver' => 'oracle']));
    }

    public function testDriverAusenteLanzaRuntimeException(): void
    {
        $config = $this->configDesdeArray(['database' => ['host' => '127.0.0.1']]);

        $this->expectException(RuntimeException::class);
        (new ConnectionFactory())->create($config);
    }

    public function testClaveRequeridaFaltanteSeReportaAlConectar(): void
    {
        // Sin 'host': la conexión es lazy, así que la validación de claves
        // obligatorias se materializa en connect() con mensaje accionable
        // y ANTES de cualquier intento de red.
        $seccionIncompleta = $this->seccionDatabase(['driver' => 'mysql']);
        unset($seccionIncompleta['host']);
        $incompleto = $this->configDesdeArray(['database' => $seccionIncompleta]);

        $conexion = (new ConnectionFactory())->create($incompleto);

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('database.host');
        $conexion->connect();
    }
}
