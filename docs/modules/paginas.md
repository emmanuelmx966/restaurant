<!--
 * CIG RESTAURANT - Sistema de Gestión Integral
 * Copyright (c) 2026-Emmanuel Caballero De La Rosa. Todos los derechos reservados.
 * Ubicación: Tijuana, Baja California, México.
 * Contacto: caballeroemanuel966@gmail.com | emmanuel@emmanuel-mx.com
 * ADVERTENCIA LEGAL DE PROPIEDAD EXCLUSIVA: El uso de la denominación "CIG" o cualquier
 * mención a esta organización no figura en una cesión directa de derechos. Emmanuel
 * Caballero De La Rosa es el único y absoluto propietario de todos los derechos de autor,
 * propiedad intelectual y activos derivados de este sistema. Cualquier transferencia solo
 * es posible mediante procesos legales aplicados. El uso, copia, modificación o
 * distribución no autorizada está estrictamente prohibida.
 * @version 0.1.0
 * @creation date 2026-12-30
 * @latest edition 2026-12-30
-->

# Módulo Paginas (páginas HTML de gestión)

## Propósito

Expone las páginas HTML de los módulos de gestión (sección 5 de `docs/DEVELOPMENT.md`)
bajo el layout `views/layouts/base.php`. Un único controlador con un método por página;
los datos los consume el JS de cada vista contra las rutas `/api` de cada módulo.
POS, KDS y Reportes los sirve el módulo Pantallas (no este).

## Archivos

- `app/Modules/Paginas/PaginasController.php` — controlador.
- `app/Modules/Paginas/routes.php` — rutas GET con `auth` + `roles:` por página.
- `app/Modules/Paginas/bindings.php` — PaginasController(View, SessionManager, Config).
- `public/assets/js/paginas.js` — motor CRUD declarativo (`CIG.crud`, `CIG.tablaDatos`).
- `views/pages/{catalogo,empleados,usuarios,turnos,clientes,mesas,reservaciones,pedidos,proveedores,compras,inventario,promociones,ventas,caja,configuracion}.php`.

## Rutas de páginas (GET; todas exigen sesión)

| Ruta | Método del controlador | Roles permitidos | Escritores (ven controles) |
|---|---|---|---|
| `/` | dashboard (vista existente) | ADMIN, GERENTE, CAJERO, COCINA, INVITADO_AUDITORIA | — |
| `/catalogo` | catalogo | todos | ADMIN, GERENTE |
| `/empleados` | empleados | ADMIN, GERENTE, CAJERO, INVITADO_AUDITORIA | ADMIN, GERENTE |
| `/usuarios` | usuarios | ADMIN, GERENTE, INVITADO_AUDITORIA | ADMIN |
| `/turnos` | turnos | ADMIN, GERENTE, CAJERO, INVITADO_AUDITORIA | ADMIN, GERENTE |
| `/clientes` | clientes | ADMIN, GERENTE, CAJERO, INVITADO_AUDITORIA | ADMIN, GERENTE, CAJERO |
| `/mesas` | mesas | todos | ADMIN, GERENTE, CAJERO |
| `/reservaciones` | reservaciones | todos | ADMIN, GERENTE, CAJERO |
| `/pedidos` | pedidos | todos | ADMIN, GERENTE, CAJERO (COCINA solo botones de transición a EN_PREPARACION / LISTO_PARA_RECOGER) |
| `/proveedores` | proveedores | ADMIN, GERENTE, INVITADO_AUDITORIA | ADMIN, GERENTE |
| `/compras` | compras | ADMIN, GERENTE, INVITADO_AUDITORIA | ADMIN, GERENTE |
| `/inventario` | inventario | todos | ADMIN, GERENTE |
| `/promociones` | promociones | ADMIN, GERENTE, CAJERO, INVITADO_AUDITORIA | ADMIN, GERENTE |
| `/ventas` | ventas | ADMIN, GERENTE, CAJERO, INVITADO_AUDITORIA (COCINA sin acceso, sección 4) | — (anular: ADMIN, GERENTE) |
| `/caja` | caja | ADMIN, GERENTE, CAJERO, INVITADO_AUDITORIA | ADMIN, GERENTE, CAJERO |
| `/configuracion` | configuracion | ADMIN, GERENTE, INVITADO_AUDITORIA | ADMIN |

`INVITADO_AUDITORIA` nunca ve controles de escritura: el helper `puedeEscribir()`
exige rol escritor y excluye a `INVITADO_AUDITORIA` (además el ReadOnlyMiddleware
global bloquea sus escrituras contra las APIs).

## Variables que pasa el controlador a cada vista

`titulo`, `usuario` (array de sesión), `tema` (preferencia del usuario o `app.tema`),
`temasDisponibles` (de `config/themes.php`), `puedeEscribir` (bool), `esInvitado` (bool).

## Motor CIG.crud (public/assets/js/paginas.js)

```
CIG.crud(montaje, config)
config = {
  endpoint: '/api/x' | function(): string,   // lista GET (?pagina= y filtros)
  crear: '/api/x' | null,                    // POST
  actualizar: '/api/x/{id}' | null,          // PUT
  eliminar: '/api/x/{id}' | null,            // DELETE (con confirmación)
  columnas: [{clave, etiqueta, formato: texto|moneda|fecha|fecha_hora|insignia|numero|booleano,
              variantes?: {VALOR: exito|error|advertencia|info|neutral}, alinear?: 'derecha'}],
  filtros: [{nombre, etiqueta, tipo: texto|select, opciones?: [{valor, etiqueta}] | function, placeholder?}],
  formulario: [{nombre, etiqueta, tipo: texto|numero|moneda|textarea|select|checkbox|fecha|datetime-local|password,
                opciones?: [{valor, etiqueta}] | function (se resuelven al abrir el modal),
                obligatorio?, ayuda?, min?, max?, soloCrear?, omitirSiVacio?, valorDefecto?}],
  acciones: [{etiqueta, clase, visible?(fila), alClick(fila, refrescar)}],  // botones extra por fila
  etiquetaRegistro: 'producto', nombreRegistro: function(fila),
  textoNuevo, textoVacio, alAbrirModal(fila, form, campos), trasGuardar()
}
```

Funcionalidad: barra de filtros (query params), botón Nuevo, tabla con formatos e
insignias, acciones Editar/Eliminar/extra por fila, paginación (Anterior/Siguiente +
"Página N de M — total T"; detecta listas paginadas `{data,total,pagina,por_pagina}`
y listas planas), estado vacío, estado cargando, modal de formulario accesible
(labels for/id, aria-describedby, focus al primer campo, Escape cierra — gestión de
modales de app.js), errores 422 mapeados por campo (`input.error-input` +
`p.campo-error`), toasts de éxito/error y refresco tras escribir.
`CIG.tablaDatos(montaje, columnas, filas)` renderiza tablas de solo lectura.

## API que consume cada página

| Página | Endpoints |
|---|---|
| dashboard | GET /api/dashboard/kpis (vista preexistente) |
| catalogo | GET|POST /api/catalogo/productos, PUT|DELETE /api/catalogo/productos/{id}; GET|POST /api/catalogo/categorias (+{id}); GET|POST /api/catalogo/productos/{id}/variantes, PUT|DELETE /api/catalogo/variantes/{id}; GET|POST /api/catalogo/grupos?producto_id= (+{id}); GET|POST /api/catalogo/grupos/{id}/modificadores, PUT|DELETE /api/catalogo/modificadores/{id}; GET|PUT /api/catalogo/productos/{id}/receta |
| empleados | GET|POST /api/empleados, PUT|DELETE /api/empleados/{id}, POST /api/empleados/{id}/cambiar-estado; /api/empleados/puestos, /api/empleados/departamentos (CRUD) |
| usuarios | GET|POST /api/usuarios, PUT /api/usuarios/{id}, POST /api/usuarios/{id}/bloquear; GET /api/empleados?estado=ACTIVO (select) |
| turnos | GET|POST /api/turnos, PUT|DELETE /api/turnos/{id}, POST /api/turnos/{id}/iniciar|cerrar|marcar-ausente|asistencia; GET|PUT /api/turnos/propinas/config; GET /api/turnos/propinas/distribucion?turno_id=; GET /api/usuarios?activo=1 (select) |
| clientes | GET|POST /api/clientes, PUT|DELETE /api/clientes/{id}; GET /api/clientes/{id}/historial; POST /api/clientes/{id}/recompensas |
| mesas | GET /api/mesas (mapa por zonas), GET|POST /api/mesas, PUT|DELETE /api/mesas/{id}, POST /api/mesas/{id}/estado, GET|POST /api/mesas/{id}/comensales; /api/mesas/zonas (CRUD) |
| reservaciones | GET|POST /api/reservas, PUT|DELETE /api/reservas/{id}, POST /api/reservas/{id}/estado |
| pedidos | GET|POST /api/pedidos, POST /api/pedidos/{id}/transicion, POST /api/pedidos/{id}/reprogramar; GET /api/catalogo/productos (items) |
| proveedores | GET|POST /api/proveedores, PUT|DELETE /api/proveedores/{id} (el detalle trae ordenes_compra y cuentas_por_pagar) |
| compras | GET|POST /api/compras/ordenes, GET /api/compras/ordenes/{id}, POST /api/compras/ordenes/{id}/recibir|cancelar; GET /api/compras/cuentas-pagar, POST /api/compras/cuentas-pagar/{id}/pagar; GET /api/proveedores y /api/catalogo/productos (selects) |
| inventario | GET /api/inventario/existencias (?bajo_stock=), GET /api/inventario/movimientos (filtros), /api/inventario/almacenes (CRUD), POST /api/inventario/ajustes|transferencias|mermas; GET /api/catalogo/productos (select) |
| promociones | GET|POST /api/promociones, PUT|DELETE /api/promociones/{id} (las reglas viajan en el cuerpo como `reglas: [{tipo, valor_id?, valor}]`), POST /api/promociones/vista-previa; GET /api/catalogo/productos y /categorias (selects) |
| ventas | GET /api/ventas (filtros estado/fecha), GET /api/ventas/{id} (detalle), POST /api/ventas/{id}/anular (solo ADMIN/GERENTE) |
| caja | GET /api/caja/actual, POST /api/caja/apertura, GET /api/caja/resumen (refresco cada 30 s), GET|POST /api/caja/gastos, POST /api/caja/cierre (403 por tolerancia mantiene el modal con el error y resalta el campo de autorización) |
| configuracion | GET|PUT /api/configuracion; GET|PUT /api/configuracion/mfa (contrato de la sección 5; ver nota) |

### Nota sobre /api/configuracion

La página consume `GET|PUT /api/configuracion` y `GET|PUT /api/configuracion/mfa`
del módulo Configuracion (registrado por otro agente durante esta misma entrega).
Contrato verificado contra su controlador: GET devuelve
`{general: {url, timezone, moneda, iva{tasa, incluido_en_precio}, tema, por_pagina,
propina_sugerida, reserva_duracion_minutos, caja{tolerancia_porcentaje}}, temas,
mfa, algoritmo_password}`; PUT acepta subconjunto de claves editables (incluida
`tema`, validada contra los temas disponibles) con anidados `iva`/`caja`. Las
políticas MFA viajan como lista `[{rol, requerido}]` (GET en `data.politicas` de
`/mfa` y en `data.mfa` de la vista general); el PUT de `/mfa` exige
`{politicas: [{rol, requerido}]}`. El parser de la página es tolerante a ambas
formas (lista o mapa) para no depender del orden de integración.

## Decisiones

1. La eliminación de productos/categorías del catálogo es baja lógica (DELETE);
   el formulario de producto no incluye `activo` porque la regla PUT del módulo
   Catálogo no acepta ese campo.
2. Redimir recompensa pide el `recompensa_id` como texto: el módulo Clientes no
   expone un endpoint de listado de recompensas (verificado en sus routes).
3. En compras, el nombre del proveedor se resuelve en el cliente paginando
   `/api/proveedores` (las filas de órdenes traen solo `proveedor_id`).
4. Ventas: el detalle muestra items (con modificadores congelados), pagos con
   cambio, descuentos y totales desglosados. No hay columna de propina en la
   tabla `ventas` (vive en `propinas`), por lo que no se muestra en el detalle.
5. Pedidos calcula el badge RETRASADO y los botones de transición en JS con la
   máquina de estados del servicio (TRANSICIONES) y filtra los destinos de
   COCINA a EN_PREPARACION / LISTO_PARA_RECOGER.

## Evidencia de verificación

- `php -l` sin errores en el controlador, rutas, bindings y las 15 vistas.
- `node --check public/assets/js/paginas.js` sin errores.
- Smoke render (script externo en /tmp): 66 combinaciones rol-página permitidas
  renderizan sin warnings ni notices, con sidebar correcto por rol, y el
  controlador redirige a /login sin sesión.
