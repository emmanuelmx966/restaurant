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

# Núcleo (app/Core)

Núcleo del sistema en PHP 8.1+ nativo, sin frameworks. Provee el motor monetario, el
enrutado con middlewares, el contenedor de dependencias, la configuración, el DBAL
agnóstico (MySQL 8.0+/PostgreSQL 14+/SQLite para pruebas) y el motor de vistas.
Fuente: `app/Core/*` y `app/Core/Database/*`.

## Propósito

- Garantizar aritmética monetaria exacta (BCMath) en todo el sistema.
- Despachar HTTP con un pipeline de middlewares parametrizable por ruta.
- Resolver servicios por contenedor de dependencias (bindings por módulo).
- Centralizar toda constante de negocio en `config/*.php` o la tabla `configuracion`.
- Abstraer el motor de base de datos: los módulos solo ven `DatabaseInterface`.

## Componentes

### Money (`app/Core/Money.php`)

Valor monetario inmutable. Regla de oro del proyecto: PROHIBIDO usar los operadores
`+ - * /` nativos para montos; toda operación pasa por esta clase con BCMath.

- Escala interna SIEMPRE de 2 decimales (string normalizado, ej. `'0.60'`, `'-12.05'`).
- `fromString` acepta decimales de hasta 4 posiciones y lanza `InvalidArgumentException`
  con cualquier otro formato (comas, letras, más de 4 decimales).
- Redondeo HALF_UP (medio hacia arriba; en negativos, medio lejos de cero) implementado
  sobre `bcadd`/`bcsub`/`bcmath` porque BCMath trunca al escalar.
- Operaciones: `add`, `subtract`, `multiply(factor hasta 6 decimales)`,
  `divide(divisor distinto de cero)`, `percentage(p) = multiply(p/100)`,
  `absolute`, comparadores (`equals`, `isZero`, `isNegative`, `isPositive`,
  `isGreaterThanOrEqual`, `isLessThan`), `compare`, `max`.
- Conversiones: `fromCents(int)`, `toCents(): int`.
- Presentación: `format('MXN')` produce `"$1,234.50"`; con `'USD'` usa prefijo `US$`.

### Router y middlewares (`app/Core/Router.php`, `app/Middleware/*`)

- Rutas dinámicas con parámetros `{nombre}` (regex `([^/]+)`, decodificados con
  `rawurldecode`); handler `[ClaseController, 'metodo']` resuelto vía Container o
  cualquier callable. El controlador recibe `(Request $request, array $params)`.
- `Router::use(ClaseMiddleware)` registra middleware global (pipeline: global + ruta,
  deduplicado). NOTA de estado actual: `public/index.php` no registra ningún middleware
  global; `ReadOnlyMiddleware` y `AuditMiddleware` existen y están cableados en el
  contenedor, pero ninguna ruta los incluye de forma global hoy.
- Despacho: 404 `NotFoundException` si ninguna ruta coincide; 405 `HttpException` con
  `detalles.allow` si la ruta existe con otro método.
- Especificación de middleware por ruta: nombre de clase (`AuthMiddleware`,
  `CsrfMiddleware`, `ReadOnlyMiddleware`, `AuditMiddleware`) o cadena
  `roles:ADMIN,GERENTE` que el Router convierte en `RolesMiddleware($roles)`.
- Middlewares disponibles (ver `docs/modules/seguridad.md` para su política):
  `AuthMiddleware` (exige sesión; 401 JSON o redirect a `/login`),
  `RolesMiddleware` (rol dentro de la lista; INVITADO_AUDITORIA solo si se declara),
  `CsrfMiddleware` (POST/PUT/DELETE exigen `_token` del formulario o cabecera
  `X-CSRF-Token`; rechazo 419), `ReadOnlyMiddleware` (rechaza escritura de
  INVITADO_AUDITORIA con 403), `AuditMiddleware` (registra `ACCESO_ESCRITURA` en
  `registro_auditoria` para POST/PUT/DELETE/PATCH bajo `/api/*`).

### Container (`app/Core/Container.php`)

Contenedor de inyección mínimo. Cada módulo registra sus fábricas en
`app/Modules/<Modulo>/bindings.php` (array `Clase => Closure(Container): object`).
`make()` resuelve: instancia compartida -> binding -> `new $id()` si la clase existe.
El bootstrap de `public/index.php` registra primero `app/bindings.php` (núcleo) y luego
todos los `app/Modules/*/bindings.php` por orden alfabético de directorio.

### Config, ConfigWriter y Env (`app/Core/{Config,ConfigWriter,Env}.php`)

- `Config` carga todos los `.php` de `config/` (nombre de archivo = primer segmento).
  Acceso con notación de punto (`app.timezone`, `security.password.min_length`),
  `get`/`set`/`has`/`all`/`section`. `set` solo modifica en memoria.
- `ConfigWriter::write(nombre, datos)` reescribe un archivo de configuración y
  `merge(nombre, overrides)` lo fusiona conservando el resto de claves; ambos mantienen
  el encabezado legal del archivo. Los usa el instalador (URL/zona horaria/moneda,
  `installed=true`) y el módulo Configuración.
- `Env::load('.env')` parsea `CLAVE=valor` (con o sin comillas, comentarios `#`);
  `Env::get` da prioridad a la variable real de entorno (`getenv`) sobre el archivo.

### Request y Response (`app/Core/{Request,Response}.php`)

- `Request::fromGlobals()` expone `method`, `path`, `query`, `queryParam`, `body`
  (JSON o form-urlencoded), `input`, `has`, `header`, `headers`, `ip`, `userAgent`,
  `cookies`, `session` y `expectsJson()` (ruta que empieza con `/api/` o cabecera
  `Accept: application/json`).
- `Response` con fábricas `html`, `json`, `text`, `redirect` (302), `noContent` (204) y
  `download(contenido, nombre, mime, sha256?)` que emite la cabecera
  `X-Integrity-SHA256` cuando se entrega el hash.

### View y helpers (`app/Core/View/View.php`, `app/Core/helpers.php`)

- Motor de plantillas PHP nativo: `render('pages/x.php', $datos, 'layouts/base.php')`
  y `partial()`; escapa con `e()` (htmlspecialchars). Plantillas en `views/`
  (`layouts/`, `components/`, `pages/`).
- Helpers globales: `e()` (escape anti-XSS), `base_url()`, `asset_url()` (con
  cache-busting por versión de `composer.json`), `csrf_token()`/`csrf_field()`,
  `flash()` (lectura/escritura de mensajes flash de sesión), `money_format_es()`,
  `format_datetime_es()`, `format_date_es()`, `now_utc()` (UTC como
  `YYYY-MM-DD HH:MM:SS`), `new_id()` (24 caracteres hexadecimales aleatorios).

### Excepciones (`app/Core/Exceptions.php`)

Jerarquía `CigException` -> `HttpException` con mapa de estado HTTP:
`UnauthorizedException` (401), `ForbiddenException` (403), `NotFoundException` (404),
`ConflictException` (409), `ValidationException` (422, transporta
`errors(): array<string, list<string>>` en `detalles.errors`),
`RateLimitException` (429), `ServerException` (500).

## DBAL (`app/Core/Database/*`)

- `DatabaseInterface`: `connect`, `isConnected`, `query`, `queryOne`, `scalar`,
  `execute`, `lastInsertId`, `beginTransaction`, `commit`, `rollBack`, `inTransaction`,
  `transactional(Closure)`, `driver`, `quoteIdentifier`, `disconnect`.
- `AbstractPdoDatabase` implementa todo sobre PDO con sentencias preparadas de
  parámetros nombrados (`:nombre`). `transactional()` reutiliza la transacción activa
  si ya hay una (anidamiento lógico) o abre/confirma/revierte una nueva.
- Drivers: `DatabaseMySQL`, `DatabasePostgreSQL` (producción) y `DatabaseSQLite`
  (solo pruebas). `ConnectionFactory::create(Config, driverOverride?)` resuelve por
  `database.driver`; la conexión es LAZY (no abre socket hasta el primer uso).
- `QueryBuilder` genera SQL portable y esconde los dialectos:
  - `limitClause(limit, offset)`: `LIMIT n [OFFSET m]` en los tres motores; OFFSET sin
    LIMIT lanza `InvalidArgumentException`.
  - `ilike(column, parametro)`: `ILIKE` nativo en PostgreSQL; `UPPER(...) LIKE
    UPPER(...)` en MySQL/SQLite.
  - `now()`: `CURRENT_TIMESTAMP` en los tres.
  - `dateInTimezone(columna, tz)`: `DATE(CONVERT_TZ(col, '+00:00', tz))` en MySQL
    (requiere tablas de zona horaria cargadas), doble `AT TIME ZONE` en PostgreSQL y
    offset calculado en PHP en SQLite (sin DST histórico; suficiente para pruebas).
    La zona se valida con lista blanca de caracteres (guardia de inyección).
  - `advisoryLock(key)` / `advisoryUnlock(key)`: candados asesores para folios.
    MySQL: `GET_LOCK('cig_{key}', 5)` verificado; PostgreSQL:
    `pg_advisory_xact_lock` (EXIGE transacción activa, se libera sola al commit);
    SQLite: no-op.
  - `translateDdl(ddl)`: SOLO SQLite convierte `DECIMAL(p,s)` a `VARCHAR(p+s+3)` para
    conservar la precisión textual de los montos.
- `BaseRepository`: CRUD genérico sobre una tabla (`find`, `findOrFail`, `findBy`,
  `findOneBy`, `all`, `insert`, `update`, `updateWhere`, `delete`, `count`, `exists`,
  `paginate` con el contrato `{rows, total, pagina, por_pagina}`) y
  `nextFolio(columna, lockKey)`: `advisoryLock(lockKey)` + `MAX(col)+1` + liberación,
  para folios únicos (`numero_venta`, `numero_orden`, `numero_pedido`,
  `numero_reserva`).

## Arranque

`public/index.php` (front controller único): carga `bootstrap/autoload.php` (PSR-4
`Cig\` -> `app/`, `Cig\Tests\` -> `tests/`; usa `vendor/autoload.php` si existe),
carga `.env`, construye `Config`, fija `date_default_timezone_set` desde
`app.timezone`, silencia `display_errors` salvo `APP_DEBUG`, redirige a `/install/`
mientras `app.installed` sea falso, registra bindings y rutas de todos los módulos y
despacha. Los errores HTTP producen JSON (`{"error", "status", "detalles?"}`) para
rutas `/api` o una página HTML con el estilo del sistema para páginas.
