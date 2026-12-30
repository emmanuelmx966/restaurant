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

namespace Cig\Tests\Unit\Modules\Catalogo;

use Cig\Core\Database\DatabaseInterface;
use Cig\Core\Request;
use Cig\Core\Response;
use Cig\Modules\Catalogo\CatalogoController;
use Cig\Modules\Catalogo\CatalogoRepository;
use Cig\Modules\Catalogo\CatalogoService;
use Cig\Security\AuditLogger;
use Cig\Tests\Support\CatalogoDb;
use PHPUnit\Framework\TestCase;

/**
 * Pruebas del controlador de Catálogo invocandolo directamente con
 * Request::make (la logica de permisos vive en el middleware y no se prueba
 * aqui): JSON de exito 200/201, validacion 422 con errores por campo y los
 * errores de negocio 404/409.
 */
final class CatalogoControllerTest extends TestCase
{
    private DatabaseInterface $db;

    private CatalogoController $controller;

    private CatalogoRepository $repo;

    protected function setUp(): void
    {
        if (!in_array('sqlite', \PDO::getAvailableDrivers(), true)) {
            self::markTestSkipped('El driver PDO sqlite no está disponible en este entorno.');
        }
        $this->db = CatalogoDb::crear();
        $config = CatalogoDb::config();
        CatalogoDb::seedUsuarios($this->db);
        $this->repo = new CatalogoRepository($this->db, CatalogoDb::queryBuilder());
        $this->controller = new CatalogoController(
            new CatalogoService($this->repo, new AuditLogger($this->db, $config), $config)
        );
    }

    protected function tearDown(): void
    {
        unset($_SESSION['usuario']);
    }

    /** @return array<string, mixed> */
    private static function cuerpo(Response $respuesta): array
    {
        $decodificado = json_decode($respuesta->body(), true);
        self::assertIsArray($decodificado);
        return $decodificado;
    }

    // ==========================================================================
    // PRODUCTOS
    // ==========================================================================

    public function testStoreProductoResponde201ConDatos(): void
    {
        $categoriaId = CatalogoDb::seedCategoria($this->db, 'Platos');
        $respuesta = $this->controller->storeProducto(Request::make('POST', '/api/catalogo/productos', [], [
            'categoria_id' => $categoriaId,
            'nombre' => 'Hamburguesa',
            'precio_base' => '95.00',
            'costo' => '40.00',
            'stock_general' => 40,
        ], []), []);

        self::assertSame(201, $respuesta->status());
        $cuerpo = self::cuerpo($respuesta);
        self::assertArrayHasKey('mensaje', $cuerpo);
        self::assertNotEmpty($cuerpo['data']['id']);
        self::assertSame('Hamburguesa', $cuerpo['data']['nombre']);
        // El controlador mapea precio_base (API) a precio_base_mxn (esquema).
        self::assertSame('95.00', $this->repo->findActivo($cuerpo['data']['id'])['precio_base_mxn']);
    }

    public function testStoreProductoConDatosInvalidosResponde422PorCampo(): void
    {
        $respuesta = $this->controller->storeProducto(Request::make('POST', '/api/catalogo/productos', [], [
            'nombre' => '',
            'precio_base' => 'no-es-monto',
            'categoria_id' => '',
        ], []), []);

        self::assertSame(422, $respuesta->status());
        $cuerpo = self::cuerpo($respuesta);
        self::assertSame('Datos de entrada inválidos.', $cuerpo['error']);
        $errores = $cuerpo['detalles']['errors'];
        foreach (['nombre', 'precio_base', 'categoria_id', 'costo'] as $campo) {
            self::assertArrayHasKey($campo, $errores, 'Falta el error del campo ' . $campo);
        }
    }

    public function testShowProductoInexistenteResponde404(): void
    {
        $respuesta = $this->controller->showProducto(
            Request::make('GET', '/api/catalogo/productos/ffffffffffffffffffffffff'),
            ['id' => 'ffffffffffffffffffffffff']
        );
        self::assertSame(404, $respuesta->status());
        $cuerpo = self::cuerpo($respuesta);
        self::assertArrayHasKey('error', $cuerpo);
    }

    public function testStoreProductoDuplicadoResponde409(): void
    {
        $categoriaId = CatalogoDb::seedCategoria($this->db, 'Platos');
        $cuerpo = [
            'categoria_id' => $categoriaId,
            'nombre' => 'Hamburguesa',
            'precio_base' => '95.00',
            'costo' => '40.00',
        ];
        $this->controller->storeProducto(Request::make('POST', '/api/catalogo/productos', [], $cuerpo, []), []);
        $respuesta = $this->controller->storeProducto(Request::make('POST', '/api/catalogo/productos', [], $cuerpo, []), []);

        self::assertSame(409, $respuesta->status());
        self::assertSame('Ya existe un producto con ese nombre.', self::cuerpo($respuesta)['error']);
    }

    public function testUpdateYDestroyProducto(): void
    {
        $categoriaId = CatalogoDb::seedCategoria($this->db, 'Platos');
        $creado = self::cuerpo($this->controller->storeProducto(Request::make('POST', '/api/catalogo/productos', [], [
            'categoria_id' => $categoriaId,
            'nombre' => 'Pizza',
            'precio_base' => '120.00',
            'costo' => '50.00',
        ], []), []));
        $id = (string) $creado['data']['id'];

        $actualizado = $this->controller->updateProducto(
            Request::make('PUT', '/api/catalogo/productos/' . $id, [], ['precio_base' => '135.00'], []),
            ['id' => $id]
        );
        self::assertSame(200, $actualizado->status());
        self::assertSame('135.00', $this->repo->findActivo($id)['precio_base_mxn']);

        $eliminado = $this->controller->destroyProducto(
            Request::make('DELETE', '/api/catalogo/productos/' . $id),
            ['id' => $id]
        );
        self::assertSame(200, $eliminado->status());
        self::assertTrue(self::cuerpo($eliminado)['data']['eliminado']);
        // Soft delete: el detalle del producto activo responde 404.
        $detalle = $this->controller->showProducto(
            Request::make('GET', '/api/catalogo/productos/' . $id),
            ['id' => $id]
        );
        self::assertSame(404, $detalle->status());
    }

    public function testIndexProductosDevuelveListaPaginada(): void
    {
        $categoriaId = CatalogoDb::seedCategoria($this->db, 'Platos');
        CatalogoDb::seedProducto($this->db, $categoriaId, ['nombre' => 'Uno']);
        CatalogoDb::seedProducto($this->db, $categoriaId, ['nombre' => 'Dos']);

        $respuesta = $this->controller->indexProductos(
            Request::make('GET', '/api/catalogo/productos', ['buscar' => 'uno'], [], []),
            []
        );
        self::assertSame(200, $respuesta->status());
        $cuerpo = self::cuerpo($respuesta);
        foreach (['data', 'total', 'pagina', 'por_pagina'] as $clave) {
            self::assertArrayHasKey($clave, $cuerpo);
        }
        self::assertSame(1, $cuerpo['total']);
        self::assertSame(1, $cuerpo['pagina']);
        self::assertCount(1, $cuerpo['data']);
    }

    // ==========================================================================
    // CATEGORIAS
    // ==========================================================================

    public function testCategoriasFlujoCompleto(): void
    {
        $creada = $this->controller->storeCategoria(
            Request::make('POST', '/api/catalogo/categorias', [], ['nombre' => 'Bebidas'], []),
            []
        );
        self::assertSame(201, $creada->status());
        $id = (string) self::cuerpo($creada)['data']['id'];

        $mostrada = $this->controller->showCategoria(
            Request::make('GET', '/api/catalogo/categorias/' . $id),
            ['id' => $id]
        );
        self::assertSame(200, $mostrada->status());
        self::assertSame('Bebidas', self::cuerpo($mostrada)['data']['nombre']);

        $invalida = $this->controller->storeCategoria(
            Request::make('POST', '/api/catalogo/categorias', [], [], []),
            []
        );
        self::assertSame(422, $invalida->status());
        self::assertArrayHasKey('nombre', self::cuerpo($invalida)['detalles']['errors']);

        $duplicada = $this->controller->storeCategoria(
            Request::make('POST', '/api/catalogo/categorias', [], ['nombre' => 'bebidas'], []),
            []
        );
        self::assertSame(409, $duplicada->status());

        $noExiste = $this->controller->destroyCategoria(
            Request::make('DELETE', '/api/catalogo/categorias/ffffffffffffffffffffffff'),
            ['id' => 'ffffffffffffffffffffffff']
        );
        self::assertSame(404, $noExiste->status());
    }

    // ==========================================================================
    // VARIANTES / GRUPOS / MODIFICADORES
    // ==========================================================================

    public function testVariantesFlujoCompleto(): void
    {
        $categoriaId = CatalogoDb::seedCategoria($this->db, 'Platos');
        $productoId = CatalogoDb::seedProducto($this->db, $categoriaId, ['nombre' => 'Hamburguesa']);

        $creada = $this->controller->storeVariante(
            Request::make('POST', '/api/catalogo/productos/' . $productoId . '/variantes', [], [
                'nombre' => 'Doble',
                'ajuste_precio' => '25.00',
                'stock_especifico' => 12,
            ], []),
            ['id' => $productoId]
        );
        self::assertSame(201, $creada->status());
        $varianteId = (string) self::cuerpo($creada)['data']['id'];

        $listado = $this->controller->indexVariantes(
            Request::make('GET', '/api/catalogo/productos/' . $productoId . '/variantes'),
            ['id' => $productoId]
        );
        self::assertSame(200, $listado->status());
        self::assertCount(1, self::cuerpo($listado)['data']);

        $invalida = $this->controller->storeVariante(
            Request::make('POST', '/api/catalogo/productos/' . $productoId . '/variantes', [], [
                'ajuste_precio' => '25.00',
            ], []),
            ['id' => $productoId]
        );
        self::assertSame(422, $invalida->status());
        self::assertArrayHasKey('nombre', self::cuerpo($invalida)['detalles']['errors']);

        $eliminada = $this->controller->destroyVariante(
            Request::make('DELETE', '/api/catalogo/variantes/' . $varianteId),
            ['id' => $varianteId]
        );
        self::assertSame(200, $eliminada->status());
    }

    public function testGruposYModificadoresFlujo(): void
    {
        $categoriaId = CatalogoDb::seedCategoria($this->db, 'Platos');
        $productoId = CatalogoDb::seedProducto($this->db, $categoriaId, ['nombre' => 'Hamburguesa']);

        $grupoCreado = $this->controller->storeGrupo(Request::make('POST', '/api/catalogo/grupos', [], [
            'producto_id' => $productoId,
            'nombre' => 'Extras',
            'es_obligatorio' => true,
            'max_seleccion' => 2,
        ], []), []);
        self::assertSame(201, $grupoCreado->status());
        $grupoId = (string) self::cuerpo($grupoCreado)['data']['id'];

        $invalido = $this->controller->storeGrupo(Request::make('POST', '/api/catalogo/grupos', [], [
            'producto_id' => $productoId,
            'nombre' => 'Extras 2',
            'es_obligatorio' => 'si',
            'max_seleccion' => 0,
        ], []), []);
        self::assertSame(422, $invalido->status());
        $errores = self::cuerpo($invalido)['detalles']['errors'];
        self::assertArrayHasKey('max_seleccion', $errores);
        self::assertArrayHasKey('es_obligatorio', $errores);

        $modCreado = $this->controller->storeModificador(
            Request::make('POST', '/api/catalogo/grupos/' . $grupoId . '/modificadores', [], [
                'nombre' => 'Tocino',
                'precio_adicional' => '15.00',
            ], []),
            ['id' => $grupoId]
        );
        self::assertSame(201, $modCreado->status());

        $mods = $this->controller->indexModificadores(
            Request::make('GET', '/api/catalogo/grupos/' . $grupoId . '/modificadores'),
            ['id' => $grupoId]
        );
        self::assertSame(200, $mods->status());
        self::assertCount(1, self::cuerpo($mods)['data']);

        $grupoInexistente = $this->controller->storeModificador(
            Request::make('POST', '/api/catalogo/grupos/ffffffffffffffffffffffff/modificadores', [], [
                'nombre' => 'X',
                'precio_adicional' => '1.00',
            ], []),
            ['id' => 'ffffffffffffffffffffffff']
        );
        self::assertSame(404, $grupoInexistente->status());
    }

    // ==========================================================================
    // RECETA
    // ==========================================================================

    public function testRecetaGetSinRecetaResponde404YPutLaCrea(): void
    {
        $categoriaId = CatalogoDb::seedCategoria($this->db, 'Platos');
        $productoId = CatalogoDb::seedProducto($this->db, $categoriaId, ['nombre' => 'Hamburguesa']);
        $ingredienteId = CatalogoDb::seedProducto($this->db, $categoriaId, ['nombre' => 'Pan', 'costo' => '10.00']);

        $sinReceta = $this->controller->showReceta(
            Request::make('GET', '/api/catalogo/productos/' . $productoId . '/receta'),
            ['id' => $productoId]
        );
        self::assertSame(404, $sinReceta->status());

        $guardada = $this->controller->guardarReceta(
            Request::make('PUT', '/api/catalogo/productos/' . $productoId . '/receta', [], [
                'nombre' => 'Receta hamburguesa',
                'rendimiento_porciones' => 2,
                'ingredientes' => [
                    ['producto_id' => $ingredienteId, 'cantidad_porcion' => '0.500', 'es_opcional' => false],
                ],
            ], []),
            ['id' => $productoId]
        );
        self::assertSame(200, $guardada->status());
        self::assertSame(1, self::cuerpo($guardada)['data']['ingredientes']);

        $leida = $this->controller->showReceta(
            Request::make('GET', '/api/catalogo/productos/' . $productoId . '/receta'),
            ['id' => $productoId]
        );
        self::assertSame(200, $leida->status());
        // 10.00 * 0.500 / 2 porciones = 2.50 exacto con Money.
        self::assertSame('2.50', (string) self::cuerpo($leida)['data']['costo_porcion']);

        $invalida = $this->controller->guardarReceta(
            Request::make('PUT', '/api/catalogo/productos/' . $productoId . '/receta', [], [
                'nombre' => 'Receta',
                'rendimiento_porciones' => 0,
                'ingredientes' => [],
            ], []),
            ['id' => $productoId]
        );
        self::assertSame(422, $invalida->status());
        $errores = self::cuerpo($invalida)['detalles']['errors'];
        self::assertArrayHasKey('rendimiento_porciones', $errores);
        self::assertArrayHasKey('ingredientes', $errores);
    }
}
