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

namespace Cig\Tests\Unit\Modules\Proveedores;

use Cig\Core\ConflictException;
use Cig\Core\Database\DatabaseInterface;
use Cig\Core\NotFoundException;
use Cig\Core\ValidationException;
use Cig\Modules\Compras\ComprasService;
use Cig\Modules\Proveedores\ProveedoresService;
use Cig\Tests\Support\CatalogoRepositoryDoble;
use Cig\Tests\Support\InventarioServiceDoble;
use Cig\Tests\Support\NegocioEsquema;
use PHPUnit\Framework\TestCase;

/**
 * Pruebas del CRUD de proveedores y del detalle con ordenes/cuentas.
 */
final class ProveedoresServiceTest extends TestCase
{
    private DatabaseInterface $db;
    private ProveedoresService $proveedores;
    private ComprasService $compras;

    protected function setUp(): void
    {
        $this->db = NegocioEsquema::crear();
        $this->proveedores = NegocioEsquema::proveedores($this->db);
        $catalogo = new CatalogoRepositoryDoble();
        $this->carneId = $catalogo->agregar(['nombre' => 'Carne Molida', 'categoria_id' => 'cat-insumos']);
        $this->tortillaId = $catalogo->agregar(['nombre' => 'Tortilla de Maiz', 'categoria_id' => 'cat-insumos']);
        $this->compras = NegocioEsquema::compras($this->db, $catalogo, new InventarioServiceDoble());
    }

    private string $carneId;
    private string $tortillaId;

    public function testCrudDeProveedores(): void
    {
        $id = $this->proveedores->crear([
            'razon_social' => 'Insumos del Norte',
            'contacto' => 'Maria Lopez',
            'email' => 'contacto@insumosnorte.mx',
            'telefono' => '6641234567',
            'direccion' => 'Av. Revolucion 100, Tijuana',
        ]);

        $proveedor = $this->proveedores->detalle($id);
        self::assertSame('Insumos del Norte', (string) $proveedor['razon_social']);
        self::assertSame('Maria Lopez', (string) $proveedor['contacto']);
        self::assertSame('contacto@insumosnorte.mx', (string) $proveedor['email']);
        self::assertSame([], $proveedor['ordenes_compra']);
        self::assertSame([], $proveedor['cuentas_por_pagar']);

        // Actualizacion parcial: solo el campo enviado cambia.
        $actualizado = $this->proveedores->actualizar($id, ['telefono' => '6649876543']);
        self::assertSame('6649876543', (string) $actualizado['telefono']);
        self::assertSame('Maria Lopez', (string) $actualizado['contacto']);

        // Soft delete: la fila sigue pero inactiva.
        $this->proveedores->eliminar($id);
        $eliminado = $this->proveedores->detalle($id);
        self::assertFalse((bool) $eliminado['activo']);
    }

    public function testRazonSocialDuplicadaLanza409(): void
    {
        $this->proveedores->crear(['razon_social' => 'Insumos del Norte']);

        try {
            $this->proveedores->crear(['razon_social' => 'Insumos del Norte']);
            self::fail('Se esperaba ConflictException.');
        } catch (ConflictException $e) {
            self::assertSame(409, $e->status());
            self::assertSame('Ya existe un proveedor con esa razón social.', $e->getMessage());
        }

        // Duplicar contra OTRA razon social (con espacios) no debe pasar tampoco.
        $this->expectException(ConflictException::class);
        $this->proveedores->crear(['razon_social' => '  Insumos del Norte  ']);
    }

    public function testActualizarARazonSocialDuplicadaLanza409(): void
    {
        $idA = $this->proveedores->crear(['razon_social' => 'Proveedor A']);
        $this->proveedores->crear(['razon_social' => 'Proveedor B']);

        $this->expectException(ConflictException::class);
        $this->proveedores->actualizar($idA, ['razon_social' => 'Proveedor B']);
    }

    public function testCrearSinRazonSocialLanza422(): void
    {
        $this->expectException(ValidationException::class);
        $this->proveedores->crear(['contacto' => 'Sin razon']);
    }

    public function testDetalleInexistenteLanza404(): void
    {
        $this->expectException(NotFoundException::class);
        $this->proveedores->detalle('proveedor-inexistente');
    }

    public function testListadoPaginadoConFiltros(): void
    {
        $this->proveedores->crear(['razon_social' => 'Carniceria Central']);
        $this->proveedores->crear(['razon_social' => 'Tortillera La Espiga']);
        $this->proveedores->crear(['razon_social' => 'Insumos del Norte']);
        $this->proveedores->crear(['razon_social' => 'Distribuidora Baja']);

        // Sin filtros: todos, orden alfabetico.
        $listado = $this->proveedores->listar();
        self::assertSame(4, $listado['total']);
        self::assertSame('Carniceria Central', (string) $listado['data'][0]['razon_social']);
        self::assertSame(20, $listado['por_pagina']);

        // Busqueda insensible a mayusculas.
        $busqueda = $this->proveedores->listar(1, ['buscar' => 'insumos']);
        self::assertSame(1, $busqueda['total']);
        self::assertSame('Insumos del Norte', (string) $busqueda['data'][0]['razon_social']);

        // Filtro de activos tras un soft delete.
        $this->proveedores->eliminar($busqueda['data'][0]['id']);
        $activos = $this->proveedores->listar(1, ['activo' => true]);
        self::assertSame(3, $activos['total']);
        $inactivos = $this->proveedores->listar(1, ['activo' => false]);
        self::assertSame(1, $inactivos['total']);
    }

    public function testDetalleIncluyeOrdenesResumidasYCuentas(): void
    {
        $proveedorId = $this->proveedores->crear(['razon_social' => 'Insumos del Norte']);

        $ordenId = $this->compras->crearOrden($proveedorId, [
            ['producto_id' => $this->carneId, 'cantidad_ordenada' => 4, 'precio_unitario' => '25.50'],
            ['producto_id' => $this->tortillaId, 'cantidad_ordenada' => 2, 'precio_unitario' => '10.00'],
        ], null, 'usuario1');

        $detalle = $this->proveedores->detalle($proveedorId);
        self::assertCount(1, $detalle['ordenes_compra']);
        $orden = $detalle['ordenes_compra'][0];
        self::assertSame(1, $orden['numero_orden']);
        self::assertSame('EMITIDA', $orden['estado']);
        self::assertNotNull($orden['fecha_emision']);
        // Monto total calculado como suma Money de subtotales de items.
        self::assertSame('122.00', $orden['monto_total']);
        self::assertSame([], $detalle['cuentas_por_pagar']);

        // Al recibir la orden completa aparece la cuenta por pagar del proveedor.
        $items = $this->compras->detalleOrden($ordenId)['items'];
        $this->compras->recibir($ordenId, array_map(
            static fn (array $item): array => [
                'item_orden_id' => $item['id'],
                'cantidad_recibida' => (int) $item['cantidad_ordenada'],
            ],
            $items
        ), null, 'usuario1');

        $detalle = $this->proveedores->detalle($proveedorId);
        self::assertSame('RECIBIDA', $detalle['ordenes_compra'][0]['estado']);
        self::assertCount(1, $detalle['cuentas_por_pagar']);
        self::assertSame('PENDIENTE', (string) $detalle['cuentas_por_pagar'][0]['estado']);
        self::assertSame('122.00', (string) $detalle['cuentas_por_pagar'][0]['monto']);
    }
}
