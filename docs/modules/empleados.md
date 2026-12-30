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

# Empleados (app/Modules/Empleados)

Catálogo de empleados, puestos y departamentos. Fuente: `app/Modules/Empleados/*`.

## Propósito

Administrar la plantilla: datos personales, puesto, departamento y estado, con códigos
de empleado autogenerados y cambios de estado con reglas de negocio. Es el catálogo del
que se valida la asociación obligatoria de usuarios convencionales.

## Tablas

- `empleados` (codigo_empleado UNIQUE, puesto_id, departamento_id, estado
  CHECK ACTIVO/INACTIVO/BAJA, motivo_baja, notas).
- `puestos` (nombre UNIQUE, descripcion, nivel, activo).
- `departamentos` (nombre UNIQUE, descripcion, activo).

## Endpoints

Lectura: ADMIN, GERENTE, CAJERO, INVITADO_AUDITORIA. Escritura: ADMIN, GERENTE (+CSRF).

| Método | Ruta |
|---|---|
| GET | `/api/empleados` (filtros buscar/estado/departamento_id/puesto_id + paginación) |
| POST | `/api/empleados` |
| GET | `/api/empleados/{id}` |
| PUT | `/api/empleados/{id}` |
| DELETE | `/api/empleados/{id}` (exige `motivo_baja` en el cuerpo) |
| POST | `/api/empleados/{id}/cambiar-estado` |
| GET/POST | `/api/empleados/puestos` |
| PUT/DELETE | `/api/empleados/puestos/{id}` |
| GET/POST | `/api/empleados/departamentos` |
| PUT/DELETE | `/api/empleados/departamentos/{id}` |

## Reglas de negocio

- Creación: `nombre` y `apellido_paterno` obligatorios; el `codigo_empleado` es
  autogenerado con formato `EMP-0001` (contador de 4 dígitos, relleno con ceros)
  bajo candado asesor y saltando códigos ya existentes. `fecha_ingreso` por defecto
  es el momento de la creación. La existencia de puesto/departamento la garantiza la
  FK; una violación se traduce a un mensaje amable (`traducirErrorIntegridad`).
- Actualización: parcial, solo campos presentes; nombre y apellido paterno no pueden
  quedar vacíos; los FK inválidos se traducen a 422.
- Cambio de estado (reglas exactas del service):
  1. Un empleado en BAJA no puede reactivarse (409: `Un empleado dado de baja no
     reactivarse; registre un nuevo empleado.`); si el estado no cambia, no hace nada.
  2. Pasar a BAJA exige `motivo_baja` (422 si falta) y falla con 409
     (`El empleado tiene usuarios asociados; desactívelos primero.`) si tiene
     usuarios activos asociados.
  3. `DELETE /api/empleados/{id}` es baja lógica: cuerpo `{motivo_baja}` obligatorio.
- El historial de cambios de estado vive en `registro_auditoria` (acción
  `CAMBIO_ESTADO` con estado anterior y nuevo), no en una tabla propia.
- Puestos y departamentos: CRUD con nombre obligatorio; la baja es lógica
  (`activo = 0`) y falla con 409 si hay empleados asociados (`El puesto tiene
  empleados asociados; reasigne o dé de baja a los empleados primero.`; análogo para
  departamentos).

## Eventos de auditoría

`CREAR`, `ACTUALIZAR`, `CAMBIO_ESTADO` (entidad `empleados`); `CREAR`, `ACTUALIZAR`,
`ELIMINAR` para `puestos` y `departamentos`.

## Ejemplo de uso (service)

```php
// $service es Cig\Modules\Empleados\EmpleadosService resuelto del contenedor.
$empleado = $service->crear([
    'nombre' => 'Maria',
    'apellido_paterno' => 'Lopez',
    'email' => 'maria@ejemplo.com',
    'puesto_id' => $puestoId,          // opcional, valida la FK
    'departamento_id' => $departamentoId,
], $usuarioId);
// $empleado['codigo_empleado'] === 'EMP-0001' (generado con candado asesor)

$service->cambiarEstado($empleado['id'], 'BAJA', 'Fin de contrato', $usuarioId);
```
