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

use Cig\Core\ConflictException;
use Cig\Core\Database\DatabaseInterface;
use Cig\Core\NotFoundException;
use Cig\Core\ValidationException;
use Cig\Modules\Clientes\ClientesService;
use Cig\Tests\Support\NegocioEsquema;
use PHPUnit\Framework\TestCase;

/**
 * Pruebas del modulo Clientes y Lealtad: contratos de la seccion 7
 * (acumularPuntos/deshacerPuntos), niveles, redenciones, consentimiento
 * LFPDPPP y CRUD.
 */
final class ClientesServiceTest extends TestCase
{
    private DatabaseInterface $db;
    private ClientesService $clientes;
    private string $programaId;
    private string $clienteId;

    protected function setUp(): void
    {
        $this->db = NegocioEsquema::crear();
        $this->clientes = NegocioEsquema::clientes($this->db);
        // Programa activo: 1 punto por peso, PLATA a 500, ORO a 2000.
        $this->programaId = NegocioEsquema::programa($this->db, [
            'nombre' => 'Programa Base',
            'puntos_por_moneda' => '1.0000',
            'nivel_plata' => 500,
            'nivel_oro' => 2000,
        ]);
        $this->clienteId = NegocioEsquema::cliente($this->db, ['nombre' => 'Fidel Herrera']);
    }

    public function testAcumularCienPesosGeneraCienPuntos(): void
    {
        $this->clientes->acumularPuntos($this->clienteId, '100.00', 'venta123');

        $cliente = $this->clientes->findOrFail($this->clienteId);
        self::assertSame(100, (int) $cliente['puntos']);
        self::assertSame('BRONCE', (string) $cliente['nivel']);

        // Historial con la marca de la venta para poder deshacer.
        $eventos = $this->db->query(
            'SELECT * FROM historial_clientes WHERE cliente_id = :cliente',
            ['cliente' => $this->clienteId]
        );
        self::assertCount(1, $eventos);
        self::assertSame('COMPRA', (string) $eventos[0]['tipo_evento']);
        self::assertSame('Compra por $100.00 (venta venta123)', (string) $eventos[0]['descripcion']);
        self::assertSame(100, (int) $eventos[0]['puntos_ganados']);
    }

    public function testAcumularTruncaCentavosConBcmul(): void
    {
        // floor(99.99 x 1) = 99 puntos (truncamiento de bcmul escala 0).
        $this->clientes->acumularPuntos($this->clienteId, '99.99');
        self::assertSame(99, (int) $this->clientes->findOrFail($this->clienteId)['puntos']);

        // Con 0.5 puntos por moneda: floor(100.00 x 0.5) = 50.
        NegocioEsquema::programa($this->db, [
            'nombre' => 'Medio punto',
            'puntos_por_moneda' => '0.5000',
            'activo' => 0,
        ]);
        $this->db->execute('UPDATE programas_lealtad SET activo = 0 WHERE id = :id', ['id' => $this->programaId]);
        $this->db->execute('UPDATE programas_lealtad SET activo = 1 WHERE nombre = :nombre', ['nombre' => 'Medio punto']);
        $this->clientes->acumularPuntos($this->clienteId, '100.00');
        self::assertSame(149, (int) $this->clientes->findOrFail($this->clienteId)['puntos']);
    }

    public function testNivelPlataYOroAlCruzarUmbrales(): void
    {
        $this->clientes->acumularPuntos($this->clienteId, '499.00');
        self::assertSame('BRONCE', (string) $this->clientes->findOrFail($this->clienteId)['nivel']);

        $this->clientes->acumularPuntos($this->clienteId, '1.00');
        self::assertSame(500, (int) $this->clientes->findOrFail($this->clienteId)['puntos']);
        self::assertSame('PLATA', (string) $this->clientes->findOrFail($this->clienteId)['nivel']);

        $this->clientes->acumularPuntos($this->clienteId, '1500.00');
        self::assertSame(2000, (int) $this->clientes->findOrFail($this->clienteId)['puntos']);
        self::assertSame('ORO', (string) $this->clientes->findOrFail($this->clienteId)['nivel']);
    }

    public function testSinProgramaActivoNoAcumula(): void
    {
        $this->db->execute('UPDATE programas_lealtad SET activo = 0 WHERE id = :id', ['id' => $this->programaId]);

        $this->clientes->acumularPuntos($this->clienteId, '100.00', 'venta123');

        self::assertSame(0, (int) $this->clientes->findOrFail($this->clienteId)['puntos']);
        self::assertSame(0, (int) $this->db->scalar(
            'SELECT COUNT(*) FROM historial_clientes WHERE cliente_id = :cliente',
            ['cliente' => $this->clienteId]
        ));
    }

    public function testAcumularConClienteInexistenteEsSilencioso(): void
    {
        // La venta nunca debe fallar por el cliente.
        $this->clientes->acumularPuntos('cliente-fantasma', '100.00', 'venta123');
        $this->expectNotToPerformAssertions();
    }

    public function testAcumularConClienteInactivoEsSilencioso(): void
    {
        $inactivoId = NegocioEsquema::cliente($this->db, ['nombre' => 'Baja logica', 'activo' => 0]);

        $this->clientes->acumularPuntos($inactivoId, '100.00', 'venta123');

        self::assertSame(0, (int) $this->clientes->findOrFail($inactivoId)['puntos']);
    }

    public function testDeshacerRestaLosPuntosExactos(): void
    {
        $this->clientes->acumularPuntos($this->clienteId, '100.00', 'venta123');
        $this->clientes->deshacerPuntos('venta123', 'usuario1');

        $cliente = $this->clientes->findOrFail($this->clienteId);
        self::assertSame(0, (int) $cliente['puntos']);
        self::assertSame('BRONCE', (string) $cliente['nivel']);

        $anulada = $this->db->queryOne(
            'SELECT * FROM historial_clientes WHERE cliente_id = :cliente AND tipo_evento = :tipo',
            ['cliente' => $this->clienteId, 'tipo' => 'COMPRA_ANULADA']
        );
        self::assertNotNull($anulada);
        self::assertSame('Anulación de la venta venta123', (string) $anulada['descripcion']);
        self::assertSame(100, (int) $anulada['puntos_gastados']);
    }

    public function testDeshacerAcotaACeroSiElClienteYaGastoLosPuntos(): void
    {
        $recompensaId = NegocioEsquema::recompensa($this->db, $this->programaId, [
            'nombre' => 'Bebida gratis',
            'puntos_requeridos' => 150,
        ]);

        $this->clientes->acumularPuntos($this->clienteId, '200.00', 'venta123');
        $this->clientes->redimirRecompensa($this->clienteId, $recompensaId, null, 'usuario1');
        self::assertSame(50, (int) $this->clientes->findOrFail($this->clienteId)['puntos']);

        // Revertir 200 cuando solo quedan 50: clamp a 0, nunca negativo.
        $this->clientes->deshacerPuntos('venta123', 'usuario1');
        self::assertSame(0, (int) $this->clientes->findOrFail($this->clienteId)['puntos']);
    }

    public function testDeshacerVentaSinPuntosEsSilencioso(): void
    {
        $this->clientes->deshacerPuntos('venta-sin-puntos', 'usuario1');
        self::expectNotToPerformAssertions();
    }

    public function testRedimirRecompensaConPuntosSuficientes(): void
    {
        $recompensaId = NegocioEsquema::recompensa($this->db, $this->programaId, [
            'nombre' => 'Postre gratis',
            'puntos_requeridos' => 100,
        ]);
        $this->clientes->acumularPuntos($this->clienteId, '150.00', 'venta123');

        $this->clientes->redimirRecompensa($this->clienteId, $recompensaId, 'venta123', 'usuario1');

        $cliente = $this->clientes->findOrFail($this->clienteId);
        self::assertSame(50, (int) $cliente['puntos']);
        self::assertSame('BRONCE', (string) $cliente['nivel']);

        $redencion = $this->db->queryOne(
            'SELECT * FROM recompensas_redimidas WHERE cliente_id = :cliente',
            ['cliente' => $this->clienteId]
        );
        self::assertNotNull($redencion);
        self::assertSame(100, (int) $redencion['puntos_gastados']);
        self::assertSame('venta123', (string) $redencion['venta_id']);
        self::assertSame('usuario1', (string) $redencion['usuario_id']);

        $evento = $this->db->queryOne(
            'SELECT * FROM historial_clientes WHERE tipo_evento = :tipo',
            ['tipo' => 'REDENCION']
        );
        self::assertSame('Recompensa "Postre gratis" redimida', (string) $evento['descripcion']);
    }

    public function testRedimirConPuntosInsuficientesLanza409(): void
    {
        $recompensaId = NegocioEsquema::recompensa($this->db, $this->programaId, [
            'nombre' => 'Cena gratis',
            'puntos_requeridos' => 100,
        ]);
        $this->clientes->acumularPuntos($this->clienteId, '30.00', 'venta123');

        try {
            $this->clientes->redimirRecompensa($this->clienteId, $recompensaId, null, 'usuario1');
            self::fail('Se esperaba ConflictException.');
        } catch (ConflictException $e) {
            self::assertSame(409, $e->status());
            self::assertSame('Puntos insuficientes: tiene 30, requiere 100.', $e->getMessage());
        }
    }

    public function testRedimirRecompensaInactivaLanza404(): void
    {
        $recompensaId = NegocioEsquema::recompensa($this->db, $this->programaId, [
            'nombre' => 'Vieja',
            'puntos_requeridos' => 10,
            'activo' => 0,
        ]);

        $this->expectException(NotFoundException::class);
        $this->clientes->redimirRecompensa($this->clienteId, $recompensaId, null, 'usuario1');
    }

    public function testConsentimientoAceptadoRegistraFechaYCanal(): void
    {
        $id = $this->clientes->crear([
            'nombre' => 'Consentido',
            'email' => 'consentido@cig.test',
            'consentimiento_datos' => 'ACEPTADO',
            'consentimiento_canal' => 'WEB',
        ]);

        $cliente = $this->clientes->findOrFail($id);
        self::assertSame('ACEPTADO', (string) $cliente['consentimiento_datos']);
        self::assertSame('WEB', (string) $cliente['consentimiento_canal']);
        self::assertNotNull($cliente['consentimiento_fecha']);

        // Sin canal, el consentimiento aceptado es invalido (LFPDPPP).
        try {
            $this->clientes->crear([
                'nombre' => 'Sin canal',
                'consentimiento_datos' => 'ACEPTADO',
            ]);
            self::fail('Se esperaba ValidationException.');
        } catch (ValidationException $e) {
            self::assertSame(422, $e->status());
            self::assertArrayHasKey('consentimiento_canal', $e->errors());
        }

        // Por defecto queda PENDIENTE sin fecha.
        $pendienteId = $this->clientes->crear(['nombre' => 'Pendiente']);
        $pendiente = $this->clientes->findOrFail($pendienteId);
        self::assertSame('PENDIENTE', (string) $pendiente['consentimiento_datos']);
        self::assertNull($pendiente['consentimiento_fecha']);
    }

    public function testCambioDeConsentimientoReestampaLaFecha(): void
    {
        $id = $this->clientes->crear(['nombre' => 'Decide tarde']);

        $actualizado = $this->clientes->actualizar($id, [
            'consentimiento_datos' => 'ACEPTADO',
            'consentimiento_canal' => 'VERBAL',
        ]);
        self::assertSame('ACEPTADO', (string) $actualizado['consentimiento_datos']);
        self::assertSame('VERBAL', (string) $actualizado['consentimiento_canal']);
        self::assertNotNull($actualizado['consentimiento_fecha']);
    }

    public function testEmailDuplicadoLanza409(): void
    {
        $this->clientes->crear(['nombre' => 'Uno', 'email' => 'unico@cig.test']);

        try {
            $this->clientes->crear(['nombre' => 'Dos', 'email' => 'unico@cig.test']);
            self::fail('Se esperaba ConflictException.');
        } catch (ConflictException $e) {
            self::assertSame(409, $e->status());
            self::assertSame('Ya existe un cliente con ese correo electrónico.', $e->getMessage());
        }

        // Sin email no hay conflicto (es nullable).
        $sinEmail = $this->clientes->crear(['nombre' => 'Tres']);
        self::assertNull($this->clientes->findOrFail($sinEmail)['email']);
    }

    public function testHistorialDevuelveEventosYResumen(): void
    {
        $recompensaId = NegocioEsquema::recompensa($this->db, $this->programaId, [
            'nombre' => 'Cafe gratis',
            'puntos_requeridos' => 50,
        ]);
        $this->clientes->acumularPuntos($this->clienteId, '100.00', 'venta123');
        $this->clientes->redimirRecompensa($this->clienteId, $recompensaId, null, 'usuario1');

        $historial = $this->clientes->historial($this->clienteId);

        self::assertSame(50, (int) $historial['cliente']['puntos']);
        self::assertCount(2, $historial['eventos']);
        self::assertSame(100, $historial['resumen']['puntos_ganados_totales']);
        self::assertSame(50, $historial['resumen']['puntos_gastados_totales']);
        self::assertSame(2, $historial['resumen']['eventos_total']);
    }

    public function testNivelesDevuelveProgramaActivoConUmbralesYRecompensas(): void
    {
        NegocioEsquema::recompensa($this->db, $this->programaId, ['nombre' => 'Postre', 'puntos_requeridos' => 300]);

        $niveles = $this->clientes->niveles();

        self::assertSame('Programa Base', (string) $niveles['nombre']);
        self::assertSame('1.0000', (string) $niveles['puntos_por_moneda']);
        self::assertSame([
            ['nivel' => 'BRONCE', 'puntos_minimos' => 0],
            ['nivel' => 'PLATA', 'puntos_minimos' => 500],
            ['nivel' => 'ORO', 'puntos_minimos' => 2000],
        ], $niveles['niveles']);
        self::assertCount(1, $niveles['recompensas']);
    }

    public function testCrudListadoYBusqueda(): void
    {
        $this->clientes->crear(['nombre' => 'Ana Molina', 'telefono' => '6641111111']);
        $this->clientes->crear(['nombre' => 'Beto Suarez', 'email' => 'beto@cig.test']);
        NegocioEsquema::cliente($this->db, ['nombre' => 'Visitante viejo', 'activo' => 0]);

        // El cliente sembrado en setUp (Fidel Herrera) tambien cuenta.
        $todos = $this->clientes->listar();
        self::assertSame(4, $todos['total']);

        $porTelefono = $this->clientes->listar(1, ['buscar' => '664111']);
        self::assertSame(1, $porTelefono['total']);
        self::assertSame('Ana Molina', (string) $porTelefono['data'][0]['nombre']);

        $porEmail = $this->clientes->listar(1, ['buscar' => 'BETO@']);
        self::assertSame(1, $porEmail['total']);

        $activos = $this->clientes->listar(1, ['activo' => true]);
        self::assertSame(3, $activos['total']);
    }

    public function testActualizarParcialYSoftDelete(): void
    {
        $id = $this->clientes->crear([
            'nombre' => 'Completo',
            'telefono' => '6642222222',
            'email' => 'completo@cig.test',
        ]);

        $actualizado = $this->clientes->actualizar($id, ['telefono' => '6643333333']);
        self::assertSame('6643333333', (string) $actualizado['telefono']);
        self::assertSame('completo@cig.test', (string) $actualizado['email']);

        $this->clientes->eliminar($id);
        self::assertFalse((bool) $this->clientes->findOrFail($id)['activo']);
    }
}
