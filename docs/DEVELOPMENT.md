# CIG RESTAURANT — Guía de desarrollo, arquitectura y contratos internos

**Versión del sistema: 0.1.0-beta (única fuente de verdad: `composer.json` de la raíz).**
**Versión unitaria de archivos: 0.1.0 (etiqueta `@version` de cada archivo, sin sufijos).**

Este documento define la arquitectura, las convenciones obligatorias y los contratos
entre módulos del sistema. Es vinculante para todo cambio de código.

---

## 1. Stack y principios

- **PHP 8.1+ nativo**. PROHIBIDO cualquier framework de backend (Laravel, Symfony, CodeIgniter).
- **HTML + CSS + JavaScript puro** en el frontend. PROHIBIDO React/Vue/Angular/jQuery.
  Se permiten utilidades autónomas sin dependencias (qrcode.js para QR de MFA).
- **Agnóstico a base de datos**: MySQL 8.0+ y PostgreSQL 14+ (PDO). SQLite solo para pruebas.
- **BCMath para todo cálculo monetario** (`Cig\Core\Money`). PROHIBIDOS `+ - * /` en montos.
- **Sin valores hardcodeados**: toda constante de negocio vive en `config/*.php` (archivo)
  o en la tabla `configuracion` (base de datos, editable en la UI).
- **Sin emojis** en código, UI, comentarios ni documentación.
- **Sin comandos de control de versiones** en flujos de trabajo del sistema.
- PSR-12 en estilo, PSR-4 en autoload (`Cig\` → `app/`), `declare(strict_types=1)` SIEMPRE.

## 2. Encabezado legal obligatorio

TODO archivo creado o modificado inicia con el bloque legal exacto (adaptado al lenguaje).
Plantillas en `docs/CONVENCIONES-ENCABEZADO.md` (PHP, CSS/JS, HTML, SQL, XML, Markdown).
Etiquetas: `@version 0.1.0`, `@creation date 2026-12-30`, `@latest edition 2026-12-30`.

## 3. Estructura de directorios

```
app/
  Core/            Núcleo: Money, Config, ConfigWriter, Env, Container, Request, Response,
                   Router, MiddlewareInterface, Exceptions, helpers.php
  Core/Database/   DatabaseInterface, AbstractPdoDatabase, DatabaseMySQL,
                   DatabasePostgreSQL, DatabaseSQLite, ConnectionFactory, QueryBuilder,
                   BaseRepository
  Security/        PasswordHasher, Totp, Cipher, MfaService, SessionManager, Csrf,
                   Validator, RateLimiter, AuditLogger
  Auth/            AuthService, AuthController
  Middleware/      AuthMiddleware, RolesMiddleware, CsrfMiddleware, AuditMiddleware,
                   ReadOnlyMiddleware (bloquea escritura a INVITADO_AUDITORIA)
  Modules/<M>/     Por módulo: <M>Controller (HTTP), <M>Service (negocio),
                   <M>Repository (datos) + routes.php + bindings.php
  Modules/Reportes/ PdfWriter, XlsxWriter, CsvWriter, ReportService, ReportController
  Core/View/       View (motor de plantillas PHP nativo)
views/
  layouts/base.php          Layout principal (inyecta tema activo, sidebar, header)
  components/*.php          header, sidebar, footer, modal, table, form, badge, pagination
  pages/*.php               Una por pantalla
config/           app.php database.php security.php themes.php (despliegue/bootstrap)
database/migrations/  Migraciones SQL portables (001_...sql en orden alfabético)
database/seeds/       Datos semilla (roles admin, datos mínimos)
public/           index.php (front controller), install/ (instalador web), assets/
docs/             Documentación real del sistema (modules/, api.md, INSTALLATION.md...)
tests/            Unit/ e Integration/ (PHPUnit)
```

## 4. Roles y permisos

Roles (enum en BD): `ADMIN`, `GERENTE`, `CAJERO`, `COCINA`, `INVITADO_AUDITORIA`.

Reglas:
1. `INVITADO_AUDITORIA` es de SOLO LECTURA TOTAL: el middleware rechaza POST/PUT/DELETE
   en cualquier ruta excepto nada. Ni siquiera puede cambiar su propio perfil.
2. Toda cuenta convencional (ADMIN, GERENTE, CAJERO, COCINA) exige `empleado_id`
   asociado a un empleado ACTIVO. `INVITADO_AUDITORIA` es la única excepción (empleado_id NULL).
3. Matriz por módulo (R = lectura, E = escritura, R/E = ambos, - = sin acceso):

| Módulo | ADMIN | GERENTE | CAJERO | COCINA | INVITADO_AUDITORIA |
|---|---|---|---|---|---|
| Dashboard | R | R | R | R | R |
| Catálogo (productos/categorías/variantes/modificadores/recetas) | R/E | R/E | R | R | R |
| Inventario (movimientos/almacenes/mermas/ajustes/transferencias) | R/E | R/E | R | R | R |
| Empleados / Turnos / Asistencias / Propinas | R/E | R/E | R | - | R |
| Usuarios | R/E | R | - | - | R |
| Mesas / Reservas | R/E | R/E | R/E | R | R |
| Clientes / Lealtad | R/E | R/E | R/E | - | R |
| Pedidos | R/E | R/E | R/E | R (solo cambio de estado de preparación) | R |
| POS / Ventas | R/E | R/E | R/E (anular: solo ADMIN/GERENTE) | - | R |
| Caja (apertura/gastos/cierre) | R/E | R/E | R/E (tolerancia exige GERENTE/ADMIN) | - | R |
| Proveedores / Compras / Cuentas por pagar | R/E | R/E | - | - | R |
| Promociones | R/E | R/E | R | - | R |
| Reportes | R/E | R/E | R | - | R |
| Configuración del sistema / políticas MFA | R/E | R | - | - | R |
| Perfil propio (tema, MFA) | R/E | R/E | R/E | R/E | R |

## 5. Mapa de rutas (vinculante)

Convenciones: páginas HTML en la raíz; API JSON bajo `/api`. Middleware: `auth`
(requiere sesión), `roles:ADMIN,GERENTE` (roles permitidos). CSRF: todo POST/PUT/DELETE
HTML lleva `_token`; todo fetch JS lleva cabecera `X-CSRF-Token`.

### Páginas (GET, requieren sesión salvo login)
```
/login                    GET (formulario) + POST (credenciales + codigo_totp opcional)
/logout                   POST
/                         Dashboard (KPIs)
/perfil                   Perfil propio: tema + MFA (activar/desactivar, QR)
/catalogo  /empleados  /usuarios  /turnos  /clientes  /mesas  /reservaciones
/pedidos   /proveedores /compras   /inventario  /promociones  /pos
/ventas    /caja        /reportes  /configuracion  /kds
```

### API (JSON; prefijo /api)
```
POST   /api/auth/login           {email, password, codigo_totp?}
POST   /api/auth/logout
GET    /api/auth/me

GET|POST        /api/catalogo/categorias        GET|PUT|DELETE /api/catalogo/categorias/{id}
GET|POST        /api/catalogo/productos         GET|PUT|DELETE /api/catalogo/productos/{id}
GET|POST        /api/catalogo/productos/{id}/variantes   PUT|DELETE /api/catalogo/variantes/{id}
GET|POST        /api/catalogo/grupos            PUT|DELETE /api/catalogo/grupos/{id}
GET|POST        /api/catalogo/grupos/{id}/modificadores  PUT|DELETE /api/catalogo/modificadores/{id}
GET|PUT         /api/catalogo/productos/{id}/receta
GET|POST        /api/inventario/almacenes       GET|PUT|DELETE /api/inventario/almacenes/{id}
GET             /api/inventario/existencias     (por almacen y producto)
GET|POST        /api/inventario/movimientos
POST            /api/inventario/ajustes         POST /api/inventario/transferencias
POST            /api/inventario/mermas
GET|POST        /api/empleados                  GET|PUT|DELETE /api/empleados/{id}
POST            /api/empleados/{id}/cambiar-estado
GET|POST        /api/empleados/puestos          PUT|DELETE /api/empleados/puestos/{id}
GET|POST        /api/empleados/departamentos    PUT|DELETE /api/empleados/departamentos/{id}
GET|POST        /api/usuarios                   GET|PUT|DELETE /api/usuarios/{id}
POST            /api/usuarios/{id}/bloquear     {bloquear: bool, motivo?}
GET|POST        /api/turnos                     GET|PUT|DELETE /api/turnos/{id}
POST            /api/turnos/{id}/asistencia     {accion: 'entrada'|'salida'}
GET|PUT         /api/turnos/propinas/config
GET             /api/turnos/propinas/distribucion?turno_id= (calculo por metodo)
GET|POST        /api/clientes                   GET|PUT|DELETE /api/clientes/{id}
GET             /api/clientes/{id}/historial
POST            /api/clientes/{id}/recompensas  {recompensa_id, venta_id?}
GET|POST        /api/mesas/zonas                PUT|DELETE /api/mesas/zonas/{id}
GET|POST        /api/mesas                      GET|PUT|DELETE /api/mesas/{id}
POST            /api/mesas/{id}/estado          {estado}
GET|POST        /api/reservas                   GET|PUT|DELETE /api/reservas/{id}
POST            /api/reservas/{id}/estado       {estado}
GET|POST        /api/pedidos                    GET|PUT|DELETE /api/pedidos/{id}
POST            /api/pedidos/{id}/transicion    {estado}
GET|POST        /api/proveedores                GET|PUT|DELETE /api/proveedores/{id}
GET|POST        /api/compras/ordenes            GET /api/compras/ordenes/{id}
POST            /api/compras/ordenes/{id}/recibir   {items:[{item_orden_id, cantidad}], notas?}
POST            /api/compras/ordenes/{id}/cancelar
GET|POST        /api/compras/cuentas-pagar      GET /api/compras/cuentas-pagar/{id}
POST            /api/compras/cuentas-pagar/{id}/pagar  {monto, metodo, gasto_operativo?}
GET|POST        /api/promociones                GET|PUT|DELETE /api/promociones/{id}
POST            /api/promociones/vista-previa   {items, promocion_id}
GET             /api/pos/catalogo               (productos activos + variantes + grupos + modificadores + precios, para el POS)
GET             /api/ventas                     GET /api/ventas/{id}
POST            /api/ventas                     (registro transaccional completo)
POST            /api/ventas/{id}/anular         {motivo}
POST            /api/caja/apertura              {apertura_mxn, apertura_usd, tipo_cambio_dia}
GET             /api/caja/actual                (sesion activa o null)
GET|POST        /api/caja/gastos                GET /api/caja/resumen (totales del turno)
POST            /api/caja/cierre                {efectivo_real_mxn, efectivo_real_usd, notas?,
                                                 autorizacion_password? (si excede tolerancia)}
GET             /api/reportes                   GET /api/reportes/{id}
POST            /api/reportes                   {tipo, formato, parametros}
GET             /api/reportes/{id}/descargar    (verifica hash SHA-256 antes de servir)
GET             /api/dashboard/kpis             (indicadores en tiempo real)
GET|PUT         /api/configuracion              (claves de negocio editables)
GET|PUT         /api/configuracion/mfa          (politica MFA por rol)
GET             /api/reportes/tipos             (catalogo de tipos de reporte disponibles)
```

### Respuestas API
- Exito: `{"data": ...}` (200) o `{"data": ..., "mensaje": "..."}` (201 en creación).
- Listas paginadas: `{"data": [...], "total": int, "pagina": int, "por_pagina": int}`.
- Error: `{"error": "mensaje"}` + estado HTTP (401/403/404/405/409/422/429/500).
- 422 incluye `"detalles": {"errors": {"campo": ["mensaje"]}}`.

## 6. Modelo de datos (tablas)

Fuente de verdad de columnas: `database/migrations/*.sql` (portadas desde el esquema
del sistema anterior en `work/old-system/backend/prisma/schema.prisma` — SOLO lectura
de referencia). Nombres snake_case. IDs: VARCHAR(24) hexadecimales generados por la app
(`Cig\Core\new_id()`), sin secuenciales de BD. Folios de negocio (numero_venta,
numero_pedido, numero_orden, numero_reserva): INT únicos generados con candado asesor.

Tablas por módulo (enum-style columns son VARCHAR(30) con CHECK):

- **Identidad**: usuarios, empleados, puestos, departamentos, intentos_login, mfa_config, user_mfa
- **Catálogo**: categorias, productos, variantes, grupos_modificador, modificadores, recetas, ingredientes_receta
- **Ventas**: ventas, items_venta, modificadores_aplicados_venta, pagos_venta, descuentos_aplicados
- **Caja**: cierres_caja, gastos_operativos
- **Auditoría**: registro_auditoria
- **Mesas**: zonas_mesa, mesas, reservas, reserva_mesa, comensales
- **Clientes**: clientes, historial_clientes, programas_lealtad, recompensas, recompensas_redimidas
- **Turnos**: turnos, asistencias, propinas, configuracion_propinas
- **Compras**: proveedores, ordenes_compra, items_orden_compra, recepciones_mercancia, cuentas_por_pagar
- **Inventario**: almacenes, movimientos_inventario, mermas, transferencias_inventario, ajustes_inventario
- **Promociones**: promociones, reglas_promocion
- **Pedidos**: pedidos, items_pedido, integraciones_delivery
- **Reportes**: reportes
- **Sistema**: configuracion, migrations_log

Cambios vs. el esquema anterior (documentados en docs/MIGRATION.md):
1. comandas/estaciones_trabajo se consolidan en pedidos (KDS consume pedidos por estado).
2. Rol `AUDITOR_EXTERNO` pasa a llamarse `INVITADO_AUDITORIA`.
3. Nuevas tablas exigidas por la orden: mfa_config, user_mfa, intentos_login,
   migrations_log, almacenes.
4. ventas agrega monto_subtotal, monto_descuento, monto_iva (desglose de impuestos).
5. usuarios agrega tema (preferencia visual); movimientos_inventario agrega almacen_id
   y referencia_tipo/referencia_id.
6. Dashboard/Metrica del esquema anterior se eliminan (los KPIs se calculan en vivo).

## 7. Contratos entre módulos (firmas EXACTAS)

Los servicios se resuelven por el contenedor. Un módulo NUNCA escribe SQL de tablas de
otro módulo: usa su Repository/Service público. Métodos disponibles:

```php
// CatalogoRepository
public function findActivo(string $id): array            // producto + categoria, lanza NotFoundException
public function findVarianteActiva(string $productoId, string $varianteId): array
public function gruposConModificadores(string $productoId): array // grupos con sus modificadores activos
public function precioUnitario(string $productoId, ?string $varianteId, array $modificadorIds): string // precio congelado base+variante+mods (Money string)

// InventarioService (todos los métodos corren DENTRO de la transacción del invocador)
public function registrarSalida(array $items, string $refTipo, string $refId, string $usuarioId, ?string $almacenId = null): void
    // $items = [['producto_id'=>, 'cantidad'=>int, ...]]; lanza ConflictException si stock insuficiente
public function restaurarPorReferencia(string $refTipo, string $refId, string $usuarioId): void // anulacion de venta
public function registrarEntrada(array $items, string $refTipo, string $refId, string $usuarioId, ?string $almacenId = null): void
public function existencias(?string $almacenId = null): array // [['producto_id', 'nombre', 'existencia', 'stock_minimo', 'costo']]

// PromocionesService
public function aplicables(array $items, ?\DateTimeImmutable $ahora = null): array // activas y vigentes
public function calcularDescuento(array $items, array $promocion, ?\DateTimeImmutable $ahora = null): ?array // ['monto' => Money-string, 'etiqueta' => string]
public function etiqueta(array $promocion): string // "2x1 en hamburguesas", "10% en postres"...

// CajaRepository
public function sesionActiva(): ?array    // cierre_caja con fecha_cierre IS NULL

// ClientesService
public function acumularPuntos(string $clienteId, string $montoTotal, ?string $ventaId): void
public function deshacerPuntos(string $ventaId, string $usuarioId): void // anulacion

// PedidosService
public function crearDesdeVenta(array $venta, string $usuarioId): string // pedido canal POS vinculado

// MesasRepository
public function cambiarEstado(string $mesaId, string $estado): void

// PasswordHasher (Security)
public function hash(string $password): string
public function verify(string $password, string $hash): bool
public function needsRehash(string $hash): bool
public function algoritmo(): string   // 'argon2id'|'argon2i'|'bcrypt'

// Validator (Security): Validator::make($datos, $reglas)->fails()/errors()/validated()
// Reglas: required, email, min:n, max:n, numeric, integer, date, in:a,b,c,
//         boolean, money, max_bytes:n, regex:patron
// Sanitización: trim + strip_tags en strings. validated() SOLO incluye campos declarados.

// AuditLogger (Security)
public function log(string $accion, string $entidad, string $entidadId,
                    ?array $estadoAnterior = null, ?array $estadoNuevo = null,
                    array $metadatos = []): void   // sanea claves sensibles según config
```

## 8. Convenciones de base de datos

- Sentencias preparadas SIEMPRE (parámetros nombrados `:nombre`).
- Migraciones SQL portables: tipos VARCHAR(n)/TEXT/INT/BIGINT/BOOLEAN/TIMESTAMP/DECIMAL(p,s);
  sin AUTO_INCREMENT (IDs de app); enums como CHECK; FKs con ON DELETE solo donde el
  esquema lo indica; `DEFAULT CURRENT_TIMESTAMP` para created_at.
- `QueryBuilder::translateDdl()` adapta DECIMAL→VARCHAR solo para SQLite (pruebas).
- Diferencias dialectales en consultas: SOLO vía QueryBuilder
  (`limit()`, `ilike()`, `now()`, `dateInTimezone()`, `advisoryLock()`).
- Folios: `advisoryLock(ENTERO_FIJO_POR_TABLA)` + `MAX(col)+1` dentro de la transacción.
- Transacciones: todo servicio que toca 2+ tablas usa `$db->transactional(fn () => ...)`.

## 9. Frontend

- Temas: `public/assets/css/theme-{light,dark,corporate}.css` definen las mismas
  variables CSS (`--cig-bg`, `--cig-superficie`, `--cig-texto`, `--cig-primario`,
  `--cig-primario-oscuro`, `--cig-acento`, `--cig-exito`, `--cig-error`,
  `--cig-advertencia`, `--cig-borde`, `--cig-texto-suave`, radios y sombras).
  `app.css` tiene TODOS los componentes; los temas solo redefinen variables.
- El layout inyecta `<link>` del tema activo: preferencia del usuario (usuarios.tema)
  o `config app.tema`. El selector de tema conmuta la hoja en vivo (JS + localStorage)
  y persiste con PUT /api/configuracion/tema... (NO: usa POST /perfil/tema).
- Accesibilidad WCAG 2.1 AA: HTML semántico, labels con for/id, focus visible,
  contraste >= 4.5:1, navegación por teclado completa, aria-* donde aplique.
- JS: un archivo global `assets/js/app.js` (fetch con X-CSRF-Token, toasts, modales,
  tablas dinámicas, tema) y por página si hace falta (`pos.js`, `reportes.js`).
- Iconos: SVG inline (trazos de lucide, sin librería).

## 10. Pruebas

- PHPUnit (`phpunit.phar` en el entorno de empaquetado; `composer test` en producción).
- Estructura espejo: `tests/Unit/Modules/Catalogo/...` para `app/Modules/Catalogo`.
- Sin conexión a MySQL/PostgreSQL en CI: las pruebas de repositorios usan SQLite en
  memoria (`DatabaseSQLite`) y las de dialecto verifican generación de SQL por string.
- Cobertura objetivo >= 90% (requiere Xdebug/PCOV; ver informe de ejecución).
- BINARIO PHP del entorno: `/home/z/.local/php/php` (agregar a PATH) y PHPUnit:
  `php /home/z/.local/php/phpunit.phar`.

## 11. Protocolo de tarea

Todo cambio registra una fila en `docs/TASK-REGISTRY.md`
(ID `TASK-YYYYMMDD-XXX`, fecha, módulo, alcance, archivos, estado) y su documentación
en `docs/modules/<modulo>.md`. PROHIBIDO documentar algo que el código no hace.

## 12. Contratos JSON adicionales (vinculantes)

### GET /api/dashboard/kpis
```json
{"data": {
  "ventas_hoy": {"monto": "1234.50", "conteo": 17, "moneda": "MXN"},
  "ticket_promedio": "72.62",
  "pedidos_activos": 4,
  "reservas_hoy": 6,
  "productos_bajo_stock": 3,
  "clientes_total": 120,
  "caja_abierta": true,
  "ventas_semana": [{"dia": "2026-12-24", "monto": "900.10"}, {"dia": "2026-12-25", "monto": "1310.00"}]
}}
```
Agrupación de "hoy" y "semana" por zona horaria del sistema (QueryBuilder::dateInTimezone).

### GET /api/pos/catalogo
```json
{"data": {
  "categorias": [{"id": "...", "nombre": "Bebidas"}],
  "productos": [{
    "id": "...", "nombre": "Hamburguesa", "categoria_id": "...",
    "precio_base": "95.00", "tiene_variantes": true, "stock_general": 40,
    "variantes": [{"id": "...", "nombre": "Doble", "ajuste_precio": "25.00", "stock_especifico": 12}],
    "grupos": [{"id": "...", "nombre": "Extras", "es_obligatorio": true, "max_seleccion": 2,
      "modificadores": [{"id": "...", "nombre": "Tocino", "precio_adicional": "15.00"}]}]
  }],
  "promociones": [{"id": "...", "nombre": "...", "etiqueta": "2x1 en hamburguesas", "tipo": "NXD"}],
  "moneda": "MXN", "iva": {"tasa": "16.00", "incluido_en_precio": true},
  "caja_abierta": true, "tipo_cambio_dia": "17.2500"
}}
```

### Perfil propio (tema y MFA)
```
POST /perfil/tema        {tema: 'theme-dark'}   -> {"data": {"tema": "theme-dark"}}
GET  /perfil/mfa/setup                          -> {"data": {"secreto": "BASE32...", "uri": "otpauth://..."}}
POST /perfil/mfa/activar  {codigo_totp}         -> 200 (requiere codigo valido del secreto pendiente)
POST /perfil/mfa/desactivar {codigo_totp, password} -> 200 (verifica TOTP activo + password)
```

### POST /api/ventas (cuerpo de entrada)
```json
{"cliente_id": null, "mesa_id": null, "moneda": "MXN", "propina": "0.00",
 "promocion_id": null, "descuento": null,
 "items": [{"producto_id": "...", "variante_id": null, "cantidad": 2,
            "modificador_ids": ["..."], "notas": "sin cebolla"}],
 "pagos": [{"metodo": "EFECTIVO", "moneda": "MXN", "monto": "200.00",
            "monto_recibido": "250.00", "codigo_autorizacion": null, "folio_operacion": null}]}
```
Respuesta 201: `{"data": {"venta_id": "...", "numero_venta": 5, "monto_subtotal": "...", "monto_descuento": "0.00", "monto_iva": "...", "monto_total": "...", "cambio": "50.00", "puntos_ganados": 19, "pedido_id": "..."}}`

### Middleware en routes.php
```php
$router->get('/api/ventas', [VentasController::class, 'index'], ['auth', 'roles:ADMIN,GERENTE,CAJERO,INVITADO_AUDITORIA']);
$router->post('/api/ventas', [VentasController::class, 'store'], ['auth', 'roles:ADMIN,GERENTE,CAJERO', 'csrf']);
```
`auth` = Cig\Middleware\AuthMiddleware; `roles:X,Y` = RolesMiddleware parametrizado;
`csrf` = CsrfMiddleware (valida _token o cabecera X-CSRF-Token en POST/PUT/DELETE).
ReadOnlyMiddleware se registra GLOBAL en public/index.php: rechaza toda escritura
de INVITADO_AUDITORIA antes de llegar al controlador.
