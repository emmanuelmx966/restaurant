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

namespace Cig\Tests\Unit\Modules\Promociones;

use Cig\Core\HttpException;
use Cig\Core\Request;
use Cig\Core\Response;
use Cig\Modules\Promociones\PromocionesController;
use Cig\Modules\Promociones\PromocionesService;
use Cig\Tests\Support\CatalogoRepositoryDoble;
use Cig\Tests\Support\NegocioEsquema;
use PHPUnit\Framework\TestCase;

/**
 * Pruebas minimas del controlador de Promociones: forma JSON (incluida la
 * vista previa), 422, 409 y 404.
 */
final class PromocionesControllerTest extends TestCase
{
    private PromocionesController $controller;
    private PromocionesService $promociones;
    private string $postreId;

    protected function setUp(): void
    {
        $db = NegocioEsquema::crear();
        $catalogo = new CatalogoRepositoryDoble();
        $this->postreId = $catalogo->agregar(['nombre' => 'Flan', 'categoria_id' => 'cat-postres']);
        $this->promociones = NegocioEsquema::promociones($db, $catalogo);
        $this->controller = new PromocionesController($this->promociones);
        $_SESSION['usuario'] = ['id' => 'usuario1', 'rol' => 'ADMIN'];
    }

    protected function tearDown(): void
    {
        $_SESSION = [];
    }

    public function testStoreCreaPromocionYDevuelve201ConFormaJson(): void
    {
        $respuesta = $this->controller->store($this->post('/api/promociones', [
            'nombre' => 'Postres 10',
            'tipo' => 'PORCENTAJE',
            'valor' => '10',
            'fecha_inicio' => '2026-01-01',
            'fecha_fin' => '2026-12-31',
            'reglas' => [['tipo' => 'CATEGORIA', 'valor_id' => 'cat-postres', 'valor' => 'cat-postres']],
        ]), []);

        self::assertSame(201, $respuesta->status());
        $cuerpo = $this->decodificar($respuesta);
        self::assertSame('Promoción creada.', $cuerpo['mensaje']);
        self::assertSame('Postres 10', (string) $cuerpo['data']['nombre']);
        self::assertSame('10% de descuento', (string) $cuerpo['data']['etiqueta']);
        self::assertCount(1, $cuerpo['data']['reglas']);
    }

    public function testStoreConTipoInvalidoLanza422(): void
    {
        try {
            $this->controller->store($this->post('/api/promociones', [
                'nombre' => 'Rara',
                'tipo' => 'REGALO',
                'valor' => '10',
                'fecha_inicio' => '2026-01-01',
                'fecha_fin' => '2026-12-31',
            ]), []);
            self::fail('Se esperaba HttpException 422.');
        } catch (HttpException $e) {
            self::assertSame(422, $e->status());
            self::assertArrayHasKey('tipo', $e->details()['errors'] ?? []);
        }
    }

    public function testStoreConNombreDuplicadoLanza409(): void
    {
        $this->promociones->crear([
            'nombre' => 'Unica',
            'tipo' => 'PORCENTAJE',
            'valor' => '10.00',
            'fecha_inicio' => '2026-01-01',
            'fecha_fin' => '2026-12-31',
        ]);

        try {
            $this->controller->store($this->post('/api/promociones', [
                'nombre' => 'Unica',
                'tipo' => 'PORCENTAJE',
                'valor' => '10',
                'fecha_inicio' => '2026-01-01',
                'fecha_fin' => '2026-12-31',
            ]), []);
            self::fail('Se esperaba HttpException 409.');
        } catch (HttpException $e) {
            self::assertSame(409, $e->status());
            self::assertSame('Ya existe una promoción con ese nombre.', $e->getMessage());
        }
    }

    public function testShowInexistenteLanza404(): void
    {
        try {
            $this->controller->show($this->get('/api/promociones/xyz'), ['id' => 'xyz']);
            self::fail('Se esperaba HttpException 404.');
        } catch (HttpException $e) {
            self::assertSame(404, $e->status());
        }
    }

    public function testVistaPreviaDevuelveFormaJson(): void
    {
        $promocionId = $this->promociones->crear([
            'nombre' => 'Postres 50',
            'tipo' => 'MONTO_FIJO',
            'valor' => '50.00',
            'fecha_inicio' => '2026-01-01',
            'fecha_fin' => '2026-12-31',
            'reglas' => [['tipo' => 'CATEGORIA', 'valor_id' => 'cat-postres', 'valor' => 'cat-postres']],
        ]);

        $respuesta = $this->controller->vistaPrevia($this->post('/api/promociones/vista-previa', [
            'promocion_id' => $promocionId,
            'items' => [
                ['producto_id' => $this->postreId, 'cantidad' => 2, 'precio_unitario' => '40.00'],
            ],
        ]), []);

        self::assertSame(200, $respuesta->status());
        $cuerpo = $this->decodificar($respuesta);
        self::assertTrue($cuerpo['data']['aplica']);
        self::assertSame('50.00', (string) $cuerpo['data']['monto']);
        self::assertSame('$50.00 de descuento', (string) $cuerpo['data']['etiqueta']);
    }

    public function testVistaPreviaSinItemsLanza422(): void
    {
        try {
            $this->controller->vistaPrevia($this->post('/api/promociones/vista-previa', [
                'promocion_id' => 'cualquiera',
                'items' => [],
            ]), []);
            self::fail('Se esperaba HttpException 422.');
        } catch (HttpException $e) {
            self::assertSame(422, $e->status());
            self::assertArrayHasKey('items', $e->details()['errors'] ?? []);
        }
    }

    public function testIndexDevuelveListaConEtiquetas(): void
    {
        $this->promociones->crear([
            'nombre' => 'Lista',
            'tipo' => 'NXD',
            'valor' => '2.00',
            'fecha_inicio' => '2026-01-01',
            'fecha_fin' => '2026-12-31',
        ]);

        $respuesta = $this->controller->index($this->get('/api/promociones'), []);
        self::assertSame(200, $respuesta->status());
        $cuerpo = $this->decodificar($respuesta);
        self::assertArrayHasKey('data', $cuerpo);
        self::assertCount(1, $cuerpo['data']);
        self::assertSame('2x1 en productos elegibles', (string) $cuerpo['data'][0]['etiqueta']);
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
}
