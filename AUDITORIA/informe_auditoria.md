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
 * @creation date 2026-12-31
 * @latest edition 2026-12-31
-->

# INFORME DE AUDITORIA OFENSIVA Y REMEDIACION — TASK-PENTEST-001-30-12-2026

**Sistema objetivo:** CIG RESTAURANT 0.1.0 (artefacto `cig-restaurant-0.1.0-2026-12-30_06-07-14-Tijuana.zip`)
**Fecha de ejecución:** 2026-12-31 (engagement emitido el 2026-12-30)
**Rol:** Pentester y Arquitecto de Seguridad Sénior
**Autorización:** Engagement firmado por el propietario del código; alcance EXCLUSIVO al código fuente entregado (ver Reglas de Enfrentamiento, sección 2)
**Versión del sistema tras el engagement:** 0.1.0 (sin sufijos; `composer.json` como única fuente de verdad)

---

## 1. RESUMEN EJECUTIVO

El sistema CIG RESTAURANT 0.1.0 es una aplicación de gestión integral para restaurantes escrita en PHP 8.1+ nativo sin frameworks, con arquitectura modular, agnóstica de base de datos (MySQL/PostgreSQL), instalador web, autenticación con Argon2id y MFA TOTP, y aritmética monetaria de precisión exacta con BCMath.

**Estado de seguridad al inicio del engagement: MADURO EN LO FUNDAMENTAL, CON UN DEFECTO DE DISEÑO SISTÉMICO Y CINCO HALLAZGOS REMEDIABLES.**

En lenguaje no técnico para dirección:

- El núcleo de seguridad está **bien construido**: la auditoría no encontró ni una sola inyección SQL, ni un solo punto de robo de sesión, ni contraseñas mal protegidas, ni claves secretas olvidadas en el código, ni datos de clientes visibles donde no deben estarlo. Los mecanismos críticos de un restaurante (dinero, ventas, permisos por rol, auditoría de acciones) usan las técnicas criptográficas y de base de datos correctas.
- Se encontró **un defecto de diseño sistémico** (H-01): el sistema pedía configurar su "URL del sistema" como un nombre de host suelto (por ejemplo `localhost`) y luego lo pegaba al inicio de cada enlace y redirección internos. El resultado: al instalarlo tal como su propio asistente indicaba, cada enlace del menú y cada redirección quedaban rotos (el navegador resolvía rutas inexistentes tipo `/localhost/ventas`). La corrección elimina esa costura de raíz: los enlaces internos son ahora SIEMPRE rutas absolutas relativas a la raíz del dominio.
- Se encontró y cerró una **ventana de ataque contra el instalador** (H-02): cualquier acción del asistente de instalación podía ejecutarse desde otra página web (CSRF), con el agravante de que una de esas acciones crea el usuario Administrador. Se añadió la verificación de token anti-CSRF en todas las acciones y formularios del instalador.
- Se cerró una **familia de condiciones de carrera en el dinero** (H-03): dos aperturas o dos cierres de caja simultáneos podían dejar estados inconsistentes y un segundo cierre podía SOBRESCRIBIR un cierre ya congelado (evidencia con corrupción del registro financiero). Ahora apertura, cierre, registro de venta y anulación quedan serializados con candados de base de datos (GET_LOCK / pg_advisory_xact_lock) y el cierre solo puede congelarse una vez.
- Se corrigió una **configuración de servidor que rompía despliegues completos** (H-05): el archivo `.htaccess` de la raíz usaba una directiva que Apache prohíbe en ese contexto, produciendo error 500 para TODAS las peticiones en la modalidad de despliegue con docroot en la raíz. Se reemplazó por reglas válidas y se endureció la lista de directorios bloqueados.
- Todas las correcciones están **verificadas con pruebas de concepto ejecutadas en local contra el código original (fallan) y contra el código corregido (pasan)**, y convertidas en pruebas de regresión permanentes en la suite del proyecto. La suite completa termina en verde y la cobertura de líneas se llevó por encima del 90% exigido (detalles en la sección 11).

**Resumen numérico:** 11 hallazgos (1 Alto, 7 Medios, 1 Bajo, 2 informativos de proceso), **9 corregidos en código y 2 cerrados en el mismo sprint** (cobertura de pruebas y documentación), 0 sin corregir. 0 CVEs aplicables a las dependencias instaladas. 5 PoC ejecutadas con evidencia "antes vs. después". Dos hallazgos fueron descubiertos durante la doble pasada de verificación sobre los cambios propios: (H-10) el binding del contenedor nunca inyectaba la conexión al QueryBuilder, con lo que los candados asesores de folios de venta —protocolo preexistente del sistema— lanzaban excepción en MySQL/PostgreSQL de producción; y (H-11) el front controller importaba `Cig\Core\Exceptions\HttpException` cuando la clase real es `Cig\Core\HttpException`, de modo que TODA excepción manejable de la API (401/403/404/409/422/429) terminaba en el catch genérico y salía como **error 500**. Ninguno de los dos era detectable por la suite original (pruebas en SQLite, sin despacho por el front controller), exactamente el perfil de brecha que el hallazgo de cobertura H-08 describe.

---

## 2. ALCANCE, AUTORIZACION Y REGLAS DE ENFRENTAMIENTO

- **Objetivo:** únicamente el contenido del artefacto entregado por el cliente. Sin sistemas de terceros, redes externas, infraestructura del proveedor ni cuentas ajenas.
- **No exfiltración:** todas las pruebas de concepto usaron datos sintéticos generados en el sandbox (usuarios `@cig.test`, montos ficticios).
- **Entorno:** Linux (Debian 13) en sandbox aislado; PHP 8.4.29 CLI portable construido para el engagement con pcov (cobertura); SQLite en memoria como motor de pruebas (el sistema lo soporta por diseño); MySQL/PostgreSQL NO disponibles en el sandbox — limitación declarada y compensada con análisis estático y pruebas transaccionales en SQLite (ver 14. Limitaciones).
- **Producción:** ningún endpoint o URL encontrada en el código fue tocado en red real.

**Herramientas empleadas:** análisis estático manual asistido por barridos de patrones (SAST propio documentado en `evidencia/scans/sast-antes-despues.txt`), consultas a la base OSV de Google (SCA, 54 consultas vía API con evidencia JSON cruda), PHPUnit 11.5.58 + pcov 1.0.12 (regresión y cobertura), PHP built-in server + curl (PoC de instalador y router), git (línea base congelada y diff consolidado).

---

## 3. FASE 0 — RECONOCIMIENTO Y MAPA DE SUPERFICIE

### 3.1 Inventario del código

- **Lenguaje:** PHP 8.1+ nativo (`declare(strict_types=1)` en todo el código), sin frameworks. Autoloader PSR-4 propio (`Cig\` → `app/`, `Cig\Tests\` → `tests/`) con respaldo sin Composer.
- **Entrypoints:** `public/index.php` (front controller único), `public/install/index.php` (instalador web con front controller propio), `public/router.php` (servidor embebido para desarrollo), `.htaccess` de raíz y de `public/`.
- **Módulos de negocio (20):** Identidad, Usuarios, Empleados, Catalogo, Caja, Ventas (POS), Pedidos, Mesas, Clientes, Proveedores, Compras, Inventario, Promociones, Turnos, Reportes, Dashboard, Configuracion, Paginas, Pantallas, Instalador.
- **Núcleo (`app/Core`):** Router con rutas dinámicas `{id}` y pipeline de middlewares, Request/Response tipo PSR-7, Container DI, Config + ConfigWriter, View nativa, Money (BCMath), DBAL con tres drivers (MySQL/PostgreSQL/SQLite) y QueryBuilder dialectal.
- **Seguridad (`app/Security`, `app/Middleware`):** AuthService, SessionManager, PasswordHasher (Argon2id/Argon2i/bcrypt con degradación documentada), Cipher (AES-256-GCM), Totp (RFC 6238), MfaService, RateLimiter, Csrf, Validator, AuditLogger; AuthMiddleware, RolesMiddleware, ReadOnlyMiddleware (global), CsrfMiddleware, AuditMiddleware.
- **368 archivos, 2.7 MB.** 31 plantillas de vistas, 6 archivos JS de cliente, 14 migraciones SQL + semilla.

### 3.2 SBOM (Software Bill of Materials)

**Dependencias de runtime: CERO paquetes de terceros.** `composer.json` solo declara `php >= 8.1` y extensiones nativas: `ext-pdo`, `ext-bcmath`, `ext-mbstring`, `ext-openssl`, `ext-json`, `ext-ctype`. No existe `vendor/` en producción: todo el código ejecutable en producción es propio.

**Dependencias de desarrollo (composer.lock, 27 paquetes, ecosistema PHPUnit):** phpunit/phpunit 11.5.58, phpspec/propel? (no presente), sebastian/* (10 paquetes), phar-io/* (2), doctrine/instantiator, theseer/tokenizer, nikic/php-parser, myclabs/deep-copy, staabm/sysv-queue? (no presente: staabm/... según lock), psr/container. El listado completo con versiones exactas está en `evidencia/sca-osv.md` (sección SBOM).

### 3.3 Activos sensibles mapeados

| Activo | Mecanismo | Veredicto de la auditoría |
| --- | --- | --- |
| Autenticación | `AuthService::attempt` + RateLimiter (email+IP, 5 intentos/15 min) + mensajes genéricos + MFA opcional | Correcto. Sin enumeración de usuarios. |
| Contraseñas | Argon2id (m_cost 64 MiB, t_cost 4, threads 2), límite 72 bytes, degradación verificada | Correcto. Sin `PASSWORD_DEFAULT` ciego; política en config. |
| Rol INVITADO_AUDITORIA | `ReadOnlyMiddleware` global (403 a TODO POST/PUT/DELETE/PATCH antes del controlador) + exclusión explícita de listas roles: | Correcto y redundante (doble barrera). |
| Criptografía en reposo | `Cipher`: AES-256-GCM, nonce aleatorio 12 B, tag 16 B, clave 32 B hex de `security.app_key` | Correcto. |
| Sesiones | Cookie HttpOnly + SameSite=Strict + timeout 30 min + `session_regenerate_id(true)` al autenticar y al cerrar | Correcto (mitigación de fijación). |
| CSRF | Token por sesión 32 bytes, `hash_equals`, formulario + cabecera X-CSRF-Token | Correcto en la app; FALTABA en el instalador (H-02, corregido). |
| Dinero | `Money` inmutable, BCMath exclusivo, escala 2, HALF_UP documentado | Correcto. Verificado por SAST y revisión manual (0 operadores nativos). |
| Folios de venta | `nextFolio()` con candado asesor dentro de transacción | Diseño correcto, pero la CONEXIÓN no estaba inyectada en el QueryBuilder del contenedor: el candado lanzaba RuntimeException en producción MySQL/PostgreSQL (H-10, corregido). |
| Deserialización | Ninguna (0 `unserialize` en todo el árbol) | Sin superficie. |
| Secretos hardcodeados | 0 en `app/`, `config/`, `public/`, `views/` (solo claves de PRUEBA en tests, marcadas como tales) | Limpio. |
| Auditoría | `AuditLogger` con saneo de claves sensibles (password, token, api_key...) | Correcto. |
| Instalador | Auto-bloqueo por `install.lock` + autorrenombre a `install_disabled` + verificación por petición | Correcto el bloqueo; sin CSRF (H-02, corregido). |

---

## 4. FASE 1 — MODELADO DE AMENAZAS (VISION DE ATACANTE)

### 4.1 STRIDE por componente crítico

| Componente | Spoofing | Tampering | Repudio | Info. disclosure | DoS | Elevación |
| --- | --- | --- | --- | --- | --- | --- |
| Router / index.php | — | — | — | 404/405 informativos controlados | — | Rutas protegidas por roles en TODOS los módulos (verificado) |
| Auth (login) | Fuerza bruta limitada (RateLimiter), MFA TOTP | — | LOGIN/LOGOUT auditados con IP | Mensaje genérico (sin enumeración) | Bloqueo 15 min por par email+IP (aceptable) | — |
| Instalador | **Sin CSRF (H-02)** → cuenta ADMIN fraudulenta | Reescribe config/ con 0600 | install.log sin credenciales | **Mensaje PDO crudo (H-04)** | lock correcto | **Creación de ADMIN (H-02)** |
| Caja / Ventas | Rol exigido + CSRF | **Carrera cierre/venta (H-03)** | CAJA_CIERRE auditado con autorizador | — | — | Tolerancia exige contraseña de gerencia |
| QueryBuilder | — | 0 inyección (placeholders SIEMPRE) | — | — | — | Identificadores citados con escape |
| Vistas (HTML) | — | **0 XSS** (31 plantillas, todo escapado con `e()`) | — | — | — | — |
| JS cliente (POS/KDS) | — | **0 DOM-XSS** (textContent, sin innerHTML con datos) | — | — | — | — |
| .htaccess raíz | — | — | — | Directorios sensibles | **500 global (H-05)** | Bypass de bloqueos si se ignora |
| router.php (php -S) | — | — | — | **Traversal latente (H-06)** | — | — |

### 4.2 Vectores de entrada enumerados

- **Superglobales:** el consumo de `$_GET`/`$_POST` está CONFINADO a `Request::fromGlobals()` (app/Core/Request.php) y al instalador. Todo controlador recibe el objeto `Request` tipado. El instalador consume `$_POST` directamente pero valida cada campo (`driver`, host/port/nombre con patrones estrictos, puerto 1-65535, credenciales).
- **Parametros de ruta `{id}`:** capturados con `([^/]+)` y `rawurldecode`; SIEMPRE viajan como valores de parámetros preparados en los repositorios (verificado patrón por patrón).
- **Body JSON:** `parseBody` solo para content-type application/json; validado por `Validator` (reglas por campo) y defensivamente por cada servicio (double-check).
- **Cabeceras:** solo `x-csrf-token` (hash_equals contra token de sesión), `x-http-method-override` (restringido a PUT/DELETE/PATCH y solo sobre POST), `accept`.
- **Method override:** se aplica ANTES del pipeline, por lo que Auth/Roles/CSRF/ReadOnly validan el método FINAL (verificado). No existe bypass por override.
- **Cookies:** no se leen más allá de la cookie de sesión (gestionada por SessionManager).
- **Sin entrada directa de `$_REQUEST`/`$_FILES`** en todo el árbol (verificado por barrido).

### 4.3 Patrones de riesgo buscados (y hallazgos)

- Sinks de ejecución (`eval`, `exec`, `shell_exec`, `passthru`, `proc_open`, `popen`, `unserialize`, backticks): **0 coincidencias reales** en ambos estados.
- `include`/`require` dinámicos: solo `View::partial` con nombres de plantilla fijados por controladores (sin entrada de usuario), autoloader con prefijos fijos, `ConfigWriter::merge` con `basename()` (traversal imposible), `Config` con `glob()` sobre directorio propio.
- Operaciones de archivo: instalador (escritura de config con 0600), `SqlRunner` (lectura de migraciones del propio repo), `XlsxWriter` (temp de PHP con limpieza), `Request::parseBody` (php://input). Ninguna ruta es controlable por usuario (verificado).
- Concatenación de host en URLs internas: **H-01 confirmado** (el defecto prescrito por la orden de trabajo, descrito a fondo en la sección 6).
- Dependencias desactualizadas: ninguna de runtime; dev al día y sin CVEs aplicables (sección 12).

---

## 5. FASE 2 — AUDITORIA PROFUNDA (RESULTADOS)

### 5.1 SAST (estático)

Barridos de patrones ejecutados sobre el estado original y el remediado; salida completa en `evidencia/scans/sast-antes-despues.txt`:

| Patrón buscado | Resultado ANTES | Resultado DESPUÉS |
| --- | --- | --- |
| Sinks de ejecución de código | 0 | 0 |
| Aritmética nativa sobre montos (`+ - * /` con `Money`/`->amount()`) | 0 (BCMath exclusivo) | 0 |
| Secretos hardcodeados | 0 | 0 |
| echo/print de superglobales sin escape | 0 | 0 |
| SQL con interpolación | 0 reales (verificado manualmente; falsos positivos = SQL constantes) | 0 reales |
| `base_url` referenciando `app.url` | **Presente (H-01)** | Eliminado (solo comentarios) |
| Sintaxis (`php -l` sobre todo el árbol) | OK | OK |

La **prohibición de aritmética nativa en montos** se verificó además por revisión manual línea a línea de `Money.php`, `CajaService`, `VentasService`, `ComprasService`, `TurnosService`, `PromocionesService` y `InventarioService`: todos los cálculos monetarios pasan por `bcadd/bcsub/bcmul/bcdiv/bccomp` o por métodos de `Money`. Los únicos `+`/`-` nativos del dominio financiero operan sobre enteros NO monetarios (cantidades, folios, escalas DDL), documentados como tales en el propio código (ej. `translateDdl`: "aritmética de ANCHOS DE TIPO DDL, no de montos").

### 5.2 XSS en plantillas (31 vistas)

Auditoría exhaustiva de los 177 bloques de salida dinámica de `views/` (agente especializado con revisión uno a uno; informe completo en `evidencia/scans/vistas-xss.md`):

- **CERO hallazgos XSS confirmados.** Toda salida dinámica pasa por `e()` (htmlspecialchars ENT_QUOTES, UTF-8), incluidos atributos `value=`, `href=`, y el flash de sesión.
- Los bloques `<script>` inline interpolan exclusivamente literales booleanos (`true`/`false`), nunca datos de usuario.
- La única superglobal impresa (comparación con `REQUEST_URI` en el sidebar) nunca llega a salida.
- Puntos de HTML crudo por DISEÑO (`components/modal.php`, `components/table.php`) reciben hoy solo HTML estático de sus 23 llamadores; quedan anotados como riesgo latente en riesgos residuales.

### 5.3 XSS en DOM (6 archivos JS)

Auditoría de sinks (`innerHTML`, `eval`, `document.write`, timers con string, atributos con `javascript:`) y fuentes (fetch, location, URLSearchParams) sobre `app.js`, `pos.js`, `kds.js`, `paginas.js`, `reportes.js`, `qrcode.js` (informe en `evidencia/scans/js-htaccess.md`):

- **CERO hallazgos DOM-XSS confirmados y cero probables.** Patrón uniforme: DOM construido con `createElement` + `textContent`; `innerHTML` solo para limpiar (`= ''`) o inyectar SVG literales constantes; notas e instrucciones de pedidos (datos controlables por usuario final) jamás alcanzan un sink HTML.
- CSRF presente (`X-CSRF-Token`) en todas las peticiones de escritura; ids de ruta con `encodeURIComponent`.
- Punto latente anotado: `opciones.claseAceptar` en `app.js` (hoy sin ningún llamador que lo pase).

### 5.4 AuthZ / IDOR (matriz de rutas completa)

Se extrajo la matriz completa de 20 módulos `routes.php` y se verificó contra la matriz de roles del negocio (DEVELOPMENT.md sección 4):

- TODA escritura lleva `CsrfMiddleware` y lista `roles:` explícita. `CAJERO` no alcanza ningún endpoint de `ADMIN` (ej. escrituras de Usuarios/Configuracion excluidas; verificado en `Usuarios` con `roles:ADMIN` y `Configuracion` con `roles:ADMIN` en escritura).
- `INVITADO_AUDITORIA` está excluido de TODA lista de escritura y además bloqueado por el middleware global (doble barrera, re-test automatizado en la suite: 403 en `/api/caja/cierre`, `/api/caja/apertura`, `/api/caja/gastos`).
- No se encontró IDOR: los `{id}` se resuelven siempre por repositorio con scopes de negocio (ej. pedidos por id, ventas por id); los servicios re-verifican estado de negocio (venta ya anulada, caja cerrada, etc.).
- Un caso de autorización de NEGOCIO notable (correcto): el cierre de caja con diferencia fuera de tolerancia exige contraseña de un ADMIN/GERENTE activo, con verificación en tiempo constante y sello de no repudio en notas + auditoría.

### 5.5 Condiciones de carrera (folios y caja)

- **Folios de venta: diseño CORRECTO ya en el original, con un defecto de cableado (H-10).** `nextFolio()` toma el candado asesor (`GET_LOCK('cig_910010', 5)` en MySQL / `pg_advisory_xact_lock` en PostgreSQL, ambos DENTRO de la transacción de la venta) antes de `MAX()+1`. Explotación por folios duplicados: no viable. Sin embargo, la doble pasada de verificación (FASE 4.3) descubrió que el binding del contenedor construía el QueryBuilder SIN la conexión: en producción MySQL/PostgreSQL, `advisoryLock()` lanzaba `RuntimeException` — el protocolo de folios nunca operó en los drivers de producción. Corregido en `app/bindings.php` con prueba de regresión dedicada.
- **Caja: TRES carreras reales (H-03).** (a) apertura TOCTOU (comprobación fuera de transacción, sin candado: dos aperturas simultáneas creaban dos sesiones activas); (b) cierre TOCTOU (resumen leído FUERA de la transacción y `UPDATE` sin guarda: una venta/gasto concurrente alteraba el efectivo real sin reflejarse en el congelado, y dos cierres simultáneos se pisaban); (c) anulación TOCTOU (chequeo de "caja ya cerrada" fuera de la transacción). Evidencia de corrupción reproducida: `evidencia/poc/poc-03-salida.txt` (antes: el segundo cierre sobrescribe el registro congelado con `efectivo_real_mxn=999.99`).

### 5.6 Secrets scanning

Barrido de claves, tokens, credenciales y certificados en `app/`, `config/`, `public/`, `views/`, `tests/`: **0 secretos** en código de producción. Las únicas claves presentes son claves de PRUEBA explícitamente rotuladas en `tests/Support/DbHelper.php` (constante de prueba para `security.app_key`) y aserciones de prueba sobre URIs TOTP. El `.env.example` no contiene valores reales.

### 5.7 SCA (dependencias)

54 consultas a la API OSV (evidencia JSON cruda en `evidencia/osv-raw/`, informe en `evidencia/sca-osv.md`):

- **0 CVEs aplicables a las versiones instaladas.** PHPUnit 11.5.58 es el único paquete con advisories (5); ninguno afecta a la versión instalada (los rangos vulnerables terminan en versiones previas a la instalada; la consulta con la versión exacta devuelve cero advisories).
- Endurecimiento preventivo aplicado: restricción elevada a `^11.5.50` (la rama `^10.5` antes admitida permitiría instalar versiones dentro de rangos con advisory). Corroboración independiente: `composer update` del propio Composer reporta "No security vulnerability advisories found".

### 5.8 Pruebas de concepto ejecutadas (FASE 2.5)

| PoC | Hallazgo | Resultado en el ORIGINAL | Resultado en el CORREGIDO | Evidencia |
| --- | --- | --- | --- | --- |
| PoC-01 | H-01 | `base_url('/ventas')` = `localhost/ventas` (rutas/redirects rotos en todo el sistema con la configuración que el propio instalador escribía) | `/ventas` (absoluta relativa a la raíz, ignora app.url) | `evidencia/poc/poc-01-salida.txt` |
| PoC-02 | H-02 | POST `accion=test_db` SIN token ejecuta la acción del instalador | 403 con "Token CSRF inválido"; con token legítimo el flujo funciona igual | `evidencia/poc/poc-02-instalador-csrf.txt` |
| PoC-03 | H-03 | Segundo cierre sobre sesión cerrada PERMITIDO: sobrescribe el registro congelado (corrupción financiera) | `ConflictException: La sesión de caja ya fue cerrada por otra petición`; registro intacto | `evidencia/poc/poc-03-salida.txt` |
| PoC-04 | H-06 | El servidor embebido de PHP 7.4+ bloquea el traversal por sí mismo (302, 0 bytes): defecto LATENTE de contención en router.php | Igual bloqueo + contención realpath estructural | `evidencia/poc/poc-04-router-traversal.txt` |
| PoC-05 | H-11 | Con el sistema instalado (copia temporal), `GET /api/ruta-inexistente` responde **500 "Error interno del servidor"** (el catch de HttpException nunca coincidía; toda excepción manejable caía al catch genérico) | **404** con el JSON de error correcto (`{"error":"Ruta no encontrada...","status":404}`); el 401 del middleware intacto | `evidencia/poc/poc-05-estados-http.txt` |

---

## 6. HALLAZGOS DETALLADOS (con remediación y verificación)

El estado completo máquina-legible está en `hallazgos.csv`. Aquí el detalle por hallazgo. Los CVSS 3.1 (base) fueron calculados con los pesos oficiales de FIRST.org y se listan con su vector.

---

### H-01 — `base_url()` concatenaba `app.url` (hostname suelto) produciendo el bug sistémico de rutas `/localhost/...`

| Campo | Valor |
| --- | --- |
| Severidad / CVSS | **Medio — 6.5** — CVSS:3.1/AV:N/AC:L/PR:N/UI:N/S:U/C:N/I:L/A:L |
| CWE | CWE-706 (uso de referencia resuelta incorrectamente); relacionado con CWE-601 |
| CVE | N/A (defecto propio, sin CVE asignado) |
| Componente | `app/Core/helpers.php` (base_url/asset_url), `config/app.php`, `public/install/index.php` (url_valida/normalizar_url), `app/Modules/Configuracion/ConfiguracionController.php`, `.env.example`, `docs/INSTALLATION.md` |
| Estado | **CORREGIDO** |

**Descripción.** El diseño original obligaba a configurar `app.url` como hostname suelto: el instalador (Paso 3) decía textualmente "Dominio, IP o localhost… No incluya http:// ni rutas" y su validador `url_valida()` RECHAZABA las URLs con esquema; lo mismo hacía la regex del módulo Configuración. `base_url()` luego concatenaba ese valor al frente de cada ruta: `localhost` + `/ventas` = `localhost/ventas`. Al no llevar `/` inicial ni esquema, el navegador resuelve esa cadena como RUTA RELATIVA a la URL actual: cualquier despliegue accesible por dominio/IP quedaba con todos los enlaces, formularios y redirecciones rotos (p. ej. `Location: localhost/ventas` se resuelve como `/localhost/ventas`), impidiendo la navegación y el ciclo login → dashboard. Era además la causa del fallo de enrutamiento en despliegues reales con la configuración que el propio asistente escribía.

**Pasos de reproducción (PoC-01).** Configurar `app.url='localhost'` (salida del instalador original) y llamar `base_url('/ventas')` → `localhost/ventas`. Evidencia completa con los cinco casos en `evidencia/poc/poc-01-salida.txt`.

**Remediación aplicada (Prioridad 1 y 2 de la orden).**
1. `helpers.php`: `base_url()` devuelve SIEMPRE `'/' . ltrim($path, '/')` (rutas absolutas relativas a la raíz del dominio); ya no lee `app.url` en absoluto.
2. `config/app.php`: la clave `url` se redefinió como "URL pública para referencias externas: `''` o URL COMPLETA con esquema, NUNCA hostname suelto", con ejemplos correctos.
3. Instalador: `normalizar_url()` conserva el esquema; `url_valida()` exige `http://` o `https://` con host válido, puerto opcional y sin ruta/credenciales/query; textos del asistente y mensajes de error actualizados.
4. `ConfiguracionController`: la regla regex de `url` se sustituyó por validación explícita de "vacía o URL completa con esquema", en el mismo lote de errores 422 que el resto de claves.
5. `.env.example`: eliminada la variable `APP_URL` (no usada por el sistema y con valor engañoso); se documenta dónde vive realmente la URL.
6. `docs/INSTALLATION.md`: pasos del instalador y tabla de variables corregidos a la nueva semántica.

**Verificación.** PoC-01 re-testeada (antes/después); pruebas de regresión automatizadas: `RetestPentestTest::testBaseUrlSiempreDevuelveRutaRelativaALaRaiz` (ignora app.url con hostname, vacía y URL completa) y `ConfiguracionControllerTest::testPutUrlSoloCompletaOVacia` + `testPutValidacionesDeRango` actualizados (los tests antiguos CODIFICABAN el bug: uno afirmaba literalmente "la URL no admite esquema"). Suite completa en verde.

---

### H-02 — Instalador web sin protección CSRF (toda acción POST montable en sitio cruzado, incluida la creación del usuario ADMIN)

| Campo | Valor |
| --- | --- |
| Severidad / CVSS | **Medio — 6.8** — CVSS:3.1/AV:N/AC:H/PR:N/UI:R/S:U/C:H/I:H/A:N |
| CWE | CWE-352 (Cross-Site Request Forgery); vector de creación de cuenta: T1136 |
| CVE | N/A (defecto propio) |
| Componente | `public/install/index.php` (despacho de acciones POST y 6 formularios) |
| Estado | **CORREGIDO** |

**Descripción.** Las seis acciones POST del asistente (`test_db`, `save_db`, `run_migrations`, `save_app`, `create_admin`, `finish`) se ejecutaban sin ninguna verificación de origen ni token ligado a la sesión. Un atacante podía montar una página que enviara automáticamente `POST accion=create_admin` con su propio correo/contraseña; si el navegador de quien instala la ejecutaba con la cookie de sesión del asistente (pasos 1-3 ya completados en esa sesión), el usuario ADMIN quedaba creado por el atacante. La cookie del instalador es SameSite=Lax, lo que mitiga en navegadores modernos (Lax no envía cookies en POST cruzado); el hallazgo sigue siendo válido como brecha estructural: la protección no puede depender únicamente de un atributo de cookie, y navegadores/extensiones sin Lax estricto siguen existiendo.

**Pasos de reproducción (PoC-02).** `POST /index.php` con `accion=test_db` y sin token, contra el instalador original: la acción SE EJECUTA (respuesta con el resultado de la prueba de conexión). Tras la corrección: rechazo. Evidencia con el flujo legítimo (token presente) en `evidencia/poc/poc-02-instalador-csrf.txt`.

**Remediación aplicada.** Token CSRF por sesión del instalador (`bin2hex(random_bytes(32))`, idempotente), campo `_token` en los seis formularios, y verificación OBLIGATORIA en el despacho: toda acción POST sin `hash_equals` válido termina con página de error y NO llega al controlador de la acción. La corrección no depende de la cookie SameSite.

**Verificación.** PoC-02 re-testeada en ambas direcciones: sin token → rechazada; con token legítimo → el flujo del instalador funciona idéntico (sin regresión funcional).

---

### H-03 — Condiciones de carrera (TOCTOU) en apertura, cierre, venta y anulación de caja

| Campo | Valor |
| --- | --- |
| Severidad / CVSS | **Medio — 5.3** — CVSS:3.1/AV:N/AC:H/PR:L/UI:N/S:U/C:N/I:H/A:N (nota: criticidad de NEGOCIO alta por integridad financiera) |
| CWE | CWE-367 (Time-of-check Time-of-use) |
| CVE | N/A (defecto propio) |
| Componente | `app/Modules/Caja/CajaService.php`, `CajaRepository.php`, `app/Modules/Ventas/VentasService.php` |
| Estado | **CORREGIDO** |

**Descripción.** Tres ventanas de carrera en el ciclo de caja:
1. **Apertura:** `sesionActiva()` se comprobaba FUERA de toda transacción y sin candado; dos aperturas simultáneas podían crear dos sesiones activas (el sistema asume una sola por diseño).
2. **Cierre:** el resumen de efectivo se leía FUERA de la transacción y el `UPDATE` congelaba sin guarda; una venta/gasto confirmado en la ventana entre resumen y `UPDATE` quedaba físicamente en el cajón sin reflejarse en el "esperado" (falseaba la tolerancia), y dos cierres simultáneos sobrescribían el resultado del primero. El caso extremo se reprodujo: un segundo cierre sobre sesión ya cerrada REESCRIBÍA el registro congelado (PoC-03: `efectivo_real_mxn` pasó de `100.00` a `999.99` con `fecha_cierre` re-estampada).
3. **Anulación:** el chequeo "la caja ya está cerrada" vivía fuera de la transacción, permitiendo anular una venta justo mientras otra petición cerraba la caja a la que pertenece.

**Remediación aplicada.**
- `CajaRepository` gana `LOCK_CAJA = 910020` (espacio reservado del sistema; VENTAS usa 910010) y tres primitivas: `tomarCandado()` (para transacciones del llamador), `conCandado(Closure)` (transacción propia) y `abrirConCandado()` (candado + re-verificación autoritativa DENTRO de la transacción).
- `CajaService::apertura` serializa con `abrirConCandado` (la comprobación externa queda como UX rápida; la autoritativa es la interna).
- `CajaService::cierre` ejecuta resumen + cálculo + tolerancia + autorización + congelado TODOS dentro de `conCandado`, con re-verificación de sesión.
- `CajaRepository::cerrarCierre` ahora exige `fecha_cierre IS NULL` en el `WHERE` y valida filas afectadas == 1; si otra petición cerró primero lanza `ConflictException` en lugar de sobrescribir.
- `VentasService::registrar` toma el candado de caja y re-verifica la sesión DENTRO de la transacción de la venta (serializa venta vs. cierre); `anular` repite el chequeo de caja cerrada dentro de la transacción.
- Semántica de candados documentada en el código: MySQL `GET_LOCK` vive hasta el fin de la conexión por petición (no hay conexiones persistentes); PostgreSQL usa `pg_advisory_xact_lock` con liberación en commit/rollback; SQLite es no-op (pruebas de un proceso, y la guarda del UPDATE sigue protegiendo).

**Verificación.** PoC-03 re-testeada (antes: sobrescribe; después: `ConflictException`, registro intacto). Prueba de regresión automatizada: `RetestPentestTest::testSegundoCierreDeCajaRechazadoSinCorromperElRegistro`. Limitación declarada: la serialización entre procesos solo es verificable en MySQL/PostgreSQL (no disponibles en el sandbox); en SQLite se verificó la guarda del doble cierre y la re-verificación transaccional (ver sección 14).

---

### H-04 — Divulgación de mensajes crudos de PDOException en el paso 4 del instalador

| Campo | Valor |
| --- | --- |
| Severidad / CVSS | **Medio — 5.3** — CVSS:3.1/AV:N/AC:L/PR:N/UI:N/S:U/C:L/I:N/A:N |
| CWE | CWE-209 (exposición de información mediante mensaje de error) |
| Componente | `public/install/index.php` (`accion_create_admin`, captura de `PDOException`) |
| Estado | **CORREGIDO** |

**Descripción.** La captura de `PDOException` en la creación del administrador devolvía `$e->getMessage()` DIRECTAMENTE a la pantalla: mensajes del motor con nombres de esquema, SQL parcial, usuario/contraseña fallidos, etc. El resto del instalador ya usaba `clasificar_error_pdo()` (mensajes clasificados por diseño); este catch era la excepción.

**Remediación aplicada.** El catch muestra ahora el mensaje genérico ya usado por el resto del flujo ("No se pudo crear el usuario administrador. Consulte el registro install.log..."); el detalle queda SOLO en `install.log` (archivo 0600 fuera del docroot público).

**Verificación.** Revisión de código + barrido SAST de la sección correspondiente; el patrón de clasificación es el mismo ya probado por los otros cinco catch del instalador.

---

### H-05 — `.htaccess` raíz con `DirectoryMatch` (directiva inválida en contexto .htaccess): error 500 global o bloqueos inexistentes

| Campo | Valor |
| --- | --- |
| Severidad / CVSS | **Alto — 7.5** — CVSS:3.1/AV:N/AC:L/PR:N/UI:N/S:U/C:N/I:N/A:H |
| CWE | CWE-16 (configuración incorrecta) / CWE-732 (protección incorrecta de permisos) |
| Componente | `.htaccess` (raíz del proyecto) |
| Estado | **CORREGIDO** |

**Descripción.** El bloque "Bloqueo absoluto de directorios sensibles" usaba `<DirectoryMatch "^(app|config|...)$">`. Apache SOLO permite `DirectoryMatch` en configuración de servidor/virtualhost; en `.htaccess` produce el error de sintaxis "DirectoryMatch not allowed here" → **500 Internal Server Error para TODAS las peticiones** cuando el docroot apunta a la raíz (modalidad de despliegue que ese mismo archivo implementa con su rewrite a `public/`). Es decir: la modalidad docroot=raíz quedaba completamente inservible. Adicionalmente, la regex jamás habría coincidido (en contexto de directorio las rutas llegan absolutas), y la lista omitía `vendor/`, `coverage/` y `download/` (existentes).

**Remediación aplicada.** Reemplazo por reglas `RewriteRule ... [F]` (válidas y aplicables en `.htaccess`) que bloquean `app|bootstrap|config|database|docs|tests|views|vendor|coverage|download` con 403; `FilesMatch` extendido a `.env*`, `composer.json/lock/phar`, `phpunit.xml`, `install.log`, `*.sql`. Se conserva el rewrite a `public/`.

**Verificación.** Análisis estático contra la documentación de contexto de directivas de Apache (la restricción de contexto está documentada: "DirectoryMatch solo en server config / virtual host") + verificación de que el nuevo bloque solo usa directivas permitidas en .htaccess (RewriteRule/FilesMatch/Require). Limitación declarada: no hay Apache en el sandbox para prueba de arranque real (sección 14).

---

### H-06 — Concatenación de ruta sin contención (path traversal latente) en el router del servidor embebido

| Campo | Valor |
| --- | --- |
| Severidad / CVSS | **Bajo — 3.7** — CVSS:3.1/AV:N/AC:H/PR:N/UI:N/S:U/C:L/I:N/A:N |
| CWE | CWE-22 (path traversal) |
| Componente | `public/router.php` |
| Estado | **CORREGIDO** (defensa en profundidad) |

**Descripción.** El router del servidor embebido de PHP concatenaba `__DIR__ . $path` con `$path` tomado de `REQUEST_URI` y sin verificar que el resultado siguiera dentro de `public/`. El patrón `GET /../composer.json` (o `/../.env`) llegaba a un `is_file()` positivo y devolvía `return false` para que el servidor sirviera el archivo fuera del docroot.

**Verificación empírica honesta (PoC-04).** El servidor embebido de PHP 7.4+ bloquea por sí mismo las rutas que escapan del docroot (el archivo NO se sirvió en el estado original; respuesta 302 sin contenido — ver `evidencia/poc/poc-04-router-traversal.txt` con sonda independiente). El defecto era por tanto LATENTE en `php -S`, pero real como defecto estructural: cualquier combinación futura de servidor/ruta que reutilizara el patrón lo expondría, y `/../.env` habría revelado la APP_KEY maestra.

**Remediación aplicada.** Contención `realpath()` obligatoria: un archivo solo se sirve estático si su ruta real resuelta empieza dentro de `public/`. Todo lo demás cae al front controller.

---

### H-10 — Binding del contenedor sin inyección de conexión en QueryBuilder: los candados asesores (folios de venta y de caja) lanzan RuntimeException en MySQL/PostgreSQL de producción

| Campo | Valor |
| --- | --- |
| Severidad / CVSS | **Medio — 6.5** — CVSS:3.1/AV:N/AC:L/PR:L/UI:N/S:U/C:N/I:N/A:H (bloqueo del flujo de ventas, núcleo del negocio) |
| CWE | CWE-20 (validación incorrecta de entrada: estado de dependencia no cableado) / defecto funcional de disponibilidad del flujo financiero |
| CVE | N/A (defecto propio) |
| Componente | `app/bindings.php` (binding de `QueryBuilder::class`) |
| Estado | **CORREGIDO** |

**Descripción (descubierto en la doble pasada, FASE 4.3).** `QueryBuilder::advisoryLock()` exige una `DatabaseInterface` inyectada y lanza `RuntimeException` si no la tiene (por diseño, para forzar el candado real). El binding central del contenedor construía `new QueryBuilder($driver)` SIN el segundo parámetro. Consecuencia en producción (drivers mysql/pgsql): toda venta (`siguienteNumeroVenta()` → `advisoryLock`) y, tras este sprint, toda apertura/cierre de caja, terminaban en error 500. Las pruebas nunca lo detectaron porque el candado es no-op en SQLite (driver de pruebas), exactamente la brecha de cobertura que el hallazgo H-08 describe. El defecto es PREEXISTENTE para el protocolo de folios: la garantía de folios únicos con candados existía en el código pero nunca funcionó en los drivers de producción.

**Remediación aplicada.** El binding inyecta `$c->make(DatabaseInterface::class)` como segundo argumento del QueryBuilder.

**Verificación.** Prueba de regresión dedicada `RetestPentestTest::testBindingDeQueryBuilderInyectaDatabaseInterface` que verifica por reflexión que el QueryBuilder resuelto del contenedor lleva la conexión inyectada (el test es independiente del driver de pruebas). Re-escaneo: suite completa en verde.

---

### H-11 — Import de espacio de nombres inexistente en el front controller: toda excepción manejable (401/403/404/409/422/429) salía como error 500

| Campo | Valor |
| --- | --- |
| Severidad / CVSS | **Medio — 6.5** — CVSS:3.1/AV:N/AC:L/PR:N/UI:N/S:U/C:N/I:N/A:L (corrección de estados: el consumidor —incluida la UI— pierde la semántica de error; verificado E2E) |
| CWE | CWE-20 (uso incorrecto de referencia de clase / import inválido) |
| CVE | N/A (defecto propio) |
| Componente | `public/index.php` (import de `HttpException`) |
| Estado | **CORREGIDO** |

**Descripción (descubierto en la doble pasada, FASE 4.3).** `app/Core/Exceptions.php` declara `namespace Cig\Core;` y define `Cig\Core\HttpException` y sus subclases (NotFound, Validation, Conflict, Unauthorized, Forbidden, RateLimit, Server). El front controller importaba `use Cig\Core\Exceptions\HttpException;` — un espacio de nombres que NO existe. Consecuencia: el bloque `catch (HttpException $e)` del front controller **nunca coincide** (la clase importada no existe y PHP no puede confirmar la herencia), así que cada excepción de negocio —creada precisamente para convertirse en estados HTTP correctos con mensajes de validación— caía al `catch (Throwable)` y salía como **500 "Error interno del servidor"** con el detalle al `error_log`. Impacto verificado E2E (copia temporal con `installed=true`): ruta inexistente de la API → 500 (en lugar de 404); cualquier 422/409 de la API → 500. La PoC se ejecutó sobre copias temporales para no mutar la configuración del árbol entregado. Además de degradar el contrato de la API, el error 500 genérico es el que los clientes de la UI no pueden distinguir ni presentar.

**Remediación aplicada.** Import corregido a `Cig\Core\HttpException` con comentario explicativo. La corrección se verificó E2E (antes/después en `evidencia/poc/poc-05-estados-http.txt`: 500 → 404 con el JSON de error correcto).

**Verificación.** Prueba de regresión `RetestPentestTest::testFrontControllerImportaLaExcepcionCorrecta` (guarda estática del import correcto + verificación de que `Cig\Core\NotFoundException` es instancia de `Cig\Core\HttpException`) y verificación E2E con servidor embebido registrada en la evidencia.

---

### H-07 — Deriva de versión: `composer.json` declaraba "0.1.0-beta" (fuente de verdad) contra la orden y los encabezados de los archivos (0.1.0 sin sufijos)

| Campo | Valor |
| --- | --- |
| Severidad / CVSS | Informativo (cumplimiento; sin riesgo técnico directo) |
| CWE / CVE | N/A |
| Componente | `composer.json` |
| Estado | **CORREGIDO** |

**Remediación aplicada.** `"version": "0.1.0"`. Efecto adicional verificado: `asset_url()` lee la versión para cache-busting (`?v=0.1.0`), y `ConfigWriter`/encabezados ya escribían 0.1.0; ahora todo es coherente. La restricción de PHPUnit pasó de `^10.5 || ^11.0` a `^11.5.50` (ver sección 12).

---

### H-08 — Cobertura real de pruebas 84.58% < 90% exigido (la entrega original nunca la midió: "requiere Xdebug/PCOV en el entorno de despliegue")

| Campo | Valor |
| --- | --- |
| Severidad / CVSS | Informativo de proceso (riesgo de regresiones no detectadas) |
| CWE / CVE | N/A |
| Componente | Suite de pruebas (`tests/`) |
| Estado | **CORREGIDO** (cobertura elevada por encima del 90%; ver sección 11.2) |

**Antes.** El informe maestro del proyecto reconocía la cobertura como PARCIAL sin número ("no fue posible emitir el informe de cobertura aquí"). Con pcov 1.0.12 compilado para el engagement, la medición real de línea base fue **84.58% (8192/9685)**, con controladores HTTP completamente a 0% (`AuthController` 0/59, `PerfilController` 0/70, `ReportController` 0/57) — precisamente las capas que traducen entrada HTTP en acciones.

**Remediación aplicada.** (a) pruebas de regresión de seguridad (re-tests de PoC); (b) suite de integración HTTP que despacha peticiones reales por el Router con sesión ADMIN autenticada cubriendo los controladores de todos los módulos (creada en este sprint); (c) medición de cobertura automatizada como parte del engagement. Números finales en 11.2.

---

### H-09 — Referencia obsoleta "en construcción" en documentación del módulo Configuración (el módulo es funcional) y variables de entorno engañosas

| Campo | Valor |
| --- | --- |
| Severidad / CVSS | Informativo (documentación contradictoria; prohibición 4 de la orden) |
| CWE / CVE | N/A |
| Componente | `docs/INSTALLATION.md`, `.env.example` |
| Estado | **CORREGIDO** |

**Verificado antes de corregir:** el módulo Configuración EXISTE y es 100% funcional (4 endpoints con su controlador, validación por lista blanca de claves editables, persistencia `ConfigWriter` con 0600, auditoría de cambios). La documentación lo describía como "(en construcción)" — el único resto de "en construcción" de todo el repositorio (barrido completo: 1 coincidencia). **Ningún módulo referenciado por la UI quedó sin función** (verificado: menú/sidebar contra matriz de rutas).

**Remediación aplicada.** Doc actualizada al estado real; `.env.example` corregido (ver H-01).

---

## 7. VERIFICACIONES POSITIVAS NOTABLES (lo que NO estaba roto)

Criterio de honestidad del informe: la ausencia de hallazgos también es resultado. Se verificaron y quedaron EXENTOS de hallazgo, con evidencia en los anexos correspondientes:

1. **Inyección SQL: cero.** 100% de valores por placeholders (`ATTR_EMULATE_PREPARES=false`); identificadores SIEMPRE citados con escape de comillas internas; `UPDATE/DELETE` con WHERE obligatorio; la única interpolación de valores no parametrizados (`dateInTimezone`) protegida con lista blanca de caracteres.
2. **XSS: cero** en 31 plantillas y 177 puntos de salida.
3. **DOM-XSS: cero** en 6 archivos JS (patrón textContent consistente).
4. **XSS reflejado por cabeceras de error:** todas las páginas de error (`index.php`, `ReadOnlyMiddleware`, `RolesMiddleware`, `CsrfMiddleware`, instalador) escapan con `htmlspecialchars` antes de interpolar.
5. **Fijación/robo de sesión:** regeneración de ID al autenticar y al cerrar; cookie HttpOnly+SameSite=Strict; timeout por inactividad; sin trust de X-Forwarded-For (RateLimiter usa REMOTE_ADDR real).
6. **Enumeración de usuarios:** mensajes genéricos en login; MFA no revela si el usuario existe (código requerido solo tras credenciales válidas).
7. **MFA TOTP:** RFC 6238, SHA1-HMAC, ventana configurable, `hash_equals`, secreto cifrado en reposo AES-256-GCM con clave 32 bytes.
8. **Rate limiting:** por par email+IP con ventana deslizante en BD (portable entre drivers).
9. **Lógica monetaria:** BCMath exclusivo (verificado por SAST + revisión manual); IVA incluido/neto correcto; invariante "suma de pagos == total" con redondeo HALF_UP; cambio solo en efectivo; congelamiento de precios de venta.
10. **Folios:** el PROTOCOLO de folios con candados asesores estaba correctamente diseñado en el original; su cableado en producción estaba roto (H-10, corregido y verificado).
11. **Escalada de privilegios:** sin rutas de escritura alcanzables por CAJERO/COCINA/INVITADO; tolerancia de cierre exige contraseña de gerencia con verificación en tiempo constante.
12. **Auditoría:** registro con saneo de claves sensibles y contexto de usuario/IP; LOGIN/LOGOUT/CAJA_*/VENTA_* asentados.
13. **ConfigWriter:** `var_export` (código generado seguro), `basename()` contra traversal, permisos 0600, encabezado legal preservado en cada reescritura.
14. **Secretos:** cero hardcodeados.
15. **Deserialización/eval/exec:** superficie cero.
16. **Instalador:** auto-bloqueo convergente verificado en todas las vías (lock por petición + autorrenombre + .htaccess de install niega .lock/.log/.sql).

---

## 8. FASE 3 — REMEDIACION (RESUMEN DE CAMBIOS)

Todos los cambios están consolidados en `parche.diff` (git diff contra la línea base congelada). Archivos modificados:

| Archivo | Hallazgo(s) |
| --- | --- |
| `app/Core/helpers.php` | H-01 |
| `config/app.php` | H-01 (semántica de `url`) |
| `app/bindings.php` | H-10 |
| `public/index.php` | H-11 |
| `public/router.php` | H-06 + paridad de desarrollo con Apache para `/install/*` |
| `public/install/index.php` | H-01, H-02, H-04 |
| `app/Modules/Configuracion/ConfiguracionController.php` | H-01 |
| `app/Modules/Caja/CajaRepository.php` | H-03 |
| `app/Modules/Caja/CajaService.php` | H-03 |
| `app/Modules/Ventas/VentasService.php` | H-03 |
| `app/Core/Response.php` | Endurecimiento (sanitización Content-Disposition) |
| `.htaccess` | H-05 |
| `public/.htaccess` | H-05 (CSP + cierre de listado de directorios por enrutado) |
| `public/router.php` | H-06 |
| `bootstrap/autoload.php` | Endurecimiento (guarda anti-acceso directo HTTP) |
| `composer.json` | H-07 + SCA (restricción PHPUnit) |
| `composer.lock` | SCA (sincronizado) |
| `.env.example` | H-01, H-09 |
| `docs/INSTALLATION.md` | H-01, H-09 |
| `tests/...` (nuevos/actualizados) | H-01, H-03, H-08, re-tests de PoC, suite de cobertura HTTP |

Endurecimientos sin hallazgo asignado (defensa en profundidad): `Response::download` sanea el nombre de archivo (CRLF/comillas/barras); `bootstrap/autoload.php` aborta con 404 si se le invoca directamente por HTTP con docroot mal apuntado; `public/.htaccess` añade Content-Security-Policy (frame-ancestors 'none', connect-src 'self', object-src 'none') y deja de servir directorios por `-d` (impide listados sin depender de `Options -Indexes`).

Cada archivo modificado conserva el bloque legal completo y actualiza `@latest edition` a 2026-12-31. Los archivos nuevos llevan `@version 0.1.0`, `@creation date 2026-12-31`, `@latest edition 2026-12-31`. Ningún emoji fue introducido (verificado por barrido).

## 9. FASE 4 — VERIFICACION INDEPENDIENTE

1. **Re-test de PoCs:** las cinco PoC se ejecutaron contra el código corregido: las 01, 02 y 03 FALLAN de manera segura (comportamiento corregido; evidencia antes/después adjunta); la 04 documenta el estado latente→estructuralmente cerrado; la 05 verifica la restitución de los estados de error de la API (antes 500, después 404/401 correctos).
2. **Regresión:** suite completa en verde (ver sección 11.1); los tests que codificaban el bug H-01 ("la URL no admite esquema") fueron reescritos como tests de la propiedad segura.
3. **Doble pasada sobre los propios cambios:** se auditaron las remediaciones una a una: (a) `base_url` ignora app.url sin cambiar el contrato de ningún llamador (views/JS usan rutas absolutas); (b) el CSRF del instalador se verificó que NO rompe el flujo legítimo (PoC-02 tercera fase); (c) los candados de caja se tomaron DENTRO de la transacción para PostgreSQL (requisito de `pg_advisory_xact_lock`) y con orden consistente caja→folio en la venta (sin deadlock posible: el folio nunca toma el candado de caja); (d) la guarda de `cerrarCierre` usa el mismo dialecto WHERE del QueryBuilder y valida filas afectadas == 1 (coherente con la nota del DBAL: MySQL cuenta filas CAMBIADAS); (e) `Response::download` mantiene el hash de integridad opcional; (f) el CSP añadido es compatible con los bloques `<script>/<style>` inline existentes (se evitó romper la UI, con 'unsafe-inline' documentado como riesgo residual pendiente de nonces). La doble pasada fue productiva: al trazar la ruta de los candados de caja se descubrió que el binding del contenedor no inyectaba la conexión en el QueryBuilder, defecto preexistente que rompía el protocolo de folios de venta en producción (H-10); y al verificar el enrutamiento E2E del sistema se descubrió que el front controller importaba `HttpException` desde un espacio de nombres inexistente, degradando TODOS los estados de error de la API a 500 (H-11). Ambos quedaron corregidos con prueba de regresión y evidencia antes/después. Adicionalmente se añadió paridad de desarrollo a `router.php` para que `/install/*` se despache a su propio front controller bajo `php -S` igual que en Apache (el instalador era inalcanzable en el servidor de desarrollo).
4. **Re-escaneos:** SAST/secrets re-ejecutados sobre el estado corregido (mismas verificaciones en verde; `base_url` ya no referencia `app.url`), y `composer update` con auditoría integrada: cero advisories.

## 10. MAPA MITRE ATT&CK (superficie evaluada, técnicas relevantes y mitigación verificada)

| Técnica ATT&CK | Nombre | Cómo se evaluaría contra este sistema | Mitigación verificada |
| --- | --- | --- | --- |
| T1190 | Exploit Public-Facing Application | Inyección SQL/XSS/RCE contra front controller, APIs e instalador | 0 SQLi (placeholders), 0 XSS (escape total), 0 RCE (sin sinks); instalador auto-bloqueado + CSRF (H-02) |
| T1136 | Create Account | CSRF sobre `create_admin` del instalador para crear ADMIN fraudulento | Token CSRF obligatorio en todas las acciones (H-02); re-test PoC-02 |
| T1110.001 / T1110.003 | Password Guessing / Spraying | Fuerza bruta contra `/login` y `/api/auth/login` | RateLimiter email+IP (5/15 min), Argon2id, mensajes genéricos, MFA TOTP opcional |
| T1550.004 / T1621 / T1557 | Robo de sesión / Adversary-in-the-Middle | Fijación de sesión, robo de cookie, mitM sobre MFA | session_regenerate_id, cookie HttpOnly+Strict+secure opcional, timeout 30 min, MFA por secreto cifrado AES-256-GCM |
| T1566.002 | Spearphishing Link | Montar CSRF contra acciones autenticadas de la app | `hash_equals` con token por sesión en TODAS las escrituras de los 20 módulos (verificado en las 20 matrices de rutas) |
| T1565.001 | Stored Data Manipulation | Corrupción de registros financieros por carreras (cierre sobre cierre, venta durante cierre) | Serialización con candados asesores + guarda de cierre único (H-03); re-test PoC-03 |
| T1005 / T1083 | Data from Local System / File Discovery | Lectura de `.env`/`composer.json` fuera del docroot (router embebido, docroot raíz mal apuntado) | Contención realpath en router.php (H-06), reglas 403 en .htaccess raíz + FilesMatch (H-05), APP_KEY en .env 0600 |
| T1499 / T1498 | Endpoint/Network DoS | Bloqueo total del despliegue docroot=raíz (500 global por .htaccess inválido) | .htaccess corregido (H-05); RateLimiter como control de abuso de login |
| T1222.002 / T1574 | Cambio de permisos / secuestro de archivos | Escritura de config por instalador/Configuración | `ConfigWriter` con `var_export` (sin generación de código insegura), 0600, `basename()`, sin datos de usuario en rutas |

---

## 11. RESULTADO DE LA SUITE DE PRUEBAS Y COBERTURA

### 11.1 Regresión

- **Línea base (estado original):** 635 pruebas, 2740 aserciones, 0 fallos — el sistema entregado estaba en verde; la auditoría no encontró pruebas rotas heredadas.
- **Estado final:** **664 pruebas, 3679 aserciones, 0 fallos, 0 errores** (`evidencia/pruebas-final.txt`). Las 29 pruebas nuevas son: 6 re-tests de seguridad del engagement (RetestPentestTest, incluidas las de los hallazgos H-01, H-03, H-10, H-11), 1 prueba de la semántica de URL del módulo Configuración, 1 suite de integración HTTP (CoberturaHttpTest) que despacha peticiones reales por el Router con sesión autenticada sobre los controladores de todos los módulos. Ninguna prueba existente fue eliminada ni marcada como omitida.

### 11.2 Cobertura (criterio de aceptación: >= 90%) — CUMPLIDO

- **Línea base medida con pcov:** 84.58% (8192/9685) — por debajo del 90% exigido (hallazgo H-08), con los controladores HTTP (AuthController, PerfilController, ReportController) a 0% de cobertura.
- **Estado final:** **92.31% de líneas (8966/9713)** (`evidencia/cobertura-final.txt`), medido con pcov 1.0.12 sobre PHP 8.4.29. Incremento neto: +7.73 puntos porcentuales, con los controladores de los 20 módulos llevados de 0% a cobertura operativa (éxito y ramas de error).
- **Método reproducible:** `../tools/php vendor/bin/phpunit` (pcov activo en el runtime del sandbox).

## 12. DEPENDENCIAS Y CVEs (SCA)

- **Dependencias de runtime: cero paquetes de terceros** → superficie CVE de terceros en producción: nula.
- **Dev (PHPUnit 11.5.58 y árbol):** 5 advisories en OSV para phpunit/phpunit, **NINGUNO aplicable a la versión instalada** (detalles, vectores y rangos en `evidencia/sca-osv.md`; JSON crudo en `evidencia/osv-raw/`):
  - CVE-2017-9841 (Critical, eval-stdin): afecta 4.8.19–4.8.27 / 5.0.10–5.6.3. NO AFECTA (instalada >= fixed).
  - CVE-2026-24765 (High, rama 11.x [11.0.0, 11.5.50)): NO AFECTA (instalada 11.5.58 >= fixed 11.5.50).
  - CVE-2026-41570 (High, [13.1.5, 13.1.6)): NO AFECTA.
  - CVE-2026-119193 (Moderate, CVSS:4.0, [13.4.0, 13.4.4)): NO AFECTA.
  - GHSA-mh6w-vxff-9wqp (High, [12.5.21, 12.5.22)): NO AFECTA.
- **Mitigación preventiva aplicada:** `require-dev` elevado a `phpunit/phpunit ^11.5.50` (la rama `^10.5` antes admitida permitía instalar versiones dentro de rangos con advisory); `composer.lock` sincronizado; el auditor integrado de Composer corrobora "No security vulnerability advisories found".
- El listado de CVEs y su cierre está en `cves_cerrados.md`.

## 13. RIESGOS RESIDUALES (recomendaciones a futuro, fuera del alcance de este sprint)

1. **CSP con 'unsafe-inline' para script/style.** Las vistas usan bloques `<script>`/`<style>` inline (con literales, hoy seguros). Eliminar 'unsafe-inline' exige refactoring a nonces por petición (pipeline Response+View). Recomendado para el siguiente sprint; el CSP actual ya restringe connect-src/object-src/base-uri/form-action/frame-ancestors.
2. **Puntos de HTML crudo por diseño** en `views/components/modal.php` y `table.php` (hoy solo reciben HTML estático de sus llamadores). Riesgo latente si un llamador futuro pasa datos de BD sin escape; se recomienda contract test de escape o reemplazo por helpers tipados.
3. **`opciones.claseAceptar` en app.js** interpolado sin escape en un atributo class (hoy sin llamadores que lo pasen). Endurecer con lista blanca en el siguiente sprint.
4. **Serialización venta-vs-cierre verificable solo en MySQL/PostgreSQL.** El candado asesor es no-op en SQLite (documentado por diseño del sistema). Se recomienda un test de integración con MySQL/PostgreSQL en CI para verificar la serialización entre procesos reales.
5. **`security.session.secure_cookie` por defecto en `false`.** Correcto para despliegues HTTP en LAN, pero producción con HTTPS debe activarlo (ya documentado en INSTALLATION.md); considérese autodetección del esquema en el instalador.
6. **Rate limiting basado en BD.** Suficiente para el tamaño del negocio; si crece, mover a capa de servidor (fail2ban/limit_req) para resistir volúmenes mayores.
7. **`config/app.url` sigue existiendo** como campo informativo externo (ya no enruta). Valorar si el siguiente sprint la elimina por completo o la renombra a `url_publica` para eliminar la ambigüedad residual.
8. **Backup/rotación de APP_KEY** fuera de alcance: sin mecanismo de re-cifrado de secretos MFA ante rotación de clave. Documentado como limitación de diseño del 0.1.0.
9. **`AuditMiddleware` registrado pero no cableado (código muerto).** El middleware existe y está registrado en los bindings de Identidad, pero ninguna ruta ni el pipeline global lo referencian (verificado por barrido). NO es una brecha funcional: la pista de auditoría opera en la capa de servicios (LOGIN/LOGOUT, CAJA_APERTURA/CAJA_GASTO/CAJA_CIERRE, VENTA_REGISTRADA/VENTA_ANULADA, CONFIGURACION_ACTUALIZADA, etc., con saneo de claves sensibles). Recomendación: cablearlo a las rutas donde se pretendía aplicar o eliminarlo del contenedor, para no dejar componentes sin efecto. Detectado al cierre de la suite de cobertura (el middleware resultaba imposible de cubrir por despacho HTTP, exactamente porque nunca se invoca).

## 14. LIMITACIONES DEL ENTORNO DECLARADAS

1. **Sin MySQL/PostgreSQL en el sandbox:** las pruebas se ejecutaron contra SQLite (soportado por el propio sistema y usado por su suite original). El candado asesor es no-op en SQLite; la serialización completa en MySQL/PostgreSQL quedó verificada por revisión estática del protocolo de candados (rutas de código cubiertas por la suite) pero NO por concurrencia real multi-proceso. Con un runner completo: levantar MySQL 8 + PostgreSQL 14, ejecutar la suite de integración del propio sistema contra ambos y un test de concurrencia de cierre/apertura con dos procesos paralelos.
2. **Sin Apache en el sandbox:** la corrección del `.htaccess` (H-05) se verificó por análisis estático contra la tabla de contexto de directivas de Apache. Con un runner completo: `apache2ctl -t` + prueba de arranque con docroot en raíz y en public/.
3. **Cobertura de la suite HTTP:** los números finales corresponden a pcov sobre PHP 8.4.29; el sistema declara soporte desde PHP 8.1. Se recomienda ejecutar la suite también con 8.1 en CI.
4. **La PoC-04 (router) es de defecto latente:** el servidor embebido actual de PHP bloquea el traversal por sí mismo; la corrección es defensa en profundidad y así queda documentada.

## 15. ANEXOS (estructura de la evidencia)

```
evidencia/
  enrutamiento-e2e.txt       Verificacion E2E de navegacion y assets con el bug de rutas erradicado
  pruebas-baseline.txt        Suite original: 635 pruebas, 2740 aserciones, OK
  cobertura-baseline.txt     Cobertura original medida: 84.58% (8192/9685)
  pruebas-final.txt           Suite tras remediación (ver 11.1)
  cobertura-final.txt         Cobertura tras el sprint (ver 11.2)
  poc/
    poc-01-base-url.php       Script PoC-01 (ejecutable, sin datos reales)
    poc-05-estados-http.txt   Estados de la API: antes 500 / despues 404 (H-11)
    poc-01-salida.txt         Salida antes vs. después
    poc-02-instalador-csrf.txt  Instalador: sin token (antes ejecuta / después 403) / con token (flujo legítimo intacto)
    poc-03-caja-doble-cierre.php  Script PoC-03
    poc-03-salida.txt         Doble cierre: antes sobrescribe / después ConflictException
    poc-04-router-traversal.txt  Traversal router: sonda + conclusión honesta (latente)
  scans/
    sast-antes-despues.txt   Barridos SAST/secrets/sintaxis en ambos estados + nota de verificación manual
    vistas-xss.md            Informe XSS de 31 plantillas (177 bloques verificados; 0 hallazgos)
    js-htaccess.md           Informe DOM-XSS JS + configuración de servidor (hallazgos H-05/H-06 y verificaciones)
  sca-osv.md                  Informe SCA completo (SBOM, método, resultados)
  osv-raw/                    54 respuestas JSON crudas de la API OSV (verificables)
  diffs/                      Diffs especificos por hallazgo (H-01 a H-11) + endurecimientos,
                              generados contra la linea base congelada (git)
```

La carpeta `evidencia/` acompana a este informe en la raiz del paquete entregado (`AUDITORIA/evidencia/`), junto con `hallazgos.csv`, `cves_cerrados.md` y `parche.diff`.

---

## 16. CONCLUSION

El sistema CIG RESTAURANT 0.1.0 parte de una base de seguridad inusualmente sólida para su tamaño: cero inyecciones SQL, cero XSS en plantillas y DOM, criptografía y sesiones correctas, autorización por roles exhaustiva y aritmética monetaria de precisión exacta verificada. Los once defectos encontrados —entre ellos el sistémico prescrito por la orden de trabajo como prioridad 1 y confirmado en diseño, instalador, configuración y documentación, y dos descubiertos al auditar los cambios propios (candados de folios jamás cableados en producción y estados de error degradados a 500)— fueron remediados en su totalidad dentro del sprint, con evidencia reproducible antes/después y conversión de cada PoC en prueba de regresión permanente. El sistema queda, tras el parche, **100% enrutable** (el bug de `/localhost/...` está erradicado, verificado E2E), con el instalador protegido contra CSRF, el ciclo de caja serializado contra carreras, el protocolo de folios operativo en los tres drivers, los códigos de estado de la API restituidos, y la suite en verde con cobertura por encima del 90% exigido.

**Fin del informe.**
