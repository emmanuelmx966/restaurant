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

# Usuarios (app/Modules/Usuarios)

Cuentas de acceso al sistema y su vinculación con empleados. Fuente:
`app/Modules/Usuarios/*`.

## Propósito

Administrar las cuentas (email, rol, empleado asociado, estado, bloqueo) con la regla
crítica de asociación usuario-empleado y la protección del último administrador
activo. La autenticación en sí vive en `docs/modules/identidad.md`.

## Tablas

`usuarios` (email UNIQUE, password_hash, rol CHECK ADMIN/GERENTE/CAJERO/COCINA/
INVITADO_AUDITORIA, empleado_id UNIQUE FK a empleados, bloqueado, motivo_bloqueo,
tema, ultimo_acceso).

## Endpoints

Lectura: ADMIN, GERENTE, INVITADO_AUDITORIA. Escritura: solo ADMIN (+CSRF).

| Método | Ruta | Cuerpo |
|---|---|---|
| GET | `/api/usuarios` | Filtros `rol`, `buscar`, `activo`, `bloqueado` + paginación |
| POST | `/api/usuarios` | `{email, password, nombre_completo, rol, empleado_id?, tema?}` |
| GET | `/api/usuarios/{id}` | - |
| PUT | `/api/usuarios/{id}` | Parcial: `{email?, password?, nombre_completo?, rol?, empleado_id?, activo?}` |
| DELETE | `/api/usuarios/{id}` | Desactivación (`activo = 0`) |
| POST | `/api/usuarios/{id}/bloquear` | `{bloquear: bool, motivo?}` |

Reglas de validación del controller: `email` required|email|max:255,
`password` required|min:8|max_bytes:72, `nombre_completo` required|max:255,
`rol` in ADMIN,GERENTE,CAJERO,COCINA,INVITADO_AUDITORIA, `empleado_id` max:24,
`tema` max:30.

## Reglas de negocio

- Asociación obligatoria (regla crítica de `normalizarAsociacion`):
  - Todo rol convencional (ADMIN, GERENTE, CAJERO, COCINA) EXIGE `empleado_id`
    apuntando a un empleado ACTIVO (422: `Los usuarios operativos deben asociarse a
    un empleado activo.`).
  - INVITADO_AUDITORIA es la única excepción: su `empleado_id` DEBE ser null
    (422: `El Invitado de Auditoría no se asocia a un empleado.`).
  - La relación empleado-usuario es 1:1 (UNIQUE en `empleado_id`): un empleado no
    puede tener dos cuentas (409: `El empleado indicado ya tiene una cuenta de
    usuario vinculada.`).
- Email normalizado a minúsculas y único (409: `Ya existe una cuenta con ese
  correo.`).
- La contraseña SIEMPRE se hashea con `PasswordHasher` (política 8 caracteres
  mínimo / 72 bytes máximo validada antes de hashear). En la actualización, la
  contraseña ausente no se toca.
- Regla del último administrador activo: no se puede cambiar el rol ni desactivar
  (ni borrar) al último ADMIN activo (409: `No se puede cambiar el rol del último
  administrador activo.` / `No se puede desactivar al último administrador activo.`).
- Bloqueo: nadie puede bloquearse a sí mismo (409: `No puede bloquear su propio
  usuario.`); bloquear exige motivo (422); desbloquear limpia el motivo.
- No existe borrado físico: `DELETE` es desactivación (`activo = 0`) para preservar
  trazabilidad.
- Respuestas y listados NUNCA incluyen `password_hash` (repositorio seguro
  `findSeguroOrFail`/`buscar` sin la columna).

## Eventos de auditoría

`CREAR`, `ACTUALIZAR`, `ELIMINAR`, `BLOQUEAR`, `DESBLOQUEAR` (entidad `usuarios`,
con estado anterior y nuevo).

## Ejemplo de uso (service)

```php
// $service es Cig\Modules\Usuarios\UsuariosService resuelto del contenedor.
$usuario = $service->crear([
    'email' => 'cajero@ejemplo.com',
    'password' => 'contrasena-segura-1a',
    'nombre_completo' => 'Cajero Principal',
    'rol' => 'CAJERO',
    'empleado_id' => $empleadoId,   // obligatorio para CAJERO; null para INVITADO_AUDITORIA
], $usuarioAdminId);

$service->bloquear($usuario['id'], true, 'Vacaciones sin aviso', $usuarioAdminId);
```
