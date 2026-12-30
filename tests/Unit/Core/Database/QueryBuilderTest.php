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

use Cig\Core\Database\DatabaseInterface;
use Cig\Core\Database\QueryBuilder;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;
use RuntimeException;

/**
 * Generación de SQL por driver (mysql/pgsql/sqlite) SIN base de datos:
 * se verifican los strings y sus parámetros exactos. MySQL cita con
 * comillas invertidas; pgsql/sqlite con comillas dobles.
 */
final class QueryBuilderTest extends TestCase
{
    public function testConstructorRechazaDriverDesconocido(): void
    {
        $this->expectException(InvalidArgumentException::class);
        new QueryBuilder('oracle');
    }

    public function testDriverDevuelveElDelConstructor(): void
    {
        self::assertSame('pgsql', (new QueryBuilder('pgsql'))->driver());
        self::assertSame('mysql', (new QueryBuilder('mysql'))->driver());
        self::assertSame('sqlite', (new QueryBuilder('sqlite'))->driver());
    }

    public function testSelectBasicoPorDriver(): void
    {
        $sqlite = (new QueryBuilder('sqlite'))->select('usuarios');
        self::assertSame('SELECT * FROM "usuarios"', $sqlite[0]);
        self::assertSame([], $sqlite[1]);

        $mysql = (new QueryBuilder('mysql'))->select('usuarios', ['id', 'nombre']);
        self::assertSame('SELECT `id`, `nombre` FROM `usuarios`', $mysql[0]);

        $pgsql = (new QueryBuilder('pgsql'))->select('usuarios', ['*']);
        self::assertSame('SELECT * FROM "usuarios"', $pgsql[0]);
    }

    public function testSelectConTodosLosOperadoresDeWhere(): void
    {
        $qb = new QueryBuilder('sqlite');
        [$sql, $params] = $qb->select('cosas', ['*'], [
            'a >=' => 1,
            'b <=' => 2,
            'c >' => 3,
            'd <' => 4,
            'e !=' => 5,
            'f LIKE' => '%texto%',
            'g IN' => [10, 20, 30],
            'h IS' => null,
            'i IS NOT' => null,
            'j' => 'valor',
        ]);

        self::assertSame(
            'SELECT * FROM "cosas" WHERE "a" >= :w0 AND "b" <= :w1 AND "c" > :w2'
            . ' AND "d" < :w3 AND "e" != :w4 AND "f" LIKE :w5'
            . ' AND "g" IN (:w6_0, :w6_1, :w6_2) AND "h" IS NULL AND "i" IS NOT NULL'
            . ' AND "j" = :w7',
            $sql
        );
        self::assertSame(
            [
                'w0' => 1, 'w1' => 2, 'w2' => 3, 'w3' => 4, 'w4' => 5,
                'w5' => '%texto%', 'w6_0' => 10, 'w6_1' => 20, 'w6_2' => 30, 'w7' => 'valor',
            ],
            $params
        );
    }

    public function testSelectIgualdadImplicitaYOrdenYPaginacion(): void
    {
        $qb = new QueryBuilder('mysql');
        [$sql, $params] = $qb->select(
            'ventas',
            ['id', 'numero_venta'],
            ['estado' => 'ACTIVA'],
            ['creado_en' => 'DESC', 'numero_venta' => 'ASC'],
            10,
            20
        );

        self::assertSame(
            'SELECT `id`, `numero_venta` FROM `ventas` WHERE `estado` = :w0'
            . ' ORDER BY `creado_en` DESC, `numero_venta` ASC LIMIT 10 OFFSET 20',
            $sql
        );
        self::assertSame(['w0' => 'ACTIVA'], $params);
    }

    public function testSelectInExigeArrayNoVacio(): void
    {
        $qb = new QueryBuilder('sqlite');

        $this->expectException(InvalidArgumentException::class);
        $qb->select('cosas', ['*'], ['id IN' => []]);
    }

    public function testSelectIsExigeValorNull(): void
    {
        $qb = new QueryBuilder('sqlite');

        $this->expectException(InvalidArgumentException::class);
        $qb->select('cosas', ['*'], ['notas IS' => 'texto']);
    }

    public function testSelectOrderByInvalidoLanzaExcepcion(): void
    {
        $qb = new QueryBuilder('sqlite');

        $this->expectException(InvalidArgumentException::class);
        $qb->select('cosas', ['*'], [], ['folio' => 'DIAGONAL']);
    }

    public function testLimitClause(): void
    {
        $qb = new QueryBuilder('mysql');

        self::assertSame('', $qb->limitClause(null, null));
        self::assertSame(' LIMIT 10', $qb->limitClause(10, null));
        self::assertSame(' LIMIT 10 OFFSET 5', $qb->limitClause(10, 5));

        // Los tres dialectos comparten esta cláusula.
        self::assertSame(' LIMIT 10 OFFSET 5', (new QueryBuilder('pgsql'))->limitClause(10, 5));
        self::assertSame(' LIMIT 10 OFFSET 5', (new QueryBuilder('sqlite'))->limitClause(10, 5));
    }

    public function testLimitClauseOffsetSinLimitLanzaExcepcion(): void
    {
        $this->expectException(InvalidArgumentException::class);
        (new QueryBuilder('sqlite'))->limitClause(null, 5);
    }

    public function testLimitClauseValoresNegativosLanzanExcepcion(): void
    {
        $qb = new QueryBuilder('sqlite');

        $this->expectException(InvalidArgumentException::class);
        $qb->limitClause(-1, null);
    }

    public function testInsert(): void
    {
        $qb = new QueryBuilder('pgsql');
        [$sql, $params] = $qb->insert('ventas', ['id' => 'abc', 'monto_total' => '150.00']);

        self::assertSame('INSERT INTO "ventas" ("id", "monto_total") VALUES (:i0, :i1)', $sql);
        self::assertSame(['i0' => 'abc', 'i1' => '150.00'], $params);
    }

    public function testInsertVacioLanzaExcepcion(): void
    {
        $this->expectException(InvalidArgumentException::class);
        (new QueryBuilder('sqlite'))->insert('cosas', []);
    }

    public function testUpdate(): void
    {
        $qb = new QueryBuilder('mysql');
        [$sql, $params] = $qb->update('ventas', ['estado' => 'ANULADA'], ['id' => 'abc']);

        self::assertSame('UPDATE `ventas` SET `estado` = :u0 WHERE `id` = :w0', $sql);
        self::assertSame(['u0' => 'ANULADA', 'w0' => 'abc'], $params);
    }

    public function testUpdateConWhereDialectal(): void
    {
        $qb = new QueryBuilder('sqlite');
        [$sql, $params] = $qb->update('cosas', ['activo' => 0], ['folio >=' => 3]);

        self::assertSame('UPDATE "cosas" SET "activo" = :u0 WHERE "folio" >= :w0', $sql);
        self::assertSame(['u0' => 0, 'w0' => 3], $params);
    }

    public function testUpdateSinWhereLanzaExcepcion(): void
    {
        $qb = new QueryBuilder('sqlite');

        $this->expectException(InvalidArgumentException::class);
        $qb->update('cosas', ['activo' => 0], []);
    }

    public function testDelete(): void
    {
        $qb = new QueryBuilder('sqlite');
        [$sql, $params] = $qb->delete('cosas', ['id' => 'abc']);

        self::assertSame('DELETE FROM "cosas" WHERE "id" = :w0', $sql);
        self::assertSame(['w0' => 'abc'], $params);
    }

    public function testDeleteSinWhereLanzaExcepcion(): void
    {
        $this->expectException(InvalidArgumentException::class);
        (new QueryBuilder('sqlite'))->delete('cosas', []);
    }

    public function testCount(): void
    {
        $qb = new QueryBuilder('sqlite');

        [$sql, $params] = $qb->count('cosas');
        self::assertSame('SELECT COUNT(*) FROM "cosas"', $sql);
        self::assertSame([], $params);

        [$sql, $params] = $qb->count('cosas', ['activo' => 1]);
        self::assertSame('SELECT COUNT(*) FROM "cosas" WHERE "activo" = :w0', $sql);
        self::assertSame(['w0' => 1], $params);
    }

    public function testIlikePorDriver(): void
    {
        $pgsql = new QueryBuilder('pgsql');
        self::assertSame('"nombre" ILIKE :patron', $pgsql->ilike('nombre', 'patron'));

        $mysql = new QueryBuilder('mysql');
        self::assertSame('UPPER(`nombre`) LIKE UPPER(:patron)', $mysql->ilike('nombre', ':patron'));

        $sqlite = new QueryBuilder('sqlite');
        self::assertSame('UPPER("nombre") LIKE UPPER(:patron)', $sqlite->ilike('nombre', 'patron'));
    }

    public function testNowEsPortableEnLosTresDrivers(): void
    {
        foreach (['mysql', 'pgsql', 'sqlite'] as $driver) {
            self::assertSame('CURRENT_TIMESTAMP', (new QueryBuilder($driver))->now());
        }
    }

    public function testDateInTimezoneMysql(): void
    {
        $expr = (new QueryBuilder('mysql'))->dateInTimezone('creado_en', 'America/Tijuana');
        self::assertSame("DATE(CONVERT_TZ(`creado_en`, '+00:00', 'America/Tijuana'))", $expr);
    }

    public function testDateInTimezonePgsql(): void
    {
        $expr = (new QueryBuilder('pgsql'))->dateInTimezone('creado_en', 'America/Tijuana');
        self::assertSame(
            "((\"creado_en\")::timestamp AT TIME ZONE 'UTC' AT TIME ZONE 'America/Tijuana')::date",
            $expr
        );
    }

    public function testDateInTimezoneSqliteConUtc(): void
    {
        $expr = (new QueryBuilder('sqlite'))->dateInTimezone('creado_en', 'UTC');
        self::assertSame('date("creado_en", \'+0 minutes\')', $expr);
    }

    public function testDateInTimezoneSqliteCalculaElOffsetEnPhp(): void
    {
        // El valor esperado se calcula con DateTimeZone directamente (oráculo
        // independiente de la implementación); la clase solo lo formatea.
        $zona = new \DateTimeZone('America/Tijuana');
        $segundos = $zona->getOffset(new \DateTimeImmutable('now', new \DateTimeZone('UTC')));
        $esperado = sprintf(
            'date("creado_en", \'%+d minutes\')',
            intdiv($segundos, 60)
        );

        $expr = (new QueryBuilder('sqlite'))->dateInTimezone('creado_en', 'America/Tijuana');
        self::assertSame($esperado, $expr);
    }

    public function testDateInTimezoneZonaInvalidaLanzaExcepcion(): void
    {
        $qb = new QueryBuilder('mysql');

        // Intento de inyección: la comilla simple no está en la lista blanca.
        $this->expectException(InvalidArgumentException::class);
        $qb->dateInTimezone('creado_en', "America/Tijuana' OR '1'='1");
    }

    public function testDateInTimezoneSqliteZonaDesconocidaLanzaExcepcion(): void
    {
        $qb = new QueryBuilder('sqlite');

        // Pasa la lista blanca de caracteres pero no es una zona real.
        $this->expectException(InvalidArgumentException::class);
        $qb->dateInTimezone('creado_en', 'Zona_Inexistente');
    }

    public function testTranslateDdlSqliteConvierteDecimal(): void
    {
        $ddl = 'CREATE TABLE ventas (id VARCHAR(24), monto_total DECIMAL(10,2), monto DECIMAL( 8 , 4 ))';
        $traducido = (new QueryBuilder('sqlite'))->translateDdl($ddl);

        self::assertSame(
            'CREATE TABLE ventas (id VARCHAR(24), monto_total VARCHAR(15), monto VARCHAR(15))',
            $traducido
        );
    }

    public function testTranslateDdlOtrosDriversNoCambianNada(): void
    {
        $ddl = 'CREATE TABLE ventas (monto_total DECIMAL(10,2))';

        self::assertSame($ddl, (new QueryBuilder('mysql'))->translateDdl($ddl));
        self::assertSame($ddl, (new QueryBuilder('pgsql'))->translateDdl($ddl));
    }

    public function testAdvisoryLockSqliteEsNoOpSinConexion(): void
    {
        $qb = new QueryBuilder('sqlite');
        $qb->advisoryLock(7001);
        $qb->advisoryUnlock(7001);
        self::assertSame('sqlite', $qb->driver());
    }

    public function testAdvisoryLockMysqlSinConexionLanzaExcepcion(): void
    {
        $this->expectException(RuntimeException::class);
        (new QueryBuilder('mysql'))->advisoryLock(7001);
    }

    public function testAdvisoryUnlockMysqlSinConexionLanzaExcepcion(): void
    {
        $this->expectException(RuntimeException::class);
        (new QueryBuilder('mysql'))->advisoryUnlock(7001);
    }

    public function testAdvisoryLockPgsqlSinConexionLanzaExcepcion(): void
    {
        $this->expectException(RuntimeException::class);
        (new QueryBuilder('pgsql'))->advisoryLock(7001);
    }

    public function testAdvisoryLockPgsqlExigeTransaccionActiva(): void
    {
        $db = $this->createMock(DatabaseInterface::class);
        $db->method('inTransaction')->willReturn(false);

        $this->expectException(RuntimeException::class);
        (new QueryBuilder('pgsql', $db))->advisoryLock(42);
    }

    public function testAdvisoryLockPgsqlDentroDeTransaccionEjecutaElCandado(): void
    {
        $db = $this->createMock(DatabaseInterface::class);
        $db->method('inTransaction')->willReturn(true);
        $db->expects(self::once())
            ->method('execute')
            ->with('SELECT pg_advisory_xact_lock(42)');

        (new QueryBuilder('pgsql', $db))->advisoryLock(42);
    }

    public function testAdvisoryUnlockPgsqlEsNoOp(): void
    {
        $db = $this->createMock(DatabaseInterface::class);
        $db->expects(self::never())->method(self::anything());

        (new QueryBuilder('pgsql', $db))->advisoryUnlock(42);
        // Sin aserción adicional: la no-llamada ya es la aserción.
        self::assertTrue(true);
    }

    public function testAdvisoryLockMysqlVerificaQueSeObtengaElCandado(): void
    {
        $db = $this->createMock(DatabaseInterface::class);
        $db->expects(self::once())
            ->method('queryOne')
            ->with('SELECT GET_LOCK(:nombre, :espera) AS obtenido', ['nombre' => 'cig_15', 'espera' => 5])
            ->willReturn(['obtenido' => 1]);

        (new QueryBuilder('mysql', $db))->advisoryLock(15);
    }

    public function testAdvisoryLockMysqlSinCandadoLanzaExcepcion(): void
    {
        $db = $this->createMock(DatabaseInterface::class);
        $db->method('queryOne')->willReturn(['obtenido' => 0]);

        $this->expectException(RuntimeException::class);
        (new QueryBuilder('mysql', $db))->advisoryLock(15);
    }

    public function testAdvisoryUnlockMysqlVerificaLiberacion(): void
    {
        $db = $this->createMock(DatabaseInterface::class);
        $db->expects(self::once())
            ->method('queryOne')
            ->with('SELECT RELEASE_LOCK(:nombre) AS liberado', ['nombre' => 'cig_15'])
            ->willReturn(['liberado' => 1]);

        (new QueryBuilder('mysql', $db))->advisoryUnlock(15);
    }

    public function testAdvisoryUnlockMysqlSinLiberarLanzaExcepcion(): void
    {
        $db = $this->createMock(DatabaseInterface::class);
        $db->method('queryOne')->willReturn(['liberado' => 0]);

        $this->expectException(RuntimeException::class);
        (new QueryBuilder('mysql', $db))->advisoryUnlock(15);
    }
}
