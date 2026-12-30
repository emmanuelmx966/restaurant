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

# Inventario (app/Modules/Inventario)

Existencias, movimientos, almacenes, mermas, ajustes y transferencias. Fuente:
`app/Modules/Inventario/*`.

## Propósito

Ser el dueño único del stock. Los contratos `registrarSalida`/`registrarEntrada`/
`restaurarPorReferencia` corren DENTRO de la transacción del módulo invocador
(Ventas, Compras), de modo que un fallo de stock revierte la operación completa.

## Tablas (migración 011_inventario.sql)

- `almacenes` (codigo UNIQUE, nombre, descripcion, activo). La semilla crea
  `ALM-001` "Almacén Principal".
- `movimientos_inventario` (tipo CHECK ENTRADA/SALIDA/AJUSTE/TRANSFERENCIA,
  producto_id, almacen_id, almacen_destino_id, cantidad DECIMAL(10,3),
  stock_antes, stock_despues, referencia_tipo, referencia_id, usuario_id).
- `mermas` (producto_id, cantidad, motivo, justificacion, costo_estimado,
  usuario_id).
- `transferencias_inventario` (producto_id, origen, destino, cantidad, usuario_id,
  estado, notas).
- `ajustes_inventario` (producto_id, cantidad_sistema, cantidad_fisica,
  diferencia, motivo, usuario_id).

## Endpoints

Lectura: ADMIN, GERENTE, CAJERO, COCINA, INVITADO_AUDITORIA. Escritura: ADMIN,
GERENTE (+CSRF).

| Método | Ruta | Cuerpo |
|---|---|---|
| GET/POST | `/api/inventario/almacenes` | `{codigo, nombre, descripcion?}` |
| GET/PUT/DELETE | `/api/inventario/almacenes/{id}` | - |
| GET | `/api/inventario/existencias` | Filtro `almacen_id` |
| GET | `/api/inventario/movimientos` | Filtros + paginación |
| POST | `/api/inventario/movimientos` | `{tipo: ENTRADA|SALIDA, items, almacen_id?, referencia_id?}` |
| POST | `/api/inventario/ajustes` | `{producto_id, cantidad_fisica, motivo}` |
| POST | `/api/inventario/transferencias` | `{producto_id, cantidad, origen, destino, notas?}` |
| POST | `/api/inventario/mermas` | `{producto_id, cantidad, motivo, justificacion?}` |

## Reglas de negocio

### Contratos de módulo (sección 7 de DEVELOPMENT.md)

```php
// InventarioService: todos corren DENTRO de la transacción del invocador
registrarSalida(array $items, string $refTipo, string $refId, string $usuarioId, ?string $almacenId = null): void
restaurarPorReferencia(string $refTipo, string $refId, string $usuarioId): void
registrarEntrada(array $items, string $refTipo, string $refId, string $usuarioId, ?string $almacenId = null): void
existencias(?string $almacenId = null): array
```

- `registrarSalida`: por cada item (`producto_id`, `cantidad` int > 0,
  `variante_id` opcional) valida stock suficiente y lanza ConflictException con el
  mensaje EXACTO `Stock insuficiente de {producto}: disponible {n}, requerido {m}.`
  (y el análogo para variantes). Descuenta `productos.stock_general`, la variante si
  aplica, e inserta el movimiento SALIDA con stock_antes/stock_despues.
- `restaurarPorReferencia`: IDEMPOTENTE (si ya existe ENTRADA con esa referencia,
  no hace nada); por cada SALIDA de la referencia crea una ENTRADA espejo con la
  misma cantidad y el stock recalculado al momento de restaurar. La usa la anulación
  de ventas.
- `registrarEntrada`: espejo de salida sin validación de stock (las entradas
  suman), usada por la recepción de compras (referencia `RECEPCION`).
- El stock NUNCA queda negativo: la validación precede a toda escritura.

### Ajustes (conteo físico)

- `cantidad_fisica` numerica >= 0, `motivo` obligatorio; si el conteo coincide con
  el sistema lanza 422 (`El conteo físico coincide con el sistema; no hay ajuste
  que registrar.`).
- Registra la fila en `ajustes_inventario` (cantidad_sistema, cantidad_fisica,
  diferencia), actualiza el stock al conteo físico e inserta movimiento AJUSTE con
  referencia `CONTEO_FISICO`.

### Transferencias

- Origen y destino distintos (422), almacenes existentes y activos, cantidad >= 1.
- Registra `transferencias_inventario` + movimiento TRANSFERENCIA (con
  almacen_id = origen y almacen_destino_id = destino). NO cambia el stock central:
  el esquema no desglosa stock por almacén; el movimiento queda para conciliación
  (stock_antes == stock_despues).

### Mermas

- `cantidad` decimal (10,3) > 0, `motivo` obligatorio.
- `costo_estimado = cantidad x costo del producto` (Money).
- Descuenta el stock central (la cantidad decimal se redondea a entero para
  `stock_general`; nunca por debajo de 0 y con validación de stock suficiente) e
  inserta movimiento SALIDA con referencia `MERMA`.

### Movimientos manuales

- `POST /api/inventario/movimientos` solo admite `tipo` ENTRADA o SALIDA con su
  array `items`; los movimientos de sistema (AJUSTE, TRANSFERENCIA y los
  generados por ventas/compras) se crean por sus flujos propios.

## Eventos de auditoría

`SALIDA_INVENTARIO`, `ENTRADA_INVENTARIO`, `RESTAURACION_INVENTARIO` (entidad
`movimientos_inventario`, id = referencia), `AJUSTE_INVENTARIO` (entidad
`ajustes_inventario`), `REGISTRAR_TRANSFERENCIA` (entidad
`transferencias_inventario`), `REGISTRAR_MERMA` (entidad `mermas`), más el CRUD de
almacenes.

## Ejemplo de uso (service)

```php
// $service es Cig\Modules\Inventario\InventarioService resuelto del contenedor.
// Dentro de la transaccion de la venta:
$service->registrarSalida(
    [['producto_id' => $productoId, 'variante_id' => null, 'cantidad' => 2]],
    'VENTA',
    $ventaId,
    $usuarioId
);

// Anulacion de la venta: restaura exactamente lo salido (idempotente).
$service->restaurarPorReferencia('VENTA', $ventaId, $usuarioId);

$existencias = $service->existencias();  // [['producto_id', 'nombre', 'existencia', 'stock_minimo', 'costo'], ...]
```
