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

namespace Cig\Tests\Unit\Modules\Compras;

use Cig\Core\HttpException;
use Cig\Core\Request;
use Cig\Core\Response;
use Cig\Modules\Compras\ComprasController;
use Cig\Modules\Compras\ComprasService;
use Cig\Tests\Support\CatalogoRepositoryDoble;
use Cig\Tests\Support\InventarioServiceDoble;
use Cig\Tests\Support\NegocioEsquema;
use PHPUnit\Framework\TestCase;

/**
 * Pruebas minimas del controlador de Compras: forma JSON, 422, 409 y 404.
 */
final class ComprasControllerTest extends TestCase
{
    private ComprasController $controller;
    private ComprasService $compras;
    private string $proveedorId;
    private string $productoId;

    protected function setUp(): void
    {
        $db = NegocioEsquema::crear();
        $catalogo = new CatalogoRepositoryDoble();
        $this->productoId = $catalogo->agregar(['nombre' => 'Carne Molida', 'categoria_id' => 'cat-insumos']);
        $this->compras = NegocioEsquema::compras($db, $catalogo, new InventarioServiceDoble());
        $this->controller = new ComprasController($this->compras);
        $this->proveedorId = NegocioEsquema::proveedor($db, ['razon_social' => 'Insumos del Norte']);
        $_SESSION['usuario'] = ['id' => 'usuario1', 'rol' => 'ADMIN'];
    }

    protected function tearDown(): void
    {
        $_SESSION = [];
    }

    public function testStoreCreaOrdenYDevuelve201ConFormaJson(): void
    {
        $respuesta = $this->controller->store($this->post('/api/compras/ordenes', [
            'proveedor_id' => $this->proveedorId,
            'items' => [
                ['producto_id' => $this->productoId, 'cantidad' => 3, 'precio_unitario' => '33.33'],
            ],
        ]), []);

        self::assertSame(201, $respuesta->status());
        $cuerpo = $this->decodificar($respuesta);
        self::assertArrayHasKey('data', $cuerpo);
        self::assertSame('Orden de compra creada.', $cuerpo['mensaje']);
        self::assertSame(1, (int) $cuerpo['data']['numero_orden']);
        self::assertSame('99.99', (string) $cuerpo['data']['total']);
        self::assertSame('EMITIDA', (string) $cuerpo['data']['estado']);
    }

    public function testStoreSinProveedorLanza422(): void
    {
        try {
            $this->controller->store($this->post('/api/compras/ordenes', [
                'items' => [['producto_id' => $this->productoId, 'cantidad' => 1, 'precio_unitario' => '10.00']],
            ]), []);
            self::fail('Se esperaba HttpException 422.');
        } catch (HttpException $e) {
            self::assertSame(422, $e->status());
            self::assertArrayHasKey('proveedor_id', $e->details()['errors'] ?? []);
        }
    }

    public function testShowInexistenteLanza404(): void
    {
        try {
            $this->controller->show($this->get('/api/compras/ordenes/orden-fantasma'), ['id' => 'orden-fantasma']);
            self::fail('Se esperaba HttpException 404.');
        } catch (HttpException $e) {
            self::assertSame(404, $e->status());
        }
    }

    public function testRecibirDeMasLanza409(): void
    {
        $ordenId = $this->compras->crearOrden($this->proveedorId, [
            ['producto_id' => $this->productoId, 'cantidad_ordenada' => 2, 'precio_unitario' => '10.00'],
        ], null, 'usuario1');
        $itemId = $this->compras->detalleOrden($ordenId)['items'][0]['id'];

        try {
            $this->controller->recibir($this->post('/api/compras/ordenes/' . $ordenId . '/recibir', [
                'items' => [['item_orden_id' => $itemId, 'cantidad' => 5]],
            ]), ['id' => $ordenId]);
            self::fail('Se esperaba HttpException 409.');
        } catch (HttpException $e) {
            self::assertSame(409, $e->status());
            self::assertSame(
                'Se recibirían 5 unidades de Carne Molida pero la orden solo tiene 2.',
                $e->getMessage()
            );
        }
    }

    public function testIndexDevuelveListaPaginada(): void
    {
        $this->compras->crearOrden($this->proveedorId, [
            ['producto_id' => $this->productoId, 'cantidad_ordenada' => 1, 'precio_unitario' => '10.00'],
        ], null, 'usuario1');

        $respuesta = $this->controller->index($this->get('/api/compras/ordenes'), []);
        self::assertSame(200, $respuesta->status());
        $cuerpo = $this->decodificar($respuesta);
        foreach (['data', 'total', 'pagina', 'por_pagina'] as $clave) {
            self::assertArrayHasKey($clave, $cuerpo);
        }
        self::assertSame(1, $cuerpo['total']);
        self::assertSame(20, $cuerpo['por_pagina']);
    }

    public function testPagarConMetodoInvalidoLanza422(): void
    {
        $cuentaId = $this->crearCuentaDeOrdenCompleta();

        try {
            $this->controller->pagar($this->post('/api/compras/cuentas-pagar/' . $cuentaId . '/pagar', [
                'monto' => '10.00',
                'metodo' => 'BITCOIN',
            ]), ['id' => $cuentaId]);
            self::fail('Se esperaba HttpException 422.');
        } catch (HttpException $e) {
            self::assertSame(422, $e->status());
            self::assertArrayHasKey('metodo', $e->details()['errors'] ?? []);
        }
    }

    // ------------------------------------------------------------------
    // Helpers
    // ------------------------------------------------------------------

    private function get(string $path): Request
    {
        return Request::make('GET', $path);
    }

    /** @param array<string, mixed> $cuerpo */
    private function post(string $path, array $cuerpo): Request
    {
        return Request::make('POST', $path, [], $cuerpo);
    }

    /** @return array<string, mixed> */
    private function decodificar(Response $respuesta): array
    {
        $cuerpo = json_decode($respuesta->body(), true);
        self::assertIsArray($cuerpo);
        return $cuerpo;
    }

    /** Crea una orden de un item, la recibe completa y devuelve el id de la cuenta. */
    private function crearCuentaDeOrdenCompleta(): string
    {
        $ordenId = $this->compras->crearOrden($this->proveedorId, [
            ['producto_id' => $this->productoId, 'cantidad_ordenada' => 1, 'precio_unitario' => '10.00'],
        ], null, 'usuario1');
        $itemId = $this->compras->detalleOrden($ordenId)['items'][0]['id'];
        $resultado = $this->compras->recibir(
            $ordenId,
            [['item_orden_id' => $itemId, 'cantidad_recibida' => 1]],
            null,
            'usuario1'
        );
        return (string) $resultado['cuenta_id'];
    }
}
