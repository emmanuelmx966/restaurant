# Informe XSS - Vistas

Fecha de auditoria: 2026-12-31
Alcance declarado: /home/z/projects/CIG-RESTAURANT/work/cig-restaurant-0.1.0/views/ (pages/, components/, layouts/), helpers de escape en app/Core/helpers.php.
Metodo: lectura completa de las 31 plantillas (7,016 lineas) + barrido automatizado (grep) de echo/print, bloques `<?= ?>`, interpolacion `{$var}`, concatenacion en cadenas HTML, atributos (href, src, value, action, data-*, title, placeholder), superglobales y json_encode, seguida de verificacion manual linea por linea de cada coincidencia.

## Resumen

- Plantillas revisadas: 31 en total (21 en views/pages/, 9 en views/components/, 1 en views/layouts/). Las 31 leidas al 100%.
- Funcion de escape: `Cig\Core\e()` (app/Core/helpers.php, lineas 27-33): `htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8')`. Correcta para contexto de texto HTML y de atributos con comillas (ENT_QUOTES neutraliza tanto `'` como `"`). No existe ninguna funcion `h()` en el proyecto (solo `e()`); cualquier documentacion que mencione `h()` esta desactualizada.
- Puntos de salida dinamicos revisados: 177 bloques `<?= ?>` en views/ (cada uno catalogado), de los cuales 72 usan `e()` directo y 105 no lo usan directo pero fueron verificados uno a uno. Ademas se verificaron los serializadores de HTML de los componentes (cig_atributos_campo, cig_etiqueta_campo, cig_ayuda_campo, cig_error_campo, cig_insignia, cig_icono, csrf_field, cig_paginacion) y los 23 puntos de include de components/modal.php.
- Hallazgos confirmados: 0 (CERO hallazgos XSS confirmados).
- Falsos positivos analizados y descartados: 105 puntos de salida sin `e()` directo, agrupados en 8 categorias (detalle con razon de descarte mas abajo). Ninguno corresponde a dato de BD/controlador imprimido sin escape.
- No existe ningun `echo`/`print` de una variable cruda en views/ (unico `print` del arbol: `@media print` en pages/pos.php:671, regla CSS).
- No existe interpolacion `{$var}` en cadenas HTML (0 coincidencias) ni `json_encode` en vistas (0 coincidencias).
- Superglobales: `$_GET`, `$_POST`, `$_REQUEST`, `$_COOKIE` no se usan en ninguna vista. `$_SERVER` aparece una sola vez (components/sidebar.php:74) y nunca se imprime. `$_SESSION` no se imprime directamente (el flash se lee con `flash()` y se imprime escapado, ver abajo).

## Hallazgos confirmados

CERO hallazgos XSS confirmados.

| Archivo | Linea | Codigo vulnerable | Variable/Dato | Razon de riesgo | Severidad sugerida |
|---|---|---|---|---|---|
| Ninguno | - | - | - | - | - |

Verificaciones realizadas que sustentan la declaracion de cero hallazgos:

1. Barrido de `echo`/`print` con variables: 0 coincidencias en views/ (solo la regla CSS `@media print` de pages/pos.php:671).
2. Los 177 bloques `<?= ?>` revisados individualmente: 72 con `e()` directo; 105 sin `e()` directo clasificados y descartados (seccion de falsos positivos).
3. Atributos con variables: todos escapados. Ejemplos verificables:
   - `href="<?= e($href) ?>"` components/sidebar.php:115; `href="<?= e(base_url('/perfil')) ?>"` components/header.php:87; `action="<?= e(base_url('/logout')) ?>"` components/header.php:91; `action="<?= e(base_url('/login')) ?>"` pages/login.php:62; `href="<?= e(base_url($ruta)) ?>"` pages/dashboard.php:143; `href="<?= e(base_url('/caja')) ?>"` pages/pos.php:61.
   - `href="<?= e(asset_url('css/' . $tema . '.css')) ?>"`, `src="<?= e(asset_url('js/app.js')) ?>"` layouts/base.php:61-65; `src="<?= e(asset_url('js/paginas.js')) ?>"` (todas las paginas CRUD); `src="<?= e(asset_url('js/kds.js')) ?>"` pages/kds.php:268; `src="<?= e(asset_url('js/pos.js')) ?>"` pages/pos.php:707; `src="<?= e(asset_url('js/reportes.js')) ?>"` pages/reportes.php:162.
   - `data-tema="<?= e($tema) ?>"` layouts/base.php:54; `content="<?= e(csrf_token()) ?>"` layouts/base.php:58; `content="<?= e(base_url('/')) ?>"` layouts/base.php:59; `<title><?= e($tituloDocumento) ?></title>` layouts/base.php:60.
   - `data-rol="<?= e($rol) ?>"` pages/reportes.php:40, pages/kds.php:40, pages/pos.php:41.
   - `data-kpi="<?= e($claveValor) ?>"` / `data-kpi="<?= e($claveDetalle) ?>"` pages/dashboard.php:72, 77, 79; `data-kpi-tarjeta="<?= e($claveValor) ?>"` pages/dashboard.php:72.
   - `data-modal="<?= e($id) ?>"`, `aria-labelledby="<?= e($id) ?>-titulo"`, `id="<?= e($id) ?>-titulo"`, `<?= e($titulo) ?>` components/modal.php:42-47.
   - `value="<?= e($clave) ?>"` components/header.php:69; `value="<?= e($zona) ?>"` pages/configuracion.php:69 (datalist de zonas horarias de PHP); `value="<?= e($clave) ?>"` pages/configuracion.php:122 y pages/perfil.php:123; clases con dato: `tema-muestra-<?= e($clave) ?>"` pages/configuracion.php:124 y pages/perfil.php:125.
   - `id="' . e($id) . '"` components/table.php:46; celdas `e((string) ($fila[$columna['clave']] ?? ''))` components/table.php:77; `e($columna['etiqueta'])` components/table.php:54; `e($vacio)` components/table.php:68; `e($caption)` components/table.php:48.
4. Bloques `<script>` que interpolan PHP: unicamente booleanos convertidos a literales (`<?= $puedeEscribir ? 'true' : 'false' ?>`), 19 casos, todos listados en falsos positivos. Ninguna otra interpolacion PHP dentro de JavaScript.
5. Campos `value=` de formularios: se repueblan exclusivamente via `cig_campo`/`cig_campo_select`/`cig_campo_textarea`, cuyos atributos serializa `cig_atributos_campo()` escapando cada valor con `e()` (components/form.php:49) y saneando el nombre del atributo con `preg_replace('/[^a-zA-Z0-9_:.-]/', '')` (components/form.php:41). El caso de repoblacion con dato de peticion es `$email` en pages/login.php:39 + 65-78, que pasa por esa via escapada. No hay ningun `value=` impreso directamente con `$_SESSION` o flash.
6. Mensajes flash de sesion: pages/login.php:38 lee `flash()`; su impresion es `<?= e((string) $error['mensaje']) ?>` (pages/login.php:58) y la clase de alerta usa `e($tipoAlerta)` con lista blanca previa (pages/login.php:42-45).
7. URLs construidas con variables: `base_url()` siempre impresa dentro de `e()`; la unica construccion de URL con variable de BD es `asset_url('css/' . $tema . '.css')` (layouts/base.php:61), analizada en falsos positivos; la paginacion escapa la URL completa dentro de su closure (components/pagination.php:40-43).
8. Serializadores internos de componentes verificados: cig_atributos_campo (form.php:34-52), cig_id_campo (form.php:57-61), cig_etiqueta_campo (form.php:66-74), cig_describedby_campo (form.php:79-89), cig_ayuda_campo (form.php:94-100), cig_error_campo (form.php:105-115), cig_campo (form.php:130-165), cig_campo_select (form.php:180-225, options escapadas en 201-202), cig_campo_textarea (form.php:239-273, contenido escapado en 269), cig_insignia (badge.php:33-39), cig_icono (iconos.php:34-86), csrf_field (helpers.php:80-86, token escapado), cig_paginacion (pagination.php:34-104).
9. `$_GET`/`$_POST`/`$_SERVER`/`$_SESSION`/`$_REQUEST`/`$_COOKIE` en vistas: unica coincidencia `$_SERVER['REQUEST_URI']` en components/sidebar.php:74, usada solo para comparacion, nunca impresa (ver falsos positivos).

## Falsos positivos analizados (con razon de descarte)

Categoria 1. Ternarios que imprimen literales fijos (no datos). Verificados uno a uno:
- components/header.php:69 `<?= $clave === $tema ? ' selected' : '' ?>` (el `value="<?= e($clave) ?>"` de la misma linea si va escapado; el ternario solo emite la cadena fija ` selected`).
- pages/perfil.php:124 `<?= $clave === $tema ? ' checked' : '' ?>`.
- pages/perfil.php:147 `<?= $politicaRolMfa ? '' : ' oculto' ?>`.
- components/sidebar.php:114 `<?= $esActiva ? ' sidebar-enlace-activo' : '' ?>` y sidebar.php:115 `<?= $esActiva ? ' aria-current="page"' : '' ?>`.
- layouts/base.php:68 `<?= $usuario !== null ? ' data-autenticado="1"' : '' ?>`.
- pages/caja.php:50 `class="<?= $puedeEscribir ? '' : 'oculto' ?>"`.
- pages/reportes.php:81 `class="tarjeta <?= $puedeGenerar ? '' : 'reportes-historial-completo' ?>"`.
- pages/turnos.php:57, 65, 69 `<?= $puedeEscribir ? '' : ' disabled' ?>`.
- pages/configuracion.php:62, 66, 75, 82, 86, 90, 94, 98, 103, 123 `<?= $habilitado ? '' : ' disabled' ?>`.
- components/modal.php:44 `<?= $claseTamanio ?>`, donde `$claseTamanio` vale `''` o `' modal-' . e($tamanio)` (modal.php:40). Escape ya aplicado.
- components/table.php:53 y 76 `<?= ($columna['alineacion'] ?? '') === 'derecha' ? ' class="alineacion-derecha"' : '' ?>`.
Descarte: la condicion decide entre cadenas fijas del codigo; ninguna variable viaja a la salida.

Categoria 2. Booleanos PHP interpolados en bloques `<script>` como literales `true`/`false` (19 casos): pages/mesas.php:104, pages/inventario.php:150, pages/usuarios.php:80, pages/compras.php:133, pages/empleados.php:94, pages/proveedores.php:65, pages/caja.php:150, pages/reservaciones.php:56, pages/catalogo.php:116, pages/turnos.php:100, pages/promociones.php:77, pages/ventas.php:77 (`$puedeAnular`), pages/configuracion.php:156 (`$habilitado`), pages/clientes.php:82, pages/pedidos.php:188 (`$puedeEscribir`) y 189 (`$esCocina`).
Descarte: un booleano PHP no puede contener caracteres; el ternario emite exactamente `true` o `false`.

Categoria 3. HTML crudo por diseño en el layout: layouts/base.php:80 `<?= $contenido ?>`.
Descarte: `$contenido` es el buffer de salida de la plantilla hija ya renderizada (app/Core/View/View.php:49-56: `render()` ejecuta `partial()` de la hija y pasa el resultado como `content`). Es el patron estandar de layout; no es dato de usuario sino HTML producido por las propias plantillas (todas ya auditadas).

Categoria 4. HTML crudo por diseño en el modal: components/modal.php:54 `<?= $cuerpoHtml ?>` y modal.php:58 `<?= $accionesHtml ?>` (documentado en el propio archivo, lineas 33-36: "ya formado por el llamador").
Descarte: se verificaron los 23 puntos de include de components/modal.php desde pages/: mesas.php:87, inventario.php:101/121/139, usuarios.php:69, compras.php:77/84/96/122, empleados.php:83, proveedores.php:54, caja.php:111/133/139, catalogo.php:105, promociones.php:55/66, ventas.php:53/66, clientes.php:54/71, pedidos.php:164/177. En los 23 casos `$cuerpoHtml` y `$accionesHtml` son literales de cadena estaticos definidos en la misma pagina (formularios con ids fijos, botones con texto fijo, divs contenedores vacios); la unica logica dinamica es un booleano (`$puedeEscribir`/`$puedeAnular`) que decide concatenar o no un boton literal estatico. Ninguna interpolacion de datos de BD, sesion o peticion. Advertencia de mantenimiento (no hallazgo): todo llamador futuro de modal.php debe escapar por su cuenta cualquier dato que meta en `$cuerpoHtml`/`$accionesHtml`.

Categoria 5. Closure de acciones de tabla: components/table.php:83 `<?= (string) $acciones($fila) ?>` (el componente delega el HTML de la celda de acciones a un closure). Las celdas de datos normales si se escapan (table.php:77).
Descarte: grep en todo el proyecto (app/ y views/): components/table.php no tiene ningun include ni llamada; el componente esta sin uso (las tablas de las paginas se renderizan del lado cliente con CIG.tablaDatos). Hoy no existe ruta de inyeccion. Riesgo latente (no confirmado): si en el futuro un llamador construye acciones con campos de BD sin `e()`, ahi si habria XSS; conviene documentar esa obligacion junto al componente.

Categoria 6. Entero impreso: components/table.php:65 `<td colspan="<?= (string) $totalColumnas ?>">`, donde `$totalColumnas = count($columnas) + ($acciones !== null ? 1 : 0)` (table.php:42-43).
Descarte: entero derivado de un conteo; ningun dato externo.

Categoria 7. Superglobal sin impresion: components/sidebar.php:74 `$rutaActual = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/';`.
Descarte: el valor (controlable por el cliente via URL) se usa unicamente para comparacion de strings en sidebar.php:111 (`$esActiva = rtrim($rutaHref, '/') === $rutaActualNormalizada;`) y decidir la clase/aria fija del enlace activo (sidebar.php:114-115, categoria 1). Nunca se imprime ni se inserta en HTML. No es sumidero.

Categoria 8. URL de tema con dato de BD: layouts/base.php:61 `href="<?= e(asset_url('css/' . $tema . '.css')) ?>"` y layouts/base.php:54 `data-tema="<?= e($tema) ?>"` (`$tema` es preferencia persistida en la tabla usuarios).
Descarte triple:
(a) la salida completa del atributo va envuelta en `e()`, asi que no hay ruptura de comillas ni inyeccion de atributos;
(b) el valor se valida contra lista blanca al persistirse: app/Auth/AuthService.php:149 (`if (!array_key_exists($tema, $disponibles))`) y app/Modules/Configuracion/ConfiguracionController.php:285-288 (rechaza temas fuera de config/themes.php, que solo define `theme-light`, `theme-dark`, `theme-corporate`);
(c) aunque el valor fuera arbitrario, `asset_url()` antepone `/assets/css/` y sufija `.css`, de modo que el resultado siempre es una ruta relativa del propio origen; no puede formarse un esquema `javascript:`.
Lo mismo aplica a components/header.php:69 y pages/perfil.php:123-125 (uso del tema escapado dentro de `e()`).

Categorias complementarias ya verificadas (equivalentes a falso positivo):
- `cig_icono()` (53 llamadas en views/): el nombre se resuelve contra un catalogo fijo interno (components/iconos.php:36-79, con fallback a un circulo si no existe) y la clase se escapa (iconos.php:82). Entrada no controlable por datos.
- `cig_insignia()` (4 llamadas: components/header.php:82, pages/perfil.php:91, 143): texto y tipo escapados (components/badge.php:38) y tipo ademas filtrado por lista blanca (badge.php:35-36).
- `cig_campo`/`cig_campo_select`/`cig_campo_textarea` (9 llamadas: pages/login.php:65, 80, 91; pages/perfil.php:187, 217, 231): todos los atributos, etiquetas, ayudas, errores, opciones y contenidos escapados dentro de components/form.php (lineas 49, 72-73, 88, 99, 111-113, 201-202, 269).
- `csrf_field()` (2 llamadas: pages/login.php:63, components/header.php:92): token escapado con `e()` en app/Core/helpers.php:84.
- `cig_paginacion()` (components/pagination.php): el closure `$enlace` (lineas 40-43) devuelve `e($baseRuta . $separador . 'pagina=' . $destino)`; los numeros de pagina son enteros acotados (lineas 36-38) y los textos informativos escapados (lineas 47-48, 77, 80-81). Componente sin llamadores actuales en el proyecto, pero correcto si se usa.
- pages/dashboard.php:62 `e($fechaHoy)`: construida con `date()` y arrays literales (dashboard.php:34-38). dashboard.php:72-79: claves data-kpi provenientes del array literal `$kpis` (dashboard.php:50-57), escapadas ademas con `e()`. dashboard.php:143: rutas del array literal `$accesosRapidos` (dashboard.php:41-48), escapadas con `e()` dentro de `base_url()`.
- pages/perfil.php:105-107: `<?= $ultimoAcceso !== null && $ultimoAcceso !== '' ? e(format_datetime_es($ultimoAcceso)) : 'Sin registro' ?>`: el dato de BD se imprime con `e()`; la alternativa es un literal.
- pages/login.php:56: `alerta-<?= e($tipoAlerta) ?>` con lista blanca en login.php:42-45.

## Conclusion

CERO hallazgos XSS confirmados en las 31 plantillas PHP de views/.

La regla del proyecto ("toda salida dinamica se escapa con e()") se cumple en el 100% de los 177 puntos de salida identificados: 72 con `e()` directo y 105 restantes cubiertos por helpers que escapan internamente, literales fijos, HTML estatico por diseño, enteros o valores de lista blanca. No hay impresion directa de `$_GET`/`$_POST`/`$_SERVER`/`$_SESSION` sin escape, ni interpolaciones de variables PHP dentro de bloques `<script>` mas alla de booleanos a literales, ni URLs o atributos construidos con datos sin pasar por `e()`.

Observaciones y recomendaciones (no son hallazgos):
1. Puntos de HTML crudo por diseño: components/modal.php:54 y 58, y components/table.php:83. Hoy inofensivos (todos los llamadores actuales pasan HTML estatico; table.php ni siquiera tiene llamadores), pero cualquier uso futuro que inserte datos de BD ahi produciria XSS. Recomendacion: documentar en la cabecera de ambos componentes la obligacion de escapar en el lado del llamador, o cambiar el contrato para que el componente reciba datos y los escape.
2. El renderizado real de los datos de BD ocurre del lado cliente, no en las plantillas PHP: las vistas delegan las tablas y CRUD a CIG.crud / CIG.tablaDatos (public/assets/js/paginas.js, app.js, pos.js, kds.js, reportes.js; fuera del alcance declarado de esta auditoria). En el JS inline de las propias vistas se observo uso consistente de `textContent`/`createElement` para datos y `innerHTML` unicamente con literales estaticos (indicadores "Cargando..." y cascarones de formulario). Se recomienda como seguimiento una auditoria DOM-XSS de los archivos JS citados, donde la exposicion de datos de BD es efectivamente mayor.
3. El enunciado del alcance mencionaba un helper `h($var)`; no existe en el codebase. El unico helper de escape es `Cig\Core\e()` (app/Core/helpers.php:27-33). Conviene corregir cualquier documentacion interna que referencie `h()` para evitar confusión.
