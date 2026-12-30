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

use Cig\Core\ConflictException;
use Cig\Core\Database\BaseRepository;
use Cig\Core\Database\DatabaseInterface;
use Cig\Core\Database\QueryBuilder;
use Cig\Core\NotFoundException;
use Cig\Core\ValidationException;
use function Cig\Core\new_id;
use function Cig\Core\now_utc;

/**
 * Repositorio del módulo Inventario: dueño del SQL de las 5 tablas del
 * esquema 011 (almacenes, movimientos_inventario, mermas,
 * transferencias_inventario, ajustes_inventario). La tabla principal es
 * movimientos_inventario.
 *
 * Inventario es el DUEÑO DEL STOCK: lee y actualiza productos.stock_general
 * y variantes.stock_especifico (columnas de existencia), ademas de leer
 * nombre/costo para el contrato de existencias (DEVELOPMENT.md seccion 7).
 *
 * Modelo de stock del esquema: stock_general en productos (inventario
 * central) + stock_especifico en variantes. existencias() reporta el stock
 * central por producto activo; las variantes se listan aparte.
 */
final class InventarioRepository extends BaseRepository
{
    /** Tipos de movimiento del CHECK del esquema 011. */
    private const TIPOS_MOVIMIENTO = ['ENTRADA', 'SALIDA', 'AJUSTE', 'TRANSFERENCIA'];

    /**
     * movimientos_inventario tiene creado_en pero NO actualizado_en: los
     * timestamps se estampan manualmente en insertarMovimiento().
     */
    protected bool $conTimestamps = false;

    public function __construct(DatabaseInterface $db, QueryBuilder $qb)
    {
        parent::__construct($db, $qb, 'movimientos_inventario');
    }

    // ==========================================================================
    // EXISTENCIAS
    // ==========================================================================

    /**
     * Existencias del inventario central: productos activos con su
     * stock_general, stock_minimo y costo.
     *
     * El parámetro almacenId se valida (debe existir y estar activo) pero el
     * esquema no desglosa stock por almacén: la respuesta es la del stock
     * central (simplificación documentada del contrato).
     *
     * @return array<int, array<string, mixed>> [['producto_id','nombre','existencia','stock_minimo','costo'], ...]
     */
    public function existencias(?string $almacenId = null): array
    {
        if ($almacenId !== null && $almacenId !== '') {
            $this->almacenActivo($almacenId);
        }
        return $this->consultarExistencias('activo = TRUE');
    }

    /** Productos activos con stock_general <= stock_minimo. */
    public function bajoStock(): array
    {
        return $this->consultarExistencias('activo = TRUE AND stock_general <= stock_minimo');
    }

    // ==========================================================================
    // MOVIMIENTOS
    // ==========================================================================

    /**
     * Bitácora paginada de movimientos con nombre de producto y de usuario.
     *
     * @param array<string, mixed> $filtros [producto_id, tipo, referencia_tipo, fecha_desde, fecha_hasta]
     * @return array{rows: array<int, array<string, mixed>>, total: int, pagina: int, por_pagina: int}
     */
    public function movimientos(array $filtros = [], int $pagina = 1, int $porPagina = 20): array
    {
        $condiciones = [];
        $params = [];
        if (!empty($filtros['producto_id'])) {
            $condiciones[] = 'm.producto_id = :producto_id';
            $params['producto_id'] = (string) $filtros['producto_id'];
        }
        if (!empty($filtros['tipo'])) {
            $condiciones[] = 'm.tipo = :tipo';
            $params['tipo'] = (string) $filtros['tipo'];
        }
        if (!empty($filtros['referencia_tipo'])) {
            $condiciones[] = 'm.referencia_tipo = :referencia_tipo';
            $params['referencia_tipo'] = (string) $filtros['referencia_tipo'];
        }
        $desde = trim((string) ($filtros['fecha_desde'] ?? ''));
        if ($desde !== '') {
            $condiciones[] = 'm.fecha >= :fecha_desde';
            $params['fecha_desde'] = self::fechaInicio($desde);
        }
        $hasta = trim((string) ($filtros['fecha_hasta'] ?? ''));
        if ($hasta !== '') {
            $condiciones[] = 'm.fecha <= :fecha_hasta';
            $params['fecha_hasta'] = self::fechaFin($hasta);
        }
        $where = $condiciones === [] ? '' : ' WHERE ' . implode(' AND ', $condiciones);

        $pagina = max(1, $pagina);
        $porPagina = max(1, $porPagina);
        $offset = ($pagina - 1) * $porPagina;

        $filas = $this->db->query(
            'SELECT m.*, p.nombre AS producto_nombre, u.nombre_completo AS usuario_nombre'
            . ' FROM movimientos_inventario m'
            . ' JOIN productos p ON p.id = m.producto_id'
            . ' LEFT JOIN usuarios u ON u.id = m.usuario_id'
            . $where
            . ' ORDER BY m.fecha DESC, m.creado_en DESC, m.id DESC'
            . $this->qb->limitClause($porPagina, $offset),
            $params
        );
        $total = (int) $this->db->scalar(
            'SELECT COUNT(*) FROM movimientos_inventario m' . $where,
            $params
        );

        return ['rows' => $filas, 'total' => $total, 'pagina' => $pagina, 'por_pagina' => $porPagina];
    }

    /**
     * Inserta un movimiento de inventario (id generado por la app; fecha y
     * creado_en con el reloj UTC portable de la aplicación).
     *
     * @param array<string, mixed> $datos
     */
    public function insertarMovimiento(array $datos): string
    {
        $tipo = (string) ($datos['tipo'] ?? '');
        if (!in_array($tipo, self::TIPOS_MOVIMIENTO, true)) {
            throw new ValidationException('Datos de entrada inválidos.', [
                'tipo' => [sprintf('Tipo de movimiento inválido: "%s".', $tipo)],
            ]);
        }
        return $this->insert([
            'tipo' => $tipo,
            'producto_id' => (string) $datos['producto_id'],
            'almacen_id' => $datos['almacen_id'] ?? null,
            'almacen_destino_id' => $datos['almacen_destino_id'] ?? null,
            'cantidad' => (string) $datos['cantidad'],
            'stock_antes' => (int) $datos['stock_antes'],
            'stock_despues' => (int) $datos['stock_despues'],
            'referencia_tipo' => $datos['referencia_tipo'] ?? null,
            'referencia_id' => $datos['referencia_id'] ?? null,
            'usuario_id' => (string) $datos['usuario_id'],
            'fecha' => (string) ($datos['fecha'] ?? now_utc()),
            'creado_en' => now_utc(),
        ]);
    }

    /** Movimientos de una referencia con un tipo dado. @return array<int, array<string, mixed>> */
    public function movimientosPorReferencia(string $refTipo, string $refId, string $tipo): array
    {
        return $this->db->query(
            'SELECT * FROM movimientos_inventario'
            . ' WHERE referencia_tipo = :referencia_tipo AND referencia_id = :referencia_id AND tipo = :tipo'
            . ' ORDER BY fecha ASC, creado_en ASC',
            ['referencia_tipo' => $refTipo, 'referencia_id' => $refId, 'tipo' => $tipo]
        );
    }

    public function existeMovimiento(string $refTipo, string $refId, string $tipo): bool
    {
        return (int) $this->db->scalar(
            'SELECT COUNT(*) FROM movimientos_inventario'
            . ' WHERE referencia_tipo = :referencia_tipo AND referencia_id = :referencia_id AND tipo = :tipo',
            ['referencia_tipo' => $refTipo, 'referencia_id' => $refId, 'tipo' => $tipo]
        ) > 0;
    }

    // ==========================================================================
    // STOCK (productos / variantes: Inventario es el dueno del stock)
    // ==========================================================================

    /** @return array<string, mixed> Producto con nombre, costo y stock (NotFoundException si no existe). */
    public function productoInventario(string $productoId): array
    {
        $fila = $this->db->queryOne(
            'SELECT id, nombre, costo, stock_general, stock_minimo, activo FROM productos WHERE id = :id',
            ['id' => $productoId]
        );
        if ($fila === null) {
            throw new NotFoundException('El producto indicado no existe.');
        }
        return $fila;
    }

    public function stockProducto(string $productoId): int
    {
        $valor = $this->db->scalar(
            'SELECT stock_general FROM productos WHERE id = :id',
            ['id' => $productoId]
        );
        if ($valor === null) {
            throw new NotFoundException('El producto indicado no existe.');
        }
        return (int) $valor;
    }

    public function actualizarStockProducto(string $productoId, int $nuevoStock): void
    {
        $this->db->execute(
            'UPDATE productos SET stock_general = :stock WHERE id = :id',
            ['stock' => $nuevoStock, 'id' => $productoId]
        );
    }

    public function stockVariante(string $varianteId): int
    {
        $valor = $this->db->scalar(
            'SELECT stock_especifico FROM variantes WHERE id = :id',
            ['id' => $varianteId]
        );
        if ($valor === null) {
            throw new NotFoundException('La variante indicada no existe.');
        }
        return (int) $valor;
    }

    public function actualizarStockVariante(string $varianteId, int $nuevoStock): void
    {
        $this->db->execute(
            'UPDATE variantes SET stock_especifico = :stock WHERE id = :id',
            ['stock' => $nuevoStock, 'id' => $varianteId]
        );
    }

    /** Variante exigida de un producto (NotFoundException si no existe o es de otro producto). */
    public function varianteDe(string $productoId, string $varianteId): array
    {
        $fila = $this->db->queryOne(
            'SELECT * FROM variantes WHERE id = :id AND producto_id = :producto_id',
            ['id' => $varianteId, 'producto_id' => $productoId]
        );
        if ($fila === null) {
            throw new NotFoundException('La variante indicada no pertenece al producto o no existe.');
        }
        return $fila;
    }

    // ==========================================================================
    // ALMACENES
    // ==========================================================================

    /** @return array<int, array<string, mixed>> */
    public function almacenes(): array
    {
        return $this->db->query('SELECT * FROM almacenes ORDER BY nombre ASC');
    }

    /** @return array<string, mixed>|null */
    public function almacen(string $id): ?array
    {
        return $this->db->queryOne('SELECT * FROM almacenes WHERE id = :id', ['id' => $id]);
    }

    /** @return array<string, mixed> */
    public function almacenActivo(string $id): array
    {
        $fila = $this->almacen($id);
        if ($fila === null || !(bool) $fila['activo']) {
            throw new NotFoundException('El almacén indicado no existe o está desactivado.');
        }
        return $fila;
    }

    /**
     * Crea un almacén; el código es UNIQUE en el esquema (la verificación
     * previa da el mensaje de negocio; la BD sigue siendo la red de seguridad).
     *
     * @param array<string, mixed> $datos
     */
    public function crearAlmacen(array $datos): string
    {
        $codigo = trim((string) ($datos['codigo'] ?? ''));
        if ($this->existeCodigoAlmacen($codigo)) {
            throw new ConflictException(sprintf('Ya existe un almacén con el código "%s".', $codigo));
        }
        return $this->insertarEn('almacenes', [
            'codigo' => $codigo,
            'nombre' => (string) $datos['nombre'],
            'descripcion' => $datos['descripcion'] ?? null,
            'activo' => 1,
            'creado_en' => now_utc(),
        ]);
    }

    /** @param array<string, mixed> $datos */
    public function actualizarAlmacen(string $id, array $datos): void
    {
        if (isset($datos['codigo'])) {
            $codigo = trim((string) $datos['codigo']);
            if ($this->existeCodigoAlmacen($codigo, $id)) {
                throw new ConflictException(sprintf('Ya existe un almacén con el código "%s".', $codigo));
            }
        }
        $this->actualizarEn('almacenes', $id, $datos);
    }

    /**
     * Soft delete de almacén (activo = false): movimientos_inventario
     * referencia almacenes por FK, por lo que nunca se borra físicamente.
     */
    public function eliminarAlmacen(string $id): void
    {
        $this->db->execute('UPDATE almacenes SET activo = 0 WHERE id = :id', ['id' => $id]);
    }

    public function existeCodigoAlmacen(string $codigo, ?string $exceptoId = null): bool
    {
        $sql = 'SELECT COUNT(*) FROM almacenes WHERE codigo = :codigo';
        $params = ['codigo' => $codigo];
        if ($exceptoId !== null) {
            $sql .= ' AND id != :excepto';
            $params['excepto'] = $exceptoId;
        }
        return (int) $this->db->scalar($sql, $params) > 0;
    }

    // ==========================================================================
    // MERMAS / AJUSTES / TRANSFERENCIAS
    // ==========================================================================

    /** @param array<string, mixed> $datos */
    public function insertarMerma(array $datos): string
    {
        return $this->insertarEn('mermas', [
            'producto_id' => (string) $datos['producto_id'],
            'cantidad' => (string) $datos['cantidad'],
            'motivo' => (string) $datos['motivo'],
            'justificacion' => $datos['justificacion'] ?? null,
            'costo_estimado' => (string) $datos['costo_estimado'],
            'usuario_id' => (string) $datos['usuario_id'],
            'fecha' => now_utc(),
        ]);
    }

    /** @param array<string, mixed> $datos */
    public function insertarAjuste(array $datos): string
    {
        return $this->insertarEn('ajustes_inventario', [
            'producto_id' => (string) $datos['producto_id'],
            'cantidad_sistema' => (string) $datos['cantidad_sistema'],
            'cantidad_fisica' => (string) $datos['cantidad_fisica'],
            'diferencia' => (string) $datos['diferencia'],
            'motivo' => (string) $datos['motivo'],
            'usuario_id' => (string) $datos['usuario_id'],
            'fecha' => now_utc(),
        ]);
    }

    /** @param array<string, mixed> $datos */
    public function insertarTransferencia(array $datos): string
    {
        return $this->insertarEn('transferencias_inventario', [
            'producto_id' => (string) $datos['producto_id'],
            'origen' => (string) $datos['origen'],
            'destino' => (string) $datos['destino'],
            'cantidad' => (string) $datos['cantidad'],
            'usuario_id' => (string) $datos['usuario_id'],
            'estado' => 'COMPLETADA',
            'notas' => $datos['notas'] ?? null,
            'fecha' => now_utc(),
        ]);
    }

    // ==========================================================================
    // PRIVADOS
    // ==========================================================================

    /**
     * Consulta base de existencias con una condición extra fija.
     *
     * @return array<int, array<string, mixed>>
     */
    private function consultarExistencias(string $condicion): array
    {
        $filas = $this->db->query(
            'SELECT id, nombre, stock_general, stock_minimo, costo FROM productos'
            . ' WHERE ' . $condicion . ' ORDER BY nombre ASC'
        );
        $salida = [];
        foreach ($filas as $fila) {
            $salida[] = [
                'producto_id' => (string) $fila['id'],
                'nombre' => (string) $fila['nombre'],
                'existencia' => (int) $fila['stock_general'],
                'stock_minimo' => (int) $fila['stock_minimo'],
                'costo' => (string) $fila['costo'],
            ];
        }
        return $salida;
    }

    /** Insert en una tabla del propio módulo con id generado por la app. */
    private function insertarEn(string $tabla, array $datos): string
    {
        $id = new_id();
        $datos = ['id' => $id] + $datos;
        [$sql, $params] = $this->qb->insert($tabla, $datos);
        $this->db->execute($sql, $params);
        return $id;
    }

    /** Update por id en una tabla del propio módulo (no-op si no hay cambios). */
    private function actualizarEn(string $tabla, string $id, array $datos): void
    {
        if ($datos === []) {
            return;
        }
        [$sql, $params] = $this->qb->update($tabla, $datos, ['id' => $id]);
        $this->db->execute($sql, $params);
    }

    /** Fecha 'YYYY-MM-DD' => 'YYYY-MM-DD 00:00:00' (deja pasar timestamp completo). */
    private static function fechaInicio(string $fecha): string
    {
        return strlen($fecha) === 10 ? $fecha . ' 00:00:00' : $fecha;
    }

    /** Fecha 'YYYY-MM-DD' => 'YYYY-MM-DD 23:59:59' (deja pasar timestamp completo). */
    private static function fechaFin(string $fecha): string
    {
        return strlen($fecha) === 10 ? $fecha . ' 23:59:59' : $fecha;
    }
}
