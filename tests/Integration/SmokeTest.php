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

namespace Cig\Tests\Integration;

use Cig\Core\Config;
use Cig\Core\Container;
use Cig\Core\Database\DatabaseInterface;
use Cig\Core\Database\DatabaseSQLite;
use Cig\Core\Request;
use Cig\Core\Router;
use Cig\Modules\Instalador\SqlRunner;
use PDO;
use PHPUnit\Framework\TestCase;

// La sesion se inicia a nivel de archivo (antes del banner de PHPUnit): una
// vez enviada la salida, PHP ya no puede fijar la cookie de sesion.
if (session_status() !== PHP_SESSION_ACTIVE) {
    @session_start();
}

/**
 * Smoke test de integracion total: arranca el sistema EXACTAMENTE como
 * public/index.php (todos los bindings y rutas de todos los modulos) y
 * verifica los flujos criticos de punta a punta sobre SQLite.
 */
final class SmokeTest extends TestCase
{
    private static ?PDO $pdo = null;
    private static ?DatabaseSQLite $db = null;

    public static function setUpBeforeClass(): void
    {
        if (session_status() !== PHP_SESSION_ACTIVE) {
            @session_start();
        }
    }

    protected function setUp(): void
    {
        $_SESSION = ['_last_activity' => time()];
    }

    /** @return array{0: Router, 1: Container} */
    private function construirApp(): array
    {
        $baseDir = dirname(__DIR__, 2);

        // BD SQLite en memoria con las 14 migraciones reales + semilla.
        if (self::$pdo === null) {
            self::$pdo = new PDO('sqlite::memory:');
            self::$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
            self::$pdo->exec('PRAGMA foreign_keys = ON');
            $runner = new SqlRunner();
            foreach (glob($baseDir . '/database/migrations/*.sql') ?: [] as $sql) {
                $runner->ejecutarArchivo(self::$pdo, $sql);
            }
            foreach (glob($baseDir . '/database/seeds/*.sql') ?: [] as $sql) {
                $runner->ejecutarArchivo(self::$pdo, $sql);
            }
            // Adaptador del sistema compartiendo la MISMA conexion migrada.
            self::$db = new DatabaseSQLite(['database' => ':memory:']);
            $reflexion = new \ReflectionClass(DatabaseSQLite::class);
            $prop = $reflexion->getProperty('pdo');
            $prop->setAccessible(true);
            $prop->setValue(self::$db, self::$pdo);
        }

        $config = Config::fromArray([
            'app' => (array) require $baseDir . '/config/app.php',
            'database' => ['driver' => 'sqlite', 'database' => ':memory:'],
            'security' => (array) require $baseDir . '/config/security.php',
            'themes' => (array) require $baseDir . '/config/themes.php',
        ]);

        $container = new Container();
        $container->instance(Config::class, $config);

        $router = new Router();
        $router->use(\Cig\Middleware\ReadOnlyMiddleware::class);
        $container->register(require $baseDir . '/app/bindings.php');
        foreach (glob($baseDir . '/app/Modules/*/bindings.php') ?: [] as $bindingsFile) {
            $container->register(require $bindingsFile);
        }
        // La instancia compartida de BD se fija DESPUES de registrar bindings:
        // Container::bind() limpia instancias previas, y app/bindings.php
        // enlaza DatabaseInterface a su fabrica (correcto en produccion).
        $container->instance(DatabaseInterface::class, self::$db);
        foreach (glob($baseDir . '/app/Modules/*/routes.php') ?: [] as $routesFile) {
            (require $routesFile)($router);
        }
        return [$router, $container];
    }

    public function testTodasLasRutasCargan(): void
    {
        [$router] = $this->construirApp();
        self::assertGreaterThanOrEqual(90, count($router->routes()));
    }

    public function testFlujoCriticoLoginYCatalogoPos(): void
    {
        [$router, $container] = $this->construirApp();

        // Sin sesion: /api/pos/catalogo responde 401 (el middleware devuelve
        // la respuesta de error; no lanza excepcion).
        $res = $router->dispatch(Request::make('GET', '/api/pos/catalogo'), $container);
        self::assertSame(401, $res->status());
        self::assertStringContainsString('No autenticado', $res->body());

        // Usuario admin sembrado directamente.
        $hasher = $container->make(\Cig\Security\PasswordHasher::class);
        $empleadoId = 'aaaa00000000000000000001';
        $usuarioId = 'aaaa00000000000000000002';
        $hash = $hasher->hash('SmokePass1');
        $stmt = self::$pdo->prepare('INSERT INTO empleados (id, codigo_empleado, nombre, apellido_paterno, estado, fecha_ingreso)
            VALUES (?, ?, ?, ?, ?, CURRENT_TIMESTAMP)');
        $stmt->execute([$empleadoId, 'EMP-9999', 'Admin', 'Smoke', 'ACTIVO']);
        $stmt = self::$pdo->prepare('INSERT INTO usuarios (id, email, password_hash, nombre_completo, rol, activo, empleado_id, tema)
            VALUES (?, ?, ?, ?, ?, 1, ?, ?)');
        $stmt->execute([$usuarioId, 'smoke@cig.test', $hash, 'Admin Smoke', 'ADMIN', $empleadoId, 'theme-light']);

        $auth = $container->make(\Cig\Auth\AuthService::class);
        $usuario = $auth->attempt('smoke@cig.test', 'SmokePass1');
        self::assertSame('ADMIN', $usuario['rol']);
        self::assertSame($usuarioId, $usuario['id']);

        // Con sesion: el catalogo POS responde el shape completo del contrato.
        $res = $router->dispatch(Request::make('GET', '/api/pos/catalogo'), $container);
        self::assertSame(200, $res->status());
        $data = json_decode($res->body(), true)['data'];
        foreach (['categorias', 'productos', 'promociones', 'moneda', 'iva', 'caja_abierta', 'tipo_cambio_dia'] as $clave) {
            self::assertArrayHasKey($clave, $data, "El catalogo POS debe traer '$clave'.");
        }
        self::assertSame('MXN', $data['moneda']);
        self::assertIsBool($data['caja_abierta']);
    }

    public function testInvitadoAuditoriaSoloLecturaGlobal(): void
    {
        [$router, $container] = $this->construirApp();
        $_SESSION['usuario'] = [
            'id' => 'aaaa00000000000000000003',
            'email' => 'invitado@cig.test',
            'nombre_completo' => 'Invitado',
            'rol' => 'INVITADO_AUDITORIA',
            'empleado_id' => null,
            'tema' => 'theme-light',
        ];
        // La regla de oro 12: el middleware GLOBAL responde 403 a toda
        // escritura del invitado, incluso en rutas cuya lista roles: lo
        // incluiria (calculo sin persistencia).
        $peticiones = [
            Request::make('POST', '/api/promociones/vista-previa', [], ['items' => []]),
            Request::make('POST', '/api/catalogo/categorias', [], ['nombre' => 'X']),
            Request::make('PUT', '/api/configuracion', [], ['moneda' => 'USD']),
        ];
        foreach ($peticiones as $peticion) {
            $res = $router->dispatch($peticion, $container);
            self::assertSame(403, $res->status(), 'El invitado de auditoria no debe poder escribir.');
            self::assertStringContainsString('solo lectura', $res->body());
        }
        // La lectura SI pasa.
        $res = $router->dispatch(Request::make('GET', '/api/catalogo/categorias'), $container);
        self::assertSame(200, $res->status());
    }

    public function testPaginasRenderizanConLayout(): void
    {
        [$router, $container] = $this->construirApp();
        $_SESSION['usuario'] = [
            'id' => 'aaaa00000000000000000004',
            'email' => 'gerente@cig.test',
            'nombre_completo' => 'Gerente Prueba',
            'rol' => 'GERENTE',
            'empleado_id' => 'x',
            'tema' => 'theme-light',
        ];
        foreach (['/', '/catalogo', '/ventas', '/reportes', '/configuracion', '/pos', '/kds'] as $ruta) {
            $res = $router->dispatch(Request::make('GET', $ruta), $container);
            self::assertSame(200, $res->status(), "La pagina $ruta debe renderizar.");
            self::assertStringContainsString('<!doctype html', $res->body());
            self::assertStringContainsString('CIG RESTAURANT', $res->body());
        }
    }
}
