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

# Modulo Dashboard

Indicadores en tiempo real para la pantalla principal. El calculo es 100% en vivo
(no hay tablas Dashboard/Metrica: se eliminaron en la migracion del esquema
anterior, decision documentada en DEVELOPMENT.md seccion 6).

## Proposito

Un unico endpoint que concentra los KPIs del negocio del dia: ventas de hoy,
ticket promedio, pedidos en preparacion, reservas, inventario bajo, clientes,
estado de caja y la serie de los ultimos 7 dias.

## Tablas involucradas (lectura transversal, nunca escritura)

| Tabla | Modulo dueno | Uso |
|---|---|---|
| ventas | Ventas | monto_total y conteo de COMPLETADAs de hoy y de la semana |
| pedidos | Pedidos | conteo de estados activos |
| reservas | Mesas | reservas CONFIRMADA de hoy |
| productos | Catalogo | productos activos con stock_general <= stock_minimo |
| clientes | Clientes | clientes activos |
| cierres_caja | Caja | via contrato publico `CajaRepository::sesionActiva()` |

El modulo NO tiene Repository: sus lecturas son agregadas transversales sobre
6 tablas de otros modulos; se usan `DatabaseInterface` + `QueryBuilder`
directamente (SELECT documentados). Solo la sesion de caja se consume por el
contrato de la seccion 7 (`CajaRepository::sesionActiva`, inyectado).

## Endpoints

### GET /api/dashboard/kpis

- Middleware: `auth`, roles `ADMIN,GERENTE,CAJERO,COCINA,INVITADO_AUDITORIA`
  (lectura para todos, matriz de la seccion 4).
- Parametros: ninguno.
- Respuesta (contrato exacto de la seccion 12):

```json
{"data": {
  "ventas_hoy": {"monto": "1234.50", "conteo": 17, "moneda": "MXN"},
  "ticket_promedio": "72.62",
  "pedidos_activos": 4,
  "reservas_hoy": 6,
  "productos_bajo_stock": 3,
  "clientes_total": 120,
  "caja_abierta": true,
  "ventas_semana": [{"dia": "2026-12-24", "monto": "900.10"}]
}}
```

## Reglas de negocio

1. ZONA HORARIA: "hoy" y la semana se agrupan en la zona horaria del sistema
   (config `app.timezone`). La fecha local de hoy se calcula EN PHP con
   `DateTimeZone(tz)`; la comparacion SQL usa `QueryBuilder::dateInTimezone`
   (mysql `CONVERT_TZ`, pgsql `AT TIME ZONE`, sqlite offset en minutos).
2. MONTOS: la suma de monto_total se acumula con `Money` (BCMath) fila a fila
   en PHP; JAMAS `SUM()` del motor. El ticket promedio es
   `Money::divide(monto, conteo)` con '0.00' cuando conteo = 0.
3. ventas_hoy: solo estado `COMPLETADA`.
4. pedidos_activos: estados `PENDIENTE`, `EN_PREPARACION`, `LISTO_PARA_RECOGER`,
   `EN_CAMINO`.
5. reservas_hoy: solo `CONFIRMADA` con fecha local hoy.
6. productos_bajo_stock: `activo = 1 AND stock_general <= stock_minimo`.
7. clientes_total: `activo = 1`.
8. caja_abierta: true si existe cierre con `fecha_cierre IS NULL`.
9. ventas_semana: ultimos 7 dias locales (incluye hoy) en orden ASCENDENTE; los
   dias sin ventas se incluyen con `"0.00"`.
10. moneda: config `app.moneda`.

## Ejemplo

Con dos ventas completadas hoy (100.00 y 50.50 MXN), un pedido EN_CAMINO, una
reserva confirmada hoy, un producto con existencias 2 y minimo 5, un cliente
activo y caja abierta:

```json
{"data": {
  "ventas_hoy": {"monto": "150.50", "conteo": 2, "moneda": "MXN"},
  "ticket_promedio": "75.25",
  "pedidos_activos": 1,
  "reservas_hoy": 1,
  "productos_bajo_stock": 1,
  "clientes_total": 1,
  "caja_abierta": true,
  "ventas_semana": [{"dia": "...", "monto": "0.00"}, ..., {"dia": "hoy", "monto": "150.50"}]
}}
```

## Archivos

- `app/Modules/Dashboard/DashboardService.php`: calculo de KPIs.
- `app/Modules/Dashboard/DashboardController.php`: endpoint HTTP.
- `app/Modules/Dashboard/routes.php`: ruta con roles de lectura.
- `app/Modules/Dashboard/bindings.php`: cableado (DatabaseInterface, QueryBuilder,
  Config, CajaRepository).
- Pruebas: `tests/Unit/Modules/Dashboard/DashboardServiceTest.php`.
