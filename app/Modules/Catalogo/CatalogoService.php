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

use Cig\Core\Config;
use Cig\Core\ConflictException;
use Cig\Core\Money;
use Cig\Core\NotFoundException;
use Cig\Core\ValidationException;
use Cig\Security\AuditLogger;
use InvalidArgumentException;

/**
 * Servicio del módulo Catálogo: reglas de negocio y auditoria de categorias,
 * productos, variantes, grupos de modificadores, modificadores y recetas.
 *
 * Regla transversal: TODA operacion de escritura audita con AuditLogger
 * (accion en MAYUSCULAS_CON_GUIONES, entidad = tabla del esquema 003).
 *
 * El stock NO se toca aqui: Inventario es el dueno del stock (seccion 7 de
 * DEVELOPMENT.md); este servicio solo lee/escribe columnas de catalogo.
 */
final class CatalogoService
{
    public function __construct(
        private readonly CatalogoRepository $repo,
        private readonly AuditLogger $auditoria,
        private readonly Config $config
    ) {
    }

    // ==========================================================================
    // LISTADOS Y DETALLES
    // ==========================================================================

    /**
     * Listado paginado de productos con filtros categoria_id, buscar (ilike
     * sobre nombre) e incluir_inactivos. Devuelve el contrato de listas de
     * la API: {data, total, pagina, por_pagina}.
     *
     * @param array<string, mixed> $filtros
     * @return array<string, mixed>
     */
    public function listadoProductos(int $pagina = 1, array $filtros = []): array
    {
        $porPagina = (int) $this->config->get('app.por_pagina', 20);
        if ($porPagina < 1) {
            $porPagina = 20;
        }
        $resultado = $this->repo->buscarProductos($pagina, $porPagina, [
            'categoria_id' => $filtros['categoria_id'] ?? null,
            'buscar' => $filtros['buscar'] ?? null,
            'incluir_inactivos' => (bool) ($filtros['incluir_inactivos'] ?? false),
        ]);
        return [
            'data' => $resultado['rows'],
            'total' => $resultado['total'],
            'pagina' => $resultado['pagina'],
            'por_pagina' => $resultado['por_pagina'],
        ];
    }

    /**
     * Detalle completo: producto activo + variantes + grupos con
     * modificadores + receta (null si no tiene).
     *
     * @return array<string, mixed>
     */
    public function detalleProducto(string $id): array
    {
        return [
            'producto' => $this->repo->findActivo($id),
            'variantes' => $this->repo->variantesDe($id),
            'grupos' => $this->repo->gruposConModificadores($id),
            'receta' => $this->repo->recetaDe($id),
        ];
    }

    /** @return array<int, array<string, mixed>> */
    public function listadoCategorias(bool $soloActivas = true): array
    {
        return $this->repo->listadoCategorias($soloActivas);
    }

    /** @return array<string, mixed> */
    public function categoria(string $id): array
    {
        $fila = $this->repo->categoria($id);
        if ($fila === null) {
            throw new NotFoundException('La categoría indicada no existe.');
        }
        return $fila;
    }

    /** @return array<int, array<string, mixed>> */
    public function listadoGrupos(?string $productoId = null): array
    {
        return $this->repo->grupos($productoId);
    }

    /** @return array<int, array<string, mixed>> */
    public function variantesDe(string $productoId): array
    {
        $this->repo->findActivo($productoId);
        return $this->repo->variantesDe($productoId);
    }

    /** @return array<int, array<string, mixed>> */
    public function modificadoresDeGrupo(string $grupoId): array
    {
        $grupo = $this->repo->grupo($grupoId);
        if ($grupo === null) {
            throw new NotFoundException('El grupo de modificadores indicado no existe.');
        }
        return $this->repo->modificadoresDeGrupo($grupoId);
    }

    // ==========================================================================
    // CATEGORIAS
    // ==========================================================================

    /** @param array<string, mixed> $datos */
    public function crearCategoria(array $datos): string
    {
        $nombre = trim((string) ($datos['nombre'] ?? ''));
        if ($nombre === '') {
            throw new ValidationException('Datos de entrada inválidos.', [
                'nombre' => ['El campo nombre es obligatorio.'],
            ]);
        }
        if ($this->repo->nombreCategoriaEnUso($nombre)) {
            throw new ConflictException('Ya existe una categoría con ese nombre.');
        }
        $id = $this->repo->crearCategoria(['nombre' => $nombre, 'activo' => true]);
        $this->auditar('CREAR_CATEGORIA', 'categorias', $id, null, ['nombre' => $nombre, 'activo' => true]);
        return $id;
    }

    /** @param array<string, mixed> $datos */
    public function actualizarCategoria(string $id, array $datos): void
    {
        $actual = $this->repo->categoria($id);
        if ($actual === null) {
            throw new NotFoundException('La categoría indicada no existe.');
        }
        $nombre = trim((string) ($datos['nombre'] ?? ''));
        if ($nombre === '') {
            throw new ValidationException('Datos de entrada inválidos.', [
                'nombre' => ['El campo nombre es obligatorio.'],
            ]);
        }
        if ($this->repo->nombreCategoriaEnUso($nombre, $id)) {
            throw new ConflictException('Ya existe una categoría con ese nombre.');
        }
        $this->repo->actualizarCategoria($id, ['nombre' => $nombre]);
        $this->auditar(
            'ACTUALIZAR_CATEGORIA',
            'categorias',
            $id,
            ['nombre' => (string) $actual['nombre']],
            ['nombre' => $nombre]
        );
    }

    /** Soft delete de categoria (activo = false). */
    public function eliminarCategoria(string $id): void
    {
        $actual = $this->repo->categoria($id);
        if ($actual === null) {
            throw new NotFoundException('La categoría indicada no existe.');
        }
        $this->repo->actualizarCategoria($id, ['activo' => 0]);
        $this->auditar(
            'ELIMINAR_CATEGORIA',
            'categorias',
            $id,
            ['nombre' => (string) $actual['nombre'], 'activo' => (bool) $actual['activo']],
            ['nombre' => (string) $actual['nombre'], 'activo' => false]
        );
    }

    // ==========================================================================
    // PRODUCTOS
    // ==========================================================================

    /**
     * Crea un producto. Columnas ausentes toman los DEFAULT del esquema 003
     * (stock_general 0, stock_minimo 5, tiempo_preparacion_seg 300,
     * tiene_variantes FALSE, activo TRUE): el servicio no duplica defaults.
     *
     * @param array<string, mixed> $datos
     */
    public function crearProducto(array $datos): string
    {
        $errores = [];
        $nombre = trim((string) ($datos['nombre'] ?? ''));
        if ($nombre === '') {
            $errores['nombre'][] = 'El campo nombre es obligatorio.';
        }
        $categoriaId = (string) ($datos['categoria_id'] ?? '');
        if ($categoriaId === '') {
            $errores['categoria_id'][] = 'El campo categoria_id es obligatorio.';
        }
        $precioBase = $this->monto($datos, 'precio_base_mxn', $errores);
        $costo = $this->monto($datos, 'costo', $errores);
        if ($errores !== []) {
            throw new ValidationException('Datos de entrada inválidos.', $errores);
        }

        $categoria = $this->repo->categoria($categoriaId);
        if ($categoria === null || !(bool) $categoria['activo']) {
            throw new NotFoundException('La categoría indicada no existe o está desactivada.');
        }
        if ($this->repo->nombreProductoEnUso($nombre)) {
            throw new ConflictException('Ya existe un producto con ese nombre.');
        }

        $fila = [
            'categoria_id' => $categoriaId,
            'nombre' => $nombre,
            'precio_base_mxn' => $precioBase,
            'costo' => $costo,
        ];
        $fila = $this->camposOpcionalesProducto($datos, $fila);

        $id = $this->repo->crearProducto($fila);
        $this->auditar('CREAR_PRODUCTO', 'productos', $id, null, $fila);
        return $id;
    }

    /**
     * Actualizacion parcial: solo se aplican los campos presentes.
     *
     * @param array<string, mixed> $datos
     */
    public function actualizarProducto(string $id, array $datos): void
    {
        $actual = $this->repo->producto($id);
        if ($actual === null) {
            throw new NotFoundException('El producto indicado no existe.');
        }

        $errores = [];
        $cambios = [];
        if (array_key_exists('nombre', $datos)) {
            $nombre = trim((string) $datos['nombre']);
            if ($nombre === '') {
                $errores['nombre'][] = 'El campo nombre no puede estar vacío.';
            } else {
                $cambios['nombre'] = $nombre;
            }
        }
        if (array_key_exists('categoria_id', $datos)) {
            $categoriaId = (string) $datos['categoria_id'];
            if ($categoriaId === '') {
                $errores['categoria_id'][] = 'El campo categoria_id no puede estar vacío.';
            } else {
                $categoria = $this->repo->categoria($categoriaId);
                if ($categoria === null || !(bool) $categoria['activo']) {
                    throw new NotFoundException('La categoría indicada no existe o está desactivada.');
                }
                $cambios['categoria_id'] = $categoriaId;
            }
        }
        foreach (['precio_base_mxn', 'costo'] as $campo) {
            if (array_key_exists($campo, $datos)) {
                $monto = $this->montoOpcional($datos[$campo], $campo, $errores);
                if ($monto !== null) {
                    $cambios[$campo] = $monto;
                }
            }
        }
        if ($errores !== []) {
            throw new ValidationException('Datos de entrada inválidos.', $errores);
        }

        if (isset($cambios['nombre']) && $this->repo->nombreProductoEnUso($cambios['nombre'], $id)) {
            throw new ConflictException('Ya existe un producto con ese nombre.');
        }

        $cambios = $this->camposOpcionalesProducto($datos, $cambios);
        if ($cambios === []) {
            return;
        }

        $this->repo->actualizarProducto($id, $cambios);
        $this->auditar(
            'ACTUALIZAR_PRODUCTO',
            'productos',
            $id,
            $this->resumenProducto($actual),
            $this->resumenProducto(array_merge($actual, $cambios))
        );
    }

    /** Soft delete de producto (activo = false); audita estado anterior y nuevo. */
    public function eliminarProducto(string $id): void
    {
        $actual = $this->repo->producto($id);
        if ($actual === null) {
            throw new NotFoundException('El producto indicado no existe.');
        }
        $this->repo->eliminarProducto($id);
        $this->auditar(
            'ELIMINAR_PRODUCTO',
            'productos',
            $id,
            $this->resumenProducto($actual),
            $this->resumenProducto(array_merge($actual, ['activo' => 0]))
        );
    }

    // ==========================================================================
    // VARIANTES
    // ==========================================================================

    /** @param array<string, mixed> $datos */
    public function crearVariante(string $productoId, array $datos): string
    {
        $this->repo->findActivo($productoId);
        $errores = [];
        $nombre = trim((string) ($datos['nombre'] ?? ''));
        if ($nombre === '') {
            $errores['nombre'][] = 'El campo nombre es obligatorio.';
        }
        $ajuste = $this->monto($datos, 'ajuste_precio', $errores);
        if ($errores !== []) {
            throw new ValidationException('Datos de entrada inválidos.', $errores);
        }
        $fila = [
            'nombre' => $nombre,
            'ajuste_precio' => (string) $ajuste,
            'stock_especifico' => (int) ($datos['stock_especifico'] ?? 0),
        ];
        $id = $this->repo->crearVariante($productoId, $fila);
        $this->auditar('CREAR_VARIANTE', 'variantes', $id, null, $fila + ['producto_id' => $productoId]);
        return $id;
    }

    /** @param array<string, mixed> $datos */
    public function actualizarVariante(string $id, array $datos): void
    {
        $actual = $this->repo->variante($id);
        if ($actual === null) {
            throw new NotFoundException('La variante indicada no existe.');
        }
        $errores = [];
        $cambios = [];
        if (array_key_exists('nombre', $datos)) {
            $nombre = trim((string) $datos['nombre']);
            if ($nombre === '') {
                $errores['nombre'][] = 'El campo nombre no puede estar vacío.';
            } else {
                $cambios['nombre'] = $nombre;
            }
        }
        if (array_key_exists('ajuste_precio', $datos)) {
            $ajuste = $this->montoOpcional($datos['ajuste_precio'], 'ajuste_precio', $errores);
            if ($ajuste !== null) {
                $cambios['ajuste_precio'] = $ajuste;
            }
        }
        if (array_key_exists('stock_especifico', $datos)) {
            $cambios['stock_especifico'] = (int) $datos['stock_especifico'];
        }
        if ($errores !== []) {
            throw new ValidationException('Datos de entrada inválidos.', $errores);
        }
        if ($cambios === []) {
            return;
        }
        $this->repo->actualizarVariante($id, $cambios);
        $this->auditar('ACTUALIZAR_VARIANTE', 'variantes', $id, $actual, array_merge($actual, $cambios));
    }

    /**
     * Borrado fisico de variante: el repositorio rechaza con
     * ConflictException si hay ventas (items_venta) que la referencian.
     */
    public function eliminarVariante(string $id): void
    {
        $actual = $this->repo->variante($id);
        if ($actual === null) {
            throw new NotFoundException('La variante indicada no existe.');
        }
        $this->repo->eliminarVariante($id);
        $this->auditar('ELIMINAR_VARIANTE', 'variantes', $id, $actual, null);
    }

    // ==========================================================================
    // GRUPOS DE MODIFICADORES
    // ==========================================================================

    /** @param array<string, mixed> $datos */
    public function crearGrupo(string $productoId, array $datos): string
    {
        $this->repo->findActivo($productoId);
        $errores = [];
        $nombre = trim((string) ($datos['nombre'] ?? ''));
        if ($nombre === '') {
            $errores['nombre'][] = 'El campo nombre es obligatorio.';
        }
        $maxSeleccion = $datos['max_seleccion'] ?? null;
        if ($maxSeleccion === null || !is_numeric($maxSeleccion) || (int) $maxSeleccion < 1) {
            $errores['max_seleccion'][] = 'El campo max_seleccion debe ser un entero mayor o igual a 1.';
        }
        if (array_key_exists('es_obligatorio', $datos) && !self::esBooleano($datos['es_obligatorio'])) {
            $errores['es_obligatorio'][] = 'El campo es_obligatorio debe ser verdadero o falso.';
        }
        if ($errores !== []) {
            throw new ValidationException('Datos de entrada inválidos.', $errores);
        }
        $fila = [
            'nombre' => $nombre,
            'es_obligatorio' => self::aBool($datos['es_obligatorio'] ?? false),
            'max_seleccion' => (int) $maxSeleccion,
        ];
        $id = $this->repo->crearGrupo($productoId, $fila);
        $this->auditar('CREAR_GRUPO', 'grupos_modificador', $id, null, $fila + ['producto_id' => $productoId]);
        return $id;
    }

    /** @param array<string, mixed> $datos */
    public function actualizarGrupo(string $id, array $datos): void
    {
        $actual = $this->repo->grupo($id);
        if ($actual === null) {
            throw new NotFoundException('El grupo de modificadores indicado no existe.');
        }
        $errores = [];
        $cambios = [];
        if (array_key_exists('nombre', $datos)) {
            $nombre = trim((string) $datos['nombre']);
            if ($nombre === '') {
                $errores['nombre'][] = 'El campo nombre no puede estar vacío.';
            } else {
                $cambios['nombre'] = $nombre;
            }
        }
        if (array_key_exists('max_seleccion', $datos)) {
            if (!is_numeric($datos['max_seleccion']) || (int) $datos['max_seleccion'] < 1) {
                $errores['max_seleccion'][] = 'El campo max_seleccion debe ser un entero mayor o igual a 1.';
            } else {
                $cambios['max_seleccion'] = (int) $datos['max_seleccion'];
            }
        }
        if (array_key_exists('es_obligatorio', $datos)) {
            if (!self::esBooleano($datos['es_obligatorio'])) {
                $errores['es_obligatorio'][] = 'El campo es_obligatorio debe ser verdadero o falso.';
            } else {
                $cambios['es_obligatorio'] = self::aBool($datos['es_obligatorio']);
            }
        }
        if ($errores !== []) {
            throw new ValidationException('Datos de entrada inválidos.', $errores);
        }
        if ($cambios === []) {
            return;
        }
        $this->repo->actualizarGrupo($id, $cambios);
        $this->auditar('ACTUALIZAR_GRUPO', 'grupos_modificador', $id, $actual, array_merge($actual, $cambios));
    }

    public function eliminarGrupo(string $id): void
    {
        $actual = $this->repo->grupo($id);
        if ($actual === null) {
            throw new NotFoundException('El grupo de modificadores indicado no existe.');
        }
        $this->repo->eliminarGrupo($id);
        $this->auditar('ELIMINAR_GRUPO', 'grupos_modificador', $id, $actual, null);
    }

    // ==========================================================================
    // MODIFICADORES
    // ==========================================================================

    /** @param array<string, mixed> $datos */
    public function crearModificador(string $grupoId, array $datos): string
    {
        $grupo = $this->repo->grupo($grupoId);
        if ($grupo === null) {
            throw new NotFoundException('El grupo de modificadores indicado no existe.');
        }
        $errores = [];
        $nombre = trim((string) ($datos['nombre'] ?? ''));
        if ($nombre === '') {
            $errores['nombre'][] = 'El campo nombre es obligatorio.';
        }
        $precio = $this->monto($datos, 'precio_adicional', $errores);
        if ($errores !== []) {
            throw new ValidationException('Datos de entrada inválidos.', $errores);
        }
        $fila = ['nombre' => $nombre, 'precio_adicional' => $precio];
        $id = $this->repo->crearModificador($grupoId, $fila);
        $this->auditar('CREAR_MODIFICADOR', 'modificadores', $id, null, $fila + ['grupo_id' => $grupoId]);
        return $id;
    }

    /** @param array<string, mixed> $datos */
    public function actualizarModificador(string $id, array $datos): void
    {
        $actual = $this->repo->modificador($id);
        if ($actual === null) {
            throw new NotFoundException('El modificador indicado no existe.');
        }
        $errores = [];
        $cambios = [];
        if (array_key_exists('nombre', $datos)) {
            $nombre = trim((string) $datos['nombre']);
            if ($nombre === '') {
                $errores['nombre'][] = 'El campo nombre no puede estar vacío.';
            } else {
                $cambios['nombre'] = $nombre;
            }
        }
        if (array_key_exists('precio_adicional', $datos)) {
            $precio = $this->montoOpcional($datos['precio_adicional'], 'precio_adicional', $errores);
            if ($precio !== null) {
                $cambios['precio_adicional'] = $precio;
            }
        }
        if ($errores !== []) {
            throw new ValidationException('Datos de entrada inválidos.', $errores);
        }
        if ($cambios === []) {
            return;
        }
        $this->repo->actualizarModificador($id, $cambios);
        $this->auditar('ACTUALIZAR_MODIFICADOR', 'modificadores', $id, $actual, array_merge($actual, $cambios));
    }

    public function eliminarModificador(string $id): void
    {
        $actual = $this->repo->modificador($id);
        if ($actual === null) {
            throw new NotFoundException('El modificador indicado no existe.');
        }
        $this->repo->eliminarModificador($id);
        $this->auditar('ELIMINAR_MODIFICADOR', 'modificadores', $id, $actual, null);
    }

    // ==========================================================================
    // RECETAS
    // ==========================================================================

    /**
     * Upsert de la receta del producto (costo_porcion recalculado con Money
     * dentro del repositorio). El producto debe existir y estar activo.
     *
     * @param array<string, mixed> $receta       ['nombre', 'rendimiento_porciones']
     * @param array<int, array<string, mixed>> $ingredientes
     */
    public function guardarReceta(string $productoId, array $receta, array $ingredientes): void
    {
        $producto = $this->repo->findActivo($productoId);
        $this->repo->guardarReceta($productoId, $receta, $ingredientes);
        $this->auditar(
            'GUARDAR_RECETA',
            'recetas',
            $productoId,
            null,
            [
                'nombre' => (string) ($receta['nombre'] ?? ''),
                'rendimiento_porciones' => (int) ($receta['rendimiento_porciones'] ?? 0),
                'ingredientes' => count($ingredientes),
            ],
            ['producto' => (string) $producto['nombre']]
        );
    }

    /** @return array<string, mixed>|null */
    public function recetaDe(string $productoId): ?array
    {
        $this->repo->findActivo($productoId);
        return $this->repo->recetaDe($productoId);
    }

    // ==========================================================================
    // PRIVADOS
    // ==========================================================================

    /**
     * Copia a $fila los campos opcionales presentes en $datos (columnas del
     * esquema 003); los ausentes quedan a cargo de los DEFAULT de la BD.
     *
     * @param array<string, mixed> $datos
     * @param array<string, mixed> $fila
     * @return array<string, mixed>
     */
    private function camposOpcionalesProducto(array $datos, array $fila): array
    {
        if (array_key_exists('descripcion', $datos)) {
            $fila['descripcion'] = $datos['descripcion'] === null ? null : (string) $datos['descripcion'];
        }
        foreach (['stock_general', 'stock_minimo', 'tiempo_preparacion_seg'] as $campo) {
            if (array_key_exists($campo, $datos) && $datos[$campo] !== null && $datos[$campo] !== '') {
                $fila[$campo] = (int) $datos[$campo];
            }
        }
        if (array_key_exists('tiene_variantes', $datos)) {
            $fila['tiene_variantes'] = self::aBool($datos['tiene_variantes']);
        }
        return $fila;
    }

    /**
     * Monto requerido: normalizado con Money ('95' => '95.00') o error de
     * validacion acumulado en $errores.
     *
     * @param array<string, mixed> $datos
     * @param array<string, array<int, string>> $errores
     */
    private function monto(array $datos, string $campo, array &$errores): ?string
    {
        $valor = $datos[$campo] ?? null;
        if ($valor === null || $valor === '') {
            $errores[$campo][] = sprintf('El campo %s es obligatorio.', $campo);
            return null;
        }
        return $this->montoOpcional($valor, $campo, $errores);
    }

    /**
     * @param array<string, array<int, string>> $errores
     */
    private function montoOpcional(mixed $valor, string $campo, array &$errores): ?string
    {
        if ($valor === null || $valor === '') {
            $errores[$campo][] = sprintf('El campo %s es obligatorio.', $campo);
            return null;
        }
        if (!is_string($valor) && !is_int($valor)) {
            $errores[$campo][] = sprintf('El campo %s debe ser un monto decimal válido.', $campo);
            return null;
        }
        try {
            return Money::fromString((string) $valor)->amount();
        } catch (InvalidArgumentException) {
            $errores[$campo][] = sprintf('El campo %s debe ser un monto decimal válido.', $campo);
            return null;
        }
    }

    /**
     * Resumen estable del producto para los estados de auditoria.
     *
     * @param array<string, mixed> $producto
     * @return array<string, mixed>
     */
    private function resumenProducto(array $producto): array
    {
        return [
            'nombre' => (string) ($producto['nombre'] ?? ''),
            'categoria_id' => (string) ($producto['categoria_id'] ?? ''),
            'precio_base_mxn' => (string) ($producto['precio_base_mxn'] ?? ''),
            'costo' => (string) ($producto['costo'] ?? ''),
            'activo' => (bool) ($producto['activo'] ?? false),
        ];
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

    private static function esBooleano(mixed $valor): bool
    {
        return in_array($valor, [true, false, 1, 0, '1', '0', 'true', 'false'], true);
    }

    private static function aBool(mixed $valor): int
    {
        return ($valor === true || $valor === 1 || $valor === '1' || $valor === 'true') ? 1 : 0;
    }
}
