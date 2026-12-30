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

namespace Cig\Modules\Catalogo;

use Cig\Core\ConflictException;
use Cig\Core\Database\BaseRepository;
use Cig\Core\Database\DatabaseInterface;
use Cig\Core\Database\QueryBuilder;
use Cig\Core\Money;
use Cig\Core\NotFoundException;
use Cig\Core\ValidationException;
use InvalidArgumentException;
use function Cig\Core\new_id;
use function Cig\Core\now_utc;

/**
 * Repositorio del módulo Catálogo: dueño del SQL de las 7 tablas del esquema
 * 003 (categorias, productos, variantes, grupos_modificador, modificadores,
 * recetas, ingredientes_receta). La tabla principal es productos; las demás
 * se manipulan con SQL explícito del PROPIO módulo (regla de DEVELOPMENT.md
 * seccion 7: un módulo nunca escribe SQL de tablas ajenas).
 *
 * Contratos públicos consumidos por Ventas (DEVELOPMENT.md seccion 7):
 * findActivo(), findVarianteActiva(), gruposConModificadores() y
 * precioUnitario(). Los grupos y modificadores NO tienen columna activo en
 * el esquema: "activos" equivale a "existentes" (la desactivación vive en
 * el producto).
 *
 * Normalizacion de booleanos: se persisten como 1/0 (los tres drivers
 * resuelven la afinidad BOOLEAN; ver AbstractPdoDatabase::bindParams).
 */
final class CatalogoRepository extends BaseRepository
{
    /** productos NO tiene creado_en/actualizado_en en el esquema 003. */
    protected bool $conTimestamps = false;

    public function __construct(DatabaseInterface $db, QueryBuilder $qb)
    {
        parent::__construct($db, $qb, 'productos');
    }

    // ==========================================================================
    // CONTRATOS PUBLICOS (seccion 7 de DEVELOPMENT.md)
    // ==========================================================================

    /**
     * Producto activo con el nombre de su categoria.
     *
     * @throws NotFoundException si no existe o activo = false.
     */
    public function findActivo(string $id): array
    {
        $fila = $this->db->queryOne(
            'SELECT p.*, c.nombre AS categoria_nombre'
            . ' FROM productos p JOIN categorias c ON c.id = p.categoria_id'
            . ' WHERE p.id = :id AND p.activo = TRUE',
            ['id' => $id]
        );
        if ($fila === null) {
            throw new NotFoundException('El producto indicado no existe o está desactivado.');
        }
        return $this->normalizarProducto($fila);
    }

    /**
     * Variante del producto. El esquema no tiene columna activo en variantes:
     * "activa" equivale a existir y pertenecer al producto.
     *
     * @throws NotFoundException
     */
    public function findVarianteActiva(string $productoId, string $varianteId): array
    {
        return $this->varianteDe($productoId, $varianteId);
    }

    /**
     * Grupos de modificadores del producto con sus modificadores.
     *
     * @return array<int, array<string, mixed>> forma:
     *   [['id','nombre','es_obligatorio','max_seleccion','modificadores'=>[['id','nombre','precio_adicional'],...]], ...]
     */
    public function gruposConModificadores(string $productoId): array
    {
        $grupos = $this->db->query(
            'SELECT * FROM grupos_modificador WHERE producto_id = :producto_id ORDER BY nombre ASC',
            ['producto_id' => $productoId]
        );
        $salida = [];
        foreach ($grupos as $grupo) {
            $salida[] = [
                'id' => (string) $grupo['id'],
                'nombre' => (string) $grupo['nombre'],
                'es_obligatorio' => (bool) $grupo['es_obligatorio'],
                'max_seleccion' => (int) $grupo['max_seleccion'],
                'modificadores' => $this->modificadoresDeGrupo((string) $grupo['id']),
            ];
        }
        return $salida;
    }

    /**
     * Precio unitario congelado: precio_base_mxn + ajuste de variante +
     * SUMA de precios de los modificadores (ids deduplicados). Todo el
     * calculo pasa por Cig\Core\Money (BCMath, redondeo HALF_UP a 2 decimales).
     *
     * @param array<int, string|null> $modificadorIds
     * @throws NotFoundException si el producto/variante no esta activo o un
     *                           modificador no pertenece al producto.
     */
    public function precioUnitario(string $productoId, ?string $varianteId, array $modificadorIds): string
    {
        $producto = $this->findActivo($productoId);
        $precio = Money::fromString((string) $producto['precio_base_mxn']);

        if ($varianteId !== null && $varianteId !== '') {
            $variante = $this->varianteDe($productoId, $varianteId);
            $precio = $precio->add(Money::fromString((string) $variante['ajuste_precio']));
        }

        $ids = array_unique(array_map('strval', array_filter($modificadorIds, static function ($id): bool {
            return is_string($id) || is_int($id);
        })));
        foreach ($ids as $modificadorId) {
            if ($modificadorId === '') {
                continue;
            }
            $modificador = $this->db->queryOne(
                'SELECT m.id, m.nombre, m.precio_adicional'
                . ' FROM modificadores m JOIN grupos_modificador g ON g.id = m.grupo_id'
                . ' WHERE m.id = :id AND g.producto_id = :producto_id',
                ['id' => $modificadorId, 'producto_id' => $productoId]
            );
            if ($modificador === null) {
                throw new NotFoundException(
                    sprintf('El modificador "%s" no pertenece al producto indicado.', $modificadorId)
                );
            }
            $precio = $precio->add(Money::fromString((string) $modificador['precio_adicional']));
        }

        return $precio->amount();
    }

    // ==========================================================================
    // LISTADOS
    // ==========================================================================

    /**
     * Busqueda paginada de productos con filtros categoria_id / buscar
     * (ilike sobre nombre) / incluir_inactivos. Devuelve el contrato de
     * paginacion de la API (rows + total + pagina + por_pagina) y agrega
     * categoria_nombre a cada fila.
     *
     * @param array<string, mixed> $filtros
     * @return array{rows: array<int, array<string, mixed>>, total: int, pagina: int, por_pagina: int}
     */
    public function buscarProductos(int $pagina, int $porPagina, array $filtros = []): array
    {
        $condiciones = [];
        $params = [];
        if (!(bool) ($filtros['incluir_inactivos'] ?? false)) {
            $condiciones[] = 'activo = TRUE';
        }
        if (!empty($filtros['categoria_id'])) {
            $condiciones[] = 'categoria_id = :categoria_id';
            $params['categoria_id'] = (string) $filtros['categoria_id'];
        }
        $buscar = trim((string) ($filtros['buscar'] ?? ''));
        if ($buscar !== '') {
            // ilike del QueryBuilder: punto unico del dialecto (ILIKE nativo
            // en pgsql, UPPER(...) LIKE UPPER(...) en mysql/sqlite).
            $condiciones[] = $this->qb->ilike('nombre', 'buscar');
            $params['buscar'] = '%' . $buscar . '%';
        }
        $where = $condiciones === [] ? '' : ' WHERE ' . implode(' AND ', $condiciones);

        $pagina = max(1, $pagina);
        $porPagina = max(1, $porPagina);
        // Aritmetica de paginacion (offsets), no de montos: no rige BCMath.
        $offset = ($pagina - 1) * $porPagina;

        $filas = $this->db->query(
            'SELECT * FROM productos' . $where . ' ORDER BY nombre ASC'
            . $this->qb->limitClause($porPagina, $offset),
            $params
        );
        $total = (int) $this->db->scalar('SELECT COUNT(*) FROM productos' . $where, $params);

        if ($filas !== []) {
            $idsCategoria = array_values(array_unique(array_map(
                static fn (array $fila): string => (string) $fila['categoria_id'],
                $filas
            )));
            [$sqlCategorias, $paramsCategorias] = $this->qb->select(
                'categorias',
                ['id', 'nombre'],
                ['id IN' => $idsCategoria]
            );
            $nombres = [];
            foreach ($this->db->query($sqlCategorias, $paramsCategorias) as $categoria) {
                $nombres[(string) $categoria['id']] = (string) $categoria['nombre'];
            }
            foreach ($filas as &$fila) {
                $fila['categoria_nombre'] = $nombres[(string) $fila['categoria_id']] ?? null;
            }
            unset($fila);
        }

        return ['rows' => $filas, 'total' => $total, 'pagina' => $pagina, 'por_pagina' => $porPagina];
    }

    /** @return array<int, array<string, mixed>> */
    public function listadoCategorias(bool $soloActivas = true): array
    {
        $sql = 'SELECT * FROM categorias' . ($soloActivas ? ' WHERE activo = TRUE' : '') . ' ORDER BY nombre ASC';
        return $this->db->query($sql);
    }

    /**
     * Grupos de modificadores (con nombre de producto), opcionalmente de un producto.
     * @return array<int, array<string, mixed>>
     */
    public function grupos(?string $productoId = null): array
    {
        $sql = 'SELECT g.*, p.nombre AS producto_nombre'
            . ' FROM grupos_modificador g JOIN productos p ON p.id = g.producto_id';
        $params = [];
        if ($productoId !== null && $productoId !== '') {
            $sql .= ' WHERE g.producto_id = :producto_id';
            $params['producto_id'] = $productoId;
        }
        $sql .= ' ORDER BY p.nombre ASC, g.nombre ASC';
        return $this->db->query($sql, $params);
    }

    /** @return array<int, array<string, mixed>> */
    public function variantesDe(string $productoId): array
    {
        return $this->db->query(
            'SELECT * FROM variantes WHERE producto_id = :producto_id ORDER BY nombre ASC',
            ['producto_id' => $productoId]
        );
    }

    /** @return array<int, array<string, mixed>> */
    public function modificadoresDeGrupo(string $grupoId): array
    {
        $filas = $this->db->query(
            'SELECT id, nombre, precio_adicional FROM modificadores WHERE grupo_id = :grupo_id ORDER BY nombre ASC',
            ['grupo_id' => $grupoId]
        );
        $salida = [];
        foreach ($filas as $fila) {
            $salida[] = [
                'id' => (string) $fila['id'],
                'nombre' => (string) $fila['nombre'],
                'precio_adicional' => (string) $fila['precio_adicional'],
            ];
        }
        return $salida;
    }

    // ==========================================================================
    // CATEGORIAS
    // ==========================================================================

    /** @param array<string, mixed> $datos */
    public function crearCategoria(array $datos): string
    {
        return $this->insertarEn('categorias', [
            'nombre' => (string) $datos['nombre'],
            'activo' => self::aBool($datos['activo'] ?? true),
        ]);
    }

    /** @param array<string, mixed> $datos */
    public function actualizarCategoria(string $id, array $datos): void
    {
        $this->actualizarEn('categorias', $id, $datos);
    }

    /** @return array<string, mixed>|null */
    public function categoria(string $id): ?array
    {
        return $this->db->queryOne('SELECT * FROM categorias WHERE id = :id', ['id' => $id]);
    }

    /**
     * Unicidad de nombre de categoria en TODA la tabla (el esquema declara
     * categorias.nombre UNIQUE, incluidas las filas inactivas).
     */
    public function nombreCategoriaEnUso(string $nombre, ?string $exceptoId = null): bool
    {
        $sql = 'SELECT COUNT(*) FROM categorias WHERE ' . $this->qb->ilike('nombre', 'nombre');
        $params = ['nombre' => $nombre];
        if ($exceptoId !== null) {
            $sql .= ' AND id != :excepto';
            $params['excepto'] = $exceptoId;
        }
        return (int) $this->db->scalar($sql, $params) > 0;
    }

    // ==========================================================================
    // PRODUCTOS
    // ==========================================================================

    /**
     * Inserta un producto. La fila la construye el servicio (columnas del
     * esquema 003); las columnas ausentes toman los DEFAULT de la migracion.
     *
     * @param array<string, mixed> $datos
     */
    public function crearProducto(array $datos): string
    {
        return $this->insert($datos);
    }

    /** @param array<string, mixed> $datos */
    public function actualizarProducto(string $id, array $datos): void
    {
        if ($datos === []) {
            return;
        }
        $this->update($id, $datos);
    }

    /** Soft delete de producto: activo = false. */
    public function eliminarProducto(string $id): void
    {
        $this->update($id, ['activo' => 0]);
    }

    /** @return array<string, mixed>|null */
    public function producto(string $id): ?array
    {
        return $this->find($id);
    }

    /**
     * Unicidad de nombre de producto ENTRE ACTIVOS (el esquema no declara
     * UNIQUE en productos.nombre: la regla es de negocio, no de BD).
     */
    public function nombreProductoEnUso(string $nombre, ?string $exceptoId = null): bool
    {
        $sql = 'SELECT COUNT(*) FROM productos WHERE activo = TRUE AND ' . $this->qb->ilike('nombre', 'nombre');
        $params = ['nombre' => $nombre];
        if ($exceptoId !== null) {
            $sql .= ' AND id != :excepto';
            $params['excepto'] = $exceptoId;
        }
        return (int) $this->db->scalar($sql, $params) > 0;
    }

    // ==========================================================================
    // VARIANTES
    // ==========================================================================

    /** @param array<string, mixed> $datos */
    public function crearVariante(string $productoId, array $datos): string
    {
        return $this->insertarEn('variantes', [
            'producto_id' => $productoId,
            'nombre' => (string) $datos['nombre'],
            'ajuste_precio' => (string) ($datos['ajuste_precio'] ?? '0.00'),
            'stock_especifico' => (int) ($datos['stock_especifico'] ?? 0),
        ]);
    }

    /** @param array<string, mixed> $datos */
    public function actualizarVariante(string $id, array $datos): void
    {
        $this->actualizarEn('variantes', $id, $datos);
    }

    /**
     * Borrado FISICO de variante (el esquema no tiene soft delete para
     * variantes). Proteccion de integridad: si hay items_venta que
     * referencian la variante se rechaza con ConflictException.
     */
    public function eliminarVariante(string $id): void
    {
        $ventas = (int) $this->db->scalar(
            'SELECT COUNT(*) FROM items_venta WHERE variante_id = :id',
            ['id' => $id]
        );
        if ($ventas > 0) {
            throw new ConflictException('La variante tiene ventas registradas y no puede eliminarse.');
        }
        $this->db->execute('DELETE FROM variantes WHERE id = :id', ['id' => $id]);
    }

    /** @return array<string, mixed>|null */
    public function variante(string $id): ?array
    {
        return $this->db->queryOne('SELECT * FROM variantes WHERE id = :id', ['id' => $id]);
    }

    /**
     * Variante exigida de un producto (lanza NotFoundException si no existe
     * o pertenece a otro producto).
     */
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
    // GRUPOS DE MODIFICADORES
    // ==========================================================================

    /** @param array<string, mixed> $datos */
    public function crearGrupo(string $productoId, array $datos): string
    {
        return $this->insertarEn('grupos_modificador', [
            'producto_id' => $productoId,
            'nombre' => (string) $datos['nombre'],
            'es_obligatorio' => self::aBool($datos['es_obligatorio'] ?? false),
            'max_seleccion' => (int) $datos['max_seleccion'],
        ]);
    }

    /** @param array<string, mixed> $datos */
    public function actualizarGrupo(string $id, array $datos): void
    {
        $this->actualizarEn('grupos_modificador', $id, $datos);
    }

    /** Borrado fisico (los modificadores del grupo caen por ON DELETE CASCADE). */
    public function eliminarGrupo(string $id): void
    {
        $this->db->execute('DELETE FROM grupos_modificador WHERE id = :id', ['id' => $id]);
    }

    /** @return array<string, mixed>|null */
    public function grupo(string $id): ?array
    {
        return $this->db->queryOne('SELECT * FROM grupos_modificador WHERE id = :id', ['id' => $id]);
    }

    // ==========================================================================
    // MODIFICADORES
    // ==========================================================================

    /** @param array<string, mixed> $datos */
    public function crearModificador(string $grupoId, array $datos): string
    {
        return $this->insertarEn('modificadores', [
            'grupo_id' => $grupoId,
            'nombre' => (string) $datos['nombre'],
            'precio_adicional' => (string) $datos['precio_adicional'],
        ]);
    }

    /** @param array<string, mixed> $datos */
    public function actualizarModificador(string $id, array $datos): void
    {
        $this->actualizarEn('modificadores', $id, $datos);
    }

    /** Borrado fisico. */
    public function eliminarModificador(string $id): void
    {
        $this->db->execute('DELETE FROM modificadores WHERE id = :id', ['id' => $id]);
    }

    /** @return array<string, mixed>|null */
    public function modificador(string $id): ?array
    {
        return $this->db->queryOne('SELECT * FROM modificadores WHERE id = :id', ['id' => $id]);
    }

    // ==========================================================================
    // RECETAS
    // ==========================================================================

    /**
     * Receta activa del producto con sus ingredientes (nombre y costo del
     * producto ingrediente) o null si no tiene.
     *
     * @return array<string, mixed>|null
     */
    public function recetaDe(string $productoId): ?array
    {
        $receta = $this->db->queryOne(
            'SELECT * FROM recetas WHERE producto_id = :producto_id AND activo = TRUE',
            ['producto_id' => $productoId]
        );
        if ($receta === null) {
            return null;
        }
        $receta['ingredientes'] = $this->db->query(
            'SELECT i.id, i.producto_id, p.nombre, i.cantidad_porcion, i.es_opcional, p.costo'
            . ' FROM ingredientes_receta i JOIN productos p ON p.id = i.producto_id'
            . ' WHERE i.receta_id = :receta_id ORDER BY p.nombre ASC',
            ['receta_id' => $receta['id']]
        );
        return $receta;
    }

    /**
     * Upsert transaccional de la receta del producto: costo_porcion se
     * recalcula SIEMPRE con Money (SUM(cantidad_porcion * costo del
     * ingrediente) / rendimiento_porciones, HALF_UP) y los ingredientes se
     * borran y reinsertan.
     *
     * Validaciones de datos (aqui vive el calculo que requiere los costos):
     * - rendimiento_porciones >= 1.
     * - al menos un ingrediente; cantidad_porcion decimal > 0 de hasta 3 decimales.
     * - el ingrediente existe y no es el propio producto.
     *
     * @param array<string, mixed> $receta       ['nombre', 'rendimiento_porciones']
     * @param array<int, array<string, mixed>> $ingredientes [['producto_id','cantidad_porcion','es_opcional'], ...]
     */
    public function guardarReceta(string $productoId, array $receta, array $ingredientes): void
    {
        $nombre = trim((string) ($receta['nombre'] ?? ''));
        $rendimiento = (int) ($receta['rendimiento_porciones'] ?? 0);
        if ($nombre === '') {
            throw new ValidationException('Datos de entrada inválidos.', [
                'nombre' => ['El campo nombre es obligatorio.'],
            ]);
        }
        if ($rendimiento < 1) {
            throw new ValidationException('Datos de entrada inválidos.', [
                'rendimiento_porciones' => ['El rendimiento por porciones debe ser un entero mayor o igual a 1.'],
            ]);
        }
        if ($ingredientes === []) {
            throw new ValidationException('Datos de entrada inválidos.', [
                'ingredientes' => ['La receta requiere al menos un ingrediente.'],
            ]);
        }

        $costoTotal = Money::zero();
        $filas = [];
        foreach ($ingredientes as $ingrediente) {
            $ingredienteId = (string) ($ingrediente['producto_id'] ?? '');
            $cantidad = trim((string) ($ingrediente['cantidad_porcion'] ?? ''));
            if ($ingredienteId === '') {
                throw new ValidationException('Datos de entrada inválidos.', [
                    'ingredientes' => ['Cada ingrediente debe incluir producto_id.'],
                ]);
            }
            if (preg_match('/^\d+(\.\d{1,3})?$/', $cantidad) !== 1 || bccomp($cantidad, '0', 3) <= 0) {
                throw new ValidationException('Datos de entrada inválidos.', [
                    'ingredientes' => ['La cantidad por porción debe ser un decimal mayor que cero (hasta 3 decimales).'],
                ]);
            }
            $productoIngrediente = $this->db->queryOne(
                'SELECT id, nombre, costo FROM productos WHERE id = :id',
                ['id' => $ingredienteId]
            );
            if ($productoIngrediente === null) {
                throw new NotFoundException(
                    sprintf('El producto ingrediente "%s" no existe.', $ingredienteId)
                );
            }
            if ((string) $productoIngrediente['id'] === $productoId) {
                throw new ValidationException('Datos de entrada inválidos.', [
                    'ingredientes' => ['La receta no puede incluir al propio producto como ingrediente.'],
                ]);
            }
            $costoTotal = $costoTotal->add(
                Money::fromString((string) $productoIngrediente['costo'])->multiply($cantidad)
            );
            $filas[] = [
                'producto_id' => $ingredienteId,
                'cantidad_porcion' => self::decimal3($cantidad),
                'es_opcional' => self::aBool($ingrediente['es_opcional'] ?? false),
            ];
        }

        $costoPorcion = $costoTotal->divide((string) $rendimiento)->amount();

        $this->db->transactional(function () use ($productoId, $nombre, $rendimiento, $costoPorcion, $filas): void {
            $existente = $this->db->queryOne(
                'SELECT id FROM recetas WHERE producto_id = :producto_id',
                ['producto_id' => $productoId]
            );
            if ($existente !== null) {
                $recetaId = (string) $existente['id'];
                $this->db->execute(
                    'UPDATE recetas SET nombre = :nombre, rendimiento_porciones = :rendimiento,'
                    . ' costo_porcion = :costo_porcion, activo = 1, actualizado_en = :actualizado_en'
                    . ' WHERE id = :id',
                    [
                        'nombre' => $nombre,
                        'rendimiento' => $rendimiento,
                        'costo_porcion' => $costoPorcion,
                        'actualizado_en' => now_utc(),
                        'id' => $recetaId,
                    ]
                );
            } else {
                $recetaId = new_id();
                $this->db->execute(
                    'INSERT INTO recetas (id, producto_id, nombre, rendimiento_porciones, costo_porcion, activo, creado_en, actualizado_en)'
                    . ' VALUES (:id, :producto_id, :nombre, :rendimiento, :costo_porcion, 1, :creado_en, :actualizado_en)',
                    [
                        'id' => $recetaId,
                        'producto_id' => $productoId,
                        'nombre' => $nombre,
                        'rendimiento' => $rendimiento,
                        'costo_porcion' => $costoPorcion,
                        'creado_en' => now_utc(),
                        'actualizado_en' => now_utc(),
                    ]
                );
            }
            $this->db->execute('DELETE FROM ingredientes_receta WHERE receta_id = :receta_id', ['receta_id' => $recetaId]);
            foreach ($filas as $fila) {
                $this->db->execute(
                    'INSERT INTO ingredientes_receta (id, receta_id, producto_id, cantidad_porcion, es_opcional)'
                    . ' VALUES (:id, :receta_id, :producto_id, :cantidad_porcion, :es_opcional)',
                    [
                        'id' => new_id(),
                        'receta_id' => $recetaId,
                        'producto_id' => $fila['producto_id'],
                        'cantidad_porcion' => $fila['cantidad_porcion'],
                        'es_opcional' => $fila['es_opcional'],
                    ]
                );
            }
        });
    }

    // ==========================================================================
    // PRIVADOS
    // ==========================================================================

    /** Insert en una tabla del propio modulo con id generado por la app. */
    private function insertarEn(string $tabla, array $datos): string
    {
        $id = new_id();
        $datos = ['id' => $id] + $datos;
        [$sql, $params] = $this->qb->insert($tabla, $datos);
        $this->db->execute($sql, $params);
        return $id;
    }

    /** Update por id en una tabla del propio modulo (no-op si no hay cambios). */
    private function actualizarEn(string $tabla, string $id, array $datos): void
    {
        if ($datos === []) {
            return;
        }
        [$sql, $params] = $this->qb->update($tabla, $datos, ['id' => $id]);
        $this->db->execute($sql, $params);
    }

    /**
     * Normaliza los tipos de una fila de productos para el contrato publico
     * (booleans nativos, enteros y montos como string).
     *
     * @param array<string, mixed> $fila
     * @return array<string, mixed>
     */
    private function normalizarProducto(array $fila): array
    {
        $fila['id'] = (string) $fila['id'];
        $fila['categoria_id'] = (string) $fila['categoria_id'];
        $fila['nombre'] = (string) $fila['nombre'];
        $fila['precio_base_mxn'] = (string) $fila['precio_base_mxn'];
        $fila['costo'] = (string) $fila['costo'];
        $fila['stock_general'] = (int) $fila['stock_general'];
        $fila['stock_minimo'] = (int) $fila['stock_minimo'];
        $fila['tiempo_preparacion_seg'] = (int) $fila['tiempo_preparacion_seg'];
        $fila['tiene_variantes'] = (bool) $fila['tiene_variantes'];
        $fila['activo'] = (bool) $fila['activo'];
        return $fila;
    }

    /** Booleano portable a la columna BOOLEAN (1/0) en los tres drivers. */
    private static function aBool(mixed $valor): int
    {
        return ($valor === true || $valor === 1 || $valor === '1' || $valor === 'true') ? 1 : 0;
    }

    /** Cantidad decimal(10,3) como string de 3 decimales ('0.25' => '0.250'). */
    private static function decimal3(string $valor): string
    {
        try {
            return bcadd(trim($valor), '0', 3);
        } catch (InvalidArgumentException) {
            return '0.000';
        }
    }
}
