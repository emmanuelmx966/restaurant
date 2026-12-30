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

namespace Cig\Modules\Pedidos;

use Cig\Core\Request;
use Cig\Core\Response;
use Cig\Core\UnauthorizedException;
use Cig\Core\ValidationException;
use Cig\Security\SessionManager;
use Cig\Security\Validator;

/**
 * Endpoints HTTP del modulo Pedidos (seccion 5 de DEVELOPMENT.md).
 *
 * La ruta de transicion admite tambien a COCINA (cambio de estado de
 * preparacion); el SERVICE filtra las transiciones que cocina puede hacer.
 */
final class PedidosController
{
    public function __construct(
        private readonly PedidosService $pedidos,
        private readonly SessionManager $sesion
    ) {
    }

    /** GET /api/pedidos: filtros estado/canal/modalidad/buscar/retrasados + paginacion. */
    public function index(Request $req, array $params): Response
    {
        $query = $req->query();
        $filtros = [
            'estado' => strtoupper(trim((string) ($query['estado'] ?? ''))),
            'canal' => strtoupper(trim((string) ($query['canal'] ?? ''))),
            'modalidad' => strtoupper(trim((string) ($query['modalidad'] ?? ''))),
            'buscar' => trim((string) ($query['buscar'] ?? '')),
            'retrasados' => $query['retrasados'] ?? false,
        ];
        foreach (['estado' => $this->pedidos->estadosValidos(), 'canal' => ['POS', 'WHATSAPP', 'TELEFONO', 'OTRO'], 'modalidad' => ['LOCAL', 'RECOGER', 'DOMICILIO']] as $campo => $permitidos) {
            if ($filtros[$campo] !== '' && !in_array($filtros[$campo], $permitidos, true)) {
                throw new ValidationException('Filtro de listado inválido.', [
                    $campo => [sprintf('El filtro %s admite: %s.', $campo, implode(', ', $permitidos))],
                ]);
            }
        }
        $pagina = max(1, (int) ($query['pagina'] ?? 1));
        $porPagina = (int) ($query['por_pagina'] ?? 0);
        $listado = $this->pedidos->listado($filtros, $pagina, $porPagina > 0 ? $porPagina : null);

        return Response::json([
            'data' => $listado['rows'],
            'total' => $listado['total'],
            'pagina' => $listado['pagina'],
            'por_pagina' => $listado['por_pagina'],
        ]);
    }

    /** POST /api/pedidos: creacion multicanal. */
    public function store(Request $req, array $params): Response
    {
        $datos = $this->validarPedido($req->body());
        $pedidoId = $this->pedidos->crear($datos, $this->usuarioId());
        return Response::json(['data' => ['pedido_id' => $pedidoId], 'mensaje' => 'Pedido creado.'], 201);
    }

    /** GET /api/pedidos/{id}: detalle con items. */
    public function show(Request $req, array $params): Response
    {
        return Response::json(['data' => $this->pedidos->detalle((string) ($params['id'] ?? ''))]);
    }

    /** PUT /api/pedidos/{id}: datos de contacto/notas/direccion (solo PENDIENTE). */
    public function update(Request $req, array $params): Response
    {
        $validador = Validator::make($req->body(), [
            'nombre_cliente' => 'max_bytes:255',
            'telefono_cliente' => 'max_bytes:255',
            'direccion_entrega' => 'max_bytes:1000',
            'instrucciones_especiales' => 'max_bytes:1000',
            'notas' => 'max_bytes:1000',
        ]);
        if ($validador->fails()) {
            throw new ValidationException('Datos del pedido inválidos.', $validador->errors());
        }
        $this->pedidos->actualizar((string) ($params['id'] ?? ''), $validador->validated());
        return Response::json(['data' => null, 'mensaje' => 'Pedido actualizado.']);
    }

    /** DELETE /api/pedidos/{id}: cancelacion logica (solo PENDIENTE). */
    public function destroy(Request $req, array $params): Response
    {
        $this->pedidos->eliminar((string) ($params['id'] ?? ''), $this->usuarioId());
        return Response::json(['data' => null, 'mensaje' => 'Pedido cancelado.']);
    }

    /** POST /api/pedidos/{id}/transicion {estado}: maquina de estados. */
    public function transicion(Request $req, array $params): Response
    {
        $validador = Validator::make($req->body(), ['estado' => 'required|max_bytes:30']);
        if ($validador->fails()) {
            throw new ValidationException('Datos de transición inválidos.', $validador->errors());
        }
        $estado = strtoupper(trim((string) $validador->validated()['estado']));
        if (!in_array($estado, $this->pedidos->estadosValidos(), true)) {
            throw new ValidationException('Estado de pedido inválido.', [
                'estado' => [sprintf('El estado debe ser uno de: %s.', implode(', ', $this->pedidos->estadosValidos()))],
            ]);
        }
        $usuario = $this->usuario();
        $this->pedidos->transicion((string) ($params['id'] ?? ''), $estado, (string) $usuario['id'], (string) ($usuario['rol'] ?? ''));
        return Response::json(['data' => ['estado' => $estado], 'mensaje' => 'Estado actualizado.']);
    }

    /** POST /api/pedidos/{id}/reprogramar {hora_programada}. */
    public function reprogramar(Request $req, array $params): Response
    {
        $validador = Validator::make($req->body(), ['hora_programada' => 'required|date']);
        if ($validador->fails()) {
            throw new ValidationException('Datos de reprogramación inválidos.', $validador->errors());
        }
        $this->pedidos->reprogramar((string) ($params['id'] ?? ''), (string) $validador->validated()['hora_programada']);
        return Response::json(['data' => null, 'mensaje' => 'Pedido reprogramado.']);
    }

    // =========================================================================
    // Privados
    // =========================================================================

    /**
     * Validacion del cuerpo de POST /api/pedidos con items anidados.
     *
     * @param array<string, mixed> $cuerpo
     * @return array<string, mixed>
     */
    private function validarPedido(array $cuerpo): array
    {
        $errores = [];
        $validador = Validator::make($cuerpo, [
            'canal' => 'in:POS,WHATSAPP,TELEFONO,OTRO',
            'modalidad' => 'required|in:LOCAL,RECOGER,DOMICILIO',
            'nombre_cliente' => 'required|max_bytes:255',
            'telefono_cliente' => 'max_bytes:255',
            'direccion_entrega' => 'max_bytes:1000',
            'cliente_id' => 'max_bytes:24',
            'consentimiento_contacto' => 'boolean',
            'hora_programada' => 'date',
            'instrucciones_especiales' => 'max_bytes:1000',
            'notas' => 'max_bytes:1000',
        ]);
        foreach ($validador->errors() as $campo => $mensajes) {
            $errores[$campo] = $mensajes;
        }
        $datos = $validador->validated();

        $itemsEntrada = $cuerpo['items'] ?? null;
        $items = [];
        if (!is_array($itemsEntrada) || $itemsEntrada === []) {
            $errores['items'] = ['El pedido debe incluir al menos un producto.'];
        } else {
            foreach (array_values($itemsEntrada) as $indice => $itemEntrada) {
                if (!is_array($itemEntrada)) {
                    $errores['items.' . $indice] = ['El item debe ser un objeto.'];
                    continue;
                }
                $validadorItem = Validator::make($itemEntrada, [
                    'producto_id' => 'required|max_bytes:24',
                    'variante_id' => 'max_bytes:24',
                    'cantidad' => 'required|integer|min:1',
                    'notas' => 'max_bytes:500',
                ]);
                foreach ($validadorItem->errors() as $campo => $mensajes) {
                    $errores['items.' . $indice . '.' . $campo] = $mensajes;
                }
                if (!$validadorItem->fails()) {
                    $items[] = $validadorItem->validated();
                }
            }
        }

        if ($errores !== []) {
            throw new ValidationException('Datos del pedido inválidos.', $errores);
        }

        $datos['canal'] = strtoupper((string) ($datos['canal'] ?? 'POS'));
        $datos['items'] = $items;
        return $datos;
    }

    /** @return array<string, mixed> usuario autenticado de la sesion */
    private function usuario(): array
    {
        $usuario = $this->sesion->usuario();
        if (!is_array($usuario) || !is_string($usuario['id'] ?? null) || $usuario['id'] === '') {
            throw new UnauthorizedException();
        }
        return $usuario;
    }

    private function usuarioId(): string
    {
        return (string) $this->usuario()['id'];
    }
}
