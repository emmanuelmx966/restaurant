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
 * @creation date 2026-12-31
 * @latest edition 2026-12-31
 */

declare(strict_types=1);

namespace Cig\Tests\Integration\Http;

use Cig\Core\Config;
use Cig\Core\ConfigWriter;
use Cig\Core\Container;
use Cig\Core\Database\DatabaseInterface;
use Cig\Core\Database\DatabaseSQLite;
use Cig\Core\HttpException;
use Cig\Core\Request;
use Cig\Core\Response;
use Cig\Core\Router;
use Cig\Modules\Instalador\SqlRunner;
use Cig\Security\PasswordHasher;
use Cig\Security\Totp;
use PDO;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunInSeparateProcess;
use PHPUnit\Framework\TestCase;

use function Cig\Core\new_id;

// La sesión se inicia al CARGAR este archivo (antes del banner de PHPUnit): una
// vez enviada la salida, PHP ya no puede fijar la cookie de sesión.
if (session_status() !== PHP_SESSION_ACTIVE) {
    @session_start();
}

/**
 * Pruebas de integración HTTP para ELEVAR la cobertura de líneas de los
 * controladores: despacha peticiones reales por el Router con TODOS los
 * bindings y rutas de los módulos sobre SQLite en memoria (mismo harness
 * de RetestPentestTest/SmokeTest).
 *
 * Cobertura perseguida por RAMAS, no solo happy paths: cada módulo se
 * ejercita con éxito (200/201), validación (422) y no encontrado (409/404),
 * porque las ramas de error valen exactamente lo mismo para pcov.
 *
 * Autenticación: usuario ADMIN sembrado por PDO (SmokeTest::testFlujoCritico)
 * y sesión $_SESSION directa (el rate limiter y la auditoría del login real
 * no ensucian la siembra). CSRF: token fijo de sesión + cabecera
 * x-csrf-token (el fallback del CsrfMiddleware), para no contaminar cuerpos
 * como el de PUT /api/configuracion que valida cada clave recibida.
 */
final class CoberturaHttpTest extends TestCase
{
    private const EMAIL_ADMIN = 'cobertura@cig.test';
    private const CLAVE_ADMIN = 'SmokePass1';
    private const TOKEN_CSRF = 'testtoken';

    private static ?PDO $pdo = null;
    private static ?DatabaseSQLite $db = null;
    private static ?string $dirConfigTemp = null;

    /** @var array{id: string, empleado_id: string, email: string}|null */
    private static ?array $admin = null;

    /** @var array{categoria_id: string, producto_id: string, ingrediente_id: string}|null */
    private static ?array $catalogo = null;

    private static ?string $proveedorId = null;

    /** @var mixed Copia de $GLOBALS['__cig_config'] para restaurar en tearDown. */
    private mixed $configGlobalPrevia = null;

    protected function setUp(): void
    {
        $this->configGlobalPrevia = $GLOBALS['__cig_config'] ?? null;
        if (session_status() !== PHP_SESSION_ACTIVE) {
            @session_start();
        }
    }

    protected function tearDown(): void
    {
        if ($this->configGlobalPrevia === null) {
            unset($GLOBALS['__cig_config']);
        } else {
            $GLOBALS['__cig_config'] = $this->configGlobalPrevia;
        }
        $_SESSION = [];
    }

    public static function tearDownAfterClass(): void
    {
        if (self::$dirConfigTemp !== null) {
            @unlink(self::$dirConfigTemp . '/app.php');
            @rmdir(self::$dirConfigTemp);
            self::$dirConfigTemp = null;
        }
    }

    // ==========================================================================
    // HARNESS (patrón de RetestPentestTest/SmokeTest)
    // ==========================================================================

    /**
     * Aplicación completa real (14 migraciones + semilla) con contenedor y
     * rutas de todos los módulos, sobre SQLite en memoria compartida por
     * toda la clase. El contenedor se reconstruye por prueba.
     *
     * @return array{0: Router, 1: Container}
     */
    private function construirApp(): array
    {
        $baseDir = dirname(__DIR__, 3);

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
            self::$db = new DatabaseSQLite(['database' => ':memory:']);
            $reflexion = new \ReflectionClass(DatabaseSQLite::class);
            $prop = $reflexion->getProperty('pdo');
            $prop->setAccessible(true);
            $prop->setValue(self::$db, self::$pdo);
        }

        if (self::$dirConfigTemp === null) {
            self::$dirConfigTemp = sys_get_temp_dir() . '/cig-cobertura-cfg-' . bin2hex(random_bytes(4));
            mkdir(self::$dirConfigTemp, 0777, true);
        }

        // app_key de prueba (64 hex) inyectada como en DbHelper::config():
        // config/security.php la lee del entorno y en pruebas está vacía,
        // con lo que el cifrado del MFA (Cipher) no podría operar.
        $config = Config::fromArray([
            'app' => (array) require $baseDir . '/config/app.php',
            'database' => ['driver' => 'sqlite', 'database' => ':memory:'],
            'security' => array_merge(
                (array) require $baseDir . '/config/security.php',
                ['app_key' => '0123456789abcdef0123456789abcdef0123456789abcdef0123456789abcdef']
            ),
            'themes' => (array) require $baseDir . '/config/themes.php',
        ]);
        $GLOBALS['__cig_config'] = $config;

        $container = new Container();
        $container->instance(Config::class, $config);
        $container->register(require $baseDir . '/app/bindings.php');
        foreach (glob($baseDir . '/app/Modules/*/bindings.php') ?: [] as $bindingsFile) {
            $container->register(require $bindingsFile);
        }
        // La instancia compartida de BD se fija DESPUÉS de registrar bindings:
        // Container::bind() limpia instancias previas ( SmokeTest).
        $container->instance(DatabaseInterface::class, self::$db);
        // El ConfigWriter real escribe config/ del proyecto: en pruebas se
        // redirige a un directorio temporal para que PUT /api/configuracion
        // persista sin tocar los archivos reales.
        $container->instance(ConfigWriter::class, new ConfigWriter(self::$dirConfigTemp));

        $router = new Router();
        $router->use(\Cig\Middleware\ReadOnlyMiddleware::class);
        foreach (glob($baseDir . '/app/Modules/*/routes.php') ?: [] as $routesFile) {
            (require $routesFile)($router);
        }
        return [$router, $container];
    }

    /**
     * Despacha por el Router real. Las HttpException de los controladores se
     * convierten en la respuesta JSON uniforme del front controller
     * (public/index.php): {"error", "status", "detalles?"}.
     *
     * @param array<string, mixed> $query
     * @param array<string, mixed> $cuerpo
     * @param array<string, string> $headers
     */
    private function despachar(string $metodo, string $ruta, array $query = [], array $cuerpo = [], array $headers = []): Response
    {
        [$router, $container] = $this->construirApp();
        $_SESSION['_csrf_token'] = self::TOKEN_CSRF;
        $_SESSION['_last_activity'] = $_SESSION['_last_activity'] ?? time();
        try {
            return $router->dispatch(
                Request::make($metodo, $ruta, $query, $cuerpo, $headers + ['x-csrf-token' => self::TOKEN_CSRF]),
                $container
            );
        } catch (HttpException $e) {
            $payload = ['error' => $e->getMessage(), 'status' => $e->status()];
            if ($e->details() !== []) {
                $payload['detalles'] = $e->details();
            }
            return Response::json($payload, $e->status());
        }
    }

    /** @return array<string, mixed> cuerpo JSON decodificado */
    private function json(Response $respuesta): array
    {
        $cuerpo = json_decode($respuesta->body(), true);
        self::assertIsArray($cuerpo, 'La respuesta debe ser JSON con objeto raíz.');
        return $cuerpo;
    }

    /** @return array<string, mixed> data del cuerpo JSON */
    private function data(Response $respuesta): array
    {
        $cuerpo = $this->json($respuesta);
        self::assertArrayHasKey('data', $cuerpo);
        self::assertIsArray($cuerpo['data']);
        return $cuerpo['data'];
    }

    /** Marca de tiempo UTC en el futuro lejano (formato TIMESTAMP de BD). */
    private function futuro(int $segundos): string
    {
        return gmdate('Y-m-d H:i:s', time() + $segundos);
    }

    /**
     * Borra el estado de caja/ventas por PDO (orden seguro con las FK) para
     * que cada test de caja/reportes/ventas/POS sea independiente del orden
     * de ejecución (phpunit.xml reordena los defectos de la corrida previa).
     */
    private function reiniciarCaja(): void
    {
        $this->construirApp();
        $tablas = [
            'modificadores_aplicados_venta',
            'items_venta',
            'pagos_venta',
            'descuentos_aplicados',
            'ventas',
            'gastos_operativos',
            'cierres_caja',
        ];
        foreach ($tablas as $tabla) {
            self::$pdo->exec('DELETE FROM ' . $tabla);
        }
    }

    /**
     * Limpia rastros del ADMIN que otros tests podrían dejar (MFA activado a
     * mitad de una corrida previa, intentos fallidos de login) para que el
     * flujo de autenticación sea reproducible sin importar el orden.
     */
    private function limpiarLoginAdmin(): void
    {
        $admin = $this->admin();
        $this->construirApp();
        $borrar = self::$pdo->prepare('DELETE FROM intentos_login WHERE email = :email');
        $borrar->execute(['email' => self::EMAIL_ADMIN]);
        $borrar = self::$pdo->prepare('DELETE FROM user_mfa WHERE usuario_id = :id');
        $borrar->execute(['id' => $admin['id']]);
    }

    // ==========================================================================
    // SEMILLAS
    // ==========================================================================

    /**
     * Usuario ADMIN sembrado por PDO (patrón de SmokeTest) una sola vez por
     * proceso; idempotente por email para sobrevivir a procesos aislados.
     *
     * @return array{id: string, empleado_id: string, email: string}
     */
    private function admin(): array
    {
        if (self::$admin !== null) {
            return self::$admin;
        }
        [, $container] = $this->construirApp();
        $consulta = self::$pdo->prepare('SELECT id, empleado_id FROM usuarios WHERE email = :email');
        $consulta->execute(['email' => self::EMAIL_ADMIN]);
        $fila = $consulta->fetch(PDO::FETCH_ASSOC);
        if (is_array($fila) && isset($fila['id'], $fila['empleado_id']) && $fila['empleado_id'] !== null) {
            self::$admin = [
                'id' => (string) $fila['id'],
                'empleado_id' => (string) $fila['empleado_id'],
                'email' => self::EMAIL_ADMIN,
            ];
            return self::$admin;
        }
        $hash = $container->make(PasswordHasher::class)->hash(self::CLAVE_ADMIN);
        $empleadoId = new_id();
        $id = new_id();
        $siembra = self::$pdo->prepare(
            'INSERT INTO empleados (id, codigo_empleado, nombre, apellido_paterno, estado, fecha_ingreso)'
            . ' VALUES (?, ?, ?, ?, ?, CURRENT_TIMESTAMP)'
        );
        $siembra->execute([$empleadoId, 'EMP-COB1', 'Admin', 'Cobertura', 'ACTIVO']);
        $siembra = self::$pdo->prepare(
            'INSERT INTO usuarios (id, email, password_hash, nombre_completo, rol, activo, empleado_id, tema)'
            . ' VALUES (?, ?, ?, ?, ?, 1, ?, ?)'
        );
        $siembra->execute([$id, self::EMAIL_ADMIN, $hash, 'Admin Cobertura', 'ADMIN', $empleadoId, 'theme-light']);
        self::$admin = ['id' => $id, 'empleado_id' => $empleadoId, 'email' => self::EMAIL_ADMIN];
        return self::$admin;
    }

    /** Abre la sesión del ADMIN sembrado (regla 9: ADMIN pasa todos los roles:). */
    private function sesionAdmin(): array
    {
        $admin = $this->admin();
        $_SESSION['usuario'] = [
            'id' => $admin['id'],
            'email' => $admin['email'],
            'nombre_completo' => 'Admin Cobertura',
            'rol' => 'ADMIN',
            'empleado_id' => $admin['empleado_id'],
            'tema' => 'theme-light',
        ];
        $_SESSION['_last_activity'] = time();
        $_SESSION['_csrf_token'] = self::TOKEN_CSRF;
        return $admin;
    }

    /**
     * Categoría + producto + ingrediente de catálogo creados por API (una
     * sola vez por proceso); los tests posteriores reutilizan los ids.
     *
     * @return array{categoria_id: string, producto_id: string, ingrediente_id: string}
     */
    private function catalogoBasico(): array
    {
        if (self::$catalogo !== null) {
            return self::$catalogo;
        }
        $this->sesionAdmin();

        $categoria = $this->despachar('POST', '/api/catalogo/categorias', [], ['nombre' => 'Bebidas Cobertura']);
        self::assertSame(201, $categoria->status(), 'La categoría base debe crearse.');
        $categoriaId = (string) $this->data($categoria)['id'];

        $producto = $this->despachar('POST', '/api/catalogo/productos', [], [
            'nombre' => 'Refresco Cobertura',
            'categoria_id' => $categoriaId,
            'precio_base' => '50.00',
            'costo' => '20.00',
            'stock_general' => 1000,
            'stock_minimo' => 5,
        ]);
        self::assertSame(201, $producto->status(), 'El producto base debe crearse.');
        $productoId = (string) $this->data($producto)['id'];

        $ingrediente = $this->despachar('POST', '/api/catalogo/productos', [], [
            'nombre' => 'Jarabe Cobertura',
            'categoria_id' => $categoriaId,
            'precio_base' => '5.00',
            'costo' => '2.00',
            'stock_general' => 500,
        ]);
        self::assertSame(201, $ingrediente->status(), 'El ingrediente base debe crearse.');
        $ingredienteId = (string) $this->data($ingrediente)['id'];

        self::$catalogo = [
            'categoria_id' => $categoriaId,
            'producto_id' => $productoId,
            'ingrediente_id' => $ingredienteId,
        ];
        return self::$catalogo;
    }

    /** Proveedor creado por API una sola vez (consumido por Compras). */
    private function proveedor(): string
    {
        if (self::$proveedorId !== null) {
            return self::$proveedorId;
        }
        $this->sesionAdmin();
        $respuesta = $this->despachar('POST', '/api/proveedores', [], ['razon_social' => 'Insumos Cobertura SA de CV']);
        self::assertSame(201, $respuesta->status(), 'El proveedor base debe crearse.');
        self::$proveedorId = (string) $this->data($respuesta)['id'];
        return self::$proveedorId;
    }

    // ==========================================================================
    // CATÁLOGO
    // ==========================================================================

    public function testCatalogoCrud(): void
    {
        $this->sesionAdmin();
        $catalogo = $this->catalogoBasico();
        $categoriaId = $catalogo['categoria_id'];
        $productoId = $catalogo['producto_id'];
        $ingredienteId = $catalogo['ingrediente_id'];

        // Categorías: listado, detalle, actualización y sus errores 422/404.
        $res = $this->despachar('GET', '/api/catalogo/categorias');
        self::assertSame(200, $res->status());
        self::assertNotEmpty($this->data($res));
        $res = $this->despachar('GET', '/api/catalogo/categorias', ['incluir_inactivas' => '1']);
        self::assertSame(200, $res->status());
        $res = $this->despachar('GET', '/api/catalogo/categorias/' . $categoriaId);
        self::assertSame(200, $res->status());
        self::assertSame($categoriaId, (string) $this->data($res)['id']);
        $res = $this->despachar('GET', '/api/catalogo/categorias/zzzz0000000000000000cat');
        self::assertSame(404, $res->status());
        self::assertArrayHasKey('error', $this->json($res));
        $res = $this->despachar('PUT', '/api/catalogo/categorias/' . $categoriaId, [], ['nombre' => 'Bebidas Cobertura XL']);
        self::assertSame(200, $res->status());
        $res = $this->despachar('PUT', '/api/catalogo/categorias/' . $categoriaId, [], ['nombre' => '']);
        self::assertSame(422, $res->status());
        self::assertArrayHasKey('detalles', $this->json($res));
        $res = $this->despachar('POST', '/api/catalogo/categorias', [], ['nombre' => '']);
        self::assertSame(422, $res->status());
        $res = $this->despachar('DELETE', '/api/catalogo/categorias/zzzz0000000000000000cat');
        self::assertSame(404, $res->status());

        // Productos: listado paginado con filtros, detalle y errores.
        $res = $this->despachar('GET', '/api/catalogo/productos', ['pagina' => '1', 'buscar' => 'Refresco']);
        $cuerpo = $this->json($res);
        self::assertSame(200, $res->status());
        foreach (['data', 'total', 'pagina', 'por_pagina'] as $clave) {
            self::assertArrayHasKey($clave, $cuerpo, "El listado de productos debe traer '$clave'.");
        }
        self::assertGreaterThanOrEqual(1, $cuerpo['total']);
        $res = $this->despachar('GET', '/api/catalogo/productos/' . $productoId);
        self::assertSame(200, $res->status());
        $detalle = $this->data($res);
        self::assertSame($productoId, (string) $detalle['producto']['id']);
        foreach (['producto', 'variantes', 'grupos', 'receta'] as $clave) {
            self::assertArrayHasKey($clave, $detalle, "El detalle de producto debe traer '$clave'.");
        }
        $res = $this->despachar('GET', '/api/catalogo/productos/zzzz0000000000000000prd');
        self::assertSame(404, $res->status());
        $res = $this->despachar('PUT', '/api/catalogo/productos/' . $productoId, [], ['descripcion' => 'Refresco de cola']);
        self::assertSame(200, $res->status());
        $res = $this->despachar('POST', '/api/catalogo/productos', [], [
            'nombre' => 'Producto Sin Categoria',
            'categoria_id' => 'zzzz0000000000000000cat',
            'precio_base' => '1.00',
            'costo' => '0.50',
        ]);
        self::assertSame(404, $res->status(), 'Producto con categoría inexistente debe dar 404.');
        $res = $this->despachar('POST', '/api/catalogo/productos', [], ['categoria_id' => $categoriaId]);
        self::assertSame(422, $res->status());
        $res = $this->despachar('DELETE', '/api/catalogo/productos/zzzz0000000000000000prd');
        self::assertSame(404, $res->status());

        // Producto desechable para cubrir el borrado con 200.
        $res = $this->despachar('POST', '/api/catalogo/productos', [], [
            'nombre' => 'Producto Desechable Cob',
            'categoria_id' => $categoriaId,
            'precio_base' => '1.00',
            'costo' => '0.10',
        ]);
        self::assertSame(201, $res->status());
        $desechable = (string) $this->data($res)['id'];
        $res = $this->despachar('DELETE', '/api/catalogo/productos/' . $desechable);
        self::assertSame(200, $res->status());
        self::assertTrue($this->data($res)['eliminado']);

        // Variantes.
        $res = $this->despachar('POST', '/api/catalogo/productos/' . $productoId . '/variantes', [], [
            'nombre' => 'Tamaño Grande', 'ajuste_precio' => '5.00', 'stock_especifico' => 10,
        ]);
        self::assertSame(201, $res->status());
        $varianteId = (string) $this->data($varianteRes = $res)['id'];
        $res = $this->despachar('GET', '/api/catalogo/productos/' . $productoId . '/variantes');
        self::assertSame(200, $res->status());
        self::assertNotEmpty($this->data($res));
        $res = $this->despachar('POST', '/api/catalogo/productos/' . $productoId . '/variantes', [], ['nombre' => 'X']);
        self::assertSame(422, $res->status());
        $res = $this->despachar('PUT', '/api/catalogo/variantes/' . $varianteId, [], ['nombre' => 'Grande XL']);
        self::assertSame(200, $res->status());
        $res = $this->despachar('DELETE', '/api/catalogo/variantes/' . $varianteId);
        self::assertSame(200, $res->status());
        $res = $this->despachar('DELETE', '/api/catalogo/variantes/zzzz0000000000000000var');
        self::assertSame(404, $res->status());

        // Grupos de modificadores.
        $res = $this->despachar('POST', '/api/catalogo/grupos', [], [
            'producto_id' => $productoId, 'nombre' => 'Extras', 'es_obligatorio' => false, 'max_seleccion' => 2,
        ]);
        self::assertSame(201, $res->status());
        $grupoId = (string) $this->data($res)['id'];
        $res = $this->despachar('GET', '/api/catalogo/grupos', ['producto_id' => $productoId]);
        self::assertSame(200, $res->status());
        self::assertNotEmpty($this->data($res));
        $res = $this->despachar('GET', '/api/catalogo/grupos');
        self::assertSame(200, $res->status());
        $res = $this->despachar('PUT', '/api/catalogo/grupos/' . $grupoId, [], ['max_seleccion' => 3]);
        self::assertSame(200, $res->status());
        $res = $this->despachar('POST', '/api/catalogo/grupos', [], ['producto_id' => $productoId, 'nombre' => '']);
        self::assertSame(422, $res->status());

        // Modificadores del grupo.
        $res = $this->despachar('POST', '/api/catalogo/grupos/' . $grupoId . '/modificadores', [], [
            'nombre' => 'Hielo extra', 'precio_adicional' => '3.00',
        ]);
        self::assertSame(201, $res->status());
        $modificadorId = (string) $this->data($res)['id'];
        $res = $this->despachar('GET', '/api/catalogo/grupos/' . $grupoId . '/modificadores');
        self::assertSame(200, $res->status());
        self::assertNotEmpty($this->data($res));
        $res = $this->despachar('POST', '/api/catalogo/grupos/' . $grupoId . '/modificadores', [], ['nombre' => 'X']);
        self::assertSame(422, $res->status());
        $res = $this->despachar('PUT', '/api/catalogo/modificadores/' . $modificadorId, [], ['precio_adicional' => '4.00']);
        self::assertSame(200, $res->status());
        $res = $this->despachar('DELETE', '/api/catalogo/modificadores/' . $modificadorId);
        self::assertSame(200, $res->status());
        $res = $this->despachar('DELETE', '/api/catalogo/modificadores/zzzz0000000000000000mod');
        self::assertSame(404, $res->status());
        $res = $this->despachar('DELETE', '/api/catalogo/grupos/' . $grupoId);
        self::assertSame(200, $res->status());
        $res = $this->despachar('DELETE', '/api/catalogo/grupos/zzzz0000000000000000grp');
        self::assertSame(404, $res->status());

        // Recetas: 404 sin receta, alta válida, 422 de validación y lectura.
        $res = $this->despachar('GET', '/api/catalogo/productos/' . $ingredienteId . '/receta');
        self::assertSame(404, $res->status(), 'Sin receta registrada debe dar 404.');
        $res = $this->despachar('PUT', '/api/catalogo/productos/' . $productoId . '/receta', [], [
            'nombre' => 'Receta Refresco Cob',
            'rendimiento_porciones' => 10,
            'ingredientes' => [['producto_id' => $ingredienteId, 'cantidad_porcion' => '0.5']],
        ]);
        self::assertSame(200, $res->status());
        $res = $this->despachar('GET', '/api/catalogo/productos/' . $productoId . '/receta');
        self::assertSame(200, $res->status());
        self::assertSame($productoId, (string) $this->data($res)['producto_id']);
        $res = $this->despachar('PUT', '/api/catalogo/productos/' . $productoId . '/receta', [], [
            'nombre' => 'Receta Rota', 'rendimiento_porciones' => 1, 'ingredientes' => [],
        ]);
        self::assertSame(422, $res->status());
        $res = $this->despachar('PUT', '/api/catalogo/productos/' . $productoId . '/receta', [], [
            'nombre' => 'Receta Rota', 'rendimiento_porciones' => 1,
            'ingredientes' => [['producto_id' => '', 'cantidad_porcion' => '1'], ['cantidad_porcion' => 'x']],
        ]);
        self::assertSame(422, $res->status());

        // Ramas 404 de las actualizaciones: el catch HttpException -> error()
        // de cada endpoint con un id inexistente.
        $res = $this->despachar('PUT', '/api/catalogo/categorias/zzzz0000000000000000cat', [], ['nombre' => 'X']);
        self::assertSame(404, $res->status());
        $res = $this->despachar('PUT', '/api/catalogo/productos/zzzz0000000000000000prd', [], ['descripcion' => 'X']);
        self::assertSame(404, $res->status());
        $res = $this->despachar('GET', '/api/catalogo/productos/zzzz0000000000000000prd/variantes');
        self::assertSame(404, $res->status());
        $res = $this->despachar('POST', '/api/catalogo/productos/zzzz0000000000000000prd/variantes', [], [
            'nombre' => 'V', 'ajuste_precio' => '1.00',
        ]);
        self::assertSame(404, $res->status());
        $res = $this->despachar('PUT', '/api/catalogo/variantes/zzzz0000000000000000var', [], ['nombre' => 'V']);
        self::assertSame(404, $res->status());
        $res = $this->despachar('POST', '/api/catalogo/grupos', [], [
            'producto_id' => 'zzzz0000000000000000prd', 'nombre' => 'G',
            'es_obligatorio' => false, 'max_seleccion' => 1,
        ]);
        self::assertSame(404, $res->status());
        $res = $this->despachar('PUT', '/api/catalogo/grupos/zzzz0000000000000000grp', [], ['nombre' => 'G']);
        self::assertSame(404, $res->status());
        $res = $this->despachar('GET', '/api/catalogo/grupos/zzzz0000000000000000grp/modificadores');
        self::assertSame(404, $res->status());
        $res = $this->despachar('PUT', '/api/catalogo/modificadores/zzzz0000000000000000mod', [], ['precio_adicional' => '1.00']);
        self::assertSame(404, $res->status());
        $res = $this->despachar('GET', '/api/catalogo/productos/zzzz0000000000000000prd/receta');
        self::assertSame(404, $res->status());
        $res = $this->despachar('PUT', '/api/catalogo/productos/zzzz0000000000000000prd/receta', [], [
            'nombre' => 'R', 'rendimiento_porciones' => 1,
            'ingredientes' => [['producto_id' => $ingredienteId, 'cantidad_porcion' => '1']],
        ]);
        self::assertSame(404, $res->status());

        // Rama de éxito de destroyCategoria (baja de una categoría vacía).
        $res = $this->despachar('POST', '/api/catalogo/categorias', [], ['nombre' => 'Categoría Desechable']);
        self::assertSame(201, $res->status());
        $categoriaBaja = (string) $this->data($res)['id'];
        $res = $this->despachar('DELETE', '/api/catalogo/categorias/' . $categoriaBaja);
        self::assertSame(200, $res->status());
        self::assertTrue($this->data($res)['eliminado']);
    }

    // ==========================================================================
    // EMPLEADOS
    // ==========================================================================

    public function testEmpleadosCrud(): void
    {
        $this->sesionAdmin();

        // Puestos.
        $res = $this->despachar('POST', '/api/empleados/puestos', [], ['nombre' => 'Puesto Cobertura']);
        self::assertSame(201, $res->status());
        $puestoId = (string) $this->data($res)['id'];
        $res = $this->despachar('GET', '/api/empleados/puestos');
        self::assertSame(200, $res->status());
        self::assertNotEmpty($this->data($res));
        $res = $this->despachar('PUT', '/api/empleados/puestos/' . $puestoId, [], ['nombre' => 'Puesto Cobertura XL']);
        self::assertSame(200, $res->status());
        $res = $this->despachar('POST', '/api/empleados/puestos', [], ['nombre' => '']);
        self::assertSame(422, $res->status());
        $res = $this->despachar('DELETE', '/api/empleados/puestos/' . $puestoId);
        self::assertSame(200, $res->status());

        // Departamentos.
        $res = $this->despachar('POST', '/api/empleados/departamentos', [], ['nombre' => 'Dep Cobertura']);
        self::assertSame(201, $res->status());
        $departamentoId = (string) $this->data($res)['id'];
        $res = $this->despachar('GET', '/api/empleados/departamentos');
        self::assertSame(200, $res->status());
        self::assertNotEmpty($this->data($res));
        $res = $this->despachar('PUT', '/api/empleados/departamentos/' . $departamentoId, [], ['nombre' => 'Dep Cobertura XL']);
        self::assertSame(200, $res->status());
        $res = $this->despachar('POST', '/api/empleados/departamentos', [], ['descripcion' => 'sin nombre']);
        self::assertSame(422, $res->status());
        $res = $this->despachar('DELETE', '/api/empleados/departamentos/' . $departamentoId);
        self::assertSame(200, $res->status());

        // Empleados.
        $res = $this->despachar('POST', '/api/empleados', [], [
            'nombre' => 'Juan', 'apellido_paterno' => 'Cobertura', 'telefono' => '6641112223',
        ]);
        self::assertSame(201, $res->status());
        $empleadoId = (string) $this->data($res)['id'];
        $res = $this->despachar('GET', '/api/empleados', ['pagina' => '1']);
        $cuerpo = $this->json($res);
        self::assertSame(200, $res->status());
        self::assertArrayHasKey('total', $cuerpo);
        self::assertGreaterThanOrEqual(1, $cuerpo['total']);
        $res = $this->despachar('GET', '/api/empleados/' . $empleadoId);
        self::assertSame(200, $res->status());
        self::assertSame($empleadoId, (string) $this->data($res)['id']);
        $res = $this->despachar('GET', '/api/empleados/zzzz0000000000000000emp');
        self::assertSame(404, $res->status());
        $res = $this->despachar('PUT', '/api/empleados/' . $empleadoId, [], ['telefono' => '6649998887']);
        self::assertSame(200, $res->status());
        $res = $this->despachar('POST', '/api/empleados', [], ['apellido_paterno' => 'Sin Nombre']);
        self::assertSame(422, $res->status());

        // Cambio de estado (y su 422): la BAJA es definitiva (no hay
        // reactivación), rama 409 del servicio.
        $res = $this->despachar('POST', '/api/empleados/' . $empleadoId . '/cambiar-estado', [], [
            'estado' => 'BAJA', 'motivo_baja' => 'Renuncia voluntaria',
        ]);
        self::assertSame(200, $res->status());
        $res = $this->despachar('POST', '/api/empleados/' . $empleadoId . '/cambiar-estado', [], ['estado' => 'VACACIONES']);
        self::assertSame(422, $res->status());
        $res = $this->despachar('POST', '/api/empleados/' . $empleadoId . '/cambiar-estado', [], ['estado' => 'ACTIVO']);
        self::assertSame(409, $res->status(), 'Un empleado BAJA no se reactiva.');

        $res = $this->despachar('POST', '/api/empleados', [], ['nombre' => 'Ana', 'apellido_paterno' => 'Desechable']);
        self::assertSame(201, $res->status());
        $empleadoBaja = (string) $this->data($res)['id'];
        $res = $this->despachar('DELETE', '/api/empleados/' . $empleadoBaja, [], ['motivo_baja' => 'Fin de contrato']);
        self::assertSame(200, $res->status());
        $res = $this->despachar('DELETE', '/api/empleados/' . $empleadoBaja, [], []);
        self::assertSame(422, $res->status(), 'La baja exige motivo_baja.');
    }

    // ==========================================================================
    // CLIENTES Y LEALTAD
    // ==========================================================================

    public function testClientes(): void
    {
        $this->sesionAdmin();

        $res = $this->despachar('POST', '/api/clientes', [], [
            'nombre' => 'Cliente Cobertura',
            'telefono' => '6643219876',
            'email' => 'cliente-cob@cig.test',
            'consentimiento_datos' => 'ACEPTADO',
            'consentimiento_canal' => 'VERBAL', // LFPDPPP: ACEPTADO exige canal.
        ]);
        self::assertSame(201, $res->status());
        $clienteId = (string) $this->data($res)['id'];

        $res = $this->despachar('POST', '/api/clientes', [], ['nombre' => 'X', 'email' => 'no-es-email']);
        self::assertSame(422, $res->status());
        $res = $this->despachar('POST', '/api/clientes', [], ['email' => 'cliente-cob@cig.test']);
        self::assertSame(422, $res->status());

        $res = $this->despachar('GET', '/api/clientes', ['buscar' => 'Cobertura', 'pagina' => '1']);
        $cuerpo = $this->json($res);
        self::assertSame(200, $res->status());
        self::assertArrayHasKey('total', $cuerpo);
        self::assertGreaterThanOrEqual(1, $cuerpo['total']);
        $res = $this->despachar('GET', '/api/clientes', ['activo' => '1']);
        self::assertSame(200, $res->status());
        $res = $this->despachar('GET', '/api/clientes/' . $clienteId);
        self::assertSame(200, $res->status());
        self::assertSame($clienteId, (string) $this->data($res)['id']);
        $res = $this->despachar('GET', '/api/clientes/zzzz0000000000000000cli');
        self::assertSame(404, $res->status());
        $res = $this->despachar('GET', '/api/clientes/' . $clienteId . '/historial');
        self::assertSame(200, $res->status());
        self::assertArrayHasKey('data', $this->json($res));
        $res = $this->despachar('PUT', '/api/clientes/' . $clienteId, [], ['nombre' => 'Cliente Cobertura Dos']);
        self::assertSame(200, $res->status());

        // Redención de recompensa: con puntos (200), sin puntos (409) y
        // recompensa inexistente (404).
        $siembra = self::$pdo->prepare('UPDATE clientes SET puntos = 100 WHERE id = :id');
        $siembra->execute(['id' => $clienteId]);
        $res = $this->despachar('POST', '/api/clientes/' . $clienteId . '/recompensas', [], [
            'recompensa_id' => '0a1b2c3d4e5f60718293a4b8', // 'Bebida gratis' (semilla, 100 puntos).
        ]);
        self::assertSame(200, $res->status());
        $res = $this->despachar('POST', '/api/clientes/' . $clienteId . '/recompensas', [], [
            'recompensa_id' => '0a1b2c3d4e5f60718293a4b9', // 150 puntos: ya no alcanzan.
        ]);
        self::assertSame(409, $res->status(), 'Puntos insuficientes debe dar 409.');
        $res = $this->despachar('POST', '/api/clientes/' . $clienteId . '/recompensas', [], [
            'recompensa_id' => 'zzzz0000000000000000rec',
        ]);
        self::assertSame(404, $res->status());

        // Cliente desechable: historial vacío, redención 409 y borrado blando.
        $res = $this->despachar('POST', '/api/clientes', [], ['nombre' => 'Cliente Sin Puntos']);
        self::assertSame(201, $res->status());
        $clienteBaja = (string) $this->data($res)['id'];
        $res = $this->despachar('POST', '/api/clientes/' . $clienteBaja . '/recompensas', [], [
            'recompensa_id' => '0a1b2c3d4e5f60718293a4b8',
        ]);
        self::assertSame(409, $res->status());
        $res = $this->despachar('DELETE', '/api/clientes/' . $clienteBaja);
        self::assertSame(200, $res->status());
        $res = $this->despachar('GET', '/api/clientes/' . $clienteBaja . '/historial');
        self::assertSame(200, $res->status());
        self::assertArrayHasKey('data', $this->json($res));
    }

    // ==========================================================================
    // MESAS Y RESERVAS
    // ==========================================================================

    public function testMesas(): void
    {
        $this->sesionAdmin();
        $zonaSemilla = '0a1b2c3d4e5f60718293a4bd'; // 'Salón Interior' (semilla).

        // Zonas: listado sembrado, alta, edición y errores.
        $res = $this->despachar('GET', '/api/mesas/zonas');
        self::assertSame(200, $res->status());
        self::assertGreaterThanOrEqual(3, count($this->data($res)));
        $res = $this->despachar('POST', '/api/mesas/zonas', [], ['nombre' => 'Zona Cobertura', 'orden' => 9]);
        self::assertSame(201, $res->status());
        $zonaId = (string) $this->data($res)['id'];
        $res = $this->despachar('PUT', '/api/mesas/zonas/' . $zonaId, [], ['nombre' => 'Zona Cobertura XL']);
        self::assertSame(200, $res->status());
        $res = $this->despachar('POST', '/api/mesas/zonas', [], ['descripcion' => 'sin nombre']);
        self::assertSame(422, $res->status());
        $res = $this->despachar('DELETE', '/api/mesas/zonas/' . $zonaId);
        self::assertSame(200, $res->status());
        $res = $this->despachar('DELETE', '/api/mesas/zonas/zzzz0000000000000000zon');
        self::assertSame(404, $res->status());

        // Mesas.
        $res = $this->despachar('POST', '/api/mesas', [], [
            'etiqueta' => 'M-COB1', 'zona_id' => $zonaSemilla, 'capacidad' => 4,
        ]);
        self::assertSame(201, $res->status());
        $mesaId = (string) $this->data($res)['id'];
        $res = $this->despachar('GET', '/api/mesas');
        self::assertSame(200, $res->status());
        self::assertNotEmpty($this->data($res));
        $res = $this->despachar('GET', '/api/mesas/' . $mesaId);
        self::assertSame(200, $res->status());
        self::assertSame($mesaId, (string) $this->data($res)['id']);
        $res = $this->despachar('GET', '/api/mesas/zzzz0000000000000000mes');
        self::assertSame(404, $res->status());
        $res = $this->despachar('PUT', '/api/mesas/' . $mesaId, [], ['capacidad' => 6]);
        self::assertSame(200, $res->status());
        $res = $this->despachar('POST', '/api/mesas', [], ['zona_id' => $zonaSemilla]);
        self::assertSame(422, $res->status());

        // Estado de mesa (200 + 422).
        $res = $this->despachar('POST', '/api/mesas/' . $mesaId . '/estado', [], ['estado' => 'OCUPADA']);
        self::assertSame(200, $res->status());
        $res = $this->despachar('POST', '/api/mesas/' . $mesaId . '/estado', [], ['estado' => 'VOLANDO']);
        self::assertSame(422, $res->status());

        // Comensales (201 + 422 + lectura).
        $res = $this->despachar('POST', '/api/mesas/' . $mesaId . '/comensales', [], ['cantidad' => 2]);
        self::assertSame(201, $res->status());
        $res = $this->despachar('GET', '/api/mesas/' . $mesaId . '/comensales');
        self::assertSame(200, $res->status());
        self::assertArrayHasKey('data', $this->json($res));
        $res = $this->despachar('POST', '/api/mesas/' . $mesaId . '/comensales', [], ['cantidad' => 0]);
        self::assertSame(422, $res->status());

        // Mesa desechable: borrado 200 y 404.
        $res = $this->despachar('POST', '/api/mesas', [], [
            'etiqueta' => 'M-COB2', 'zona_id' => $zonaSemilla, 'capacidad' => 2,
        ]);
        self::assertSame(201, $res->status());
        $mesaBaja = (string) $this->data($res)['id'];
        $res = $this->despachar('DELETE', '/api/mesas/' . $mesaBaja);
        self::assertSame(200, $res->status());
        $res = $this->despachar('DELETE', '/api/mesas/zzzz0000000000000000mes');
        self::assertSame(404, $res->status());

        // Reservas: alta válida, validaciones, lectura, edición y estados.
        $res = $this->despachar('POST', '/api/reservas', [], [
            'nombre_cliente' => 'Ana Reserva',
            'comensales' => 2,
            'fecha_hora' => $this->futuro(7200),
            'mesa_id' => $mesaId,
        ]);
        self::assertSame(201, $res->status());
        $reservaId = (string) $this->data($res)['id'];

        $res = $this->despachar('POST', '/api/reservas', [], [
            'nombre_cliente' => 'Ayer', 'comensales' => 2, 'fecha_hora' => '2020-01-01 12:00:00',
        ]);
        self::assertSame(422, $res->status(), 'Una fecha pasada debe rechazarse.');
        $res = $this->despachar('POST', '/api/reservas', [], ['nombre_cliente' => 'X', 'comensales' => 0]);
        self::assertSame(422, $res->status());
        $res = $this->despachar('POST', '/api/reservas', [], [
            'nombre_cliente' => 'Exceso', 'comensales' => 50,
            'fecha_hora' => $this->futuro(10800), 'mesa_id' => $mesaId,
        ]);
        self::assertSame(409, $res->status(), 'Comensales sobre la capacidad debe dar 409.');

        $res = $this->despachar('GET', '/api/reservas', ['estado' => 'CONFIRMADA']);
        self::assertSame(200, $res->status());
        self::assertNotEmpty($this->data($res));
        $res = $this->despachar('GET', '/api/reservas/' . $reservaId);
        self::assertSame(200, $res->status());
        self::assertSame($reservaId, (string) $this->data($res)['id']);
        $res = $this->despachar('GET', '/api/reservas/zzzz0000000000000000res');
        self::assertSame(404, $res->status());
        $res = $this->despachar('PUT', '/api/reservas/' . $reservaId, [], ['comensales' => 3]);
        self::assertSame(200, $res->status());
        $res = $this->despachar('POST', '/api/reservas/' . $reservaId . '/estado', [], ['estado' => 'VOLANDO']);
        self::assertSame(422, $res->status());
        $res = $this->despachar('POST', '/api/reservas/' . $reservaId . '/estado', [], ['estado' => 'CANCELADA']);
        self::assertSame(200, $res->status());
        $res = $this->despachar('POST', '/api/reservas/' . $reservaId . '/estado', [], ['estado' => 'COMPLETADA']);
        self::assertSame(409, $res->status(), 'Solo las reservas CONFIRMADA cambian de estado.');

        $res = $this->despachar('POST', '/api/reservas', [], [
            'nombre_cliente' => 'Reserva Desechable', 'comensales' => 2, 'fecha_hora' => $this->futuro(14400),
        ]);
        self::assertSame(201, $res->status());
        $reservaBaja = (string) $this->data($res)['id'];
        $res = $this->despachar('DELETE', '/api/reservas/' . $reservaBaja);
        self::assertSame(200, $res->status());
        $res = $this->despachar('DELETE', '/api/reservas/zzzz0000000000000000res');
        self::assertSame(404, $res->status());
    }

    // ==========================================================================
    // PEDIDOS
    // ==========================================================================

    public function testPedidos(): void
    {
        $this->sesionAdmin();
        $productoId = $this->catalogoBasico()['producto_id'];

        $res = $this->despachar('POST', '/api/pedidos', [], [
            'canal' => 'TELEFONO',
            'modalidad' => 'RECOGER',
            'nombre_cliente' => 'Pedido Cobertura',
            'telefono_cliente' => '6645556667',
            'consentimiento_contacto' => true, // todo canal != POS lo exige (LFPDPPP).
            'items' => [['producto_id' => $productoId, 'cantidad' => 2]],
        ]);
        self::assertSame(201, $res->status());
        $pedidoId = (string) $this->data($res)['pedido_id'];

        // Validaciones del controlador (422 con claves anidadas).
        $res = $this->despachar('POST', '/api/pedidos', [], [
            'modalidad' => 'RECOGER', 'nombre_cliente' => 'X', 'canal' => 'POS', 'items' => [],
        ]);
        self::assertSame(422, $res->status());
        $res = $this->despachar('POST', '/api/pedidos', [], [
            'modalidad' => 'VUELO', 'nombre_cliente' => 'X',
            'items' => [['producto_id' => $productoId, 'cantidad' => 'cero']],
        ]);
        self::assertSame(422, $res->status());
        self::assertArrayHasKey('detalles', $this->json($res));
        $res = $this->despachar('POST', '/api/pedidos', [], [
            'canal' => 'TELEFONO', 'modalidad' => 'LOCAL', 'nombre_cliente' => 'Sin Tele',
            'consentimiento_contacto' => true,
            'items' => [['producto_id' => $productoId, 'cantidad' => 1]],
        ]);
        self::assertSame(422, $res->status(), 'TELEFONO exige teléfono (regla del servicio).');
        $res = $this->despachar('POST', '/api/pedidos', [], [
            'canal' => 'TELEFONO', 'modalidad' => 'LOCAL', 'nombre_cliente' => 'Sin Consentir',
            'telefono_cliente' => '6645556667',
            'items' => [['producto_id' => $productoId, 'cantidad' => 1]],
        ]);
        self::assertSame(422, $res->status(), 'El canal TELEFONO exige consentimiento de contacto.');

        // Listados con filtros (y filtro inválido 422).
        $res = $this->despachar('GET', '/api/pedidos', ['estado' => 'PENDIENTE', 'pagina' => '1']);
        $cuerpo = $this->json($res);
        self::assertSame(200, $res->status());
        self::assertArrayHasKey('total', $cuerpo);
        self::assertGreaterThanOrEqual(1, $cuerpo['total']);
        $res = $this->despachar('GET', '/api/pedidos', ['canal' => 'POS', 'buscar' => 'Cobertura']);
        self::assertSame(200, $res->status());
        $res = $this->despachar('GET', '/api/pedidos', ['estado' => 'FANTASMA']);
        self::assertSame(422, $res->status());
        $res = $this->despachar('GET', '/api/pedidos/' . $pedidoId);
        self::assertSame(200, $res->status());
        self::assertSame($pedidoId, (string) $this->data($res)['id']);
        $res = $this->despachar('GET', '/api/pedidos/zzzz0000000000000000ped');
        self::assertSame(404, $res->status());

        // Actualización (solo PENDIENTE) y transiciones de estado.
        $res = $this->despachar('PUT', '/api/pedidos/' . $pedidoId, [], ['notas' => 'Sin cebolla']);
        self::assertSame(200, $res->status());
        $res = $this->despachar('POST', '/api/pedidos/' . $pedidoId . '/transicion', [], ['estado' => 'VUELO']);
        self::assertSame(422, $res->status());
        $res = $this->despachar('POST', '/api/pedidos/' . $pedidoId . '/transicion', [], ['estado' => 'ENTREGADO']);
        self::assertSame(409, $res->status(), 'PENDIENTE -> ENTREGADO no es una transición válida.');
        $res = $this->despachar('POST', '/api/pedidos/' . $pedidoId . '/transicion', [], ['estado' => 'EN_PREPARACION']);
        self::assertSame(200, $res->status());

        // Reprogramación válida (EN_PREPARACION) e inválida.
        $res = $this->despachar('POST', '/api/pedidos/' . $pedidoId . '/reprogramar', [], [
            'hora_programada' => $this->futuro(10800),
        ]);
        self::assertSame(200, $res->status());
        $res = $this->despachar('POST', '/api/pedidos/' . $pedidoId . '/reprogramar', [], ['hora_programada' => 'maana']);
        self::assertSame(422, $res->status());

        // Borrado lógico: 409 fuera de PENDIENTE, 200 en PENDIENTE y 404.
        $res = $this->despachar('DELETE', '/api/pedidos/' . $pedidoId);
        self::assertSame(409, $res->status());
        $res = $this->despachar('POST', '/api/pedidos', [], [
            'modalidad' => 'LOCAL', 'nombre_cliente' => 'Pedido Desechable',
            'items' => [['producto_id' => $productoId, 'cantidad' => 1]],
        ]);
        self::assertSame(201, $res->status());
        $pedidoBaja = (string) $this->data($res)['pedido_id'];
        $res = $this->despachar('DELETE', '/api/pedidos/' . $pedidoBaja);
        self::assertSame(200, $res->status());
        $res = $this->despachar('DELETE', '/api/pedidos/zzzz0000000000000000ped');
        self::assertSame(404, $res->status());
    }

    // ==========================================================================
    // PROVEEDORES
    // ==========================================================================

    public function testProveedores(): void
    {
        $this->sesionAdmin();
        $proveedorId = $this->proveedor();

        $res = $this->despachar('POST', '/api/proveedores', [], ['razon_social' => 'Insumos Cobertura SA de CV']);
        self::assertSame(409, $res->status(), 'Razón social duplicada debe dar 409.');
        $res = $this->despachar('POST', '/api/proveedores', [], ['razon_social' => 'Mal Email', 'email' => 'no-es-email']);
        self::assertSame(422, $res->status());
        $res = $this->despachar('POST', '/api/proveedores', [], ['contacto' => 'sin razón social']);
        self::assertSame(422, $res->status());

        $res = $this->despachar('GET', '/api/proveedores', ['pagina' => '1', 'buscar' => 'Cobertura']);
        $cuerpo = $this->json($res);
        self::assertSame(200, $res->status());
        self::assertArrayHasKey('total', $cuerpo);
        self::assertGreaterThanOrEqual(1, $cuerpo['total']);
        $res = $this->despachar('GET', '/api/proveedores', ['activo' => '1']);
        self::assertSame(200, $res->status());
        $res = $this->despachar('GET', '/api/proveedores/' . $proveedorId);
        self::assertSame(200, $res->status());
        self::assertSame($proveedorId, (string) $this->data($res)['id']);
        $res = $this->despachar('GET', '/api/proveedores/zzzz0000000000000000prv');
        self::assertSame(404, $res->status());
        $res = $this->despachar('PUT', '/api/proveedores/' . $proveedorId, [], ['contacto' => 'Laurita']);
        self::assertSame(200, $res->status());

        $res = $this->despachar('POST', '/api/proveedores', [], ['razon_social' => 'Proveedor Desechable']);
        self::assertSame(201, $res->status());
        $proveedorBaja = (string) $this->data($res)['id'];
        $res = $this->despachar('DELETE', '/api/proveedores/' . $proveedorBaja);
        self::assertSame(200, $res->status());
        $res = $this->despachar('DELETE', '/api/proveedores/zzzz0000000000000000prv');
        self::assertSame(404, $res->status());
    }

    // ==========================================================================
    // COMPRAS Y CUENTAS POR PAGAR
    // ==========================================================================

    public function testCompras(): void
    {
        $this->sesionAdmin();
        $proveedorId = $this->proveedor();
        $productoId = $this->catalogoBasico()['ingrediente_id'];

        $res = $this->despachar('POST', '/api/compras/ordenes', [], [
            'proveedor_id' => $proveedorId,
            'items' => [['producto_id' => $productoId, 'cantidad' => 5, 'precio_unitario' => '10.00']],
        ]);
        self::assertSame(201, $res->status());
        $cuerpo = $this->json($res);
        $ordenId = (string) $cuerpo['data']['id'];
        self::assertSame('EMITIDA', (string) $cuerpo['data']['estado']);
        $itemId = (string) $cuerpo['data']['items'][0]['id'];

        $res = $this->despachar('POST', '/api/compras/ordenes', [], ['proveedor_id' => $proveedorId]);
        self::assertSame(422, $res->status(), 'Una orden sin items debe dar 422.');
        $res = $this->despachar('POST', '/api/compras/ordenes', [], ['items' => [['producto_id' => $productoId]]]);
        self::assertSame(422, $res->status());

        $res = $this->despachar('GET', '/api/compras/ordenes', ['estado' => 'EMITIDA', 'pagina' => '1']);
        $cuerpo = $this->json($res);
        self::assertSame(200, $res->status());
        self::assertArrayHasKey('total', $cuerpo);
        self::assertGreaterThanOrEqual(1, $cuerpo['total']);
        $res = $this->despachar('GET', '/api/compras/ordenes', ['estado' => 'FANTASMA']);
        self::assertSame(422, $res->status());
        $res = $this->despachar('GET', '/api/compras/ordenes/' . $ordenId);
        self::assertSame(200, $res->status());
        self::assertSame($ordenId, (string) $this->data($res)['id']);
        $res = $this->despachar('GET', '/api/compras/ordenes/zzzz0000000000000000ord');
        self::assertSame(404, $res->status());

        // Recepción parcial (200) y validaciones de items.
        $res = $this->despachar('POST', '/api/compras/ordenes/' . $ordenId . '/recibir', [], [
            'items' => [['item_orden_id' => $itemId, 'cantidad' => 5]], 'notas' => 'Recepción completa',
        ]);
        self::assertSame(200, $res->status());
        self::assertArrayHasKey('data', $this->json($res));
        $res = $this->despachar('POST', '/api/compras/ordenes/' . $ordenId . '/recibir', [], ['items' => []]);
        self::assertSame(422, $res->status());

        // Cuentas por pagar generadas por la recepción.
        $res = $this->despachar('GET', '/api/compras/cuentas-pagar', ['estado' => 'PENDIENTE', 'pagina' => '1']);
        $cuerpo = $this->json($res);
        self::assertSame(200, $res->status());
        self::assertGreaterThanOrEqual(1, $cuerpo['total']);
        $cuentaId = (string) $cuerpo['data'][0]['id'];
        $res = $this->despachar('GET', '/api/compras/cuentas-pagar/zzzz0000000000000000cue');
        self::assertSame(404, $res->status());
        $res = $this->despachar('GET', '/api/compras/cuentas-pagar/' . $cuentaId);
        self::assertSame(200, $res->status());

        $res = $this->despachar('POST', '/api/compras/cuentas-pagar/' . $cuentaId . '/pagar', [], [
            'monto' => '10.00', 'metodo' => 'BITCOIN',
        ]);
        self::assertSame(422, $res->status());
        $res = $this->despachar('POST', '/api/compras/cuentas-pagar/' . $cuentaId . '/pagar', [], [
            'monto' => '10.00', 'metodo' => 'EFECTIVO', 'notas' => 'Abono parcial',
        ]);
        self::assertSame(200, $res->status());
        self::assertArrayHasKey('data', $this->json($res));

        // Cancelación de una orden EMITIDA (y su 422 sin motivo).
        $res = $this->despachar('POST', '/api/compras/ordenes', [], [
            'proveedor_id' => $proveedorId,
            'items' => [['producto_id' => $productoId, 'cantidad' => 1, 'precio_unitario' => '4.00']],
        ]);
        self::assertSame(201, $res->status());
        $ordenBaja = (string) $this->data($res)['id'];
        $res = $this->despachar('POST', '/api/compras/ordenes/' . $ordenBaja . '/cancelar', [], []);
        self::assertSame(422, $res->status());
        $res = $this->despachar('POST', '/api/compras/ordenes/' . $ordenBaja . '/cancelar', [], ['motivo' => 'Error de captura']);
        self::assertSame(200, $res->status());
        $res = $this->despachar('POST', '/api/compras/ordenes/' . $ordenBaja . '/cancelar', [], ['motivo' => 'Otra vez']);
        self::assertSame(409, $res->status(), 'Una orden CANCELADA no se vuelve a cancelar.');
    }

    // ==========================================================================
    // TURNOS Y PROPINAS
    // ==========================================================================

    public function testTurnos(): void
    {
        $this->sesionAdmin();
        $admin = $this->admin();

        // Configuración de propinas: 404 sin config, alta (200) y 422.
        $res = $this->despachar('GET', '/api/turnos/propinas/config');
        self::assertSame(404, $res->status(), 'Sin configuración de propinas debe dar 404.');
        $res = $this->despachar('PUT', '/api/turnos/propinas/config', [], [
            'metodo' => 'IGUAL', 'porcentaje_cocina' => '10', 'porcentaje_servicio' => '90',
        ]);
        self::assertSame(200, $res->status());
        $res = $this->despachar('PUT', '/api/turnos/propinas/config', [], [
            'metodo' => 'AZAR', 'porcentaje_cocina' => '10', 'porcentaje_servicio' => '90',
        ]);
        self::assertSame(422, $res->status());
        $res = $this->despachar('GET', '/api/turnos/propinas/config');
        self::assertSame(200, $res->status());
        self::assertArrayHasKey('data', $this->json($res));

        // Programación de turnos.
        $res = $this->despachar('POST', '/api/turnos', [], [
            'usuario_id' => $admin['id'],
            'hora_inicio' => $this->futuro(3600),
            'hora_fin' => $this->futuro(32400),
        ]);
        self::assertSame(201, $res->status());
        $turnoId = (string) $this->data($res)['id'];

        $res = $this->despachar('POST', '/api/turnos', [], [
            'usuario_id' => $admin['id'],
            'hora_inicio' => $this->futuro(7200),
            'hora_fin' => $this->futuro(7200),
        ]);
        self::assertSame(422, $res->status(), 'hora_fin igual a hora_inicio debe dar 422.');
        $res = $this->despachar('POST', '/api/turnos', [], [
            'usuario_id' => 'zzzz0000000000000000usr',
            'hora_inicio' => $this->futuro(3600),
            'hora_fin' => $this->futuro(32400),
        ]);
        self::assertSame(422, $res->status());
        $res = $this->despachar('POST', '/api/turnos', [], [
            'usuario_id' => $admin['id'],
            'hora_inicio' => $this->futuro(5400),
            'hora_fin' => $this->futuro(7200),
        ]);
        self::assertSame(409, $res->status(), 'Un turno traslapado debe dar 409.');

        $res = $this->despachar('GET', '/api/turnos', ['pagina' => '1']);
        $cuerpo = $this->json($res);
        self::assertSame(200, $res->status());
        self::assertArrayHasKey('total', $cuerpo);
        self::assertGreaterThanOrEqual(1, $cuerpo['total']);
        $res = $this->despachar('GET', '/api/turnos/' . $turnoId);
        self::assertSame(200, $res->status());
        self::assertSame($turnoId, (string) $this->data($res)['id']);
        $res = $this->despachar('GET', '/api/turnos/zzzz0000000000000000tur');
        self::assertSame(404, $res->status());
        $res = $this->despachar('PUT', '/api/turnos/' . $turnoId, [], ['notas' => 'Turno de prueba']);
        self::assertSame(200, $res->status());

        // Ciclo PROGRAMADO -> EN_CURSO -> CERRADO. iniciar() YA abre la
        // asistencia de entrada (asistenciaInsert dentro de la transacción):
        // la salida la cierra y una segunda entrada vuelve a abrirla para
        // que cerrar() encuentre una asistencia abierta.
        $res = $this->despachar('POST', '/api/turnos/' . $turnoId . '/iniciar');
        self::assertSame(200, $res->status());
        $res = $this->despachar('POST', '/api/turnos/' . $turnoId . '/iniciar');
        self::assertSame(409, $res->status(), 'Un turno EN_CURSO no se vuelve a iniciar.');
        $res = $this->despachar('POST', '/api/turnos/' . $turnoId . '/asistencia', [], ['accion' => 'vuelo']);
        self::assertSame(422, $res->status());
        $res = $this->despachar('POST', '/api/turnos/' . $turnoId . '/asistencia', [], ['accion' => 'salida']);
        self::assertSame(200, $res->status(), 'Cierra la asistencia que iniciar() dejó abierta.');
        $res = $this->despachar('POST', '/api/turnos/' . $turnoId . '/asistencia', [], ['accion' => 'salida']);
        self::assertSame(409, $res->status(), 'No hay dos salidas sin una nueva entrada.');
        $res = $this->despachar('POST', '/api/turnos/' . $turnoId . '/asistencia', [], ['accion' => 'entrada']);
        self::assertSame(200, $res->status());
        $res = $this->despachar('POST', '/api/turnos/' . $turnoId . '/cerrar');
        self::assertSame(200, $res->status());

        // Distribución de propinas del turno cerrado (y sus errores).
        $res = $this->despachar('GET', '/api/turnos/propinas/distribucion', ['turno_id' => $turnoId]);
        self::assertSame(200, $res->status());
        $datos = $this->data($res);
        foreach (['total_propinas', 'metodo', 'desglose'] as $clave) {
            self::assertArrayHasKey($clave, $datos);
        }
        $res = $this->despachar('GET', '/api/turnos/propinas/distribucion');
        self::assertSame(422, $res->status());
        $res = $this->despachar('GET', '/api/turnos/propinas/distribucion', ['turno_id' => 'zzzz0000000000000000tur']);
        self::assertSame(404, $res->status());

        // Ausencia y borrado de turnos PROGRAMADO.
        $res = $this->despachar('POST', '/api/turnos', [], [
            'usuario_id' => $admin['id'],
            'hora_inicio' => $this->futuro(90000),
            'hora_fin' => $this->futuro(118800),
        ]);
        self::assertSame(201, $res->status());
        $turnoAusente = (string) $this->data($res)['id'];
        $res = $this->despachar('POST', '/api/turnos/' . $turnoAusente . '/marcar-ausente');
        self::assertSame(200, $res->status());
        $res = $this->despachar('POST', '/api/turnos/' . $turnoAusente . '/iniciar');
        self::assertSame(409, $res->status(), 'Un turno AUSENTE no se puede iniciar.');

        $res = $this->despachar('POST', '/api/turnos', [], [
            'usuario_id' => $admin['id'],
            'hora_inicio' => $this->futuro(180000),
            'hora_fin' => $this->futuro(208800),
        ]);
        self::assertSame(201, $res->status());
        $turnoBaja = (string) $this->data($res)['id'];
        $res = $this->despachar('DELETE', '/api/turnos/' . $turnoBaja);
        self::assertSame(200, $res->status());
        $res = $this->despachar('DELETE', '/api/turnos/' . $turnoId);
        self::assertSame(409, $res->status(), 'Un turno CERRADO no se puede borrar.');
        $res = $this->despachar('DELETE', '/api/turnos/zzzz0000000000000000tur');
        self::assertSame(404, $res->status());
    }

    // ==========================================================================
    // USUARIOS
    // ==========================================================================

    public function testUsuarios(): void
    {
        $this->sesionAdmin();
        $admin = $this->admin();

        // Los usuarios operativos se asocian a un empleado ACTIVO: se
        // siembran dos empleados propios para el CAJERO y el COCINA.
        $res = $this->despachar('POST', '/api/empleados', [], [
            'nombre' => 'Empleado', 'apellido_paterno' => 'Cajero Cob',
        ]);
        self::assertSame(201, $res->status());
        $empleadoCajero = (string) $this->data($res)['id'];
        $res = $this->despachar('POST', '/api/empleados', [], [
            'nombre' => 'Empleado', 'apellido_paterno' => 'Cocina Cob',
        ]);
        self::assertSame(201, $res->status());
        $empleadoCocina = (string) $this->data($res)['id'];

        $res = $this->despachar('POST', '/api/usuarios', [], [
            'email' => 'cajero-cob@cig.test',
            'password' => 'ClaveSegura9',
            'nombre_completo' => 'Cajero Cobertura',
            'rol' => 'CAJERO',
            'empleado_id' => $empleadoCajero,
        ]);
        self::assertSame(201, $res->status());
        $usuarioId = (string) $this->data($res)['id'];

        // Sin empleado asociado el usuario operativo se rechaza (422).
        $res = $this->despachar('POST', '/api/usuarios', [], [
            'email' => 'sin-empleado@cig.test', 'password' => 'ClaveSegura9', 'rol' => 'CAJERO',
        ]);
        self::assertSame(422, $res->status(), 'Un usuario operativo exige empleado activo.');
        $res = $this->despachar('POST', '/api/usuarios', [], [
            'email' => 'cajero-cob@cig.test', 'password' => 'ClaveSegura9', 'rol' => 'CAJERO',
            'nombre_completo' => 'Duplicado', 'empleado_id' => $empleadoCocina,
        ]);
        self::assertSame(409, $res->status(), 'Email duplicado debe dar 409: ' . $res->body());
        $res = $this->despachar('POST', '/api/usuarios', [], [
            'email' => 'rol-malo@cig.test', 'password' => 'ClaveSegura9', 'rol' => 'DUEÑO',
            'nombre_completo' => 'Rol Malo',
        ]);
        self::assertSame(422, $res->status());
        $res = $this->despachar('POST', '/api/usuarios', [], [
            'email' => 'mal', 'password' => 'ClaveSegura9', 'rol' => 'CAJERO',
            'nombre_completo' => 'Email Malo',
        ]);
        self::assertSame(422, $res->status());
        $res = $this->despachar('POST', '/api/usuarios', [], [
            'email' => 'empleado-tomado@cig.test', 'password' => 'ClaveSegura9', 'rol' => 'CAJERO',
            'nombre_completo' => 'Empleado Tomado', 'empleado_id' => $admin['empleado_id'],
        ]);
        self::assertSame(409, $res->status(), 'Un empleado ya vinculado debe dar 409 (regla 1:1).');

        $res = $this->despachar('GET', '/api/usuarios', ['pagina' => '1']);
        $cuerpo = $this->json($res);
        self::assertSame(200, $res->status());
        self::assertArrayHasKey('total', $cuerpo);
        self::assertGreaterThanOrEqual(2, $cuerpo['total']);
        $res = $this->despachar('GET', '/api/usuarios/' . $usuarioId);
        self::assertSame(200, $res->status());
        self::assertSame($usuarioId, (string) $this->data($res)['id']);
        $res = $this->despachar('GET', '/api/usuarios/zzzz0000000000000000usr');
        self::assertSame(404, $res->status());

        $res = $this->despachar('PUT', '/api/usuarios/' . $usuarioId, [], ['nombre_completo' => 'Cajero Cobertura Dos']);
        self::assertSame(200, $res->status());
        $res = $this->despachar('PUT', '/api/usuarios/' . $usuarioId, [], ['empleado_id' => '']);
        self::assertSame(422, $res->status(), 'Desasociar a un usuario operativo de su empleado se rechaza.');
        $res = $this->despachar('PUT', '/api/usuarios/' . $usuarioId, [], ['rol' => 'DUEÑO']);
        self::assertSame(422, $res->status());

        $res = $this->despachar('POST', '/api/usuarios/' . $usuarioId . '/bloquear', [], [
            'bloquear' => true, 'motivo' => 'Prueba de bloqueo',
        ]);
        self::assertSame(200, $res->status());
        self::assertTrue($this->data($res)['bloqueado']);
        $res = $this->despachar('POST', '/api/usuarios/' . $usuarioId . '/bloquear', [], ['motivo' => 'sin bandera']);
        self::assertSame(422, $res->status());
        $res = $this->despachar('POST', '/api/usuarios/' . $usuarioId . '/bloquear', [], ['bloquear' => false]);
        self::assertSame(200, $res->status());
        self::assertFalse($this->data($res)['bloqueado']);

        $res = $this->despachar('POST', '/api/usuarios', [], [
            'email' => 'cocina-cob@cig.test', 'password' => 'ClaveSegura9', 'rol' => 'COCINA',
            'nombre_completo' => 'Cocina Cobertura', 'empleado_id' => $empleadoCocina,
        ]);
        self::assertSame(201, $res->status());
        $usuarioBaja = (string) $this->data($res)['id'];
        $res = $this->despachar('DELETE', '/api/usuarios/' . $usuarioBaja);
        self::assertSame(200, $res->status());
        $res = $this->despachar('DELETE', '/api/usuarios/' . $usuarioId);
        self::assertSame(200, $res->status());
        $res = $this->despachar('DELETE', '/api/usuarios/zzzz0000000000000000usr');
        self::assertSame(404, $res->status());
    }

    // ==========================================================================
    // REPORTES (ANTES de Caja/Ventas: la conciliación sin cierres da 404)
    // ==========================================================================

    public function testReportes(): void
    {
        $this->sesionAdmin();
        $this->reiniciarCaja(); // sin cierres previos: la conciliación da 404.

        // Listado y catálogo de tipos.
        $res = $this->despachar('GET', '/api/reportes', ['pagina' => '1']);
        $cuerpo = $this->json($res);
        self::assertSame(200, $res->status());
        foreach (['data', 'total', 'pagina', 'por_pagina'] as $clave) {
            self::assertArrayHasKey($clave, $cuerpo);
        }
        $res = $this->despachar('GET', '/api/reportes/tipos');
        self::assertSame(200, $res->status());
        self::assertGreaterThanOrEqual(8, count($this->data($res)));
        $res = $this->despachar('GET', '/api/reportes/zzzz0000000000000000rep');
        self::assertSame(404, $res->status());

        // Generación en los tres formatos.
        $res = $this->despachar('POST', '/api/reportes', [], ['tipo' => 'INVENTARIO_ACTUAL', 'formato' => 'CSV']);
        self::assertSame(201, $res->status());
        $reporteCsv = (string) $this->data($res)['id'];
        self::assertSame('COMPLETADO', (string) $this->data($res)['estado']);

        $res = $this->despachar('POST', '/api/reportes', [], [
            'tipo' => 'VENTAS_DIARIAS',
            'formato' => 'PDF',
            'parametros' => ['fecha_desde' => '2026-12-01', 'fecha_hasta' => '2026-12-31'],
        ]);
        self::assertSame(201, $res->status());
        $reportePdf = (string) $this->data($res)['id'];

        $res = $this->despachar('POST', '/api/reportes', [], [
            'tipo' => 'CLIENTES_TOP',
            'formato' => 'XLSX',
            'parametros' => ['limite' => 5],
        ]);
        self::assertSame(201, $res->status());

        // Validaciones de generación.
        $res = $this->despachar('POST', '/api/reportes', [], ['tipo' => 'TIPO_FANTASMA', 'formato' => 'CSV']);
        self::assertSame(422, $res->status());
        $res = $this->despachar('POST', '/api/reportes', [], ['tipo' => 'INVENTARIO_ACTUAL', 'formato' => 'TXT']);
        self::assertSame(422, $res->status());
        $res = $this->despachar('POST', '/api/reportes', [], ['tipo' => 'INVENTARIO_ACTUAL']);
        self::assertSame(422, $res->status());
        $res = $this->despachar('POST', '/api/reportes', [], [
            'tipo' => 'INVENTARIO_ACTUAL', 'formato' => 'CSV', 'parametros' => 'no-objeto',
        ]);
        self::assertSame(422, $res->status());

        // Conciliación SIN cierres de caja: el reporte queda FALLIDO (404).
        $res = $this->despachar('POST', '/api/reportes', [], ['tipo' => 'CONCILIACION_CAJA', 'formato' => 'CSV']);
        self::assertSame(404, $res->status(), 'Sin cierres de caja no hay conciliación.');
        $consulta = self::$pdo->query("SELECT id FROM reportes WHERE estado = 'FALLIDO' LIMIT 1");
        $fallidoId = (string) ($consulta->fetch(PDO::FETCH_ASSOC)['id'] ?? '');
        self::assertNotSame('', $fallidoId, 'El intento fallido debe persistir en estado FALLIDO.');
        $res = $this->despachar('GET', '/api/reportes/' . $fallidoId);
        self::assertSame(200, $res->status());
        $res = $this->despachar('GET', '/api/reportes/' . $fallidoId . '/descargar');
        self::assertSame(404, $res->status(), 'Un reporte FALLIDO no se descarga.');

        // Detalle, descarga con integridad y filtros del listado.
        $res = $this->despachar('GET', '/api/reportes/' . $reporteCsv);
        self::assertSame(200, $res->status());
        self::assertSame($reporteCsv, (string) $this->data($res)['id']);
        $res = $this->despachar('GET', '/api/reportes/' . $reporteCsv . '/descargar');
        self::assertSame(200, $res->status());
        $cabeceras = $res->headers();
        self::assertArrayHasKey('Content-Disposition', $cabeceras);
        self::assertArrayHasKey('X-Integrity-SHA256', $cabeceras);
        self::assertNotSame('', $res->body());
        $res = $this->despachar('GET', '/api/reportes/zzzz0000000000000000rep/descargar');
        self::assertSame(404, $res->status());

        $res = $this->despachar('GET', '/api/reportes', ['tipo' => 'VENTAS_DIARIAS', 'por_pagina' => '5']);
        self::assertSame(200, $res->status());
        $res = $this->despachar('GET', '/api/reportes', ['estado' => 'COMPLETADO']);
        self::assertSame(200, $res->status());
        $res = $this->despachar('GET', '/api/reportes', ['estado' => 'FALLIDO']);
        self::assertSame(200, $res->status());
        $res = $this->despachar('GET', '/api/reportes', ['tipo' => 'TIPO_FANTASMA']);
        self::assertSame(422, $res->status());
        $res = $this->despachar('GET', '/api/reportes', ['estado' => 'IMAGINARIO']);
        self::assertSame(422, $res->status());
    }

    // ==========================================================================
    // CAJA
    // ==========================================================================

    public function testCaja(): void
    {
        $this->sesionAdmin();
        $this->reiniciarCaja();

        $res = $this->despachar('GET', '/api/caja/actual');
        self::assertSame(200, $res->status());
        self::assertNull($this->json($res)['data'], 'Sin apertura la sesión activa es null.');

        $res = $this->despachar('POST', '/api/caja/apertura', [], [
            'apertura_mxn' => '100.00', 'apertura_usd' => '10.00', 'tipo_cambio_dia' => '17.00',
        ]);
        self::assertSame(201, $res->status());
        $res = $this->despachar('POST', '/api/caja/apertura', [], [
            'apertura_mxn' => '1.00', 'apertura_usd' => '1.00', 'tipo_cambio_dia' => '17.00',
        ]);
        self::assertSame(409, $res->status(), 'No se abre caja dos veces.');
        $res = $this->despachar('POST', '/api/caja/apertura', [], ['apertura_mxn' => '100.00']);
        self::assertSame(422, $res->status());

        $res = $this->despachar('POST', '/api/caja/gastos', [], [
            'descripcion' => 'Material de limpieza', 'monto' => '1.00', 'moneda' => 'MXN',
        ]);
        self::assertSame(201, $res->status());
        $res = $this->despachar('POST', '/api/caja/gastos', [], ['descripcion' => 'x', 'monto' => '1.00', 'moneda' => 'EUR']);
        self::assertSame(422, $res->status());

        $res = $this->despachar('GET', '/api/caja/gastos', ['pagina' => '1']);
        $cuerpo = $this->json($res);
        self::assertSame(200, $res->status());
        self::assertGreaterThanOrEqual(1, $cuerpo['total']);
        $res = $this->despachar('GET', '/api/caja/resumen');
        self::assertSame(200, $res->status());
        self::assertArrayHasKey('data', $this->json($res));
        $res = $this->despachar('GET', '/api/caja/actual');
        self::assertSame(200, $res->status());
        self::assertIsArray($this->data($res));

        // Cierre cuadrado (sin autorización) y segundo cierre 409.
        $res = $this->despachar('POST', '/api/caja/cierre', [], [
            'efectivo_real_mxn' => '99.00', 'efectivo_real_usd' => '10.00', 'notas' => 'Cuadre exacto',
        ]);
        self::assertSame(200, $res->status());
        $res = $this->despachar('POST', '/api/caja/cierre', [], [
            'efectivo_real_mxn' => '99.00', 'efectivo_real_usd' => '10.00',
        ]);
        self::assertSame(409, $res->status(), 'Sin sesión abierta el cierre se rechaza.');
        $res = $this->despachar('POST', '/api/caja/cierre', [], ['efectivo_real_mxn' => '1.00']);
        self::assertSame(422, $res->status());

        // La conciliación AHORA encuentra el cierre reciente (rama feliz).
        $res = $this->despachar('POST', '/api/reportes', [], ['tipo' => 'CONCILIACION_CAJA', 'formato' => 'CSV']);
        self::assertSame(201, $res->status());
        self::assertSame('COMPLETADO', (string) $this->data($res)['estado']);

        // Apertura + cierre con diferencia excedida: exige contraseña de
        // gerencia; la del ADMIN sembrado la autoriza (200).
        $res = $this->despachar('POST', '/api/caja/apertura', [], [
            'apertura_mxn' => '100.00', 'apertura_usd' => '10.00', 'tipo_cambio_dia' => '17.00',
        ]);
        self::assertSame(201, $res->status());
        $res = $this->despachar('POST', '/api/caja/cierre', [], [
            'efectivo_real_mxn' => '50.00', 'efectivo_real_usd' => '10.00',
        ]);
        self::assertSame(403, $res->status(), 'Sin contraseña de gerencia la diferencia excedida se rechaza.');
        $res = $this->despachar('POST', '/api/caja/cierre', [], [
            'efectivo_real_mxn' => '50.00', 'efectivo_real_usd' => '10.00',
            'autorizacion_password' => self::CLAVE_ADMIN,
        ]);
        self::assertSame(200, $res->status(), 'La contraseña del ADMIN autoriza el descuadre.');
    }

    // ==========================================================================
    // VENTAS
    // ==========================================================================

    public function testVentas(): void
    {
        $this->sesionAdmin();
        $this->reiniciarCaja();
        $productoId = $this->catalogoBasico()['producto_id'];

        // Sin caja abierta el alta de venta se rechaza (409).
        $res = $this->despachar('POST', '/api/ventas', [], $this->ventaValida($productoId));
        self::assertSame(409, $res->status(), 'Debe abrir caja antes de registrar ventas.');

        $res = $this->despachar('POST', '/api/caja/apertura', [], [
            'apertura_mxn' => '100.00', 'apertura_usd' => '10.00', 'tipo_cambio_dia' => '17.00',
        ]);
        self::assertSame(201, $res->status());

        $res = $this->despachar('POST', '/api/ventas', [], $this->ventaValida($productoId));
        self::assertSame(201, $res->status(), 'La venta válida con caja abierta debe registrarse.');
        $datos = $this->data($res);
        foreach (['venta_id', 'numero_venta', 'monto_total'] as $clave) {
            self::assertArrayHasKey($clave, $datos);
        }
        $ventaId = (string) $datos['venta_id'];

        // Venta con descuento manual y propina (ramas de validarVenta).
        $cuerpo = $this->ventaValida($productoId);
        $cuerpo['descuento'] = ['monto' => '10.00', 'motivo' => 'Cortesía de la casa'];
        $cuerpo['propina'] = '5.00';
        $cuerpo['pagos'][0]['monto'] = '95.00';
        $cuerpo['pagos'][0]['monto_recibido'] = '95.00';
        $res = $this->despachar('POST', '/api/ventas', [], $cuerpo);
        self::assertSame(201, $res->status());
        $ventaDescuento = (string) $this->data($res)['venta_id'];

        // 422s de validarVenta: descuento roto, items no-array, pagos de más
        // y modificador_ids inválido.
        $cuerpo = $this->ventaValida($productoId);
        $cuerpo['descuento'] = ['monto' => '10.00'];
        $res = $this->despachar('POST', '/api/ventas', [], $cuerpo);
        self::assertSame(422, $res->status());
        $cuerpo = $this->ventaValida($productoId);
        $cuerpo['items'] = 'no-array';
        $res = $this->despachar('POST', '/api/ventas', [], $cuerpo);
        self::assertSame(422, $res->status());
        $cuerpo = $this->ventaValida($productoId);
        $cuerpo['items'][0]['modificador_ids'] = 'no-array';
        $res = $this->despachar('POST', '/api/ventas', [], $cuerpo);
        self::assertSame(422, $res->status());
        $cuerpo = $this->ventaValida($productoId);
        $cuerpo['pagos'] = array_fill(0, 4, $cuerpo['pagos'][0]);
        $res = $this->despachar('POST', '/api/ventas', [], $cuerpo);
        self::assertSame(422, $res->status(), 'Máximo 3 pagos por venta.');

        // Listados y detalle.
        $res = $this->despachar('GET', '/api/ventas', ['estado' => 'COMPLETADA', 'pagina' => '1']);
        $cuerpo = $this->json($res);
        self::assertSame(200, $res->status());
        self::assertGreaterThanOrEqual(2, $cuerpo['total']);
        $res = $this->despachar('GET', '/api/ventas', ['estado' => 'FANTASMA']);
        self::assertSame(422, $res->status());
        $res = $this->despachar('GET', '/api/ventas/' . $ventaId);
        $datos = $this->data($res);
        self::assertSame(200, $res->status());
        self::assertArrayHasKey('items', $datos);
        self::assertArrayHasKey('pagos', $datos);
        $res = $this->despachar('GET', '/api/ventas/zzzz0000000000000000ven');
        self::assertSame(404, $res->status());

        // Anulación (solo ADMIN/GERENTE): 200, 422 y 409 al repetirla.
        $res = $this->despachar('POST', '/api/ventas/' . $ventaDescuento . '/anular', [], []);
        self::assertSame(422, $res->status());
        $res = $this->despachar('POST', '/api/ventas/' . $ventaDescuento . '/anular', [], ['motivo' => 'Error de captura']);
        self::assertSame(200, $res->status());
        $res = $this->despachar('POST', '/api/ventas/' . $ventaDescuento . '/anular', [], ['motivo' => 'Otra vez']);
        self::assertSame(409, $res->status(), 'Una venta ANULADA no se anula dos veces.');
    }

    /**
     * Cuerpo de venta válido (2 x 50.00 = 100.00, pago exacto en efectivo).
     *
     * @return array<string, mixed>
     */
    private function ventaValida(string $productoId): array
    {
        return [
            'moneda' => 'MXN',
            'propina' => '0.00',
            'items' => [
                ['producto_id' => $productoId, 'variante_id' => null, 'cantidad' => 2, 'modificador_ids' => []],
            ],
            'pagos' => [
                [
                    'metodo' => 'EFECTIVO', 'moneda' => 'MXN', 'monto' => '100.00', 'monto_recibido' => '100.00',
                ],
            ],
        ];
    }

    // ==========================================================================
    // POS Y DASHBOARD
    // ==========================================================================

    public function testPosYDashboard(): void
    {
        $this->sesionAdmin();

        // El contrato POS se verifica con la caja abierta por este mismo
        // test (independiente del orden de ejecución).
        $this->reiniciarCaja();
        $this->catalogoBasico(); // el POS muestra productos existan o no tests previos.
        $res = $this->despachar('POST', '/api/caja/apertura', [], [
            'apertura_mxn' => '100.00', 'apertura_usd' => '10.00', 'tipo_cambio_dia' => '17.00',
        ]);
        self::assertSame(201, $res->status());

        $res = $this->despachar('GET', '/api/pos/catalogo');
        self::assertSame(200, $res->status());
        $datos = $this->data($res);
        foreach (['categorias', 'productos', 'promociones', 'moneda', 'iva', 'caja_abierta', 'tipo_cambio_dia'] as $clave) {
            self::assertArrayHasKey($clave, $datos, "El catálogo POS debe traer '$clave'.");
        }
        self::assertSame('MXN', $datos['moneda']);
        self::assertTrue($datos['caja_abierta'], 'La apertura de este test deja la caja abierta.');
        self::assertNotEmpty($datos['productos']);

        $res = $this->despachar('GET', '/api/dashboard/kpis');
        self::assertSame(200, $res->status());
        self::assertArrayHasKey('data', $this->json($res));
    }

    // ==========================================================================
    // INVENTARIO
    // ==========================================================================

    public function testInventario(): void
    {
        $this->sesionAdmin();
        $productoId = $this->catalogoBasico()['ingrediente_id'];
        $almacenPrincipal = '0a1b2c3d4e5f60718293a4b6'; // 'Almacén Principal' (semilla).

        // Almacenes: alta, detalle, edición y borrado.
        $res = $this->despachar('POST', '/api/inventario/almacenes', [], [
            'codigo' => 'ALM-COB', 'nombre' => 'Almacén Cobertura', 'descripcion' => 'Depósito de pruebas',
        ]);
        self::assertSame(201, $res->status());
        $almacenId = (string) $this->data($res)['id'];
        $res = $this->despachar('POST', '/api/inventario/almacenes', [], ['nombre' => 'sin codigo']);
        self::assertSame(422, $res->status());
        $res = $this->despachar('GET', '/api/inventario/almacenes');
        self::assertSame(200, $res->status());
        self::assertGreaterThanOrEqual(2, count($this->data($res)));
        $res = $this->despachar('GET', '/api/inventario/almacenes/' . $almacenId);
        self::assertSame(200, $res->status());
        self::assertSame($almacenId, (string) $this->data($res)['id']);
        $res = $this->despachar('GET', '/api/inventario/almacenes/zzzz0000000000000000alm');
        self::assertSame(404, $res->status());
        $res = $this->despachar('PUT', '/api/inventario/almacenes/' . $almacenId, [], ['nombre' => 'Almacén Cobertura Dos']);
        self::assertSame(200, $res->status());

        // Movimientos ENTRADA/SALIDA y sus validaciones.
        $res = $this->despachar('POST', '/api/inventario/movimientos', [], [
            'tipo' => 'ENTRADA', 'almacen_id' => $almacenId,
            'items' => [['producto_id' => $productoId, 'cantidad' => 50]],
        ]);
        self::assertSame(201, $res->status());
        $res = $this->despachar('POST', '/api/inventario/movimientos', [], [
            'tipo' => 'SALIDA', 'almacen_id' => $almacenId,
            'items' => [['producto_id' => $productoId, 'cantidad' => 10]],
        ]);
        self::assertSame(201, $res->status());
        $res = $this->despachar('POST', '/api/inventario/movimientos', [], [
            'tipo' => 'SALIDA', 'almacen_id' => $almacenId,
            'items' => [['producto_id' => $productoId, 'cantidad' => 9999]],
        ]);
        self::assertSame(409, $res->status(), 'Una salida mayor que la existencia debe dar 409.');
        $res = $this->despachar('POST', '/api/inventario/movimientos', [], ['tipo' => 'SALIDA', 'items' => []]);
        self::assertSame(422, $res->status());
        $res = $this->despachar('POST', '/api/inventario/movimientos', [], [
            'tipo' => 'INVENTARIO_FANTASMA', 'items' => [['producto_id' => $productoId, 'cantidad' => 1]],
        ]);
        self::assertSame(422, $res->status());

        $res = $this->despachar('GET', '/api/inventario/existencias', ['almacen_id' => $almacenId]);
        self::assertSame(200, $res->status());
        self::assertNotEmpty($this->data($res));
        $res = $this->despachar('GET', '/api/inventario/existencias', ['bajo_stock' => '1']);
        self::assertSame(200, $res->status());
        self::assertArrayHasKey('data', $this->json($res));
        $res = $this->despachar('GET', '/api/inventario/movimientos', [
            'tipo' => 'ENTRADA', 'producto_id' => $productoId, 'pagina' => '1',
        ]);
        $cuerpo = $this->json($res);
        self::assertSame(200, $res->status());
        self::assertGreaterThanOrEqual(1, $cuerpo['total']);

        // Ajuste, transferencia y merma (200 + 422 de cada una).
        $res = $this->despachar('POST', '/api/inventario/ajustes', [], [
            'producto_id' => $productoId, 'cantidad_fisica' => '45', 'motivo' => 'Conteo físico',
        ]);
        self::assertSame(201, $res->status());
        $res = $this->despachar('POST', '/api/inventario/ajustes', [], [
            'producto_id' => $productoId, 'cantidad_fisica' => '-5', 'motivo' => 'Negativo',
        ]);
        self::assertSame(422, $res->status());

        $res = $this->despachar('POST', '/api/inventario/transferencias', [], [
            'producto_id' => $productoId, 'cantidad' => 5,
            'origen' => $almacenId, 'destino' => $almacenPrincipal, 'notas' => 'Reabastecimiento',
        ]);
        self::assertSame(201, $res->status());
        $res = $this->despachar('POST', '/api/inventario/transferencias', [], [
            'producto_id' => $productoId, 'cantidad' => 5, 'origen' => $almacenId, 'destino' => $almacenId,
        ]);
        self::assertSame(422, $res->status(), 'Origen y destino deben ser distintos.');

        $res = $this->despachar('POST', '/api/inventario/mermas', [], [
            'producto_id' => $productoId, 'cantidad' => '2', 'motivo' => 'Derrame', 'justificacion' => 'Accidente',
        ]);
        self::assertSame(201, $res->status());
        $res = $this->despachar('POST', '/api/inventario/mermas', [], [
            'producto_id' => $productoId, 'cantidad' => '0', 'motivo' => 'Nada',
        ]);
        self::assertSame(422, $res->status());

        $res = $this->despachar('POST', '/api/inventario/almacenes', [], ['codigo' => 'ALM-DEL', 'nombre' => 'Temporal']);
        self::assertSame(201, $res->status());
        $almacenBaja = (string) $this->data($res)['id'];
        $res = $this->despachar('DELETE', '/api/inventario/almacenes/' . $almacenBaja);
        self::assertSame(200, $res->status());
        $res = $this->despachar('DELETE', '/api/inventario/almacenes/zzzz0000000000000000alm');
        self::assertSame(404, $res->status());
    }

    // ==========================================================================
    // PROMOCIONES
    // ==========================================================================

    public function testPromociones(): void
    {
        $this->sesionAdmin();
        $productoId = $this->catalogoBasico()['producto_id'];

        $res = $this->despachar('POST', '/api/promociones', [], [
            'nombre' => 'Promo Cobertura',
            'tipo' => 'PORCENTAJE',
            'valor' => '10.00',
            'fecha_inicio' => gmdate('Y-m-d'),
            'fecha_fin' => gmdate('Y-m-d', time() + 7 * 86400),
        ]);
        self::assertSame(201, $res->status());
        $promocionId = (string) $this->data($res)['id'];

        $res = $this->despachar('POST', '/api/promociones', [], [
            'nombre' => 'Promo Cobertura', 'tipo' => 'PORCENTAJE', 'valor' => '10.00',
            'fecha_inicio' => gmdate('Y-m-d'), 'fecha_fin' => gmdate('Y-m-d', time() + 86400),
        ]);
        self::assertSame(409, $res->status(), 'Nombre duplicado debe dar 409.');
        $res = $this->despachar('POST', '/api/promociones', [], [
            'nombre' => 'Promo Rota', 'tipo' => 'MAGIA', 'valor' => '10.00',
            'fecha_inicio' => gmdate('Y-m-d'), 'fecha_fin' => gmdate('Y-m-d', time() + 86400),
        ]);
        self::assertSame(422, $res->status());

        $res = $this->despachar('GET', '/api/promociones');
        self::assertSame(200, $res->status());
        self::assertNotEmpty($this->data($res));
        $res = $this->despachar('GET', '/api/promociones/' . $promocionId);
        self::assertSame(200, $res->status());
        self::assertSame($promocionId, (string) $this->data($res)['id']);
        $res = $this->despachar('GET', '/api/promociones/zzzz0000000000000000pro');
        self::assertSame(404, $res->status());

        $res = $this->despachar('PUT', '/api/promociones/' . $promocionId, [], ['valor' => '15.00']);
        self::assertSame(200, $res->status());
        $res = $this->despachar('PUT', '/api/promociones/' . $promocionId, [], ['reglas' => 'no-array']);
        self::assertSame(422, $res->status());
        $res = $this->despachar('PUT', '/api/promociones/' . $promocionId, [], ['estado' => 'INACTIVA']);
        self::assertSame(200, $res->status());

        // Vista previa del descuento (contrato monto/etiqueta/aplica).
        $res = $this->despachar('POST', '/api/promociones/vista-previa', [], [
            'promocion_id' => $promocionId,
            'items' => [['producto_id' => $productoId, 'cantidad' => 1, 'precio_unitario' => '50.00']],
        ]);
        self::assertSame(200, $res->status());
        $datos = $this->data($res);
        foreach (['monto', 'etiqueta', 'aplica'] as $clave) {
            self::assertArrayHasKey($clave, $datos);
        }
        $res = $this->despachar('POST', '/api/promociones/vista-previa', [], ['promocion_id' => $promocionId]);
        self::assertSame(422, $res->status());
        $res = $this->despachar('POST', '/api/promociones/vista-previa', [], [
            'promocion_id' => 'zzzz0000000000000000pro',
            'items' => [['producto_id' => $productoId, 'cantidad' => 1, 'precio_unitario' => '50.00']],
        ]);
        self::assertSame(404, $res->status());

        $res = $this->despachar('POST', '/api/promociones', [], [
            'nombre' => 'Promo Desechable', 'tipo' => 'MONTO_FIJO', 'valor' => '5.00',
            'fecha_inicio' => gmdate('Y-m-d'), 'fecha_fin' => gmdate('Y-m-d', time() + 86400),
        ]);
        self::assertSame(201, $res->status());
        $promocionBaja = (string) $this->data($res)['id'];
        $res = $this->despachar('DELETE', '/api/promociones/' . $promocionBaja);
        self::assertSame(200, $res->status());
        $res = $this->despachar('DELETE', '/api/promociones/zzzz0000000000000000pro');
        self::assertSame(404, $res->status());
    }

    // ==========================================================================
    // CONFIGURACIÓN
    // ==========================================================================

    public function testConfiguracion(): void
    {
        $this->sesionAdmin();

        $res = $this->despachar('GET', '/api/configuracion');
        self::assertSame(200, $res->status());
        $datos = $this->data($res);
        self::assertSame('MXN', (string) $datos['general']['moneda']);
        self::assertArrayHasKey('temas', $datos);
        self::assertArrayHasKey('mfa', $datos);

        // Actualización válida (persiste en el directorio temporal del
        // contenedor, nunca en config/ real).
        $res = $this->despachar('PUT', '/api/configuracion', [], ['por_pagina' => 25, 'moneda' => 'MXN']);
        self::assertSame(200, $res->status());
        self::assertSame(25, (int) $this->data($res)['general']['por_pagina']);
        $res = $this->despachar('PUT', '/api/configuracion', [], ['iva' => ['tasa' => '8.00']]);
        self::assertSame(200, $res->status());
        self::assertSame('8.00', (string) $this->data($res)['general']['iva']['tasa']);

        // Validaciones: cuerpo vacío, clave no editable, URL malformada y
        // valor fuera del dominio.
        $res = $this->despachar('PUT', '/api/configuracion', [], []);
        self::assertSame(422, $res->status());
        $res = $this->despachar('PUT', '/api/configuracion', [], ['clave_inventada' => 'x']);
        self::assertSame(422, $res->status());
        $res = $this->despachar('PUT', '/api/configuracion', [], ['url' => 'localhost']);
        self::assertSame(422, $res->status(), 'Un hostname suelto no es una URL válida (TASK-PENTEST-001).');
        $res = $this->despachar('PUT', '/api/configuracion', [], ['moneda' => 'EUR']);
        self::assertSame(422, $res->status());
        $res = $this->despachar('PUT', '/api/configuracion', [], ['por_pagina' => 2]);
        self::assertSame(422, $res->status());

        // Políticas MFA por rol.
        $res = $this->despachar('GET', '/api/configuracion/mfa');
        self::assertSame(200, $res->status());
        self::assertArrayHasKey('politicas', $this->data($res));
        $res = $this->despachar('PUT', '/api/configuracion/mfa', [], [
            'politicas' => [['rol' => 'CAJERO', 'requerido' => false]],
        ]);
        self::assertSame(200, $res->status());
        self::assertNotEmpty($this->data($res)['politicas']);
        $res = $this->despachar('PUT', '/api/configuracion/mfa', [], ['politicas' => []]);
        self::assertSame(422, $res->status());
        $res = $this->despachar('PUT', '/api/configuracion/mfa', [], ['politicas' => ['no-objeto']]);
        self::assertSame(422, $res->status());
        $res = $this->despachar('PUT', '/api/configuracion/mfa', [], ['politicas' => [['rol' => 'DUEÑO', 'requerido' => true]]]);
        self::assertSame(422, $res->status());
    }

    // ==========================================================================
    // PÁGINAS HTML (PaginasController + PantallasController + PerfilController::index)
    // ==========================================================================

    public function testPaginasHtml(): void
    {
        $this->sesionAdmin();
        $rutas = [
            '/', '/catalogo', '/empleados', '/usuarios', '/turnos', '/clientes', '/mesas',
            '/reservaciones', '/pedidos', '/proveedores', '/compras', '/inventario',
            '/promociones', '/ventas', '/caja', '/configuracion', '/pos', '/kds',
            '/reportes', '/perfil',
        ];
        foreach ($rutas as $ruta) {
            $res = $this->despachar('GET', $ruta);
            self::assertSame(200, $res->status(), "La página $ruta debe renderizar.");
            self::assertStringContainsString('<!doctype html', strtolower($res->body()));
            self::assertStringContainsString('CIG RESTAURANT', $res->body());
        }

        // Router: 404 de ruta inexistente y 405 de método no permitido.
        $res = $this->despachar('GET', '/ruta-que-no-existe-cobertura');
        self::assertSame(404, $res->status());
        $res = $this->despachar('DELETE', '/api/caja/actual');
        self::assertSame(405, $res->status());
    }

    // ==========================================================================
    // PERFIL PROPIO (tema + ciclo MFA)
    // ==========================================================================

    public function testPerfil(): void
    {
        $admin = $this->sesionAdmin();
        [, $container] = $this->construirApp();

        // El INSERT de setup omite la columna id (esquema 001): se siembra la
        // fila centinela para que generarSecretPendiente tome la vía UPDATE.
        $borrar = self::$pdo->prepare('DELETE FROM user_mfa WHERE usuario_id = :id');
        $borrar->execute(['id' => $admin['id']]);
        $centinela = self::$pdo->prepare(
            'INSERT INTO user_mfa (id, usuario_id, secreto_cifrado, activo, creado_en)'
            . ' VALUES (?, ?, ?, 0, CURRENT_TIMESTAMP)'
        );
        $centinela->execute([new_id(), $admin['id'], 'centinela-no-cifrado']);

        // Tema por JSON (fetch) y por formulario (flash + redirect).
        $res = $this->despachar('POST', '/perfil/tema', [], ['tema' => 'theme-dark'], ['accept' => 'application/json']);
        self::assertSame(200, $res->status());
        self::assertSame('theme-dark', (string) $this->data($res)['tema']);
        $res = $this->despachar('POST', '/perfil/tema', [], ['tema' => 'theme-light']);
        self::assertSame(302, $res->status(), 'Sin cabecera accept el tema cambia por formulario.');
        self::assertSame('/perfil', $res->headers()['Location'] ?? '');
        $res = $this->despachar('POST', '/perfil/tema', [], ['tema' => ''], ['accept' => 'application/json']);
        self::assertSame(422, $res->status());
        $res = $this->despachar('POST', '/perfil/tema', [], ['tema' => 'theme-no-existe'], ['accept' => 'application/json']);
        self::assertSame(422, $res->status());
        // El mismo error por formulario (sin accept) va por flash + redirect.
        $res = $this->despachar('POST', '/perfil/tema', [], ['tema' => '']);
        self::assertSame(302, $res->status());
        self::assertSame('/perfil', $res->headers()['Location'] ?? '');

        // Página de perfil (mfa_activo aún en false).
        $res = $this->despachar('GET', '/perfil');
        self::assertSame(200, $res->status());

        // Ciclo MFA: setup, activación con código inválido, activación válida
        // (TOTP calculado con el secreto devuelto) y desactivación completa.
        $res = $this->despachar('GET', '/perfil/mfa/setup');
        self::assertSame(200, $res->status());
        $setup = $this->data($res);
        foreach (['secreto', 'uri'] as $clave) {
            self::assertArrayHasKey($clave, $setup);
        }
        $res = $this->despachar('POST', '/perfil/mfa/activar', [], ['codigo_totp' => '12']);
        self::assertSame(422, $res->status(), 'El código TOTP debe ser de 6 dígitos.');
        $res = $this->despachar('POST', '/perfil/mfa/activar', [], ['codigo_totp' => '123456']);
        self::assertSame(422, $res->status(), 'Un código arbitrario no verifica.');

        $codigoValido = (new Totp($container->make(Config::class)))->code((string) $setup['secreto']);
        $res = $this->despachar('POST', '/perfil/mfa/activar', [], ['codigo_totp' => $codigoValido]);
        self::assertSame(200, $res->status());
        self::assertTrue($this->data($res)['activado']);

        // La página ahora refleja el MFA activo.
        $res = $this->despachar('GET', '/perfil');
        self::assertSame(200, $res->status());

        // Desactivación: código incorrecto, contraseña incorrecta y éxito.
        $res = $this->despachar('POST', '/perfil/mfa/desactivar', [], [
            'codigo_totp' => '000000', 'password' => self::CLAVE_ADMIN,
        ]);
        self::assertSame(422, $res->status(), 'El código TOTP incorrecto se rechaza.');
        $res = $this->despachar('POST', '/perfil/mfa/desactivar', [], [
            'codigo_totp' => $codigoValido, 'password' => 'WrongPass9',
        ]);
        self::assertSame(401, $res->status(), 'La contraseña incorrecta se rechaza.');
        $res = $this->despachar('POST', '/perfil/mfa/desactivar', [], [
            'codigo_totp' => '123456', 'password' => self::CLAVE_ADMIN,
        ]);
        self::assertSame(422, $res->status());
        $res = $this->despachar('POST', '/perfil/mfa/desactivar', [], [
            'codigo_totp' => $codigoValido, 'password' => self::CLAVE_ADMIN,
        ]);
        self::assertSame(200, $res->status());
        self::assertTrue($this->data($res)['desactivado']);

        // Con la política MFA del ADMIN en obligatorio, desactivar se
        // rechaza con 403 (rama de rolRequiereMfa del controlador).
        $res = $this->despachar('PUT', '/api/configuracion/mfa', [], [
            'politicas' => [['rol' => 'ADMIN', 'requerido' => true]],
        ]);
        self::assertSame(200, $res->status());
        $res = $this->despachar('POST', '/perfil/mfa/desactivar', [], [
            'codigo_totp' => $codigoValido, 'password' => self::CLAVE_ADMIN,
        ]);
        self::assertSame(403, $res->status(), 'La política obligatoria impide desactivar el MFA.');
        $res = $this->despachar('PUT', '/api/configuracion/mfa', [], [
            'politicas' => [['rol' => 'ADMIN', 'requerido' => false]],
        ]);
        self::assertSame(200, $res->status(), 'La política del ADMIN vuelve a quedar opcional.');

        // Sin secreto pendiente la reactivación se rechaza.
        $res = $this->despachar('POST', '/perfil/mfa/activar', [], ['codigo_totp' => '123456']);
        self::assertSame(422, $res->status());
    }

    // ==========================================================================
    // AUTENTICACIÓN (páginas + API JSON)
    // ==========================================================================

    public function testAuthFlujo(): void
    {
        // Rastros de corridas previas (MFA a medias, intentos fallidos) fuera.
        $this->limpiarLoginAdmin();

        // Sin sesión: el formulario de login renderiza (showLogin).
        unset($_SESSION['usuario']);
        $res = $this->despachar('GET', '/login');
        self::assertSame(200, $res->status());
        self::assertStringContainsString('<!doctype html', strtolower($res->body()));

        // Con sesión: redirige a la raíz.
        $this->sesionAdmin();
        $res = $this->despachar('GET', '/login');
        self::assertSame(302, $res->status());
        self::assertSame('/', $res->headers()['Location'] ?? '');

        // POST /login con credenciales inválidas: flash + redirect /login.
        $res = $this->despachar('POST', '/login', [], ['email' => 'fantasma@cig.test', 'password' => 'WrongPass9']);
        self::assertSame(302, $res->status());
        self::assertSame('/login', $res->headers()['Location'] ?? '');

        // POST /login con validación fallida (email malformado).
        $res = $this->despachar('POST', '/login', [], ['email' => 'no-es-email', 'password' => 'WrongPass9']);
        self::assertSame(302, $res->status());
        self::assertSame('/login', $res->headers()['Location'] ?? '');

        // POST /login con credenciales válidas del usuario sembrado.
        $res = $this->despachar('POST', '/login', [], [
            'email' => self::EMAIL_ADMIN, 'password' => self::CLAVE_ADMIN,
        ]);
        self::assertSame(302, $res->status());
        self::assertSame('/', $res->headers()['Location'] ?? '');
        self::assertSame('ADMIN', (string) ($_SESSION['usuario']['rol'] ?? ''));

        // API JSON: login válido, login inválido (401) y validación (422).
        $res = $this->despachar('POST', '/api/auth/login', [], [
            'email' => self::EMAIL_ADMIN, 'password' => self::CLAVE_ADMIN,
        ]);
        self::assertSame(200, $res->status());
        self::assertSame('ADMIN', (string) $this->data($res)['rol']);
        $res = $this->despachar('POST', '/api/auth/login', [], [
            'email' => self::EMAIL_ADMIN, 'password' => 'WrongPass9',
        ]);
        self::assertSame(401, $res->status());
        self::assertArrayHasKey('error', $this->json($res));
        $res = $this->despachar('POST', '/api/auth/login', [], ['email' => 'mal', 'password' => 'ClaveSegura9']);
        self::assertSame(422, $res->status());

        // /api/auth/me con y sin sesión.
        $this->sesionAdmin();
        $res = $this->despachar('GET', '/api/auth/me');
        self::assertSame(200, $res->status());
        self::assertSame('ADMIN', (string) $this->data($res)['rol']);
        unset($_SESSION['usuario']);
        $res = $this->despachar('GET', '/api/auth/me');
        self::assertSame(401, $res->status());

        // Rama MFA de POST /login: con MFA activo y sin código se re-renderiza
        // el formulario pidiendo el TOTP (200 HTML) en lugar de redirigir.
        $admin = $this->sesionAdmin();
        [, $container] = $this->construirApp();
        $borrar = self::$pdo->prepare('DELETE FROM user_mfa WHERE usuario_id = :id');
        $borrar->execute(['id' => $admin['id']]);
        $centinela = self::$pdo->prepare(
            'INSERT INTO user_mfa (id, usuario_id, secreto_cifrado, activo, creado_en)'
            . ' VALUES (?, ?, ?, 0, CURRENT_TIMESTAMP)'
        );
        $centinela->execute([new_id(), $admin['id'], 'centinela-no-cifrado']);
        $res = $this->despachar('GET', '/perfil/mfa/setup');
        self::assertSame(200, $res->status());
        $codigo = (new Totp($container->make(Config::class)))->code((string) $this->data($res)['secreto']);
        $res = $this->despachar('POST', '/perfil/mfa/activar', [], ['codigo_totp' => $codigo]);
        self::assertSame(200, $res->status());

        unset($_SESSION['usuario']);
        $res = $this->despachar('POST', '/login', [], [
            'email' => self::EMAIL_ADMIN, 'password' => self::CLAVE_ADMIN,
        ]);
        self::assertSame(200, $res->status(), 'Con MFA activo el login pide el código TOTP.');
        self::assertStringContainsString('<!doctype html', strtolower($res->body()));

        // Limpieza: el ADMIN vuelve a quedar sin MFA para corridas futuras.
        $borrar->execute(['id' => $admin['id']]);
    }

    #[RunInSeparateProcess]
    #[PreserveGlobalState(false)]
    public function testLogoutPaginaCierraSesion(): void
    {
        $this->sesionAdmin();
        $res = $this->despachar('POST', '/logout');
        self::assertSame(302, $res->status());
        self::assertSame('/login', $res->headers()['Location'] ?? '');
        self::assertEmpty($_SESSION['usuario'] ?? [], 'El logout página limpia al usuario de la sesión.');
    }

    #[RunInSeparateProcess]
    #[PreserveGlobalState(false)]
    public function testLogoutApiDevuelveJson(): void
    {
        $this->sesionAdmin();
        $res = $this->despachar('POST', '/api/auth/logout');
        self::assertSame(200, $res->status());
        self::assertTrue($this->data($res)['sesion_cerrada']);
        self::assertEmpty($_SESSION['usuario'] ?? [], 'El logout JSON limpia al usuario de la sesión.');
    }

    // ==========================================================================
    // REQUEST::fromGlobals (superglobales fabricadas y restauradas)
    // ==========================================================================

    public function testRequestFromGlobals(): void
    {
        $servidor = $_SERVER;
        $get = $_GET;
        $post = $_POST;
        $cookie = $_COOKIE;

        try {
            // GET con query, cabeceras HTTP_*, cookies y normalización de path.
            $_SERVER = [
                'REQUEST_URI' => '/foo/bar?x=1&y=dos',
                'REQUEST_METHOD' => 'GET',
                'HTTP_X_TEST_HEADER' => 'valor-prueba',
                'CONTENT_TYPE' => 'text/html',
                'REMOTE_ADDR' => '10.0.0.9',
                'HTTP_USER_AGENT' => 'UA-Cobertura',
            ];
            $_GET = ['x' => '1', 'y' => 'dos'];
            $_POST = [];
            $_COOKIE = ['CIGSESSID' => 'abc'];
            $req = Request::fromGlobals();
            self::assertSame('GET', $req->method());
            self::assertTrue($req->isGet());
            self::assertSame('/foo/bar', $req->path());
            self::assertSame('1', (string) $req->queryParam('x'));
            self::assertSame('valor-prueba', $req->header('X-Test-Header'));
            self::assertSame('text/html', (string) $req->header('Content-Type'));
            self::assertSame('10.0.0.9', $req->ip());
            self::assertSame('UA-Cobertura', $req->userAgent());
            self::assertSame('abc', $req->cookies()['CIGSESSID'] ?? null);
            self::assertSame([], $req->body());
            self::assertStringNotContainsString('/api/', $req->path());
            self::assertFalse($req->expectsJson());

            // Slash final y REQUEST_URI ausente.
            $_SERVER = ['REQUEST_URI' => '/foo/bar/', 'REQUEST_METHOD' => 'GET'];
            $_GET = [];
            self::assertSame('/foo/bar', Request::fromGlobals()->path());
            $_SERVER = ['REQUEST_METHOD' => 'GET'];
            self::assertSame('/', Request::fromGlobals()->path());

            // Override _method del formulario HTML: POST se lee como PUT. En
            // CLI php://input está vacío, así que parseBody(PUT) devuelve []
            // (en FPM real parse_str leería el cuerpo crudo del formulario).
            $_SERVER = [
                'REQUEST_URI' => '/api/proveedores/abc',
                'REQUEST_METHOD' => 'POST',
                'CONTENT_TYPE' => 'application/x-www-form-urlencoded',
            ];
            $_POST = ['_method' => 'PUT', 'contacto' => 'Laura'];
            $_GET = [];
            $req = Request::fromGlobals();
            self::assertSame('PUT', $req->method());
            self::assertSame([], $req->body());

            // Override por cabecera x-http-method-override: POST -> DELETE.
            $_SERVER = [
                'REQUEST_URI' => '/api/clientes/abc',
                'REQUEST_METHOD' => 'POST',
                'HTTP_X_HTTP_METHOD_OVERRIDE' => 'DELETE',
            ];
            $_POST = []; // el _method del formulario tiene precedencia: se limpia.
            self::assertSame('DELETE', Request::fromGlobals()->method());

            // parseBody JSON con php://input vacío (CLI): cuerpo vacío.
            $_SERVER = [
                'REQUEST_URI' => '/api/pedidos',
                'REQUEST_METHOD' => 'POST',
                'CONTENT_TYPE' => 'application/json',
            ];
            $_POST = [];
            self::assertSame([], Request::fromGlobals()->body());

            // PUT sin content-type JSON: parse_str sobre php://input vacío.
            $_SERVER = ['REQUEST_URI' => '/api/clientes/abc', 'REQUEST_METHOD' => 'PUT'];
            self::assertSame([], Request::fromGlobals()->body());

            // Accessores del constructor: make/has/session/expectsJson.
            $req = Request::make('GET', '/api/lo-que-sea', ['buscar' => 'x'], [], ['accept' => 'text/html']);
            self::assertTrue($req->has('buscar'));
            self::assertSame('x', (string) $req->input('buscar'));
            self::assertNull($req->header('No-Existe'));
            self::assertTrue($req->expectsJson(), 'Las rutas /api esperan JSON siempre.');
            $req = Request::make('GET', '/pagina', [], [], ['accept' => 'application/json']);
            self::assertTrue($req->expectsJson(), 'accept: application/json activa JSON fuera de /api.');
            $req = Request::make('GET', '/pagina');
            self::assertFalse($req->expectsJson());
            $_SESSION['prueba_from_globals'] = 'si';
            self::assertSame('si', Request::make('GET', '/x')->session()['prueba_from_globals'] ?? null);
        } finally {
            $_SERVER = $servidor;
            $_GET = $get;
            $_POST = $post;
            $_COOKIE = $cookie;
        }
    }
}
