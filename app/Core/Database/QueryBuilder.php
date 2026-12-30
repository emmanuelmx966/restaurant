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

use DateTimeImmutable;
use DateTimeZone;
use InvalidArgumentException;
use RuntimeException;
use Throwable;

/**
 * Generador de SQL dialectal. NUNCA ejecuta: devuelve siempre el par
 * [sql, params] para que la ejecución pase por DatabaseInterface con
 * sentencias preparadas. Punto único donde viven las diferencias
 * mysql/pgsql/sqlite (DEVELOPMENT.md seccion 8).
 *
 * Convención de parámetros nombrados:
 * - WHERE: :w0, :w1, ... (IN expande a :wN_0, :wN_1, ...)
 * - INSERT: :i0, :i1, ...
 * - UPDATE: :u0, :u1, ... para SET y :w0, :w1, ... para WHERE.
 */
final class QueryBuilder
{
    /**
     * Segundos de espera de GET_LOCK en MySQL. Constante técnica del
     * protocolo de folios (no un valor de negocio: fija cuánto debe
     * bloquear un llamador antes de declarar contienda).
     */
    private const MYSQL_LOCK_TIMEOUT = 5;

    /** Prefijo de los candados asesores de MySQL en el espacio de nombres global. */
    private const MYSQL_LOCK_PREFIX = 'cig_';

    /**
     * @param string             $driver Driver objetivo: 'mysql'|'pgsql'|'sqlite'
     * @param DatabaseInterface|null $db  Conexión opcional; la exigen
     *                                    advisoryLock()/advisoryUnlock() en
     *                                    mysql y pgsql (sqlite es no-op)
     */
    public function __construct(
        private readonly string $driver,
        private readonly ?DatabaseInterface $db = null
    ) {
        if (!in_array($this->driver, ['mysql', 'pgsql', 'sqlite'], true)) {
            throw new InvalidArgumentException(sprintf(
                'Driver no soportado por QueryBuilder: "%s" (soportados: mysql, pgsql, sqlite).',
                $this->driver
            ));
        }
    }

    public function driver(): string
    {
        return $this->driver;
    }

    /**
     * Identificador citado para el driver. mysql usa comillas invertidas;
     * pgsql/sqlite comillas dobles (estándar SQL). El caracter interno se
     * duplica, de modo que un identificador hostil nunca escapa de la cita.
     */
    private function quoteIdentifier(string $name): string
    {
        if ($name === '') {
            throw new InvalidArgumentException('El identificador no puede estar vacío.');
        }
        if ($this->driver === 'mysql') {
            return '`' . str_replace('`', '``', $name) . '`';
        }
        return '"' . str_replace('"', '""', $name) . '"';
    }

    /**
     * Separa la clave de $where en [columna, operador]. Sin operador
     * explícito se asume igualdad.
     *
     * @return array{0: string, 1: string}
     */
    private function parseCondition(string $key): array
    {
        if (preg_match('/^(.+?)\s+(IS NOT|IS|LIKE|IN|>=|<=|!=|>|<)$/i', $key, $matches) === 1) {
            return [trim($matches[1]), strtoupper($matches[2])];
        }
        return [trim($key), '='];
    }

    /**
     * Construye el fragmento WHERE (sin la palabra clave) y sus parámetros.
     *
     * Formatos aceptados:
     * - 'col' => valor       igualdad
     * - 'col >=' => v        tambien '<=', '>', '<', '!='
     * - 'col LIKE' => v      LIKE tal cual (el patrón lo arma el llamador)
     * - 'col IN' => array    expansion a :wN_0, :wN_1, ...
     * - 'col IS' => null     col IS NULL
     * - 'col IS NOT' => null col IS NOT NULL
     *
     * @param array<string, mixed> $where
     * @return array{0: string, 1: array<string, mixed>}
     */
    private function buildWhere(array $where): array
    {
        if ($where === []) {
            return ['', []];
        }

        $condiciones = [];
        $params = [];
        // El indice numera solo las condiciones que GENERAN parámetros:
        // IS NULL / IS NOT NULL no consumen nombre (ver pruebas).
        $indice = 0;

        foreach ($where as $clave => $valor) {
            [$columna, $operador] = $this->parseCondition((string) $clave);
            $cita = $this->quoteIdentifier($columna);

            if ($operador === 'IS' || $operador === 'IS NOT') {
                if ($valor !== null) {
                    throw new InvalidArgumentException(sprintf(
                        'El operador "%s" de la columna "%s" exige el valor null.',
                        $operador,
                        $columna
                    ));
                }
                $condiciones[] = sprintf('%s %s NULL', $cita, $operador);
                continue;
            }

            $nombre = 'w' . $indice++;

            if ($operador === 'IN') {
                if (!is_array($valor) || $valor === []) {
                    throw new InvalidArgumentException(sprintf(
                        'El operador IN de la columna "%s" exige un array no vacío.',
                        $columna
                    ));
                }
                $placeholders = [];
                foreach (array_values($valor) as $i => $item) {
                    $nombreItem = sprintf('%s_%d', $nombre, $i);
                    $placeholders[] = ':' . $nombreItem;
                    $params[$nombreItem] = $item;
                }
                $condiciones[] = sprintf('%s IN (%s)', $cita, implode(', ', $placeholders));
                continue;
            }

            $condiciones[] = sprintf('%s %s :%s', $cita, $operador, $nombre);
            $params[$nombre] = $valor;
        }

        return [implode(' AND ', $condiciones), $params];
    }

    /**
     * SELECT con where dialectal, orden y paginación.
     *
     * @param array<int, string> $columns  ['*'] o lista de columnas
     * @param array<string, mixed> $where  ver buildWhere()
     * @param array<string, string>|null $orderBy ['col' => 'ASC'|'DESC']
     * @return array{0: string, 1: array<string, mixed>} [sql, params]
     */
    public function select(
        string $table,
        array $columns = ['*'],
        array $where = [],
        ?array $orderBy = null,
        ?int $limit = null,
        ?int $offset = null
    ): array {
        if ($columns === []) {
            $columns = ['*'];
        }

        $partes = [];
        foreach ($columns as $columna) {
            $columna = trim((string) $columna);
            if ($columna === '') {
                throw new InvalidArgumentException('Las columnas del SELECT no pueden estar vacías.');
            }
            $partes[] = $columna === '*' ? '*' : $this->quoteIdentifier($columna);
        }

        $sql = sprintf('SELECT %s FROM %s', implode(', ', $partes), $this->quoteIdentifier($table));

        [$whereSql, $params] = $this->buildWhere($where);
        if ($whereSql !== '') {
            $sql .= ' WHERE ' . $whereSql;
        }

        if ($orderBy !== null && $orderBy !== []) {
            $orden = [];
            foreach ($orderBy as $columna => $direccion) {
                $direccion = strtoupper(trim((string) $direccion));
                if ($direccion !== 'ASC' && $direccion !== 'DESC') {
                    throw new InvalidArgumentException(sprintf(
                        'Dirección de orden inválida para "%s": "%s" (use ASC o DESC).',
                        $columna,
                        $direccion
                    ));
                }
                $orden[] = sprintf('%s %s', $this->quoteIdentifier((string) $columna), $direccion);
            }
            $sql .= ' ORDER BY ' . implode(', ', $orden);
        }

        $sql .= $this->limitClause($limit, $offset);

        return [$sql, $params];
    }

    /**
     * INSERT de una fila.
     *
     * @param array<string, mixed> $data columna => valor
     * @return array{0: string, 1: array<string, mixed>}
     */
    public function insert(string $table, array $data): array
    {
        if ($data === []) {
            throw new InvalidArgumentException('insert() requiere al menos una columna.');
        }

        $columnas = [];
        $placeholders = [];
        $params = [];
        foreach ($data as $columna => $valor) {
            $nombre = 'i' . count($params);
            $columnas[] = $this->quoteIdentifier((string) $columna);
            $placeholders[] = ':' . $nombre;
            $params[$nombre] = $valor;
        }

        $sql = sprintf(
            'INSERT INTO %s (%s) VALUES (%s)',
            $this->quoteIdentifier($table),
            implode(', ', $columnas),
            implode(', ', $placeholders)
        );

        return [$sql, $params];
    }

    /**
     * UPDATE con SET (:uN) y WHERE (:wN).
     *
     * Guarda obligatoria: $where no puede estar vacío. Un UPDATE sin WHERE
     * reescribiría TODA la tabla; si algún día se necesita, el servicio debe
     * escribir el SQL explícito (auditable) en lugar de usar este método.
     *
     * @param array<string, mixed> $data
     * @param array<string, mixed> $where
     * @return array{0: string, 1: array<string, mixed>}
     */
    public function update(string $table, array $data, array $where): array
    {
        if ($data === []) {
            throw new InvalidArgumentException('update() requiere al menos una columna.');
        }

        $set = [];
        $params = [];
        foreach ($data as $columna => $valor) {
            $nombre = 'u' . count($params);
            $set[] = sprintf('%s = :%s', $this->quoteIdentifier((string) $columna), $nombre);
            $params[$nombre] = $valor;
        }

        [$whereSql, $whereParams] = $this->buildWhere($where);
        if ($whereSql === '') {
            throw new InvalidArgumentException('update() exige condiciones WHERE.');
        }

        $sql = sprintf('UPDATE %s SET %s WHERE %s', $this->quoteIdentifier($table), implode(', ', $set), $whereSql);

        return [$sql, $params + $whereParams];
    }

    /**
     * DELETE con WHERE obligatorio (misma guarda que update()).
     *
     * @param array<string, mixed> $where
     * @return array{0: string, 1: array<string, mixed>}
     */
    public function delete(string $table, array $where): array
    {
        [$whereSql, $params] = $this->buildWhere($where);
        if ($whereSql === '') {
            throw new InvalidArgumentException('delete() exige condiciones WHERE.');
        }
        return [sprintf('DELETE FROM %s WHERE %s', $this->quoteIdentifier($table), $whereSql), $params];
    }

    /**
     * SELECT COUNT(*) con where opcional.
     *
     * @param array<string, mixed> $where
     * @return array{0: string, 1: array<string, mixed>}
     */
    public function count(string $table, array $where = []): array
    {
        [$whereSql, $params] = $this->buildWhere($where);
        $sql = sprintf('SELECT COUNT(*) FROM %s', $this->quoteIdentifier($table));
        if ($whereSql !== '') {
            $sql .= ' WHERE ' . $whereSql;
        }
        return [$sql, $params];
    }

    /**
     * Punto único del dialecto de paginación. mysql, sqlite y pgsql aceptan
     * "LIMIT n OFFSET m"; si un driver futuro exigiera otra sintaxis (p.ej.
     * FETCH FIRST), ESTE es el único método que habría que adaptar.
     *
     * Devuelve '' o un fragmento con espacio inicial listo para concatenar.
     */
    public function limitClause(?int $limit, ?int $offset): string
    {
        if ($limit === null && $offset === null) {
            return '';
        }
        if ($limit === null) {
            // En los tres dialectos OFFSET sin LIMIT es inválido.
            throw new InvalidArgumentException('OFFSET requiere LIMIT en los dialectos mysql/pgsql/sqlite.');
        }
        if ($limit < 0) {
            throw new InvalidArgumentException('LIMIT no acepta valores negativos.');
        }
        if ($offset !== null && $offset < 0) {
            throw new InvalidArgumentException('OFFSET no acepta valores negativos.');
        }
        if ($offset === null) {
            return sprintf(' LIMIT %d', $limit);
        }
        return sprintf(' LIMIT %d OFFSET %d', $limit, $offset);
    }

    /**
     * Condición de búsqueda insensible a mayúsculas, CON el parámetro nombrado
     * incluido (el llamador arma el patrón: '%texto%').
     *
     * pgsql tiene ILIKE nativo; mysql/sqlite emulan aplicando UPPER() a ambos
     * lados (columna y patrón).
     */
    public function ilike(string $column, string $paramName): string
    {
        $cita = $this->quoteIdentifier($column);
        $parametro = ':' . ltrim($paramName, ':');
        if ($this->driver === 'pgsql') {
            return sprintf('%s ILIKE %s', $cita, $parametro);
        }
        return sprintf('UPPER(%s) LIKE UPPER(%s)', $cita, $parametro);
    }

    /**
     * Expresión de "ahora" portable en los tres drivers. Usada en SQL que
     * debe evaluar el PROPIO motor (DEFAULT, comparaciones de vigencia).
     */
    public function now(): string
    {
        return 'CURRENT_TIMESTAMP';
    }

    /**
     * Expresión que trunca una columna TIMESTAMP a FECHA en la zona horaria
     * del sistema (config app.timezone); agrupa ventas del "dia local".
     *
     * - mysql: CONVERT_TZ desde UTC (requiere las tablas de zona horaria
     *   cargadas en el servidor).
     * - pgsql: doble AT TIME ZONE sobre timestamp.
     * - sqlite: el offset horario se calcula EN PHP con DateTimeZone y se
     *   inyecta como modificador de date(). Aproximación sin DST (usa el
     *   offset vigente AHORA): suficiente para las pruebas que usan este
     *   driver; producción (mysql/pgsql) sí respetaría el DST histórico.
     *
     * La zona NO es un parámetro preparado (va dentro de la expresión), por
     * lo que se valida contra una lista blanca de caracteres.
     */
    public function dateInTimezone(string $column, string $tz): string
    {
        if (preg_match('/^[A-Za-z0-9_+\-\/]+$/', $tz) !== 1) {
            // Guardia de inyección: la zona se interpola en el SQL.
            throw new InvalidArgumentException(sprintf('Zona horaria inválida: "%s".', $tz));
        }

        $cita = $this->quoteIdentifier($column);

        if ($this->driver === 'mysql') {
            return sprintf("DATE(CONVERT_TZ(%s, '+00:00', '%s'))", $cita, $tz);
        }
        if ($this->driver === 'pgsql') {
            return sprintf("((%s)::timestamp AT TIME ZONE 'UTC' AT TIME ZONE '%s')::date", $cita, $tz);
        }

        // sqlite: offset calculado en PHP y aplicado como modificador de
        // minutos ('±NNN minutes'), formato que TODA compilacion de SQLite
        // acepta (el modificador de zona '±HH:MM' depende de zoneinfo y
        // devuelve NULL en builds sin el).
        try {
            $zona = new DateTimeZone($tz);
        } catch (Throwable) {
            throw new InvalidArgumentException(sprintf('Zona horaria desconocida: "%s".', $tz));
        }
        $segundos = $zona->getOffset(new DateTimeImmutable('now', new DateTimeZone('UTC')));
        $minutos = intdiv($segundos, 60);

        return sprintf("date(%s, '%+d minutes')", $cita, $minutos);
    }

    /**
     * Candado asesor para la generación de folios (numero_venta, ...).
     *
     * - mysql: GET_LOCK('cig_{key}', 5); se verifica que se haya obtenido.
     * - pgsql: pg_advisory_xact_lock({key}), EXIGE transacción activa (se
     *   libera sola en el commit/rollback de la transacción propietaria).
     * - sqlite: no-op (pruebas de un solo proceso).
     */
    public function advisoryLock(int $key): void
    {
        if ($this->driver === 'sqlite') {
            return;
        }
        if ($this->db === null) {
            throw new RuntimeException('advisoryLock() requiere una DatabaseInterface inyectada en QueryBuilder.');
        }

        if ($this->driver === 'mysql') {
            $fila = $this->db->queryOne('SELECT GET_LOCK(:nombre, :espera) AS obtenido', [
                'nombre' => self::MYSQL_LOCK_PREFIX . $key,
                'espera' => self::MYSQL_LOCK_TIMEOUT,
            ]);
            if ((int) ($fila['obtenido'] ?? 0) !== 1) {
                throw new RuntimeException(sprintf(
                    'No se obtuvo el candado asesor mysql "%s%d" en %d segundos.',
                    self::MYSQL_LOCK_PREFIX,
                    $key,
                    self::MYSQL_LOCK_TIMEOUT
                ));
            }
            return;
        }

        // pgsql: candado ligado a la transacción.
        if (!$this->db->inTransaction()) {
            throw new RuntimeException(
                'pg_advisory_xact_lock requiere una transacción activa (úsela dentro de transactional()).'
            );
        }
        $this->db->execute(sprintf('SELECT pg_advisory_xact_lock(%d)', $key));
    }

    /**
     * Liberación del candado asesor.
     *
     * - mysql: RELEASE_LOCK verificado.
     * - pgsql: no-op documentado; pg_advisory_xact_lock se libera
     *   automáticamente al terminar la transacción propietaria.
     * - sqlite: no-op.
     */
    public function advisoryUnlock(int $key): void
    {
        if ($this->driver === 'sqlite') {
            return;
        }
        if ($this->db === null) {
            throw new RuntimeException('advisoryUnlock() requiere una DatabaseInterface inyectada en QueryBuilder.');
        }
        if ($this->driver === 'pgsql') {
            return;
        }

        $fila = $this->db->queryOne('SELECT RELEASE_LOCK(:nombre) AS liberado', [
            'nombre' => self::MYSQL_LOCK_PREFIX . $key,
        ]);
        if ((int) ($fila['liberado'] ?? 0) !== 1) {
            throw new RuntimeException(sprintf(
                'No se liberó el candado asesor mysql "%s%d".',
                self::MYSQL_LOCK_PREFIX,
                $key
            ));
        }
    }

    /**
     * Traducción de DDL SOLO para sqlite: DECIMAL(p,s) pasa a VARCHAR(p+s+3).
     * SQLite no tiene decimal exacto y su afinidad NUMERIC degradaría '123.50'
     * a REAL 123.5; almacenado como TEXTO la precisión de BCMath se conserva
     * (ver tests/Integration/Database/SqliteDatabaseTest.php).
     *
     * La aritmética p+s+3 es de ANCHOS DE TIPO DDL, no de montos: no aplica
     * la prohibición de operadores en cálculo monetario.
     */
    public function translateDdl(string $ddl): string
    {
        if ($this->driver !== 'sqlite') {
            return $ddl;
        }

        return (string) preg_replace_callback(
            '/DECIMAL\s*\(\s*(\d+)\s*,\s*(\d+)\s*\)/i',
            static function (array $coincidencias): string {
                return sprintf('VARCHAR(%d)', ((int) $coincidencias[1]) + ((int) $coincidencias[2]) + 3);
            },
            $ddl
        );
    }
}
