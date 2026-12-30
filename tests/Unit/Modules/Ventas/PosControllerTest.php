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

namespace Cig\Tests\Unit\Modules\Ventas;

use Cig\Core\Config;
use Cig\Core\Database\DatabaseInterface;
use Cig\Core\Database\QueryBuilder;
use Cig\Core\Request;
use Cig\Modules\Caja\CajaRepository;
use Cig\Modules\Promociones\PromocionesRepository;
use Cig\Modules\Promociones\PromocionesService;
use Cig\Modules\Ventas\PosController;
use Cig\Modules\Ventas\VentasRepository;
use Cig\Security\AuditLogger;
use Cig\Tests\Support\DbHelper;
use Cig\Tests\Support\NegocioDb;
use Cig\Tests\Support\ReportesDb;
use PHPUnit\Framework\TestCase;

/**
 * GET /api/pos/catalogo: contrato de la seccion 12 de DEVELOPMENT.md con
 * datos sembrados (categoria, producto con variante y grupos, promocion
 * vigente, caja abierta).
 */
final class PosControllerTest extends TestCase
{
    private DatabaseInterface $db;
    private PosController $controller;

    protected function setUp(): void
    {
        $this->db = NegocioDb::crear();
        $config = DbHelper::config();
        $audit = new AuditLogger($this->db, $config);

        $this->controller = new PosController(
            $this->db,
            $config,
            new CajaRepository($this->db, new QueryBuilder('sqlite'), new VentasRepository($this->db, new QueryBuilder('sqlite'))),
            new PromocionesService($this->db, new PromocionesRepository($this->db, new QueryBuilder('sqlite')), null, $audit)
        );
    }

    /** @return array<string, mixed> */
    private function catalogo(): array
    {
        $respuesta = $this->controller->catalogo(Request::make('GET', '/api/pos/catalogo'), []);
        self::assertSame(200, $respuesta->status());
        return (array) json_decode($respuesta->body(), true)['data'];
    }

    public function testShapeCompletoDelContrato(): void
    {
        $usuarioId = ReportesDb::seedUsuario($this->db, 'CAJERO');
        NegocioDb::seedCatalogo($this->db);
        NegocioDb::seedPromocion($this->db, NegocioDb::PRODUCTO_HAMBURGUESA, '20.00');
        ReportesDb::seedCierre($this->db, $usuarioId);

        // Producto inactivo: NO debe aparecer.
        $this->db->execute(
            "INSERT INTO productos (id, categoria_id, nombre, precio_base_mxn, costo, stock_general, stock_minimo, activo)"
            . " VALUES ('abababababababababababab', :categoria, 'Producto inactivo', '10.00', '1.00', 100, 5, 0)",
            ['categoria' => NegocioDb::CATEGORIA]
        );

        $data = $this->catalogo();

        // Categorias activas.
        self::assertSame([['id' => NegocioDb::CATEGORIA, 'nombre' => 'Comida']], $data['categorias']);

        // Productos: 2 activos (Hamburguesa y Refresco).
        self::assertCount(2, $data['productos']);
        $hamburguesa = $data['productos'][0];
        self::assertSame(NegocioDb::PRODUCTO_HAMBURGUESA, $hamburguesa['id']);
        self::assertSame('Hamburguesa', $hamburguesa['nombre']);
        self::assertSame(NegocioDb::CATEGORIA, $hamburguesa['categoria_id']);
        self::assertSame('95.00', $hamburguesa['precio_base']);
        self::assertTrue($hamburguesa['tiene_variantes']);
        self::assertSame(100, $hamburguesa['stock_general']);

        // Variante Doble.
        self::assertSame([[
            'id' => NegocioDb::VARIANTE_DOBLE,
            'nombre' => 'Doble',
            'ajuste_precio' => '25.00',
            'stock_especifico' => 20,
        ]], $hamburguesa['variantes']);

        // Grupos con modificadores.
        self::assertCount(2, $hamburguesa['grupos']);
        $extras = $hamburguesa['grupos'][0];
        self::assertSame(NegocioDb::GRUPO_EXTRAS, $extras['id']);
        self::assertSame('Extras', $extras['nombre']);
        self::assertTrue($extras['es_obligatorio']);
        self::assertSame(2, $extras['max_seleccion']);
        self::assertSame([
            ['id' => NegocioDb::MOD_QUESO, 'nombre' => 'Queso', 'precio_adicional' => '10.00'],
            ['id' => NegocioDb::MOD_TOCINO, 'nombre' => 'Tocino', 'precio_adicional' => '15.00'],
        ], $extras['modificadores']);

        // Promociones vigentes con etiqueta legible del contrato §7.
        self::assertSame([[
            'id' => 'c0c0c0c0c0c0c0c0c0c0c001',
            'nombre' => 'Promo de prueba',
            'etiqueta' => '20% de descuento',
            'tipo' => 'PORCENTAJE',
        ]], $data['promociones']);

        // Config de negocio y estado de caja.
        self::assertSame('MXN', $data['moneda']);
        self::assertSame('16.00', $data['iva']['tasa']);
        self::assertTrue($data['iva']['incluido_en_precio']);
        self::assertTrue($data['caja_abierta']);
        self::assertSame('17.2500', $data['tipo_cambio_dia']);
    }

    public function testSinCajaAbiertaTipoCambioCero(): void
    {
        NegocioDb::seedCatalogo($this->db);
        $data = $this->catalogo();
        self::assertFalse($data['caja_abierta']);
        self::assertSame('0.0000', $data['tipo_cambio_dia']);
        self::assertSame([], $data['promociones'], 'sin promociones vigentes');
    }

    public function testPromocionVencidaNoAparece(): void
    {
        $usuarioId = ReportesDb::seedUsuario($this->db, 'CAJERO');
        NegocioDb::seedCatalogo($this->db);
        // Vigencia expirada.
        $this->db->execute(
            "INSERT INTO promociones (id, nombre, tipo, valor, fecha_inicio, fecha_fin, estado, activo)"
            . " VALUES ('bebebebebebebebebebebe01', 'Promo vencida', 'PORCENTAJE', '50.00',"
            . " '2000-01-01 00:00:00', '2020-12-31 23:59:59', 'ACTIVA', 1)",
            []
        );
        ReportesDb::seedCierre($this->db, $usuarioId);

        $data = $this->catalogo();
        self::assertSame([], $data['promociones']);
        self::assertTrue($data['caja_abierta']);
    }
}
