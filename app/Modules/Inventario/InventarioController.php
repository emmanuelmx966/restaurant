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

namespace Cig\Modules\Inventario;

use Cig\Core\HttpException;
use Cig\Core\Request;
use Cig\Core\Response;
use Cig\Security\Validator;
use function Cig\Core\new_id;

/**
 * Endpoints HTTP del módulo Inventario (DEVELOPMENT.md seccion 5, prefijo
 * /api/inventario). Valida la entrada con Cig\Security\Validator y responde
 * JSON segun el contrato de respuestas de la API (ver CatalogoController).
 *
 * Matriz de la seccion 4: Inventario es R/E para ADMIN y GERENTE, R para
 * CAJERO, COCINA e INVITADO_AUDITORIA; esa logica vive en el middleware de
 * las rutas, no aqui.
 */
final class InventarioController
{
    public function __construct(private readonly InventarioService $inventario)
    {
    }

    // ==========================================================================
    // ALMACENES: GET|POST /api/inventario/almacenes, GET|PUT|DELETE .../{id}
    // ==========================================================================

    public function indexAlmacenes(Request $req, array $params): Response
    {
        return Response::json(['data' => $this->inventario->almacenes()]);
    }

    public function storeAlmacen(Request $req, array $params): Response
    {
        $validador = Validator::make($req->body(), [
            'codigo' => 'required|max:20',
            'nombre' => 'required|max:100',
            'descripcion' => 'max_bytes:500',
        ]);
        if ($validador->fails()) {
            return self::invalido($validador->errors());
        }
        try {
            $id = $this->inventario->crearAlmacen($validador->validated());
        } catch (HttpException $e) {
            return self::error($e);
        }
        return Response::json([
            'data' => ['id' => $id] + $validador->validated(),
            'mensaje' => 'Almacén creado correctamente.',
        ], 201);
    }

    public function showAlmacen(Request $req, array $params): Response
    {
        try {
            return Response::json(['data' => $this->inventario->almacen((string) $params['id'])]);
        } catch (HttpException $e) {
            return self::error($e);
        }
    }

    public function updateAlmacen(Request $req, array $params): Response
    {
        $validador = Validator::make($req->body(), [
            'codigo' => 'max:20',
            'nombre' => 'max:100',
            'descripcion' => 'max_bytes:500',
        ]);
        if ($validador->fails()) {
            return self::invalido($validador->errors());
        }
        try {
            $this->inventario->actualizarAlmacen((string) $params['id'], $validador->validated());
        } catch (HttpException $e) {
            return self::error($e);
        }
        return Response::json(['data' => ['id' => (string) $params['id']] + $validador->validated()]);
    }

    public function destroyAlmacen(Request $req, array $params): Response
    {
        try {
            $this->inventario->eliminarAlmacen((string) $params['id']);
        } catch (HttpException $e) {
            return self::error($e);
        }
        return Response::json(['data' => ['id' => (string) $params['id'], 'eliminado' => true]]);
    }

    // ==========================================================================
    // EXISTENCIAS: GET /api/inventario/existencias
    // ==========================================================================

    public function existencias(Request $req, array $params): Response
    {
        $almacenId = $req->queryParam('almacen_id');
        $soloBajoStock = in_array(
            (string) $req->queryParam('bajo_stock', ''),
            ['1', 'true'],
            true
        );
        try {
            $datos = $soloBajoStock
                ? $this->inventario->bajoStock()
                : $this->inventario->existencias(is_string($almacenId) && $almacenId !== '' ? $almacenId : null);
        } catch (HttpException $e) {
            return self::error($e);
        }
        return Response::json(['data' => $datos]);
    }

    // ==========================================================================
    // MOVIMIENTOS: GET|POST /api/inventario/movimientos
    // ==========================================================================

    public function indexMovimientos(Request $req, array $params): Response
    {
        $filtros = [
            'producto_id' => $req->queryParam('producto_id'),
            'tipo' => $req->queryParam('tipo'),
            'referencia_tipo' => $req->queryParam('referencia_tipo'),
            'fecha_desde' => $req->queryParam('fecha_desde'),
            'fecha_hasta' => $req->queryParam('fecha_hasta'),
        ];
        $filtros = array_filter($filtros, static function (mixed $valor): bool {
            return $valor !== null && $valor !== '';
        });
        $pagina = (int) $req->queryParam('pagina', 1);
        // listadoMovimientos ya devuelve {data, total, pagina, por_pagina}.
        return Response::json($this->inventario->listadoMovimientos($filtros, $pagina));
    }

    /**
     * Movimiento manual de entrada o salida (tipo ENTRADA|SALIDA) sobre un
     * lote de items; la validacion de cada item la hace el servicio.
     */
    public function storeMovimiento(Request $req, array $params): Response
    {
        $validador = Validator::make($req->body(), [
            'tipo' => 'required|in:ENTRADA,SALIDA',
            'almacen_id' => 'max:24',
            'referencia_id' => 'max:24',
        ]);
        $items = $req->input('items');
        $errores = $validador->errors();
        if (!is_array($items) || $items === []) {
            $errores['items'] = ['El campo items debe ser un arreglo con al menos un elemento.'];
        }
        if ($errores !== []) {
            return self::invalido($errores);
        }

        $datos = $validador->validated();
        $tipo = (string) $datos['tipo'];
        $almacenId = isset($datos['almacen_id']) ? (string) $datos['almacen_id'] : null;
        $refId = isset($datos['referencia_id']) ? (string) $datos['referencia_id'] : new_id();
        $usuarioId = $this->usuarioId();
        try {
            if ($tipo === 'SALIDA') {
                $this->inventario->registrarSalida($items, 'MANUAL', $refId, $usuarioId, $almacenId);
            } else {
                $this->inventario->registrarEntrada($items, 'MANUAL', $refId, $usuarioId, $almacenId);
            }
        } catch (HttpException $e) {
            return self::error($e);
        }
        return Response::json([
            'data' => [
                'tipo' => $tipo,
                'referencia_tipo' => 'MANUAL',
                'referencia_id' => $refId,
                'movimientos' => count($items),
            ],
            'mensaje' => 'Movimiento(s) registrado(s) correctamente.',
        ], 201);
    }

    // ==========================================================================
    // AJUSTES / TRANSFERENCIAS / MERMAS (POST)
    // ==========================================================================

    public function storeAjuste(Request $req, array $params): Response
    {
        $validador = Validator::make($req->body(), [
            'producto_id' => 'required|max:24',
            'cantidad_fisica' => 'required|money|min:0',
            'motivo' => 'required|max:255',
        ]);
        if ($validador->fails()) {
            return self::invalido($validador->errors());
        }
        $datos = $validador->validated();
        try {
            $this->inventario->ajuste(
                (string) $datos['producto_id'],
                (string) $datos['cantidad_fisica'],
                (string) $datos['motivo'],
                $this->usuarioId()
            );
        } catch (HttpException $e) {
            return self::error($e);
        }
        return Response::json([
            'data' => [
                'producto_id' => (string) $datos['producto_id'],
                'cantidad_fisica' => (string) $datos['cantidad_fisica'],
                'motivo' => (string) $datos['motivo'],
            ],
            'mensaje' => 'Ajuste de inventario registrado correctamente.',
        ], 201);
    }

    public function storeTransferencia(Request $req, array $params): Response
    {
        $validador = Validator::make($req->body(), [
            'producto_id' => 'required|max:24',
            'cantidad' => 'required|integer|min:1',
            'origen' => 'required|max:24',
            'destino' => 'required|max:24',
            'notas' => 'max_bytes:500',
        ]);
        if ($validador->fails()) {
            return self::invalido($validador->errors());
        }
        $datos = $validador->validated();
        try {
            $this->inventario->transferencia(
                (string) $datos['producto_id'],
                (int) $datos['cantidad'],
                (string) $datos['origen'],
                (string) $datos['destino'],
                $this->usuarioId(),
                isset($datos['notas']) ? (string) $datos['notas'] : null
            );
        } catch (HttpException $e) {
            return self::error($e);
        }
        return Response::json([
            'data' => [
                'producto_id' => (string) $datos['producto_id'],
                'cantidad' => (int) $datos['cantidad'],
                'origen' => (string) $datos['origen'],
                'destino' => (string) $datos['destino'],
            ],
            'mensaje' => 'Transferencia registrada correctamente.',
        ], 201);
    }

    public function storeMerma(Request $req, array $params): Response
    {
        $validador = Validator::make($req->body(), [
            'producto_id' => 'required|max:24',
            'cantidad' => 'required|money',
            'motivo' => 'required|max:255',
            'justificacion' => 'max_bytes:1000',
        ]);
        if ($validador->fails()) {
            return self::invalido($validador->errors());
        }
        $datos = $validador->validated();
        try {
            $this->inventario->merma(
                (string) $datos['producto_id'],
                (string) $datos['cantidad'],
                (string) $datos['motivo'],
                isset($datos['justificacion']) ? (string) $datos['justificacion'] : null,
                $this->usuarioId()
            );
        } catch (HttpException $e) {
            return self::error($e);
        }
        return Response::json([
            'data' => [
                'producto_id' => (string) $datos['producto_id'],
                'cantidad' => (string) $datos['cantidad'],
                'motivo' => (string) $datos['motivo'],
            ],
            'mensaje' => 'Merma registrada correctamente.',
        ], 201);
    }

    // ==========================================================================
    // PRIVADOS
    // ==========================================================================

    /** Usuario de la sesion (o 'SISTEMA' cuando no hay sesion activa). */
    private function usuarioId(): string
    {
        $id = $_SESSION['usuario']['id'] ?? null;
        return is_string($id) && $id !== '' ? $id : 'SISTEMA';
    }

    /**
     * Respuesta 422 con el mapa de errores por campo (seccion 5).
     *
     * @param array<string, array<int, string>> $errores
     */
    private static function invalido(array $errores): Response
    {
        return Response::json([
            'error' => 'Datos de entrada inválidos.',
            'status' => 422,
            'detalles' => ['errors' => $errores],
        ], 422);
    }

    /** Convierte una HttpException del servicio en la respuesta JSON uniforme. */
    private static function error(HttpException $e): Response
    {
        $payload = ['error' => $e->getMessage(), 'status' => $e->status()];
        if ($e->details() !== []) {
            $payload['detalles'] = $e->details();
        }
        return Response::json($payload, $e->status());
    }
}
