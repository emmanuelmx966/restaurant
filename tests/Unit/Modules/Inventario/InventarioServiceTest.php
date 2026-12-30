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

use Cig\Core\ConflictException;
use Cig\Core\Database\DatabaseInterface;
use Cig\Core\NotFoundException;
use Cig\Core\ValidationException;
use Cig\Modules\Inventario\InventarioRepository;
use Cig\Modules\Inventario\InventarioService;
use Cig\Security\AuditLogger;
use Cig\Tests\Support\CatalogoDb;
use PHPUnit\Framework\TestCase;

/**
 * Pruebas del servicio de Inventario sobre SQLite en memoria con las
 * MIGRACIONES REALES (CatalogoDb): salidas/entradas por referencia,
 * restauracion exacta e idempotente, ajustes, transferencias, mermas con
 * costo Money exacto y la regla de nunca dejar stock negativo.
 */
final class InventarioServiceTest extends TestCase
{
    private DatabaseInterface $db;

    private InventarioRepository $repo;

    private InventarioService $service;

    private string $usuarioId;

    protected function setUp(): void
    {
        if (!in_array('sqlite', \PDO::getAvailableDrivers(), true)) {
            self::markTestSkipped('El driver PDO sqlite no está disponible en este entorno.');
        }
        $this->db = CatalogoDb::crear();
        $config = CatalogoDb::config();
        $this->usuarioId = CatalogoDb::seedUsuarios($this->db);
        $this->repo = new InventarioRepository($this->db, CatalogoDb::queryBuilder());
        $this->service = new InventarioService($this->db, $this->repo, new AuditLogger($this->db, $config), $config);
    }

    protected function tearDown(): void
    {
        unset($_SESSION['usuario']);
    }

    /** Producto de fixture con stock 10 / minimo 5 / costo 40.00. */
    private function productoConStock(int $stock = 10): string
    {
        return CatalogoDb::seedProducto($this->db, null, ['stock_general' => $stock]);
    }

    private function movimientos(string $productoId, string $tipo): array
    {
        return $this->db->query(
            'SELECT * FROM movimientos_inventario WHERE producto_id = :id AND tipo = :tipo',
            ['id' => $productoId, 'tipo' => $tipo]
        );
    }

    // ==========================================================================
    // SALIDAS
    // ==========================================================================

    public function testRegistrarSalidaDescuentaStockYCreaMovimiento(): void
    {
        $productoId = $this->productoConStock(10);
        $this->service->registrarSalida(
            [['producto_id' => $productoId, 'cantidad' => 4]],
            'VENTA',
            'venta1234567890abcdef',
            $this->usuarioId
        );

        self::assertSame(6, $this->repo->stockProducto($productoId));
        $salidas = $this->movimientos($productoId, 'SALIDA');
        self::assertCount(1, $salidas);
        self::assertSame('VENTA', $salidas[0]['referencia_tipo']);
        self::assertSame('venta1234567890abcdef', $salidas[0]['referencia_id']);
        self::assertSame(10, (int) $salidas[0]['stock_antes']);
        self::assertSame(6, (int) $salidas[0]['stock_despues']);
        self::assertSame($this->usuarioId, $salidas[0]['usuario_id']);
    }

    public function testSalidaStockInsuficienteLanzaConflictoYNoEscribe(): void
    {
        $productoId = $this->productoConStock(3);
        try {
            $this->service->registrarSalida(
                [['producto_id' => $productoId, 'cantidad' => 5]],
                'VENTA',
                'venta1234567890abcdef',
                $this->usuarioId
            );
            self::fail('Se esperaba ConflictException por stock insuficiente.');
        } catch (ConflictException $e) {
            self::assertSame(
                'Stock insuficiente de Producto de prueba: disponible 3, requerido 5.',
                $e->getMessage()
            );
        }
        // Nada cambio: stock intacto y sin movimiento.
        self::assertSame(3, $this->repo->stockProducto($productoId));
        self::assertSame([], $this->movimientos($productoId, 'SALIDA'));
    }

    public function testSalidaConVarianteDescuentaVarianteYStockGeneral(): void
    {
        $productoId = $this->productoConStock(10);
        $varianteId = CatalogoDb::seedVariante($this->db, $productoId, 'Doble', '25.00', 4);

        $this->service->registrarSalida(
            [['producto_id' => $productoId, 'variante_id' => $varianteId, 'cantidad' => 2]],
            'VENTA',
            'venta1234567890abcdef',
            $this->usuarioId
        );

        self::assertSame(8, $this->repo->stockProducto($productoId));
        self::assertSame(2, $this->repo->stockVariante($varianteId));
        self::assertCount(1, $this->movimientos($productoId, 'SALIDA'));
    }

    public function testSalidaConVarianteInsuficienteLanzaConflictoSinEscribir(): void
    {
        $productoId = $this->productoConStock(10);
        $varianteId = CatalogoDb::seedVariante($this->db, $productoId, 'Doble', '25.00', 1);

        try {
            $this->service->registrarSalida(
                [['producto_id' => $productoId, 'variante_id' => $varianteId, 'cantidad' => 2]],
                'VENTA',
                'venta1234567890abcdef',
                $this->usuarioId
            );
            self::fail('Se esperaba ConflictException por stock de variante insuficiente.');
        } catch (ConflictException $e) {
            self::assertSame(
                'Stock insuficiente de la variante Doble: disponible 1, requerido 2.',
                $e->getMessage()
            );
        }
        self::assertSame(10, $this->repo->stockProducto($productoId));
        self::assertSame(1, $this->repo->stockVariante($varianteId));
        self::assertSame([], $this->movimientos($productoId, 'SALIDA'));
    }

    public function testSalidaDeProductoInexistenteLanzaNotFound(): void
    {
        $this->expectException(NotFoundException::class);
        $this->service->registrarSalida(
            [['producto_id' => 'ffffffffffffffffffffffff', 'cantidad' => 1]],
            'VENTA',
            'venta1234567890abcdef',
            $this->usuarioId
        );
    }

    // ==========================================================================
    // RESTAURACION POR REFERENCIA (anulacion de venta)
    // ==========================================================================

    public function testRestaurarPorReferenciaRestauraExacto(): void
    {
        $productoId = $this->productoConStock(10);
        $refId = 'venta1234567890abcdef';
        $this->service->registrarSalida(
            [['producto_id' => $productoId, 'cantidad' => 4]],
            'VENTA',
            $refId,
            $this->usuarioId
        );
        self::assertSame(6, $this->repo->stockProducto($productoId));

        $this->service->restaurarPorReferencia('VENTA', $refId, $this->usuarioId);

        // Stock restaurado EXACTO al original.
        self::assertSame(10, $this->repo->stockProducto($productoId));
        // Movimiento ENTRADA espejo: misma cantidad, stock recalculado.
        $entradas = $this->movimientos($productoId, 'ENTRADA');
        self::assertCount(1, $entradas);
        self::assertSame('VENTA', $entradas[0]['referencia_tipo']);
        self::assertSame($refId, $entradas[0]['referencia_id']);
        self::assertSame(6, (int) $entradas[0]['stock_antes']);
        self::assertSame(10, (int) $entradas[0]['stock_despues']);
    }

    public function testDobleRestauracionEsIdempotente(): void
    {
        $productoId = $this->productoConStock(10);
        $refId = 'venta1234567890abcdef';
        $this->service->registrarSalida(
            [['producto_id' => $productoId, 'cantidad' => 3]],
            'VENTA',
            $refId,
            $this->usuarioId
        );
        $this->service->restaurarPorReferencia('VENTA', $refId, $this->usuarioId);
        // Segunda llamada (doble anulación): no hace nada.
        $this->service->restaurarPorReferencia('VENTA', $refId, $this->usuarioId);

        self::assertSame(10, $this->repo->stockProducto($productoId));
        self::assertCount(1, $this->movimientos($productoId, 'ENTRADA'));
    }

    public function testRestaurarReferenciaSinSalidasNoHaceNada(): void
    {
        $productoId = $this->productoConStock(7);
        $this->service->restaurarPorReferencia('VENTA', 'venta1234567890abcdee', $this->usuarioId);
        self::assertSame(7, $this->repo->stockProducto($productoId));
        self::assertSame([], $this->movimientos($productoId, 'ENTRADA'));
    }

    // ==========================================================================
    // ENTRADAS
    // ==========================================================================

    public function testRegistrarEntradaSumaStock(): void
    {
        $productoId = $this->productoConStock(10);
        $this->service->registrarEntrada(
            [['producto_id' => $productoId, 'cantidad' => 5]],
            'COMPRA',
            'orden1234567890abcd',
            $this->usuarioId
        );
        self::assertSame(15, $this->repo->stockProducto($productoId));
        $entradas = $this->movimientos($productoId, 'ENTRADA');
        self::assertCount(1, $entradas);
        self::assertSame(10, (int) $entradas[0]['stock_antes']);
        self::assertSame(15, (int) $entradas[0]['stock_despues']);
        self::assertSame('COMPRA', $entradas[0]['referencia_tipo']);

        // Con variante: suma tambien el stock especifico.
        $varianteId = CatalogoDb::seedVariante($this->db, $productoId, 'Doble', '25.00', 2);
        $this->service->registrarEntrada(
            [['producto_id' => $productoId, 'variante_id' => $varianteId, 'cantidad' => 3]],
            'COMPRA',
            'orden1234567890abcd',
            $this->usuarioId
        );
        self::assertSame(18, $this->repo->stockProducto($productoId));
        self::assertSame(5, $this->repo->stockVariante($varianteId));
    }

    // ==========================================================================
    // AJUSTES
    // ==========================================================================

    public function testAjusteConDiferenciaPositiva(): void
    {
        $productoId = $this->productoConStock(6);
        $this->service->ajuste($productoId, '10', 'Conteo fisico', $this->usuarioId);

        self::assertSame(10, $this->repo->stockProducto($productoId));
        $ajuste = $this->db->queryOne('SELECT * FROM ajustes_inventario WHERE producto_id = :id', ['id' => $productoId]);
        self::assertNotNull($ajuste);
        self::assertSame('6.000', (string) $ajuste['cantidad_sistema']);
        self::assertSame('10.000', (string) $ajuste['cantidad_fisica']);
        self::assertSame('4.000', (string) $ajuste['diferencia']);
        $movimiento = $this->movimientos($productoId, 'AJUSTE')[0] ?? null;
        self::assertNotNull($movimiento);
        self::assertSame('4.000', (string) $movimiento['cantidad']);
        self::assertSame(6, (int) $movimiento['stock_antes']);
        self::assertSame(10, (int) $movimiento['stock_despues']);
        self::assertSame('CONTEO_FISICO', $movimiento['referencia_tipo']);
    }

    public function testAjusteConDiferenciaNegativa(): void
    {
        $productoId = $this->productoConStock(6);
        $this->service->ajuste($productoId, '2', 'Faltante en anaquel', $this->usuarioId);

        self::assertSame(2, $this->repo->stockProducto($productoId));
        $ajuste = $this->db->queryOne('SELECT * FROM ajustes_inventario WHERE producto_id = :id', ['id' => $productoId]);
        self::assertSame('-4.000', (string) $ajuste['diferencia']);
        $movimiento = $this->movimientos($productoId, 'AJUSTE')[0] ?? null;
        self::assertSame('-4.000', (string) $movimiento['cantidad']);
    }

    public function testAjusteConDiferenciaCeroLanzaValidacion(): void
    {
        $productoId = $this->productoConStock(6);
        try {
            $this->service->ajuste($productoId, '6', 'Conteo', $this->usuarioId);
            self::fail('Se esperaba ValidationException por diferencia cero.');
        } catch (ValidationException $e) {
            self::assertSame(
                'El conteo físico coincide con el sistema; no hay ajuste que registrar.',
                $e->getMessage()
            );
        }
        self::assertSame(6, $this->repo->stockProducto($productoId));
    }

    public function testAjusteDeProductoInexistenteLanzaNotFound(): void
    {
        $this->expectException(NotFoundException::class);
        $this->service->ajuste('ffffffffffffffffffffffff', '5', 'Conteo', $this->usuarioId);
    }

    // ==========================================================================
    // TRANSFERENCIAS
    // ==========================================================================

    public function testTransferenciaValidaAlmacenesYNoCambiaStockCentral(): void
    {
        $productoId = $this->productoConStock(10);
        $origen = CatalogoDb::seedAlmacen($this->db, 'ALM-A', 'Almacen A');
        $destino = CatalogoDb::seedAlmacen($this->db, 'ALM-B', 'Almacen B');

        $this->service->transferencia($productoId, 4, $origen, $destino, $this->usuarioId, 'Reabastecer barra');

        // El stock central NO cambia (movimiento logico entre almacenes).
        self::assertSame(10, $this->repo->stockProducto($productoId));
        $transferencia = $this->db->queryOne(
            'SELECT * FROM transferencias_inventario WHERE producto_id = :id',
            ['id' => $productoId]
        );
        self::assertNotNull($transferencia);
        self::assertSame($origen, $transferencia['origen']);
        self::assertSame($destino, $transferencia['destino']);
        self::assertSame('4.000', (string) $transferencia['cantidad']);
        self::assertSame('COMPLETADA', $transferencia['estado']);

        $movimiento = $this->movimientos($productoId, 'TRANSFERENCIA')[0] ?? null;
        self::assertNotNull($movimiento);
        self::assertSame($origen, $movimiento['almacen_id']);
        self::assertSame($destino, $movimiento['almacen_destino_id']);
        self::assertSame(10, (int) $movimiento['stock_antes']);
        self::assertSame(10, (int) $movimiento['stock_despues']);
    }

    public function testTransferenciaConAlmacenesInvalidosLanzaErrores(): void
    {
        $productoId = $this->productoConStock(10);
        $origen = CatalogoDb::seedAlmacen($this->db, 'ALM-A', 'Almacen A');

        // Origen igual al destino.
        try {
            $this->service->transferencia($productoId, 4, $origen, $origen, $this->usuarioId);
            self::fail('Se esperaba ValidationException por origen igual a destino.');
        } catch (ValidationException $e) {
            self::assertSame('El origen y el destino de la transferencia deben ser distintos.', $e->getMessage());
        }

        // Almacen inexistente.
        $this->expectException(NotFoundException::class);
        $this->service->transferencia($productoId, 4, $origen, 'ffffffffffffffffffffffff', $this->usuarioId);
    }

    // ==========================================================================
    // MERMAS
    // ==========================================================================

    public function testMermaCalculaCostoEstimadoConMoneyYDescuenta(): void
    {
        $productoId = $this->productoConStock(10); // costo 40.00
        $this->service->merma($productoId, '2.500', 'Caducidad', 'Lote vencido', $this->usuarioId);

        $merma = $this->db->queryOne('SELECT * FROM mermas WHERE producto_id = :id', ['id' => $productoId]);
        self::assertNotNull($merma);
        // 40.00 * 2.500 = 100.00 exacto con Money.
        self::assertSame('100.00', (string) $merma['costo_estimado']);
        self::assertSame('2.500', (string) $merma['cantidad']);
        self::assertSame('Caducidad', $merma['motivo']);
        self::assertSame('Lote vencido', $merma['justificacion']);

        // round(2.5) = 3 descontado del stock central: 10 - 3 = 7.
        self::assertSame(7, $this->repo->stockProducto($productoId));
        $salida = $this->movimientos($productoId, 'SALIDA')[0] ?? null;
        self::assertNotNull($salida);
        self::assertSame('MERMA', $salida['referencia_tipo']);
        self::assertSame($merma['id'], $salida['referencia_id']);
        self::assertSame(10, (int) $salida['stock_antes']);
        self::assertSame(7, (int) $salida['stock_despues']);
    }

    public function testMermaConCantidadInvalidaLanzaValidacion(): void
    {
        $productoId = $this->productoConStock(10);
        try {
            $this->service->merma($productoId, '0', 'Motivo', null, $this->usuarioId);
            self::fail('Se esperaba ValidationException por cantidad cero.');
        } catch (ValidationException $e) {
            self::assertArrayHasKey('cantidad', $e->errors());
        }
        self::assertSame(10, $this->repo->stockProducto($productoId));
    }

    // ==========================================================================
    // NUNCA NEGATIVOS
    // ==========================================================================

    public function testElStockNuncaQuedaNegativo(): void
    {
        $productoId = $this->productoConStock(4);

        // Salida exacta al limite: llega a 0 y no lo cruza.
        $this->service->registrarSalida(
            [['producto_id' => $productoId, 'cantidad' => 4]],
            'VENTA',
            'venta1234567890abcdef',
            $this->usuarioId
        );
        self::assertSame(0, $this->repo->stockProducto($productoId));

        // Cualquier salida adicional se rechaza.
        $this->expectException(ConflictException::class);
        $this->service->registrarSalida(
            [['producto_id' => $productoId, 'cantidad' => 1]],
            'VENTA',
            'venta1234567890abcdeg',
            $this->usuarioId
        );
    }

    public function testMermaMayorQueStockLanzaConflicto(): void
    {
        $productoId = $this->productoConStock(2);
        $this->expectException(ConflictException::class);
        $this->service->merma($productoId, '3.000', 'Robo', null, $this->usuarioId);
    }

    // ==========================================================================
    // EXISTENCIAS / MOVIMIENTOS / ALMACENES
    // ==========================================================================

    public function testExistenciasYBajoStock(): void
    {
        $bajo = CatalogoDb::seedProducto($this->db, null, ['nombre' => 'Producto bajo', 'stock_general' => 3, 'stock_minimo' => 5]);
        $ok = CatalogoDb::seedProducto($this->db, null, ['nombre' => 'Producto ok', 'stock_general' => 20, 'stock_minimo' => 5]);
        CatalogoDb::seedProducto($this->db, null, ['nombre' => 'Producto inactivo', 'activo' => 0]);

        $existencias = $this->service->existencias();
        self::assertCount(2, $existencias);
        $porId = [];
        foreach ($existencias as $fila) {
            $porId[$fila['producto_id']] = $fila;
        }
        self::assertArrayHasKey($bajo, $porId);
        self::assertArrayHasKey($ok, $porId);
        self::assertSame('Producto bajo', $porId[$bajo]['nombre']);
        self::assertSame(3, $porId[$bajo]['existencia']);
        self::assertSame(5, $porId[$bajo]['stock_minimo']);
        self::assertSame('40.00', $porId[$bajo]['costo']);

        $bajoStock = $this->service->bajoStock();
        self::assertSame([$bajo], array_column($bajoStock, 'producto_id'));
    }

    public function testExistenciasConAlmacenInvalidoLanzaNotFound(): void
    {
        $this->expectException(NotFoundException::class);
        $this->service->existencias('ffffffffffffffffffffffff');
    }

    public function testListadoMovimientosConFiltrosYNombres(): void
    {
        $productoId = $this->productoConStock(10);
        $this->service->registrarSalida(
            [['producto_id' => $productoId, 'cantidad' => 2]],
            'VENTA',
            'venta1234567890abcdef',
            $this->usuarioId
        );
        $this->service->registrarEntrada(
            [['producto_id' => $productoId, 'cantidad' => 5]],
            'COMPRA',
            'orden1234567890abcd',
            $this->usuarioId
        );

        $listado = $this->service->listadoMovimientos(['tipo' => 'SALIDA'], 1);
        self::assertSame(1, $listado['total']);
        self::assertCount(1, $listado['data']);
        $fila = $listado['data'][0];
        self::assertSame('Producto de prueba', $fila['producto_nombre']);
        self::assertSame('Admin de Prueba', $fila['usuario_nombre']);

        $todos = $this->service->listadoMovimientos(['producto_id' => $productoId], 1);
        self::assertSame(2, $todos['total']);

        $sinResultados = $this->service->listadoMovimientos(['tipo' => 'AJUSTE'], 1);
        self::assertSame(0, $sinResultados['total']);
    }

    public function testAlmacenesCrudYCodigoUnico(): void
    {
        $id = $this->service->crearAlmacen(['codigo' => 'ALM-X', 'nombre' => 'Almacen X']);
        self::assertSame('ALM-X', $this->service->almacen($id)['codigo']);

        $this->service->actualizarAlmacen($id, ['nombre' => 'Almacen renombrado']);
        self::assertSame('Almacen renombrado', $this->service->almacen($id)['nombre']);

        try {
            $this->service->crearAlmacen(['codigo' => 'ALM-X', 'nombre' => 'Duplicado']);
            self::fail('Se esperaba ConflictException por codigo de almacen duplicado.');
        } catch (ConflictException $e) {
            self::assertSame('Ya existe un almacén con el código "ALM-X".', $e->getMessage());
        }

        // Soft delete: la fila sigue con activo = 0 y almacenActivo la rechaza.
        $this->service->eliminarAlmacen($id);
        self::assertEquals(0, (int) $this->service->almacen($id)['activo']);
        $this->expectException(NotFoundException::class);
        $this->repo->almacenActivo($id);
    }
}
