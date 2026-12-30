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

# Pedidos multicanal (app/Modules/Pedidos)

Comanda de cocina y pedidos POS/WhatsApp/Teléfono/Otro. Fuente:
`app/Modules/Pedidos/*`.

## Propósito

Registrar los pedidos en sus cuatro canales (POS, WHATSAPP, TELEFONO, OTRO) y tres
modalidades (LOCAL, RECOGER, DOMICILIO), dirigir su ciclo de vida con una máquina
de transiciones como única autoridad y servir de espejo de cocina (KDS) para las
ventas POS. Las comandas del sistema anterior se consolidaron aquí.

## Tablas (migración 013_pedidos.sql)

- `pedidos` (numero_pedido INT UNIQUE, canal CHECK POS/WHATSAPP/TELEFONO/OTRO,
  modalidad CHECK LOCAL/RECOGER/DOMICILIO, estado CHECK PENDIENTE/EN_PREPARACION/
  LISTO_PARA_RECOGER/EN_CAMINO/ENTREGADO/CANCELADO, cliente_id, nombre_cliente,
  telefono_cliente, direccion_entrega, consentimiento_contacto,
  hora_programada, hora_entrega, instrucciones_especiales, notas,
  venta_id UNIQUE, usuario_id).
- `items_pedido` (pedido_id, producto_id, cantidad, precio_unitario, subtotal,
  notas).
- `integraciones_delivery` (plataforma UNIQUE, activo, api_key_ref, webhook_url,
  config).

## Endpoints

| Método | Ruta | Roles |
|---|---|---|
| GET | `/api/pedidos` | ADMIN, GERENTE, CAJERO, COCINA, INVITADO_AUDITORIA |
| POST | `/api/pedidos` | ADMIN, GERENTE, CAJERO (+CSRF) |
| GET | `/api/pedidos/{id}` | Lectura |
| PUT | `/api/pedidos/{id}` | ADMIN, GERENTE, CAJERO (+CSRF) |
| DELETE | `/api/pedidos/{id}` | ADMIN, GERENTE, CAJERO (+CSRF) |
| POST | `/api/pedidos/{id}/transicion` | ADMIN, GERENTE, CAJERO, COCINA (+CSRF) |
| POST | `/api/pedidos/{id}/reprogramar` | ADMIN, GERENTE, CAJERO (+CSRF) |

Filtros de listado: `estado`, `canal`, `modalidad` (validados contra los dominios),
`buscar`, `retrasados`, `pagina`, `por_pagina`.

## Máquina de transiciones (autoridad única del service)

| Estado actual | Transiciones permitidas |
|---|---|
| PENDIENTE | EN_PREPARACION, CANCELADO |
| EN_PREPARACION | LISTO_PARA_RECOGER, CANCELADO |
| LISTO_PARA_RECOGER | EN_CAMINO, ENTREGADO, CANCELADO |
| EN_CAMINO | ENTREGADO, CANCELADO |
| ENTREGADO | (estado final) |
| CANCELADO | (estado final) |

Reglas adicionales de `transicion()`:

- Toda transición fuera del mapa lanza 409
  `Transición de estado inválida: {actual} → {nuevo}.`
- El rol COCINA solo puede marcar EN_PREPARACION y LISTO_PARA_RECOGER (la ruta
  admite COCINA; el SERVICE filtra; 403 en otro caso:
  `El rol COCINA solo puede marcar pedidos en preparación o listos para recoger.`).
- `EN_CAMINO` solo para pedidos con modalidad DOMICILIO (409
  `Solo los pedidos a DOMICILIO pueden pasar a EN_CAMINO.`).
- Al marcar ENTREGADO se estampa `hora_entrega`.
- Auditoría por transición: acción `PEDIDO_{NUEVO_ESTADO}` con estado anterior.

## Reglas de negocio

- COMANDA SIN STOCK: el pedido NO descuenta inventario; lo hace la VENTA al
  cobrar. El pedido es la comanda de cocina sin afectar existencias.
- Precios congelados con `CatalogoRepository::precioUnitario` (la autoridad de
  precios nunca es el cliente). `items_pedido` no tiene columna variante: una
  variante en el item de entrada solo ajusta el precio congelado, no se persiste
  (limitación del esquema, documentada).
- Creación (reglas exactas):
  - canal default POS; WHATSAPP y TELEFONO exigen `telefono_cliente`;
  - DOMICILIO exige `direccion_entrega`;
  - canal distinto de POS exige `consentimiento_contacto = true` (LFPDPPP);
  - `hora_programada` opcional debe ser fecha válida y futura;
  - items con producto activo, cantidad >= 1.
- `PUT /api/pedidos/{id}` (datos de contacto/notas/dirección): solo PENDIENTE
  (409 `Solo se pueden modificar pedidos pendientes.`); un pedido DOMICILIO jamás
  pierde su dirección.
- `DELETE` es cancelación lógica: solo PENDIENTE -> CANCELADO (nunca borrado
  físico; el historial se conserva).
- Reprogramar: solo PENDIENTE o EN_PREPARACION (409 en otro caso) y siempre a una
  hora futura.
- `numero_pedido` es folio INT único con candado asesor.

## Contrato con Ventas (sección 7)

```php
// PedidosService
crearDesdeVenta(array $venta, string $usuarioId): string
```

Crea el pedido canal POS / modalidad LOCAL vinculado a la venta
(`uq_pedidos_venta_id`), con nombre de cliente `Mostrador (Venta #{n})`.
IDEMPOTENTE por venta: si la venta ya tiene pedido, devuelve el id existente.
Lo invoca `VentasService` dentro de su transacción cuando `crear_pedido = true`.

## Eventos de auditoría

`PEDIDO_CREADO`, `PEDIDO_EN_PREPARACION`, `PEDIDO_LISTO_PARA_RECOGER`,
`PEDIDO_EN_CAMINO`, `PEDIDO_ENTREGADO`, `PEDIDO_CANCELADO`,
`PEDIDO_REPROGRAMADO`, `PEDIDO_ACTUALIZADO` (entidad `PEDIDO`).

## Ejemplo de uso (service)

```php
// $service es Cig\Modules\Pedidos\PedidosService resuelto del contenedor.
$pedidoId = $service->crear([
    'canal' => 'WHATSAPP',
    'modalidad' => 'DOMICILIO',
    'nombre_cliente' => 'Laura Vega',
    'telefono_cliente' => '6641234567',      // obligatorio en WHATSAPP
    'direccion_entrega' => 'Av. Revolucion 1234',  // obligatorio en DOMICILIO
    'consentimiento_contacto' => true,       // obligatorio fuera de POS
    'hora_programada' => '2026-12-31 20:30:00',
    'items' => [
        ['producto_id' => $productoId, 'cantidad' => 1, 'notas' => 'sin picante'],
    ],
], $usuarioId);

$service->transicion($pedidoId, 'EN_PREPARACION', $usuarioId, 'COCINA');
```
