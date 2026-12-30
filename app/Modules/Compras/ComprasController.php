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

namespace Cig\Modules\Compras;

use Cig\Core\Request;
use Cig\Core\Response;
use Cig\Core\UnauthorizedException;
use Cig\Core\ValidationException;
use Cig\Security\Validator;

/**
 * API JSON del modulo Compras (rutas de la seccion 5 de DEVELOPMENT.md):
 * ordenes de compra (listar/crear/ver/recibir/cancelar) y cuentas por pagar
 * (listar/ver/pagar). Las excepciones HttpException propagan al front
 * controller, que las convierte en {"error": ...} con su estado.
 */
final class ComprasController
{
    public function __construct(private readonly ComprasService $compras)
    {
    }

    /** GET /api/compras/ordenes?estado=&pagina= */
    public function index(Request $req, array $params): Response
    {
        $validador = Validator::make($req->query(), [
            'estado' => 'in:EMITIDA,PARCIALMENTE_RECIBIDA,RECIBIDA,CANCELADA',
            'pagina' => 'integer|min:1',
        ]);
        if ($validador->fails()) {
            throw new ValidationException('Datos de entrada inválidos.', $validador->errors());
        }

        $listado = $this->compras->listarOrdenes(
            $validador->validated()['estado'] ?? null,
            (int) ($validador->validated()['pagina'] ?? 1)
        );
        return Response::json($listado);
    }

    /** POST /api/compras/ordenes {proveedor_id, items, notas?} */
    public function store(Request $req, array $params): Response
    {
        $validador = Validator::make($req->body(), [
            'proveedor_id' => 'required|max:24',
            'notas' => 'max:2000',
        ]);
        if ($validador->fails()) {
            throw new ValidationException('Datos de entrada inválidos.', $validador->errors());
        }
        $datos = $validador->validated();
        $items = $req->input('items');
        if (!is_array($items) || $items === []) {
            throw new ValidationException('Datos de entrada inválidos.', [
                'items' => ['La orden de compra debe incluir al menos un item.'],
            ]);
        }

        $ordenId = $this->compras->crearOrden(
            (string) $datos['proveedor_id'],
            $items,
            isset($datos['notas']) ? (string) $datos['notas'] : null,
            $this->usuarioId($req)
        );

        return Response::json([
            'data' => $this->compras->detalleOrden($ordenId),
            'mensaje' => 'Orden de compra creada.',
        ], 201);
    }

    /** GET /api/compras/ordenes/{id} */
    public function show(Request $req, array $params): Response
    {
        return Response::json(['data' => $this->compras->detalleOrden((string) $params['id'])]);
    }

    /** POST /api/compras/ordenes/{id}/recibir {items:[{item_orden_id, cantidad}], notas?} */
    public function recibir(Request $req, array $params): Response
    {
        $validador = Validator::make($req->body(), [
            'notas' => 'max:2000',
        ]);
        if ($validador->fails()) {
            throw new ValidationException('Datos de entrada inválidos.', $validador->errors());
        }
        $items = $req->input('items');
        if (!is_array($items) || $items === []) {
            throw new ValidationException('Datos de entrada inválidos.', [
                'items' => ['La recepción debe incluir al menos un item.'],
            ]);
        }

        $resultado = $this->compras->recibir(
            (string) $params['id'],
            $items,
            isset($validador->validated()['notas']) ? (string) $validador->validated()['notas'] : null,
            $this->usuarioId($req)
        );

        return Response::json(['data' => $resultado]);
    }

    /** POST /api/compras/ordenes/{id}/cancelar {motivo} */
    public function cancelar(Request $req, array $params): Response
    {
        $validador = Validator::make($req->body(), ['motivo' => 'required|max:500']);
        if ($validador->fails()) {
            throw new ValidationException('Datos de entrada inválidos.', $validador->errors());
        }

        $this->compras->cancelar(
            (string) $params['id'],
            (string) $validador->validated()['motivo'],
            $this->usuarioId($req)
        );

        return Response::json(['data' => ['cancelada' => true]]);
    }

    /** GET /api/compras/cuentas-pagar?estado=&proveedor_id=&vencidas=&pagina= */
    public function cuentas(Request $req, array $params): Response
    {
        $validador = Validator::make($req->query(), [
            'estado' => 'in:PENDIENTE,PARCIALMENTE_PAGADA,PAGADA,VENCIDA',
            'proveedor_id' => 'max:24',
            'vencidas' => 'boolean',
            'pagina' => 'integer|min:1',
        ]);
        if ($validador->fails()) {
            throw new ValidationException('Datos de entrada inválidos.', $validador->errors());
        }
        $datos = $validador->validated();

        $filtros = [];
        if (isset($datos['estado'])) {
            $filtros['estado'] = (string) $datos['estado'];
        }
        if (isset($datos['proveedor_id'])) {
            $filtros['proveedor_id'] = (string) $datos['proveedor_id'];
        }
        if (isset($datos['vencidas'])) {
            $filtros['vencidas'] = in_array($datos['vencidas'], [true, 1, '1', 'true'], true);
        }

        $listado = $this->compras->cuentasPorPagar($filtros, (int) ($datos['pagina'] ?? 1));
        return Response::json($listado);
    }

    /** GET /api/compras/cuentas-pagar/{id} */
    public function mostrarCuenta(Request $req, array $params): Response
    {
        return Response::json(['data' => $this->compras->detalleCuenta((string) $params['id'])]);
    }

    /** POST /api/compras/cuentas-pagar/{id}/pagar {monto, metodo, notas?} */
    public function pagar(Request $req, array $params): Response
    {
        $validador = Validator::make($req->body(), [
            'monto' => 'required|money',
            'metodo' => 'required|in:EFECTIVO,TARJETA,TRANSFERENCIA',
            'notas' => 'max:2000',
        ]);
        if ($validador->fails()) {
            throw new ValidationException('Datos de entrada inválidos.', $validador->errors());
        }
        $datos = $validador->validated();

        $cuenta = $this->compras->pagarCuenta(
            (string) $params['id'],
            (string) $datos['monto'],
            (string) $datos['metodo'],
            isset($datos['notas']) ? (string) $datos['notas'] : null,
            $this->usuarioId($req)
        );

        return Response::json(['data' => $cuenta]);
    }

    /**
     * Usuario autenticado de la sesion (el middleware 'auth' garantiza que
     * exista; aqui se defiende el caso de configuracion de ruta erronea).
     */
    private function usuarioId(Request $req): string
    {
        $usuario = $req->session()['usuario'] ?? null;
        if (!is_array($usuario) || !is_string($usuario['id'] ?? null) || $usuario['id'] === '') {
            throw new UnauthorizedException('No autenticado.');
        }
        return $usuario['id'];
    }
}
