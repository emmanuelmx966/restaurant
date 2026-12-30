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

# Clientes y Lealtad (app/Modules/Clientes)

Ficha de clientes con consentimiento LFPDPPP, programa de puntos y redención de
recompensas. Fuente: `app/Modules/Clientes/*`.

## Propósito

Administrar los datos de contacto de los clientes con su consentimiento de datos
personales (LFPDPPP), acumular puntos por compra, mantener niveles de lealtad y
canjear recompensas. Los contratos de acumulación/reversión corren dentro de la
transacción de la venta.

## Tablas (migración 008_clientes.sql)

- `clientes` (nombre, telefono, email UNIQUE, direccion, fecha_nacimiento,
  consentimiento_datos CHECK PENDIENTE/ACEPTADO/RECHAZADO, consentimiento_fecha,
  consentimiento_canal, notas, activo, puntos INT, nivel CHECK... valor default
  'BRONCE').
- `historial_clientes` (cliente_id, tipo_evento, descripcion, puntos_ganados,
  puntos_gastados, fecha_evento).
- `programas_lealtad` (nombre UNIQUE, puntos_por_moneda DECIMAL(10,4), activo,
  nivel_bronce, nivel_plata, nivel_oro). La semilla crea "Puntos CIG" (1 punto por
  moneda, PLATA 500, ORO 2000).
- `recompensas` (programa_id, nombre, descripcion, puntos_requeridos, activo).
  Semilla: "Bebida gratis" (100 puntos), "Postre gratis" (150 puntos).
- `recompensas_redimidas` (cliente_id, recompensa_id, puntos_gastados, venta_id,
  usuario_id, fecha).

## Endpoints

Lectura: ADMIN, GERENTE, CAJERO, INVITADO_AUDITORIA. Escritura: ADMIN, GERENTE,
CAJERO (+CSRF).

| Método | Ruta | Notas |
|---|---|---|
| GET | `/api/clientes` | Filtros `buscar`, `activo`, `pagina` |
| POST | `/api/clientes` | Ver campos abajo |
| GET | `/api/clientes/{id}` | - |
| PUT | `/api/clientes/{id}` | Parcial |
| DELETE | `/api/clientes/{id}` | Baja lógica |
| GET | `/api/clientes/{id}/historial` | Historial de eventos |
| POST | `/api/clientes/{id}/recompensas` | `{recompensa_id, venta_id?}` |

Campos del formulario (controller): `nombre` required|max:255 (creación),
`telefono` max:255, `email` email|max:255, `direccion` max:2000,
`fecha_nacimiento` date, `consentimiento_datos` in:PENDIENTE,ACEPTADO,RECHAZADO,
`consentimiento_canal` max:255, `notas` max:2000, `activo` boolean.

## Reglas de negocio

### Consentimiento LFPDPPP

- `consentimiento_datos` en PENDIENTE/ACEPTADO/RECHAZADO se registra con fecha y
  canal: SOLO con consentimiento ACEPTADO se estampa la fecha/canal del
  consentimiento.
- El programa de lealtad acumula puntos de clientes ACTIVOS con independencia del
  consentimiento de MARKETING: los datos de contacto solo se usan para marketing
  cuando `consentimiento_datos = ACEPTADO`.

### Puntos (contratos de la sección 7, consumidos por Ventas)

```php
// ClientesService — corren DENTRO de la transacción del invocador
acumularPuntos(string $clienteId, string $montoTotal, ?string $ventaId): void
deshacerPuntos(string $ventaId, string $usuarioId): void
```

- Acumulación: `puntos = floor(montoTotal x puntos_por_moneda)` via `bcmul`
  escala 0 (los puntos son contadores enteros, no montos). Recalcula el nivel:
  `puntos >= nivel_oro -> ORO; >= nivel_plata -> PLATA; si no BRONCE`. Inserta
  historial tipo `COMPRA` con descripcion `Compra por ${monto} (venta {id})` — la
  marca con la que la anulación localiza el evento.
- Silencioso por contrato: cliente inexistente/inactivo, sin programa activo o
  monto malformado => retorno sin error (la venta NO debe fallar por la lealtad).
- Reversión (`deshacerPuntos`, anulación de venta): localiza el evento COMPRA de
  la venta en el historial, resta los puntos ganados con CLAMP a 0 (el saldo nunca
  queda negativo aunque el cliente ya los haya gastado), recalcula el nivel y
  registra el evento `COMPRA_ANULADA`.

### Redención

- `POST /api/clientes/{id}/recompensas {recompensa_id, venta_id?}`: la recompensa
  debe existir, estar activa y pertenecer a un programa activo; el cliente debe
  tener puntos suficientes (409/422 en otro caso). Descuenta los puntos, registra
  la fila en `recompensas_redimidas` y el historial tipo `REDENCION`.

### Historial

- `GET /api/clientes/{id}/historial` devuelve los eventos del cliente (compras,
  redenciones, anulaciones) con puntos ganados/gastados.

## Eventos de auditoría

`CLIENTE_PUNTOS_ACUMULADOS`, `CLIENTE_PUNTOS_REVERTIDOS`,
`CLIENTE_RECOMPENSA_REDIMIDA` (entidad `CLIENTE`), más el CRUD de `clientes`.

## Ejemplo de uso (service)

```php
// $service es Cig\Modules\Clientes\ClientesService resuelto del contenedor.
// Dentro de la transaccion de la venta:
$service->acumularPuntos($clienteId, '250.00', $ventaId);
// Con 'Puntos CIG' (1 punto por moneda): +250 puntos y nivel recalculado.

// Anulacion de la venta:
$service->deshacerPuntos($ventaId, $usuarioId);
// Resta 250 (con clamp a 0) y registra COMPRA_ANULADA.
```
