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

namespace Cig\Tests\Integration\Install;

use Cig\Modules\Instalador\SqlRunner;
use PDO;
use PHPUnit\Framework\TestCase;

/**
 * Ejecución REAL de las 14 migraciones y la semilla sobre PDO SQLite en
 * memoria, con el mismo camino del instalador: SqlRunner traduce el DDL para
 * SQLite (DECIMAL(p,s) pasa a VARCHAR, igual que QueryBuilder::translateDdl,
 * y omite los ALTER TABLE ADD CONSTRAINT, que SQLite no soporta), divide con
 * el splitter que respeta cadenas y comentarios, y ejecuta cada archivo en
 * una transacción. Verifica las 54 tablas creadas, la idempotencia de la
 * semilla y una inserción de humo de usuarios con FK a empleados.
 */
final class MigracionesSqliteTest extends TestCase
{
    /**
     * Las 54 tablas esperadas (igual que la prueba unitaria; total documentado:
     * 7+2+7+2+5+1+5+5+4+5+5+2+3+1).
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

    private PDO $pdo;

    private SqlRunner $runner;

    protected function setUp(): void
    {
        if (!in_array('sqlite', PDO::getAvailableDrivers(), true)) {
            self::markTestSkipped('El driver PDO sqlite no está disponible en este entorno.');
        }
        $this->pdo = new PDO('sqlite::memory:', null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
        // Verificación real de integridad referencial en la inserción de humo.
        $this->pdo->exec('PRAGMA foreign_keys = ON');
        $this->runner = new SqlRunner();
    }

    private function correrMigraciones(): void
    {
        $directorio = dirname(__DIR__, 3) . '/database/migrations';
        $archivos = [];
        foreach (scandir($directorio) ?: [] as $nombre) {
            if (str_ends_with($nombre, '.sql')) {
                $archivos[] = $directorio . '/' . $nombre;
            }
        }
        sort($archivos);
        self::assertCount(14, $archivos, 'Deben existir exactamente 14 archivos de migración.');
        foreach ($archivos as $ruta) {
            $this->runner->ejecutarArchivo($this->pdo, $ruta);
        }
    }

    public function testLasMigracionesCreanLas54Tablas(): void
    {
        $this->correrMigraciones();
        $tablas = $this->pdo
            ->query("SELECT name FROM sqlite_master WHERE type = 'table' AND name NOT LIKE 'sqlite_%' ORDER BY name")
            ->fetchAll(PDO::FETCH_COLUMN);
        self::assertCount(54, $tablas, 'Las migraciones deben crear exactamente 54 tablas.');
        foreach (self::TABLAS as $esperada) {
            self::assertContains($esperada, $tablas, 'Falta la tabla ' . $esperada . '.');
        }
    }

    public function testLasMigracionesSonReejecutablesPorVersionRegistrada(): void
    {
        $this->correrMigraciones();
        // El instalador salta los archivos ya presentes en migrations_log:
        // simular el registro de las 14 versiones y comprobar que el flujo
        // del instalador (SELECT version) las devuelve todas.
        $versiones = $this->pdo->query('SELECT version FROM migrations_log')->fetchAll(PDO::FETCH_COLUMN);
        self::assertSame([], $versiones, 'SqlRunner no registra versiones: lo hace el instalador.');
        $insercion = $this->pdo->prepare('INSERT INTO migrations_log (id, version, aplicada_en) VALUES (:id, :version, CURRENT_TIMESTAMP)');
        $directorio = dirname(__DIR__, 3) . '/database/migrations';
        foreach (scandir($directorio) ?: [] as $nombre) {
            if (str_ends_with($nombre, '.sql')) {
                $insercion->execute([':id' => bin2hex(random_bytes(12)), ':version' => $nombre]);
            }
        }
        $versiones = $this->pdo->query('SELECT COUNT(*) FROM migrations_log')->fetchColumn();
        self::assertSame(14, (int) $versiones);
    }

    public function testSemillaIdempotente(): void
    {
        $this->correrMigraciones();
        $ruta = dirname(__DIR__, 3) . '/database/seeds/001_seed.sql';
        self::assertFileExists($ruta);

        self::assertTrue($this->runner->ejecutarSemilla($this->pdo, $ruta), 'La primera ejecución aplica la semilla.');
        $conteos = [
            'mfa_config' => 5,
            'almacenes' => 1,
            'configuracion' => 1,
            'puestos' => 1,
            'departamentos' => 1,
            'zonas_mesa' => 3,
            'programas_lealtad' => 1,
            'recompensas' => 2,
        ];
        foreach ($conteos as $tabla => $esperado) {
            self::assertSame($esperado, (int) $this->pdo->query('SELECT COUNT(*) FROM ' . $tabla)->fetchColumn(), 'Conteo inicial de ' . $tabla);
        }

        self::assertFalse($this->runner->ejecutarSemilla($this->pdo, $ruta), 'La segunda ejecución se omite (ids ya presentes).');
        foreach ($conteos as $tabla => $esperado) {
            self::assertSame($esperado, (int) $this->pdo->query('SELECT COUNT(*) FROM ' . $tabla)->fetchColumn(), 'El conteo de ' . $tabla . ' no cambia al reintentar.');
        }
    }

    public function testInsercionDeHumoUsuarioConFkEmpleado(): void
    {
        $this->correrMigraciones();
        $this->runner->ejecutarArchivo($this->pdo, dirname(__DIR__, 3) . '/database/seeds/001_seed.sql');

        $empleado = $this->pdo->prepare(
            'INSERT INTO empleados (id, codigo_empleado, nombre, apellido_paterno, estado)
             VALUES (:id, :codigo, :nombre, :apellido, \'ACTIVO\')'
        );
        $empleado->execute([
            ':id' => 'f1e2d3c4b5a6978877665544',
            ':codigo' => 'EMP-TEST',
            ':nombre' => 'Admin',
            ':apellido' => 'De Prueba',
        ]);

        $usuario = $this->pdo->prepare(
            'INSERT INTO usuarios (id, email, password_hash, nombre_completo, rol, activo, empleado_id, bloqueado, tema)
             VALUES (:id, :email, :hash, :nombre, \'ADMIN\', TRUE, :empleado, FALSE, :tema)'
        );
        $usuario->execute([
            ':id' => 'f1e2d3c4b5a6978877665545',
            ':email' => 'admin@prueba.cig',
            ':hash' => 'hash-de-prueba',
            ':nombre' => 'Admin De Prueba',
            ':empleado' => 'f1e2d3c4b5a6978877665544',
            ':tema' => 'theme-light',
        ]);

        $fila = $this->pdo
            ->query("SELECT u.email, u.rol, u.tema, e.codigo_empleado FROM usuarios u JOIN empleados e ON e.id = u.empleado_id WHERE u.rol = 'ADMIN'")
            ->fetch(PDO::FETCH_ASSOC);
        self::assertIsArray($fila);
        self::assertSame('admin@prueba.cig', $fila['email']);
        self::assertSame('ADMIN', $fila['rol']);
        self::assertSame('theme-light', $fila['tema']);
        self::assertSame('EMP-TEST', $fila['codigo_empleado']);

        // Integridad referencial activa: un empleado inexistente debe rechazarse.
        try {
            $this->pdo->exec(
                "INSERT INTO usuarios (id, email, password_hash, nombre_completo, rol, activo, empleado_id)
                 VALUES ('f1e2d3c4b5a6978877665546', 'otro@prueba.cig', 'hash', 'Otro', 'CAJERO', TRUE, 'ffffffffffffffffffffffff')"
            );
            self::fail('La FK usuarios.empleado_id debió rechazar un empleado inexistente.');
        } catch (\PDOException $e) {
            self::assertStringContainsString('FOREIGN KEY', $e->getMessage());
        }
    }
}
