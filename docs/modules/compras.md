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

# Compras y Proveedores (app/Modules/Compras + app/Modules/Proveedores)

Órdenes de compra, recepción de mercancía y cuentas por pagar, más el catálogo de
proveedores. Fuente: `app/Modules/Compras/*` y `app/Modules/Proveedores/*`.

## Propósito

Comprar insumos a proveedores: emitir la orden, recibir la mercancía (único punto de
entrada de stock por compras), generar la cuenta por pagar al completar la orden y
pagarla con o sin caja abierta.

## Tablas (migración 010_compras.sql)

- `proveedores` (razon_social UNIQUE, contacto, email, telefono, direccion,
  activo).
- `ordenes_compra` (numero_orden INT UNIQUE, proveedor_id, estado CHECK
  EMITIDA/PARCIALMENTE_RECIBIDA/RECIBIDA/CANCELADA, fecha_emision,
  fecha_recepcion, notas, usuario_id).
- `items_orden_compra` (orden_id, producto_id, cantidad_ordenada,
  cantidad_recibida, precio_unitario, subtotal).
- `recepciones_mercancia` (orden_id, usuario_id, fecha, notas, items TEXT con el
  detalle JSON de la recepción).
- `cuentas_por_pagar` (proveedor_id, orden_compra_id, monto, monto_pagado, estado
  CHECK PENDIENTE/PARCIALMENTE_PAGADA/PAGADA/VENCIDA, fecha_emision,
  fecha_vencimiento, fecha_pago, gasto_operativo_id, notas).
- Escribe además: movimientos de inventario (ENTRADA, referencia `RECEPCION`) y
  `gastos_operativos` al pagar con caja abierta.

## Endpoints

Lectura: ADMIN, GERENTE, INVITADO_AUDITORIA. Escritura: ADMIN, GERENTE (+CSRF).

| Método | Ruta | Cuerpo |
|---|---|---|
| GET/POST | `/api/proveedores` | `{razon_social, contacto?, email?, telefono?, direccion?, activo?}` |
| GET/PUT/DELETE | `/api/proveedores/{id}` | - |
| GET | `/api/compras/ordenes` | Filtros `estado`, `pagina` |
| POST | `/api/compras/ordenes` | `{proveedor_id, items:[{producto_id, cantidad, precio}], notas?}` -> 201 |
| GET | `/api/compras/ordenes/{id}` | Datos, items, total y cuenta asociada |
| POST | `/api/compras/ordenes/{id}/recibir` | `{items:[{item_orden_id, cantidad}], notas?}` |
| POST | `/api/compras/ordenes/{id}/cancelar` | `{motivo}` |
| GET | `/api/compras/cuentas-pagar` | Filtros `estado`, `proveedor_id`, `vencidas`, `pagina` |
| GET | `/api/compras/cuentas-pagar/{id}` | - |
| POST | `/api/compras/cuentas-pagar/{id}/pagar` | `{monto, metodo, notas?}` -> incluye `saldo_pendiente` |

## Reglas de negocio

### Regla de oro

La actualización de inventario solo ocurre mediante recepciones autorizadas. El
ÚNICO camino de entrada de stock por compras es `recibir()`; `crearOrden` no toca
inventario y `cancelar()` jamás revierte lo ya recibido (una orden parcialmente
recibida se cancela solo en su remanente).

### Órdenes

- Creación: proveedor existente y activo; items con producto activo del catálogo
  (`CatalogoRepository::findActivo`), cantidad int > 0 y precio Money > 0; subtotal
  por item = precio x cantidad (Money) y total de la orden acumulado con Money.
- `numero_orden` folio INT único con candado asesor (lock 910020 del módulo).
- Estado inicial EMITIDA.

### Recepción (regla solicitado-vs-recibido)

- Solo órdenes EMITIDA o PARCIALMENTE_RECIBIDA (409
  `La orden está {estado}; no se puede recibir mercancía.`).
- Cada `item_orden_id` debe pertenecer a la orden (422).
- La cantidad ACUMULADA (ya recibida + esta recepción) no puede exceder la
  ordenada; el mensaje exacto es 409:
  `Se recibirían {n} unidades de {producto} pero la orden solo tiene {m}.`
- Transaccional: registra la recepción (detalle JSON), incrementa lo recibido y
  llama `InventarioService::registrarEntrada` (referencia `RECEPCION`) DENTRO de
  la transacción: si algo falla, recepción y stock se deshacen juntos.
- Al completarse la orden: estado RECIBIDA con fecha, y la cuenta por pagar se
  crea UNA sola vez por orden (idempotente ante recepciones sucesivas) con
  `monto = total de la orden`, estado PENDIENTE y `fecha_vencimiento = ahora + 30
  días` (crédito estándar). Si falta mercancía, el estado es
  PARCIALMENTE_RECIBIDA.

### Cancelación

- Solo EMITIDA o PARCIALMENTE_RECIBIDA (409 en otro caso); exige `motivo`
  (guardado en notas); no revierte inventario recibido (quedó en existencias).

### Cuentas por pagar

- Pago: monto > 0 y no mayor al saldo pendiente (409 `El monto excede el saldo
  pendiente ({saldo}).`); pagar una cuenta ya PAGADA lanza 409.
- Con caja abierta: el pago crea un gasto operativo en la sesión activa
  (descripción `Pago proveedor {razon_social}: orden {numero}` — o
  `Pago proveedor {razon_social}` si no tiene orden —, moneda MXN) y guarda
  `gasto_operativo_id`. Sin caja abierta el pago procede igual pero NO crea
  gasto (queda registrado `sin_caja = true` en auditoría). El `metodo` del pago
  no tiene columna en el esquema: se conserva solo en la auditoría.
- `monto_pagado` acumula con Money; estado PAGADA cuando el pago cubre el total
  (estampa `fecha_pago`), PARCIALMENTE_PAGADA en caso contrario.
- La respuesta del pago incluye `saldo_pendiente`.

### Proveedores

- `razon_social` obligatoria y única (409); email con formato válido cuando se
  envía; baja lógica (`activo = 0`); el detalle incluye resumen de órdenes y
  cuentas asociadas.

## Eventos de auditoría

`ORDEN_COMPRA_CREADA`, `ORDEN_COMPRA_CANCELADA` (entidad `ORDEN_COMPRA`),
recepción auditada por `ENTRADA_INVENTARIO` (referencia RECEPCION),
`CUENTA_PAGADA` (entidad `CUENTA_POR_PAGAR`), más el CRUD de `proveedores`.

## Ejemplo de uso (service)

```php
// $service es Cig\Modules\Compras\ComprasService resuelto del contenedor.
$ordenId = $service->crearOrden($proveedorId, [
    ['producto_id' => $productoId, 'cantidad' => 24, 'precio' => '38.50'],
], 'Reposición semanal', $usuarioId);

// Recepcion parcial: 'item_orden_id' es el id de la linea de la orden.
$service->recibir($ordenId, [
    ['item_orden_id' => $itemId, 'cantidad' => 12],
], null, $usuarioId);
// Estado: PARCIALMENTE_RECIBIDA; entrada de inventario 12 unidades.

// Pago de la cuenta generada al completar la orden:
$cuenta = $service->pagarCuenta($cuentaId, '924.00', 'TRANSFERENCIA', null, $usuarioId);
// $cuenta['saldo_pendiente'] === '0.00' cuando queda PAGADA.
```
