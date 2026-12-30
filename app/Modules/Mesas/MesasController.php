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

use Cig\Core\Request;
use Cig\Core\Response;
use Cig\Core\ValidationException;
use Cig\Security\Validator;

/**
 * Endpoints HTTP del módulo Mesas y Reservas (mapa de rutas de
 * DEVELOPMENT.md seccion 5). Incluye los endpoints de reservas porque el
 * módulo es dueño del dominio Mesas/Reservas.
 */
final class MesasController
{
    public function __construct(private readonly MesasService $service)
    {
    }

    // ==========================================================================
    // Zonas
    // ==========================================================================

    /** GET /api/mesas/zonas. */
    public function zonasIndex(Request $req, array $params): Response
    {
        return Response::json(['data' => $this->service->listarZonas()]);
    }

    /** POST /api/mesas/zonas. */
    public function zonasStore(Request $req, array $params): Response
    {
        $validador = Validator::make($req->body(), self::reglasZona());
        if ($validador->fails()) {
            throw new ValidationException('Datos de entrada inválidos.', $validador->errors());
        }
        $zona = $this->service->crearZona($validador->validated(), self::usuarioId());
        return Response::json(['data' => $zona, 'mensaje' => 'Zona creada correctamente.'], 201);
    }

    /** PUT /api/mesas/zonas/{id}. */
    public function zonasUpdate(Request $req, array $params): Response
    {
        $reglas = self::reglasZona(false);
        $reglas['activo'] = 'boolean';
        $validador = Validator::make($req->body(), $reglas);
        if ($validador->fails()) {
            throw new ValidationException('Datos de entrada inválidos.', $validador->errors());
        }
        $zona = $this->service->actualizarZona((string) $params['id'], $validador->validated(), self::usuarioId());
        return Response::json(['data' => $zona]);
    }

    /** DELETE /api/mesas/zonas/{id}. */
    public function zonasDestroy(Request $req, array $params): Response
    {
        $id = (string) $params['id'];
        $this->service->eliminarZona($id, self::usuarioId());
        return Response::json(['data' => ['id' => $id, 'eliminado' => true]]);
    }

    // ==========================================================================
    // Mesas
    // ==========================================================================

    /** GET /api/mesas: mapa agrupado por zona (listado completo activo). */
    public function index(Request $req, array $params): Response
    {
        return Response::json(['data' => $this->service->mapaMesas()]);
    }

    /** POST /api/mesas. */
    public function store(Request $req, array $params): Response
    {
        $validador = Validator::make($req->body(), self::reglasMesa());
        if ($validador->fails()) {
            throw new ValidationException('Datos de entrada inválidos.', $validador->errors());
        }
        $mesa = $this->service->crearMesa($validador->validated(), self::usuarioId());
        return Response::json(['data' => $mesa, 'mensaje' => 'Mesa creada correctamente.'], 201);
    }

    /** GET /api/mesas/{id}. */
    public function show(Request $req, array $params): Response
    {
        return Response::json(['data' => $this->service->verMesa((string) $params['id'])]);
    }

    /** PUT /api/mesas/{id}. */
    public function update(Request $req, array $params): Response
    {
        $validador = Validator::make($req->body(), self::reglasMesa(false));
        if ($validador->fails()) {
            throw new ValidationException('Datos de entrada inválidos.', $validador->errors());
        }
        $mesa = $this->service->actualizarMesa((string) $params['id'], $validador->validated(), self::usuarioId());
        return Response::json(['data' => $mesa]);
    }

    /** DELETE /api/mesas/{id}: baja lógica. */
    public function destroy(Request $req, array $params): Response
    {
        $id = (string) $params['id'];
        $this->service->eliminarMesa($id, self::usuarioId());
        return Response::json(['data' => ['id' => $id, 'eliminado' => true]]);
    }

    /** POST /api/mesas/{id}/estado {estado}. */
    public function estado(Request $req, array $params): Response
    {
        $id = (string) $params['id'];
        $validador = Validator::make($req->body(), [
            'estado' => 'required|in:' . implode(',', MesasRepository::ESTADOS_MESA),
        ]);
        if ($validador->fails()) {
            throw new ValidationException('Datos de entrada inválidos.', $validador->errors());
        }
        $this->service->cambiarEstado($id, (string) $validador->validated()['estado']);
        return Response::json([
            'data' => ['id' => $id, 'estado' => (string) $validador->validated()['estado']],
            'mensaje' => 'Estado de mesa actualizado.',
        ]);
    }

    // ==========================================================================
    // Comensales
    // ==========================================================================

    /** POST /api/mesas/{id}/comensales {cantidad}. */
    public function comensales(Request $req, array $params): Response
    {
        $id = (string) $params['id'];
        $validador = Validator::make($req->body(), ['cantidad' => 'required|integer|min:1']);
        if ($validador->fails()) {
            throw new ValidationException('Datos de entrada inválidos.', $validador->errors());
        }
        $this->service->registrarComensales($id, (int) $validador->validated()['cantidad'], self::usuarioId());
        return Response::json([
            'data' => ['mesa_id' => $id, 'cantidad' => (int) $validador->validated()['cantidad']],
            'mensaje' => 'Comensales registrados.',
        ], 201);
    }

    /** GET /api/mesas/{id}/comensales: conteo actual (última fila). */
    public function comensalesShow(Request $req, array $params): Response
    {
        return Response::json(['data' => $this->service->comensalesActuales((string) $params['id'])]);
    }

    // ==========================================================================
    // Reservas
    // ==========================================================================

    /** GET /api/reservas?estado=. */
    public function reservasIndex(Request $req, array $params): Response
    {
        $estado = trim((string) $req->queryParam('estado', ''));
        return Response::json(['data' => $this->service->listarReservas($estado === '' ? null : $estado)]);
    }

    /** POST /api/reservas. */
    public function reservasStore(Request $req, array $params): Response
    {
        $validador = Validator::make($req->body(), [
            'nombre_cliente' => 'required|max:255',
            'telefono_cliente' => 'max:255',
            'comensales' => 'required|integer|min:1',
            'fecha_hora' => 'required|date',
            'mesa_id' => 'max:24',
            'notas' => 'max:2000',
        ]);
        if ($validador->fails()) {
            throw new ValidationException('Datos de entrada inválidos.', $validador->errors());
        }
        $cuerpo = $req->body();
        $datos = $validador->validated();
        // 'mesas' (array) no tiene regla de Validator: se valida en el service.
        if (array_key_exists('mesas', $cuerpo) && is_array($cuerpo['mesas'])) {
            $datos['mesas'] = $cuerpo['mesas'];
        }
        $reserva = $this->service->crearReserva($datos, self::usuarioId());
        return Response::json(['data' => $reserva, 'mensaje' => 'Reserva creada correctamente.'], 201);
    }

    /** GET /api/reservas/{id}. */
    public function reservasShow(Request $req, array $params): Response
    {
        return Response::json(['data' => $this->service->verReserva((string) $params['id'])]);
    }

    /** PUT /api/reservas/{id}: solo reservas CONFIRMADA. */
    public function reservasUpdate(Request $req, array $params): Response
    {
        $validador = Validator::make($req->body(), [
            'nombre_cliente' => 'max:255',
            'telefono_cliente' => 'max:255',
            'comensales' => 'integer|min:1',
            'fecha_hora' => 'date',
            'mesa_id' => 'max:24',
            'notas' => 'max:2000',
        ]);
        if ($validador->fails()) {
            throw new ValidationException('Datos de entrada inválidos.', $validador->errors());
        }
        $cuerpo = $req->body();
        $datos = $validador->validated();
        if (array_key_exists('mesas', $cuerpo) && is_array($cuerpo['mesas'])) {
            $datos['mesas'] = $cuerpo['mesas'];
        }
        $reserva = $this->service->actualizarReserva((string) $params['id'], $datos, self::usuarioId());
        return Response::json(['data' => $reserva]);
    }

    /** DELETE /api/reservas/{id}. */
    public function reservasDestroy(Request $req, array $params): Response
    {
        $id = (string) $params['id'];
        $this->service->eliminarReserva($id, self::usuarioId());
        return Response::json(['data' => ['id' => $id, 'eliminado' => true]]);
    }

    /** POST /api/reservas/{id}/estado {estado}. */
    public function reservasEstado(Request $req, array $params): Response
    {
        $id = (string) $params['id'];
        $validador = Validator::make($req->body(), [
            'estado' => 'required|in:CANCELADA,COMPLETADA,NO_PRESENTADO',
        ]);
        if ($validador->fails()) {
            throw new ValidationException('Datos de entrada inválidos.', $validador->errors());
        }
        $reserva = $this->service->cambiarEstadoReserva($id, (string) $validador->validated()['estado'], self::usuarioId());
        return Response::json(['data' => $reserva, 'mensaje' => 'Estado de reserva actualizado.']);
    }

    // ==========================================================================
    // Privados
    // ==========================================================================

    /**
     * Reglas de zona.
     *
     * @return array<string, string>
     */
    private static function reglasZona(bool $creacion = true): array
    {
        return [
            'nombre' => $creacion ? 'required|max:255' : 'max:255',
            'descripcion' => 'max:1000',
            'orden' => 'integer',
        ];
    }

    /**
     * Reglas de mesa.
     *
     * @return array<string, string>
     */
    private static function reglasMesa(bool $creacion = true): array
    {
        $requerido = static fn (string $reglas): string => $creacion ? 'required|' . $reglas : $reglas;
        return [
            'etiqueta' => $requerido('max:255'),
            'zona_id' => $requerido('max:24'),
            'capacidad' => $requerido('integer|min:1|max:50'),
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
