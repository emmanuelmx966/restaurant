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

namespace Cig\Modules\Ventas;

use Cig\Core\Request;
use Cig\Core\Response;
use Cig\Core\UnauthorizedException;
use Cig\Core\ValidationException;
use Cig\Security\SessionManager;
use Cig\Security\Validator;

/**
 * Endpoints HTTP del modulo Ventas (seccion 5 de DEVELOPMENT.md).
 *
 * POST /api/ventas valida el cuerpo de la seccion 12 campo a campo; los
 * ARRAYS ANIDADOS (items/pagos/descuento) se recorren validando cada elemento
 * con Validator y acumulando errores con clave anidada ('items.0.cantidad'),
 * que la respuesta 422 devuelve en detalles.errors.
 */
final class VentasController
{
    public function __construct(
        private readonly VentasService $ventas,
        private readonly SessionManager $sesion
    ) {
    }

    /** POST /api/ventas: registro transaccional (201 con el contrato de la seccion 12). */
    public function store(Request $req, array $params): Response
    {
        $datos = $this->validarVenta($req->body());
        $resultado = $this->ventas->registrar($datos, $this->usuarioId());
        return Response::json(['data' => $resultado, 'mensaje' => 'Venta registrada.'], 201);
    }

    /** GET /api/ventas: listado paginado con filtros (estado/fechas/usuario/mesa/cliente). */
    public function index(Request $req, array $params): Response
    {
        $query = $req->query();
        $estado = strtoupper(trim((string) ($query['estado'] ?? '')));
        if ($estado !== '' && !in_array($estado, ['COMPLETADA', 'ANULADA'], true)) {
            throw new ValidationException('Filtro de estado inválido.', [
                'estado' => ["El filtro estado debe ser 'COMPLETADA' o 'ANULADA'."],
            ]);
        }
        $filtros = [
            'estado' => $estado,
            'fecha_desde' => trim((string) ($query['fecha_desde'] ?? '')),
            'fecha_hasta' => trim((string) ($query['fecha_hasta'] ?? '')),
            'usuario_id' => trim((string) ($query['usuario_id'] ?? '')),
            'mesa_id' => trim((string) ($query['mesa_id'] ?? '')),
            'cliente_id' => trim((string) ($query['cliente_id'] ?? '')),
        ];
        $pagina = max(1, (int) ($query['pagina'] ?? 1));
        $porPagina = (int) ($query['por_pagina'] ?? 0);
        $listado = $this->ventas->listado($filtros, $pagina, $porPagina > 0 ? $porPagina : null);

        return Response::json([
            'data' => $listado['rows'],
            'total' => $listado['total'],
            'pagina' => $listado['pagina'],
            'por_pagina' => $listado['por_pagina'],
        ]);
    }

    /** GET /api/ventas/{id}: detalle con desglose completo. */
    public function show(Request $req, array $params): Response
    {
        $venta = $this->ventas->detalle((string) ($params['id'] ?? ''));
        return Response::json(['data' => $venta]);
    }

    /** POST /api/ventas/{id}/anular {motivo}: solo ADMIN/GERENTE (ruta propia). */
    public function anular(Request $req, array $params): Response
    {
        $validador = Validator::make($req->body(), [
            'motivo' => 'required|max_bytes:500',
        ]);
        if ($validador->fails()) {
            throw new ValidationException('Datos de anulación inválidos.', $validador->errors());
        }
        $id = (string) ($params['id'] ?? '');
        $this->ventas->anular($id, (string) $validador->validated()['motivo'], $this->usuarioId());
        return Response::json([
            'data' => ['venta_id' => $id, 'estado' => 'ANULADA'],
            'mensaje' => 'Venta anulada.',
        ]);
    }

    // =========================================================================
    // Privados
    // =========================================================================

    /**
     * Validacion del cuerpo de POST /api/ventas (seccion 12): escalares con
     * Validator y arrays anidados recorridos elemento a elemento, acumulando
     * errores con claves 'items.N.campo' / 'pagos.N.campo'.
     *
     * @param array<string, mixed> $cuerpo
     * @return array<string, mixed> datos normalizados para VentasService::registrar()
     */
    private function validarVenta(array $cuerpo): array
    {
        $errores = [];

        $escalares = Validator::make($cuerpo, [
            'moneda' => 'required|in:MXN,USD',
            'propina' => 'money',
            'cliente_id' => 'max_bytes:24',
            'mesa_id' => 'max_bytes:24',
            'promocion_id' => 'max_bytes:24',
            'crear_pedido' => 'boolean',
        ]);
        foreach ($escalares->errors() as $campo => $mensajes) {
            $errores[$campo] = $mensajes;
        }
        $validados = $escalares->validated();

        // Descuento manual (objeto opcional).
        $descuento = null;
        if (array_key_exists('descuento', $cuerpo) && is_array($cuerpo['descuento']) && $cuerpo['descuento'] !== []) {
            $validadorDescuento = Validator::make($cuerpo['descuento'], [
                'monto' => 'required|money',
                'motivo' => 'required|max_bytes:255',
            ]);
            foreach ($validadorDescuento->errors() as $campo => $mensajes) {
                $errores['descuento.' . $campo] = $mensajes;
            }
            if (!$validadorDescuento->fails()) {
                $descuento = $validadorDescuento->validated();
            }
        }

        // Items: array requerido no vacio de objetos.
        $itemsEntrada = $cuerpo['items'] ?? null;
        $items = [];
        if (!is_array($itemsEntrada) || $itemsEntrada === []) {
            $errores['items'] = ['La venta debe incluir al menos un producto.'];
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
                $modificadores = $itemEntrada['modificador_ids'] ?? [];
                if ($modificadores !== null && !is_array($modificadores)) {
                    $errores['items.' . $indice . '.modificador_ids'] = ['modificador_ids debe ser un array de ids.'];
                    $modificadores = [];
                }
                if (!$validadorItem->fails() && !isset($errores['items.' . $indice . '.modificador_ids'])) {
                    $item = $validadorItem->validated();
                    $item['modificador_ids'] = array_values(array_map(
                        static fn (mixed $id): string => trim(strip_tags((string) $id)),
                        $modificadores
                    ));
                    $items[] = $item;
                }
            }
        }

        // Pagos: array requerido no vacio, maximo 3 (regla del sistema anterior).
        $pagosEntrada = $cuerpo['pagos'] ?? null;
        $pagos = [];
        if (!is_array($pagosEntrada) || $pagosEntrada === []) {
            $errores['pagos'] = ['La venta debe incluir al menos un pago.'];
        } elseif (count($pagosEntrada) > 3) {
            $errores['pagos'] = ['Máximo 3 pagos por venta.'];
        } else {
            foreach (array_values($pagosEntrada) as $indice => $pagoEntrada) {
                if (!is_array($pagoEntrada)) {
                    $errores['pagos.' . $indice] = ['El pago debe ser un objeto.'];
                    continue;
                }
                $validadorPago = Validator::make($pagoEntrada, [
                    'metodo' => 'required|in:EFECTIVO,TARJETA,TRANSFERENCIA',
                    'moneda' => 'required|in:MXN,USD',
                    'monto' => 'required|money',
                    'monto_recibido' => 'money',
                    'codigo_autorizacion' => 'max_bytes:255',
                    'folio_operacion' => 'max_bytes:255',
                ]);
                foreach ($validadorPago->errors() as $campo => $mensajes) {
                    $errores['pagos.' . $indice . '.' . $campo] = $mensajes;
                }
                if (!$validadorPago->fails()) {
                    $pagos[] = $validadorPago->validated();
                }
            }
        }

        if ($errores !== []) {
            throw new ValidationException('Datos de la venta inválidos.', $errores);
        }

        return [
            'cliente_id' => $validados['cliente_id'] ?? null,
            'mesa_id' => $validados['mesa_id'] ?? null,
            'moneda' => (string) $validados['moneda'],
            'propina' => (string) ($validados['propina'] ?? '0.00'),
            'promocion_id' => $validados['promocion_id'] ?? null,
            'descuento' => $descuento,
            'crear_pedido' => array_key_exists('crear_pedido', $validados)
                ? filter_var($validados['crear_pedido'], FILTER_VALIDATE_BOOL)
                : false,
            'items' => $items,
            'pagos' => $pagos,
        ];
    }

    /** Usuario autenticado de la sesion (auth middleware ya valido acceso). */
    private function usuarioId(): string
    {
        $usuario = $this->sesion->usuario();
        $id = $usuario['id'] ?? null;
        if (!is_string($id) || $id === '') {
            throw new UnauthorizedException();
        }
        return $id;
    }
}
