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

namespace Cig\Modules\Turnos;

use Cig\Core\ConflictException;
use Cig\Core\Database\DatabaseInterface;
use Cig\Core\Money;
use Cig\Core\NotFoundException;
use Cig\Core\ValidationException;
use Cig\Modules\Usuarios\UsuariosRepository;
use Cig\Security\AuditLogger;
use function Cig\Core\now_utc;

/**
 * Reglas de negocio del módulo Turnos, asistencias y propinas.
 *
 * DECISIONES DOCUMENTADAS:
 *
 * 1. REGLA ANTI-MEDIANOCHE: hora_inicio y hora_fin son SIEMPRE timestamps
 *    completos ('YYYY-MM-DD HH:MM:SS'), nunca horas sueltas. Un turno que
 *    cruza la medianoche se expresa con su fecha real de fin (22:00 del dia
 *    1 -> 06:00 del dia 2); no hay magia de +24h.
 *
 * 2. TRASLAPES: un usuario no puede tener dos turnos PROGRAMADO/EN_CURSO
 *    solapados (nuevo.hora_inicio < t.hora_fin AND nuevo.hora_fin >
 *    t.hora_inicio). Turnos contiguos (fin == inicio del siguiente) SÍ se
 *    permiten.
 *
 * 3. TRANSICIONES: crear (PROGRAMADO), iniciar (-> EN_CURSO + asistencia de
 *    entrada automática), cerrar (-> CERRADO + salida y minutos trabajados),
 *    marcarAusente (PROGRAMADO -> AUSENTE; no aplica a turnos ya iniciados).
 *    Toda transición inválida lanza ConflictException.
 *
 * 4. ASISTENCIA MANUAL (endpoint /asistencia): entrada rechazada si ya hay
 *    una asistencia abierta; salida calcula minutos_trabajados con enteros
 *    de PHP (es tiempo, no monto: no rige Money/BCMath). Ambas exigen turno
 *    EN_CURSO.
 *
 * 5. PROPINAS: TODOS los montos se calculan con Money (BCMath). La suma de
 *    las partes es EXACTA al total: el residuo del reparto se asigna al
 *    último participante. Cocina = asistencias del turno de usuarios cuyo
 *    departamento se llama 'Cocina' (coincidencia ilike/contiene); si no hay
 *    personal de cocina, el porcentaje de cocina se suma al pool de servicio.
 *    Fallback documentado: POR_HORAS sin minutos registrados y POR_VENTAS
 *    sin ventas en el rango reparten IGUAL (si no, el dinero se perdería).
 *    El brief no filtra por estado de venta: las propinas de ventas anuladas
 *    se contabilizan si su registro existe (el flujo de anulación es dueño
 *    de retirarlas).
 */
final class TurnosService
{
    public function __construct(
        private readonly DatabaseInterface $db,
        private readonly TurnosRepository $repo,
        private readonly UsuariosRepository $usuarios,
        private readonly AuditLogger $audit
    ) {
    }

    /**
     * Listado paginado con filtros (usuario_id, estado, fecha).
     *
     * @param array<string, mixed> $params
     * @return array{data: array<int, array<string, mixed>>, total: int, pagina: int, por_pagina: int}
     */
    public function listar(array $params): array
    {
        $estado = trim((string) ($params['estado'] ?? ''));
        if ($estado !== '' && !in_array($estado, TurnosRepository::ESTADOS, true)) {
            throw new ValidationException(
                'El estado debe ser PROGRAMADO, EN_CURSO, CERRADO o AUSENTE.',
                ['estado' => ['El estado debe ser PROGRAMADO, EN_CURSO, CERRADO o AUSENTE.']]
            );
        }
        return $this->repo->buscar(
            $params,
            max(1, (int) ($params['pagina'] ?? 1)),
            max(1, (int) ($params['por_pagina'] ?? 20))
        );
    }

    /** Detalle con usuario_nombre. @return array<string, mixed> */
    public function ver(string $id): array
    {
        $turno = $this->repo->findConUsuario($id);
        if ($turno === null) {
            throw new NotFoundException('El turno indicado no existe.');
        }
        return $turno;
    }

    /**
     * Programa un turno (estado inicial PROGRAMADO).
     *
     * @param array<string, mixed> $datos
     * @return array<string, mixed>
     */
    public function crear(array $datos, string $usuarioId): array
    {
        $usuarioDestino = trim((string) ($datos['usuario_id'] ?? ''));
        $horaInicio = trim((string) ($datos['hora_inicio'] ?? ''));
        $horaFin = trim((string) ($datos['hora_fin'] ?? ''));

        $usuario = $this->usuarios->findSeguro($usuarioDestino);
        if ($usuario === null) {
            throw new ValidationException('El usuario indicado no existe.', ['usuario_id' => ['El usuario indicado no existe.']]);
        }
        if (!filter_var($usuario['activo'] ?? false, FILTER_VALIDATE_BOOL)) {
            throw new ValidationException('El usuario indicado está inactivo.', ['usuario_id' => ['El usuario indicado está inactivo.']]);
        }
        $this->validarRango($horaInicio, $horaFin);
        $this->validarTraslapes($usuarioDestino, $horaInicio, $horaFin, null);

        $id = $this->db->transactional(function () use ($datos, $usuarioDestino, $horaInicio, $horaFin): string {
            return $this->repo->insert([
                'usuario_id' => $usuarioDestino,
                'fecha' => $this->normalizarFecha((string) ($datos['fecha'] ?? substr($horaInicio, 0, 10))),
                'hora_inicio' => $horaInicio,
                'hora_fin' => $horaFin,
                'estado' => 'PROGRAMADO',
                'notas' => $this->opcional($datos, 'notas'),
            ]);
        });

        $turno = $this->repo->findConUsuario($id);
        $this->audit->log('CREAR', 'turnos', $id, null, $turno);
        return $turno ?? [];
    }

    /**
     * Actualización parcial. Cambios de horario/usuario solo con turno
     * PROGRAMADO; notas se pueden editar siempre.
     *
     * @param array<string, mixed> $datos
     * @return array<string, mixed>
     */
    public function actualizar(string $id, array $datos, string $usuarioId): array
    {
        $turno = $this->repo->findOrFail($id);

        $cambios = [];
        $tocaHorario = false;

        if (array_key_exists('notas', $datos)) {
            $cambios['notas'] = $this->opcional($datos, 'notas');
        }
        foreach (['usuario_id', 'fecha', 'hora_inicio', 'hora_fin'] as $campo) {
            if (array_key_exists($campo, $datos)) {
                $cambios[$campo] = trim((string) $datos[$campo]);
                $tocaHorario = true;
            }
        }
        if ($tocaHorario && (string) $turno['estado'] !== 'PROGRAMADO') {
            throw new ConflictException(
                sprintf('Solo se puede reprogramar un turno PROGRAMADO (estado actual: %s).', (string) $turno['estado'])
            );
        }

        if ($tocaHorario) {
            $usuarioDestino = (string) ($cambios['usuario_id'] ?? $turno['usuario_id']);
            $horaInicio = (string) ($cambios['hora_inicio'] ?? $turno['hora_inicio']);
            $horaFin = (string) ($cambios['hora_fin'] ?? $turno['hora_fin']);

            $usuario = $this->usuarios->findSeguro($usuarioDestino);
            if ($usuario === null || !filter_var($usuario['activo'] ?? false, FILTER_VALIDATE_BOOL)) {
                throw new ValidationException('El usuario indicado no existe o está inactivo.', ['usuario_id' => ['El usuario indicado no existe o está inactivo.']]);
            }
            $this->validarRango($horaInicio, $horaFin);
            $this->validarTraslapes($usuarioDestino, $horaInicio, $horaFin, $id);

            $cambios['usuario_id'] = $usuarioDestino;
            $cambios['hora_inicio'] = $horaInicio;
            $cambios['hora_fin'] = $horaFin;
            if (isset($cambios['fecha'])) {
                $cambios['fecha'] = $this->normalizarFecha($cambios['fecha']);
            }
        }

        if ($cambios === []) {
            return $this->ver($id);
        }

        $this->repo->update($id, $cambios);
        $actualizado = $this->repo->findConUsuario($id);
        $this->audit->log('ACTUALIZAR', 'turnos', $id, $turno, $actualizado);
        return $actualizado ?? [];
    }

    /**
     * Elimina un turno. Solo PROGRAMADO (uno iniciado/cerrado tiene
     * asistencias que preservar).
     */
    public function eliminar(string $id, string $usuarioId): void
    {
        $turno = $this->repo->findOrFail($id);
        if ((string) $turno['estado'] !== 'PROGRAMADO') {
            throw new ConflictException(
                sprintf('Solo se puede eliminar un turno PROGRAMADO (estado actual: %s).', (string) $turno['estado'])
            );
        }
        $this->db->transactional(function () use ($id): void {
            // asistencias del turno (un turno PROGRAMADO no tiene, pero la
            // limpieza explícita es portable a los tres drivers).
            $this->db->execute(
                'DELETE FROM ' . $this->db->quoteIdentifier('asistencias') . ' WHERE turno_id = :turno_id',
                ['turno_id' => $id]
            );
            $this->repo->delete($id);
        });
        $this->audit->log('ELIMINAR', 'turnos', $id, $turno, null);
    }

    /**
     * Inicia el turno: PROGRAMADO -> EN_CURSO + asistencia de entrada
     * automática para el usuario asignado.
     */
    public function iniciar(string $id, string $usuarioId): array
    {
        $turno = $this->repo->findOrFail($id);
        if ((string) $turno['estado'] !== 'PROGRAMADO') {
            throw new ConflictException(
                sprintf('El turno no está PROGRAMADO (estado actual: %s).', (string) $turno['estado'])
            );
        }

        $ahora = now_utc();
        $this->db->transactional(function () use ($id, $turno, $ahora): void {
            $this->repo->asistenciaInsert([
                'turno_id' => $id,
                'usuario_id' => (string) $turno['usuario_id'],
                'entrada' => $ahora,
                'salida' => null,
                'minutos_trabajados' => 0,
            ]);
            $this->repo->cambiarEstado($id, 'EN_CURSO');
        });

        $this->audit->log('INICIAR', 'turnos', $id, ['estado' => 'PROGRAMADO'], ['estado' => 'EN_CURSO', 'entrada' => $ahora]);
        return $this->ver($id);
    }

    /**
     * Cierra el turno: EN_CURSO -> CERRADO + salida de la asistencia abierta
     * y minutos trabajados (enteros de PHP: es tiempo, no monto).
     */
    public function cerrar(string $id, string $usuarioId): array
    {
        $turno = $this->repo->findOrFail($id);
        if ((string) $turno['estado'] !== 'EN_CURSO') {
            throw new ConflictException(
                sprintf('El turno no está EN_CURSO (estado actual: %s).', (string) $turno['estado'])
            );
        }
        $asistencia = $this->repo->asistenciaAbierta($id);
        if ($asistencia === null) {
            throw new ConflictException('No hay una asistencia abierta para este turno.');
        }

        $salida = now_utc();
        $minutos = self::minutosEntre((string) $asistencia['entrada'], $salida);

        $this->db->transactional(function () use ($id, $asistencia, $salida, $minutos): void {
            $this->repo->asistenciaUpdate((string) $asistencia['id'], [
                'salida' => $salida,
                'minutos_trabajados' => $minutos,
            ]);
            $this->repo->cambiarEstado($id, 'CERRADO');
        });

        $this->audit->log('CERRAR', 'turnos', $id, ['estado' => 'EN_CURSO'], [
            'estado' => 'CERRADO',
            'minutos_trabajados' => $minutos,
        ]);
        return $this->ver($id);
    }

    /**
     * Marca ausencia: PROGRAMADO -> AUSENTE. Un turno ya iniciado no puede
     * ausentarse (debe cerrarse).
     */
    public function marcarAusente(string $id, string $usuarioId): array
    {
        $turno = $this->repo->findOrFail($id);
        if ((string) $turno['estado'] !== 'PROGRAMADO') {
            throw new ConflictException(
                sprintf('Solo un turno PROGRAMADO puede marcarse ausente (estado actual: %s).', (string) $turno['estado'])
            );
        }
        $this->repo->cambiarEstado($id, 'AUSENTE');
        $this->audit->log('AUSENTE', 'turnos', $id, ['estado' => 'PROGRAMADO'], ['estado' => 'AUSENTE']);
        return $this->ver($id);
    }

    /**
     * Asistencia manual: 'entrada' abre asistencia (si no hay una abierta),
     * 'salida' la cierra calculando minutos trabajados. Ambas exigen turno
     * EN_CURSO.
     *
     * @return array<string, mixed> Asistencia resultante.
     */
    public function asistencia(string $id, string $accion, string $usuarioId): array
    {
        $turno = $this->repo->findOrFail($id);
        if ((string) $turno['estado'] !== 'EN_CURSO') {
            throw new ConflictException(
                sprintf('La asistencia solo se registra en turnos EN_CURSO (estado actual: %s).', (string) $turno['estado'])
            );
        }

        $ahora = now_utc();
        if ($accion === 'entrada') {
            if ($this->repo->asistenciaAbierta($id) !== null) {
                throw new ConflictException('Ya existe una asistencia abierta para este turno.');
            }
            $asistenciaId = $this->repo->asistenciaInsert([
                'turno_id' => $id,
                'usuario_id' => (string) $turno['usuario_id'],
                'entrada' => $ahora,
                'salida' => null,
                'minutos_trabajados' => 0,
            ]);
            $this->audit->log('ASISTENCIA_ENTRADA', 'turnos', $id, null, ['entrada' => $ahora]);
            return ['id' => $asistenciaId, 'turno_id' => $id, 'entrada' => $ahora, 'salida' => null, 'minutos_trabajados' => 0];
        }

        $asistencia = $this->repo->asistenciaAbierta($id);
        if ($asistencia === null) {
            throw new ConflictException('No hay una asistencia abierta para este turno.');
        }
        $minutos = self::minutosEntre((string) $asistencia['entrada'], $ahora);
        $this->repo->asistenciaUpdate((string) $asistencia['id'], [
            'salida' => $ahora,
            'minutos_trabajados' => $minutos,
        ]);
        $this->audit->log('ASISTENCIA_SALIDA', 'turnos', $id, null, ['salida' => $ahora, 'minutos_trabajados' => $minutos]);
        return [
            'id' => (string) $asistencia['id'],
            'turno_id' => $id,
            'entrada' => (string) $asistencia['entrada'],
            'salida' => $ahora,
            'minutos_trabajados' => $minutos,
        ];
    }

    // ==========================================================================
    // Configuración de propinas
    // ==========================================================================

    /**
     * Configuración de propinas activa.
     *
     * @return array<string, mixed>
     */
    public function configPropinas(): array
    {
        $config = $this->repo->configActiva();
        if ($config === null) {
            throw new NotFoundException('No existe una configuración de propinas activa.');
        }
        return $config;
    }

    /**
     * Upsert de la configuración activa: valida metodo, porcentajes 0-100 y
     * cocina + servicio = 100.00 exactos.
     *
     * @param array<string, mixed> $datos
     * @return array<string, mixed>
     */
    public function actualizarConfigPropinas(array $datos, string $usuarioId): array
    {
        $metodo = strtoupper(trim((string) ($datos['metodo'] ?? '')));
        if (!in_array($metodo, ['IGUAL', 'POR_HORAS', 'POR_VENTAS'], true)) {
            throw new ValidationException(
                'El método de distribución debe ser IGUAL, POR_HORAS o POR_VENTAS.',
                ['metodo' => ['El método de distribución debe ser IGUAL, POR_HORAS o POR_VENTAS.']]
            );
        }
        $cocina = trim((string) ($datos['porcentaje_cocina'] ?? ''));
        $servicio = trim((string) ($datos['porcentaje_servicio'] ?? ''));
        if ($cocina === '' || $servicio === '' || !is_numeric($cocina) || !is_numeric($servicio)) {
            throw new ValidationException(
                'Los porcentajes de cocina y servicio son obligatorios y numéricos.',
                ['porcentaje_cocina' => ['El porcentaje de cocina es obligatorio y numérico.'],
                    'porcentaje_servicio' => ['El porcentaje de servicio es obligatorio y numérico.']]
            );
        }
        // Comparaciones con bccomp: exactitud de 2 decimales (DECIMAL(5,2)).
        $cocina = bcadd($cocina, '0', 2);
        $servicio = bcadd($servicio, '0', 2);
        if (bccomp($cocina, '0.00', 2) < 0 || bccomp($cocina, '100.00', 2) > 0
            || bccomp($servicio, '0.00', 2) < 0 || bccomp($servicio, '100.00', 2) > 0
        ) {
            throw new ValidationException(
                'Los porcentajes deben estar entre 0 y 100.',
                ['porcentaje_cocina' => ['El porcentaje debe estar entre 0 y 100.'],
                    'porcentaje_servicio' => ['El porcentaje debe estar entre 0 y 100.']]
            );
        }
        if (bccomp(bcadd($cocina, $servicio, 2), '100.00', 2) !== 0) {
            throw new ValidationException(
                'Los porcentajes de cocina y servicio deben sumar exactamente 100.',
                ['porcentaje_servicio' => ['Los porcentajes de cocina y servicio deben sumar exactamente 100.']]
            );
        }

        $anterior = $this->repo->configActiva();
        if ($anterior === null) {
            $id = $this->repo->configInsert([
                'metodo' => $metodo,
                'activo' => 1,
                'porcentaje_cocina' => $cocina,
                'porcentaje_servicio' => $servicio,
                'usuario_id' => $usuarioId,
            ]);
        } else {
            $id = (string) $anterior['id'];
            $this->repo->configUpdate($id, [
                'metodo' => $metodo,
                'porcentaje_cocina' => $cocina,
                'porcentaje_servicio' => $servicio,
                'usuario_id' => $usuarioId,
            ]);
        }

        $actual = $this->repo->configActiva() ?? [];
        $this->audit->log(
            'CAMBIO_CONFIG_PROPINAS',
            'configuracion_propinas',
            $metodo,
            $anterior,
            $actual
        );
        return $actual;
    }

    // ==========================================================================
    // Distribución de propinas del turno
    // ==========================================================================

    /**
     * Distribución de propinas del turno según la configuración activa.
     *
     * @return array<string, mixed> {total_propinas, metodo, desglose, cocina, porcentaje_cocina}
     */
    public function propinasDistribucion(string $turnoId): array
    {
        $turno = $this->repo->findOrFail($turnoId);
        $config = $this->repo->configActiva();
        if ($config === null) {
            throw new NotFoundException('No existe una configuración de propinas activa.');
        }

        $metodo = (string) $config['metodo'];
        $porcentajeCocina = (string) $config['porcentaje_cocina'];

        // Total de propinas: suma con Money de las propinas de las ventas del
        // rango del turno (el SUM del motor degradaría los centavos).
        $total = Money::zero();
        foreach ($this->repo->propinasDelTurno((string) $turno['hora_inicio'], (string) $turno['hora_fin']) as $fila) {
            $total = $total->add(Money::fromString((string) $fila['monto']));
        }

        // Participantes: asistencias del turno. Cocina = departamento que se
        // llama 'Cocina' (coincidencia contiene/ilike); el resto es servicio.
        $cocina = [];
        $servicio = [];
        foreach ($this->repo->asistenciasDelTurno($turnoId) as $asistencia) {
            if (mb_stripos((string) ($asistencia['departamento_nombre'] ?? ''), 'cocina') !== false) {
                $cocina[] = $asistencia;
            } else {
                $servicio[] = $asistencia;
            }
        }

        $parteCocina = $total->percentage($porcentajeCocina);
        if ($cocina === []) {
            // Sin personal de cocina: su porcentaje va al pool de servicio.
            $parteServicio = $total;
            $desgloseCocina = [];
        } else {
            $parteServicio = $total->subtract($parteCocina);
            $desgloseCocina = $this->distribuir($parteCocina, $cocina, $metodo, (array) $turno);
        }
        $desglose = $this->distribuir($parteServicio, $servicio, $metodo, (array) $turno);

        return [
            'total_propinas' => $total->amount(),
            'metodo' => $metodo,
            'desglose' => $desglose,
            'cocina' => $desgloseCocina,
            'porcentaje_cocina' => $porcentajeCocina,
        ];
    }

    // ==========================================================================
    // Privados
    // ==========================================================================

    /**
     * Reparte $monto entre $participantes con el método dado. La suma de las
     * partes es EXACTA a $monto: el residuo del redondeo va al último.
     *
     * @param Money $monto                 Total a repartir.
     * @param array<int, array<string, mixed>> $participantes Asistencias con usuario_id, nombre y minutos.
     * @param array<string, mixed> $turno  Turno (rango para POR_VENTAS).
     * @return array<int, array<string, mixed>> Filas {usuario_id, nombre, monto, detalle}.
     */
    private function distribuir(Money $monto, array $participantes, string $metodo, array $turno): array
    {
        if ($participantes === []) {
            return [];
        }
        $n = count($participantes);

        $pesos = [];
        $detalleBase = '';
        if ($metodo === 'POR_HORAS') {
            $totalMinutos = 0;
            foreach ($participantes as $p) {
                $totalMinutos += max(0, (int) ($p['minutos_trabajados'] ?? 0)); // tiempo: enteros PHP.
            }
            if ($totalMinutos > 0) {
                foreach ($participantes as $i => $p) {
                    $pesos[$i] = bcdiv((string) max(0, (int) ($p['minutos_trabajados'] ?? 0)), (string) $totalMinutos, 6);
                }
                $detalleBase = 'minutos';
            } else {
                $metodo = 'IGUAL'; // fallback documentado (decisión 5).
            }
        }
        if ($metodo === 'POR_VENTAS') {
            $ventasPorUsuario = [];
            $totalVentas = Money::zero();
            foreach ($this->repo->ventasPorUsuarioEnRango((string) $turno['hora_inicio'], (string) $turno['hora_fin']) as $venta) {
                $montoVenta = Money::fromString((string) $venta['monto_total']);
                $clave = (string) $venta['usuario_id'];
                $ventasPorUsuario[$clave] = ($ventasPorUsuario[$clave] ?? Money::zero())->add($montoVenta);
                $totalVentas = $totalVentas->add($montoVenta);
            }
            if ($totalVentas->isPositive()) {
                foreach ($participantes as $i => $p) {
                    $ventasUsuario = $ventasPorUsuario[(string) $p['usuario_id']] ?? Money::zero();
                    $pesos[$i] = bcdiv($ventasUsuario->amount(), $totalVentas->amount(), 6);
                }
                $detalleBase = 'ventas';
            } else {
                $metodo = 'IGUAL'; // fallback documentado (decisión 5).
            }
        }

        // Montos por participante + acumulado para cuadrar el último.
        $montos = [];
        $acumulado = Money::zero();
        foreach (array_keys($participantes) as $i) {
            $montoParte = $metodo === 'IGUAL'
                ? $monto->divide((string) $n)
                : $monto->multiply((string) ($pesos[$i] ?? '0'));
            $montos[$i] = $montoParte;
            $acumulado = $acumulado->add($montoParte);
        }
        // Cuadre EXACTO: el último participante absorbe el residuo.
        $ultimo = array_key_last($montos);
        $montos[$ultimo] = $montos[$ultimo]->add($monto->subtract($acumulado));

        $filas = [];
        foreach ($participantes as $i => $p) {
            $filas[] = [
                'usuario_id' => (string) $p['usuario_id'],
                'nombre' => (string) ($p['nombre_completo'] ?? ''),
                'monto' => $montos[$i]->amount(),
                'detalle' => $this->detalleDistribucion($metodo, $detalleBase, $n, $p),
            ];
        }
        return $filas;
    }

    /**
     * Texto descriptivo de cada parte del reparto.
     *
     * @param array<string, mixed> $participante
     */
    private function detalleDistribucion(string $metodo, string $detalleBase, int $n, array $participante): string
    {
        if ($metodo === 'IGUAL') {
            return sprintf('Reparto igual: 1 de %d asistencias.', $n);
        }
        if ($detalleBase === 'minutos') {
            return sprintf(
                'Proporcional a horas: %d minutos trabajados.',
                max(0, (int) ($participante['minutos_trabajados'] ?? 0))
            );
        }
        return 'Proporcional a las ventas registradas en el rango del turno.';
    }

    /**
     * Valida que hora_fin > hora_inicio (timestamps completos, regla
     * anti-medianoche: sin horas sueltas ni cruces mágicos).
     */
    private function validarRango(string $horaInicio, string $horaFin): void
    {
        if ($horaInicio === '' || $horaFin === '') {
            throw new ValidationException('Las horas del turno son obligatorias.', [
                'hora_inicio' => ['La hora de inicio es obligatoria.'],
                'hora_fin' => ['La hora de fin es obligatoria.'],
            ]);
        }
        if (strtotime($horaInicio) === false || strtotime($horaFin) === false) {
            throw new ValidationException('Las horas del turno no son válidas.', [
                'hora_inicio' => ['La hora de inicio no es un timestamp válido.'],
                'hora_fin' => ['La hora de fin no es un timestamp válido.'],
            ]);
        }
        if (strtotime($horaFin) <= strtotime($horaInicio)) {
            throw new ValidationException('La hora de fin debe ser posterior a la hora de inicio.', [
                'hora_fin' => ['La hora de fin debe ser posterior a la hora de inicio.'],
            ]);
        }
    }

    /**
     * Valida traslapes contra turnos PROGRAMADO/EN_CURSO del usuario
     * (excluyendo el propio en actualizaciones).
     */
    private function validarTraslapes(string $usuarioId, string $horaInicio, string $horaFin, ?string $excluirId): void
    {
        $traslapes = $this->repo->traslapes($usuarioId, $horaInicio, $horaFin, $excluirId);
        if ($traslapes !== []) {
            $conflicto = $traslapes[0];
            throw new ConflictException(sprintf(
                'El usuario ya tiene un turno que se traslapa en ese horario (turno %s de %s a %s).',
                (string) ($conflicto['id'] ?? ''),
                (string) ($conflicto['hora_inicio'] ?? ''),
                (string) ($conflicto['hora_fin'] ?? '')
            ));
        }
    }

    /** Normaliza 'Y-m-d' a timestamp de BD ('Y-m-d 00:00:00'). */
    private function normalizarFecha(string $fecha): string
    {
        $fecha = trim($fecha);
        if ($fecha === '') {
            return now_utc();
        }
        return strlen($fecha) === 10 ? $fecha . ' 00:00:00' : $fecha;
    }

    /**
     * Minutos entre dos timestamps 'Y-m-d H:i:s' con enteros de PHP
     * (tiempo, no monto: no rige la regla de BCMath).
     */
    private static function minutosEntre(string $desde, string $hasta): int
    {
        $diferencia = strtotime($hasta) - strtotime($desde);
        return max(0, intdiv((int) $diferencia, 60));
    }

    /**
     * Valor opcional: null cuando viene ausente o vacío.
     *
     * @param array<string, mixed> $datos
     */
    private function opcional(array $datos, string $campo): mixed
    {
        $valor = $datos[$campo] ?? null;
        if ($valor === null) {
            return null;
        }
        return is_string($valor) && trim($valor) === '' ? null : $valor;
    }
}
