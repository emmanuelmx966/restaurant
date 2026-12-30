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

use Cig\Core\HttpException;
use Cig\Core\Request;
use Cig\Core\Response;
use Cig\Modules\Proveedores\ProveedoresController;
use Cig\Modules\Proveedores\ProveedoresService;
use Cig\Tests\Support\NegocioEsquema;
use PHPUnit\Framework\TestCase;

/**
 * Pruebas minimas del controlador de Proveedores: forma JSON, 422, 409 y 404.
 */
final class ProveedoresControllerTest extends TestCase
{
    private ProveedoresController $controller;
    private ProveedoresService $proveedores;

    protected function setUp(): void
    {
        $db = NegocioEsquema::crear();
        $this->proveedores = NegocioEsquema::proveedores($db);
        $this->controller = new ProveedoresController($this->proveedores);
        $_SESSION['usuario'] = ['id' => 'usuario1', 'rol' => 'ADMIN'];
    }

    protected function tearDown(): void
    {
        $_SESSION = [];
    }

    public function testStoreCreaProveedorYDevuelve201ConFormaJson(): void
    {
        $respuesta = $this->controller->store($this->post('/api/proveedores', [
            'razon_social' => 'Insumos del Norte',
            'contacto' => 'Maria Lopez',
            'email' => 'contacto@insumosnorte.mx',
        ]), []);

        self::assertSame(201, $respuesta->status());
        $cuerpo = $this->decodificar($respuesta);
        self::assertArrayHasKey('data', $cuerpo);
        self::assertSame('Proveedor creado.', $cuerpo['mensaje']);
        self::assertSame('Insumos del Norte', (string) $cuerpo['data']['razon_social']);
        self::assertSame([], $cuerpo['data']['ordenes_compra']);
    }

    public function testStoreSinRazonSocialLanza422(): void
    {
        try {
            $this->controller->store($this->post('/api/proveedores', ['contacto' => 'Sin razon']), []);
            self::fail('Se esperaba HttpException 422.');
        } catch (HttpException $e) {
            self::assertSame(422, $e->status());
            self::assertArrayHasKey('razon_social', $e->details()['errors'] ?? []);
        }
    }

    public function testStoreConRazonSocialDuplicadaLanza409(): void
    {
        $this->proveedores->crear(['razon_social' => 'Insumos del Norte']);

        try {
            $this->controller->store($this->post('/api/proveedores', [
                'razon_social' => 'Insumos del Norte',
            ]), []);
            self::fail('Se esperaba HttpException 409.');
        } catch (HttpException $e) {
            self::assertSame(409, $e->status());
            self::assertSame('Ya existe un proveedor con esa razón social.', $e->getMessage());
        }
    }

    public function testShowInexistenteLanza404(): void
    {
        try {
            $this->controller->show($this->get('/api/proveedores/xyz'), ['id' => 'xyz']);
            self::fail('Se esperaba HttpException 404.');
        } catch (HttpException $e) {
            self::assertSame(404, $e->status());
        }
    }

    public function testIndexDevuelveListaPaginada(): void
    {
        $this->proveedores->crear(['razon_social' => 'Proveedor A']);
        $this->proveedores->crear(['razon_social' => 'Proveedor B']);

        $respuesta = $this->controller->index(
            Request::make('GET', '/api/proveedores', ['buscar' => 'proveedor']),
            []
        );
        self::assertSame(200, $respuesta->status());
        $cuerpo = $this->decodificar($respuesta);
        foreach (['data', 'total', 'pagina', 'por_pagina'] as $clave) {
            self::assertArrayHasKey($clave, $cuerpo);
        }
        self::assertSame(2, $cuerpo['total']);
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
