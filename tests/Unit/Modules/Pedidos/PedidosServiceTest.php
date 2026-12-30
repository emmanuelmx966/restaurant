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
use Cig\Core\ConflictException;
use Cig\Core\Database\DatabaseInterface;
use Cig\Core\Database\QueryBuilder;
use Cig\Core\ForbiddenException;
use Cig\Core\NotFoundException;
use Cig\Core\ValidationException;
use Cig\Modules\Catalogo\CatalogoRepository;
use Cig\Modules\Pedidos\PedidosRepository;
use Cig\Modules\Pedidos\PedidosService;
use Cig\Security\AuditLogger;
use Cig\Security\SessionManager;
use Cig\Tests\Support\DbHelper;
use Cig\Tests\Support\NegocioDb;
use PHPUnit\Framework\TestCase;

/**
 * Pedidos multicanal: maquina de transiciones EXACTA (el mapa es la unica
 * autoridad), reglas por canal/modalidad, folios con candado, comanda SIN
 * descuento de inventario (lo hace la venta al cobrar) y crearDesdeVenta
 * idempotente por venta_id. Grafo real sobre SQLite con migraciones reales.
 */
final class PedidosServiceTest extends TestCase
{
    private DatabaseInterface $db;
    private Config $config;
    private PedidosService $service;
    private string $usuarioId;

    protected function setUp(): void
    {
        $this->db = NegocioDb::crear();
        $this->config = DbHelper::config();
        NegocioDb::seedCatalogo($this->db);
        $cajero = DbHelper::seedUsuario($this->db, $this->config, [
            'rol' => 'CAJERO',
            'email' => 'cajero@cig.test',
        ]);
        $this->usuarioId = (string) $cajero['id'];
        $_SESSION = [
            'usuario' => ['id' => $this->usuarioId, 'email' => 'cajero@cig.test', 'rol' => 'CAJERO'],
            '_last_activity' => time(),
        ];
        $audit = new AuditLogger($this->db, $this->config, new SessionManager($this->config));
        $catalogo = new CatalogoRepository($this->db, new QueryBuilder('sqlite'));
        $this->service = new PedidosService(
            $this->db,
            new PedidosRepository($this->db, new QueryBuilder('sqlite')),
            $catalogo,
            $audit
        );
    }

    protected function tearDown(): void
    {
        $_SESSION = [];
    }

    /**
     * Pedido base: TELEFONO, RECOGER, 2 refrescos (100.00 congelados).
     *
     * @param array<string, mixed> $sobrescribir
     * @return array<string, mixed>
     */
    private function pedidoBase(array $sobrescribir = []): array
    {
        return array_merge([
            'canal' => 'TELEFONO',
            'modalidad' => 'RECOGER',
            'nombre_cliente' => 'Juan Perez',
            'telefono_cliente' => '6641234567',
            'direccion_entrega' => null,
            'cliente_id' => null,
            'consentimiento_contacto' => true,
            'hora_programada' => null,
            'instrucciones_especiales' => null,
            'notas' => null,
            'items' => [
                ['producto_id' => NegocioDb::PRODUCTO_REFRESCO, 'variante_id' => null, 'cantidad' => 2, 'notas' => null],
            ],
        ], $sobrescribir);
    }

    private function crearPedido(array $sobrescribir = []): string
    {
        return $this->service->crear($this->pedidoBase($sobrescribir), $this->usuarioId);
    }

    private function estado(string $pedidoId): string
    {
        return (string) $this->db->scalar('SELECT estado FROM pedidos WHERE id = :id', ['id' => $pedidoId]);
    }

    // =========================================================================
    // Creacion
    // =========================================================================

    public function testTelefonoRequeridoEnWhatsapp(): void
    {
        try {
            $this->crearPedido(['canal' => 'WHATSAPP', 'telefono_cliente' => '']);
            self::fail('WHATSAPP sin telefono debe fallar.');
        } catch (ValidationException $e) {
            self::assertSame('Los pedidos recibidos por canal externo requieren el teléfono del cliente.', $e->getMessage());
        }
    }

    public function testDireccionRequeridaEnDomicilio(): void
    {
        try {
            $this->crearPedido(['modalidad' => 'DOMICILIO', 'direccion_entrega' => '']);
            self::fail('DOMICILIO sin direccion debe fallar.');
        } catch (ValidationException $e) {
            self::assertSame('Los pedidos a DOMICILIO requieren la dirección de entrega.', $e->getMessage());
        }
    }

    public function testConsentimientoRequeridoEnCanalesExternos(): void
    {
        try {
            $this->crearPedido(['consentimiento_contacto' => false]);
            self::fail('Canal externo sin consentimiento debe fallar.');
        } catch (ValidationException $e) {
            self::assertSame('Se requiere el consentimiento del cliente para tratar sus datos de contacto.', $e->getMessage());
        }
    }

    public function testCrearCongelaPrecioYAsignaFolio(): void
    {
        $primero = $this->crearPedido();
        $segundo = $this->crearPedido(['nombre_cliente' => 'Otra Persona', 'telefono_cliente' => '6649876543']);

        $pedido = $this->service->detalle($primero);
        self::assertSame(1, (int) $pedido['numero_pedido']);
        self::assertSame('PENDIENTE', (string) $pedido['estado']);
        self::assertSame('TELEFONO', (string) $pedido['canal']);
        self::assertSame('RECOGER', (string) $pedido['modalidad']);
        self::assertCount(1, $pedido['items']);
        self::assertSame('Refresco', (string) $pedido['items'][0]['nombre_producto']);
        self::assertSame('50.00', (string) $pedido['items'][0]['precio_unitario'], 'precio congelado desde el catalogo');
        self::assertSame('100.00', (string) $pedido['items'][0]['subtotal']);

        $folioSegundo = (int) $this->db->scalar('SELECT numero_pedido FROM pedidos WHERE id = :id', ['id' => $segundo]);
        self::assertSame(2, $folioSegundo, 'folios consecutivos');
    }

    public function testElPedidoNoDescuentaInventario(): void
    {
        $this->crearPedido();
        // La comanda de cocina NO afecta stock: lo hace la VENTA al cobrar.
        self::assertSame(0, (int) $this->db->scalar('SELECT COUNT(*) FROM movimientos_inventario'));
        self::assertSame(100, (int) $this->db->scalar(
            'SELECT stock_general FROM productos WHERE id = :id',
            ['id' => NegocioDb::PRODUCTO_REFRESCO]
        ));
    }

    public function testHoraProgramadaPasadaRechazada(): void
    {
        $this->expectException(ValidationException::class);
        $this->expectExceptionMessage('La hora programada debe ser posterior al momento actual.');
        $this->crearPedido(['hora_programada' => '2000-01-01 00:00:00']);
    }

    // =========================================================================
    // Maquina de transiciones
    // =========================================================================

    public function testCicloCompletoLocal(): void
    {
        $pedidoId = $this->crearPedido(['canal' => 'POS', 'modalidad' => 'LOCAL', 'telefono_cliente' => '', 'consentimiento_contacto' => false]);

        $this->service->transicion($pedidoId, 'EN_PREPARACION', $this->usuarioId, 'COCINA');
        self::assertSame('EN_PREPARACION', $this->estado($pedidoId));

        $this->service->transicion($pedidoId, 'LISTO_PARA_RECOGER', $this->usuarioId, 'COCINA');
        self::assertSame('LISTO_PARA_RECOGER', $this->estado($pedidoId));

        // LOCAL no admite EN_CAMINO.
        try {
            $this->service->transicion($pedidoId, 'EN_CAMINO', $this->usuarioId, 'CAJERO');
            self::fail('LOCAL no debe pasar a EN_CAMINO.');
        } catch (ConflictException $e) {
            self::assertSame('Solo los pedidos a DOMICILIO pueden pasar a EN_CAMINO.', $e->getMessage());
        }

        $this->service->transicion($pedidoId, 'ENTREGADO', $this->usuarioId, 'CAJERO');
        self::assertSame('ENTREGADO', $this->estado($pedidoId));
        $horaEntrega = $this->db->scalar('SELECT hora_entrega FROM pedidos WHERE id = :id', ['id' => $pedidoId]);
        self::assertNotNull($horaEntrega, 'ENTREGADO estampa hora_entrega');

        // ENTREGADO es final.
        try {
            $this->service->transicion($pedidoId, 'CANCELADO', $this->usuarioId, 'ADMIN');
            self::fail('ENTREGADO es final.');
        } catch (ConflictException $e) {
            self::assertSame('Transición de estado inválida: ENTREGADO → CANCELADO.', $e->getMessage());
        }
    }

    public function testCicloCompletoDomicilio(): void
    {
        $pedidoId = $this->crearPedido(['modalidad' => 'DOMICILIO', 'direccion_entrega' => 'Av. Revolucion 123']);

        $this->service->transicion($pedidoId, 'EN_PREPARACION', $this->usuarioId, 'GERENTE');
        $this->service->transicion($pedidoId, 'LISTO_PARA_RECOGER', $this->usuarioId, 'GERENTE');
        $this->service->transicion($pedidoId, 'EN_CAMINO', $this->usuarioId, 'GERENTE');
        self::assertSame('EN_CAMINO', $this->estado($pedidoId));
        $this->service->transicion($pedidoId, 'ENTREGADO', $this->usuarioId, 'GERENTE');
        self::assertSame('ENTREGADO', $this->estado($pedidoId));
    }

    public function testArcosInvalidosRechazados(): void
    {
        $saltos = [
            ['desde' => 'PENDIENTE', 'a' => 'ENTREGADO'],
            ['desde' => 'PENDIENTE', 'a' => 'EN_CAMINO'],
            ['desde' => 'PENDIENTE', 'a' => 'LISTO_PARA_RECOGER'],
        ];
        foreach ($saltos as $salto) {
            $pedidoId = $this->crearPedido();
            try {
                $this->service->transicion($pedidoId, $salto['a'], $this->usuarioId, 'ADMIN');
                self::fail(sprintf('El arco %s -> %s debio rechazarse.', $salto['desde'], $salto['a']));
            } catch (ConflictException $e) {
                self::assertSame(
                    sprintf('Transición de estado inválida: %s → %s.', $salto['desde'], $salto['a']),
                    $e->getMessage()
                );
            }
        }

        // CANCELADO tambien es final.
        $pedidoId = $this->crearPedido();
        $this->service->transicion($pedidoId, 'CANCELADO', $this->usuarioId, 'ADMIN');
        try {
            $this->service->transicion($pedidoId, 'EN_PREPARACION', $this->usuarioId, 'ADMIN');
            self::fail('CANCELADO es final.');
        } catch (ConflictException $e) {
            self::assertSame('Transición de estado inválida: CANCELADO → EN_PREPARACION.', $e->getMessage());
        }
    }

    public function testCancelarDesdeCadaEstadoActivo(): void
    {
        foreach (['PENDIENTE', 'EN_PREPARACION', 'LISTO_PARA_RECOGER', 'EN_CAMINO'] as $desde) {
            $pedidoId = $this->crearPedido(['modalidad' => 'DOMICILIO', 'direccion_entrega' => 'Calle 1']);
            if ($desde !== 'PENDIENTE') {
                $this->service->transicion($pedidoId, 'EN_PREPARACION', $this->usuarioId, 'ADMIN');
            }
            if (in_array($desde, ['LISTO_PARA_RECOGER', 'EN_CAMINO'], true)) {
                $this->service->transicion($pedidoId, 'LISTO_PARA_RECOGER', $this->usuarioId, 'ADMIN');
            }
            if ($desde === 'EN_CAMINO') {
                $this->service->transicion($pedidoId, 'EN_CAMINO', $this->usuarioId, 'ADMIN');
            }
            $this->service->transicion($pedidoId, 'CANCELADO', $this->usuarioId, 'ADMIN');
            self::assertSame('CANCELADO', $this->estado($pedidoId), 'cancelable desde ' . $desde);
        }
    }

    public function testCocinaSoloPuedePrepararYMarcarListo(): void
    {
        $pedidoId = $this->crearPedido();
        $this->service->transicion($pedidoId, 'EN_PREPARACION', $this->usuarioId, 'COCINA');
        $this->service->transicion($pedidoId, 'LISTO_PARA_RECOGER', $this->usuarioId, 'COCINA');

        // Transicion VALIDA del dominio pero fuera del alcance de COCINA.
        try {
            $this->service->transicion($pedidoId, 'ENTREGADO', $this->usuarioId, 'COCINA');
            self::fail('COCINA no debe poder ENTREGAR.');
        } catch (ForbiddenException $e) {
            self::assertSame(403, $e->status());
            self::assertSame('El rol COCINA solo puede marcar pedidos en preparación o listos para recoger.', $e->getMessage());
        }

        $otro = $this->crearPedido();
        try {
            $this->service->transicion($otro, 'CANCELADO', $this->usuarioId, 'COCINA');
            self::fail('COCINA no debe poder CANCELAR.');
        } catch (ForbiddenException $e) {
            self::assertSame(403, $e->status());
        }
    }

    public function testTransicionPedidoInexistenteDa404(): void
    {
        $this->expectException(NotFoundException::class);
        $this->service->transicion('ffffffffffff000000000000', 'EN_PREPARACION', $this->usuarioId, 'ADMIN');
    }

    // =========================================================================
    // crearDesdeVenta (contrato de la seccion 7)
    // =========================================================================

    public function testCrearDesdeVentaIdempotentePorVenta(): void
    {
        $ventaId = NegocioDb::seedVentaDirecta($this->db, $this->usuarioId, null, [], 1);
        $venta = [
            'id' => $ventaId,
            'numero_venta' => 1,
            'cliente_id' => null,
            'items' => [
                ['producto_id' => NegocioDb::PRODUCTO_REFRESCO, 'cantidad' => 2, 'precio_unitario' => '50.00', 'subtotal' => '100.00', 'notas' => null],
            ],
        ];

        $pedidoId = $this->service->crearDesdeVenta($venta, $this->usuarioId);
        $pedidoIdRepetido = $this->service->crearDesdeVenta($venta, $this->usuarioId);
        self::assertSame($pedidoId, $pedidoIdRepetido, 'la venta ya tiene pedido: devuelve el existente');

        $pedido = $this->service->detalle($pedidoId);
        self::assertSame('POS', (string) $pedido['canal']);
        self::assertSame('LOCAL', (string) $pedido['modalidad']);
        self::assertSame($ventaId, (string) $pedido['venta_id']);
        self::assertCount(1, $pedido['items']);
        self::assertSame(NegocioDb::PRODUCTO_REFRESCO, (string) $pedido['items'][0]['producto_id']);
        self::assertSame(2, (int) $pedido['items'][0]['cantidad']);
        self::assertSame('50.00', (string) $pedido['items'][0]['precio_unitario'], 'espejo del precio congelado de la venta');
    }

    // =========================================================================
    // Reprogramar / actualizar / eliminar
    // =========================================================================

    public function testReprogramarSoloPendienteOEnPreparacion(): void
    {
        $futura = gmdate('Y-m-d H:i:s', time() + 7200);

        $pedidoId = $this->crearPedido(['hora_programada' => $futura]);
        $this->service->reprogramar($pedidoId, gmdate('Y-m-d H:i:s', time() + 10800));
        $nueva = $this->db->scalar('SELECT hora_programada FROM pedidos WHERE id = :id', ['id' => $pedidoId]);
        self::assertSame(gmdate('Y-m-d H:i:s', time() + 10800), (string) $nueva);

        $this->service->transicion($pedidoId, 'EN_PREPARACION', $this->usuarioId, 'ADMIN');
        $this->service->reprogramar($pedidoId, gmdate('Y-m-d H:i:s', time() + 14400), );

        $this->service->transicion($pedidoId, 'LISTO_PARA_RECOGER', $this->usuarioId, 'ADMIN');
        try {
            $this->service->reprogramar($pedidoId, gmdate('Y-m-d H:i:s', time() + 18000));
            self::fail('Reprogramar un pedido listo debe fallar.');
        } catch (ConflictException $e) {
            self::assertSame('Solo se pueden reprogramar pedidos pendientes o en preparación.', $e->getMessage());
        }
    }

    public function testActualizarSoloPendiente(): void
    {
        $pedidoId = $this->crearPedido();
        $this->service->actualizar($pedidoId, ['telefono_cliente' => '6645555555', 'notas' => 'Tocar el timbre']);
        $pedido = $this->service->detalle($pedidoId);
        self::assertSame('6645555555', (string) $pedido['telefono_cliente']);
        self::assertSame('Tocar el timbre', (string) $pedido['notas']);

        $this->service->transicion($pedidoId, 'EN_PREPARACION', $this->usuarioId, 'ADMIN');
        try {
            $this->service->actualizar($pedidoId, ['telefono_cliente' => '6640000000']);
            self::fail('Modificar un pedido en preparacion debe fallar.');
        } catch (ConflictException $e) {
            self::assertSame('Solo se pueden modificar pedidos pendientes.', $e->getMessage());
        }
    }

    public function testEliminarEsCancelacionLogicaSoloPendiente(): void
    {
        $pedidoId = $this->crearPedido();
        $this->service->eliminar($pedidoId, $this->usuarioId);

        $pedido = $this->service->detalle($pedidoId);
        self::assertSame('CANCELADO', (string) $pedido['estado'], 'soft delete: la fila sigue existiendo');

        $otro = $this->crearPedido();
        $this->service->transicion($otro, 'EN_PREPARACION', $this->usuarioId, 'ADMIN');
        try {
            $this->service->eliminar($otro, $this->usuarioId);
            self::fail('Eliminar un pedido en preparacion debe fallar.');
        } catch (ConflictException $e) {
            self::assertSame('Solo se pueden eliminar pedidos pendientes.', $e->getMessage());
        }
    }

    // =========================================================================
    // Listados
    // =========================================================================

    public function testFiltroRetrasados(): void
    {
        $futura = gmdate('Y-m-d H:i:s', time() + 3600);
        $pasada = '2000-01-01 00:00:00';

        // Retrasado: programado para una hora ya vencida y sigue PENDIENTE.
        $retrasado = $this->crearPedido(['nombre_cliente' => 'Retrasado Uno', 'hora_programada' => $futura]);
        $this->db->execute('UPDATE pedidos SET hora_programada = :hora WHERE id = :id', ['hora' => $pasada, 'id' => $retrasado]);

        // Entregado con hora vencida: no cuenta como retrasado.
        $entregado = $this->crearPedido(['nombre_cliente' => 'Entregado Uno', 'hora_programada' => $futura]);
        $this->db->execute('UPDATE pedidos SET hora_programada = :hora WHERE id = :id', ['hora' => $pasada, 'id' => $entregado]);
        $this->service->transicion($entregado, 'EN_PREPARACION', $this->usuarioId, 'ADMIN');
        $this->service->transicion($entregado, 'LISTO_PARA_RECOGER', $this->usuarioId, 'ADMIN');
        $this->service->transicion($entregado, 'ENTREGADO', $this->usuarioId, 'ADMIN');

        // A tiempo: no cuenta.
        $this->crearPedido(['nombre_cliente' => 'A Tiempo', 'hora_programada' => $futura]);

        $retrasados = $this->service->listado(['retrasados' => true]);
        self::assertSame(1, $retrasados['total']);
        self::assertSame('Retrasado Uno', (string) $retrasados['rows'][0]['nombre_cliente']);

        $todos = $this->service->listado([]);
        self::assertSame(3, $todos['total']);
    }

    public function testListadoBuscarPorNombre(): void
    {
        $this->crearPedido(['nombre_cliente' => 'Maria Lopez']);
        $this->crearPedido(['nombre_cliente' => 'Pedro Ramirez', 'telefono_cliente' => '6649999999']);

        $porNombre = $this->service->listado(['buscar' => 'maria']);
        self::assertSame(1, $porNombre['total']);
        self::assertSame('Maria Lopez', (string) $porNombre['rows'][0]['nombre_cliente']);

        $porTelefono = $this->service->listado(['buscar' => '6649999999']);
        self::assertSame(1, $porTelefono['total']);
    }
}

// La sesión debe iniciarse al CARGAR este archivo (el AuditLogger de las
// pruebas necesita un usuario real para el FK de registro_auditoria).
if (session_status() !== PHP_SESSION_ACTIVE) {
    @session_start();
}
