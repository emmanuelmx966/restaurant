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

namespace Cig\Tests\Unit\Modules\Clientes;

use Cig\Core\HttpException;
use Cig\Core\Request;
use Cig\Core\Response;
use Cig\Modules\Clientes\ClientesController;
use Cig\Modules\Clientes\ClientesService;
use Cig\Tests\Support\NegocioEsquema;
use PHPUnit\Framework\TestCase;

/**
 * Pruebas minimas del controlador de Clientes: forma JSON (creacion,
 * historial, redencion), 422, 409 y 404.
 */
final class ClientesControllerTest extends TestCase
{
    private \Cig\Core\Database\DatabaseInterface $db;
    private ClientesController $controller;
    private ClientesService $clientes;
    private string $programaId;

    protected function setUp(): void
    {
        $this->db = NegocioEsquema::crear();
        $this->clientes = NegocioEsquema::clientes($this->db);
        $this->controller = new ClientesController($this->clientes);
        $this->programaId = NegocioEsquema::programa($this->db, [
            'nombre' => 'Programa Base',
            'puntos_por_moneda' => '1.0000',
        ]);
        $_SESSION['usuario'] = ['id' => 'usuario1', 'rol' => 'CAJERO'];
    }

    protected function tearDown(): void
    {
        $_SESSION = [];
    }

    public function testStoreCreaClienteYDevuelve201ConFormaJson(): void
    {
        $respuesta = $this->controller->store($this->post('/api/clientes', [
            'nombre' => 'Fidel Herrera',
            'email' => 'fidel@cig.test',
            'consentimiento_datos' => 'ACEPTADO',
            'consentimiento_canal' => 'WEB',
        ]), []);

        self::assertSame(201, $respuesta->status());
        $cuerpo = $this->decodificar($respuesta);
        self::assertSame('Cliente creado.', $cuerpo['mensaje']);
        self::assertSame('Fidel Herrera', (string) $cuerpo['data']['nombre']);
        self::assertSame('ACEPTADO', (string) $cuerpo['data']['consentimiento_datos']);
        self::assertSame(0, (int) $cuerpo['data']['puntos']);
    }

    public function testStoreSinNombreLanza422(): void
    {
        try {
            $this->controller->store($this->post('/api/clientes', ['email' => 'sinnombre@cig.test']), []);
            self::fail('Se esperaba HttpException 422.');
        } catch (HttpException $e) {
            self::assertSame(422, $e->status());
            self::assertArrayHasKey('nombre', $e->details()['errors'] ?? []);
        }
    }

    public function testStoreConEmailDuplicadoLanza409(): void
    {
        $this->clientes->crear(['nombre' => 'Uno', 'email' => 'duplicado@cig.test']);

        try {
            $this->controller->store($this->post('/api/clientes', [
                'nombre' => 'Dos',
                'email' => 'duplicado@cig.test',
            ]), []);
            self::fail('Se esperaba HttpException 409.');
        } catch (HttpException $e) {
            self::assertSame(409, $e->status());
            self::assertSame('Ya existe un cliente con ese correo electrónico.', $e->getMessage());
        }
    }

    public function testShowInexistenteLanza404(): void
    {
        try {
            $this->controller->show($this->get('/api/clientes/xyz'), ['id' => 'xyz']);
            self::fail('Se esperaba HttpException 404.');
        } catch (HttpException $e) {
            self::assertSame(404, $e->status());
        }
    }

    public function testHistorialDevuelveFormaJson(): void
    {
        $clienteId = NegocioEsquema::cliente($this->db, ['nombre' => 'Con historial']);
        $this->clientes->acumularPuntos($clienteId, '100.00', 'venta123');

        $respuesta = $this->controller->historial($this->get('/api/clientes/' . $clienteId . '/historial'), ['id' => $clienteId]);
        self::assertSame(200, $respuesta->status());
        $cuerpo = $this->decodificar($respuesta);
        self::assertArrayHasKey('cliente', $cuerpo['data']);
        self::assertArrayHasKey('eventos', $cuerpo['data']);
        self::assertArrayHasKey('resumen', $cuerpo['data']);
        self::assertSame(100, (int) $cuerpo['data']['cliente']['puntos']);
        self::assertSame(100, $cuerpo['data']['resumen']['puntos_ganados_totales']);
    }

    public function testRedimirConPuntosInsuficientesLanza409(): void
    {
        $clienteId = NegocioEsquema::cliente($this->db, ['nombre' => 'Pobre']);
        $recompensaId = NegocioEsquema::recompensa($this->db, $this->programaId, [
            'nombre' => 'Cena',
            'puntos_requeridos' => 500,
        ]);

        try {
            $this->controller->redimir($this->post('/api/clientes/' . $clienteId . '/recompensas', [
                'recompensa_id' => $recompensaId,
            ]), ['id' => $clienteId]);
            self::fail('Se esperaba HttpException 409.');
        } catch (HttpException $e) {
            self::assertSame(409, $e->status());
            self::assertSame('Puntos insuficientes: tiene 0, requiere 500.', $e->getMessage());
        }
    }

    public function testRedimirConPuntosSuficientesDevuelveClienteActualizado(): void
    {
        $clienteId = NegocioEsquema::cliente($this->db, ['nombre' => 'Cliente fiel', 'puntos' => 300]);
        $recompensaId = NegocioEsquema::recompensa($this->db, $this->programaId, [
            'nombre' => 'Cafe',
            'puntos_requeridos' => 200,
        ]);

        $respuesta = $this->controller->redimir($this->post('/api/clientes/' . $clienteId . '/recompensas', [
            'recompensa_id' => $recompensaId,
        ]), ['id' => $clienteId]);

        self::assertSame(200, $respuesta->status());
        $cuerpo = $this->decodificar($respuesta);
        self::assertSame(100, (int) $cuerpo['data']['puntos']);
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
