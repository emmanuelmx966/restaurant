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

namespace Cig\Tests\Unit\Install;

use Cig\Modules\Instalador\SqlRunner;
use PHPUnit\Framework\TestCase;

/**
 * Verificación estática (sin base de datos) de las migraciones SQL portables
 * y de la semilla: orden de archivos, encabezado legal, portabilidad ANSI,
 * sentencias terminadas, tablas exactas del modelo de datos y FKs que solo
 * apuntan a tablas ya creadas en el orden de ejecución.
 */
final class SqlFilesTest extends TestCase
{
    /** Orden exacto de ejecución (alfabético) de las 14 migraciones. */
    private const MIGRACIONES = [
        '001_identidad.sql',
        '002_sistema.sql',
        '003_catalogo.sql',
        '004_caja.sql',
        '005_ventas.sql',
        '006_auditoria.sql',
        '007_mesas.sql',
        '008_clientes.sql',
        '009_turnos.sql',
        '010_compras.sql',
        '011_inventario.sql',
        '012_promociones.sql',
        '013_pedidos.sql',
        '014_reportes.sql',
    ];

    /**
     * Las 54 tablas del modelo de datos (DEVELOPMENT.md §6), en el orden exacto
     * de creación dentro de las migraciones. Conteo documentado por archivo:
     * 001: 7, 002: 2, 003: 7, 004: 2, 005: 5, 006: 1, 007: 5, 008: 5,
     * 009: 4, 010: 5, 011: 5, 012: 2, 013: 3, 014: 1. Total: 54 tablas.
     * (La lista de la orden sumaba 53 porque contaba 2 tablas en 013_pedidos;
     * son 3: pedidos, items_pedido e integraciones_delivery.)
     */
    private const TABLAS = [
        'puestos', 'departamentos', 'empleados', 'usuarios', 'intentos_login', 'mfa_config', 'user_mfa',
        'configuracion', 'migrations_log',
        'categorias', 'productos', 'variantes', 'grupos_modificador', 'modificadores', 'recetas', 'ingredientes_receta',
        'cierres_caja', 'gastos_operativos',
        'ventas', 'items_venta', 'modificadores_aplicados_venta', 'pagos_venta', 'descuentos_aplicados',
        'registro_auditoria',
        'zonas_mesa', 'mesas', 'reservas', 'reserva_mesa', 'comensales',
        'clientes', 'historial_clientes', 'programas_lealtad', 'recompensas', 'recompensas_redimidas',
        'turnos', 'asistencias', 'propinas', 'configuracion_propinas',
        'proveedores', 'ordenes_compra', 'items_orden_compra', 'recepciones_mercancia', 'cuentas_por_pagar',
        'almacenes', 'movimientos_inventario', 'mermas', 'transferencias_inventario', 'ajustes_inventario',
        'promociones', 'reglas_promocion',
        'pedidos', 'items_pedido', 'integraciones_delivery',
        'reportes',
    ];

    /**
     * Construcciones prohibidas por la convención de portabilidad (MySQL y
     * PostgreSQL): nada de AUTO_INCREMENT, SERIAL, ENGINE=, ON CONFLICT,
     * RETURNING, ENUM nativo, JSON, USING ni IF NOT EXISTS.
     */
    private const PROHIBIDAS = [
        'AUTO_INCREMENT',
        'SERIAL',
        'ENGINE=',
        'ON CONFLICT',
        'RETURNING',
        'ENUM(',
        'JSON',
        'USING',
        'IF NOT EXISTS',
    ];

    private static function dirMigraciones(): string
    {
        return dirname(__DIR__, 3) . '/database/migrations';
    }

    private static function dirSemillas(): string
    {
        return dirname(__DIR__, 3) . '/database/seeds';
    }

    /** @return array<int, string> rutas de las 14 migraciones en orden alfabético. */
    private static function rutasMigraciones(): array
    {
        $rutas = [];
        foreach (self::MIGRACIONES as $nombre) {
            $rutas[] = self::dirMigraciones() . '/' . $nombre;
        }
        return $rutas;
    }

    /** Migraciones más semilla: todos los archivos SQL verificados. */
    private static function archivosSql(): array
    {
        $archivos = self::rutasMigraciones();
        $archivos[] = self::dirSemillas() . '/001_seed.sql';
        return $archivos;
    }

    public function testExistenLosCatorceArchivosEnOrdenAlfabetico(): void
    {
        self::assertDirectoryExists(self::dirMigraciones());
        $encontrados = [];
        foreach (scandir(self::dirMigraciones()) ?: [] as $nombre) {
            if (str_ends_with($nombre, '.sql')) {
                $encontrados[] = $nombre;
            }
        }
        sort($encontrados);
        self::assertSame(self::MIGRACIONES, $encontrados, 'Los archivos de migración deben ser exactamente los 14 esperados en orden alfabético.');
    }

    public function testArchivosConEncabezadoLegalSql(): void
    {
        foreach (self::archivosSql() as $ruta) {
            $contenido = (string) file_get_contents($ruta);
            self::assertStringStartsWith('-- CIG RESTAURANT - Sistema de Gestión Integral', $contenido, $ruta);
            self::assertStringContainsString('-- Copyright (c) 2026-Emmanuel Caballero De La Rosa. Todos los derechos reservados.', $contenido, $ruta);
            self::assertStringContainsString('-- @version 0.1.0', $contenido, $ruta);
            self::assertStringContainsString('-- @creation date 2026-12-30', $contenido, $ruta);
            self::assertStringContainsString('-- @latest edition 2026-12-30', $contenido, $ruta);
        }
    }

    public function testSinConstruccionesNoPortables(): void
    {
        foreach (self::archivosSql() as $ruta) {
            $sinComentarios = self::quitarComentarios((string) file_get_contents($ruta));
            foreach (self::PROHIBIDAS as $prohibida) {
                self::assertDoesNotMatchRegularExpression(
                    '~' . preg_quote($prohibida, '~') . '~i',
                    $sinComentarios,
                    sprintf('%s contiene la construcción prohibida "%s".', basename($ruta), $prohibida)
                );
            }
        }
    }

    public function testTodaSentenciaTerminaEnPuntoYComa(): void
    {
        $runner = new SqlRunner();
        foreach (self::archivosSql() as $ruta) {
            $partes = $runner->partirSql((string) file_get_contents($ruta));
            self::assertNotEmpty($partes, $ruta);
            $ultima = $runner->limpiarSentencia((string) array_pop($partes));
            self::assertSame(
                '',
                $ultima,
                sprintf('La última sentencia de %s no termina en punto y coma (o hay texto suelto al final del archivo).', basename($ruta))
            );
            foreach ($partes as $indice => $parte) {
                self::assertNotSame(
                    '',
                    $runner->limpiarSentencia($parte),
                    sprintf('La sentencia %d de %s está vacía (¿punto y coma duplicado?).', $indice + 1, basename($ruta))
                );
            }
        }
    }

    public function testLasMigracionesTerminanConSuComentarioDeCierre(): void
    {
        foreach (self::rutasMigraciones() as $ruta) {
            $nombre = basename($ruta);
            $numero = substr($nombre, 0, 3);
            self::assertStringContainsString('-- Fin de la migración ' . $numero, (string) file_get_contents($ruta), $ruta);
        }
    }

    public function testTablasCreadasCoincidenConElModeloDeDatos(): void
    {
        $creadas = [];
        $runner = new SqlRunner();
        foreach (self::rutasMigraciones() as $ruta) {
            foreach ($runner->partirSql((string) file_get_contents($ruta)) as $parte) {
                $sentencia = $runner->limpiarSentencia($parte);
                if (preg_match('~\bCREATE\s+TABLE\s+([a-z_][a-z0-9_]*)\s*\(~i', $sentencia, $coincidencia) === 1) {
                    $creadas[] = strtolower($coincidencia[1]);
                }
            }
        }
        self::assertCount(54, $creadas, 'El modelo de datos define exactamente 54 tablas.');
        self::assertSame(self::TABLAS, $creadas, 'Las tablas creadas deben coincidir en nombre y orden con la lista de DEVELOPMENT.md §6.');
    }

    /**
     * Cada FK (y cada ALTER TABLE) solo puede referirse a tablas creadas ANTES
     * en el orden de ejecución: dentro de la misma migración, la tabla destino
     * debe aparecer en una sentencia previa (las tres FK diferidas de ventas y
     * descuentos_aplicados se agregan con ALTER TABLE al final de las
     * migraciones 007, 008 y 012, cuando sus tablas destino ya existen).
     */
    public function testCadaFkReferenciaUnaTablaYaCreada(): void
    {
        $creadas = [];
        $runner = new SqlRunner();
        foreach (self::rutasMigraciones() as $ruta) {
            foreach ($runner->partirSql((string) file_get_contents($ruta)) as $parte) {
                $sentencia = $runner->limpiarSentencia($parte);
                if ($sentencia === '') {
                    continue;
                }
                preg_match_all('~\bREFERENCES\s+([a-z_][a-z0-9_]*)~i', $sentencia, $referencias);
                foreach ($referencias[1] as $referencia) {
                    self::assertContains(
                        strtolower($referencia),
                        $creadas,
                        sprintf('La FK hacia "%s" aparece antes de crear esa tabla (en %s).', $referencia, basename($ruta))
                    );
                }
                if (preg_match('~\bALTER\s+TABLE\s+([a-z_][a-z0-9_]*)~i', $sentencia, $alterada) === 1) {
                    self::assertContains(
                        strtolower($alterada[1]),
                        $creadas,
                        sprintf('El ALTER TABLE sobre "%s" aparece antes de crear esa tabla (en %s).', $alterada[1], basename($ruta))
                    );
                }
                if (preg_match('~\bCREATE\s+TABLE\s+([a-z_][a-z0-9_]*)\s*\(~i', $sentencia, $creada) === 1) {
                    $creadas[] = strtolower($creada[1]);
                }
            }
        }
        self::assertCount(54, $creadas);
    }

    public function testSemillaConIdsHexadecimalesUnicos(): void
    {
        $ruta = self::dirSemillas() . '/001_seed.sql';
        self::assertFileExists($ruta);
        $contenido = (string) file_get_contents($ruta);
        $coincidencias = (int) preg_match_all(
            "~INSERT\s+INTO\s+([a-z_][a-z0-9_]*)\s*\([^)]*\)\s*VALUES\s*\(\s*'([0-9a-f]{24})'~i",
            $contenido,
            $pares,
            PREG_SET_ORDER
        );
        self::assertSame(15, $coincidencias, 'La semilla debe insertar exactamente 15 filas con id literal.');
        $ids = [];
        foreach ($pares as $par) {
            $ids[] = $par[2];
            self::assertMatchesRegularExpression('~^[0-9a-f]{24}$~', $par[2], 'Todo id de semilla son 24 caracteres hexadecimales.');
        }
        self::assertCount(15, array_unique($ids), 'Los ids de la semilla no se repiten.');
        $tablas = array_map('strtolower', array_column($pares, 1));
        sort($tablas);
        self::assertSame(
            ['almacenes', 'configuracion', 'departamentos', 'mfa_config', 'mfa_config', 'mfa_config', 'mfa_config', 'mfa_config', 'programas_lealtad', 'puestos', 'recompensas', 'recompensas', 'zonas_mesa', 'zonas_mesa', 'zonas_mesa'],
            $tablas,
            'Tablas sembradas: 5 mfa_config, 1 almacén, 1 configuracion, 1 puesto, 1 departamento, 3 zonas_mesa, 1 programa, 2 recompensas (15 filas).'
        );
        self::assertSame(5, preg_match_all('~^INSERT INTO mfa_config~im', $contenido), 'Política MFA para los 5 roles.');
        self::assertStringContainsString("'sistema_instalado_en'", $contenido, 'La clave sistema_instalado_en queda sembrada vacía para el instalador.');
        self::assertStringContainsString("'Puntos CIG'", $contenido);
    }

    /** Quita las líneas de comentario '--' completas (el resto queda igual). */
    private static function quitarComentarios(string $sql): string
    {
        return (string) preg_replace('~^[ \t]*--[^\r\n]*$~m', '', $sql);
    }
}
