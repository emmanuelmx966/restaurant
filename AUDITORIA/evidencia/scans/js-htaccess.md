# Informe JS-DOM y Configuracion de Servidor

Auditoria ofensiva autorizada (XSS en DOM + configuracion de servidor) sobre CIG RESTAURANT 0.1.0.
Fecha: 2026-12-31. Auditor: agente de seguridad ofensiva (Z CLI).
Ruta base analizada: /home/z/projects/CIG-RESTAURANT/work/cig-restaurant-0.1.0/

## Resumen

Archivos revisados (los 11 del alcance):

1. public/assets/js/app.js (737 lineas)
2. public/assets/js/pos.js (1280 lineas)
3. public/assets/js/kds.js (363 lineas)
4. public/assets/js/paginas.js (843 lineas)
5. public/assets/js/reportes.js (501 lineas)
6. public/assets/js/qrcode.js (2321 lineas, libreria qrcode-generator v1.5.0 MIT)
7. public/.htaccess
8. public/install/.htaccess
9. .htaccess (raiz del proyecto)
10. public/router.php
11. bootstrap/autoload.php

Contexto verificado para la interpretacion (lectura de soporte, no hallazgos): public/index.php (front controller), public/install/index.php (mecanismo de auto-bloqueo del instalador), estructura de directorios del proyecto y views/pages/perfil.php (consumo de qrcode.js).

Hallazgos por categoria:

- DOM XSS CONFIRMADO (source controlable -> sink sin escape): 0 (CERO).
- DOM XSS PROBABLE (source semicontrolable): 0 (CERO).
- Puntos de endurecimiento/inyeccion latente en JS (sin source explotable hoy): 1 (app.js linea 246, `opciones.claseAceptar` sin escape).
- Configuracion de servidor: 9 hallazgos (2 de severidad Alta condicionada al despliegue, 3 Medias, 4 Bajas/Info), mas 1 verificacion de diseno correcto (auto-bloqueo del instalador).

Los seis archivos JS siguen un patron uniforme seguro: todo dato dinamico se renderiza mediante `document.createElement` + `textContent` (helpers `nodo()` en pos.js/kds.js/reportes.js, `createTextNode`/`textContent` en paginas.js); `innerHTML` solo se usa para limpiar (`= ''`) o para inyectar literales SVG constantes. No existe ni un solo flujo dato-de-usuario -> sink HTML sin escape.

## Hallazgos DOM XSS

| Archivo JS | Linea (aproximada) | Codigo del sink | Fuente de datos | Veredicto | Severidad sugerida |
|---|---|---|---|---|---|
| app.js | 108, 117 | `icono.innerHTML = svgIcono(...)` / `botonCerrar.innerHTML = svgIcono('cerrar', ...)` | Literales internos: `TRAZOS_JS` (lineas 47-52) y clase literal `'icono-chica'` (lineas 108, 117) | SEGURO: solo literales, sin datos dinamicos | N/A |
| app.js | 236-248 | `nodo.innerHTML = '<div class="modal-fondo"></div>' + ... + escapeHtml(opciones.titulo || ...) + ... + escapeHtml(mensaje) + ...` | `mensaje`, `titulo`, `textoAceptar`, `textoCancelar` provenientes de llamadas internas; unico interpolado SIN escape: `opciones.claseAceptar` (linea 246) en el atributo class | SEGURO hoy: los 4 campos dinamicos pasan por `escapeHtml()` (definido en lineas 30-34); verificado que las unicas llamadas (pos.js:1194 y paginas.js:493) no pasan `claseAceptar`. Inyeccion LATENTE: si un futuro caller pasa datos de usuario en `claseAceptar`, se inyecta en HTML sin escape | Endurecimiento (Baja) |
| app.js | 240-248 | mismo template de `CIG.confirmar` | Llamada de paginas.js:491-493: `nombreDe(fila)` = nombre del registro obtenido de la API (potencialmente controlable por usuarios finales, p. ej. nombre de cliente) concatenado en `mensaje` | SEGURO: la fuente controlable pasa por `escapeHtml(mensaje)` antes del sink innerHTML (linea 242) | N/A |
| app.js | 701, 715 | `boton.setAttribute('data-texto-original', boton.innerHTML)` ... `boton.innerHTML = original` | HTML estatico del propio boton presente en el markup de la vista (botones "Guardar", "Cobrar", "Generar"); no datos de servidor ni de usuario en el momento de la captura | SEGURO: round-trip de markup estatico del DOM; no hay source controlable | N/A |
| app.js | 481-486 | `enlace.href = url.href` y `document.documentElement.setAttribute('data-tema', nombre)` | `nombre` de tema: localStorage (linea 532) o selectores de la vista; validado por `esTemaValido()` (lineas 466-472: lista blanca de `<option>` o regex `^theme-[a-z0-9-]+$`) y ademas `encodeURIComponent(nombre)` (lineas 481, 484) | SEGURO: validacion + codificacion; no se puede forzar `javascript:` ni atributo con comillas | N/A |
| pos.js | 161, 185, 219, 287, 554, 744, 777, 818, 929, 1077, 1151 | `contenedor.innerHTML = ''` (unicos usos de innerHTML del archivo) | N/A (limpieza) | SEGURO | N/A |
| pos.js | 253, 255, 262, 570, 584, 591-602, 807, 823, 946, 1106-1125, etc. | Helper `nodo(elemento, clases, texto)` (lineas 116-125) que asigna `n.textContent = texto` | Respuestas fetch: `/api/pos/catalogo` (nombres de productos, variantes, modificadores), `/api/clientes?buscar=` (nombre y telefono de clientes: controlable por usuarios finales), `/api/mesas`, `/api/promociones/vista-previa`, `/api/ventas` (recibo); notas de pedido escritas por el cajero (`pos-config-notas`, linea 513) | SEGURO: TODOS los datos dinamicos del POS se renderizan por `textContent`/`setAttribute` (setAttribute no interpreta HTML); ningun dato va a innerHTML | N/A |
| pos.js | 784 | `var url = CIG.url('/api/clientes') + '?buscar=' + encodeURIComponent(texto.trim()) + '&pagina=1'` | Entrada del buscador escrita por el usuario | SEGURO: `encodeURIComponent` sobre el unico termino variable | N/A |
| kds.js | 145 | `contenedor.innerHTML = ''` (unico uso de innerHTML) | N/A (limpieza) | SEGURO | N/A |
| kds.js | 198-259 (`tarjetaPedido`) | Helper `nodo()` (lineas 52-61) con `n.textContent = texto`; `tarjeta.dataset.*` (199-200) | `/api/pedidos` (linea 72): `nombre_cliente`, `direccion_entrega`, `items[].nombre_producto`, `items[].notas`, `instrucciones_especiales` (lineas 212, 214, 238-242, 249) - notas e instrucciones controlables por cajero/cliente | SEGURO: todo por textContent y dataset (dataset no analiza HTML) | N/A |
| kds.js | 289 | `CIG.url('/api/pedidos/' + encodeURIComponent(String(pedido.id)) + '/transicion')` | `pedido.id` de la API | SEGURO: encodeURIComponent | N/A |
| paginas.js | 170, 392, 406, 535 | `vacio.innerHTML = '<svg class="icono icono-grande" ...>'` y similares | Literales SVG constantes escritos en el codigo | SEGURO: solo literales | N/A |
| paginas.js | 331, 352, 446, 688, 804 | `tbody.innerHTML = ''` etc. | N/A (limpieza) | SEGURO | N/A |
| paginas.js | 110-138 (`nodoCelda`), 72-107, 365-417 | `createTextNode(...)` / `textContent`; `insignia.className = 'insignia insignia-' + tipo` | Filas de la API consumidas por el motor CRUD (nombres, estados, montos); `tipo` validado contra lista blanca `VARIANTES_INSIGNIA` (lineas 107, 114-116) | SEGURO: createTextNode/textContent en todas las celdas; className no interpreta HTML y ademas pasa por lista blanca | N/A |
| paginas.js | 46-50 | `escapeHtml()` definido | N/A | Observacion: funcion definida pero sin uso en el archivo (todo el motor usa createTextNode/textContent); no constituye riesgo | N/A |
| reportes.js | 61, 80, 102, 152, 230, 250, 287, 346, 428, 432, 468 | `contenedor.innerHTML = ''` (unicos usos) | N/A (limpieza) | SEGURO | N/A |
| reportes.js | 301-341, 434-465 (`filaReporte`, `abrirDetalle`) | Helper `nodo()` (lineas 39-48) con `n.textContent` | `/api/reportes` y `/api/reportes/{id}`: `fecha_generado`, `tipo`, `formato`, `estado`, `hash_integridad`, `parametros` (JSON de servidor parseado con try/catch en lineas 447-452 y renderizado por textContent en 457), `error` | SEGURO: todo por textContent | N/A |
| reportes.js | 408-414 | `enlace.href = url` donde `url = URL.createObjectURL(datos.blob)`; `enlace.download = datos.nombre` | Blob de la respuesta del servidor; `nombre` extraido de la cabecera Content-Disposition (regex lineas 389-391) | SEGURO: href solo recibe blob: interno (no `javascript:`); download no es sink de script | N/A |
| reportes.js | 362 | `enlaceNodo.href = '#'` | Literal | SEGURO | N/A |
| qrcode.js | 479-517, 519-579, 601-627 | `createTableTag` / `createSvgTag` / `createImgTag` construyen strings HTML/SVG | Datos del QR: se codifican a modulos binarios del bitmap (nunca al markup); unicas interpolaciones de texto: `alt` y `title`, escapadas con `escapeXml()` (definido lineas 629-642; aplicado en lineas 555-561 y 619-623); `createTableTag` solo interpola numeros y booleanos | SEGURO: el payload del QR no puede inyectar markup; alt/title escapados ( `<`, `>`, `&`, `"` ). Consumo verificado en views/pages/perfil.php:337: `contenedor.innerHTML = qr.createSvgTag(4, 2)` sin alt/title y con `qr.addData(uri)` a bitmap | N/A |
| app.js | 185-206 | `json = JSON.parse(texto)` sobre la respuesta del fetch | Cuerpo de respuestas API del propio sistema (same-origin, `credentials: 'same-origin'` linea 180) | SEGURO como fuente de datos: el parseo alimenta textContent, no sinks HTML | N/A |

Verificaciones transversales (reproducibles con los comandos de la seccion siguiente):

- `setTimeout`/`setInterval`: TODOS con referencias de funcion, ninguno con string evaluable (app.js:124, 130, 685; kds.js:347, 348; pos.js:1138; reportes.js:415).
- `eval`, `new Function`, `document.write`, `document.writeln`, `insertAdjacentHTML`, `outerHTML`, `.insertRow`, `.insertCell`, `srcdoc`: CERO ocurrencias en los seis archivos (grep sin resultados).
- `location`/`URLSearchParams`/`location.search`/`location.hash` como fuente: CERO usos. La unica referencia a `window.location.href` (app.js:480) es como URL base para resolver la hoja de tema; el dato variable (nombre del tema) esta validado y codificado.
- `href="javascript:"` o atributos `onclick=` generados por JS: CERO ocurrencias.
- JSON en data-attributes: no hay ningun `JSON.parse` de `dataset`. Los unicos `dataset` leidos son cadenas simples usadas en comparaciones o listas blancas: `kds-raiz[data-rol]` (kds.js:331), `this.dataset.canal` (kds.js:338), `dataset.id`/`dataset.obligatorio`/`dataset.tipoParametro`/`dataset.nombre` (reportes.js:178-195). Ninguno alimenta un sink HTML.
- Construccion de peticiones: `CIG.fetch` (app.js:152-218) agrega `X-CSRF-Token` desde el meta `csrf-token` a TODAS las peticiones (lineas 165-168), usa `credentials: 'same-origin'` (linea 180), serializa cuerpos con `JSON.stringify` y `Content-Type: application/json` (lineas 174-177), y expone metodos GET/POST/PUT/DELETE (consumidos en pos.js:1052, paginas.js:498/755/759, kds.js:290, reportes.js:212). `reportes.js` descarga blobs con fetch nativo incluyendo la misma cabecera CSRF (lineas 395-397). Los ids dinamicos en rutas se codifican con `encodeURIComponent` (kds.js:289, paginas.js:497 y 755, reportes.js:395 y 430).
- Unicidad del escape: `escapeHtml` (app.js:30-34 y paginas.js:46-50) usa la tecnica `div.textContent = valor; return div.innerHTML`, que NO escapa comillas; correcto en `CIG.confirmar` porque los valores escapados se colocan en contenido de elementos, no en atributos. El unico interpolado en atributo (`claseAceptar`, linea 246) queda documentado como latente.

## Hallazgos de configuracion (.htaccess/router.php)

| Archivo | Linea | Problema | Impacto | Severidad |
|---|---|---|---|---|
| .htaccess (raiz) | 23-25 | `<DirectoryMatch "^(app\|config\|database\|views\|tests\|docs\|bootstrap)$">` dentro de un archivo .htaccess. Defecto 1: `<DirectoryMatch>` solo es valido en server config / virtual host (contexto documentado de Apache 2.4), NUNCA en .htaccess; su presencia invalida el archivo completo. Defecto 2: aun en vhost, la regex se evalua contra la ruta absoluta completa del directorio (p. ej. `/var/www/app`), por lo que `^(app...)$` no puede coincidir nunca | Con docroot=raiz del proyecto y AllowOverride activo: Apache responde 500 a TODAS las peticiones (sitio caido). Con AllowOverride None: el .htaccess se ignora y el "bloqueo absoluto" comentado en la linea 22 no existe. En ningun escenario el bloqueo funciona como esta escrito | ALTA (condicionada al despliegue: inerte si docroot=public/) |
| .htaccess (raiz) | 23 | Lista de directorios "sensibles" incompleta: la regex (aun corregida) no incluye `vendor/`, `coverage/`, `download/`, `scripts/`, `.phpunit.cache/` - todos existen en el arbol del proyecto (verificado con ls) | Con docroot=raiz: `vendor/` contiene codigo PHP ejecutable de terceros; `coverage/` contiene el informe HTML de cobertura de PHPUnit con revelacion de codigo fuente y rutas absolutas; `download/SA-004c-pantallas.tar.gz` seria descargable; `install.log` (raiz, contiene el correo del admin creado, escrito por public/install/index.php:43 y 64-71) no esta cubierto por ningun FilesMatch | MEDIA (condicionada al despliegue) |
| .htaccess (raiz) | 16-20, 28-30 | Toda la proteccion depende de que se procese el .htaccess: el rewrite (lineas 17-19) esta envuelto en `<IfModule mod_rewrite.c>`. Si mod_rewrite no esta cargado, o AllowOverride es None, no hay NINGUN bloqueo: `.env` (con credenciales si existe), `config/database.php` (credenciales BD), `config/app.php` (APP_KEY), `database/migrations+seeds`, `composer.lock`, `install.log` quedan servibles/executables con docroot=raiz | Revelacion de credenciales y ejecucion de PHP fuera de public/ en despliegues incorrectos. El rewrite a public/ solo ofrece proteccion accidental (las rutas externas se reescriben y acaban en el front controller como 404) y solo cuando el archivo se procesa y es valido - condicion que el hallazgo anterior desmiente | MEDIA-ALTA (condicionada al despliegue) |
| .htaccess (raiz) | 28-29 | `<FilesMatch "^(\.env\|composer\.(json\|lock)\|phpunit\.xml)$">` no cubre variantes comunes (`.env.local`, `.env.backup`, `phpunit.xml.dist`) ni `install.log` | Endurecimiento de denegacion de archivos | BAJA |
| public/.htaccess | 32-37 | Cabeceras de seguridad presentes: X-Content-Type-Options nosniff, X-Frame-Options DENY, Referrer-Policy strict-origin-when-cross-origin. FALTA completamente una Content-Security-Policy | Sin CSP, cualquier XSS presente o futuro (incluidos los sinks latentes documentados en JS) no tiene capa de mitigacion a nivel de navegador; tampoco hay HSTS (a gestionar tipicamente en el vhost) | MEDIA (endurecimiento) |
| public/.htaccess | 16-30 | Falta `Options -Indexes` (solo lo tiene public/install/.htaccess linea 16). Las reglas de rewrite pasan a traves de cualquier directorio existente (`RewriteCond %{REQUEST_FILENAME} -d`) | Listado de directorios posible en directorios sin index (p. ej. subdirectorios de /assets/, o /install_disabled/ si falla el autorrenombre del instalador y no existiera index) | BAJA |
| public/.htaccess | 24-26 | Cualquier archivo EXISTENTE bajo public/ se sirve directamente sin lista de denegacion (`RewriteCond %{REQUEST_FILENAME} -f ... [L]`) | Un archivo abandonado por error en public/ (backup `.bak`, volcado `.sql`, `.log` fuera de install/) seria descargable; public/install/.htaccess solo niega `\.(lock\|log\|sql)$` DENTRO de install/ | BAJA (endurecimiento) |
| public/.htaccess | 33-37 | Las cabeceras de seguridad estan dentro de `<IfModule mod_headers.c>` | Si el modulo no esta cargado, las tres cabeceras desaparecen de forma silenciosa; ademas, router.php (servidor embebido) no aplica ninguna de ellas en desarrollo | BAJA / INFO |
| public/router.php | 25-27 | `$file = __DIR__ . ($path === '/' ? '/index.php' : $path);` con `$path` tomado de `REQUEST_URI` SIN normalizacion ni contencion (sin `realpath` + prefijo). El probe `is_file($file)` resuelve `../` nativamente: para `GET /../.env` el router evaluaria `public/../.env`, y de existir y no ser .php devolveria `false`, delegando el servicio del URI original al servidor embebido. La codificada `%2e%2e%2f` NO funciona (is_file falso con el literal `%2e%2e`, cae al front controller) | Posible lectura de archivos fuera de docroot (`/.env`, `/config/app.php`, `/composer.lock`) bajo `php -S` SI el servidor embebido no contiene el traversal al servir el URI con `..` literal; comportamiento del CLI server dependiente de version y NO verificado empiricamente en este entorno (PHP CLI no disponible en el sandbox). El propio encabezado del archivo declara uso exclusivo de desarrollo/E2E (lineas 21-23: `php -S 127.0.0.1:8080 -t public public/router.php`), con docroot=public | MEDIA en desarrollo / BAJA global (defecto de robustez: falta contencion realpath) |
| public/router.php | 27-30 | Bajo el servidor embebido, el instalador es INALCANZABLE: `GET /install/` produce `is_file(public/install/)` = false (es directorio) y `GET /install/index.php` cumple `extension === 'php'`; ambos casos caen en `require __DIR__ . '/index.php'` (front controller principal), nunca en public/install/index.php. public/index.php (lineas 52-59) redirige a `/install/` cuando no esta instalado, creando en la practica un callejon sin salida (loop/redir o 404 del enrutador principal) | La instalacion documentada con `php -S` no puede ejecutarse; inconsistencia funcional Apache vs servidor embebido (bajo Apache, `/install/` pasa directamente al instalador gracias a public/.htaccess lineas 20-21). Sin consecuencia de seguridad directa (no es una via de bypass: es inalcanzable, no accesible) | BAJA (robustez) |
| bootstrap/autoload.php | 55-70 | El archivo no tiene guarda contra inclusion directa (`defined`/exit) y ademas registra el autoloader PSR-4 dos veces (lineas 31-46 como respaldo condicional y 55-70 incondicional, duplicado inofensivo). Si el docroot apunta a la raiz del proyecto, `GET /bootstrap/autoload.php` lo EJECUTA (el .htaccess raiz que deberia negarlo es invalido, ver hallazgo 1) | La ejecucion directa solo registra autoloaders y requiere `app/Core/helpers.php` (linea 49) y `app/Core/Exceptions.php` (linea 53): no produce salida sensible por si misma, pero confirma ejecucion de PHP fuera de public/ en ese despliegue y puede revelar rutas via errores fatales con display_errors activo | BAJA (condicionada al despliegue) |

Verificacion de diseno CORRECTO (sin hallazgo): acceso al instalador tras la instalacion.

- public/.htaccess lineas 20-21 eximen `/install/` del front controller, por lo que TODAS las vias convergen en public/install/index.php.
- public/install/index.php se auto-bloquea al finalizar: crea `install.lock` con chmod 0600 ANTES de cualquier otra cosa (lineas 1185-1188), se auto-renombra a `public/install_disabled` (linea 1194) y, al inicio de cada ejecucion, `if (is_file(RUTA_LOCK))` muestra "Sistema ya instalado" y hace `exit` (lineas 1227-1234).
- Tras el renombre, el `.htaccess` viaja con la carpeta: `GET /install_disabled/` sirve index.php (DirectoryIndex) y vuelve a chocar con el check del lock (install.lock se creo antes del rename, dentro de la carpeta).
- public/install/.htaccess linea 26-28 niega `\.(lock|log|sql)$` (el propio install.lock no es descargable; `install.log` se escribe en la RAIZ del proyecto, fuera de public/, por lo que no es alcanzable por web).
- Riesgo residual (Info): la proteccion es de nivel PHP, no de servidor. Si un atacante obtiene acceso al sistema de archivos y borra `install.lock` (o si el rename fallo y el administrador ignora el aviso de renombrar manual), el instalador revive con todos sus pasos (conexion BD, migraciones, creacion de admin). El archivo bloqueado tiene 0600, lo que exige el mismo usuario/proceso del servidor.

## Analisis detallado por archivo JS

### app.js (nucleo del sistema)

Que hace: unica libreria global `window.CIG` con utilidades: `csrfToken`, `url` (resolucion contra meta base-url), `toast`, `confirmar` (dialogo accesible), `modal` (modales estaticos con foco y foco-trap), `cambiarTema` (localStorage + POST silencioso `/perfil/tema`), `formatoMoneda`, `debounce`, `botonCargando`, y el wrapper `CIG.fetch` que agrega `X-CSRF-Token` a todas las peticiones.

Sinks y analisis:

- Lineas 30-34 `escapeHtml()`: implementacion segura por `textContent` -> `innerHTML` (no escapa comillas, pero sus consumidores colocan los valores en contenido de elementos).
- Lineas 108/117 `innerHTML = svgIcono(...)`: SVG literal constante (`TRAZOS_JS`, lineas 47-52; clase siempre `'icono-chica'`). SEGURO.
- Lineas 236-248 `CIG.confirmar`: unico template HTML con interpolacion del archivo. `mensaje`, `titulo`, `textoAceptar`, `textoCancelar` pasan por `escapeHtml`. Excepcion: `opciones.claseAceptar` (linea 246) se interpela en el atributo `class` SIN escape; hoy ninguna llamada lo pasa (verificado: pos.js:1194 y paginas.js:493 no usan el tercer argumento de opciones mas alla del mensaje). CLASIFICACION: SEGURO con inyeccion latente; recomendacion: aplicar `escapeHtml` o una lista blanca de clases.
- Lineas 701/715 `botonCargando`: captura y restaura `boton.innerHTML` del DOM; los botones afectados ("Guardar" del CRUD, "Cobrar", "Generar") tienen markup estatico de vista. SEGURO.
- Lineas 474-487 `aplicarHojaTema`: tema validado (lineas 466-472) + `encodeURIComponent`. SEGURO.
- `CIG.fetch` (lineas 152-218): `X-CSRF-Token` global desde meta, `same-origin`, JSON via `JSON.stringify`; parseo de respuesta con try/catch y errores expuestos como `error.error` -> `CIG.toast` (textContent, linea 111).
- Timers con referencias de funcion (lineas 124, 130, 685). Sin eval/Function/document.write. `selectorSeguro` (lineas 41-43) escapa `\` y `"` correctamente para su uso en selectores de atributo entrecomillados; sus argumentos son ids literales del sistema.

Veredicto: SEGURO. Un punto de endurecimiento (claseAceptar, linea 246).

### pos.js (punto de venta)

Que hace: consume `GET /api/pos/catalogo`, `POST /api/promociones/vista-previa`, `GET /api/clientes?buscar=`, `GET /api/mesas`, `POST /api/ventas`; aritmetica en centavos enteros.

Sinks y analisis:

- 11 usos de `innerHTML`, todos `= ''` (lineas 161, 185, 219, 287, 554, 744, 777, 818, 929, 1077, 1151): limpieza antes de reconstruir con `createElement`.
- TODO el contenido dinamico (nombres de productos/variantes/modificadores del catalogo, nombres y telefonos de clientes - potencialmente controlables por usuarios finales -, etiquetas de mesas, promociones, pagos, recibo con `numero_venta`/`puntos_ganados`/`pedido_id`, notas escritas por el cajero) se pinta con el helper `nodo()` (lineas 116-125: `createElement` + `className` + `textContent`) o con `setAttribute` (lineas 251, 262, 591, 595, 602, 826, 952), que no interpretan HTML.
- Unica construccion de URL con dato del usuario: linea 784, con `encodeURIComponent`.
- `confirmarCobro` (lineas 1018-1071): errores 422 del servidor se muestran con `contenedor.textContent = primera` (linea 1014) - SEGURO incluso con mensajes de servidor.
- `pintarRecibo` (lineas 1075-1129): todo por `nodo()` con textContent.

Veredicto: SEGURO. Cero hallazgos.

### kds.js (pantalla de cocina)

Que hace: polling de `GET /api/pedidos?por_pagina=100` cada 15 s (lineas 72, 347) y `POST /api/pedidos/{id}/transicion`; reparte pedidos por columnas de estado segun rol leido de `#kds-raiz[data-rol]` (lineas 330-331).

Sinks y analisis:

- Unico `innerHTML`: linea 145, `= ''` (limpieza).
- `tarjetaPedido` (lineas 197-259): `nombre_cliente`, `direccion_entrega`, `numero_pedido`, `canal`, `modalidad`, horas, `items[].nombre_producto`, `items[].notas` e `instrucciones_especiales` - todos con el helper `nodo()` (lineas 52-61) que asigna `textContent`; `tarjeta.dataset.modalidad`/`dataset.id` (lineas 199-200) no interpretan HTML.
- URL de transicion: linea 289, `encodeURIComponent(String(pedido.id))`.
- Timers (lineas 347-348) con referencias de funcion.
- `raiz.dataset.rol` (linea 331) se usa unicamente en comparaciones de rol (lineas 265-266); no alimenta ningun sink.

Veredicto: SEGURO. Cero hallazgos.

### paginas.js (motor CRUD declarativo y tabla de solo lectura)

Que hace: `CIG.crud(montaje, config)` genera filtros, tabla, paginacion, modal de formulario y acciones; `CIG.tablaDatos` tablas de solo lectura; `CIG.formatoFecha`/`formatoFechaHora`.

Sinks y analisis:

- `innerHTML` con literales SVG constantes: lineas 170 (estado vacio), 392 (lapiz "Editar"), 406 (bote "Eliminar"), 535 (cerrar modal). SEGURO.
- `innerHTML = ''`: lineas 331, 352, 446, 688, 804.
- Celdas: `nodoCelda` (lineas 110-138) devuelve `document.createTextNode` o `span.textContent` con clase validada contra `VARIANTES_INSIGNIA` (lineas 107, 114-116). Errores 422 del servidor: `mostrarErrores` (lineas 716-732) usa `par.error.textContent = texto`. Mensaje de error de carga: `filaVacia` con `p.textContent = mensaje` (linea 172). Todo SEGURO.
- Eliminacion: `config.eliminar.replace('{id}', encodeURIComponent(String(fila.id)))` (linea 497); el mensaje con el nombre del registro (controlable) pasa a `CIG.confirmar` que lo escapa (app.js:242).
- `escapeHtml` (lineas 46-50) esta definido sin uso en este archivo (muerto, inofensivo).
- `accion.clase` (linea 423) se asigna via `className` (no interpreta HTML); las configs por pagina viven en las vistas, fuera de alcance.

Veredicto: SEGURO. Cero hallazgos.

### reportes.js (generacion y descarga de reportes)

Que hace: consume `GET/POST /api/reportes`, `GET /api/reportes/tipos`, `GET /api/reportes/{id}`, `GET /api/reportes/{id}/descargar` (blob con hash `X-Integrity-SHA256`).

Sinks y analisis:

- 11 usos de `innerHTML`, todos `= ''` (lineas 61, 80, 102, 152, 230, 250, 287, 346, 428, 432, 468).
- Historial (lineas 297-341) y detalle (lineas 426-472): todo via helper `nodo()` con `textContent`; los `parametros` del detalle son un JSON string del servidor que se parsea con try/catch (lineas 447-452) y se pinta por textContent (linea 457). `nombreDesdeDisposition` (lineas 385-391) extrae el filename de Content-Disposition solo para el atributo `download` (linea 411). `enlace.href` recibe exclusivamente `URL.createObjectURL(blob)` (lineas 408-409): no es posible un `javascript:` ni una redireccion de URL.
- Paginacion: `enlaceNodo.href = '#'` literal (linea 362) con `preventDefault`.
- `hash` de integridad: se muestra por `CIG.toast` (textContent) y `recorte.title = hash` (propiedad title, no HTML).
- Descarga con fetch nativo incluyendo `X-CSRF-Token` (lineas 395-397).
- Timer (linea 415) con referencia de funcion.

Veredicto: SEGURO. Cero hallazgos.

### qrcode.js (libreria de terceros qrcode-generator v1.5.0, MIT)

Que hace: generacion de codigos QR; el sistema la usa para el QR de configuracion MFA en el perfil (`window.qrcode(typeNumber, errorCorrectionLevel)`, encabezado lineas 17-23).

Sinks y analisis:

- Tres funciones que devuelven strings de markup: `createTableTag` (lineas 479-517: solo interpola `cellSize`/`margin` numericos y colores booleanos), `createSvgTag` (lineas 519-579) y `createImgTag` (lineas 601-627).
- En `createSvgTag`, las unicas interpolaciones de texto (`alt`, `title`, y sus ids) pasan por `escapeXml()` (definido lineas 629-642, aplicado en lineas 555-561), que escapa `<`, `>`, `&`, `"` - suficiente para atributos delimitados por comillas dobles como los que genera. En `createImgTag`, `alt` tambien se escapa (lineas 619-623).
- El contenido del QR (`addData`, linea 410-435) se codifica a modulos binarios del bitmap; NUNCA aparece en el markup de salida. Un payload malicioso (p. ej. otpauth con `<script>`) solo altera el patron de puntos.
- Consumo real verificado (views/pages/perfil.php:333-348): `qr.addData(uri); qr.make(); contenedor.innerHTML = qr.createSvgTag(4, 2);` sin alt/title dinamicos. SEGURO.
- Nota de version: libreria copiada integra, sin parches locales visibles; no se detectaron sinks ocultos ni codigo agregado al upstream visible.

Veredicto: SEGURO. Cero hallazgos.

## Conclusion

CERO hallazgos de DOM XSS confirmados y CERO probables en los seis archivos JavaScript del alcance. La evidencia de la verificacion es exhaustiva y reproducible: (1) inventario completo de `innerHTML`/`outerHTML`/`insertAdjacentHTML`/`document.write`/`eval`/`new Function`/timers-con-string/`insertRow` mediante grep sobre los seis archivos; (2) rastreo de cada ocurrencia de `innerHTML` a su fuente (todas son limpieza `= ''` o literales SVG/constantes internas); (3) verificacion de que todas las fuentes controlables por usuarios finales (nombres de clientes, notas e instrucciones de pedidos, nombres de productos, parametros de reportes, mensajes de error del servidor) llegan exclusivamente a `textContent`/`createTextNode`/`setAttribute`; (4) verificacion de que las URL con datos de usuario usan `encodeURIComponent` y de que no existe ningun `href="javascript:"` ni atributo `onclick` generado; (5) un unico punto de inyeccion latente sin fuente explotable hoy (`claseAceptar` en app.js:246, sin ninguna llamada que lo provea de datos externos).

La capa de configuracion de servidor es el punto debil del conjunto. El hallazgo mas serio es el .htaccess de la raiz del proyecto: su bloque `<DirectoryMatch>` es invalido en contexto .htaccess (invalida el archivo completo y provoca 500) y su regex, ademas, no podria coincidir jamas con rutas absolutas; en consecuencia, la proteccion de `app/`, `config/`, `database/`, `views/`, `tests/`, `docs/` y `bootstrap/` que declara NO existe, y la lista omite de todos modos `vendor/`, `coverage/` y `download/`. En despliegues correctos (docroot = `public/`) el archivo es inerte y el riesgo no se materializa; en despliegues con docroot en la raiz, la exposicion es total (incluido `bootstrap/autoload.php` ejecutable directamente y `config/database.php` con credenciales). El router del servidor embebido carece de contencion de rutas contra path traversal y, bajo `php -S`, ademas deja el instalador inalcanzable; su uso esta declarado como exclusivo de desarrollo. El .htaccess de public/ acierta con tres cabeceras de seguridad (nosniff, XFO DENY, Referrer-Policy) pero omite una Content-Security-Policy - la principal mitigacion de XSS a nivel de navegador - y `Options -Indexes`. El instalador, por su parte, implementa correctamente su auto-bloqueo (install.lock 0600 + autorrenombre + verificacion en cada ejecucion), y todas las vias de acceso convergen en esa verificacion; el .htaccess de install/ niega la descarga del lock y el log se escribe fuera del docroot publico.

Recomendaciones prioritarias, en orden: (1) eliminar o reescribir el .htaccess raiz - la unica solucion correcta es apuntar el docroot a `public/` y, si se requieren denegaciones adicionales, definirlas en el vhost con regex sobre rutas absolutas incluyendo `vendor/` y `coverage/`; (2) anadir una CSP (minimo `default-src 'self'`) en public/.htaccess junto con `Options -Indexes`; (3) aplicar contencion `realpath` en public/router.php; (4) escapar o lista-blanquear `claseAceptar` en app.js:246 como endurecimiento del unico sink latente.

Metodologia reproducible (comandos ejecutados desde /home/z/projects/CIG-RESTAURANT/work/cig-restaurant-0.1.0/):

- Inventario de sinks JS: `grep -n -E "innerHTML|outerHTML|insertAdjacentHTML|document\.write|eval\(|new Function|javascript:|\.onclick|onclick=" public/assets/js/{app,pos,kds,paginas,reportes,qrcode}.js`
- Timers y fuentes: `grep -n -E "setTimeout|setInterval"` y `grep -n -E "location|URLSearchParams|document\.URL|\.search|\.hash"` sobre los mismos archivos.
- Data-attributes/JSON: `grep -n -E "dataset|JSON.parse"` sobre los mismos archivos.
- Sinks residuales: `grep -rn -E "insertRow|insertCell|srcdoc|\.append\(|outerHTML" public/assets/js/*.js` (sin resultados).
- Llamadas a CIG.confirmar/claseAceptar: `grep -rn "CIG.confirmar\|claseAceptar" public/assets/js/`.
- Estructura y directorios sensibles: `ls -la` de la raiz, `ls public/`, `ls -a public/install/`, `ls download/ coverage/ database/ config/`.
- Soporte de configuracion: lectura de `public/index.php` (lineas 52-59), `public/install/index.php` (lineas 42-47, 1164-1234), `views/pages/perfil.php` (lineas 333-348).
- Limitacion declarada: PHP CLI no esta disponible en el sandbox de auditoria (`which php` sin resultado), por lo que el comportamiento exacto del servidor embebido ante `GET /../<archivo>` con router.php no se comprobo empiricamente; la clasificacion del hallazgo correspondiente refleja esa incertidumbre y se limita al alcance documentado del propio archivo (desarrollo/E2E).
