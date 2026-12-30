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

namespace Cig\Tests\Unit\Modules\Pedidos;

use Cig\Core\Config;
use Cig\Core\Database\QueryBuilder;
use Cig\Core\ForbiddenException;
use Cig\Core\NotFoundException;
use Cig\Core\Request;
use Cig\Core\ValidationException;
use Cig\Modules\Catalogo\CatalogoRepository;
use Cig\Modules\Pedidos\PedidosController;
use Cig\Modules\Pedidos\PedidosRepository;
use Cig\Modules\Pedidos\PedidosService;
use Cig\Security\AuditLogger;
use Cig\Security\SessionManager;
use Cig\Tests\Support\DbHelper;
use Cig\Tests\Support\NegocioDb;
use PHPUnit\Framework\TestCase;

/**
 * Controller de Pedidos: validacion 422 con items anidados, 404, creacion
 * 201 y la ruta de transicion con el ROL de la sesion (COCINA filtrado por
 * el service).
 */
final class PedidosControllerTest extends TestCase
{
    private Config $config;
    private PedidosController $controller;
    private string $cocineroId;

    protected function setUp(): void
    {
        $db = NegocioDb::crear();
        $this->config = DbHelper::config();
        NegocioDb::seedCatalogo($db);
        $cocinero = DbHelper::seedUsuario($db, $this->config, ['rol' => 'COCINA', 'email' => 'cocina@cig.test']);
        $this->cocineroId = (string) $cocinero['id'];
        $_SESSION = [
            'usuario' => ['id' => $this->cocineroId, 'email' => 'cocina@cig.test', 'rol' => 'COCINA'],
            '_last_activity' => time(),
        ];

        $audit = new AuditLogger($db, $this->config, new SessionManager($this->config));
        $catalogo = new CatalogoRepository($db, new QueryBuilder('sqlite'));
        $service = new PedidosService($db, new PedidosRepository($db, new QueryBuilder('sqlite')), $catalogo, $audit);
        $this->controller = new PedidosController($service, new SessionManager($this->config));
    }

    protected function tearDown(): void
    {
        $_SESSION = [];
    }

    /**
     * @param array<string, mixed> $cuerpo
     */
    private function post(array $cuerpo): Request
    {
        return Request::make('POST', '/api/pedidos', [], $cuerpo);
    }

    /**
     * @return array<string, mixed>
     */
    private function cuerpoValido(): array
    {
        return [
            'canal' => 'TELEFONO',
            'modalidad' => 'RECOGER',
            'nombre_cliente' => 'Juan Perez',
            'telefono_cliente' => '6641234567',
            'consentimiento_contacto' => true,
            'items' => [
                ['producto_id' => NegocioDb::PRODUCTO_REFRESCO, 'variante_id' => null, 'cantidad' => 2, 'notas' => null],
            ],
        ];
    }

    public function testStoreConItemInvalidoDa422Anidado(): void
    {
        $cuerpo = $this->cuerpoValido();
        $cuerpo['items'][0]['cantidad'] = 'cero';
        $cuerpo['modalidad'] = 'VUELO';

        try {
            $this->controller->store($this->post($cuerpo), []);
            self::fail('Datos invalidos deben dar 422.');
        } catch (ValidationException $e) {
            self::assertSame(422, $e->status());
            self::assertArrayHasKey('items.0.cantidad', $e->errors());
            self::assertArrayHasKey('modalidad', $e->errors());
        }
    }

    public function testStoreValidoDevuelve201(): void
    {
        $respuesta = $this->controller->store($this->post($this->cuerpoValido()), []);
        self::assertSame(201, $respuesta->status());
        $json = json_decode($respuesta->body(), true);
        self::assertSame('Pedido creado.', $json['mensaje']);
        self::assertArrayHasKey('pedido_id', $json['data']);
        self::assertIsString($json['data']['pedido_id']);
    }

    public function testShowInexistenteDa404(): void
    {
        $this->expectException(NotFoundException::class);
        $this->controller->show(Request::make('GET', '/api/pedidos/ffffffffffff000000000000'), ['id' => 'ffffffffffff000000000000']);
    }

    public function testTransicionConRolDeSesion(): void
    {
        $respuesta = $this->controller->store($this->post($this->cuerpoValido()), []);
        $pedidoId = (string) json_decode($respuesta->body(), true)['data']['pedido_id'];

        // COCINA (rol de la sesion) si puede marcar en preparacion.
        $transicion = $this->controller->transicion(
            $this->post(['estado' => 'EN_PREPARACION']),
            ['id' => $pedidoId]
        );
        self::assertSame(200, $transicion->status());
        self::assertSame('Estado actualizado.', json_decode($transicion->body(), true)['mensaje']);

        // ... pero no puede cancelar (el service filtra por rol).
        try {
            $this->controller->transicion($this->post(['estado' => 'CANCELADO']), ['id' => $pedidoId]);
            self::fail('COCINA no debe poder cancelar desde el endpoint.');
        } catch (ForbiddenException $e) {
            self::assertSame(403, $e->status());
        }
    }

    public function testReprogramarConHoraInvalidaDa422(): void
    {
        $respuesta = $this->controller->store($this->post($this->cuerpoValido()), []);
        $pedidoId = json_decode($respuesta->body(), true)['data']['pedido_id'];

        try {
            $this->controller->reprogramar($this->post(['hora_programada' => 'maana']), ['id' => $pedidoId]);
            self::fail('Hora invalida debe dar 422.');
        } catch (ValidationException $e) {
            self::assertArrayHasKey('hora_programada', $e->errors());
        }
    }
}

// La sesión debe iniciarse al CARGAR este archivo (los controladores leen el
// usuario autenticado y su ROL con SessionManager).
if (session_status() !== PHP_SESSION_ACTIVE) {
    @session_start();
}
