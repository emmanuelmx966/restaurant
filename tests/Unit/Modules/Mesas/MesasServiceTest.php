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

namespace Cig\Tests\Unit\Modules\Mesas;

use Cig\Core\ConflictException;
use Cig\Core\Database\DatabaseInterface;
use Cig\Core\NotFoundException;
use Cig\Core\ValidationException;
use Cig\Modules\Mesas\MesasService;
use Cig\Tests\Support\ModulosDbHelper;
use PHPUnit\Framework\TestCase;

/**
 * Pruebas del servicio de Mesas y Reservas: CRUD de zonas/mesas, contrato de
 * cambio de estado, comensales (última fila), conflictos de ocupación por
 * ventana de duración, capacidad, transiciones de reserva y liberación de
 * mesa RESERVADA.
 */
final class MesasServiceTest extends TestCase
{
    private DatabaseInterface $db;

    private MesasService $service;

    private array $zona;

    private array $usuario;

    protected function setUp(): void
    {
        $this->db = ModulosDbHelper::db();
        $this->service = ModulosDbHelper::mesasService($this->db);
        $this->zona = ModulosDbHelper::seedZona($this->db);
        $this->usuario = ModulosDbHelper::seedUsuario($this->db, ['rol' => 'ADMIN']);
    }

    private function crearMesa(array $sobrescribir = []): array
    {
        return $this->service->crearMesa(array_merge([
            'etiqueta' => 'Mesa 1',
            'zona_id' => $this->zona['id'],
            'capacidad' => 4,
        ], $sobrescribir), 'u-test');
    }

    private function crearReserva(array $sobrescribir = []): array
    {
        return $this->service->crearReserva(array_merge([
            'nombre_cliente' => 'Cliente Prueba',
            'comensales' => 2,
            'fecha_hora' => '2027-06-01 20:00:00',
        ], $sobrescribir), (string) $this->usuario['id']);
    }

    // ==========================================================================
    // Zonas y mesas
    // ==========================================================================

    public function testCrudZonasConNombreUnico(): void
    {
        $zona = $this->service->crearZona(['nombre' => 'Terraza', 'orden' => 2], 'u');
        self::assertSame('Terraza', (string) $zona['nombre']);

        $this->expectException(ConflictException::class);
        $this->expectExceptionMessage('Ya existe una zona con ese nombre.');
        $this->service->crearZona(['nombre' => 'Terraza'], 'u');
    }

    public function testActualizarYEliminarZona(): void
    {
        $zona = $this->service->crearZona(['nombre' => 'Terraza'], 'u');
        $actualizada = $this->service->actualizarZona((string) $zona['id'], ['orden' => 5], 'u');
        self::assertSame(5, (int) $actualizada['orden']);

        // Con mesas activas: rechazada.
        ModulosDbHelper::seedMesa($this->db, ['zona_id' => $zona['id']]);
        try {
            $this->service->eliminarZona((string) $zona['id'], 'u');
            self::fail('Debio lanzar ConflictException.');
        } catch (ConflictException $e) {
            self::assertSame('La zona tiene mesas activas asociadas; dé de baja las mesas primero.', $e->getMessage());
        }
    }

    public function testCrudMesasYEtiquetaUnica(): void
    {
        $mesa = $this->crearMesa();
        self::assertSame('DISPONIBLE', (string) $mesa['estado']);
        self::assertSame('Salon principal', (string) $this->db->queryOne(
            'SELECT nombre FROM zonas_mesa WHERE id = :id',
            ['id' => $this->zona['id']]
        )['nombre']);

        $this->expectException(ConflictException::class);
        $this->expectExceptionMessage('Ya existe una mesa con esa etiqueta.');
        $this->crearMesa(); // misma etiqueta
    }

    public function testCapacidadFueraDeRangoRechazada(): void
    {
        try {
            $this->crearMesa(['capacidad' => 0]);
            self::fail('Debio lanzar ValidationException.');
        } catch (ValidationException $e) {
            self::assertSame('La capacidad debe ser un entero entre 1 y 50.', $e->getMessage());
        }
        $this->expectException(ValidationException::class);
        $this->crearMesa(['capacidad' => 51]);
    }

    public function testMesaConZonaInexistenteRechazada(): void
    {
        $this->expectException(ValidationException::class);
        $this->expectExceptionMessage('La zona indicada no existe.');
        $this->crearMesa(['zona_id' => 'zona-inexistente-0000000000']);
    }

    public function testCambiarEstadoValidoEInvalido(): void
    {
        $mesa = $this->crearMesa();

        // Estado invalido: 422 con detalle.
        try {
            $this->service->cambiarEstado((string) $mesa['id'], 'OCUPADA_SEGUNDA');
            self::fail('Debio lanzar ValidationException.');
        } catch (ValidationException $e) {
            self::assertSame('El estado de la mesa debe ser DISPONIBLE, OCUPADA, RESERVADA o FUERA_SERVICIO.', $e->getMessage());
        }

        // Estados validos: transicion completa + auditoría del contrato §7.
        $this->service->cambiarEstado((string) $mesa['id'], 'OCUPADA');
        self::assertSame('OCUPADA', (string) $this->service->verMesa((string) $mesa['id'])['estado']);

        $auditoria = $this->db->queryOne(
            "SELECT estado_anterior, estado_nuevo FROM registro_auditoria"
            . " WHERE accion = 'CAMBIO_ESTADO' AND tipo_entidad = 'mesas' AND entidad_id = :id",
            ['id' => $mesa['id']]
        );
        self::assertNotNull($auditoria);
        self::assertSame('{"estado":"DISPONIBLE"}', (string) $auditoria['estado_anterior']);
        self::assertSame('{"estado":"OCUPADA"}', (string) $auditoria['estado_nuevo']);

        // Mesa inexistente: 404.
        $this->expectException(NotFoundException::class);
        $this->service->cambiarEstado('mesa-inexistente-0000000000', 'OCUPADA');
    }

    public function testMapaAgrupaMesasPorZona(): void
    {
        $this->crearMesa(['etiqueta' => 'A1']);
        $this->crearMesa(['etiqueta' => 'A2']);
        $terraza = $this->service->crearZona(['nombre' => 'Terraza', 'orden' => 2], 'u');
        $this->service->crearMesa([
            'etiqueta' => 'T1',
            'zona_id' => (string) $terraza['id'],
            'capacidad' => 4,
        ], 'u');

        $mapa = $this->service->mapaMesas();
        self::assertCount(2, $mapa);
        self::assertSame('Salon principal', (string) $mapa[0]['zona']['nombre']);
        self::assertCount(2, $mapa[0]['mesas']);
        self::assertSame('Terraza', (string) $mapa[1]['zona']['nombre']);
        self::assertCount(1, $mapa[1]['mesas']);
        self::assertSame(0, (int) $mapa[0]['mesas'][0]['comensales']);
    }

    public function testEliminarMesaOcupadaRechazadaYBajaLogica(): void
    {
        $mesa = $this->crearMesa();
        $this->service->cambiarEstado((string) $mesa['id'], 'OCUPADA');

        $this->expectException(ConflictException::class);
        $this->expectExceptionMessage('No se puede eliminar una mesa ocupada.');
        $this->service->eliminarMesa((string) $mesa['id'], 'u');
    }

    // ==========================================================================
    // Comensales
    // ==========================================================================

    public function testComensalesUsanLaUltimaFilaRegistrada(): void
    {
        $mesa = $this->crearMesa();

        $this->service->registrarComensales((string) $mesa['id'], 3, 'u');
        self::assertSame(3, $this->service->comensalesActuales((string) $mesa['id'])['cantidad']);

        // registrado_en tiene precision de segundos: separar los registros
        // para que la ultima fila sea determinista.
        sleep(1);
        $this->service->registrarComensales((string) $mesa['id'], 4, 'u');
        self::assertSame(4, $this->service->comensalesActuales((string) $mesa['id'])['cantidad']);

        // El mapa refleja el conteo actual.
        $mapa = $this->service->mapaMesas();
        self::assertSame(4, (int) $mapa[0]['mesas'][0]['comensales']);

        // Cantidad invalida: 422.
        $this->expectException(ValidationException::class);
        $this->service->registrarComensales((string) $mesa['id'], 0, 'u');
    }

    // ==========================================================================
    // Reservas
    // ==========================================================================

    public function testCrearReservaGeneraNumeroSecuencial(): void
    {
        $mesa = $this->crearMesa();
        $primera = $this->crearReserva(['mesa_id' => (string) $mesa['id']]);
        $segunda = $this->crearReserva(['mesa_id' => (string) $mesa['id'], 'fecha_hora' => '2027-06-02 20:00:00']);

        self::assertSame(1, (int) $primera['numero_reserva']);
        self::assertSame(2, (int) $segunda['numero_reserva']);
        self::assertSame('CONFIRMADA', (string) $primera['estado']);
        self::assertSame([(string) $mesa['id']], $primera['mesas']);
    }

    public function testReservaNoCambiaEstadoDeMesa(): void
    {
        // DECISION DOCUMENTADA: el anfitrion marca la mesa al llegar.
        $mesa = $this->crearMesa();
        $this->crearReserva(['mesa_id' => (string) $mesa['id']]);
        self::assertSame('DISPONIBLE', (string) $this->service->verMesa((string) $mesa['id'])['estado']);
    }

    public function testReservaPasadaRechazada(): void
    {
        $this->expectException(ValidationException::class);
        $this->expectExceptionMessage('La reserva debe ser para un momento futuro.');
        $this->crearReserva(['fecha_hora' => '2020-01-01 20:00:00']);
    }

    public function testReservaSinComensalesONombreRechazada(): void
    {
        try {
            $this->crearReserva(['comensales' => 0]);
            self::fail('Debio lanzar ValidationException.');
        } catch (ValidationException $e) {
            self::assertSame('La reserva requiere al menos 1 comensal.', $e->getMessage());
        }
        $this->expectException(ValidationException::class);
        $this->crearReserva(['nombre_cliente' => '']);
    }

    public function testConflictoDeHorarioPorVentanaDeDuracion(): void
    {
        $mesa = $this->crearMesa();
        $this->crearReserva(['mesa_id' => (string) $mesa['id'], 'fecha_hora' => '2027-06-01 20:00:00']);

        // 60 minutos despues: dentro de la ventana de 90 -> conflicto.
        try {
            $this->crearReserva(['mesa_id' => (string) $mesa['id'], 'fecha_hora' => '2027-06-01 21:00:00']);
            self::fail('Debio lanzar ConflictException por reserva solapada.');
        } catch (ConflictException $e) {
            self::assertSame('La mesa ya tiene una reserva confirmada en ese horario.', $e->getMessage());
        }

        // 2 horas despues (120 min >= 90): permitida.
        $lejos = $this->crearReserva(['mesa_id' => (string) $mesa['id'], 'fecha_hora' => '2027-06-01 22:00:00']);
        self::assertSame('CONFIRMADA', (string) $lejos['estado']);
    }

    public function testConflictoSoloEntreReservasConfirmadas(): void
    {
        $mesa = $this->crearMesa();
        $reserva = $this->crearReserva(['mesa_id' => (string) $mesa['id'], 'fecha_hora' => '2027-06-01 20:00:00']);
        $this->service->cambiarEstadoReserva((string) $reserva['id'], 'CANCELADA', 'u');

        // La mesa quedo libre: misma hora ya no choca.
        $nueva = $this->crearReserva(['mesa_id' => (string) $mesa['id'], 'fecha_hora' => '2027-06-01 20:00:00']);
        self::assertSame('CONFIRMADA', (string) $nueva['estado']);
    }

    public function testCapacidadInsuficienteRechazada(): void
    {
        $mesa = $this->crearMesa(['capacidad' => 4]);

        $this->expectException(ConflictException::class);
        $this->expectExceptionMessage('La mesa Mesa 1 tiene capacidad para 4 comensales.');
        $this->crearReserva(['mesa_id' => (string) $mesa['id'], 'comensales' => 6]);
    }

    public function testReservaConMesasMultiples(): void
    {
        // Regla del brief: CADA mesa debe tener capacidad >= comensales.
        $mesa1 = $this->crearMesa(['etiqueta' => 'A1', 'capacidad' => 6]);
        $mesa2 = $this->crearMesa(['etiqueta' => 'A2', 'capacidad' => 6]);

        $reserva = $this->crearReserva([
            'mesas' => [(string) $mesa1['id'], (string) $mesa2['id']],
            'comensales' => 5,
        ]);

        self::assertCount(2, $reserva['mesas']);
        self::assertContains((string) $mesa1['id'], $reserva['mesas']);
        self::assertContains((string) $mesa2['id'], $reserva['mesas']);

        // El listado incluye las mesas de cada reserva.
        $listado = $this->service->listarReservas(null);
        self::assertCount(2, $listado[0]['mesas']);

        // Un conflicto en CUALQUIERA de las mesas bloquea la reserva.
        $this->expectException(ConflictException::class);
        $this->crearReserva([
            'mesas' => [(string) $mesa1['id'], (string) $mesa2['id']],
            'comensales' => 5,
        ]);
    }

    public function testTransicionesDeReservaCerradas(): void
    {
        $mesa = $this->crearMesa();
        $reserva = $this->crearReserva(['mesa_id' => (string) $mesa['id']]);

        // Estado invalido: 422.
        try {
            $this->service->cambiarEstadoReserva((string) $reserva['id'], 'CONFIRMADA', 'u');
            self::fail('Debio lanzar ValidationException.');
        } catch (ValidationException $e) {
            self::assertSame('El estado de reserva debe ser CANCELADA, COMPLETADA o NO_PRESENTADO.', $e->getMessage());
        }

        // CONFIRMADA -> CANCELADA: valida.
        $cancelada = $this->service->cambiarEstadoReserva((string) $reserva['id'], 'CANCELADA', 'u');
        self::assertSame('CANCELADA', (string) $cancelada['estado']);

        // CANCELADA -> COMPLETADA: transicion invalida (cerradas).
        $this->expectException(ConflictException::class);
        $this->expectExceptionMessage('Solo se pueden modificar reservas confirmadas.');
        $this->service->cambiarEstadoReserva((string) $reserva['id'], 'COMPLETADA', 'u');
    }

    public function testCancelarLiberaMesaReservadaPeroNoOcupada(): void
    {
        $mesa = $this->crearMesa();
        $reserva = $this->crearReserva(['mesa_id' => (string) $mesa['id']]);

        // El anfitrion marco la mesa como RESERVADA.
        $this->service->cambiarEstado((string) $mesa['id'], 'RESERVADA');

        $this->service->cambiarEstadoReserva((string) $reserva['id'], 'CANCELADA', 'u');
        self::assertSame('DISPONIBLE', (string) $this->service->verMesa((string) $mesa['id'])['estado']);
    }

    public function testCancelarNoTocaMesaEnOtroEstado(): void
    {
        $mesa = $this->crearMesa();
        $reserva = $this->crearReserva(['mesa_id' => (string) $mesa['id']]);
        $this->service->cambiarEstado((string) $mesa['id'], 'OCUPADA'); // ya se sentaron

        $this->service->cambiarEstadoReserva((string) $reserva['id'], 'CANCELADA', 'u');
        // La mesa OCUPADA no se libera automaticamente (decision del anfitrion).
        self::assertSame('OCUPADA', (string) $this->service->verMesa((string) $mesa['id'])['estado']);
    }

    public function testCancelarReservaConMesasMultiplesLiberaTodasLasReservadas(): void
    {
        $mesa1 = $this->crearMesa(['etiqueta' => 'A1']);
        $mesa2 = $this->crearMesa(['etiqueta' => 'A2']);
        $reserva = $this->crearReserva(['mesas' => [(string) $mesa1['id'], (string) $mesa2['id']]]);

        $this->service->cambiarEstado((string) $mesa1['id'], 'RESERVADA');
        $this->service->cambiarEstado((string) $mesa2['id'], 'FUERA_SERVICIO');

        $this->service->cambiarEstadoReserva((string) $reserva['id'], 'NO_PRESENTADO', 'u');

        self::assertSame('DISPONIBLE', (string) $this->service->verMesa((string) $mesa1['id'])['estado']);
        // FUERA_SERVICIO no se toca: solo se liberan mesas RESERVADA.
        self::assertSame('FUERA_SERVICIO', (string) $this->service->verMesa((string) $mesa2['id'])['estado']);
    }

    public function testActualizarReservaConfirmadaRevalida(): void
    {
        $mesa = $this->crearMesa();
        $reserva = $this->crearReserva(['mesa_id' => (string) $mesa['id'], 'fecha_hora' => '2027-06-01 20:00:00']);

        // Misma reserva, mismo horario: no conflicto consigo misma.
        $actualizada = $this->service->actualizarReserva((string) $reserva['id'], [
            'comensales' => 3,
            'fecha_hora' => '2027-06-01 20:30:00',
        ], 'u');
        self::assertSame(3, (int) $actualizada['comensales']);

        // Otra reserva choca con el nuevo horario.
        $this->crearReserva(['mesa_id' => (string) $mesa['id'], 'fecha_hora' => '2027-06-02 20:00:00']);
        $this->expectException(ConflictException::class);
        $this->service->actualizarReserva((string) $reserva['id'], [
            'fecha_hora' => '2027-06-02 20:30:00',
        ], 'u');
    }

    public function testEliminarReservaBorraVinculos(): void
    {
        $mesa = $this->crearMesa();
        $reserva = $this->crearReserva(['mesa_id' => (string) $mesa['id']]);

        $this->service->eliminarReserva((string) $reserva['id'], 'u');
        self::assertSame(0, (int) $this->db->scalar('SELECT COUNT(*) FROM reservas'));
        self::assertSame(0, (int) $this->db->scalar('SELECT COUNT(*) FROM reserva_mesa'));
    }

    public function testListarReservasFiltraPorEstado(): void
    {
        $mesa = $this->crearMesa();
        $this->crearReserva(['mesa_id' => (string) $mesa['id']]);
        $reserva = $this->crearReserva(['mesa_id' => (string) $mesa['id'], 'fecha_hora' => '2027-06-02 20:00:00']);
        $this->service->cambiarEstadoReserva((string) $reserva['id'], 'CANCELADA', 'u');

        self::assertCount(2, $this->service->listarReservas(null));
        self::assertCount(1, $this->service->listarReservas('CONFIRMADA'));
        self::assertCount(1, $this->service->listarReservas('CANCELADA'));

        $this->expectException(ValidationException::class);
        $this->service->listarReservas('OTRO');
    }

    public function testVerReservaInexistenteLanza404(): void
    {
        $this->expectException(NotFoundException::class);
        $this->service->verReserva('reserva-inexistente-0000000');
    }
}
