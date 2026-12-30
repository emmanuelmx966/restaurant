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

use Cig\Core\Config;
use Cig\Core\ConflictException;
use Cig\Core\Database\DatabaseInterface;
use Cig\Core\Money;
use Cig\Core\NotFoundException;
use Cig\Core\ValidationException;
use Cig\Security\AuditLogger;

/**
 * Servicio del módulo Inventario: movimientos, salidas/entradas por
 * referencia, restauración por anulación, ajustes, transferencias y mermas.
 *
 * CONTRATOS PUBLICOS (seccion 7 de DEVELOPMENT.md, los consumen Ventas y
 * Compras): registrarSalida(), restaurarPorReferencia(), registrarEntrada()
 * y existencias() CORREN DENTRO DE LA TRANSACCION DEL INVOCADOR: NO abren
 * la suya. El llamador (p. ej. VentasService) debe envolverlas en
 * $db->transactional() para que un fallo a mitad de lote no deje stock a
 * medias; llamadas sueltas fuera de transacción aplican cada escritura por
 * separado (auto-commit del driver).
 *
 * Reglas transversales:
 * - NUNCA se deja el stock por debajo de 0: toda salida valida antes de escribir.
 * - Toda operación de escritura audita con AuditLogger (entidades del esquema 011).
 * - Los montos (costo estimado de merma) se calculan con Cig\Core\Money.
 */
final class InventarioService
{
    public function __construct(
        private readonly DatabaseInterface $db,
        private readonly InventarioRepository $repo,
        private readonly AuditLogger $auditoria,
        private readonly Config $config
    ) {
    }

    // ==========================================================================
    // CONTRATOS PUBLICOS (transaccion del invocador)
    // ==========================================================================

    /**
     * Registra salidas de stock por item.
     *
     * Por item: valida stock suficiente (ConflictException con el mensaje
     * 'Stock insuficiente de {nombre}: disponible {n}, requerido {m}'),
     * inserta el movimiento SALIDA con stock_antes/stock_despues y
     * referencia_tipo/referencia_id, y actualiza el stock. Si el item trae
     * variante_id se descuenta TAMBIEN del stock_especifico de la variante
     * (movimiento registrado sobre el stock central del producto: el esquema
     * no tiene columna variante_id en movimientos_inventario).
     *
     * @param array<int, array<string, mixed>> $items [['producto_id'=>, 'cantidad'=>int, 'variante_id'=>?], ...]
     */
    public function registrarSalida(
        array $items,
        string $refTipo,
        string $refId,
        string $usuarioId,
        ?string $almacenId = null
    ): void {
        if ($almacenId !== null && $almacenId !== '') {
            $this->repo->almacenActivo($almacenId);
        }
        $normalizados = $this->normalizarItems($items);
        foreach ($normalizados as $item) {
            $producto = $this->repo->productoInventario($item['producto_id']);
            $antes = (int) $producto['stock_general'];
            if ($item['cantidad'] > $antes) {
                throw new ConflictException(sprintf(
                    'Stock insuficiente de %s: disponible %d, requerido %d.',
                    (string) $producto['nombre'],
                    $antes,
                    $item['cantidad']
                ));
            }
            if ($item['variante_id'] !== null) {
                $variante = $this->repo->varianteDe($item['producto_id'], $item['variante_id']);
                $antesVariante = (int) $variante['stock_especifico'];
                if ($item['cantidad'] > $antesVariante) {
                    throw new ConflictException(sprintf(
                        'Stock insuficiente de la variante %s: disponible %d, requerido %d.',
                        (string) $variante['nombre'],
                        $antesVariante,
                        $item['cantidad']
                    ));
                }
                $this->repo->actualizarStockVariante($item['variante_id'], $antesVariante - $item['cantidad']);
            }
            $despues = $antes - $item['cantidad'];
            $this->repo->actualizarStockProducto($item['producto_id'], $despues);
            $this->repo->insertarMovimiento([
                'tipo' => 'SALIDA',
                'producto_id' => $item['producto_id'],
                'almacen_id' => $almacenId,
                'cantidad' => (string) $item['cantidad'],
                'stock_antes' => $antes,
                'stock_despues' => $despues,
                'referencia_tipo' => $refTipo,
                'referencia_id' => $refId,
                'usuario_id' => $usuarioId,
            ]);
        }
        $this->auditar('SALIDA_INVENTARIO', 'movimientos_inventario', $refId, null, [
            'referencia_tipo' => $refTipo,
            'items' => count($normalizados),
        ]);
    }

    /**
     * Anulación por referencia: busca los movimientos SALIDA de la
     * referencia y crea una ENTRADA espejo por cada uno (misma cantidad,
     * stock recalculado al momento de restaurar).
     *
     * IDEMPOTENTE: si ya existe una ENTRADA con esa referencia_tipo/id (o
     * con referencia_id 'ANULACION_' + id, usado por anulaciones previas)
     * no hace nada (protección contra doble anulación).
     */
    public function restaurarPorReferencia(string $refTipo, string $refId, string $usuarioId): void
    {
        if ($this->repo->existeMovimiento($refTipo, $refId, 'ENTRADA')
            || $this->repo->existeMovimiento($refTipo, 'ANULACION_' . $refId, 'ENTRADA')
        ) {
            return;
        }
        $salidas = $this->repo->movimientosPorReferencia($refTipo, $refId, 'SALIDA');
        if ($salidas === []) {
            return;
        }
        foreach ($salidas as $salida) {
            $productoId = (string) $salida['producto_id'];
            $antes = $this->repo->stockProducto($productoId);
            $despues = $antes + self::enteroDesde((string) $salida['cantidad']);
            $this->repo->actualizarStockProducto($productoId, $despues);
            $this->repo->insertarMovimiento([
                'tipo' => 'ENTRADA',
                'producto_id' => $productoId,
                'almacen_id' => $salida['almacen_id'],
                'cantidad' => (string) $salida['cantidad'],
                'stock_antes' => $antes,
                'stock_despues' => $despues,
                'referencia_tipo' => $refTipo,
                'referencia_id' => $refId,
                'usuario_id' => $usuarioId,
            ]);
        }
        $this->auditar('RESTAURACION_INVENTARIO', 'movimientos_inventario', $refId, null, [
            'referencia_tipo' => $refTipo,
            'movimientos' => count($salidas),
        ]);
    }

    /**
     * Espejo de registrarSalida sin validación de stock (las entradas
     * suman): inserta movimientos ENTRADA y aumenta el stock; con
     * variante_id suma también el stock específico de la variante.
     *
     * @param array<int, array<string, mixed>> $items
     */
    public function registrarEntrada(
        array $items,
        string $refTipo,
        string $refId,
        string $usuarioId,
        ?string $almacenId = null
    ): void {
        if ($almacenId !== null && $almacenId !== '') {
            $this->repo->almacenActivo($almacenId);
        }
        $normalizados = $this->normalizarItems($items);
        foreach ($normalizados as $item) {
            $producto = $this->repo->productoInventario($item['producto_id']);
            $antes = (int) $producto['stock_general'];
            $despues = $antes + $item['cantidad'];
            if ($item['variante_id'] !== null) {
                $variante = $this->repo->varianteDe($item['producto_id'], $item['variante_id']);
                $this->repo->actualizarStockVariante(
                    $item['variante_id'],
                    (int) $variante['stock_especifico'] + $item['cantidad']
                );
            }
            $this->repo->actualizarStockProducto($item['producto_id'], $despues);
            $this->repo->insertarMovimiento([
                'tipo' => 'ENTRADA',
                'producto_id' => $item['producto_id'],
                'almacen_id' => $almacenId,
                'cantidad' => (string) $item['cantidad'],
                'stock_antes' => $antes,
                'stock_despues' => $despues,
                'referencia_tipo' => $refTipo,
                'referencia_id' => $refId,
                'usuario_id' => $usuarioId,
            ]);
        }
        $this->auditar('ENTRADA_INVENTARIO', 'movimientos_inventario', $refId, null, [
            'referencia_tipo' => $refTipo,
            'items' => count($normalizados),
        ]);
    }

    /**
     * Existencias del inventario central (contrato de la seccion 7).
     * @return array<int, array<string, mixed>>
     */
    public function existencias(?string $almacenId = null): array
    {
        return $this->repo->existencias($almacenId);
    }

    // ==========================================================================
    // CONSULTAS PARA LA API
    // ==========================================================================

    /** Productos activos con stock_general <= stock_minimo. */
    public function bajoStock(): array
    {
        return $this->repo->bajoStock();
    }

    /**
     * Bitácora paginada de movimientos.
     *
     * @param array<string, mixed> $filtros
     * @return array<string, mixed>
     */
    public function listadoMovimientos(array $filtros = [], int $pagina = 1): array
    {
        $porPagina = (int) $this->config->get('app.por_pagina', 20);
        if ($porPagina < 1) {
            $porPagina = 20;
        }
        $resultado = $this->repo->movimientos($filtros, $pagina, $porPagina);
        return [
            'data' => $resultado['rows'],
            'total' => $resultado['total'],
            'pagina' => $resultado['pagina'],
            'por_pagina' => $resultado['por_pagina'],
        ];
    }

    // ==========================================================================
    // AJUSTES (conteo fisico) — transaccion propia
    // ==========================================================================

    /**
     * Ajuste por conteo físico: diferencia = fisica - sistema (enteros de
     * stock_general; la cantidad física decimal se redondea a entero),
     * registra ajustes_inventario + movimiento AJUSTE con la diferencia
     * (positiva = entrada de stock, negativa = salida) y actualiza el stock.
     * Rechaza la diferencia 0 con ValidationException.
     */
    public function ajuste(string $productoId, string $cantidadFisica, string $motivo, string $usuarioId): void
    {
        $this->db->transactional(function () use ($productoId, $cantidadFisica, $motivo, $usuarioId): void {
            $producto = $this->repo->productoInventario($productoId);
            if (trim($cantidadFisica) === '' || !is_numeric($cantidadFisica) || (float) $cantidadFisica < 0) {
                throw new ValidationException('Datos de entrada inválidos.', [
                    'cantidad_fisica' => ['La cantidad física debe ser un número mayor o igual que cero.'],
                ]);
            }
            if (trim($motivo) === '') {
                throw new ValidationException('Datos de entrada inválidos.', [
                    'motivo' => ['El campo motivo es obligatorio.'],
                ]);
            }
            $fisica = self::enteroDesde($cantidadFisica);
            $sistema = (int) $producto['stock_general'];
            $diferencia = $fisica - $sistema;
            if ($diferencia === 0) {
                throw new ValidationException(
                    'El conteo físico coincide con el sistema; no hay ajuste que registrar.',
                    ['cantidad_fisica' => ['El conteo físico coincide con el sistema; no hay ajuste que registrar.']]
                );
            }

            $ajusteId = $this->repo->insertarAjuste([
                'producto_id' => $productoId,
                'cantidad_sistema' => self::decimal3((string) $sistema),
                'cantidad_fisica' => self::decimal3($cantidadFisica),
                'diferencia' => self::decimal3((string) $diferencia),
                'motivo' => trim($motivo),
                'usuario_id' => $usuarioId,
            ]);
            $this->repo->actualizarStockProducto($productoId, $fisica);
            $this->repo->insertarMovimiento([
                'tipo' => 'AJUSTE',
                'producto_id' => $productoId,
                'cantidad' => self::decimal3((string) $diferencia),
                'stock_antes' => $sistema,
                'stock_despues' => $fisica,
                'referencia_tipo' => 'CONTEO_FISICO',
                'referencia_id' => $ajusteId,
                'usuario_id' => $usuarioId,
            ]);
            $this->auditar('AJUSTE_INVENTARIO', 'ajustes_inventario', $ajusteId, [
                'stock' => $sistema,
            ], [
                'stock' => $fisica,
                'diferencia' => $diferencia,
            ], ['producto' => (string) $producto['nombre'], 'motivo' => trim($motivo)]);
        });
    }

    // ==========================================================================
    // TRANSFERENCIAS — transaccion propia
    // ==========================================================================

    /**
     * Transferencia entre almacenes. Valida almacenes distintos y existentes
     * (y activos) y registra transferencias_inventario + movimiento
     * TRANSFERENCIA. NO cambia el stock central: el esquema no desglosa
     * stock por almacén, el movimiento queda registrado para conciliación.
     */
    public function transferencia(
        string $productoId,
        int $cantidad,
        string $origen,
        string $destino,
        string $usuarioId,
        ?string $notas = null
    ): void {
        if ($origen === $destino) {
            throw new ValidationException('El origen y el destino de la transferencia deben ser distintos.', [
                'destino' => ['El origen y el destino de la transferencia deben ser distintos.'],
            ]);
        }
        if ($cantidad < 1) {
            throw new ValidationException('Datos de entrada inválidos.', [
                'cantidad' => ['La cantidad a transferir debe ser mayor que cero.'],
            ]);
        }
        $this->repo->almacenActivo($origen);
        $this->repo->almacenActivo($destino);
        $producto = $this->repo->productoInventario($productoId);

        $this->db->transactional(function () use ($productoId, $cantidad, $origen, $destino, $usuarioId, $notas, $producto): void {
            $stock = (int) $producto['stock_general'];
            $transferenciaId = $this->repo->insertarTransferencia([
                'producto_id' => $productoId,
                'origen' => $origen,
                'destino' => $destino,
                'cantidad' => self::decimal3((string) $cantidad),
                'usuario_id' => $usuarioId,
                'notas' => $notas,
            ]);
            $this->repo->insertarMovimiento([
                'tipo' => 'TRANSFERENCIA',
                'producto_id' => $productoId,
                'almacen_id' => $origen,
                'almacen_destino_id' => $destino,
                'cantidad' => self::decimal3((string) $cantidad),
                'stock_antes' => $stock,
                'stock_despues' => $stock,
                'referencia_tipo' => 'TRANSFERENCIA',
                'referencia_id' => $transferenciaId,
                'usuario_id' => $usuarioId,
            ]);
            $this->auditar('REGISTRAR_TRANSFERENCIA', 'transferencias_inventario', $transferenciaId, null, [
                'producto' => (string) $producto['nombre'],
                'cantidad' => $cantidad,
                'origen' => $origen,
                'destino' => $destino,
            ]);
        });
    }

    // ==========================================================================
    // MERMAS — transaccion propia
    // ==========================================================================

    /**
     * Merma: cantidad decimal(10,3) mayor que cero; costo_estimado =
     * cantidad * costo del producto (Money); registra mermas + movimiento
     * SALIDA con referencia 'MERMA' y descuenta el stock central (la
     * cantidad decimal se redondea a entero de stock_general con (int)round
     * — documentado; nunca por debajo de 0).
     */
    public function merma(
        string $productoId,
        string $cantidad,
        string $motivo,
        ?string $justificacion,
        string $usuarioId
    ): void {
        $this->db->transactional(function () use ($productoId, $cantidad, $motivo, $justificacion, $usuarioId): void {
            $producto = $this->repo->productoInventario($productoId);
            $cantidad = trim($cantidad);
            if (preg_match('/^\d+(\.\d{1,3})?$/', $cantidad) !== 1 || bccomp($cantidad, '0', 3) <= 0) {
                throw new ValidationException('Datos de entrada inválidos.', [
                    'cantidad' => ['La cantidad de la merma debe ser un número mayor que cero (hasta 3 decimales).'],
                ]);
            }
            if (trim($motivo) === '') {
                throw new ValidationException('Datos de entrada inválidos.', [
                    'motivo' => ['El campo motivo es obligatorio.'],
                ]);
            }
            $costoEstimado = Money::fromString((string) $producto['costo'])->multiply($cantidad)->amount();

            $cantidadEntera = self::enteroDesde($cantidad);
            $antes = (int) $producto['stock_general'];
            if ($cantidadEntera > $antes) {
                throw new ConflictException(sprintf(
                    'Stock insuficiente de %s: disponible %d, requerido %d.',
                    (string) $producto['nombre'],
                    $antes,
                    $cantidadEntera
                ));
            }
            $despues = $antes - $cantidadEntera;

            $mermaId = $this->repo->insertarMerma([
                'producto_id' => $productoId,
                'cantidad' => self::decimal3($cantidad),
                'motivo' => trim($motivo),
                'justificacion' => $justificacion,
                'costo_estimado' => $costoEstimado,
                'usuario_id' => $usuarioId,
            ]);
            $this->repo->actualizarStockProducto($productoId, $despues);
            $this->repo->insertarMovimiento([
                'tipo' => 'SALIDA',
                'producto_id' => $productoId,
                'cantidad' => self::decimal3($cantidad),
                'stock_antes' => $antes,
                'stock_despues' => $despues,
                'referencia_tipo' => 'MERMA',
                'referencia_id' => $mermaId,
                'usuario_id' => $usuarioId,
            ]);
            $this->auditar('REGISTRAR_MERMA', 'mermas', $mermaId, ['stock' => $antes], [
                'stock' => $despues,
                'costo_estimado' => $costoEstimado,
            ], ['producto' => (string) $producto['nombre'], 'cantidad' => self::decimal3($cantidad)]);
        });
    }

    // ==========================================================================
    // ALMACENES
    // ==========================================================================

    /** @return array<int, array<string, mixed>> */
    public function almacenes(): array
    {
        return $this->repo->almacenes();
    }

    /** @return array<string, mixed> */
    public function almacen(string $id): array
    {
        $fila = $this->repo->almacen($id);
        if ($fila === null) {
            throw new NotFoundException('El almacén indicado no existe.');
        }
        return $fila;
    }

    /** @param array<string, mixed> $datos */
    public function crearAlmacen(array $datos): string
    {
        $errores = [];
        $codigo = trim((string) ($datos['codigo'] ?? ''));
        if ($codigo === '') {
            $errores['codigo'] = ['El campo codigo es obligatorio.'];
        }
        $nombre = trim((string) ($datos['nombre'] ?? ''));
        if ($nombre === '') {
            $errores['nombre'] = ['El campo nombre es obligatorio.'];
        }
        if ($errores !== []) {
            throw new ValidationException('Datos de entrada inválidos.', $errores);
        }
        $id = $this->repo->crearAlmacen([
            'codigo' => $codigo,
            'nombre' => $nombre,
            'descripcion' => $datos['descripcion'] ?? null,
        ]);
        $this->auditar('CREAR_ALMACEN', 'almacenes', $id, null, [
            'codigo' => $codigo,
            'nombre' => $nombre,
            'activo' => true,
        ]);
        return $id;
    }

    /** @param array<string, mixed> $datos */
    public function actualizarAlmacen(string $id, array $datos): void
    {
        $actual = $this->repo->almacen($id);
        if ($actual === null) {
            throw new NotFoundException('El almacén indicado no existe.');
        }
        $cambios = [];
        if (array_key_exists('codigo', $datos) && trim((string) $datos['codigo']) !== '') {
            $cambios['codigo'] = trim((string) $datos['codigo']);
        }
        if (array_key_exists('nombre', $datos) && trim((string) $datos['nombre']) !== '') {
            $cambios['nombre'] = trim((string) $datos['nombre']);
        }
        if (array_key_exists('descripcion', $datos)) {
            $cambios['descripcion'] = $datos['descripcion'] === null ? null : (string) $datos['descripcion'];
        }
        if ($cambios === []) {
            return;
        }
        $this->repo->actualizarAlmacen($id, $cambios);
        $this->auditar('ACTUALIZAR_ALMACEN', 'almacenes', $id, $actual, array_merge($actual, $cambios));
    }

    /** Soft delete de almacén (activo = false). */
    public function eliminarAlmacen(string $id): void
    {
        $actual = $this->repo->almacen($id);
        if ($actual === null) {
            throw new NotFoundException('El almacén indicado no existe.');
        }
        $this->repo->eliminarAlmacen($id);
        $this->auditar('ELIMINAR_ALMACEN', 'almacenes', $id, ['activo' => true], ['activo' => false]);
    }

    // ==========================================================================
    // PRIVADOS
    // ==========================================================================

    /**
     * Normaliza y valida el lote de items de salida/entrada.
     *
     * @param array<int, mixed> $items
     * @return array<int, array{producto_id: string, cantidad: int, variante_id: string|null}>
     */
    private function normalizarItems(array $items): array
    {
        if ($items === []) {
            throw new ValidationException('Datos de entrada inválidos.', [
                'items' => ['El listado de items no puede estar vacío.'],
            ]);
        }
        $normalizados = [];
        foreach ($items as $item) {
            if (!is_array($item) || !is_string($item['producto_id'] ?? null) || $item['producto_id'] === '') {
                throw new ValidationException('Datos de entrada inválidos.', [
                    'items' => ['Cada item debe incluir producto_id.'],
                ]);
            }
            $cantidad = $item['cantidad'] ?? null;
            if (!is_int($cantidad) && !(is_string($cantidad) && filter_var($cantidad, FILTER_VALIDATE_INT) !== false)) {
                throw new ValidationException('Datos de entrada inválidos.', [
                    'items' => ['La cantidad de cada item debe ser un número entero.'],
                ]);
            }
            $cantidad = (int) $cantidad;
            if ($cantidad < 1) {
                throw new ValidationException('Datos de entrada inválidos.', [
                    'items' => ['La cantidad de cada item debe ser mayor que cero.'],
                ]);
            }
            $varianteId = $item['variante_id'] ?? null;
            $normalizados[] = [
                'producto_id' => $item['producto_id'],
                'cantidad' => $cantidad,
                'variante_id' => is_string($varianteId) && $varianteId !== '' ? $varianteId : null,
            ];
        }
        return $normalizados;
    }

    /** Cantidad decimal a entero de stock (redondeo half-up documentado). */
    private static function enteroDesde(string $valor): int
    {
        return (int) round((float) $valor);
    }

    /** Cantidad decimal(10,3) como string de 3 decimales ('2.5' => '2.500'). */
    private static function decimal3(string $valor): string
    {
        return bcadd(trim($valor), '0', 3);
    }

    /** Auditoria con el usuario de sesion en los metadatos. */
    private function auditar(
        string $accion,
        string $entidad,
        string $entidadId,
        ?array $estadoAnterior,
        ?array $estadoNuevo,
        array $metadatos = []
    ): void {
        $this->auditoria->log(
            $accion,
            $entidad,
            $entidadId,
            $estadoAnterior,
            $estadoNuevo,
            array_merge($metadatos, ['usuario_id' => $this->usuarioId()])
        );
    }

    /** Usuario de la sesion (o 'SISTEMA' cuando no hay sesion activa). */
    private function usuarioId(): string
    {
        $id = $_SESSION['usuario']['id'] ?? null;
        return is_string($id) && $id !== '' ? $id : 'SISTEMA';
    }
}
