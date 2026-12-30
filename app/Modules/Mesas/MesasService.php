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

namespace Cig\Modules\Mesas;

use Cig\Core\ConflictException;
use Cig\Core\Config;
use Cig\Core\Database\DatabaseInterface;
use Cig\Core\ValidationException;
use Cig\Security\AuditLogger;
use function Cig\Core\now_utc;

/**
 * Reglas de negocio del módulo Mesas y Reservas.
 *
 * DECISIONES DOCUMENTADAS:
 *
 * 1. MAPA DE MESAS: GET /api/mesas devuelve el listado COMPLETO activo
 *    agrupado por zona (sin paginación: son pocas filas).
 *
 * 2. COMENSALES: cada POST inserta una fila en comensales (fotografía del
 *    conteo); el conteo actual de una mesa es la ÚLTIMA fila registrada
 *    (registrado_en DESC LIMIT 1), no la suma acumulada.
 *
 * 3. BORRADOS LÓGICOS: zonas y mesas no se borran físicamente (activo = 0):
 *    preservan la integridad histórica de ventas/reservas. Una zona con
 *    mesas activas o una mesa OCUPADA no se pueden dar de baja.
 *
 * 4. RESERVAS: al crear una reserva con mesa(s) NO se cambia el estado de
 *    las mesas automáticamente: el anfitrión las marca (OCUPADA al sentar o
 *    RESERVADA al confirmar la llegada) con POST /api/mesas/{id}/estado.
 *
 * 5. CONFLICTOS DE OCUPACIÓN: dos reservas CONFIRMADAs de la misma mesa
 *    chocan cuando comparten la misma FECHA y la diferencia absoluta de
 *    horas es menor que app.reserva_duracion_minutos (90 por defecto).
 *    Reservas a 2+ horas de distancia no chocan.
 *
 * 6. LIBERACIÓN DE MESA: al pasar una reserva a un estado terminal
 *    (CANCELADA, COMPLETADA o NO_PRESENTADO) toda mesa de la reserva cuyo
 *    estado sea RESERVADA vuelve a DISPONIBLE (solo se toca RESERVADA; la
 *    decisión de liberar OCUPADAs pertenece al anfitrión). Transiciones
 *    cerradas: solo CONFIRMADA puede cambiar de estado.
 *
 * 7. N:M: 'mesas' (array) vincula cada mesa vía reserva_mesa; 'mesa_id'
 *    (singular) es compatibilidad y equivale a una mesa. Con una sola mesa
 *    se llena además reservas.mesa_id (columna de compatibilidad del
 *    esquema); con varias queda null y la verdad vive en reserva_mesa.
 */
final class MesasService
{
    public function __construct(
        private readonly DatabaseInterface $db,
        private readonly MesasRepository $repo,
        private readonly Config $config,
        private readonly AuditLogger $audit
    ) {
    }

    // ==========================================================================
    // Zonas
    // ==========================================================================

    /** @return array<int, array<string, mixed>> */
    public function listarZonas(): array
    {
        return $this->repo->zonas();
    }

    /**
     * @param array<string, mixed> $datos
     * @return array<string, mixed>
     */
    public function crearZona(array $datos, string $usuarioId): array
    {
        $nombre = trim((string) ($datos['nombre'] ?? ''));
        if ($nombre === '') {
            throw new ValidationException('El nombre de la zona es obligatorio.', ['nombre' => ['El campo nombre es obligatorio.']]);
        }
        if ($this->repo->zonaPorNombre($nombre) !== null) {
            throw new ConflictException('Ya existe una zona con ese nombre.');
        }
        $orden = (int) ($datos['orden'] ?? 0);

        $id = $this->repo->zonaInsert([
            'nombre' => $nombre,
            'descripcion' => $this->opcional($datos, 'descripcion'),
            'activo' => 1,
            'orden' => $orden,
        ]);
        $zona = $this->repo->zonaFindOrFail($id);
        $this->audit->log('CREAR', 'zonas_mesa', $id, null, $zona);
        return $zona;
    }

    /**
     * @param array<string, mixed> $datos
     * @return array<string, mixed>
     */
    public function actualizarZona(string $id, array $datos, string $usuarioId): array
    {
        $zona = $this->repo->zonaFindOrFail($id);

        $cambios = [];
        foreach (['nombre', 'descripcion'] as $campo) {
            if (array_key_exists($campo, $datos)) {
                $cambios[$campo] = $datos[$campo];
            }
        }
        if (array_key_exists('orden', $datos)) {
            $cambios['orden'] = (int) $datos['orden'];
        }
        if (array_key_exists('activo', $datos)) {
            $cambios['activo'] = filter_var($datos['activo'], FILTER_VALIDATE_BOOL) ? 1 : 0;
        }
        if (isset($cambios['nombre'])) {
            $nombre = trim((string) $cambios['nombre']);
            if ($nombre === '') {
                throw new ValidationException('El nombre de la zona es obligatorio.', ['nombre' => ['El campo nombre es obligatorio.']]);
            }
            $duplicada = $this->repo->zonaPorNombre($nombre);
            if ($duplicada !== null && (string) $duplicada['id'] !== $id) {
                throw new ConflictException('Ya existe una zona con ese nombre.');
            }
        }
        if ($cambios === []) {
            return $zona;
        }

        $this->repo->zonaUpdate($id, $cambios);
        $actualizada = $this->repo->zonaFindOrFail($id);
        $this->audit->log('ACTUALIZAR', 'zonas_mesa', $id, $zona, $actualizada);
        return $actualizada;
    }

    /** Baja lógica de zona: rechazada si aún tiene mesas activas. */
    public function eliminarZona(string $id, string $usuarioId): void
    {
        $zona = $this->repo->zonaFindOrFail($id);
        if ($this->repo->countMesasActivasPorZona($id) > 0) {
            throw new ConflictException('La zona tiene mesas activas asociadas; dé de baja las mesas primero.');
        }
        $this->repo->zonaUpdate($id, ['activo' => 0]);
        $this->audit->log('ELIMINAR', 'zonas_mesa', $id, $zona, ['activo' => 0]);
    }

    // ==========================================================================
    // Mesas
    // ==========================================================================

    /**
     * Mapa de mesas agrupado por zona (listado completo activo).
     *
     * @return array<int, array<string, mixed>> [{'zona': ..., 'mesas': [...]}]
     */
    public function mapaMesas(): array
    {
        $mesasPorZona = [];
        foreach ($this->repo->mesasActivas() as $mesa) {
            $mesasPorZona[(string) $mesa['zona_id']][] = $mesa;
        }

        $mapa = [];
        foreach ($this->repo->zonas() as $zona) {
            $mapa[] = [
                'zona' => [
                    'id' => (string) $zona['id'],
                    'nombre' => (string) $zona['nombre'],
                    'descripcion' => $zona['descripcion'] ?? null,
                    'orden' => (int) $zona['orden'],
                ],
                'mesas' => $mesasPorZona[(string) $zona['id']] ?? [],
            ];
        }
        return $mapa;
    }

    /** @return array<string, mixed> */
    public function verMesa(string $id): array
    {
        $mesa = $this->repo->mesaFindOrFail($id);
        $mesa['comensales'] = $this->repo->comensalesActuales($id);
        return $mesa;
    }

    /**
     * @param array<string, mixed> $datos
     * @return array<string, mixed>
     */
    public function crearMesa(array $datos, string $usuarioId): array
    {
        $etiqueta = trim((string) ($datos['etiqueta'] ?? ''));
        $zonaId = trim((string) ($datos['zona_id'] ?? ''));
        $capacidad = (int) ($datos['capacidad'] ?? 0);

        if ($etiqueta === '') {
            throw new ValidationException('La etiqueta de la mesa es obligatoria.', ['etiqueta' => ['El campo etiqueta es obligatorio.']]);
        }
        if ($capacidad < 1 || $capacidad > 50) {
            throw new ValidationException('La capacidad debe ser un entero entre 1 y 50.', ['capacidad' => ['La capacidad debe ser un entero entre 1 y 50.']]);
        }
        if ($this->repo->zonaFind($zonaId) === null) {
            throw new ValidationException('La zona indicada no existe.', ['zona_id' => ['La zona indicada no existe.']]);
        }
        if ($this->repo->mesaPorEtiqueta($etiqueta) !== null) {
            throw new ConflictException('Ya existe una mesa con esa etiqueta.');
        }

        $id = $this->repo->insert([
            'zona_id' => $zonaId,
            'etiqueta' => $etiqueta,
            'capacidad' => $capacidad,
            'estado' => 'DISPONIBLE',
            'activo' => 1,
            'notas' => $this->opcional($datos, 'notas'),
        ]);
        $mesa = $this->repo->mesaFindOrFail($id);
        $this->audit->log('CREAR', 'mesas', $id, null, $mesa);
        return $mesa;
    }

    /**
     * @param array<string, mixed> $datos
     * @return array<string, mixed>
     */
    public function actualizarMesa(string $id, array $datos, string $usuarioId): array
    {
        $mesa = $this->repo->mesaFindOrFail($id);

        $cambios = [];
        if (array_key_exists('etiqueta', $datos)) {
            $etiqueta = trim((string) $datos['etiqueta']);
            if ($etiqueta === '') {
                throw new ValidationException('La etiqueta de la mesa es obligatoria.', ['etiqueta' => ['El campo etiqueta es obligatorio.']]);
            }
            $duplicada = $this->repo->mesaPorEtiqueta($etiqueta);
            if ($duplicada !== null && (string) $duplicada['id'] !== $id) {
                throw new ConflictException('Ya existe una mesa con esa etiqueta.');
            }
            $cambios['etiqueta'] = $etiqueta;
        }
        if (array_key_exists('zona_id', $datos)) {
            $zonaId = trim((string) $datos['zona_id']);
            if ($this->repo->zonaFind($zonaId) === null) {
                throw new ValidationException('La zona indicada no existe.', ['zona_id' => ['La zona indicada no existe.']]);
            }
            $cambios['zona_id'] = $zonaId;
        }
        if (array_key_exists('capacidad', $datos)) {
            $capacidad = (int) $datos['capacidad'];
            if ($capacidad < 1 || $capacidad > 50) {
                throw new ValidationException('La capacidad debe ser un entero entre 1 y 50.', ['capacidad' => ['La capacidad debe ser un entero entre 1 y 50.']]);
            }
            $cambios['capacidad'] = $capacidad;
        }
        if (array_key_exists('notas', $datos)) {
            $cambios['notas'] = $datos['notas'];
        }
        if (array_key_exists('activo', $datos)) {
            $cambios['activo'] = filter_var($datos['activo'], FILTER_VALIDATE_BOOL) ? 1 : 0;
        }
        if ($cambios === []) {
            return $this->verMesa($id);
        }

        $this->repo->update($id, $cambios);
        $this->audit->log('ACTUALIZAR', 'mesas', $id, $mesa, $this->repo->mesaFind($id));
        return $this->verMesa($id);
    }

    /** Baja lógica de mesa: rechazada si está OCUPADA. */
    public function eliminarMesa(string $id, string $usuarioId): void
    {
        $mesa = $this->repo->mesaFindOrFail($id);
        if ((string) $mesa['estado'] === 'OCUPADA') {
            throw new ConflictException('No se puede eliminar una mesa ocupada.');
        }
        $this->repo->update($id, ['activo' => 0]);
        $this->audit->log('ELIMINAR', 'mesas', $id, $mesa, ['activo' => 0]);
    }

    /**
     * Cambio de estado de mesa (delega en el contrato §7 del Repository,
     * que valida y audita).
     */
    public function cambiarEstado(string $mesaId, string $estado): void
    {
        $this->repo->cambiarEstado($mesaId, $estado);
    }

    // ==========================================================================
    // Comensales
    // ==========================================================================

    /**
     * Registra el conteo de comensales de una mesa (nueva fila, auditada).
     */
    public function registrarComensales(string $mesaId, int $cantidad, string $usuarioId): void
    {
        $this->repo->mesaFindOrFail($mesaId);
        if ($cantidad < 1) {
            throw new ValidationException('La cantidad de comensales debe ser al menos 1.', ['cantidad' => ['La cantidad de comensales debe ser al menos 1.']]);
        }
        $this->repo->comensalesInsert(['mesa_id' => $mesaId, 'cantidad' => $cantidad]);
        $this->audit->log('REGISTRAR_COMENSALES', 'mesas', $mesaId, null, ['cantidad' => $cantidad]);
    }

    /** Conteo actual de comensales (última fila registrada). */
    public function comensalesActuales(string $mesaId): array
    {
        $this->repo->mesaFindOrFail($mesaId);
        return ['mesa_id' => $mesaId, 'cantidad' => $this->repo->comensalesActuales($mesaId)];
    }

    // ==========================================================================
    // Reservas
    // ==========================================================================

    /**
     * Listado de reservas con sus mesas (ids).
     *
     * @return array<int, array<string, mixed>>
     */
    public function listarReservas(?string $estado = null): array
    {
        if ($estado !== null && !in_array($estado, ['CONFIRMADA', 'CANCELADA', 'COMPLETADA', 'NO_PRESENTADO'], true)) {
            throw new ValidationException(
                'El estado de reserva debe ser CONFIRMADA, CANCELADA, COMPLETADA o NO_PRESENTADO.',
                ['estado' => ['El estado de reserva no es válido.']]
            );
        }
        return $this->repo->reservas($estado);
    }

    /** @return array<string, mixed> */
    public function verReserva(string $id): array
    {
        return $this->repo->reservaFindOrFail($id);
    }

    /**
     * Crea una reserva. Ver decisiones 4-7 de la clase.
     *
     * @param array<string, mixed> $datos
     * @return array<string, mixed>
     */
    public function crearReserva(array $datos, string $usuarioId): array
    {
        $nombreCliente = trim((string) ($datos['nombre_cliente'] ?? ''));
        $comensales = (int) ($datos['comensales'] ?? 0);
        $fechaHora = $this->normalizarTimestamp((string) ($datos['fecha_hora'] ?? ''));

        if ($nombreCliente === '') {
            throw new ValidationException('El nombre del cliente es obligatorio.', ['nombre_cliente' => ['El campo nombre_cliente es obligatorio.']]);
        }
        if ($comensales < 1) {
            throw new ValidationException('La reserva requiere al menos 1 comensal.', ['comensales' => ['La reserva requiere al menos 1 comensal.']]);
        }
        if ($fechaHora === '' || strtotime($fechaHora) === false) {
            throw new ValidationException('La fecha y hora de la reserva no es válida.', ['fecha_hora' => ['La fecha y hora no es válida.']]);
        }
        if (strtotime($fechaHora) < strtotime(now_utc())) {
            throw new ValidationException('La reserva debe ser para un momento futuro.', ['fecha_hora' => ['La reserva debe ser para un momento futuro.']]);
        }

        // Mesas: 'mesas' (array) o 'mesa_id' (compatibilidad).
        $mesasIds = [];
        if (array_key_exists('mesas', $datos) && is_array($datos['mesas']) && $datos['mesas'] !== []) {
            foreach ($datos['mesas'] as $mesaId) {
                $mesasIds[] = (string) $mesaId;
            }
        } elseif (isset($datos['mesa_id']) && trim((string) $datos['mesa_id']) !== '') {
            $mesasIds[] = trim((string) $datos['mesa_id']);
        }
        $mesasIds = array_values(array_unique($mesasIds));

        $mesas = [];
        foreach ($mesasIds as $mesaId) {
            $mesa = $this->repo->mesaFind($mesaId);
            if ($mesa === null || !filter_var($mesa['activo'] ?? false, FILTER_VALIDATE_BOOL)) {
                throw new ValidationException('La mesa indicada no existe o está inactiva.', ['mesas' => ['La mesa indicada no existe o está inactiva.']]);
            }
            if ($comensales > (int) $mesa['capacidad']) {
                throw new ConflictException(sprintf(
                    'La mesa %s tiene capacidad para %d comensales.',
                    (string) $mesa['etiqueta'],
                    (int) $mesa['capacidad']
                ));
            }
            $this->validarTraslapeReserva($mesaId, $fechaHora, null);
            $mesas[] = $mesa;
        }

        $reservaId = $this->db->transactional(function () use ($datos, $nombreCliente, $comensales, $fechaHora, $mesas, $usuarioId): string {
            $id = $this->repo->reservaInsert([
                'numero_reserva' => $this->repo->siguienteNumeroReserva(),
                'mesa_id' => $mesas === [] ? null : (string) $mesas[0]['id'],
                'nombre_cliente' => $nombreCliente,
                'telefono_cliente' => $this->opcional($datos, 'telefono_cliente'),
                'comensales' => $comensales,
                'fecha_hora' => $fechaHora,
                'estado' => 'CONFIRMADA',
                'notas' => $this->opcional($datos, 'notas'),
                'usuario_id' => $usuarioId,
            ]);
            foreach ($mesas as $mesa) {
                $this->repo->vincularMesa($id, (string) $mesa['id']);
            }
            return $id;
        });

        // Decisión 4: NO se cambia el estado de las mesas aquí; el anfitrión
        // las marca al llegar con POST /api/mesas/{id}/estado.
        $reserva = $this->repo->reservaFindOrFail($reservaId);
        $this->audit->log('CREAR', 'reservas', $reservaId, null, $reserva);
        return $reserva;
    }

    /**
     * Actualización parcial de una reserva CONFIRMADA (horario, comensales,
     * mesas, datos del cliente). Revalida capacidad y traslapes.
     *
     * @param array<string, mixed> $datos
     * @return array<string, mixed>
     */
    public function actualizarReserva(string $id, array $datos, string $usuarioId): array
    {
        $reserva = $this->repo->reservaFindOrFail($id);
        if ((string) $reserva['estado'] !== 'CONFIRMADA') {
            throw new ConflictException('Solo se pueden modificar reservas confirmadas.');
        }

        $cambios = [];
        if (array_key_exists('nombre_cliente', $datos)) {
            $nombre = trim((string) $datos['nombre_cliente']);
            if ($nombre === '') {
                throw new ValidationException('El nombre del cliente es obligatorio.', ['nombre_cliente' => ['El campo nombre_cliente es obligatorio.']]);
            }
            $cambios['nombre_cliente'] = $nombre;
        }
        if (array_key_exists('telefono_cliente', $datos)) {
            $cambios['telefono_cliente'] = $this->opcional($datos, 'telefono_cliente');
        }
        if (array_key_exists('notas', $datos)) {
            $cambios['notas'] = $this->opcional($datos, 'notas');
        }
        if (array_key_exists('comensales', $datos)) {
            $comensales = (int) $datos['comensales'];
            if ($comensales < 1) {
                throw new ValidationException('La reserva requiere al menos 1 comensal.', ['comensales' => ['La reserva requiere al menos 1 comensal.']]);
            }
            $cambios['comensales'] = $comensales;
        }

        $tocaHorario = false;
        if (array_key_exists('fecha_hora', $datos)) {
            $fechaHora = $this->normalizarTimestamp((string) $datos['fecha_hora']);
            if ($fechaHora === '' || strtotime($fechaHora) === false) {
                throw new ValidationException('La fecha y hora de la reserva no es válida.', ['fecha_hora' => ['La fecha y hora no es válida.']]);
            }
            if (strtotime($fechaHora) < strtotime(now_utc())) {
                throw new ValidationException('La reserva debe ser para un momento futuro.', ['fecha_hora' => ['La reserva debe ser para un momento futuro.']]);
            }
            $cambios['fecha_hora'] = $fechaHora;
            $tocaHorario = true;
        }

        $mesas = null;
        if (array_key_exists('mesas', $datos) || array_key_exists('mesa_id', $datos)) {
            $mesasIds = [];
            if (isset($datos['mesas']) && is_array($datos['mesas']) && $datos['mesas'] !== []) {
                foreach ($datos['mesas'] as $mesaId) {
                    $mesasIds[] = (string) $mesaId;
                }
            } elseif (isset($datos['mesa_id']) && trim((string) $datos['mesa_id']) !== '') {
                $mesasIds[] = trim((string) $datos['mesa_id']);
            }
            $mesasIds = array_values(array_unique($mesasIds));
            $mesas = [];
            $comensalesFinal = (int) ($cambios['comensales'] ?? $reserva['comensales']);
            foreach ($mesasIds as $mesaId) {
                $mesa = $this->repo->mesaFind($mesaId);
                if ($mesa === null || !filter_var($mesa['activo'] ?? false, FILTER_VALIDATE_BOOL)) {
                    throw new ValidationException('La mesa indicada no existe o está inactiva.', ['mesas' => ['La mesa indicada no existe o está inactiva.']]);
                }
                if ($comensalesFinal > (int) $mesa['capacidad']) {
                    throw new ConflictException(sprintf(
                        'La mesa %s tiene capacidad para %d comensales.',
                        (string) $mesa['etiqueta'],
                        (int) $mesa['capacidad']
                    ));
                }
                $mesas[] = $mesa;
            }
        }

        // Revalidar traslapes cuando cambian horario o mesas.
        $fechaFinal = (string) ($cambios['fecha_hora'] ?? $reserva['fecha_hora']);
        $mesasAValidar = $mesas === null
            ? array_map(static fn (string $mid): array => ['id' => $mid], $reserva['mesas'] === [] && $reserva['mesa_id'] !== null ? [(string) $reserva['mesa_id']] : $reserva['mesas'])
            : $mesas;
        if ($tocaHorario || $mesas !== null) {
            foreach ($mesasAValidar as $mesa) {
                $this->validarTraslapeReserva((string) $mesa['id'], $fechaFinal, $id);
            }
        }

        $this->db->transactional(function () use ($id, $cambios, $mesas): void {
            if ($mesas !== null) {
                // Re-vincular las mesas de la reserva (N:M).
                $this->db->execute(
                    'DELETE FROM ' . $this->db->quoteIdentifier('reserva_mesa') . ' WHERE reserva_id = :reserva_id',
                    ['reserva_id' => $id]
                );
                foreach ($mesas as $mesa) {
                    $this->repo->vincularMesa($id, (string) $mesa['id']);
                }
                // Columna de compatibilidad: la primera mesa o null.
                $cambios['mesa_id'] = $mesas === [] ? null : (string) $mesas[0]['id'];
            }
            if ($cambios !== []) {
                $this->repo->reservaUpdate($id, $cambios);
            }
        });

        $actualizada = $this->repo->reservaFindOrFail($id);
        $this->audit->log('ACTUALIZAR', 'reservas', $id, $reserva, $actualizada);
        return $actualizada;
    }

    /**
     * Elimina físicamente una reserva (con sus vínculos N:M). La auditoría
     * conserva el estado previo.
     */
    public function eliminarReserva(string $id, string $usuarioId): void
    {
        $reserva = $this->repo->reservaFindOrFail($id);
        $this->db->transactional(function () use ($id): void {
            $this->repo->reservaDelete($id);
        });
        $this->audit->log('ELIMINAR', 'reservas', $id, $reserva, null);
    }

    /**
     * Transición de estado cerrada: CONFIRMADA -> CANCELADA | COMPLETADA |
     * NO_PRESENTADO. Libera las mesas RESERVADAs de la reserva (decisión 6).
     */
    public function cambiarEstadoReserva(string $id, string $estado, string $usuarioId): array
    {
        if (!in_array($estado, ['CANCELADA', 'COMPLETADA', 'NO_PRESENTADO'], true)) {
            throw new ValidationException(
                'El estado de reserva debe ser CANCELADA, COMPLETADA o NO_PRESENTADO.',
                ['estado' => ['El estado de reserva no es válido.']]
            );
        }
        $reserva = $this->repo->reservaFindOrFail($id);
        if ((string) $reserva['estado'] !== 'CONFIRMADA') {
            throw new ConflictException('Solo se pueden modificar reservas confirmadas.');
        }

        $this->db->transactional(function () use ($id, $estado, $reserva): void {
            $this->repo->reservaUpdate($id, ['estado' => $estado]);
            // Liberación (decisión 6): solo mesas en estado RESERVADA.
            $mesasIds = $reserva['mesas'] !== []
                ? $reserva['mesas']
                : ($reserva['mesa_id'] !== null ? [(string) $reserva['mesa_id']] : []);
            foreach ($mesasIds as $mesaId) {
                $mesa = $this->repo->mesaFind((string) $mesaId);
                if ($mesa !== null && (string) $mesa['estado'] === 'RESERVADA') {
                    $this->repo->cambiarEstado((string) $mesaId, 'DISPONIBLE'); // audita por contrato §7.
                }
            }
        });

        $this->audit->log(
            'CAMBIO_ESTADO',
            'reservas',
            $id,
            ['estado' => (string) $reserva['estado']],
            ['estado' => $estado]
        );
        return $this->repo->reservaFindOrFail($id);
    }

    // ==========================================================================
    // Privados
    // ==========================================================================

    /**
     * Traslape de ocupación (decisión 5): misma FECHA y diferencia absoluta
     * de horas menor que app.reserva_duracion_minutos contra otra reserva
     * CONFIRMADA de la misma mesa.
     */
    private function validarTraslapeReserva(string $mesaId, string $fechaHora, ?string $excluirReservaId): void
    {
        $duracionMinutos = (int) $this->config->get('app.reserva_duracion_minutos', 90);
        $fechaNueva = strtotime($fechaHora);

        foreach ($this->repo->reservasConfirmadasPorMesa($mesaId) as $reserva) {
            if ($excluirReservaId !== null && (string) $reserva['id'] === $excluirReservaId) {
                continue;
            }
            $fechaExistente = strtotime((string) $reserva['fecha_hora']);
            $mismoDia = date('Y-m-d', $fechaNueva) === date('Y-m-d', $fechaExistente);
            // Diferencia en minutos: tiempo, no monto (enteros de PHP).
            $diferenciaMinutos = intdiv(abs($fechaNueva - $fechaExistente), 60);
            if ($mismoDia && $diferenciaMinutos < $duracionMinutos) {
                throw new ConflictException('La mesa ya tiene una reserva confirmada en ese horario.');
            }
        }
    }

    /** Normaliza 'Y-m-d H:i' a 'Y-m-d H:i:00'; completa timestamp de BD. */
    private function normalizarTimestamp(string $valor): string
    {
        $valor = trim($valor);
        if ($valor === '') {
            return '';
        }
        if (strlen($valor) === 16) {
            $valor .= ':00';
        }
        return $valor;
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
