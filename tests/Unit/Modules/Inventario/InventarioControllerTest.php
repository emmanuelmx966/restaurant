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

namespace Cig\Tests\Unit\Modules\Inventario;

use Cig\Core\Database\DatabaseInterface;
use Cig\Core\Request;
use Cig\Core\Response;
use Cig\Modules\Inventario\InventarioController;
use Cig\Modules\Inventario\InventarioRepository;
use Cig\Modules\Inventario\InventarioService;
use Cig\Security\AuditLogger;
use Cig\Tests\Support\CatalogoDb;
use PHPUnit\Framework\TestCase;

/**
 * Pruebas del controlador de Inventario invocandolo directamente con
 * Request::make (la logica de permisos vive en el middleware y no se prueba
 * aqui): JSON de exito 200/201, validacion 422 con errores por campo y los
 * errores de negocio 404/409.
 */
final class InventarioControllerTest extends TestCase
{
    private DatabaseInterface $db;

    private InventarioController $controller;

    private InventarioRepository $repo;

    protected function setUp(): void
    {
        if (!in_array('sqlite', \PDO::getAvailableDrivers(), true)) {
            self::markTestSkipped('El driver PDO sqlite no está disponible en este entorno.');
        }
        $this->db = CatalogoDb::crear();
        $config = CatalogoDb::config();
        CatalogoDb::seedUsuarios($this->db);
        $this->repo = new InventarioRepository($this->db, CatalogoDb::queryBuilder());
        $this->controller = new InventarioController(
            new InventarioService($this->db, $this->repo, new AuditLogger($this->db, $config), $config)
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
    // ALMACENES
    // ==========================================================================

    public function testAlmacenesCrudHttp(): void
    {
        $creado = $this->controller->storeAlmacen(Request::make('POST', '/api/inventario/almacenes', [], [
            'codigo' => 'ALM-TEST',
            'nombre' => 'Almacen de prueba',
        ], []), []);
        self::assertSame(201, $creado->status());
        $id = (string) self::cuerpo($creado)['data']['id'];

        $duplicado = $this->controller->storeAlmacen(Request::make('POST', '/api/inventario/almacenes', [], [
            'codigo' => 'ALM-TEST',
            'nombre' => 'Otro',
        ], []), []);
        self::assertSame(409, $duplicado->status());

        $invalido = $this->controller->storeAlmacen(Request::make('POST', '/api/inventario/almacenes', [], [
            'nombre' => 'Sin codigo',
        ], []), []);
        self::assertSame(422, $invalido->status());
        self::assertArrayHasKey('codigo', self::cuerpo($invalido)['detalles']['errors']);

        $listado = $this->controller->indexAlmacenes(Request::make('GET', '/api/inventario/almacenes'), []);
        self::assertSame(200, $listado->status());
        self::assertCount(1, self::cuerpo($listado)['data']);

        $mostrado = $this->controller->showAlmacen(
            Request::make('GET', '/api/inventario/almacenes/' . $id),
            ['id' => $id]
        );
        self::assertSame(200, $mostrado->status());

        $noExiste = $this->controller->showAlmacen(
            Request::make('GET', '/api/inventario/almacenes/ffffffffffffffffffffffff'),
            ['id' => 'ffffffffffffffffffffffff']
        );
        self::assertSame(404, $noExiste->status());
    }

    // ==========================================================================
    // EXISTENCIAS Y MOVIMIENTOS
    // ==========================================================================

    public function testExistenciasRespondeLista(): void
    {
        CatalogoDb::seedProducto($this->db, null, ['nombre' => 'Producto']);
        $respuesta = $this->controller->existencias(Request::make('GET', '/api/inventario/existencias'), []);
        self::assertSame(200, $respuesta->status());
        $data = self::cuerpo($respuesta)['data'];
        self::assertCount(1, $data);
        self::assertSame('40.00', $data[0]['costo']);
        self::assertSame(10, $data[0]['existencia']);

        $almacenInvalido = $this->controller->existencias(
            Request::make('GET', '/api/inventario/existencias', ['almacen_id' => 'ffffffffffffffffffffffff'], [], []),
            []
        );
        self::assertSame(404, $almacenInvalido->status());
    }

    public function testStoreMovimientoSalidaYEntrada(): void
    {
        $productoId = CatalogoDb::seedProducto($this->db, null, ['stock_general' => 10]);

        $salida = $this->controller->storeMovimiento(Request::make('POST', '/api/inventario/movimientos', [], [
            'tipo' => 'SALIDA',
            'items' => [['producto_id' => $productoId, 'cantidad' => 4]],
        ], []), []);
        self::assertSame(201, $salida->status());
        self::assertSame(6, $this->repo->stockProducto($productoId));

        $entrada = $this->controller->storeMovimiento(Request::make('POST', '/api/inventario/movimientos', [], [
            'tipo' => 'ENTRADA',
            'items' => [['producto_id' => $productoId, 'cantidad' => 2]],
        ], []), []);
        self::assertSame(201, $entrada->status());
        self::assertSame(8, $this->repo->stockProducto($productoId));

        // Validacion: tipo invalido y items vacios.
        $invalido = $this->controller->storeMovimiento(Request::make('POST', '/api/inventario/movimientos', [], [
            'tipo' => 'AJUSTE',
        ], []), []);
        self::assertSame(422, $invalido->status());
        $errores = self::cuerpo($invalido)['detalles']['errors'];
        self::assertArrayHasKey('tipo', $errores);
        self::assertArrayHasKey('items', $errores);

        // Negocio: stock insuficiente llega como 409 desde el servicio.
        $conflicto = $this->controller->storeMovimiento(Request::make('POST', '/api/inventario/movimientos', [], [
            'tipo' => 'SALIDA',
            'items' => [['producto_id' => $productoId, 'cantidad' => 999]],
        ], []), []);
        self::assertSame(409, $conflicto->status());
        self::assertStringContainsString('Stock insuficiente', self::cuerpo($conflicto)['error']);
    }

    public function testIndexMovimientosDevuelveListaPaginada(): void
    {
        $productoId = CatalogoDb::seedProducto($this->db, null, ['stock_general' => 10]);
        $this->controller->storeMovimiento(Request::make('POST', '/api/inventario/movimientos', [], [
            'tipo' => 'SALIDA',
            'items' => [['producto_id' => $productoId, 'cantidad' => 1]],
        ], []), []);

        $respuesta = $this->controller->indexMovimientos(
            Request::make('GET', '/api/inventario/movimientos', ['tipo' => 'SALIDA'], [], []),
            []
        );
        self::assertSame(200, $respuesta->status());
        $cuerpo = self::cuerpo($respuesta);
        foreach (['data', 'total', 'pagina', 'por_pagina'] as $clave) {
            self::assertArrayHasKey($clave, $cuerpo);
        }
        self::assertSame(1, $cuerpo['total']);
        self::assertSame('Producto de prueba', $cuerpo['data'][0]['producto_nombre']);
    }

    // ==========================================================================
    // AJUSTES / TRANSFERENCIAS / MERMAS
    // ==========================================================================

    public function testStoreAjusteExitoYValidacion(): void
    {
        $productoId = CatalogoDb::seedProducto($this->db, null, ['stock_general' => 6]);

        $exito = $this->controller->storeAjuste(Request::make('POST', '/api/inventario/ajustes', [], [
            'producto_id' => $productoId,
            'cantidad_fisica' => '10',
            'motivo' => 'Conteo fisico',
        ], []), []);
        self::assertSame(201, $exito->status());
        self::assertSame(10, $this->repo->stockProducto($productoId));

        $invalido = $this->controller->storeAjuste(Request::make('POST', '/api/inventario/ajustes', [], [
            'producto_id' => $productoId,
            'cantidad_fisica' => 'abc',
        ], []), []);
        self::assertSame(422, $invalido->status());
        $errores = self::cuerpo($invalido)['detalles']['errors'];
        self::assertArrayHasKey('cantidad_fisica', $errores);
        self::assertArrayHasKey('motivo', $errores);

        // Diferencia cero: el servicio la rechaza (422).
        $cero = $this->controller->storeAjuste(Request::make('POST', '/api/inventario/ajustes', [], [
            'producto_id' => $productoId,
            'cantidad_fisica' => '10',
            'motivo' => 'Conteo de nuevo',
        ], []), []);
        self::assertSame(422, $cero->status());
        self::assertSame(
            'El conteo físico coincide con el sistema; no hay ajuste que registrar.',
            self::cuerpo($cero)['error']
        );

        $noExiste = $this->controller->storeAjuste(Request::make('POST', '/api/inventario/ajustes', [], [
            'producto_id' => 'ffffffffffffffffffffffff',
            'cantidad_fisica' => '3',
            'motivo' => 'Conteo',
        ], []), []);
        self::assertSame(404, $noExiste->status());
    }

    public function testStoreTransferenciaExitoYErrores(): void
    {
        $productoId = CatalogoDb::seedProducto($this->db, null, ['stock_general' => 10]);
        $origen = CatalogoDb::seedAlmacen($this->db, 'ALM-A', 'Almacen A');
        $destino = CatalogoDb::seedAlmacen($this->db, 'ALM-B', 'Almacen B');

        $exito = $this->controller->storeTransferencia(Request::make('POST', '/api/inventario/transferencias', [], [
            'producto_id' => $productoId,
            'cantidad' => 4,
            'origen' => $origen,
            'destino' => $destino,
            'notas' => 'Reabastecer barra',
        ], []), []);
        self::assertSame(201, $exito->status());
        // El stock central no cambia con la transferencia.
        self::assertSame(10, $this->repo->stockProducto($productoId));

        $mismoAlmacen = $this->controller->storeTransferencia(Request::make('POST', '/api/inventario/transferencias', [], [
            'producto_id' => $productoId,
            'cantidad' => 1,
            'origen' => $origen,
            'destino' => $origen,
        ], []), []);
        self::assertSame(422, $mismoAlmacen->status());

        $almacenInvalido = $this->controller->storeTransferencia(Request::make('POST', '/api/inventario/transferencias', [], [
            'producto_id' => $productoId,
            'cantidad' => 1,
            'origen' => $origen,
            'destino' => 'ffffffffffffffffffffffff',
        ], []), []);
        self::assertSame(404, $almacenInvalido->status());

        $invalido = $this->controller->storeTransferencia(Request::make('POST', '/api/inventario/transferencias', [], [
            'producto_id' => $productoId,
            'cantidad' => 0,
            'origen' => $origen,
            'destino' => $destino,
        ], []), []);
        self::assertSame(422, $invalido->status());
        self::assertArrayHasKey('cantidad', self::cuerpo($invalido)['detalles']['errors']);
    }

    public function testStoreMermaExitoYValidacion(): void
    {
        $productoId = CatalogoDb::seedProducto($this->db, null, ['stock_general' => 10, 'costo' => '40.00']);

        $exito = $this->controller->storeMerma(Request::make('POST', '/api/inventario/mermas', [], [
            'producto_id' => $productoId,
            'cantidad' => '2.500',
            'motivo' => 'Caducidad',
            'justificacion' => 'Lote vencido',
        ], []), []);
        self::assertSame(201, $exito->status());
        $merma = $this->db->queryOne('SELECT * FROM mermas WHERE producto_id = :id', ['id' => $productoId]);
        self::assertSame('100.00', (string) $merma['costo_estimado']);
        self::assertSame(7, $this->repo->stockProducto($productoId));

        $invalido = $this->controller->storeMerma(Request::make('POST', '/api/inventario/mermas', [], [
            'producto_id' => $productoId,
            'cantidad' => 'abc',
        ], []), []);
        self::assertSame(422, $invalido->status());
        $errores = self::cuerpo($invalido)['detalles']['errors'];
        self::assertArrayHasKey('cantidad', $errores);
        self::assertArrayHasKey('motivo', $errores);

        // Cantidad negativa: pasa la regla money pero el servicio la rechaza.
        $negativa = $this->controller->storeMerma(Request::make('POST', '/api/inventario/mermas', [], [
            'producto_id' => $productoId,
            'cantidad' => '-3',
            'motivo' => 'Negativa',
        ], []), []);
        self::assertSame(422, $negativa->status());
        self::assertArrayHasKey('cantidad', self::cuerpo($negativa)['detalles']['errors']);
    }
}
