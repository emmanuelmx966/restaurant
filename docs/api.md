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

# Referencia de la API - CIG RESTAURANT v0.1.0-beta

Fuente de verdad: `app/Modules/*/routes.php` + `app/Core/Router.php` +
`public/index.php`. Todo endpoint listado aquí está registrado en el código.

## Introducción

- **Autenticación por sesión**: no hay tokens bearer. `POST /api/auth/login`
  abre la sesión PHP (cookie `CIGSESSID`, HttpOnly, SameSite=Strict) y las rutas
  protegidas exigen esa cookie (middleware `auth`). Sin sesión: 401 JSON.
- **CSRF en escrituras**: todo POST/PUT/DELETE (incluido el login) exige el token
  de sesión vía campo `_token` del cuerpo o cabecera `X-CSRF-Token`; rechazo 419
  `{"error": "Token CSRF inválido."}`.
- **Roles**: los listados por endpoint vienen del middleware `roles:...` de cada
  ruta. INVITADO_AUDITORIA solo pasa donde se declara explícitamente y es de
  solo lectura.
- **Formatos de respuesta**:
  - Éxito: `{"data": ...}` (200) o `{"data": ..., "mensaje": "..."}` (201 en creaciones).
  - Listas paginadas: `{"data": [...], "total": int, "pagina": int, "por_pagina": int}`.
  - Error: `{"error": "mensaje", "status": n}` y, en 422, con
    `"detalles": {"errors": {"campo": ["mensaje"]}}`.
- **Códigos HTTP**: 200, 201, 401 (sin sesión), 403 (sin rol / cuenta bloqueada o
  inactiva / solo lectura), 404 (recurso no existe), 405 (método no permitido,
  con `detalles.allow`), 409 (regla de negocio), 419 (CSRF), 422 (validación),
  429 (rate limit), 500 (error interno).

Convención de las tablas: "Sesión" = requiere cookie de sesión; roles = lista del
middleware `roles:`; "+CSRF" en métodos de escritura.

## Autenticación y perfil (Identidad)

| Método | Ruta | Autenticación | Roles |
|---|---|---|---|
| GET | `/login` | Pública | - |
| POST | `/login` | Pública + CSRF | - |
| POST | `/logout` | Sesión | Todos |
| POST | `/api/auth/login` | Pública + CSRF | - |
| POST | `/api/auth/logout` | Sesión | Todos |
| GET | `/api/auth/me` | Sesión | Todos |
| GET | `/perfil` | Sesión | Todos |
| POST | `/perfil/tema` | Sesión + CSRF | ADMIN, GERENTE, CAJERO, COCINA |
| GET | `/perfil/mfa/setup` | Sesión | ADMIN, GERENTE, CAJERO, COCINA |
| POST | `/perfil/mfa/activar` | Sesión + CSRF | ADMIN, GERENTE, CAJERO, COCINA |
| POST | `/perfil/mfa/desactivar` | Sesión + CSRF | ADMIN, GERENTE, CAJERO, COCINA |

- `POST /api/auth/login` — entrada `{email, password, codigo_totp?}` (email
  required|email; password required|min:8|max_bytes:72; codigo_totp max:12).
  Éxito 200 `{"data": {usuario sin password_hash}}`. Errores: 401
  `Credenciales inválidas.`; 401 con `detalles.mfa_requerido=true` si falta el
  código TOTP; 401 `Código MFA inválido.`; 403 bloqueada/inactiva; 429 rate
  limit (5 intentos fallidos / 15 min por email+IP).
- `GET /api/auth/me` — 200 `{"data": {id, email, nombre_completo, rol,
  empleado_id, tema}}` o 401.
- `POST /perfil/tema` `{tema}` — 200 `{"data": {"tema": "..."}}` o 422.
- `GET /perfil/mfa/setup` — 200 `{"data": {"secreto": "BASE32...", "uri": "otpauth://..."}}`.
- `POST /perfil/mfa/activar` `{codigo_totp}` (6 dígitos) — 200
  `{"data": {"activado": true}}` o 422.
- `POST /perfil/mfa/desactivar` `{codigo_totp, password}` — 200
  `{"data": {"desactivado": true}}`; 403 si el rol exige MFA; 422 código
  inválido o sin MFA; 401 contraseña incorrecta.

## Caja

Lectura: ADMIN, GERENTE, CAJERO, INVITADO_AUDITORIA. Escritura: ADMIN, GERENTE,
CAJERO (+CSRF).

| Método | Ruta | Parámetros | Respuesta |
|---|---|---|---|
| POST | `/api/caja/apertura` | `{apertura_mxn, apertura_usd, tipo_cambio_dia}` (money) | 201 `{"data": {cierre}, "mensaje": "Caja abierta."}`; 409 ya abierta |
| GET | `/api/caja/actual` | - | 200 `{"data": {sesion}|null}` |
| GET | `/api/caja/gastos` | `pagina`, `por_pagina` | 200 paginado |
| POST | `/api/caja/gastos` | `{descripcion, monto, moneda}` | 201 `{"data": null, "mensaje": "Gasto registrado."}` |
| GET | `/api/caja/resumen` | - | 200 `{"data": {sesion, ventas_efectivo_mxn/usd, gastos_mxn/usd, esperado_mxn/usd}}` |
| POST | `/api/caja/cierre` | `{efectivo_real_mxn, efectivo_real_usd, notas?, autorizacion_password?}` | 200 `{"data": {cierre con desglose}, "mensaje": "Caja cerrada."}`; 403 si excede tolerancia sin autorización |

## Catálogo

Lectura: ADMIN, GERENTE, CAJERO, COCINA, INVITADO_AUDITORIA. Escritura: ADMIN,
GERENTE (+CSRF).

| Método | Ruta | Parámetros / respuesta |
|---|---|---|
| GET | `/api/catalogo/categorias` | Lista de categorías (activas por defecto) |
| POST | `/api/catalogo/categorias` | `{nombre}` (required|max:255) -> 201 `{"data": {categoria}}`; 409 nombre duplicado |
| GET/PUT/DELETE | `/api/catalogo/categorias/{id}` | PUT `{nombre}`; DELETE = soft delete; 404 si no existe |
| GET | `/api/catalogo/productos` | Query `categoria_id`, `buscar`, `incluir_inactivos`, `pagina` -> paginado |
| POST | `/api/catalogo/productos` | `{nombre, categoria_id, precio_base_mxn, costo, descripcion?, stock_general?, stock_minimo?, tiempo_preparacion_seg?, tiene_variantes?}` -> 201 |
| GET | `/api/catalogo/productos/{id}` | `{"data": {producto, variantes, grupos, receta}}` |
| PUT/DELETE | `/api/catalogo/productos/{id}` | PUT parcial; DELETE soft delete |
| GET/POST | `/api/catalogo/productos/{id}/variantes` | POST `{nombre, ajuste_precio (money), stock_especifico?}` -> 201 |
| PUT/DELETE | `/api/catalogo/variantes/{id}` | PUT parcial; DELETE físico (409 si hay ventas) |
| GET/POST | `/api/catalogo/grupos` | Query `producto_id`; POST `{producto_id, nombre, es_obligatorio, max_seleccion (>=1)}` -> 201 |
| PUT/DELETE | `/api/catalogo/grupos/{id}` | PUT parcial |
| GET/POST | `/api/catalogo/grupos/{id}/modificadores` | POST `{nombre, precio_adicional (money)}` -> 201 |
| PUT/DELETE | `/api/catalogo/modificadores/{id}` | PUT parcial |
| GET/PUT | `/api/catalogo/productos/{id}/receta` | PUT `{nombre, rendimiento_porciones (>=1), ingredientes: [{producto_id, cantidad_porcion, es_opcional?}]}` (upsert) |

## Inventario

Lectura: ADMIN, GERENTE, CAJERO, COCINA, INVITADO_AUDITORIA. Escritura: ADMIN,
GERENTE (+CSRF).

| Método | Ruta | Parámetros |
|---|---|---|
| GET/POST | `/api/inventario/almacenes` | POST `{codigo (max:20), nombre (max:100), descripcion?}` -> 201 |
| GET/PUT/DELETE | `/api/inventario/almacenes/{id}` | PUT parcial |
| GET | `/api/inventario/existencias` | Query `almacen_id`; filas `{producto_id, nombre, existencia, stock_minimo, costo}` |
| GET | `/api/inventario/movimientos` | Filtros + paginación |
| POST | `/api/inventario/movimientos` | `{tipo: ENTRADA|SALIDA, items: [{producto_id, cantidad, variante_id?}], almacen_id?, referencia_id?}` -> 201; 409 stock insuficiente |
| POST | `/api/inventario/ajustes` | `{producto_id, cantidad_fisica (money >= 0), motivo}` -> 201 |
| POST | `/api/inventario/transferencias` | `{producto_id, cantidad (int >= 1), origen, destino, notas?}` -> 201 |
| POST | `/api/inventario/mermas` | `{producto_id, cantidad (money), motivo, justificacion?}` -> 201 |

## Empleados

Lectura: ADMIN, GERENTE, CAJERO, INVITADO_AUDITORIA. Escritura: ADMIN, GERENTE
(+CSRF).

| Método | Ruta | Parámetros |
|---|---|---|
| GET | `/api/empleados` | Filtros `buscar`, `estado` (ACTIVO/INACTIVO/BAJA), `departamento_id`, `puesto_id`, `pagina` -> paginado |
| POST | `/api/empleados` | `{nombre, apellido_paterno, ...}` -> 201 con `codigo_empleado` autogenerado |
| GET/PUT | `/api/empleados/{id}` | PUT parcial |
| DELETE | `/api/empleados/{id}` | Cuerpo `{motivo_baja}` obligatorio (baja lógica) |
| POST | `/api/empleados/{id}/cambiar-estado` | `{estado: ACTIVO|INACTIVO|BAJA, motivo_baja?}` |
| GET/POST | `/api/empleados/puestos` | POST `{nombre, descripcion?, nivel?}` |
| PUT/DELETE | `/api/empleados/puestos/{id}` | DELETE = 409 si tiene empleados |
| GET/POST | `/api/empleados/departamentos` | POST `{nombre, descripcion?}` |
| PUT/DELETE | `/api/empleados/departamentos/{id}` | DELETE = 409 si tiene empleados |

## Usuarios

Lectura: ADMIN, GERENTE, INVITADO_AUDITORIA. Escritura: solo ADMIN (+CSRF).
Respuestas sin `password_hash`.

| Método | Ruta | Parámetros |
|---|---|---|
| GET | `/api/usuarios` | Filtros `rol`, `buscar`, `activo`, `bloqueado`, `pagina` -> paginado |
| POST | `/api/usuarios` | `{email, password (min:8|max_bytes:72), nombre_completo, rol, empleado_id?, tema?}` -> 201 |
| GET/PUT | `/api/usuarios/{id}` | PUT parcial `{email?, password?, nombre_completo?, rol?, empleado_id?, activo?}` |
| DELETE | `/api/usuarios/{id}` | Desactivación (`activo = 0`) |
| POST | `/api/usuarios/{id}/bloquear` | `{bloquear: bool, motivo?}` (motivo obligatorio al bloquear) |

## Turnos

Lectura: ADMIN, GERENTE, CAJERO, INVITADO_AUDITORIA. Escritura: ADMIN, GERENTE
(+CSRF).

| Método | Ruta | Parámetros |
|---|---|---|
| GET | `/api/turnos` | Filtros `usuario_id`, `estado`, `fecha`, `pagina` -> paginado |
| POST | `/api/turnos` | `{usuario_id, hora_inicio, hora_fin (fechas completas), fecha?, notas?}` -> 201; 409 traslape |
| GET/PUT | `/api/turnos/{id}` | PUT parcial (horario solo PROGRAMADO) |
| DELETE | `/api/turnos/{id}` | Solo PROGRAMADO |
| POST | `/api/turnos/{id}/iniciar` | PROGRAMADO -> EN_CURSO (+ asistencia) |
| POST | `/api/turnos/{id}/cerrar` | EN_CURSO -> CERRADO (+ salida y minutos) |
| POST | `/api/turnos/{id}/marcar-ausente` | PROGRAMADO -> AUSENTE |
| POST | `/api/turnos/{id}/asistencia` | `{accion: entrada|salida}` -> asistencia |
| GET | `/api/turnos/propinas/config` | Configuración activa |
| PUT | `/api/turnos/propinas/config` | `{metodo: IGUAL|POR_HORAS|POR_VENTAS, porcentaje_cocina, porcentaje_servicio}` (cocina+servicio=100) |
| GET | `/api/turnos/propinas/distribucion` | Query `turno_id` -> `{total_propinas, metodo, desglose, cocina, porcentaje_cocina}` |

## Mesas y Reservas

Lectura: ADMIN, GERENTE, CAJERO, COCINA, INVITADO_AUDITORIA. Escritura: ADMIN,
GERENTE, CAJERO (+CSRF).

| Método | Ruta | Parámetros |
|---|---|---|
| GET/POST | `/api/mesas/zonas` | POST `{nombre, descripcion?, orden?}`; 409 nombre duplicado |
| GET/PUT/DELETE | `/api/mesas/zonas/{id}` | DELETE = baja lógica |
| GET | `/api/mesas` | Mapa completo por zona (sin paginación) |
| POST | `/api/mesas` | `{etiqueta, zona_id, capacidad (1-50), notas?}` -> 201 |
| GET/PUT/DELETE | `/api/mesas/{id}` | PUT parcial; DELETE baja lógica |
| POST | `/api/mesas/{id}/estado` | `{estado: DISPONIBLE|OCUPADA|RESERVADA|FUERA_SERVICIO}` |
| GET | `/api/mesas/{id}/comensales` | Conteo actual (última fila) |
| POST | `/api/mesas/{id}/comensales` | `{cantidad: int >= 1}` -> 201 |
| GET | `/api/reservas` | Filtros + paginación |
| POST | `/api/reservas` | `{nombre_cliente, comensales (>=1), fecha_hora (date), telefono_cliente?, mesa_id?/mesas: [ids], notas?}` -> 201; 409 conflicto de horario/capacidad |
| GET/PUT/DELETE | `/api/reservas/{id}` | Solo CONFIRMADA |
| POST | `/api/reservas/{id}/estado` | `{estado: CANCELADA|COMPLETADA|NO_PRESENTADO}` |

## Clientes

Lectura: ADMIN, GERENTE, CAJERO, INVITADO_AUDITORIA. Escritura: ADMIN, GERENTE,
CAJERO (+CSRF).

| Método | Ruta | Parámetros |
|---|---|---|
| GET | `/api/clientes` | Filtros `buscar`, `activo`, `pagina` -> paginado |
| POST | `/api/clientes` | `{nombre, telefono?, email?, direccion?, fecha_nacimiento?, consentimiento_datos?, consentimiento_canal?, notas?, activo?}` -> 201 |
| GET/PUT/DELETE | `/api/clientes/{id}` | PUT parcial; DELETE baja lógica |
| GET | `/api/clientes/{id}/historial` | Eventos de lealtad |
| POST | `/api/clientes/{id}/recompensas` | `{recompensa_id, venta_id?}` -> redención |

## Pedidos

| Método | Ruta | Roles |
|---|---|---|
| GET | `/api/pedidos` | ADMIN, GERENTE, CAJERO, COCINA, INVITADO_AUDITORIA |
| POST | `/api/pedidos` | ADMIN, GERENTE, CAJERO (+CSRF) |
| GET | `/api/pedidos/{id}` | Lectura |
| PUT | `/api/pedidos/{id}` | ADMIN, GERENTE, CAJERO (+CSRF) — solo PENDIENTE |
| DELETE | `/api/pedidos/{id}` | ADMIN, GERENTE, CAJERO (+CSRF) — cancelación lógica |
| POST | `/api/pedidos/{id}/transicion` | ADMIN, GERENTE, CAJERO, COCINA (+CSRF) |
| POST | `/api/pedidos/{id}/reprogramar` | ADMIN, GERENTE, CAJERO (+CSRF) |

- `GET /api/pedidos` — filtros `estado`, `canal`, `modalidad`, `buscar`,
  `retrasados`, `pagina` (422 en filtros inválidos).
- `POST /api/pedidos` — cuerpo: `canal` (in:POS,WHATSAPP,TELEFONO,OTRO; default
  POS), `modalidad` required (in:LOCAL,RECOGER,DOMICILIO), `nombre_cliente`
  required, `telefono_cliente?`, `direccion_entrega?`, `cliente_id?`,
  `consentimiento_contacto` boolean, `hora_programada?` (date), `notas?`,
  `instrucciones_especiales?`, `items` requerido
  (`producto_id`, `variante_id?`, `cantidad` >= 1, `notas?`). Respuesta 201
  `{"data": {"pedido_id": "..."}, "mensaje": "Pedido creado."}`. Errores: 422
  validaciones (teléfono en WHATSAPP/TELEFONO, dirección en DOMICILIO,
  consentimiento fuera de POS), 404 producto inexistente.
- `POST /api/pedidos/{id}/transicion` — `{estado}` (PENDIENTE/EN_PREPARACION/
  LISTO_PARA_RECOGER/EN_CAMINO/ENTREGADO/CANCELADO). Respuesta 200
  `{"data": {"estado": "..."}, "mensaje": "Estado actualizado."}`. Errores: 409
  transición inválida o EN_CAMINO sin DOMICILIO; 403 si COCINA intenta otra
  transición.
- `POST /api/pedidos/{id}/reprogramar` — `{hora_programada}` (date, futura);
  409 si no está PENDIENTE/EN_PREPARACION.

## Proveedores

Lectura: ADMIN, GERENTE, INVITADO_AUDITORIA. Escritura: ADMIN, GERENTE (+CSRF).

| Método | Ruta | Parámetros |
|---|---|---|
| GET | `/api/proveedores` | Filtros `buscar`, `activo`, `pagina` |
| POST | `/api/proveedores` | `{razon_social, contacto?, email?, telefono?, direccion?, activo?}` -> 201; 409 razón social duplicada |
| GET/PUT/DELETE | `/api/proveedores/{id}` | PUT parcial; DELETE baja lógica |

## Compras

Lectura: ADMIN, GERENTE, INVITADO_AUDITORIA. Escritura: ADMIN, GERENTE (+CSRF).

| Método | Ruta | Parámetros |
|---|---|---|
| GET | `/api/compras/ordenes` | Filtros `estado` (EMITIDA/PARCIALMENTE_RECIBIDA/RECIBIDA/CANCELADA), `pagina` |
| POST | `/api/compras/ordenes` | `{proveedor_id, items: [{producto_id, cantidad, precio}], notas?}` -> 201 con detalle y total |
| GET | `/api/compras/ordenes/{id}` | Datos, items, total y cuenta asociada |
| POST | `/api/compras/ordenes/{id}/recibir` | `{items: [{item_orden_id, cantidad}], notas?}` -> 201; 409 excede lo ordenado (`Se recibirían {n} unidades de {producto} pero la orden solo tiene {m}.`) |
| POST | `/api/compras/ordenes/{id}/cancelar` | `{motivo}` (required|max:500) |
| GET | `/api/compras/cuentas-pagar` | Filtros `estado`, `proveedor_id`, `vencidas`, `pagina` |
| GET | `/api/compras/cuentas-pagar/{id}` | - |
| POST | `/api/compras/cuentas-pagar/{id}/pagar` | `{monto (money), metodo (EFECTIVO/TARJETA/TRANSFERENCIA), notas?}` -> 200 con `saldo_pendiente`; 409 monto > saldo o ya pagada |

## Promociones

Lectura: ADMIN, GERENTE, CAJERO, INVITADO_AUDITORIA. Escritura: ADMIN, GERENTE
(+CSRF). `POST /api/promociones/vista-previa` es escritura HTTP pero de solo
cálculo: roles de lectura + CSRF.

| Método | Ruta | Parámetros |
|---|---|---|
| GET | `/api/promociones` | Lista con reglas y etiqueta (marca VENCIDAS) |
| POST | `/api/promociones` | `{nombre, tipo: PORCENTAJE|MONTO_FIJO|NXD, valor, fecha_inicio, fecha_fin, descripcion?, reglas?: [{tipo, valor_id?, valor}]}` -> 201 |
| GET/PUT/DELETE | `/api/promociones/{id}` | PUT parcial; DELETE baja lógica |
| POST | `/api/promociones/vista-previa` | `{promocion_id, items: [{producto_id, cantidad, precio_unitario, variante_id?, categoria_id?}]}` -> `{"data": {aplica, monto, etiqueta, promocion}}` |

## Ventas

| Método | Ruta | Roles |
|---|---|---|
| GET | `/api/ventas` | ADMIN, GERENTE, CAJERO, INVITADO_AUDITORIA |
| POST | `/api/ventas` | ADMIN, GERENTE, CAJERO (+CSRF) |
| GET | `/api/ventas/{id}` | ADMIN, GERENTE, CAJERO, INVITADO_AUDITORIA |
| POST | `/api/ventas/{id}/anular` | ADMIN, GERENTE (+CSRF) |

- `GET /api/ventas` — filtros `estado` (COMPLETADA/ANULADA), `fecha_desde`,
  `fecha_hasta`, `usuario_id`, `mesa_id`, `cliente_id`, `pagina`, `por_pagina`
  -> paginado.
- `POST /api/ventas` — cuerpo completo (items con modificadores, pagos
  multimoneda, descuento, propina, `crear_pedido`): ver el contrato literal y el
  paso a paso en `docs/modules/ventas.md`. Respuesta 201:
  `{"data": {"venta_id", "numero_venta", "monto_subtotal", "monto_descuento",
  "monto_iva", "monto_total", "cambio", "puntos_ganados?", "pedido_id?"},
  "mensaje": "Venta registrada."}`. Errores típicos: 409 sin caja abierta, 422
  validaciones/grupos/suma de pagos, 404 producto inexistente.
- `GET /api/ventas/{id}` — detalle con desglose (items congelados, pagos,
  descuentos).
- `POST /api/ventas/{id}/anular` — `{motivo}` (required|max_bytes:500). Respuesta
  200 `{"data": {"venta_id", "estado": "ANULADA"}, "mensaje": "Venta anulada."}`.
  Errores: 404 no existe; 409 ya anulada o caja cerrada.

## Módulos entregados en paralelo (fuera del alcance de esta referencia)

Los módulos Dashboard, Configuración, Reportes y Pantallas se integran en paralelo
y registran sus propias rutas en `app/Modules/{Dashboard,Configuracion,Reportes,Pantallas}/routes.php`:
`GET /api/dashboard/kpis`, `GET|PUT /api/configuracion`,
`GET|PUT /api/configuracion/mfa`, `GET|POST /api/reportes`,
`GET /api/reportes/tipos`, `GET /api/reportes/{id}`,
`GET /api/reportes/{id}/descargar` y las páginas `GET /pos`, `GET /kds` y
`GET /reportes`. Cada constructor documenta su módulo (parámetros, respuestas y
reglas) en sus propios `docs/modules/*.md`; no se duplican aquí.

## Ejemplos curl de flujos clave

### Login con cookie jar + token CSRF

```bash
# 1) Obtener sesion y token CSRF (la sesion crea el token):
curl -s -c cookies.txt https://cig.ejemplo.com/login -o /dev/null

# El token CSRF vive en la sesion; para la API el front lo toma de la pagina
# (campo _token / csrf_token). Supongalo en $TOKEN:
TOKEN=$(curl -s -b cookies.txt https://cig.ejemplo.com/login \
  | grep -oP 'name="_token" value="\K[a-f0-9]+')

# 2) Login (JSON; devuelve el usuario y mantiene la cookie de sesion):
curl -s -b cookies.txt -c cookies.txt \
  -H "Content-Type: application/json" \
  -H "X-CSRF-Token: $TOKEN" \
  -d '{"email":"admin@ejemplo.com","password":"contrasena-segura-1a"}' \
  https://cig.ejemplo.com/api/auth/login
# {"data":{"id":"...","email":"admin@ejemplo.com","rol":"ADMIN",...}}

# 3) Consultar la sesion:
curl -s -b cookies.txt https://cig.ejemplo.com/api/auth/me
```

### Crear una categoria

```bash
curl -s -b cookies.txt \
  -H "Content-Type: application/json" -H "X-CSRF-Token: $TOKEN" \
  -d '{"nombre":"Bebidas"}' \
  https://cig.ejemplo.com/api/catalogo/categorias
# 201 {"data":{"id":"...","nombre":"Bebidas","activo":true,...},"mensaje":"..."}
```

### Venta completa con items y pagos (cobro en efectivo con cambio)

```bash
curl -s -b cookies.txt \
  -H "Content-Type: application/json" -H "X-CSRF-Token: $TOKEN" \
  -d '{
    "moneda": "MXN",
    "propina": "15.00",
    "crear_pedido": true,
    "items": [
      {"producto_id": "abc123def456789012345678",
       "variante_id": null,
       "cantidad": 2,
       "modificador_ids": ["def456abc789012345678901"],
       "notas": "sin cebolla"}
    ],
    "pagos": [
      {"metodo": "EFECTIVO", "moneda": "MXN",
       "monto": "220.00", "monto_recibido": "300.00"}
    ]
  }' \
  https://cig.ejemplo.com/api/ventas
# 201 {"data":{"venta_id":"...","numero_venta":5,"monto_subtotal":"190.00",
#        "monto_descuento":"0.00","monto_iva":"26.21","monto_total":"220.00",
#        "cambio":"80.00","puntos_ganados":220,"pedido_id":"..."},
#  "mensaje":"Venta registrada."}
```

(IVA 16% incluido en precio: 190.00 x 16/116 = 26.21; propina 15.00 sumada
después del IVA.)
