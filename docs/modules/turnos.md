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

# Turnos, Asistencias y Propinas (app/Modules/Turnos)

Programación de turnos, control de asistencia y distribución de propinas. Fuente:
`app/Modules/Turnos/*`.

## Propósito

Gestionar los turnos de los usuarios (con regla anti-medianoche y detección de
traslapes), registrar asistencias con minutos exactos y repartir las propinas del
turno entre el personal de servicio y cocina según el método configurado.

## Tablas

- `turnos` (usuario_id FK, fecha, hora_inicio, hora_fin, estado CHECK
  PROGRAMADO/EN_CURSO/CERRADO/AUSENTE, notas).
- `asistencias` (turno_id, usuario_id, entrada, salida, minutos_trabajados).
- `propinas` (venta_id UNIQUE, usuario_id, monto, moneda, origen, fecha) — las escribe
  `VentasService` al registrar la venta; este módulo las lee para la distribución.
- `configuracion_propinas` (metodo CHECK IGUAL/POR_HORAS/POR_VENTAS, activo,
  porcentaje_cocina, porcentaje_servicio, usuario_id).

## Endpoints

Lectura: ADMIN, GERENTE, CAJERO, INVITADO_AUDITORIA. Escritura: ADMIN, GERENTE
(+CSRF).

| Método | Ruta | Notas |
|---|---|---|
| GET | `/api/turnos` | Filtros `usuario_id`, `estado`, `fecha` + paginación |
| POST | `/api/turnos` | `{usuario_id, hora_inicio, hora_fin, fecha?, notas?}` |
| GET | `/api/turnos/{id}` | Con nombre de usuario |
| PUT | `/api/turnos/{id}` | Parcial; horario/usuario solo en PROGRAMADO |
| DELETE | `/api/turnos/{id}` | Solo PROGRAMADO |
| POST | `/api/turnos/{id}/iniciar` | PROGRAMADO -> EN_CURSO |
| POST | `/api/turnos/{id}/cerrar` | EN_CURSO -> CERRADO |
| POST | `/api/turnos/{id}/marcar-ausente` | PROGRAMADO -> AUSENTE |
| POST | `/api/turnos/{id}/asistencia` | `{accion: 'entrada'|'salida'}` |
| GET | `/api/turnos/propinas/config` | Configuración activa |
| PUT | `/api/turnos/propinas/config` | `{metodo, porcentaje_cocina, porcentaje_servicio}` |
| GET | `/api/turnos/propinas/distribucion?turno_id=` | Cálculo por método |

Reglas del controller: `usuario_id` required|max:24, `hora_inicio`/`hora_fin`
required|date, `fecha` date, `notas` max:2000; asistencia `accion`
required|in:entrada,salida; config `metodo` required|in:IGUAL,POR_HORAS,POR_VENTAS y
porcentajes required|numeric|min:0|max:100.

## Reglas de negocio

1. Regla anti-medianoche: `hora_inicio` y `hora_fin` son SIEMPRE timestamps
   completos (`YYYY-MM-DD HH:MM:SS`). Un turno que cruza la medianoche se expresa
   con su fecha real de fin (22:00 del día 1 -> 06:00 del día 2); no hay magia de
   +24h.
2. Traslapes: un usuario no puede tener dos turnos PROGRAMADO/EN_CURSO solapados
   (`nuevo.inicio < t.fin AND nuevo.fin > t.inicio`). Los turnos contiguos
   (fin == inicio del siguiente) SÍ se permiten.
3. Transiciones de estado (toda transición inválida lanza 409):
   - crear -> PROGRAMADO (requiere usuario existente y activo);
   - iniciar: PROGRAMADO -> EN_CURSO + asistencia de entrada automática;
   - cerrar: EN_CURSO -> CERRADO + cierre de la asistencia abierta con
     `minutos_trabajados` calculado (enteros de PHP: es tiempo, no monto);
   - marcarAusente: solo PROGRAMADO -> AUSENTE;
   - eliminar: solo PROGRAMADO (borra primero sus asistencias y luego el turno).
   - La actualización de horario/usuario solo se permite en PROGRAMADO; `notas` se
     puede editar siempre.
4. Asistencia manual (`/asistencia`): exige turno EN_CURSO; `entrada` rechazada si ya
   hay asistencia abierta (409); `salida` calcula los minutos entre entrada y ahora.
5. Configuración de propinas: upsert de la configuración activa con validaciones
   exactas: método IGUAL/POR_HORAS/POR_VENTAS; porcentajes entre 0 y 100 (comparación
   bccomp a 2 decimales) y `cocina + servicio = 100.00` exactos (422 en otro caso).

## Distribución de propinas (`GET /api/turnos/propinas/distribucion?turno_id=`)

Cálculo del service (todos los montos con Money/BCMath):

- `total_propinas`: suma con Money de las propinas de las ventas dentro del rango
  `hora_inicio`..`hora_fin` del turno (el `SUM` del motor degradaría centavos).
- Participantes: asistencias del turno. Cocina = asistencias de usuarios cuyo
  departamento contiene "cocina" (coincidencia insensible); el resto es servicio.
- `parte_cocina = total x (porcentaje_cocina / 100)` con `Money::percentage`. Si no
  hay personal de cocina, su porcentaje se suma al pool de servicio (la parte de
  servicio es el total completo).
- Métodos de reparto:
  - IGUAL: partes iguales entre participantes.
  - POR_HORAS: peso = minutos_trabajados del participante / minutos totales. Fallback
    documentado: sin minutos registrados reparte IGUAL.
  - POR_VENTAS: peso = ventas (monto_total) registradas por el usuario en el rango
    del turno / ventas totales del rango. Fallback: sin ventas en el rango reparte
    IGUAL.
- Cuadre exacto al centavo: la suma de las partes ES el total; el residuo del
  redondeo se asigna al último participante.
- Respuesta: `{total_propinas, metodo, desglose, cocina, porcentaje_cocina}` donde
  cada desglose son filas `{usuario_id, nombre, monto, detalle}`.

## Eventos de auditoría

`CREAR`, `ACTUALIZAR`, `ELIMINAR`, `INICIAR`, `CERRAR`, `AUSENTE`,
`ASISTENCIA_ENTRADA`, `ASISTENCIA_SALIDA` (entidad `turnos`) y
`CAMBIO_CONFIG_PROPINAS` (entidad `configuracion_propinas`).

## Ejemplo de uso (service)

```php
// $service es Cig\Modules\Turnos\TurnosService resuelto del contenedor.
$turno = $service->crear([
    'usuario_id' => $usuarioId,
    'hora_inicio' => '2026-12-30 22:00:00',  // timestamps completos:
    'hora_fin' => '2026-12-31 06:00:00',     // cruce de medianoche explicito
    'notas' => 'Turno nocturno',
], $usuarioAutorId);

$service->iniciar($turno['id'], $usuarioAutorId);   // EN_CURSO + asistencia
$distribucion = $service->propinasDistribucion($turno['id']);
```
