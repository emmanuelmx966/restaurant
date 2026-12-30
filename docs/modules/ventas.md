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

# Ventas / POS (app/Modules/Ventas)

LA TRANSACCIÓN MAESTRA del sistema. Fuente: `app/Modules/Ventas/*`.

## Propósito

Registrar la venta POS de forma transaccional completa: caja activa, precios
congelados, validaciones de grupos de modificadores, promoción y descuento manual,
desglose de IVA, propina, pagos multimoneda exactos, folio con candado asesor,
salida de inventario, puntos de lealtad, liberación de mesa, pedido espejo para
cocina y auditoría. Además el listado, detalle y anulación.

## Tablas (migración 005_ventas.sql + 004/007/008/009/012)

- `ventas` (numero_venta INT UNIQUE, usuario_id, cierre_caja_id, monto_subtotal,
  monto_descuento, monto_iva, monto_total, moneda CHECK MXN/USD, tipo_cambio,
  estado CHECK COMPLETADA/ANULADA, fecha_hora, mesa_id, cliente_id).
- `items_venta` (producto_id, variante_id, cantidad, precio_unitario_congelado,
  subtotal, notas).
- `modificadores_aplicados_venta` (item_venta_id, modificador_id_original,
  nombre_modificador_copia, precio_cobrado_copia).
- `pagos_venta` (metodo CHECK EFECTIVO/TARJETA/TRANSFERENCIA, moneda CHECK
  MXN/USD, monto_pagado, monto_recibido, cambio, codigo_autorizacion,
  folio_operacion).
- `descuentos_aplicados` (promocion_id, monto, porcentaje, motivo,
  autorizado_por_id, tipo CHECK MANUAL/PROMOCION).
- Escribe además (transaccional): `propinas` (dominio Turnos), movimiento de
  inventario vía `InventarioService`, puntos vía `ClientesService`,
  `mesas.estado` vía `MesasRepository` y pedido espejo vía `PedidosService`.

## Endpoints

| Método | Ruta | Roles |
|---|---|---|
| GET | `/api/ventas` | ADMIN, GERENTE, CAJERO, INVITADO_AUDITORIA |
| POST | `/api/ventas` | ADMIN, GERENTE, CAJERO (+CSRF) |
| GET | `/api/ventas/{id}` | ADMIN, GERENTE, CAJERO, INVITADO_AUDITORIA |
| POST | `/api/ventas/{id}/anular` | ADMIN, GERENTE (+CSRF) |

Filtros de listado: `estado` (COMPLETADA/ANULADA), `fecha_desde`, `fecha_hasta`,
`usuario_id`, `mesa_id`, `cliente_id`, `pagina`, `por_pagina`.

## POST /api/ventas — cuerpo de entrada

```json
{
  "cliente_id": null, "mesa_id": null, "moneda": "MXN", "propina": "0.00",
  "promocion_id": null, "descuento": {"monto": "0.00", "motivo": "..."},
  "crear_pedido": true,
  "items": [
    {"producto_id": "...", "variante_id": null, "cantidad": 2,
     "modificador_ids": ["..."], "notas": "sin cebolla"}
  ],
  "pagos": [
    {"metodo": "EFECTIVO", "moneda": "MXN", "monto": "200.00",
     "monto_recibido": "250.00", "codigo_autorizacion": null, "folio_operacion": null}
  ]
}
```

Validación del controller (422 con claves anidadas `items.N.campo` /
`pagos.N.campo`):

- Escalares: `moneda` required|in:MXN,USD; `propina` money; `cliente_id`,
  `mesa_id`, `promocion_id` max:24; `crear_pedido` boolean.
- `descuento` opcional: `monto` required|money, `motivo` required|max:255.
- `items` requerido no vacío; cada item: `producto_id` required|max:24,
  `variante_id` max:24, `cantidad` required|integer|min:1, `notas` max:500,
  `modificador_ids` array.
- `pagos` requerido no vacío, máximo 3; cada pago: `metodo`
  required|in:EFECTIVO,TARJETA,TRANSFERENCIA; `moneda` required|in:MXN,USD;
  `monto` required|money; `monto_recibido` money; `codigo_autorizacion` y
  `folio_operacion` max:255.

## La transacción maestra, paso a paso (VentasService::registrar)

1. **Caja activa**: `CajaRepository::sesionActiva()`; sin caja abierta lanza 409
   `Debe abrir caja antes de registrar ventas.` De la sesión se toma el
   `tipo_cambio_dia`.
2. **Reglas básicas**: items no vacío, pagos no vacío, máximo 3 pagos, moneda
   MXN/USD, propina no negativa.
3. **Resolución de items contra el catálogo**: producto activo (404 si no),
   variante perteneciente al producto (404), grupos de modificadores con sus
   reglas: un grupo `es_obligatorio` exige selección (422 `El grupo {nombre} es
   obligatorio.`) y `max_seleccion` limita la cantidad (422 `El grupo {nombre}
   admite como máximo {n} modificadores.`); un modificador ajeno al producto lanza
   422. Los modificadores duplicados se cobran una sola vez (dedupe preservando
   orden). Precio congelado por item:
   `CatalogoRepository::precioUnitario(base + variante + modificadores)`. Los
   precios del catálogo son MXN; si la venta se cobra en USD, el subtotal bruto se
   convierte dividiendo por el tipo de cambio de la caja.
4. **Descuentos**: promoción (resuelta con `PromocionesService::aplicables` +
   `calcularDescuento`; si la promoción no aplica a esos productos lanza 422
   `La promoción no es aplicable a estos productos.` — nunca descuenta en
   silencio) y/o descuento manual (`descuento.monto` + `motivo` obligatorio si el
   monto es positivo). El monto de la promoción calculado sobre precios MXN se
   convierte a USD si la venta es en USD. El descuento total no puede igualar ni
   exceder el subtotal (422).
5. **IVA** desde `config/app.php` (`app.iva.tasa` = 16.00,
   `app.iva.incluido_en_precio` = true por defecto):
   - incluido en el precio: `monto_iva = base x tasa / (100 + tasa)` (con
     base = subtotal bruto - descuento; con 100.00 y 16% incluido el IVA es
     13.79 exacto) y `monto_total = base`;
   - precio neto: `monto_iva = base x tasa/100` y se agrega al total.
   `monto_subtotal` se persiste NETO de descuento (bruto de items - descuento).
6. **Propina**: SIEMPRE se suma DESPUÉS del IVA.
7. **Pagos**: cada pago declara SU moneda; método válido; monto > 0;
   TARJETA exige `codigo_autorizacion`, TRANSFERENCIA exige `folio_operacion`
   (422). `monto_recibido` ausente = cobro exacto. En EFECTIVO exige
   recibido >= monto y `cambio = recibido - monto`; los electrónicos cobran
   exacto con cambio 0 (422 en otro caso). Conversión a la divisa base con el
   tipo de cambio de la caja (USD->MXN multiplica, MXN->USD divide). La suma de
   los pagos convertidos debe ser EXACTAMENTE `monto_total` (comparación Money a
   centavos; 422 `La suma de los pagos ({x}) no cubre exactamente el total ({y}).`).
8. **Persistencia transaccional** (`transactional`): todo lo siguiente se revierte
   ante cualquier fallo:
   - `numero_venta` con candado asesor DENTRO de la transacción (nunca duplicado
     entre cajeros concurrentes);
   - fila de `ventas` (incluye `tipo_cambio` cuando la venta es USD);
   - items congelados + copia de nombre y precio de cada modificador aplicado;
   - pagos;
   - descuentos (fila PROMOCION y/o MANUAL con porcentaje sobre subtotal bruto);
   - salida de inventario (`InventarioService::registrarSalida`, referencia
     `VENTA`): sin stock lanza ConflictException y el rollback es automático
     (verificado en pruebas);
   - propina en `propinas` (origen VENTA) cuando es positiva;
   - puntos de lealtad del cliente (`ClientesService::acumularPuntos`);
   - liberación de mesa (`MesasRepository::cambiarEstado(mesa, 'DISPONIBLE')`);
   - pedido espejo canal POS / modalidad LOCAL (`PedidosService::crearDesdeVenta`)
     SOLO si `crear_pedido = true`.
9. **Auditoría** (fuera de la transacción, best-effort): `VENTA_REGISTRADA` con
   numero, total, moneda y metadatos (cierre, items, pagos, cliente, mesa,
   pedido).
10. **Respuesta 201** (claves nulas omitidas):

```json
{"data": {"venta_id": "...", "numero_venta": 5, "monto_subtotal": "100.00",
          "monto_descuento": "0.00", "monto_iva": "13.79", "monto_total": "100.00",
          "cambio": "50.00", "puntos_ganados": 19, "pedido_id": "..."},
 "mensaje": "Venta registrada."}
```

`cambio` es la suma de los cambios de los pagos en EFECTIVO.

## Anulación (POST /api/ventas/{id}/anular, solo ADMIN/GERENTE)

- Cuerpo: `{motivo}` required|max_bytes:500.
- La venta pasa a `ANULADA` (nunca se borra), se restaura el inventario por
  referencia (`restaurarPorReferencia('VENTA', id)`, idempotente) y se devuelven
  los puntos del cliente (`deshacerPuntos`).
- Ventas de una caja ya cerrada NO se anulan (409 `No se puede anular una venta de
  una caja ya cerrada.`): protege la conciliación persistida.
- Anular dos veces lanza 409 (`La venta ya está anulada.`).
- Auditoría `VENTA_ANULADA` con el motivo.

## Eventos de auditoría

`VENTA_REGISTRADA`, `VENTA_ANULADA` (entidad `VENTA`).

## Ejemplo de uso (service)

```php
// $service es Cig\Modules\Ventas\VentasService resuelto del contenedor.
$resultado = $service->registrar([
    'moneda' => 'MXN',
    'propina' => '15.00',
    'crear_pedido' => true,
    'items' => [
        ['producto_id' => $productoId, 'cantidad' => 2,
         'modificador_ids' => [$tocinoId], 'notas' => 'sin cebolla'],
    ],
    'pagos' => [
        ['metodo' => 'EFECTIVO', 'moneda' => 'MXN',
         'monto' => '220.00', 'monto_recibido' => '300.00'],
    ],
], $usuarioId);
// $resultado['numero_venta'], ['cambio'] === '80.00', ['pedido_id'], ...

$service->anular($resultado['venta_id'], 'Error de captura', $usuarioGerenteId);
```
