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

use Cig\Core\ConflictException;
use Cig\Core\NotFoundException;
use Cig\Core\ValidationException;
use Cig\Modules\Catalogo\CatalogoRepository;
use Cig\Modules\Catalogo\CatalogoService;
use Cig\Security\AuditLogger;
use Cig\Tests\Support\CatalogoDb;
use PHPUnit\Framework\TestCase;

/**
 * Pruebas del servicio de Catálogo sobre SQLite en memoria con las
 * MIGRACIONES REALES (CatalogoDb): CRUD de categorias/productos/variantes/
 * grupos/modificadores, unicidad de nombres, precio unitario Money exacto,
 * soft delete y recetas con costo porcion calculado.
 */
final class CatalogoServiceTest extends TestCase
{
    private \Cig\Core\Database\DatabaseInterface $db;

    private CatalogoRepository $repo;

    private CatalogoService $service;

    private string $usuarioId;

    protected function setUp(): void
    {
        if (!in_array('sqlite', \PDO::getAvailableDrivers(), true)) {
            self::markTestSkipped('El driver PDO sqlite no está disponible en este entorno.');
        }
        $this->db = CatalogoDb::crear();
        $config = CatalogoDb::config();
        $this->usuarioId = CatalogoDb::seedUsuarios($this->db);
        $this->repo = new CatalogoRepository($this->db, CatalogoDb::queryBuilder());
        $this->service = new CatalogoService($this->repo, new AuditLogger($this->db, $config), $config);
    }

    protected function tearDown(): void
    {
        unset($_SESSION['usuario']);
    }

    // ==========================================================================
    // CATEGORIAS
    // ==========================================================================

    public function testCrudCategoriasConSoftDelete(): void
    {
        $id = $this->service->crearCategoria(['nombre' => 'Bebidas']);
        $fila = $this->repo->categoria($id);
        self::assertNotNull($fila);
        self::assertSame('Bebidas', $fila['nombre']);
        self::assertEquals(1, (int) $fila['activo']);

        $this->service->actualizarCategoria($id, ['nombre' => 'Bebidas frias']);
        self::assertSame('Bebidas frias', $this->repo->categoria($id)['nombre']);

        // Listado solo activas.
        $this->service->eliminarCategoria($id);
        self::assertNotContains($id, array_column($this->service->listadoCategorias(true), 'id'));
        self::assertContains($id, array_column($this->service->listadoCategorias(false), 'id'));
        // La fila sigue existiendo con activo = false (soft delete).
        self::assertEquals(0, (int) $this->repo->categoria($id)['activo']);
    }

    public function testCrearCategoriaDuplicadaLanzaConflicto(): void
    {
        $this->service->crearCategoria(['nombre' => 'Postres']);
        try {
            $this->service->crearCategoria(['nombre' => 'postres']);
            self::fail('Se esperaba ConflictException por nombre de categoria duplicado (insensible a mayusculas).');
        } catch (ConflictException $e) {
            self::assertSame('Ya existe una categoría con ese nombre.', $e->getMessage());
        }
    }

    public function testActualizarCategoriaInexistenteLanzaNotFound(): void
    {
        $this->expectException(NotFoundException::class);
        $this->service->actualizarCategoria('ffffffffffffffffffffffff', ['nombre' => 'X']);
    }

    // ==========================================================================
    // PRODUCTOS
    // ==========================================================================

    public function testCrudProductosCompleto(): void
    {
        $categoriaId = $this->service->crearCategoria(['nombre' => 'Platos fuertes']);
        $id = $this->service->crearProducto([
            'categoria_id' => $categoriaId,
            'nombre' => 'Hamburguesa',
            'precio_base_mxn' => '95',
            'costo' => '40.50',
            'descripcion' => 'Hamburguesa de res',
        ]);

        $producto = $this->repo->findActivo($id);
        self::assertSame('Hamburguesa', $producto['nombre']);
        // Money normaliza a 2 decimales exactos.
        self::assertSame('95.00', $producto['precio_base_mxn']);
        self::assertSame('40.50', $producto['costo']);
        self::assertSame('Platos fuertes', $producto['categoria_nombre']);
        self::assertTrue($producto['activo']);
        // Defaults del esquema para columnas ausentes.
        self::assertSame(0, $producto['stock_general']);
        self::assertSame(5, $producto['stock_minimo']);

        $this->service->actualizarProducto($id, ['precio_base_mxn' => '105.5', 'stock_general' => 40]);
        $producto = $this->repo->findActivo($id);
        self::assertSame('105.50', $producto['precio_base_mxn']);
        self::assertSame(40, $producto['stock_general']);

        // Soft delete: findActivo lanza NotFoundException tras eliminar.
        $this->service->eliminarProducto($id);
        $this->expectException(NotFoundException::class);
        $this->repo->findActivo($id);
    }

    public function testCrearProductoNombreDuplicadoActivoLanzaConflicto(): void
    {
        $categoriaId = CatalogoDb::seedCategoria($this->db);
        $this->service->crearProducto([
            'categoria_id' => $categoriaId,
            'nombre' => 'Hamburguesa',
            'precio_base_mxn' => '95.00',
            'costo' => '40.00',
        ]);
        try {
            $this->service->crearProducto([
                'categoria_id' => $categoriaId,
                // Coincidencia exacta insensible a mayusculas con el activo.
                'nombre' => 'hamburguesa',
                'precio_base_mxn' => '80.00',
                'costo' => '30.00',
            ]);
            self::fail('Se esperaba ConflictException por nombre de producto duplicado.');
        } catch (ConflictException $e) {
            self::assertSame('Ya existe un producto con ese nombre.', $e->getMessage());
        }
    }

    public function testNombreDeProductoInactivoNoBloqueaCreacion(): void
    {
        $categoriaId = CatalogoDb::seedCategoria($this->db);
        $id = $this->service->crearProducto([
            'categoria_id' => $categoriaId,
            'nombre' => 'Tacos',
            'precio_base_mxn' => '60.00',
            'costo' => '20.00',
        ]);
        $this->service->eliminarProducto($id);

        // La unicidad es entre ACTIVOS: el nombre del inactivo se puede reusar.
        $nuevoId = $this->service->crearProducto([
            'categoria_id' => $categoriaId,
            'nombre' => 'Tacos',
            'precio_base_mxn' => '65.00',
            'costo' => '22.00',
        ]);
        self::assertNotSame($id, $nuevoId);
    }

    public function testActualizarProductoPuedeConservarSuPropioNombre(): void
    {
        $categoriaId = CatalogoDb::seedCategoria($this->db);
        $id = $this->service->crearProducto([
            'categoria_id' => $categoriaId,
            'nombre' => 'Pizza',
            'precio_base_mxn' => '120.00',
            'costo' => '50.00',
        ]);
        $this->service->actualizarProducto($id, ['nombre' => 'Pizza', 'costo' => '55.00']);
        self::assertSame('55.00', $this->repo->findActivo($id)['costo']);
    }

    public function testCrearProductoCategoriaInexistenteLanzaNotFound(): void
    {
        $this->expectException(NotFoundException::class);
        $this->service->crearProducto([
            'categoria_id' => 'ffffffffffffffffffffffff',
            'nombre' => 'Sopa',
            'precio_base_mxn' => '50.00',
            'costo' => '15.00',
        ]);
    }

    public function testCrearProductoSinCamposObligatoriosLanzaValidacion(): void
    {
        try {
            $this->service->crearProducto(['nombre' => '']);
            self::fail('Se esperaba ValidationException.');
        } catch (ValidationException $e) {
            $errores = $e->errors();
            foreach (['nombre', 'categoria_id', 'precio_base_mxn', 'costo'] as $campo) {
                self::assertArrayHasKey($campo, $errores, 'Falta el error del campo ' . $campo);
            }
        }
    }

    public function testListadoProductosFiltrosYPaginacion(): void
    {
        $categoriaA = CatalogoDb::seedCategoria($this->db, 'Categoria A');
        $categoriaB = CatalogoDb::seedCategoria($this->db, 'Categoria B');
        CatalogoDb::seedProducto($this->db, $categoriaA, ['nombre' => 'Hamburguesa doble']);
        CatalogoDb::seedProducto($this->db, $categoriaA, ['nombre' => 'Hamburguesa sencilla']);
        CatalogoDb::seedProducto($this->db, $categoriaB, ['nombre' => 'Refresco de cola']);
        $inactivo = CatalogoDb::seedProducto($this->db, $categoriaB, ['nombre' => 'Hamburguesa vegana', 'activo' => 0]);

        // Sin filtros: solo activos.
        $listado = $this->service->listadoProductos(1, []);
        self::assertSame(3, $listado['total']);
        self::assertSame(20, $listado['por_pagina']);
        self::assertSame(1, $listado['pagina']);
        self::assertCount(3, $listado['data']);
        self::assertNotContains($inactivo, array_column($listado['data'], 'id'));
        // Cada fila trae el nombre de su categoria.
        foreach ($listado['data'] as $fila) {
            self::assertNotEmpty($fila['categoria_nombre']);
        }

        // Filtro por categoria.
        $porCategoria = $this->service->listadoProductos(1, ['categoria_id' => $categoriaA]);
        self::assertSame(2, $porCategoria['total']);

        // Busqueda ilike sobre nombre.
        $busqueda = $this->service->listadoProductos(1, ['buscar' => 'hamburguesa']);
        self::assertSame(2, $busqueda['total']);
        $busquedaInactivos = $this->service->listadoProductos(1, ['buscar' => 'hamburguesa', 'incluir_inactivos' => true]);
        self::assertSame(3, $busquedaInactivos['total']);

        // Paginacion real con por_pagina sobrescrito por configuracion.
        $config = CatalogoDb::config(['app.por_pagina' => 2]);
        $service = new CatalogoService($this->repo, new AuditLogger($this->db, $config), $config);
        $pagina1 = $service->listadoProductos(1, []);
        $pagina2 = $service->listadoProductos(2, []);
        self::assertSame(2, $pagina1['por_pagina']);
        self::assertCount(2, $pagina1['data']);
        self::assertCount(1, $pagina2['data']);
        self::assertSame(3, $pagina1['total']);
    }

    // ==========================================================================
    // VARIANTES
    // ==========================================================================

    public function testCrudVariantesConBorradoProtegido(): void
    {
        $categoriaId = CatalogoDb::seedCategoria($this->db);
        $productoId = $this->service->crearProducto([
            'categoria_id' => $categoriaId,
            'nombre' => 'Hamburguesa',
            'precio_base_mxn' => '95.00',
            'costo' => '40.00',
            'tiene_variantes' => true,
        ]);

        $varianteId = $this->service->crearVariante($productoId, [
            'nombre' => 'Doble',
            'ajuste_precio' => '25',
            'stock_especifico' => 12,
        ]);
        $variante = $this->repo->findVarianteActiva($productoId, $varianteId);
        self::assertSame('Doble', $variante['nombre']);
        self::assertSame('25.00', (string) $variante['ajuste_precio']);
        self::assertSame(12, (int) $variante['stock_especifico']);

        $this->service->actualizarVariante($varianteId, ['ajuste_precio' => '30.00', 'stock_especifico' => 5]);
        self::assertSame('30.00', (string) $this->repo->variante($varianteId)['ajuste_precio']);

        // Sin ventas: borrado fisico permitido.
        $this->service->eliminarVariante($varianteId);
        self::assertNull($this->repo->variante($varianteId));

        // Con items_venta referenciando: ConflictException.
        $otraVariante = $this->service->crearVariante($productoId, [
            'nombre' => 'Sencilla',
            'ajuste_precio' => '0.00',
            'stock_especifico' => 3,
        ]);
        CatalogoDb::seedItemVenta($this->db, $this->usuarioId, $productoId, $otraVariante);
        try {
            $this->service->eliminarVariante($otraVariante);
            self::fail('Se esperaba ConflictException: la variante tiene ventas registradas.');
        } catch (ConflictException $e) {
            self::assertSame('La variante tiene ventas registradas y no puede eliminarse.', $e->getMessage());
        }
    }

    // ==========================================================================
    // GRUPOS Y MODIFICADORES
    // ==========================================================================

    public function testCrudGruposYModificadores(): void
    {
        $categoriaId = CatalogoDb::seedCategoria($this->db);
        $productoId = $this->service->crearProducto([
            'categoria_id' => $categoriaId,
            'nombre' => 'Hamburguesa',
            'precio_base_mxn' => '95.00',
            'costo' => '40.00',
        ]);

        // max_seleccion < 1 se rechaza.
        try {
            $this->service->crearGrupo($productoId, ['nombre' => 'Extras', 'es_obligatorio' => false, 'max_seleccion' => 0]);
            self::fail('Se esperaba ValidationException por max_seleccion < 1.');
        } catch (ValidationException $e) {
            self::assertArrayHasKey('max_seleccion', $e->errors());
        }

        $grupoId = $this->service->crearGrupo($productoId, [
            'nombre' => 'Extras',
            'es_obligatorio' => true,
            'max_seleccion' => 2,
        ]);
        $tocinoId = $this->service->crearModificador($grupoId, ['nombre' => 'Tocino', 'precio_adicional' => '15.00']);
        $quesoId = $this->service->crearModificador($grupoId, ['nombre' => 'Queso extra', 'precio_adicional' => '8.50']);

        $this->service->actualizarModificador($quesoId, ['precio_adicional' => '9.00']);
        $grupos = $this->repo->gruposConModificadores($productoId);
        self::assertCount(1, $grupos);
        self::assertSame('Extras', $grupos[0]['nombre']);
        self::assertTrue($grupos[0]['es_obligatorio']);
        self::assertSame(2, $grupos[0]['max_seleccion']);
        self::assertCount(2, $grupos[0]['modificadores']);
        // Orden alfabetico por nombre dentro del grupo.
        $porNombre = [];
        foreach ($grupos[0]['modificadores'] as $modificador) {
            $porNombre[$modificador['nombre']] = $modificador;
        }
        self::assertSame('15.00', $porNombre['Tocino']['precio_adicional']);
        self::assertSame('9.00', $porNombre['Queso extra']['precio_adicional']);
        self::assertSame($tocinoId, $porNombre['Tocino']['id']);

        $this->service->eliminarModificador($quesoId);
        self::assertCount(1, $this->repo->gruposConModificadores($productoId)[0]['modificadores']);

        $this->service->eliminarGrupo($grupoId);
        self::assertSame([], $this->repo->gruposConModificadores($productoId));
    }

    // ==========================================================================
    // PRECIO UNITARIO (contrato publico, Money exacto)
    // ==========================================================================

    public function testPrecioUnitarioConVarianteYModificadoresEsExacto(): void
    {
        $categoriaId = CatalogoDb::seedCategoria($this->db);
        $productoId = CatalogoDb::seedProducto($this->db, $categoriaId, ['nombre' => 'Hamburguesa', 'precio_base_mxn' => '95.00']);
        $varianteId = CatalogoDb::seedVariante($this->db, $productoId, 'Doble', '25.00', 12);
        $grupoId = $this->service->crearGrupo($productoId, ['nombre' => 'Extras', 'es_obligatorio' => false, 'max_seleccion' => 3]);
        $tocinoId = $this->service->crearModificador($grupoId, ['nombre' => 'Tocino', 'precio_adicional' => '15.00']);
        $papasId = $this->service->crearModificador($grupoId, ['nombre' => 'Papas', 'precio_adicional' => '8.50']);

        // 95.00 + 25.00 + 15.00 + 8.50 = 143.50 (id repetido cuenta una sola vez).
        $precio = $this->repo->precioUnitario($productoId, $varianteId, [$tocinoId, $papasId, $tocinoId]);
        self::assertSame('143.50', $precio);

        // Sin variante ni modificadores: el precio base tal cual.
        self::assertSame('95.00', $this->repo->precioUnitario($productoId, null, []));
        // Con variante sin modificadores.
        self::assertSame('120.00', $this->repo->precioUnitario($productoId, $varianteId, []));

        // Un modificador de OTRO producto se rechaza.
        $otroProductoId = CatalogoDb::seedProducto($this->db, $categoriaId, ['nombre' => 'Hot dog']);
        $otroGrupoId = $this->service->crearGrupo($otroProductoId, ['nombre' => 'Extras hot dog', 'es_obligatorio' => false, 'max_seleccion' => 1]);
        $ajenoId = $this->service->crearModificador($otroGrupoId, ['nombre' => 'Jalapeno', 'precio_adicional' => '5.00']);
        try {
            $this->repo->precioUnitario($productoId, null, [$ajenoId]);
            self::fail('Se esperaba NotFoundException por modificador ajeno al producto.');
        } catch (NotFoundException $e) {
            self::assertStringContainsString('no pertenece al producto', $e->getMessage());
        }
    }

    // ==========================================================================
    // DETALLE
    // ==========================================================================

    public function testDetalleProductoAgrupaTodo(): void
    {
        $categoriaId = CatalogoDb::seedCategoria($this->db);
        $productoId = $this->service->crearProducto([
            'categoria_id' => $categoriaId,
            'nombre' => 'Hamburguesa',
            'precio_base_mxn' => '95.00',
            'costo' => '40.00',
            'tiene_variantes' => true,
        ]);
        $varianteId = $this->service->crearVariante($productoId, ['nombre' => 'Doble', 'ajuste_precio' => '25.00']);
        $grupoId = $this->service->crearGrupo($productoId, ['nombre' => 'Extras', 'es_obligatorio' => true, 'max_seleccion' => 2]);
        $this->service->crearModificador($grupoId, ['nombre' => 'Tocino', 'precio_adicional' => '15.00']);

        $detalle = $this->service->detalleProducto($productoId);
        self::assertSame('Hamburguesa', $detalle['producto']['nombre']);
        self::assertCount(1, $detalle['variantes']);
        self::assertSame($varianteId, $detalle['variantes'][0]['id']);
        self::assertCount(1, $detalle['grupos']);
        self::assertCount(1, $detalle['grupos'][0]['modificadores']);
        self::assertNull($detalle['receta']);
    }

    // ==========================================================================
    // RECETAS
    // ==========================================================================

    public function testGuardarRecetaCalculaCostoPorcionConMoney(): void
    {
        $categoriaId = CatalogoDb::seedCategoria($this->db);
        $principalId = CatalogoDb::seedProducto($this->db, $categoriaId, ['nombre' => 'Hamburguesa']);
        $panId = CatalogoDb::seedProducto($this->db, $categoriaId, ['nombre' => 'Pan', 'costo' => '10.00']);
        $carneId = CatalogoDb::seedProducto($this->db, $categoriaId, ['nombre' => 'Carne', 'costo' => '8.00']);

        $this->service->guardarReceta($principalId, ['nombre' => 'Receta hamburguesa', 'rendimiento_porciones' => 2], [
            ['producto_id' => $panId, 'cantidad_porcion' => '0.500', 'es_opcional' => false],
            ['producto_id' => $carneId, 'cantidad_porcion' => '0.250', 'es_opcional' => true],
        ]);

        $receta = $this->service->recetaDe($principalId);
        self::assertNotNull($receta);
        // (10.00 * 0.500 + 8.00 * 0.250) / 2 = (5.00 + 2.00) / 2 = 3.50
        self::assertSame('3.50', (string) $receta['costo_porcion']);
        self::assertSame(2, (int) $receta['rendimiento_porciones']);
        self::assertCount(2, $receta['ingredientes']);
        $nombres = array_column($receta['ingredientes'], 'nombre');
        self::assertContains('Pan', $nombres);
        self::assertContains('Carne', $nombres);
        foreach ($receta['ingredientes'] as $ingrediente) {
            self::assertMatchesRegularExpression('/^\d+\.\d{3}$/', (string) $ingrediente['cantidad_porcion']);
        }

        // Upsert: guardar de nuevo reemplaza los ingredientes.
        $this->service->guardarReceta($principalId, ['nombre' => 'Receta hamburguesa v2', 'rendimiento_porciones' => 1], [
            ['producto_id' => $panId, 'cantidad_porcion' => '1.000', 'es_opcional' => false],
        ]);
        $receta = $this->service->recetaDe($principalId);
        self::assertSame('Receta hamburguesa v2', $receta['nombre']);
        self::assertCount(1, $receta['ingredientes']);
        // 10.00 * 1.000 / 1 = 10.00
        self::assertSame('10.00', (string) $receta['costo_porcion']);
    }

    public function testGuardarRecetaRechazaReglasInvalidas(): void
    {
        $categoriaId = CatalogoDb::seedCategoria($this->db);
        $principalId = CatalogoDb::seedProducto($this->db, $categoriaId, ['nombre' => 'Principal']);
        $ingredienteId = CatalogoDb::seedProducto($this->db, $categoriaId, ['nombre' => 'Ingrediente']);

        // Rendimiento < 1.
        try {
            $this->service->guardarReceta($principalId, ['nombre' => 'R', 'rendimiento_porciones' => 0], [
                ['producto_id' => $ingredienteId, 'cantidad_porcion' => '1.000'],
            ]);
            self::fail('Se esperaba ValidationException por rendimiento < 1.');
        } catch (ValidationException $e) {
            self::assertArrayHasKey('rendimiento_porciones', $e->errors());
        }

        // El propio producto como ingrediente.
        try {
            $this->service->guardarReceta($principalId, ['nombre' => 'R', 'rendimiento_porciones' => 1], [
                ['producto_id' => $principalId, 'cantidad_porcion' => '1.000'],
            ]);
            self::fail('Se esperaba ValidationException por auto-referencia.');
        } catch (ValidationException $e) {
            self::assertArrayHasKey('ingredientes', $e->errors());
        }

        // Ingrediente inexistente.
        try {
            $this->service->guardarReceta($principalId, ['nombre' => 'R', 'rendimiento_porciones' => 1], [
                ['producto_id' => 'ffffffffffffffffffffffff', 'cantidad_porcion' => '1.000'],
            ]);
            self::fail('Se esperaba NotFoundException por ingrediente inexistente.');
        } catch (NotFoundException $e) {
            self::assertStringContainsString('no existe', $e->getMessage());
        }

        // Producto principal inexistente o inactivo.
        $this->expectException(NotFoundException::class);
        $this->service->guardarReceta('ffffffffffffffffffffffff', ['nombre' => 'R', 'rendimiento_porciones' => 1], [
            ['producto_id' => $ingredienteId, 'cantidad_porcion' => '1.000'],
        ]);
    }

    // ==========================================================================
    // AUDITORIA
    // ==========================================================================

    public function testCrearProductoDejaRegistroDeAuditoria(): void
    {
        $categoriaId = CatalogoDb::seedCategoria($this->db);
        $id = $this->service->crearProducto([
            'categoria_id' => $categoriaId,
            'nombre' => 'Auditable',
            'precio_base_mxn' => '10.00',
            'costo' => '4.00',
        ]);
        $audits = $this->db->query(
            'SELECT * FROM registro_auditoria WHERE tipo_entidad = \'productos\' AND entidad_id = :id',
            ['id' => $id]
        );
        self::assertCount(1, $audits);
        self::assertSame('CREAR_PRODUCTO', $audits[0]['accion']);
    }
}
