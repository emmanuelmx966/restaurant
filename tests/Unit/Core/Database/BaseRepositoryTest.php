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

use Cig\Core\Database\BaseRepository;
use Cig\Core\Database\DatabaseInterface;
use Cig\Core\Database\QueryBuilder;
use Cig\Core\NotFoundException;
use PHPUnit\Framework\TestCase;

/**
 * Lógica de BaseRepository SIN base de datos real: DatabaseInterface va
 * simulado y QueryBuilder es real (sqlite). El comportamiento contra un
 * motor real lo cubre tests/Integration/Database/SqliteDatabaseTest.php.
 */
final class BaseRepositoryTest extends TestCase
{
    /** Última llamada a execute(): [sql, params]. @var array<int, mixed> */
    private array $capturado = [];

    /** Registro acumulativo de llamadas a query()/scalar(): [[sql, params], ...]. @var array<int, array<int, mixed>> */
    private array $llamadas = [];

    /**
     * Simulacro de DatabaseInterface que registra cada llamada a execute(),
     * query() y scalar() y devuelve lo configurado.
     */
    private function db(
        int $afectadas = 1,
        array $filas = [],
        int|false|string $escalar = false
    ): DatabaseInterface {
        $this->capturado = [];
        $this->llamadas = [];
        $db = $this->createMock(DatabaseInterface::class);

        $db->method('execute')->willReturnCallback(function (string $sql, array $params) use ($afectadas): int {
            $this->capturado = [$sql, $params];
            return $afectadas;
        });
        $db->method('query')->willReturnCallback(function (string $sql, array $params) use ($filas): array {
            $this->llamadas[] = [$sql, $params];
            return $filas;
        });
        $db->method('scalar')->willReturnCallback(function (string $sql, array $params) use ($escalar): mixed {
            $this->llamadas[] = [$sql, $params];
            return $escalar === false ? null : $escalar;
        });
        $db->method('quoteIdentifier')->willReturnCallback(
            static fn (string $nombre): string => '"' . str_replace('"', '""', $nombre) . '"'
        );

        return $db;
    }

    private function repo(DatabaseInterface $db): BaseRepository
    {
        return new BaseRepository($db, new QueryBuilder('sqlite'), 'cosas');
    }

    public function testInsertGeneraIdYEstampaCreadoEn(): void
    {
        $repo = $this->repo($this->db());

        $id = $repo->insert(['nombre' => 'Cosa']);

        self::assertMatchesRegularExpression('/^[0-9a-f]{24}$/', $id);
        self::assertSame(
            'INSERT INTO "cosas" ("id", "nombre", "creado_en") VALUES (:i0, :i1, :i2)',
            $this->capturado[0]
        );
        self::assertSame($id, $this->capturado[1]['i0']);
        self::assertSame('Cosa', $this->capturado[1]['i1']);
        self::assertMatchesRegularExpression(
            '/^\d{4}-\d{2}-\d{2} \d{2}:\d{2}:\d{2}$/',
            (string) $this->capturado[1]['i2']
        );
    }

    public function testInsertRespetaIdYCreadoEnProvistos(): void
    {
        $repo = $this->repo($this->db());

        $id = $repo->insert([
            'id' => 'idprovisto0000000000000',
            'nombre' => 'Cosa',
            'creado_en' => '2026-12-30 00:00:00',
        ]);

        self::assertSame('idprovisto0000000000000', $id);
        self::assertSame(
            'INSERT INTO "cosas" ("id", "nombre", "creado_en") VALUES (:i0, :i1, :i2)',
            $this->capturado[0]
        );
        self::assertSame('2026-12-30 00:00:00', $this->capturado[1]['i2']);
    }

    public function testSinTimestampsNoEstampaColumnasDeAuditoria(): void
    {
        $db = $this->db();
        $repo = new class ($db, new QueryBuilder('sqlite'), 'cosas') extends BaseRepository {
            protected bool $conTimestamps = false;
        };

        $id = $repo->insert(['nombre' => 'Cosa']);
        self::assertSame('INSERT INTO "cosas" ("id", "nombre") VALUES (:i0, :i1)', $this->capturado[0]);

        $repo->update($id, ['nombre' => 'Otra']);
        self::assertSame('UPDATE "cosas" SET "nombre" = :u0 WHERE "id" = :w0', $this->capturado[0]);
    }

    public function testFindDevuelveFilaONull(): void
    {
        $fila = ['id' => 'abc', 'nombre' => 'Cosa'];

        $repo = $this->repo($this->db(1, [$fila]));
        self::assertSame($fila, $repo->find('abc'));
        self::assertSame('SELECT * FROM "cosas" WHERE "id" = :w0 LIMIT 1', $this->llamadas[0][0]);
        self::assertSame(['w0' => 'abc'], $this->llamadas[0][1]);

        $repo = $this->repo($this->db(1, []));
        self::assertNull($repo->find('noexiste'));
    }

    public function testFindOrFailLanzaNotFoundException(): void
    {
        $repo = $this->repo($this->db(1, []));

        $this->expectException(NotFoundException::class);
        $repo->findOrFail('noexiste');
    }

    public function testFindOneByConLimitUno(): void
    {
        $fila = ['id' => 'abc'];
        $repo = $this->repo($this->db(1, [$fila]));

        self::assertSame($fila, $repo->findOneBy(['estado' => 'ACTIVA']));
        self::assertSame('SELECT * FROM "cosas" WHERE "estado" = :w0 LIMIT 1', $this->llamadas[0][0]);
    }

    public function testAllDelegaEnFindBySinCondiciones(): void
    {
        $repo = $this->repo($this->db(1, [['id' => 'a'], ['id' => 'b']]));

        self::assertCount(2, $repo->all());
        self::assertSame('SELECT * FROM "cosas"', $this->llamadas[0][0]);
    }

    public function testFindByPasaOrdenYPaginacion(): void
    {
        $repo = $this->repo($this->db());

        $repo->findBy(['activo' => 1], ['folio' => 'DESC'], 5, 10);

        self::assertSame(
            'SELECT * FROM "cosas" WHERE "activo" = :w0 ORDER BY "folio" DESC LIMIT 5 OFFSET 10',
            $this->llamadas[0][0]
        );
        self::assertSame(['w0' => 1], $this->llamadas[0][1]);
    }

    public function testUpdatePorIdEstampaActualizadoEn(): void
    {
        $repo = $this->repo($this->db());

        $repo->update('abc', ['nombre' => 'Cambiada']);

        self::assertSame(
            'UPDATE "cosas" SET "nombre" = :u0, "actualizado_en" = :u1 WHERE "id" = :w0',
            $this->capturado[0]
        );
        self::assertSame('Cambiada', $this->capturado[1]['u0']);
        self::assertMatchesRegularExpression(
            '/^\d{4}-\d{2}-\d{2} \d{2}:\d{2}:\d{2}$/',
            (string) $this->capturado[1]['u1']
        );
        self::assertSame('abc', $this->capturado[1]['w0']);
    }

    public function testUpdateRespetaActualizadoEnProvisto(): void
    {
        $repo = $this->repo($this->db());

        $repo->update('abc', ['nombre' => 'Cambiada', 'actualizado_en' => '2026-12-30 01:02:03']);

        self::assertSame('2026-12-30 01:02:03', $this->capturado[1]['u1']);
    }

    public function testUpdateWhereDevuelveAfectadasYEstampaTimestamp(): void
    {
        $repo = $this->repo($this->db(3));

        $afectadas = $repo->updateWhere(['folio >=' => 4], ['activo' => 0]);

        self::assertSame(3, $afectadas);
        self::assertSame(
            'UPDATE "cosas" SET "activo" = :u0, "actualizado_en" = :u1 WHERE "folio" >= :w0',
            $this->capturado[0]
        );
        self::assertSame(4, $this->capturado[1]['w0']);
    }

    public function testDeletePorId(): void
    {
        $repo = $this->repo($this->db());

        $repo->delete('abc');

        self::assertSame('DELETE FROM "cosas" WHERE "id" = :w0', $this->capturado[0]);
        self::assertSame(['w0' => 'abc'], $this->capturado[1]);
    }

    public function testCountConvierteAEntero(): void
    {
        // PDO puede entregar el COUNT como cadena según el driver.
        $repo = $this->repo($this->db(1, [], '7'));

        self::assertSame(7, $repo->count());
        self::assertSame('SELECT COUNT(*) FROM "cosas"', $this->llamadas[0][0]);

        self::assertSame(7, $repo->count(['activo' => 1]));
        self::assertSame('SELECT COUNT(*) FROM "cosas" WHERE "activo" = :w0', $this->llamadas[1][0]);
    }

    public function testExists(): void
    {
        $repo = $this->repo($this->db(1, [], '1'));
        self::assertTrue($repo->exists(['folio' => 1]));

        $repo = $this->repo($this->db(1, [], '0'));
        self::assertFalse($repo->exists(['folio' => 99]));
    }

    public function testPaginateAjustaPaginaYCalculaOffset(): void
    {
        $filas = [['id' => 'a'], ['id' => 'b']];
        $repo = $this->repo($this->db(1, $filas, '5'));

        $resultado = $repo->paginate(0, 2);

        // pagina 0 se ajusta a 1 (clamp >= 1).
        self::assertSame(1, $resultado['pagina']);
        self::assertSame(2, $resultado['por_pagina']);
        self::assertSame(5, $resultado['total']);
        self::assertSame($filas, $resultado['rows']);
        self::assertSame('SELECT * FROM "cosas" LIMIT 2 OFFSET 0', $this->llamadas[0][0]);

        // pagina 3 con 2 por pagina: offset 4 (tercera llamada registrada:
        // SELECT de la pagina 1, COUNT, SELECT de la pagina 3).
        $repo->paginate(3, 2);
        self::assertSame('SELECT * FROM "cosas" LIMIT 2 OFFSET 4', $this->llamadas[2][0]);
    }

    public function testPaginateConWhereYOrden(): void
    {
        $repo = $this->repo($this->db(1, [], '3'));

        $repo->paginate(2, 10, ['activo' => 1], ['folio' => 'ASC']);

        self::assertSame(
            'SELECT * FROM "cosas" WHERE "activo" = :w0 ORDER BY "folio" ASC LIMIT 10 OFFSET 10',
            $this->llamadas[0][0]
        );
    }

    public function testNextFolioUsaCandadoAsesorYMaxMasUno(): void
    {
        $db = $this->db(1, [], '10');
        $repo = new BaseRepository($db, new QueryBuilder('sqlite'), 'ventas');

        $siguiente = $repo->nextFolio('numero_venta', 7001);

        // El +1 vive en el SQL; aqui solo se verifica el cast a entero del
        // escalar (algunos drivers devuelven el COUNT/MAX como cadena).
        self::assertSame(10, $siguiente);
        self::assertSame(
            'SELECT COALESCE(MAX("numero_venta"), 0) + 1 AS siguiente FROM "ventas"',
            $this->llamadas[0][0]
        );
    }
}
