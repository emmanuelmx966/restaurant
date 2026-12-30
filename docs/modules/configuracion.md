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

# Modulo Configuracion

Edicion de las claves de negocio del sistema (config/app.php) y de las
politicas MFA por rol (tabla mfa_config).

## Proposito

Exponer y persistir de forma controlada los valores que el resto del sistema
lee de Config: zona horaria, moneda, IVA, tema, paginacion, propina sugerida,
duracion de reservas y tolerancia de caja; mas las politicas de MFA por rol.

## Tablas involucradas

- `config/app.php` (archivo, via `ConfigWriter` con encabezado legal
  permanente y permisos 0600): persistencia de las claves editables.
- `mfa_config` (via contrato `MfaService`): politica MFA por rol.
- `registro_auditoria`: acciones `CONFIGURACION_ACTUALIZADA` y
  `MFA_POLITICA_ACTUALIZADA`.

La logica es fina y vive en el controlador: se usan `Config`, `ConfigWriter`,
`MfaService`, `PasswordHasher` y `AuditLogger` directamente (sin service
propio). La tabla `configuracion` de la migracion 002 no participa: esas
claves viven en el archivo de configuracion del despliegue.

## Endpoints

### GET /api/configuracion (ADMIN, GERENTE, INVITADO_AUDITORIA)

```json
{"data": {
  "general": {
    "url": "", "timezone": "America/Tijuana", "moneda": "MXN",
    "iva": {"tasa": "16.00", "incluido_en_precio": true},
    "tema": "theme-light", "por_pagina": 20, "propina_sugerida": "0.00",
    "reserva_duracion_minutos": 90,
    "caja": {"tolerancia_porcentaje": "1.00"}
  },
  "temas": {"theme-light": "Claro (por defecto)", "theme-dark": "Oscuro", "theme-corporate": "Corporativo"},
  "mfa": [{"rol": "ADMIN", "requerido": "1", "actualizado_en": "..."}],
  "algoritmo_password": "argon2id"
}}
```

`algoritmo_password` es informativo (lo que usara el hasher segun el runtime).

### PUT /api/configuracion (solo ADMIN, con CSRF)

Body: subconjunto de claves editables. Se aceptan claves con punto
(`iva.tasa`) y objetos anidados (`{"iva": {"tasa": "8.00"}}`).

Claves editables y validaciones:

| Clave | Validacion |
|---|---|
| url | string max 255, regex de dominio/IP/localhost con puerto opcional, SIN esquema |
| timezone | identificador IANA de `timezone_identifiers_list()` |
| moneda | MXN o USD |
| iva.tasa | monto 0-100 (rango con bccomp) |
| iva.incluido_en_precio | boolean |
| tema | uno de themes.disponibles |
| por_pagina | entero 5-100 |
| propina_sugerida | monto >= 0 |
| reserva_duracion_minutos | entero 15-480 |
| caja.tolerancia_porcentaje | monto 0-100 |

Cualquier OTRA clave devuelve 422 con `Clave no editable: {k}`. La
persistencia es `ConfigWriter->merge('app', ...)` (anida iva/caja sin perder
subclaves no tocadas) y el reflejo inmediato en memoria con `Config->set` para
la respuesta. Se audita `CONFIGURACION_ACTUALIZADA` con estado anterior/nuevo
(saneado por AuditLogger).

### GET|PUT /api/configuracion/mfa (GET: ADMIN, GERENTE, INVITADO_AUDITORIA; PUT: ADMIN, con CSRF)

PUT body: `{"politicas": [{"rol": "CAJERO", "requerido": true}]}` con rol en
los 5 roles del sistema y requerido boolean. Cada politica es un upsert
independiente via `MfaService->setPolitica` (sin transaccion: upserts
independientes). Se audita `MFA_POLITICA_ACTUALIZADA`. GET devuelve
`MfaService->politicas()`.

## Reglas de negocio

1. Solo el ADMIN escribe; INVITADO_AUDITORIA ademas es bloqueado por el
   ReadOnlyMiddleware global antes del controlador.
2. Rango de montos (iva.tasa, tolerancia, propina): se verifica con bccomp
   porque el Validator aplica max/min por LONGITUD sobre strings.
3. El merge nunca pierde claves: se parte del archivo actual y se reemplaza
   recursivamente solo lo editado.

## Ejemplo

```
PUT /api/configuracion {"moneda": "USD", "iva": {"tasa": "8.00"}, "por_pagina": 50}
-> 200 {"data": {...general con moneda USD, iva.tasa 8.00, por_pagina 50...}}
PUT /api/configuracion {"folio_inicial": 5}
-> 422 {"error": "Datos de configuración inválidos.", "detalles": {"errors": {"folio_inicial": ["Clave no editable: folio_inicial"]}}}
```

## Archivos

- `app/Modules/Configuracion/ConfiguracionController.php`
- `app/Modules/Configuracion/{routes,bindings}.php` (el binding registra
  `ConfigWriter` apuntando a config/ del proyecto).
- Pruebas: `tests/Unit/Modules/Configuracion/ConfiguracionControllerTest.php`
  (persiste en un directorio temporal, nunca en config/ real).
