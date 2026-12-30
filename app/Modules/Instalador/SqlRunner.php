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
 * es posible mediante procesos legales. El uso, copia, modificación o distribución no
 * autorizada está estrictamente prohibida.
 * @version 0.1.0
 * @creation date 2026-12-30
 * @latest edition 2026-12-30
 */

declare(strict_types=1);

namespace Cig\Modules\Instalador;

use Cig\Core\Database\QueryBuilder;
use PDO;
use RuntimeException;
use Throwable;

/**
 * Ejecución de archivos SQL portables (migraciones y semillas) del instalador.
 *
 * Responsabilidades:
 *  - partirSql: dividir un archivo SQL en sentencias por ';', respetando las
 *    cadenas entre comillas simples/dobles y los comentarios de línea '--'.
 *  - traducirDdl: adaptar el DDL al driver destino. Solo SQLite necesita
 *    traducción (DECIMAL(p,s) pasa a VARCHAR, como QueryBuilder::translateDdl,
 *    y las sentencias ALTER TABLE ADD CONSTRAINT se omiten porque SQLite no
 *    las soporta). Si la clase QueryBuilder del núcleo está disponible se usa
 *    su traducción como base; si no, se aplica el espejo local equivalente.
 *  - ejecutarArchivo: ejecutar todas las sentencias de un archivo dentro de
 *    UNA transacción (rollback completo ante error, con archivo, número de
 *    sentencia y línea del fallo). Nota MySQL: el DDL provoca commits
 *    implícitos, por lo que allí la transacción es de mejor esfuerzo.
 *  - ejecutarSemilla: aplicar una semilla con ids fijos de forma idempotente
 *    (si algún id ya existe, se omite el archivo completo).
 */
final class SqlRunner
{
    /**
     * Divide un archivo SQL en sentencias por el separador ';'.
     *
     * Respeta las cadenas entre comillas simples (con escape '' de SQL), los
     * identificadores entre comillas dobles y los comentarios de línea que
     * comienzan con '--'. El texto posterior al último ';' se devuelve como
     * sentencia final aunque no termine en ';' (normalmente son comentarios).
     *
     * @return array<int, string>
     */
    public function partirSql(string $sql): array
    {
        $sentencias = [];
        $actual = '';
        $longitud = strlen($sql);
        $enCadena = false;
        $enIdentificador = false;
        $enComentario = false;
        for ($i = 0; $i < $longitud; $i++) {
            $caracter = $sql[$i];
            $siguiente = $i + 1 < $longitud ? $sql[$i + 1] : '';
            if ($enComentario) {
                $actual .= $caracter;
                if ($caracter === "\n") {
                    $enComentario = false;
                }
                continue;
            }
            if ($enCadena) {
                $actual .= $caracter;
                if ($caracter === "'") {
                    if ($siguiente === "'") {
                        $actual .= $siguiente;
                        $i++;
                    } else {
                        $enCadena = false;
                    }
                }
                continue;
            }
            if ($enIdentificador) {
                $actual .= $caracter;
                if ($caracter === '"') {
                    if ($siguiente === '"') {
                        $actual .= $siguiente;
                        $i++;
                    } else {
                        $enIdentificador = false;
                    }
                }
                continue;
            }
            if ($caracter === '-' && $siguiente === '-') {
                $enComentario = true;
                $actual .= '--';
                $i++;
                continue;
            }
            if ($caracter === "'") {
                $enCadena = true;
                $actual .= $caracter;
                continue;
            }
            if ($caracter === '"') {
                $enIdentificador = true;
                $actual .= $caracter;
                continue;
            }
            if ($caracter === ';') {
                $sentencias[] = $actual;
                $actual = '';
                continue;
            }
            $actual .= $caracter;
        }
        if (trim($actual) !== '') {
            $sentencias[] = $actual;
        }
        return $sentencias;
    }

    /**
     * Quita las líneas de comentario ('--' al inicio de línea) de una sentencia
     * y devuelve el texto restante recortado. Una sentencia que solo contiene
     * comentarios queda como '' (el ejecutador la salta).
     */
    public function limpiarSentencia(string $sentencia): string
    {
        return trim((string) preg_replace('~^[ \t]*--[^\r\n]*$~m', '', $sentencia));
    }

    /**
     * Traduce el DDL de un archivo SQL portable al dialecto del driver.
     *
     * Solo 'sqlite' requiere traducción (pruebas sin servidor):
     *   - DECIMAL(p,s) pasa a VARCHAR (los montos viajan como texto exacto).
     *   - Las sentencias ALTER TABLE ... ADD CONSTRAINT se omiten porque
     *     SQLite no soporta agregar restricciones después de crear la tabla.
     * Para 'mysql' y 'pgsql' el DDL ya es portable y se devuelve sin cambios.
     * Si existe QueryBuilder::translateDdl (núcleo) se usa su resultado como
     * base y el espejo local se aplica después como red de seguridad.
     */
    public function traducirDdl(string $ddl, string $driver): string
    {
        if ($driver !== 'sqlite') {
            return $ddl;
        }
        $traducido = $this->traducirConQueryBuilder($ddl);
        if ($traducido !== null) {
            $ddl = $traducido;
        }
        return $this->espejoSqlite($ddl);
    }

    /**
     * Ejecuta todas las sentencias de un archivo SQL dentro de una transacción.
     *
     * Ante cualquier error hace rollback y lanza RuntimeException con el
     * nombre del archivo, el número de sentencia y la línea aproximada donde
     * falló. Las sentencias que solo contienen comentarios se omiten.
     */
    public function ejecutarArchivo(PDO $pdo, string $ruta): void
    {
        if (!is_file($ruta)) {
            throw new RuntimeException(sprintf('El archivo SQL no existe: %s', basename($ruta)));
        }
        $sql = (string) file_get_contents($ruta);
        if (trim($sql) === '') {
            throw new RuntimeException(sprintf('El archivo SQL está vacío: %s', basename($ruta)));
        }
        $driver = (string) $pdo->getAttribute(PDO::ATTR_DRIVER_NAME);
        $ddl = $this->traducirDdl($sql, $driver);
        $partes = $this->partirSql($ddl);
        $pdo->beginTransaction();
        try {
            $numero = 0;
            $desplazamiento = 0;
            foreach ($partes as $parte) {
                $inicio = $desplazamiento;
                $desplazamiento += strlen($parte) + 1;
                $sentencia = $this->limpiarSentencia($parte);
                if ($sentencia === '') {
                    continue;
                }
                $numero++;
                $linea = substr_count(substr($ddl, 0, $inicio), "\n") + 1;
                try {
                    $pdo->exec($sentencia);
                } catch (Throwable $e) {
                    throw new RuntimeException(sprintf(
                        'Error en %s, sentencia %d (línea %d): %s',
                        basename($ruta),
                        $numero,
                        $linea,
                        $e->getMessage()
                    ), 0, $e);
                }
            }
            if ($numero === 0) {
                throw new RuntimeException(sprintf('El archivo SQL no contiene sentencias: %s', basename($ruta)));
            }
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $e;
        }
        // MySQL ejecuta el DDL con commit implícito: la transacción puede ya
        // no estar activa y commit() lanzaría una excepción engañosa.
        if ($pdo->inTransaction()) {
            $pdo->commit();
        }
    }

    /**
     * Indica si una semilla ya fue aplicada: verifica si alguno de los ids
     * literales (primer valor de cada INSERT) ya existe en su tabla.
     *
     * Los nombres de tabla provienen de los archivos semilla del propio
     * repositorio, por lo que interpolan de forma segura en la consulta.
     */
    public function semillaYaAplicada(PDO $pdo, string $ruta): bool
    {
        if (!is_file($ruta)) {
            throw new RuntimeException(sprintf('El archivo de semilla no existe: %s', basename($ruta)));
        }
        $sql = (string) file_get_contents($ruta);
        $coincidencias = (int) preg_match_all(
            "~INSERT\s+INTO\s+([a-z_][a-z0-9_]*)\s*\([^)]*\)\s*VALUES\s*\(\s*'([0-9a-fA-F]{24})'~i",
            $sql,
            $pares,
            PREG_SET_ORDER
        );
        if ($coincidencias === 0) {
            return false;
        }
        foreach ($pares as $par) {
            $consulta = $pdo->prepare('SELECT COUNT(*) FROM ' . $par[1] . ' WHERE id = :id');
            $consulta->execute([':id' => $par[2]]);
            if ((int) $consulta->fetchColumn() > 0) {
                return true;
            }
        }
        return false;
    }

    /**
     * Aplica un archivo de semilla de forma idempotente.
     *
     * @return bool TRUE si se aplicó ahora, FALSE si se omitió porque ya
     *              existían filas con sus ids fijos.
     */
    public function ejecutarSemilla(PDO $pdo, string $ruta): bool
    {
        if ($this->semillaYaAplicada($pdo, $ruta)) {
            return false;
        }
        $this->ejecutarArchivo($pdo, $ruta);
        return true;
    }

    /**
     * Espejo local de QueryBuilder::translateDdl para SQLite.
     *
     * Se mantiene sincronizado con la traducción documentada del núcleo
     * (DECIMAL(p,s) a VARCHAR) y además neutraliza las sentencias
     * ALTER TABLE ADD CONSTRAINT, que SQLite no sabe ejecutar.
     */
    private function espejoSqlite(string $ddl): string
    {
        $ddl = (string) preg_replace(
            '~\bALTER\s+TABLE\b[^;]*?\bADD\s+CONSTRAINT\b[^;]*;~is',
            "\n-- SqlRunner: ALTER TABLE ADD CONSTRAINT omitido en SQLite\n",
            $ddl
        );
        $ddl = (string) preg_replace(
            '~\bDECIMAL\s*\(\s*\d+\s*,\s*\d+\s*\)~i',
            'VARCHAR',
            $ddl
        );
        return $ddl;
    }

    /**
     * Intenta traducir con QueryBuilder::translateDdl del núcleo si la clase
     * existe (otro componente la provee). Devuelve null si no está disponible
     * o si falla, para usar el espejo local en su lugar.
     */
    private function traducirConQueryBuilder(string $ddl): ?string
    {
        if (!class_exists(QueryBuilder::class)) {
            return null;
        }
        try {
            $reflexion = new \ReflectionMethod(QueryBuilder::class, 'translateDdl');
            $argumentos = count($reflexion->getParameters()) >= 2 ? [$ddl, 'sqlite'] : [$ddl];
            if ($reflexion->isStatic()) {
                $resultado = $reflexion->invoke(null, ...$argumentos);
            } else {
                $resultado = $reflexion->invoke($this->instanciarQueryBuilder(), ...$argumentos);
            }
            return is_string($resultado) && $resultado !== '' ? $resultado : null;
        } catch (Throwable) {
            return null;
        }
    }

    /**
     * Instancia QueryBuilder con driver sqlite para la traducción de DDL de
     * pruebas: su constructor acepta el driver como primer parámetro y el
     * resto son opcionales. Si el constructor exigiera otra dependencia, se
     * lanza una excepción y el llamador cae al espejo local.
     */
    private function instanciarQueryBuilder(): QueryBuilder
    {
        $reflexionClase = new \ReflectionClass(QueryBuilder::class);
        $constructor = $reflexionClase->getConstructor();
        $argumentos = [];
        if ($constructor !== null) {
            foreach ($constructor->getParameters() as $parametro) {
                if ($parametro->isOptional()) {
                    break;
                }
                $tipo = $parametro->getType();
                $nombreTipo = $tipo instanceof \ReflectionNamedType ? $tipo->getName() : '';
                if ($nombreTipo === 'string' || $nombreTipo === '') {
                    $argumentos[] = 'sqlite';
                    continue;
                }
                throw new RuntimeException('El constructor de QueryBuilder no es compatible con la traducción de DDL del instalador.');
            }
        }
        return $reflexionClase->newInstanceArgs($argumentos);
    }
}
