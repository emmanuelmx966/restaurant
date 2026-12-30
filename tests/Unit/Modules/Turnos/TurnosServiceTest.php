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

namespace Cig\Tests\Unit\Modules\Turnos;

use Cig\Core\ConflictException;
use Cig\Core\Database\DatabaseInterface;
use Cig\Core\Money;
use Cig\Core\NotFoundException;
use Cig\Core\ValidationException;
use Cig\Modules\Turnos\TurnosService;
use Cig\Tests\Support\ModulosDbHelper;
use PHPUnit\Framework\TestCase;

/**
 * Pruebas del servicio de Turnos: regla anti-medianoche (timestamps
 * completos), traslapes, transiciones de estado, asistencias con minutos
 * exactos y distribución de propinas con cuadre EXACTO al centavo (Money).
 */
final class TurnosServiceTest extends TestCase
{
    private DatabaseInterface $db;

    private TurnosService $service;

    /** Usuario activo de prueba (dueño de los turnos). */
    private array $usuario;

    protected function setUp(): void
    {
        $this->db = ModulosDbHelper::db();
        $this->service = ModulosDbHelper::turnosService($this->db);
        $this->usuario = ModulosDbHelper::seedUsuario($this->db, ['rol' => 'CAJERO', 'nombre_completo' => 'Cajero Uno']);
    }

    private function datosTurno(string $inicio, string $fin): array
    {
        return [
            'usuario_id' => $this->usuario['id'],
            'fecha' => substr($inicio, 0, 10),
            'hora_inicio' => $inicio,
            'hora_fin' => $fin,
        ];
    }

    // ==========================================================================
    // Creación y horarios
    // ==========================================================================

    public function testTurnoQueCruzaLaMedianocheOk(): void
    {
        // 22:00 del dia 1 -> 06:00 del dia siguiente: timestamps completos.
        $turno = $this->service->crear($this->datosTurno('2027-01-15 22:00:00', '2027-01-16 06:00:00'), 'u');
        self::assertSame('PROGRAMADO', (string) $turno['estado']);
        self::assertSame('2027-01-15 22:00:00', (string) $turno['hora_inicio']);
        self::assertSame('2027-01-16 06:00:00', (string) $turno['hora_fin']);
        self::assertSame('Cajero Uno', (string) $turno['usuario_nombre']);
    }

    public function testHoraFinAnteriorOIgualALaInicioFalla(): void
    {
        try {
            $this->service->crear($this->datosTurno('2027-01-15 10:00:00', '2027-01-15 09:00:00'), 'u');
            self::fail('Debio lanzar ValidationException.');
        } catch (ValidationException $e) {
            self::assertSame('La hora de fin debe ser posterior a la hora de inicio.', $e->getMessage());
        }
        $this->expectException(ValidationException::class);
        $this->service->crear($this->datosTurno('2027-01-15 10:00:00', '2027-01-15 10:00:00'), 'u');
    }

    public function testTurnoDeUsuarioInactivoOInexistenteFalla(): void
    {
        try {
            $this->service->crear(array_merge(
                $this->datosTurno('2027-01-15 10:00:00', '2027-01-15 12:00:00'),
                ['usuario_id' => 'usuario-inexistente-00000000']
            ), 'u');
            self::fail('Debio lanzar ValidationException.');
        } catch (ValidationException $e) {
            self::assertSame('El usuario indicado no existe.', $e->getMessage());
        }
    }

    public function testTraslapeDetectadoYContiguoPermitido(): void
    {
        $this->service->crear($this->datosTurno('2027-01-15 10:00:00', '2027-01-15 12:00:00'), 'u');

        // Traslape real: 12:00-14:00 vs 10:00-12:00 NO se traslapa... el
        // conflicto real es 11:00-13:00 contra 10:00-12:00.
        try {
            $this->service->crear($this->datosTurno('2027-01-15 11:00:00', '2027-01-15 13:00:00'), 'u');
            self::fail('Debio lanzar ConflictException por traslape.');
        } catch (ConflictException $e) {
            self::assertStringContainsString('se traslapa', $e->getMessage());
        }

        // Contiguo (fin == inicio del siguiente): permitido.
        $contiguo = $this->service->crear($this->datosTurno('2027-01-15 12:00:00', '2027-01-15 14:00:00'), 'u');
        self::assertNotEmpty((string) $contiguo['id']);
    }

    public function testTraslapeSoloAplicaAlMismoUsuario(): void
    {
        $this->service->crear($this->datosTurno('2027-01-15 10:00:00', '2027-01-15 12:00:00'), 'u');
        $otro = ModulosDbHelper::seedUsuario($this->db, ['email' => 'otro@cig.test']);

        $turno = $this->service->crear(array_merge(
            $this->datosTurno('2027-01-15 10:00:00', '2027-01-15 12:00:00'),
            ['usuario_id' => (string) $otro['id']]
        ), 'u');
        self::assertNotEmpty((string) $turno['id']);
    }

    public function testActualizarReprogramaYSeExcluyeASiMismo(): void
    {
        $turno = $this->service->crear($this->datosTurno('2027-01-15 10:00:00', '2027-01-15 12:00:00'), 'u');

        // Mismo rango para el MISMO turno: no conflicto consigo mismo.
        $actualizado = $this->service->actualizar((string) $turno['id'], [
            'hora_inicio' => '2027-01-15 10:30:00',
            'hora_fin' => '2027-01-15 12:30:00',
        ], 'u');
        self::assertSame('2027-01-15 10:30:00', (string) $actualizado['hora_inicio']);

        // Otro turno en el rango del primero: conflicto.
        $this->service->crear($this->datosTurno('2027-01-15 14:00:00', '2027-01-15 16:00:00'), 'u');
        $this->expectException(ConflictException::class);
        $this->service->actualizar((string) $turno['id'], [
            'hora_fin' => '2027-01-15 14:30:00',
        ], 'u');
    }

    public function testActualizarHorarioDeTurnoIniciadoFalla(): void
    {
        $turno = $this->service->crear($this->datosTurno('2027-01-15 10:00:00', '2027-01-15 12:00:00'), 'u');
        $this->service->iniciar((string) $turno['id'], 'u');

        $this->expectException(ConflictException::class);
        $this->expectExceptionMessage('Solo se puede reprogramar un turno PROGRAMADO');
        $this->service->actualizar((string) $turno['id'], ['hora_fin' => '2027-01-15 13:00:00'], 'u');
    }

    // ==========================================================================
    // Transiciones
    // ==========================================================================

    public function testTransicionesInvalidasLanzan409(): void
    {
        $turno = $this->service->crear($this->datosTurno('2027-01-15 10:00:00', '2027-01-15 12:00:00'), 'u');

        // Cerrar un turno PROGRAMADO: invalido.
        try {
            $this->service->cerrar((string) $turno['id'], 'u');
            self::fail('Debio lanzar ConflictException.');
        } catch (ConflictException $e) {
            self::assertStringContainsString('no está EN_CURSO', $e->getMessage());
        }

        // Iniciar dos veces: invalido.
        $this->service->iniciar((string) $turno['id'], 'u');
        try {
            $this->service->iniciar((string) $turno['id'], 'u');
            self::fail('Debio lanzar ConflictException.');
        } catch (ConflictException $e) {
            self::assertStringContainsString('no está PROGRAMADO', $e->getMessage());
        }

        // Ausente sobre turno EN_CURSO: invalido.
        try {
            $this->service->marcarAusente((string) $turno['id'], 'u');
            self::fail('Debio lanzar ConflictException.');
        } catch (ConflictException $e) {
            self::assertStringContainsString('PROGRAMADO puede marcarse ausente', $e->getMessage());
        }
    }

    public function testCerrarYMarcarAusenteEnEstadosValidos(): void
    {
        $turno = $this->service->crear($this->datosTurno('2027-01-15 10:00:00', '2027-01-15 12:00:00'), 'u');
        $this->service->iniciar((string) $turno['id'], 'u');
        $cerrado = $this->service->cerrar((string) $turno['id'], 'u');
        self::assertSame('CERRADO', (string) $cerrado['estado']);

        $otro = $this->service->crear($this->datosTurno('2027-01-16 10:00:00', '2027-01-16 12:00:00'), 'u');
        $ausente = $this->service->marcarAusente((string) $otro['id'], 'u');
        self::assertSame('AUSENTE', (string) $ausente['estado']);
    }

    public function testEliminarSoloTurnosProgramados(): void
    {
        $turno = $this->service->crear($this->datosTurno('2027-01-15 10:00:00', '2027-01-15 12:00:00'), 'u');
        $this->service->eliminar((string) $turno['id'], 'u');
        self::assertSame(0, (int) $this->db->scalar('SELECT COUNT(*) FROM turnos'));

        $otro = $this->service->crear($this->datosTurno('2027-01-15 14:00:00', '2027-01-15 16:00:00'), 'u');
        $this->service->iniciar((string) $otro['id'], 'u');
        $this->expectException(ConflictException::class);
        $this->service->eliminar((string) $otro['id'], 'u');
    }

    // ==========================================================================
    // Asistencias
    // ==========================================================================

    public function testIniciarCreaAsistenciaDeEntradaAutomatica(): void
    {
        $turno = $this->service->crear($this->datosTurno('2027-01-15 10:00:00', '2027-01-15 12:00:00'), 'u');
        $this->service->iniciar((string) $turno['id'], 'u');

        $asistencia = $this->db->queryOne('SELECT * FROM asistencias WHERE turno_id = :id', ['id' => $turno['id']]);
        self::assertNotNull($asistencia);
        self::assertNull($asistencia['salida']);
        self::assertSame(0, (int) $asistencia['minutos_trabajados']);
        self::assertSame($this->usuario['id'], (string) $asistencia['usuario_id']);
    }

    public function testAsistenciaEntradaDuplicadaYSalidaConMinutosExactos(): void
    {
        $turno = $this->service->crear($this->datosTurno('2027-01-15 10:00:00', '2027-01-15 12:00:00'), 'u');
        $this->service->iniciar((string) $turno['id'], 'u');

        // Entrada manual con asistencia abierta: rechazada.
        try {
            $this->service->asistencia((string) $turno['id'], 'entrada', 'u');
            self::fail('Debio lanzar ConflictException.');
        } catch (ConflictException $e) {
            self::assertSame('Ya existe una asistencia abierta para este turno.', $e->getMessage());
        }

        // Salida 90 minutos despues de la entrada: minutos exactos.
        $this->db->execute(
            "UPDATE asistencias SET entrada = datetime('now', '-90 minutes') WHERE turno_id = :turno_id",
            ['turno_id' => $turno['id']]
        );
        $asistencia = $this->service->asistencia((string) $turno['id'], 'salida', 'u');
        self::assertSame(90, (int) $asistencia['minutos_trabajados']);
    }

    public function testAsistenciaSalidaSinAsistenciaAbiertaFalla(): void
    {
        $turno = $this->service->crear($this->datosTurno('2027-01-15 10:00:00', '2027-01-15 12:00:00'), 'u');
        $this->service->iniciar((string) $turno['id'], 'u');
        $this->service->asistencia((string) $turno['id'], 'salida', 'u');

        $this->expectException(ConflictException::class);
        $this->expectExceptionMessage('No hay una asistencia abierta');
        $this->service->asistencia((string) $turno['id'], 'salida', 'u');
    }

    public function testAsistenciaSoloEnTurnoEnCurso(): void
    {
        $turno = $this->service->crear($this->datosTurno('2027-01-15 10:00:00', '2027-01-15 12:00:00'), 'u');

        $this->expectException(ConflictException::class);
        $this->expectExceptionMessage('solo se registra en turnos EN_CURSO');
        $this->service->asistencia((string) $turno['id'], 'entrada', 'u');
    }

    // ==========================================================================
    // Configuración de propinas
    // ==========================================================================

    public function testConfigPorcentajesQueNoSumanCienFalla(): void
    {
        $this->expectException(ValidationException::class);
        $this->expectExceptionMessage('deben sumar exactamente 100');
        $this->service->actualizarConfigPropinas([
            'metodo' => 'IGUAL',
            'porcentaje_cocina' => '30.00',
            'porcentaje_servicio' => '60.00',
        ], 'u');
    }

    public function testConfigPorcentajeFueraDeRangoFalla(): void
    {
        $this->expectException(ValidationException::class);
        $this->expectExceptionMessage('entre 0 y 100');
        $this->service->actualizarConfigPropinas([
            'metodo' => 'IGUAL',
            'porcentaje_cocina' => '101.00',
            'porcentaje_servicio' => '-1.00',
        ], 'u');
    }

    public function testConfigMetodoInvalidoFalla(): void
    {
        $this->expectException(ValidationException::class);
        $this->service->actualizarConfigPropinas([
            'metodo' => 'OTRO',
            'porcentaje_cocina' => '0.00',
            'porcentaje_servicio' => '100.00',
        ], 'u');
    }

    public function testConfigUpsertMantieneUnaSolaActiva(): void
    {
        $this->expectException(NotFoundException::class);
        $this->service->configPropinas(); // sin config: 404

        $config = $this->service->actualizarConfigPropinas([
            'metodo' => 'IGUAL',
            'porcentaje_cocina' => '30.00',
            'porcentaje_servicio' => '70.00',
        ], 'u');
        self::assertSame('IGUAL', (string) $config['metodo']);

        $config2 = $this->service->actualizarConfigPropinas([
            'metodo' => 'POR_HORAS',
            'porcentaje_cocina' => '40.00',
            'porcentaje_servicio' => '60.00',
        ], 'u');
        self::assertSame('POR_HORAS', (string) $config2['metodo']);

        self::assertSame(1, (int) $this->db->scalar('SELECT COUNT(*) FROM configuracion_propinas'));
    }

    // ==========================================================================
    // Distribución de propinas
    // ==========================================================================

    /**
     * Prepara un turno CERRADO con participantes, ventas y propinas.
     *
     * @param array<int, array{usuario: array<string, mixed>, minutos: int, ventas: string, departamento?: string}> $participantes
     * @return array<string, mixed> Turno creado.
     */
    private function turnoConParticipantes(array $participantes, string $metodo, string $porcentajeCocina, string $propinasTotal): array
    {
        $turno = ModulosDbHelper::seedTurno($this->db, $this->usuario['id'], '2027-01-15 10:00:00', '2027-01-15 18:00:00', ['estado' => 'CERRADO']);
        ModulosDbHelper::seedConfigPropinas($this->db, $this->usuario['id'], [
            'metodo' => $metodo,
            'porcentaje_cocina' => $porcentajeCocina,
            'porcentaje_servicio' => bcsub('100.00', $porcentajeCocina, 2),
        ]);

        $participantesConUsuario = [];
        foreach ($participantes as $i => $spec) {
            $empleadoSobrescribir = [];
            if (isset($spec['departamento'])) {
                $departamento = ModulosDbHelper::seedDepartamento($this->db, ['nombre' => $spec['departamento']]);
                $empleadoSobrescribir['departamento_id'] = $departamento['id'];
            }
            $empleado = ModulosDbHelper::seedEmpleado($this->db, $empleadoSobrescribir);
            $usuario = ModulosDbHelper::seedUsuario($this->db, [
                'empleado_id' => $empleado['id'],
                'nombre_completo' => (string) $spec['usuario']['nombre_completo'],
            ]);
            // Entradas escalonadas: el ORDER BY entrada del repositorio es
            // determinista y el orden del desglose sigue el de $participantes.
            ModulosDbHelper::seedAsistencia(
                $this->db,
                (string) $turno['id'],
                (string) $usuario['id'],
                sprintf('2027-01-15 10:%02d:00', $i),
                [
                    'salida' => '2027-01-15 18:00:00',
                    'minutos_trabajados' => $spec['minutos'],
                ]
            );
            $participantesConUsuario[] = $spec + ['seed' => $usuario];
        }

        // Ventas dentro del rango del turno (10:00-18:00) y sus propinas:
        // el total de propinas repartido es exactamente $propinasTotal.
        $restante = Money::fromString($propinasTotal);
        $numeroVenta = 0;
        foreach ($participantesConUsuario as $i => $spec) {
            $numeroVenta++;
            $venta = ModulosDbHelper::seedVenta(
                $this->db,
                (string) $spec['seed']['id'],
                $spec['ventas'],
                sprintf('2027-01-15 1%d:00:00', $numeroVenta)
            );
            $montoPropina = $restante->divide('2');
            if ($i === count($participantesConUsuario) - 1) {
                $montoPropina = $restante; // el ultimo absorbe el residuo.
            }
            $restante = $restante->subtract($montoPropina);
            ModulosDbHelper::seedPropina($this->db, (string) $venta['id'], (string) $spec['seed']['id'], $montoPropina->amount());
        }

        // Una venta fuera del rango del turno: su propina NO cuenta.
        $fuera = ModulosDbHelper::seedVenta($this->db, (string) $this->usuario['id'], '500.00', '2027-01-15 23:00:00');
        ModulosDbHelper::seedPropina($this->db, (string) $fuera['id'], (string) $this->usuario['id'], '999.99');

        return $turno;
    }

    public function testDistribucionIgualSumaExactaAlTotal(): void
    {
        $turno = $this->turnoConParticipantes([
            ['usuario' => ['nombre_completo' => 'A'], 'minutos' => 0, 'ventas' => '100.00'],
            ['usuario' => ['nombre_completo' => 'B'], 'minutos' => 0, 'ventas' => '100.00'],
            ['usuario' => ['nombre_completo' => 'C'], 'minutos' => 0, 'ventas' => '100.00'],
        ], 'IGUAL', '0.00', '100.00');

        $distribucion = $this->service->propinasDistribucion((string) $turno['id']);

        self::assertSame('100.00', (string) $distribucion['total_propinas']);
        self::assertSame('IGUAL', (string) $distribucion['metodo']);
        self::assertSame([], $distribucion['cocina']);

        $suma = Money::zero();
        foreach ($distribucion['desglose'] as $fila) {
            $suma = $suma->add(Money::fromString((string) $fila['monto']));
        }
        self::assertTrue($suma->equals(Money::fromString('100.00')), 'La suma de partes debe ser EXACTA al total.');
        self::assertSame(['33.33', '33.33', '33.34'], array_column($distribucion['desglose'], 'monto'));
    }

    public function testDistribucionPorHorasCuadraAlCentavo(): void
    {
        $turno = $this->turnoConParticipantes([
            ['usuario' => ['nombre_completo' => 'A'], 'minutos' => 240, 'ventas' => '0.00'],
            ['usuario' => ['nombre_completo' => 'B'], 'minutos' => 120, 'ventas' => '0.00'],
            ['usuario' => ['nombre_completo' => 'C'], 'minutos' => 120, 'ventas' => '0.00'],
        ], 'POR_HORAS', '0.00', '10.00');

        $distribucion = $this->service->propinasDistribucion((string) $turno['id']);
        self::assertSame('10.00', (string) $distribucion['total_propinas']);

        // 240/480 = 50% -> 5.00; 120/480 = 25% -> 2.50 cada uno.
        self::assertSame(['5.00', '2.50', '2.50'], array_column($distribucion['desglose'], 'monto'));

        $suma = Money::zero();
        foreach ($distribucion['desglose'] as $fila) {
            $suma = $suma->add(Money::fromString((string) $fila['monto']));
        }
        self::assertTrue($suma->equals(Money::fromString('10.00')));
    }

    public function testDistribucionPorHorasResiduoAlUltimo(): void
    {
        // 3 x 1 minuto de 3 totales: 3.33, 3.33, 3.34 (el ultimo cuadra).
        $turno = $this->turnoConParticipantes([
            ['usuario' => ['nombre_completo' => 'A'], 'minutos' => 1, 'ventas' => '0.00'],
            ['usuario' => ['nombre_completo' => 'B'], 'minutos' => 1, 'ventas' => '0.00'],
            ['usuario' => ['nombre_completo' => 'C'], 'minutos' => 1, 'ventas' => '0.00'],
        ], 'POR_HORAS', '0.00', '10.00');

        $distribucion = $this->service->propinasDistribucion((string) $turno['id']);
        self::assertSame(['3.33', '3.33', '3.34'], array_column($distribucion['desglose'], 'monto'));
    }

    public function testDistribucionPorVentas(): void
    {
        $turno = $this->turnoConParticipantes([
            ['usuario' => ['nombre_completo' => 'A'], 'minutos' => 480, 'ventas' => '600.00'],
            ['usuario' => ['nombre_completo' => 'B'], 'minutos' => 480, 'ventas' => '400.00'],
            ['usuario' => ['nombre_completo' => 'C'], 'minutos' => 480, 'ventas' => '0.00'],
        ], 'POR_VENTAS', '0.00', '50.00');

        $distribucion = $this->service->propinasDistribucion((string) $turno['id']);
        // A: 60% de 50.00; B: 40%; C sin ventas: 0.00.
        self::assertSame(['30.00', '20.00', '0.00'], array_column($distribucion['desglose'], 'monto'));

        $suma = Money::zero();
        foreach ($distribucion['desglose'] as $fila) {
            $suma = $suma->add(Money::fromString((string) $fila['monto']));
        }
        self::assertTrue($suma->equals(Money::fromString('50.00')));
    }

    public function testDistribucionConCocinaYServicio(): void
    {
        $turno = $this->turnoConParticipantes([
            ['usuario' => ['nombre_completo' => 'Cocinero'], 'minutos' => 480, 'ventas' => '100.00', 'departamento' => 'Cocina'],
            ['usuario' => ['nombre_completo' => 'Mesero A'], 'minutos' => 480, 'ventas' => '100.00'],
            ['usuario' => ['nombre_completo' => 'Mesero B'], 'minutos' => 480, 'ventas' => '100.00'],
        ], 'IGUAL', '30.00', '200.00');

        $distribucion = $this->service->propinasDistribucion((string) $turno['id']);
        self::assertSame('30.00', (string) $distribucion['porcentaje_cocina']);

        // Cocina: 30% de 200.00 = 60.00 para el cocinero.
        self::assertCount(1, $distribucion['cocina']);
        self::assertSame('60.00', (string) $distribucion['cocina'][0]['monto']);

        // Servicio: 140.00 entre 2 = 70.00 cada uno.
        self::assertSame(['70.00', '70.00'], array_column($distribucion['desglose'], 'monto'));

        $total = Money::zero();
        foreach ([...$distribucion['desglose'], ...$distribucion['cocina']] as $fila) {
            $total = $total->add(Money::fromString((string) $fila['monto']));
        }
        self::assertTrue($total->equals(Money::fromString('200.00')));
    }

    public function testSinCocinaElPorcentajeVaAlServicio(): void
    {
        $turno = $this->turnoConParticipantes([
            ['usuario' => ['nombre_completo' => 'Mesero A'], 'minutos' => 480, 'ventas' => '100.00'],
            ['usuario' => ['nombre_completo' => 'Mesero B'], 'minutos' => 480, 'ventas' => '100.00'],
        ], 'IGUAL', '30.00', '200.00');

        $distribucion = $this->service->propinasDistribucion((string) $turno['id']);
        self::assertSame([], $distribucion['cocina']);
        // Todo el total (incluido el 30% de cocina) al pool de servicio.
        self::assertSame(['100.00', '100.00'], array_column($distribucion['desglose'], 'monto'));
    }

    public function testDistribucionSinConfigActivaLanza404(): void
    {
        $turno = ModulosDbHelper::seedTurno($this->db, $this->usuario['id'], '2027-01-15 10:00:00', '2027-01-15 18:00:00');

        $this->expectException(NotFoundException::class);
        $this->expectExceptionMessage('No existe una configuración de propinas activa.');
        $this->service->propinasDistribucion((string) $turno['id']);
    }

    public function testDistribucionTurnoInexistenteLanza404(): void
    {
        $this->expectException(NotFoundException::class);
        $this->service->propinasDistribucion('turno-inexistente-000000000');
    }

    public function testDistribucionDepartamentoCocinaConNombreCompuesto(): void
    {
        // 'Area de Cocina' debe considerarse cocina (coincidencia contiene).
        $turno = $this->turnoConParticipantes([
            ['usuario' => ['nombre_completo' => 'Cocinero'], 'minutos' => 480, 'ventas' => '100.00', 'departamento' => 'Área de Cocina'],
            ['usuario' => ['nombre_completo' => 'Mesero'], 'minutos' => 480, 'ventas' => '100.00'],
        ], 'IGUAL', '50.00', '100.00');

        $distribucion = $this->service->propinasDistribucion((string) $turno['id']);
        self::assertCount(1, $distribucion['cocina']);
        self::assertSame('50.00', (string) $distribucion['cocina'][0]['monto']);
        self::assertSame('50.00', (string) $distribucion['desglose'][0]['monto']);
    }

    public function testListarFiltraPorEstado(): void
    {
        $this->service->crear($this->datosTurno('2027-01-15 10:00:00', '2027-01-15 12:00:00'), 'u');
        $this->service->crear($this->datosTurno('2027-01-16 10:00:00', '2027-01-16 12:00:00'), 'u');

        $todos = $this->service->listar([]);
        self::assertSame(2, $todos['total']);

        $filtro = $this->service->listar(['estado' => 'PROGRAMADO']);
        self::assertSame(2, $filtro['total']);

        $this->expectException(ValidationException::class);
        $this->service->listar(['estado' => 'OTRO']);
    }
}
