<!--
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
-->

# Catálogo (app/Modules/Catalogo)

Categorías, productos, variantes, grupos de modificadores, modificadores y recetas.
Fuente: `app/Modules/Catalogo/*`.

## Propósito

Mantener el catálogo vendible con precios en MXN y la estructura
producto -> variantes / grupos de modificadores -> modificadores, más la receta por
producto. Es la AUTORIDAD de precios: expone `precioUnitario()` que congela el precio
de un item al momento de la venta/pedido.

## Tablas (migración 003_catalogo.sql)

- `categorias` (nombre UNIQUE, activo).
- `productos` (categoria_id FK, nombre, descripcion, precio_base_mxn, costo,
  stock_general, stock_minimo, tiempo_preparacion_seg, tiene_variantes, activo;
  índice por nombre; la unicidad de nombre la valida el service, no la BD).
- `variantes` (producto_id FK CASCADE, nombre, ajuste_precio, stock_especifico).
- `grupos_modificador` (producto_id FK CASCADE, nombre, es_obligatorio,
  max_seleccion).
- `modificadores` (grupo_id FK CASCADE, nombre, precio_adicional).
- `recetas` (producto_id UNIQUE FK, nombre, rendimiento_porciones,
  costo_porcion, activo).
- `ingredientes_receta` (receta_id FK CASCADE, producto_id FK, cantidad_porcion,
  es_opcional).

## Endpoints

Lectura: ADMIN, GERENTE, CAJERO, COCINA, INVITADO_AUDITORIA. Escritura: ADMIN,
GERENTE (+CSRF).

| Método | Ruta |
|---|---|
| GET/POST | `/api/catalogo/categorias` |
| GET/PUT/DELETE | `/api/catalogo/categorias/{id}` |
| GET/POST | `/api/catalogo/productos` (filtros `categoria_id`, `buscar`, `incluir_inactivos`) |
| GET/PUT/DELETE | `/api/catalogo/productos/{id}` |
| GET/POST | `/api/catalogo/productos/{id}/variantes` |
| PUT/DELETE | `/api/catalogo/variantes/{id}` |
| GET/POST | `/api/catalogo/grupos` (filtro `producto_id`) |
| PUT/DELETE | `/api/catalogo/grupos/{id}` |
| GET/POST | `/api/catalogo/grupos/{id}/modificadores` |
| PUT/DELETE | `/api/catalogo/modificadores/{id}` |
| GET/PUT | `/api/catalogo/productos/{id}/receta` |

Validaciones principales del controller:

- Categoría: `nombre` required|max:255.
- Producto (creación): `nombre`, `categoria_id`, `precio_base_mxn` (money),
  `costo` (money); opcionales `descripcion`, `stock_general`, `stock_minimo`,
  `tiempo_preparacion_seg`, `tiene_variantes`.
- Variante: `nombre` required|max:255, `ajuste_precio` required|money,
  `stock_especifico` integer.
- Grupo: `producto_id` required, `nombre` required|max:255, `es_obligatorio`
  required|boolean, `max_seleccion` required|integer|min:1.
- Modificador: `nombre` required|max:255, `precio_adicional` required|money.
- Receta: `nombre` required|max:255, `rendimiento_porciones`
  required|integer|min:1, más `ingredientes` (array).

## Reglas de negocio

- Unicidad de nombres case-insensitive de categorías y productos validada por el
  service (409: `Ya existe una categoría con ese nombre.` /
  `Ya existe un producto con ese nombre.`); la BD solo indexa `productos.nombre`.
- Soft-delete de categorías y productos (`activo = 0`), con auditoría del estado
  anterior y nuevo. Las variantes se borran físicamente, pero el repositorio
  rechaza (409) si hay ventas (`items_venta`) que las referencian; los grupos y
  modificadores se borran en cascada física.
- El producto debe pertenecer a una categoría ACTIVA (404 en otro caso).
- Columnas de producto ausentes al crear toman los DEFAULT de la BD (stock_general
  0, stock_minimo 5, tiempo_preparacion_seg 300, tiene_variantes FALSE).
- Receta: upsert por producto (`uq_recetas_producto_id`); `costo_porcion` se
  recalcula con Money dentro del repositorio a partir de los ingredientes.
- El stock NO se toca aquí: Inventario es el dueño del stock; el catálogo solo
  lee/escribe sus columnas.

## Contratos públicos (consumidos por Ventas/Pedidos/POS)

```php
// CatalogoRepository
findActivo(string $id): array                 // producto + categoria; NotFoundException si no existe/inactivo
findVarianteActiva(string $productoId, string $varianteId): array
gruposConModificadores(string $productoId): array  // grupos con sus modificadores activos
precioUnitario(string $productoId, ?string $varianteId, array $modificadorIds): string
```

`precioUnitario` es el precio congelado: `precio_base_mxn + ajuste_precio de la
variante + precio_adicional de cada modificador` (ids únicos), todo sumado con
Money y devuelto como string de 2 decimales. Si un modificador no pertenece a un
grupo del producto lanza NotFoundException.

## Eventos de auditoría

`CREAR_CATEGORIA`, `ACTUALIZAR_CATEGORIA`, `ELIMINAR_CATEGORIA`, `CREAR_PRODUCTO`,
`ACTUALIZAR_PRODUCTO`, `ELIMINAR_PRODUCTO`, `CREAR_VARIANTE`, `ACTUALIZAR_VARIANTE`,
`ELIMINAR_VARIANTE`, `CREAR_GRUPO`, `ACTUALIZAR_GRUPO`, `ELIMINAR_GRUPO`,
`CREAR_MODIFICADOR`, `ACTUALIZAR_MODIFICADOR`, `ELIMINAR_MODIFICADOR`,
`GUARDAR_RECETA` (entidades: `categorias`, `productos`, `variantes`,
`grupos_modificador`, `modificadores`, `recetas`).

## Ejemplo de uso (service)

```php
// $service es Cig\Modules\Catalogo\CatalogoService resuelto del contenedor.
$categoriaId = $service->crearCategoria(['nombre' => 'Bebidas']);
$productoId = $service->crearProducto([
    'categoria_id' => $categoriaId,
    'nombre' => 'Hamburguesa',
    'precio_base_mxn' => '95.00',
    'costo' => '38.50',
    'tiene_variantes' => true,
]);

// Precio congelado para la venta (autoridad del catalogo):
$precio = $repo->precioUnitario($productoId, $varianteId, [$modificadorTocinoId]);
// p.ej. '95.00' + '25.00' + '15.00' => '135.00'
```
