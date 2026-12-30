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

# Mesas y Reservas (app/Modules/Mesas)

Mapa de mesas por zonas, conteo de comensales y reservas multimesa. Fuente:
`app/Modules/Mesas/*`.

## Propósito

Administrar el salón: zonas, mesas con estados, fotografías de comensales y reservas
con detección de conflictos de horario y capacidad.

## Tablas

- `zonas_mesa` (nombre UNIQUE, descripcion, activo, orden).
- `mesas` (zona_id FK, etiqueta UNIQUE, capacidad, estado CHECK
  DISPONIBLE/OCUPADA/RESERVADA/FUERA_SERVICIO, activo, notas).
- `reservas` (numero_reserva INT UNIQUE, mesa_id, nombre_cliente, telefono_cliente,
  comensales, fecha_hora, estado CHECK CONFIRMADA/CANCELADA/COMPLETADA/
  NO_PRESENTADO, usuario_id).
- `reserva_mesa` (PK compuesta reserva_id + mesa_id: la unión N:M).
- `comensales` (mesa_id, cantidad, registrado_en).

## Endpoints

Lectura: ADMIN, GERENTE, CAJERO, COCINA, INVITADO_AUDITORIA. Escritura: ADMIN,
GERENTE, CAJERO (+CSRF).

| Método | Ruta | Notas |
|---|---|---|
| GET | `/api/mesas/zonas` | Listado de zonas activas |
| POST | `/api/mesas/zonas` | `{nombre, descripcion?, orden?}` |
| PUT | `/api/mesas/zonas/{id}` | Parcial |
| DELETE | `/api/mesas/zonas/{id}` | Baja lógica |
| GET | `/api/mesas` | Mapa completo por zona (sin paginación) |
| POST | `/api/mesas` | `{etiqueta, zona_id, capacidad, notas?}` |
| GET | `/api/mesas/{id}` | - |
| PUT | `/api/mesas/{id}` | Parcial |
| DELETE | `/api/mesas/{id}` | Baja lógica |
| POST | `/api/mesas/{id}/estado` | `{estado}` |
| GET | `/api/mesas/{id}/comensales` | Conteo actual (última fila) |
| POST | `/api/mesas/{id}/comensales` | `{cantidad: int >= 1}` |
| GET | `/api/reservas` | Filtros + paginación |
| POST | `/api/reservas` | Ver cuerpo abajo |
| GET | `/api/reservas/{id}` | - |
| PUT | `/api/reservas/{id}` | Solo CONFIRMADA |
| DELETE | `/api/reservas/{id}` | Solo CONFIRMADA |
| POST | `/api/reservas/{id}/estado` | `{estado: CANCELADA|COMPLETADA|NO_PRESENTADO}` |

Cuerpo de creación de reserva (controller): `nombre_cliente` required|max:255,
`telefono_cliente` max:255, `comensales` required|integer|min:1, `fecha_hora`
required|date, `mesa_id` max:24, `notas` max:2000. El service acepta además el campo
`mesas` (array de ids) para la relación N:M.

## Reglas de negocio

1. Mapa de mesas: `GET /api/mesas` devuelve el listado completo activo agrupado por
   zona (sin paginación: son pocas filas).
2. Comensales: cada POST inserta una fila en `comensales` (fotografía del conteo);
   el conteo actual de una mesa es la ÚLTIMA fila registrada (no la suma).
3. Borrados lógicos: zonas y mesas no se borran físicamente (`activo = 0`). Una zona
   con mesas activas o una mesa OCUPADA no se pueden dar de baja.
4. Crear una reserva NO cambia el estado de las mesas: el anfitrión las marca con
   `POST /api/mesas/{id}/estado` (RESERVADA al confirmar, OCUPADA al sentar).
   `MesasRepository::cambiarEstado` es el contrato que también usa Ventas para
   liberar la mesa al cobrar.
5. Conflictos de ocupación: dos reservas CONFIRMADAs de la misma mesa chocan cuando
   comparten la misma FECHA y la diferencia absoluta de horas es menor que
   `app.reserva_duracion_minutos` (90 por defecto). Reservas a 90+ minutos de
   distancia no chocan. La capacidad también se valida por mesa
   (`La mesa {etiqueta} tiene capacidad para {n} comensales.`).
6. Estados de reserva: transiciones cerradas; solo CONFIRMADA puede cambiar de
   estado. Al pasar a un estado terminal (CANCELADA, COMPLETADA, NO_PRESENTADO)
   toda mesa de la reserva cuyo estado sea RESERVADA vuelve a DISPONIBLE (las
   OCUPADAS las libera el anfitrión o la venta).
7. N:M: `mesas` (array) vincula cada mesa vía `reserva_mesa`; `mesa_id` (singular)
   es compatibilidad y equivale a una mesa. Con una sola mesa se llena además
   `reservas.mesa_id`; con varias queda null y la verdad vive en `reserva_mesa`.
8. La reserva debe ser para un momento futuro (comparada contra UTC actual).
9. `numero_reserva` es un folio INT único generado con candado asesor.

## Eventos de auditoría

`CREAR`, `ACTUALIZAR`, `ELIMINAR` (zonas_mesa, mesas, reservas), `CAMBIO_ESTADO`
(mesas y reservas), `REGISTRAR_COMENSALES` (mesas).

## Ejemplo de uso (service)

```php
// $service es Cig\Modules\Mesas\MesasService resuelto del contenedor.
$reserva = $service->crearReserva([
    'nombre_cliente' => 'Juan Perez',
    'comensales' => 4,
    'fecha_hora' => '2026-12-31 20:00:00',
    'mesas' => [$mesa1Id, $mesa2Id],   // N:M via reserva_mesa
    'telefono_cliente' => '6641234567',
], $usuarioId);

$service->cambiarEstadoReserva($reserva['id'], 'CANCELADA', $usuarioId);
// Las mesas RESERVADA de la reserva vuelven a DISPONIBLE.
```
