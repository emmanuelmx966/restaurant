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

use Cig\Core\Router;
use Cig\Middleware\AuthMiddleware;
use Cig\Middleware\CsrfMiddleware;
use Cig\Modules\Catalogo\CatalogoController;

/**
 * Rutas del módulo Catálogo (DEVELOPMENT.md seccion 5, matriz de la seccion 4:
 * Catálogo es R/E para ADMIN y GERENTE, R para CAJERO, COCINA e
 * INVITADO_AUDITORIA). El middleware se referencia por class-string;
 * 'roles:...' lo instancia el Router con la lista de roles permitidos.
 */
return static function (Router $router): void {
    $lectura = [AuthMiddleware::class, 'roles:ADMIN,GERENTE,CAJERO,COCINA,INVITADO_AUDITORIA'];
    $escritura = [AuthMiddleware::class, 'roles:ADMIN,GERENTE', CsrfMiddleware::class];

    // Categorías.
    $router->get('/api/catalogo/categorias', [CatalogoController::class, 'indexCategorias'], $lectura);
    $router->post('/api/catalogo/categorias', [CatalogoController::class, 'storeCategoria'], $escritura);
    $router->get('/api/catalogo/categorias/{id}', [CatalogoController::class, 'showCategoria'], $lectura);
    $router->put('/api/catalogo/categorias/{id}', [CatalogoController::class, 'updateCategoria'], $escritura);
    $router->delete('/api/catalogo/categorias/{id}', [CatalogoController::class, 'destroyCategoria'], $escritura);

    // Productos.
    $router->get('/api/catalogo/productos', [CatalogoController::class, 'indexProductos'], $lectura);
    $router->post('/api/catalogo/productos', [CatalogoController::class, 'storeProducto'], $escritura);
    $router->get('/api/catalogo/productos/{id}', [CatalogoController::class, 'showProducto'], $lectura);
    $router->put('/api/catalogo/productos/{id}', [CatalogoController::class, 'updateProducto'], $escritura);
    $router->delete('/api/catalogo/productos/{id}', [CatalogoController::class, 'destroyProducto'], $escritura);

    // Variantes (alta y listado por producto; edición y borrado por id).
    $router->get('/api/catalogo/productos/{id}/variantes', [CatalogoController::class, 'indexVariantes'], $lectura);
    $router->post('/api/catalogo/productos/{id}/variantes', [CatalogoController::class, 'storeVariante'], $escritura);
    $router->put('/api/catalogo/variantes/{id}', [CatalogoController::class, 'updateVariante'], $escritura);
    $router->delete('/api/catalogo/variantes/{id}', [CatalogoController::class, 'destroyVariante'], $escritura);

    // Grupos de modificadores.
    $router->get('/api/catalogo/grupos', [CatalogoController::class, 'indexGrupos'], $lectura);
    $router->post('/api/catalogo/grupos', [CatalogoController::class, 'storeGrupo'], $escritura);
    $router->put('/api/catalogo/grupos/{id}', [CatalogoController::class, 'updateGrupo'], $escritura);
    $router->delete('/api/catalogo/grupos/{id}', [CatalogoController::class, 'destroyGrupo'], $escritura);

    // Modificadores (alta y listado por grupo; edición y borrado por id).
    $router->get('/api/catalogo/grupos/{id}/modificadores', [CatalogoController::class, 'indexModificadores'], $lectura);
    $router->post('/api/catalogo/grupos/{id}/modificadores', [CatalogoController::class, 'storeModificador'], $escritura);
    $router->put('/api/catalogo/modificadores/{id}', [CatalogoController::class, 'updateModificador'], $escritura);
    $router->delete('/api/catalogo/modificadores/{id}', [CatalogoController::class, 'destroyModificador'], $escritura);

    // Receta del producto (GET consulta, PUT upsert).
    $router->get('/api/catalogo/productos/{id}/receta', [CatalogoController::class, 'showReceta'], $lectura);
    $router->put('/api/catalogo/productos/{id}/receta', [CatalogoController::class, 'guardarReceta'], $escritura);
};
