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

namespace Cig\Tests\Integration\Database;

use Cig\Core\Config;
use Cig\Core\Database\AbstractPdoDatabase;
use Cig\Core\Database\BaseRepository;
use Cig\Core\Database\ConnectionFactory;
use Cig\Core\Database\DatabaseInterface;
use Cig\Core\Database\DatabaseSQLite;
use Cig\Core\Database\QueryBuilder;
use Cig\Core\NotFoundException;
use PDO;
use PDOException;
use PHPUnit\Framework\TestCase;
use ReflectionClass;
use RuntimeException;

/**
 * Pruebas de integración contra SQLite ':memory:' (DEVELOPMENT.md seccion 10:
 * sin conexión a MySQL/PostgreSQL). Cada test parte de una base NUEVA creada
 * en setUp, así que no hay contaminación entre pruebas.
 */
final class SqliteDatabaseTest extends TestCase
{
    /**
     * Tabla de prueba con SQL portable. Se crea a través de translateDdl():
     * DECIMAL(10,2) pasa a VARCHAR(15) para que los precios persistan como
     * TEXTO y la precisión de BCMath sobreviva al ciclo de ida y vuelta.
     */
    private const DDL = 'CREATE TABLE cosas (
            id VARCHAR(24) PRIMARY KEY,
            nombre VARCHAR(100) NOT NULL,
            notas VARCHAR(200),
            precio DECIMAL(10,2) NOT NULL,
            cantidad INT NOT NULL DEFAULT 0,
            activo BOOLEAN NOT NULL DEFAULT 1,
            folio INT,
            creado_en TIMESTAMP,
            actualizado_en TIMESTAMP
        )';

    private DatabaseInterface $db;

    protected function setUp(): void
    {
        // Config de prueba SIN leer config/: config/database.php pasa hoy un
        // default entero a Env::get(?string) (bug reportado a la tarea
        // propietaria de Env/config) y rompería "new Config($directorio)".
        // Se replica lo que hace Config::fromArray sin tocar el directorio.
        $refleccion = new ReflectionClass(Config::class);
        $config = $refleccion->newInstanceWithoutConstructor();
        $refleccion->getProperty('data')->setValue($config, ['database' => [
            'driver' => 'sqlite',
            'database' => ':memory:',
            // Claves mysql completas: sqlite solo usa 'database' y el resto
            // se ignora, igual que hará CI con la config real.
            'host' => '127.0.0.1',
            'port' => 3306,
            'username' => 'prueba',
            'password' => '',
            'charset' => 'utf8mb4',
        ]]);

        $this->db = (new ConnectionFactory())->create($config);
        $this->db->connect();
        $this->db->execute((new QueryBuilder('sqlite'))->translateDdl(self::DDL));
    }

    protected function tearDown(): void
    {
        $this->db->disconnect();
    }

    /** Inserta una fila de prueba con valores por omisión sanos. */
    private function sembrar(string $id, string $nombre, ?int $folio = null, ?string $notas = 'con nota'): void
    {
        $this->db->execute(
            'INSERT INTO cosas (id, nombre, notas, precio, folio) VALUES (:id, :nombre, :notas, :precio, :folio)',
            ['id' => $id, 'nombre' => $nombre, 'notas' => $notas, 'precio' => '1.00', 'folio' => $folio]
        );
    }

    public function testConexionDriverPragmaYCitaDeIdentificadores(): void
    {
        self::assertTrue($this->db->isConnected());
        self::assertSame('sqlite', $this->db->driver());
        self::assertSame('"cosas"', $this->db->quoteIdentifier('cosas'));
        // La comilla interna se duplica: imposible escapar de la cita.
        self::assertSame('"co""sa"', $this->db->quoteIdentifier('co"sa'));

        // DatabaseSQLite activa la integridad referencial al conectar.
        self::assertSame(1, $this->db->scalar('PRAGMA foreign_keys'));
    }

    public function testInsertRealYPrescisionDecimalComoTexto(): void
    {
        $afectadas = $this->db->execute(
            'INSERT INTO cosas (id, nombre, precio, folio) VALUES (:id, :nombre, :precio, :folio)',
            ['id' => 'precio1', 'nombre' => 'Cosa con centavos', 'precio' => '123.50', 'folio' => 1]
        );

        self::assertSame(1, $afectadas);

        $fila = $this->db->queryOne('SELECT precio FROM cosas WHERE id = :id', ['id' => 'precio1']);
        // El precio vuelve EXACTO como cadena: sin degradación a REAL 123.5.
        self::assertSame('123.50', $fila['precio']);
        self::assertSame('text', $this->db->scalar('SELECT typeof(precio) FROM cosas'));
    }

    public function testQueryQueryOneScalarYExecute(): void
    {
        $this->sembrar('a', 'Primera', 1);
        $this->sembrar('b', 'Segunda', 2);
        $this->sembrar('c', 'Tercera', 3);

        $filas = $this->db->query('SELECT id, nombre, folio FROM cosas ORDER BY folio');
        self::assertCount(3, $filas);
        self::assertSame('Primera', $filas[0]['nombre']);
        self::assertArrayNotHasKey('precio', $filas[0]); // solo las columnas pedidas

        $fila = $this->db->queryOne('SELECT nombre FROM cosas WHERE folio = :folio', ['folio' => 2]);
        self::assertSame('Segunda', $fila['nombre']);
        self::assertNull($this->db->queryOne('SELECT nombre FROM cosas WHERE folio = :folio', ['folio' => 99]));

        self::assertSame(3, $this->db->scalar('SELECT COUNT(*) FROM cosas'));
        self::assertSame('Primera', $this->db->scalar('SELECT nombre FROM cosas WHERE folio = :f', ['f' => 1]));
        // Sin filas: scalar devuelve null (contrato del DBAL).
        self::assertNull($this->db->scalar('SELECT nombre FROM cosas WHERE folio = :f', ['f' => 99]));

        self::assertSame(1, $this->db->execute(
            'UPDATE cosas SET nombre = :n WHERE folio = :f',
            ['n' => 'Editada', 'f' => 1]
        ));
        self::assertSame(0, $this->db->execute(
            'UPDATE cosas SET nombre = :n WHERE folio = :f',
            ['n' => 'Sin efecto', 'f' => 99]
        ));
    }

    public function testTransaccionCommitPersiste(): void
    {
        $this->db->beginTransaction();
        $this->sembrar('tx1', 'Dentro de transaccion');
        $this->assertTrue($this->db->inTransaction());
        $this->db->commit();

        self::assertFalse($this->db->inTransaction());
        self::assertSame(1, $this->db->scalar('SELECT COUNT(*) FROM cosas'));
    }

    public function testTransaccionRollbackDescarta(): void
    {
        $this->sembrar('previa', 'Ya existente');

        $this->db->beginTransaction();
        $this->sembrar('tx2', 'No debe quedar');
        $this->db->rollBack();

        self::assertSame(1, $this->db->scalar('SELECT COUNT(*) FROM cosas'));
        self::assertNull($this->db->queryOne('SELECT id FROM cosas WHERE id = :id', ['id' => 'tx2']));
    }

    public function testGuardasDeTransaccion(): void
    {
        // commit/rollBack sin transacción activa.
        try {
            $this->db->commit();
            self::fail('commit() sin transacción debía lanzar RuntimeException.');
        } catch (RuntimeException $e) {
            self::assertStringContainsString('commit', $e->getMessage());
        }
        try {
            $this->db->rollBack();
            self::fail('rollBack() sin transacción debía lanzar RuntimeException.');
        } catch (RuntimeException $e) {
            self::assertStringContainsString('rollBack', $e->getMessage());
        }

        // begin anidado sin transactional().
        $this->db->beginTransaction();
        try {
            $this->db->beginTransaction();
            self::fail('beginTransaction() anidado debía lanzar RuntimeException.');
        } catch (RuntimeException $e) {
            self::assertStringContainsString('transactional', $e->getMessage());
        }
        $this->db->rollBack();
    }

    public function testTransactionalExitoHaceCommit(): void
    {
        $this->db->transactional(function (DatabaseInterface $db): void {
            $db->execute(
                'INSERT INTO cosas (id, nombre, precio) VALUES (:id, :nombre, :precio)',
                ['id' => 'tr1', 'nombre' => 'Confirmada', 'precio' => '2.00']
            );
        });

        self::assertFalse($this->db->inTransaction());
        self::assertSame('Confirmada', $this->db->scalar('SELECT nombre FROM cosas WHERE id = :id', ['id' => 'tr1']));
    }

    public function testTransactionalFalloHaceRollbackYRelanza(): void
    {
        try {
            $this->db->transactional(function (DatabaseInterface $db): void {
                $db->execute(
                    'INSERT INTO cosas (id, nombre, precio) VALUES (:id, :nombre, :precio)',
                    ['id' => 'tr2', 'nombre' => 'Descartada', 'precio' => '2.00']
                );
                throw new RuntimeException('fallo de negocio');
            });
            self::fail('La excepción debía propagarse.');
        } catch (RuntimeException $e) {
            self::assertSame('fallo de negocio', $e->getMessage());
        }

        self::assertFalse($this->db->inTransaction());
        self::assertSame(0, $this->db->scalar('SELECT COUNT(*) FROM cosas'));
    }

    public function testTransactionalAnidadoReutilizaLaTransaccionExterna(): void
    {
        // 1) La interna NO hace commit de la externa: si la externa aborta
        //    después, nada de lo escrito por la interna debe persistir.
        try {
            $this->db->transactional(function (DatabaseInterface $db): void {
                $db->execute(
                    'INSERT INTO cosas (id, nombre, precio) VALUES (:id, :nombre, :precio)',
                    ['id' => 'extA', 'nombre' => 'Externa A', 'precio' => '1.00']
                );
                $retorno = $db->transactional(function (DatabaseInterface $db): bool {
                    // Dentro de la anidada sigue la MISMA transacción.
                    self::assertTrue($db->inTransaction());
                    $db->execute(
                        'INSERT INTO cosas (id, nombre, precio) VALUES (:id, :nombre, :precio)',
                        ['id' => 'intB', 'nombre' => 'Interna B', 'precio' => '1.00']
                    );
                    return true;
                });
                self::assertTrue($retorno);
                // La interna no cerró la transacción de la externa.
                self::assertTrue($db->inTransaction());
                throw new RuntimeException('aborta la externa');
            });
            self::fail('La excepción debía propagarse.');
        } catch (RuntimeException $e) {
            self::assertSame('aborta la externa', $e->getMessage());
        }
        self::assertSame(
            0,
            $this->db->scalar('SELECT COUNT(*) FROM cosas'),
            'Ni la externa ni la interna persistieron.'
        );

        // 2) La interna tampoco hace rollback: si falla y la externa lo
        //    captura y confirma, lo escrito SÍ queda (lo decide la externa).
        $this->db->transactional(function (DatabaseInterface $db): void {
            $db->execute(
                'INSERT INTO cosas (id, nombre, precio) VALUES (:id, :nombre, :precio)',
                ['id' => 'extC', 'nombre' => 'Externa C', 'precio' => '1.00']
            );
            try {
                $db->transactional(function (DatabaseInterface $db): void {
                    $db->execute(
                        'INSERT INTO cosas (id, nombre, precio) VALUES (:id, :nombre, :precio)',
                        ['id' => 'intD', 'nombre' => 'Interna D', 'precio' => '1.00']
                    );
                    throw new RuntimeException('fallo interno');
                });
            } catch (RuntimeException $e) {
                self::assertSame('fallo interno', $e->getMessage());
            }
        });
        self::assertSame(2, $this->db->scalar('SELECT COUNT(*) FROM cosas'));
    }

    public function testLastInsertIdDevuelveElRowidComoCadena(): void
    {
        // Los ids de la app son VARCHAR, pero SQLite mantiene un rowid
        // implícito: lastInsertId() lo entrega como cadena.
        $this->sembrar('primera', 'Uno');
        self::assertSame('1', $this->db->lastInsertId());
        $this->sembrar('segunda', 'Dos');
        self::assertSame('2', $this->db->lastInsertId());
    }

    public function testDisconnectCierraYLaReconexionNaceVacia(): void
    {
        $this->sembrar('efimera', 'Solo en esta conexion');

        $this->db->disconnect();
        self::assertFalse($this->db->isConnected());

        $this->db->connect();
        self::assertTrue($this->db->isConnected());

        // ':memory:' es POR CONEXIÓN: la nueva base no tiene el esquema.
        $this->expectException(PDOException::class);
        $this->db->query('SELECT * FROM cosas');
    }

    public function testBindingBooleanoEnSqlite(): void
    {
        // Contrato del DBAL: sqlite bindea los booleanos "tal cual"
        // (PARAM_STR). true persiste como 1 en la columna BOOLEAN; false se
        // persistiría como cadena vacía, por eso la aplicación pasa 1/0
        // enteros en columnas BOOLEAN (las migraciones usan DEFAULT 1/0).
        $this->db->execute(
            'INSERT INTO cosas (id, nombre, precio, activo) VALUES (:id, :nombre, :precio, :activo)',
            ['id' => 'bool1', 'nombre' => 'Activa', 'precio' => '1.00', 'activo' => true]
        );

        $fila = $this->db->queryOne('SELECT activo FROM cosas WHERE id = :id', ['id' => 'bool1']);
        self::assertSame(1, $fila['activo']);

        $coincidencias = $this->db->query('SELECT id FROM cosas WHERE activo = :activo', ['activo' => true]);
        self::assertCount(1, $coincidencias);

        // En driver sqlite NO hay normalización 't'/'f': el texto queda tal cual.
        $this->db->execute(
            'INSERT INTO cosas (id, nombre, precio, notas) VALUES (:id, :nombre, :precio, :notas)',
            ['id' => 'texto1', 'nombre' => 'Con nota', 'precio' => '1.00', 'notas' => 't']
        );
        $fila = $this->db->queryOne('SELECT notas FROM cosas WHERE id = :id', ['id' => 'texto1']);
        self::assertSame('t', $fila['notas']);
    }

    public function testRamasExclusivasDePgsqlEjercitadasSobreMotorSqlite(): void
    {
        // Motor sqlite con driver() = 'pgsql': sin servidor PostgreSQL en CI,
        // este doble ejercita las dos ramas exclusivas del driver real:
        // el binding PDO::PARAM_BOOL y la normalización post-fetch 't'/'f'.
        $pgsql = new class ([]) extends AbstractPdoDatabase {
            public function driver(): string
            {
                return 'pgsql';
            }

            protected function createPdo(): PDO
            {
                return new PDO('sqlite::memory:');
            }
        };
        $pgsql->connect();
        $pgsql->execute('CREATE TABLE normalizacion (id INT PRIMARY KEY, flag BOOLEAN, texto VARCHAR(5))');

        // PARAM_BOOL (solo pgsql): true/false persisten como enteros 1/0;
        // con PARAM_STR el false habría quedado como cadena vacía.
        $pgsql->execute(
            'INSERT INTO normalizacion (id, flag) VALUES (:id, :flag)',
            ['id' => 1, 'flag' => true]
        );
        $pgsql->execute(
            'INSERT INTO normalizacion (id, flag) VALUES (:id, :flag)',
            ['id' => 2, 'flag' => false]
        );
        self::assertSame(1, $pgsql->scalar('SELECT flag FROM normalizacion WHERE id = :id', ['id' => 1]));
        self::assertSame(0, $pgsql->scalar('SELECT flag FROM normalizacion WHERE id = :id', ['id' => 2]));

        // Post-fetch: 't'/'f' (lo que PDO pgsql entrega en columnas BOOLEAN)
        // se convierte a true/false nativos en query, queryOne y scalar.
        $pgsql->execute(
            'INSERT INTO normalizacion (id, texto) VALUES (:id, :texto)',
            ['id' => 3, 'texto' => 't']
        );
        $pgsql->execute(
            'INSERT INTO normalizacion (id, texto) VALUES (:id, :texto)',
            ['id' => 4, 'texto' => 'f']
        );

        self::assertTrue($pgsql->scalar('SELECT texto FROM normalizacion WHERE id = :id', ['id' => 3]));
        self::assertFalse($pgsql->scalar('SELECT texto FROM normalizacion WHERE id = :id', ['id' => 4]));

        $filaT = $pgsql->queryOne('SELECT id, texto FROM normalizacion WHERE id = :id', ['id' => 3]);
        self::assertTrue($filaT['texto']);
        $filaF = $pgsql->queryOne('SELECT id, texto FROM normalizacion WHERE id = :id', ['id' => 4]);
        self::assertFalse($filaF['texto']);

        $filas = $pgsql->query('SELECT texto FROM normalizacion WHERE id >= :desde ORDER BY id', ['desde' => 3]);
        self::assertTrue($filas[0]['texto']);
        self::assertFalse($filas[1]['texto']);
    }

    public function testLlavesForaneasActivadasRechazanHuerfanos(): void
    {
        $this->db->execute('CREATE TABLE padres (id VARCHAR(24) PRIMARY KEY)');
        $this->db->execute(
            'CREATE TABLE hijos (id VARCHAR(24) PRIMARY KEY, padre_id VARCHAR(24) NOT NULL REFERENCES padres(id))'
        );
        $this->db->execute('INSERT INTO padres (id) VALUES (:id)', ['id' => 'p1']);

        // Padre existente: aceptado.
        $this->db->execute(
            'INSERT INTO hijos (id, padre_id) VALUES (:id, :padre)',
            ['id' => 'h1', 'padre' => 'p1']
        );

        // Huerfano: el PRAGMA foreign_keys = ON lo rechaza.
        $this->expectException(PDOException::class);
        $this->db->execute(
            'INSERT INTO hijos (id, padre_id) VALUES (:id, :padre)',
            ['id' => 'h2', 'padre' => 'noexiste']
        );
    }

    public function testArchivoSqlitePersisteEntreConexiones(): void
    {
        $ruta = sys_get_temp_dir() . '/cig_sqlite_prueba_' . bin2hex(random_bytes(4)) . '.db';

        try {
            $primera = new DatabaseSQLite(['database' => $ruta]);
            $primera->connect();
            $primera->execute('CREATE TABLE persistente (id VARCHAR(24) PRIMARY KEY, valor VARCHAR(50))');
            $primera->execute(
                'INSERT INTO persistente (id, valor) VALUES (:id, :valor)',
                ['id' => 'abc', 'valor' => 'queda']
            );
            $primera->disconnect();

            $segunda = new DatabaseSQLite(['database' => $ruta]);
            self::assertSame(
                'queda',
                $segunda->scalar('SELECT valor FROM persistente WHERE id = :id', ['id' => 'abc'])
            );
            $segunda->disconnect();
        } finally {
            if (is_file($ruta)) {
                unlink($ruta);
            }
        }
    }

    public function testBaseRepositoryInsertFindYAuditoria(): void
    {
        $repo = new BaseRepository($this->db, new QueryBuilder('sqlite'), 'cosas');

        $id = $repo->insert(['nombre' => 'Cosa A', 'precio' => '10.50', 'folio' => 1, 'notas' => null]);
        self::assertMatchesRegularExpression('/^[0-9a-f]{24}$/', $id);

        $fila = $repo->find($id);
        self::assertSame('Cosa A', $fila['nombre']);
        self::assertSame('10.50', $fila['precio']);
        self::assertSame(1, $fila['folio']);
        self::assertNull($fila['notas']);
        // creado_en estampado por insert() con el reloj UTC de la aplicacion;
        // actualizado_en queda NULL (lo estampa update(), no insert()).
        self::assertMatchesRegularExpression('/^\d{4}-\d{2}-\d{2} \d{2}:\d{2}:\d{2}$/', $fila['creado_en']);
        self::assertNull($fila['actualizado_en']);

        self::assertSame($fila, $repo->findOrFail($id));
        self::assertNull($repo->find('id_inexistente'));

        try {
            $repo->findOrFail('id_inexistente');
            self::fail('findOrFail debía lanzar NotFoundException.');
        } catch (NotFoundException $e) {
            self::assertStringContainsString('id_inexistente', $e->getMessage());
        }
    }

    public function testBaseRepositoryConsultas(): void
    {
        $repo = new BaseRepository($this->db, new QueryBuilder('sqlite'), 'cosas');
        foreach (['Uno', 'Dos', 'tres', 'Cuatro', 'Cinco'] as $i => $nombre) {
            $repo->insert(['nombre' => $nombre, 'precio' => '1.00', 'folio' => $i + 1, 'notas' => null]);
        }
        // notas null en todas: para IS/IS NOT usamos nombre LIKE y folio.

        self::assertCount(5, $repo->all());
        self::assertSame('tres', $repo->findOneBy(['folio' => 3])['nombre']);
        self::assertNull($repo->findOneBy(['folio' => 99]));

        // Operadores de comparación.
        self::assertCount(3, $repo->findBy(['folio >=' => 3]));
        self::assertCount(2, $repo->findBy(['folio <' => 3]));
        self::assertCount(4, $repo->findBy(['folio !=' => 1]));
        self::assertCount(2, $repo->findBy(['folio <=' => 2]));

        // IN y LIKE.
        self::assertCount(2, $repo->findBy(['folio IN' => [1, 3]]));
        self::assertSame('tres', $repo->findBy(['nombre LIKE' => '%tres%'])[0]['nombre']);

        // IS NULL / IS NOT NULL sobre la columna notas.
        self::assertCount(5, $repo->findBy(['notas IS' => null]));
        self::assertCount(0, $repo->findBy(['notas IS NOT' => null]));

        // Orden + paginación.
        $filas = $repo->findBy([], ['folio' => 'DESC'], 2, 1);
        self::assertSame([4, 3], array_column($filas, 'folio'));

        // count y exists.
        self::assertSame(5, $repo->count());
        self::assertSame(3, $repo->count(['folio >=' => 3]));
        self::assertTrue($repo->exists(['folio' => 1]));
        self::assertFalse($repo->exists(['folio' => 99]));
    }

    public function testBaseRepositoryUpdateUpdateWhereYDelete(): void
    {
        $repo = new BaseRepository($this->db, new QueryBuilder('sqlite'), 'cosas');
        $ids = [];
        foreach (['Uno', 'Dos', 'Dos bis', 'Tres', 'Cuatro'] as $i => $nombre) {
            $ids[] = $repo->insert(['nombre' => $nombre, 'precio' => '1.00', 'folio' => $i + 1]);
        }

        // update por id: estampa actualizado_en.
        $repo->update($ids[0], ['nombre' => 'Editada']);
        $fila = $repo->find($ids[0]);
        self::assertSame('Editada', $fila['nombre']);
        self::assertMatchesRegularExpression('/^\d{4}-\d{2}-\d{2} \d{2}:\d{2}:\d{2}$/', $fila['actualizado_en']);

        // update con actualizado_en explícito: se respeta.
        $repo->update($ids[1], ['nombre' => 'Sellada', 'actualizado_en' => '2026-12-30 08:09:10']);
        self::assertSame('2026-12-30 08:09:10', $repo->find($ids[1])['actualizado_en']);

        // updateWhere devuelve filas afectadas.
        self::assertSame(2, $repo->updateWhere(['folio >=' => 4], ['activo' => 0]));
        self::assertSame(2, $repo->count(['activo' => 0]));
        self::assertSame(3, $repo->count(['activo' => 1]));

        // delete físico por id.
        $repo->delete($ids[4]);
        self::assertNull($repo->find($ids[4]));
        self::assertSame(4, $repo->count());
    }

    public function testBaseRepositoryPaginate(): void
    {
        $repo = new BaseRepository($this->db, new QueryBuilder('sqlite'), 'cosas');
        for ($folio = 1; $folio <= 5; $folio++) {
            $repo->insert(['nombre' => 'Cosa ' . $folio, 'precio' => '1.00', 'folio' => $folio]);
        }

        $pagina1 = $repo->paginate(1, 2, [], ['folio' => 'ASC']);
        self::assertSame([1, 2], array_column($pagina1['rows'], 'folio'));
        self::assertSame(5, $pagina1['total']);
        self::assertSame(1, $pagina1['pagina']);
        self::assertSame(2, $pagina1['por_pagina']);

        $pagina3 = $repo->paginate(3, 2, [], ['folio' => 'ASC']);
        self::assertSame([5], array_column($pagina3['rows'], 'folio'));

        // Pagina fuera de rango: sin filas pero con el total real.
        $pagina4 = $repo->paginate(4, 2, [], ['folio' => 'ASC']);
        self::assertSame([], $pagina4['rows']);
        self::assertSame(5, $pagina4['total']);

        // Clamp de pagina: 0 se ajusta a 1.
        $clamp = $repo->paginate(0, 2, [], ['folio' => 'ASC']);
        self::assertSame(1, $clamp['pagina']);
        self::assertSame([1, 2], array_column($clamp['rows'], 'folio'));

        // Paginación combinada con where.
        $repo->updateWhere(['folio >=' => 4], ['activo' => 0]);
        $activos = $repo->paginate(1, 2, ['activo' => 1], ['folio' => 'ASC']);
        self::assertSame([1, 2], array_column($activos['rows'], 'folio'));
        self::assertSame(3, $activos['total']);
    }

    public function testBaseRepositoryNextFolio(): void
    {
        $repo = new BaseRepository($this->db, new QueryBuilder('sqlite'), 'cosas');
        $repo->insert(['nombre' => 'Cosa 5', 'precio' => '1.00', 'folio' => 5]);
        $repo->insert(['nombre' => 'Cosa 9', 'precio' => '1.00', 'folio' => 9]);

        // Contrato: DENTRO de la transacción del servicio llamador. El
        // candado asesor de sqlite es no-op; en pgsql seria
        // pg_advisory_xact_lock retenido hasta el commit de ESA transacción.
        $folio = null;
        $this->db->transactional(function () use ($repo, &$folio): void {
            $folio = $repo->nextFolio('folio', 7001);
        });
        self::assertSame(10, $folio);
        // nextFolio no dejó ninguna transacción abierta propia.
        self::assertFalse($this->db->inTransaction());

        // El folio calculado es consistente con lo ya insertado.
        $repo->insert(['nombre' => 'Cosa 10', 'precio' => '1.00', 'folio' => $folio]);
        $segundo = null;
        $this->db->transactional(function () use ($repo, &$segundo): void {
            $segundo = $repo->nextFolio('folio', 7001);
        });
        self::assertSame(11, $segundo);

        // Tabla sin filas: COALESCE(MAX, 0) + 1 = 1.
        $this->db->execute('CREATE TABLE folios_prueba (numero INT)');
        $repoVacio = new BaseRepository($this->db, new QueryBuilder('sqlite'), 'folios_prueba');
        $vacio = null;
        $this->db->transactional(function () use ($repoVacio, &$vacio): void {
            $vacio = $repoVacio->nextFolio('numero', 7002);
        });
        self::assertSame(1, $vacio);
    }
}
