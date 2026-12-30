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

use Cig\Core\Request;
use Cig\Core\Response;
use Cig\Core\ValidationException;
use Cig\Security\Validator;

/**
 * Endpoints HTTP del módulo Turnos (mapa de rutas de DEVELOPMENT.md seccion 5).
 *
 * Acciones de estado como POST explícitos (§5 no define un endpoint genérico
 * de transición para turnos): iniciar/cerrar/marcar ausente se exponen como
 * /api/turnos/{id}/iniciar, /cerrar y /marcar-ausente, además del endpoint
 * de asistencia del brief.
 */
final class TurnosController
{
    public function __construct(private readonly TurnosService $service)
    {
    }

    /** GET /api/turnos: listado paginado con filtros. */
    public function index(Request $req, array $params): Response
    {
        return Response::json($this->service->listar($req->query()));
    }

    /** POST /api/turnos: programa un turno. */
    public function store(Request $req, array $params): Response
    {
        $validador = Validator::make($req->body(), self::reglasTurno());
        if ($validador->fails()) {
            throw new ValidationException('Datos de entrada inválidos.', $validador->errors());
        }
        $turno = $this->service->crear($validador->validated(), self::usuarioId());
        return Response::json(['data' => $turno, 'mensaje' => 'Turno programado correctamente.'], 201);
    }

    /** GET /api/turnos/{id}. */
    public function show(Request $req, array $params): Response
    {
        return Response::json(['data' => $this->service->ver((string) $params['id'])]);
    }

    /** PUT /api/turnos/{id}: actualización parcial. */
    public function update(Request $req, array $params): Response
    {
        $id = (string) $params['id'];
        $validador = Validator::make($req->body(), self::reglasTurno(false));
        if ($validador->fails()) {
            throw new ValidationException('Datos de entrada inválidos.', $validador->errors());
        }
        $turno = $this->service->actualizar($id, $validador->validated(), self::usuarioId());
        return Response::json(['data' => $turno]);
    }

    /** DELETE /api/turnos/{id}: solo turnos PROGRAMADO. */
    public function destroy(Request $req, array $params): Response
    {
        $id = (string) $params['id'];
        $this->service->eliminar($id, self::usuarioId());
        return Response::json(['data' => ['id' => $id, 'eliminado' => true]]);
    }

    /** POST /api/turnos/{id}/iniciar: PROGRAMADO -> EN_CURSO + asistencia. */
    public function iniciar(Request $req, array $params): Response
    {
        $turno = $this->service->iniciar((string) $params['id'], self::usuarioId());
        return Response::json(['data' => $turno, 'mensaje' => 'Turno iniciado.']);
    }

    /** POST /api/turnos/{id}/cerrar: EN_CURSO -> CERRADO + minutos. */
    public function cerrar(Request $req, array $params): Response
    {
        $turno = $this->service->cerrar((string) $params['id'], self::usuarioId());
        return Response::json(['data' => $turno, 'mensaje' => 'Turno cerrado.']);
    }

    /** POST /api/turnos/{id}/marcar-ausente: PROGRAMADO -> AUSENTE. */
    public function marcarAusente(Request $req, array $params): Response
    {
        $turno = $this->service->marcarAusente((string) $params['id'], self::usuarioId());
        return Response::json(['data' => $turno, 'mensaje' => 'Turno marcado como ausente.']);
    }

    /** POST /api/turnos/{id}/asistencia {accion: 'entrada'|'salida'}. */
    public function asistencia(Request $req, array $params): Response
    {
        $validador = Validator::make($req->body(), ['accion' => 'required|in:entrada,salida']);
        if ($validador->fails()) {
            throw new ValidationException('Datos de entrada inválidos.', $validador->errors());
        }
        $datos = $validador->validated();
        $asistencia = $this->service->asistencia((string) $params['id'], (string) $datos['accion'], self::usuarioId());
        return Response::json(['data' => $asistencia, 'mensaje' => 'Asistencia registrada.']);
    }

    /** GET /api/turnos/propinas/config. */
    public function configIndex(Request $req, array $params): Response
    {
        return Response::json(['data' => $this->service->configPropinas()]);
    }

    /** PUT /api/turnos/propinas/config: upsert de la configuración activa. */
    public function configUpdate(Request $req, array $params): Response
    {
        $validador = Validator::make($req->body(), [
            'metodo' => 'required|in:IGUAL,POR_HORAS,POR_VENTAS',
            'porcentaje_cocina' => 'required|numeric|min:0|max:100',
            'porcentaje_servicio' => 'required|numeric|min:0|max:100',
        ]);
        if ($validador->fails()) {
            throw new ValidationException('Datos de entrada inválidos.', $validador->errors());
        }
        $config = $this->service->actualizarConfigPropinas($validador->validated(), self::usuarioId());
        return Response::json(['data' => $config]);
    }

    /** GET /api/turnos/propinas/distribucion?turno_id=. */
    public function distribucion(Request $req, array $params): Response
    {
        $turnoId = trim((string) $req->queryParam('turno_id', ''));
        if ($turnoId === '') {
            throw new ValidationException(
                'El parámetro turno_id es obligatorio.',
                ['turno_id' => ['El parámetro turno_id es obligatorio.']]
            );
        }
        return Response::json(['data' => $this->service->propinasDistribucion($turnoId)]);
    }

    // ==========================================================================
    // Privados
    // ==========================================================================

    /**
     * Reglas del turno (requeridas en creación, opcionales en actualización).
     *
     * @return array<string, string>
     */
    private static function reglasTurno(bool $creacion = true): array
    {
        $requerido = static fn (string $reglas): string => $creacion ? 'required|' . $reglas : $reglas;
        return [
            'usuario_id' => $requerido('max:24'),
            'fecha' => 'date',
            'hora_inicio' => $requerido('date'),
            'hora_fin' => $requerido('date'),
            'notas' => 'max:2000',
        ];
    }

    /** Usuario autenticado de la sesión (auditoría de escrituras). */
    private static function usuarioId(): string
    {
        $id = $_SESSION['usuario']['id'] ?? null;
        return is_string($id) && $id !== '' ? $id : 'SISTEMA';
    }
}
