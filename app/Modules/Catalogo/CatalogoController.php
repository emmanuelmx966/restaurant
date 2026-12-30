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

use Cig\Core\HttpException;
use Cig\Core\Request;
use Cig\Core\Response;
use Cig\Security\Validator;

/**
 * Endpoints HTTP del módulo Catálogo (DEVELOPMENT.md seccion 5, prefijo
 * /api/catalogo). Valida la entrada con Cig\Security\Validator y responde
 * JSON segun el contrato de respuestas de la API:
 *
 * - Exito: {"data": ...} (200) o {"data": ..., "mensaje": "..."} (201 en creacion).
 * - Listas paginadas: {"data", "total", "pagina", "por_pagina"}.
 * - Error: {"error", "status", "detalles"} con el estado correspondiente
 *   (404/409/422); el 422 incluye detalles.errors por campo.
 *
 * Los permisos los resuelve el middleware de las rutas (auth/roles/csrf):
 * este controlador no repite esa logica.
 */
final class CatalogoController
{
    public function __construct(private readonly CatalogoService $catalogo)
    {
    }

    // ==========================================================================
    // CATEGORIAS: GET|POST /api/catalogo/categorias, GET|PUT|DELETE .../{id}
    // ==========================================================================

    public function indexCategorias(Request $req, array $params): Response
    {
        $soloActivas = !in_array((string) $req->queryParam('incluir_inactivas', ''), ['1', 'true'], true);
        return Response::json(['data' => $this->catalogo->listadoCategorias($soloActivas)]);
    }

    public function storeCategoria(Request $req, array $params): Response
    {
        $validador = Validator::make($req->body(), ['nombre' => 'required|max:255']);
        if ($validador->fails()) {
            return self::invalido($validador->errors());
        }
        try {
            $id = $this->catalogo->crearCategoria($validador->validated());
        } catch (HttpException $e) {
            return self::error($e);
        }
        return Response::json([
            'data' => ['id' => $id] + $validador->validated(),
            'mensaje' => 'Categoría creada correctamente.',
        ], 201);
    }

    public function showCategoria(Request $req, array $params): Response
    {
        try {
            return Response::json(['data' => $this->catalogo->categoria((string) $params['id'])]);
        } catch (HttpException $e) {
            return self::error($e);
        }
    }

    public function updateCategoria(Request $req, array $params): Response
    {
        $validador = Validator::make($req->body(), ['nombre' => 'required|max:255']);
        if ($validador->fails()) {
            return self::invalido($validador->errors());
        }
        try {
            $this->catalogo->actualizarCategoria((string) $params['id'], $validador->validated());
        } catch (HttpException $e) {
            return self::error($e);
        }
        return Response::json([
            'data' => ['id' => (string) $params['id']] + $validador->validated(),
        ]);
    }

    public function destroyCategoria(Request $req, array $params): Response
    {
        try {
            $this->catalogo->eliminarCategoria((string) $params['id']);
        } catch (HttpException $e) {
            return self::error($e);
        }
        return Response::json(['data' => ['id' => (string) $params['id'], 'eliminado' => true]]);
    }

    // ==========================================================================
    // PRODUCTOS: GET|POST /api/catalogo/productos, GET|PUT|DELETE .../{id}
    // ==========================================================================

    public function indexProductos(Request $req, array $params): Response
    {
        $filtros = [
            'categoria_id' => $req->queryParam('categoria_id'),
            'buscar' => $req->queryParam('buscar'),
            'incluir_inactivos' => in_array(
                (string) $req->queryParam('incluir_inactivos', ''),
                ['1', 'true'],
                true
            ),
        ];
        $pagina = (int) $req->queryParam('pagina', 1);
        // listadoProductos ya devuelve el contrato de listas paginadas
        // {data, total, pagina, por_pagina} de la seccion 5.
        return Response::json($this->catalogo->listadoProductos($pagina, $filtros));
    }

    public function storeProducto(Request $req, array $params): Response
    {
        $validador = Validator::make($req->body(), self::reglasProducto(true));
        if ($validador->fails()) {
            return self::invalido($validador->errors());
        }
        $datos = self::mapearProducto($validador->validated());
        try {
            $id = $this->catalogo->crearProducto($datos);
        } catch (HttpException $e) {
            return self::error($e);
        }
        return Response::json([
            'data' => ['id' => $id] + $datos,
            'mensaje' => 'Producto creado correctamente.',
        ], 201);
    }

    public function showProducto(Request $req, array $params): Response
    {
        try {
            return Response::json(['data' => $this->catalogo->detalleProducto((string) $params['id'])]);
        } catch (HttpException $e) {
            return self::error($e);
        }
    }

    public function updateProducto(Request $req, array $params): Response
    {
        $validador = Validator::make($req->body(), self::reglasProducto(false));
        if ($validador->fails()) {
            return self::invalido($validador->errors());
        }
        $datos = self::mapearProducto($validador->validated());
        try {
            $this->catalogo->actualizarProducto((string) $params['id'], $datos);
        } catch (HttpException $e) {
            return self::error($e);
        }
        return Response::json(['data' => ['id' => (string) $params['id']] + $datos]);
    }

    public function destroyProducto(Request $req, array $params): Response
    {
        try {
            $this->catalogo->eliminarProducto((string) $params['id']);
        } catch (HttpException $e) {
            return self::error($e);
        }
        return Response::json(['data' => ['id' => (string) $params['id'], 'eliminado' => true]]);
    }

    // ==========================================================================
    // VARIANTES: GET|POST /api/catalogo/productos/{id}/variantes,
    //            PUT|DELETE /api/catalogo/variantes/{id}
    // ==========================================================================

    public function indexVariantes(Request $req, array $params): Response
    {
        try {
            return Response::json(['data' => $this->catalogo->variantesDe((string) $params['id'])]);
        } catch (HttpException $e) {
            return self::error($e);
        }
    }

    public function storeVariante(Request $req, array $params): Response
    {
        $validador = Validator::make($req->body(), [
            'nombre' => 'required|max:255',
            'ajuste_precio' => 'required|money',
            'stock_especifico' => 'integer',
        ]);
        if ($validador->fails()) {
            return self::invalido($validador->errors());
        }
        try {
            $id = $this->catalogo->crearVariante((string) $params['id'], $validador->validated());
        } catch (HttpException $e) {
            return self::error($e);
        }
        return Response::json([
            'data' => ['id' => $id, 'producto_id' => (string) $params['id']] + $validador->validated(),
            'mensaje' => 'Variante creada correctamente.',
        ], 201);
    }

    public function updateVariante(Request $req, array $params): Response
    {
        $validador = Validator::make($req->body(), [
            'nombre' => 'max:255',
            'ajuste_precio' => 'money',
            'stock_especifico' => 'integer',
        ]);
        if ($validador->fails()) {
            return self::invalido($validador->errors());
        }
        try {
            $this->catalogo->actualizarVariante((string) $params['id'], $validador->validated());
        } catch (HttpException $e) {
            return self::error($e);
        }
        return Response::json(['data' => ['id' => (string) $params['id']] + $validador->validated()]);
    }

    public function destroyVariante(Request $req, array $params): Response
    {
        try {
            $this->catalogo->eliminarVariante((string) $params['id']);
        } catch (HttpException $e) {
            return self::error($e);
        }
        return Response::json(['data' => ['id' => (string) $params['id'], 'eliminado' => true]]);
    }

    // ==========================================================================
    // GRUPOS: GET|POST /api/catalogo/grupos, PUT|DELETE /api/catalogo/grupos/{id}
    // ==========================================================================

    public function indexGrupos(Request $req, array $params): Response
    {
        $productoId = $req->queryParam('producto_id');
        return Response::json([
            'data' => $this->catalogo->listadoGrupos(is_string($productoId) && $productoId !== '' ? $productoId : null),
        ]);
    }

    public function storeGrupo(Request $req, array $params): Response
    {
        $validador = Validator::make($req->body(), [
            'producto_id' => 'required|max:24',
            'nombre' => 'required|max:255',
            'es_obligatorio' => 'required|boolean',
            'max_seleccion' => 'required|integer|min:1',
        ]);
        if ($validador->fails()) {
            return self::invalido($validador->errors());
        }
        $datos = $validador->validated();
        $productoId = (string) $datos['producto_id'];
        unset($datos['producto_id']);
        try {
            $id = $this->catalogo->crearGrupo($productoId, $datos);
        } catch (HttpException $e) {
            return self::error($e);
        }
        return Response::json([
            'data' => ['id' => $id, 'producto_id' => $productoId] + $datos,
            'mensaje' => 'Grupo de modificadores creado correctamente.',
        ], 201);
    }

    public function updateGrupo(Request $req, array $params): Response
    {
        $validador = Validator::make($req->body(), [
            'nombre' => 'max:255',
            'es_obligatorio' => 'boolean',
            'max_seleccion' => 'integer|min:1',
        ]);
        if ($validador->fails()) {
            return self::invalido($validador->errors());
        }
        try {
            $this->catalogo->actualizarGrupo((string) $params['id'], $validador->validated());
        } catch (HttpException $e) {
            return self::error($e);
        }
        return Response::json(['data' => ['id' => (string) $params['id']] + $validador->validated()]);
    }

    public function destroyGrupo(Request $req, array $params): Response
    {
        try {
            $this->catalogo->eliminarGrupo((string) $params['id']);
        } catch (HttpException $e) {
            return self::error($e);
        }
        return Response::json(['data' => ['id' => (string) $params['id'], 'eliminado' => true]]);
    }

    // ==========================================================================
    // MODIFICADORES: GET|POST /api/catalogo/grupos/{id}/modificadores,
    //               PUT|DELETE /api/catalogo/modificadores/{id}
    // ==========================================================================

    public function indexModificadores(Request $req, array $params): Response
    {
        try {
            return Response::json(['data' => $this->catalogo->modificadoresDeGrupo((string) $params['id'])]);
        } catch (HttpException $e) {
            return self::error($e);
        }
    }

    public function storeModificador(Request $req, array $params): Response
    {
        $validador = Validator::make($req->body(), [
            'nombre' => 'required|max:255',
            'precio_adicional' => 'required|money',
        ]);
        if ($validador->fails()) {
            return self::invalido($validador->errors());
        }
        try {
            $id = $this->catalogo->crearModificador((string) $params['id'], $validador->validated());
        } catch (HttpException $e) {
            return self::error($e);
        }
        return Response::json([
            'data' => ['id' => $id, 'grupo_id' => (string) $params['id']] + $validador->validated(),
            'mensaje' => 'Modificador creado correctamente.',
        ], 201);
    }

    public function updateModificador(Request $req, array $params): Response
    {
        $validador = Validator::make($req->body(), [
            'nombre' => 'max:255',
            'precio_adicional' => 'money',
        ]);
        if ($validador->fails()) {
            return self::invalido($validador->errors());
        }
        try {
            $this->catalogo->actualizarModificador((string) $params['id'], $validador->validated());
        } catch (HttpException $e) {
            return self::error($e);
        }
        return Response::json(['data' => ['id' => (string) $params['id']] + $validador->validated()]);
    }

    public function destroyModificador(Request $req, array $params): Response
    {
        try {
            $this->catalogo->eliminarModificador((string) $params['id']);
        } catch (HttpException $e) {
            return self::error($e);
        }
        return Response::json(['data' => ['id' => (string) $params['id'], 'eliminado' => true]]);
    }

    // ==========================================================================
    // RECETA: GET|PUT /api/catalogo/productos/{id}/receta
    // ==========================================================================

    public function showReceta(Request $req, array $params): Response
    {
        try {
            $receta = $this->catalogo->recetaDe((string) $params['id']);
        } catch (HttpException $e) {
            return self::error($e);
        }
        if ($receta === null) {
            return Response::json([
                'error' => 'El producto no tiene una receta activa registrada.',
                'status' => 404,
            ], 404);
        }
        return Response::json(['data' => $receta]);
    }

    public function guardarReceta(Request $req, array $params): Response
    {
        $validador = Validator::make($req->body(), [
            'nombre' => 'required|max:255',
            'rendimiento_porciones' => 'required|integer|min:1',
        ]);
        $errores = $validador->errors();
        $ingredientes = $req->input('ingredientes');
        if (!is_array($ingredientes) || $ingredientes === []) {
            $errores['ingredientes'] = ['El campo ingredientes debe ser un arreglo con al menos un ingrediente.'];
        } else {
            foreach ($ingredientes as $indice => $ingrediente) {
                if (!is_array($ingrediente) || !is_string($ingrediente['producto_id'] ?? null) || $ingrediente['producto_id'] === '') {
                    $errores['ingredientes'][] = sprintf('El ingrediente %d debe incluir producto_id.', (int) $indice);
                    continue;
                }
                $cantidad = $ingrediente['cantidad_porcion'] ?? null;
                if (!is_string($cantidad) && !is_int($cantidad)) {
                    $errores['ingredientes'][] = sprintf('La cantidad_porcion del ingrediente %d es obligatoria.', (int) $indice);
                    continue;
                }
                if (preg_match('/^\d+(\.\d{1,3})?$/', trim((string) $cantidad)) !== 1) {
                    $errores['ingredientes'][] = sprintf(
                        'La cantidad_porcion del ingrediente %d debe ser un decimal positivo de hasta 3 decimales.',
                        (int) $indice
                    );
                }
            }
        }
        if ($errores !== []) {
            return self::invalido($errores);
        }

        $datos = $validador->validated();
        try {
            $this->catalogo->guardarReceta((string) $params['id'], $datos, $ingredientes);
        } catch (HttpException $e) {
            return self::error($e);
        }
        return Response::json([
            'data' => [
                'producto_id' => (string) $params['id'],
                'nombre' => (string) $datos['nombre'],
                'rendimiento_porciones' => (int) $datos['rendimiento_porciones'],
                'ingredientes' => count($ingredientes),
            ],
            'mensaje' => 'Receta guardada correctamente.',
        ]);
    }

    // ==========================================================================
    // PRIVADOS
    // ==========================================================================

    /** Reglas de validacion de producto; el precio viaja como precio_base en la API. */
    private static function reglasProducto(bool $creacion): array
    {
        $requerido = $creacion ? 'required|' : '';
        return [
            'nombre' => $requerido . 'max:255',
            'categoria_id' => $requerido . 'max:24',
            'descripcion' => 'max_bytes:2000',
            'precio_base' => $requerido . 'money',
            'costo' => $requerido . 'money',
            'stock_general' => 'integer',
            'stock_minimo' => 'integer',
            'tiempo_preparacion_seg' => 'integer',
            'tiene_variantes' => 'boolean',
        ];
    }

    /**
     * Mapea el nombre de la API (precio_base) a la columna del esquema
     * (precio_base_mxn) para el servicio.
     *
     * @param array<string, mixed> $datos
     * @return array<string, mixed>
     */
    private static function mapearProducto(array $datos): array
    {
        if (array_key_exists('precio_base', $datos)) {
            $datos['precio_base_mxn'] = $datos['precio_base'];
            unset($datos['precio_base']);
        }
        return $datos;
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
