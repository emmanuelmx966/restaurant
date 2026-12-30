# Informe SCA - Analisis de Dependencias contra OSV

**Proyecto:** cig/restaurant 0.1.0-beta (`/home/z/projects/CIG-RESTAURANT/work/cig-restaurant-0.1.0/`)
**Archivo de dependencias:** `composer.lock` (generado con `composer install`, plugin-api-version 2.11.0)
**Base de vulnerabilidades:** OSV (api.osv.dev), ecosistema Packagist
**Fecha de las consultas:** 2026-12-31
**Respuestas crudas verificables:** `/home/z/projects/CIG-RESTAURANT/work/agent-reports/osv-raw/` (54 archivos JSON)

---

## SBOM (paquetes instalados, nombre y version exacta)

El `composer.lock` contiene **27 paquetes, todos en la seccion `packages-dev`** (dependencias de desarrollo de PHPUnit). La seccion `packages` (dependencias de runtime) esta **VACIA**: el proyecto no tiene dependencias PHP de runtime de terceros.

Requisitos de plataforma declarados (no son paquetes, se listan por completitud del SBOM):
`php >= 8.1`, `ext-pdo`, `ext-bcmath`, `ext-mbstring`, `ext-openssl`, `ext-json`, `ext-ctype`.

| # | Paquete (Packagist) | Version exacta (composer.lock) | Tipo |
|---|---------------------|-------------------------------|------|
| 1 | myclabs/deep-copy | 1.14.0 | dev |
| 2 | nikic/php-parser | v5.10.0 | dev |
| 3 | phar-io/manifest | 2.0.4 | dev |
| 4 | phar-io/version | 3.2.1 | dev |
| 5 | phpunit/php-code-coverage | 11.0.12 | dev |
| 6 | phpunit/php-file-iterator | 5.1.1 | dev |
| 7 | phpunit/php-invoker | 5.0.1 | dev |
| 8 | phpunit/php-text-template | 4.0.1 | dev |
| 9 | phpunit/php-timer | 7.0.1 | dev |
| 10 | phpunit/phpunit | 11.5.58 | dev |
| 11 | sebastian/cli-parser | 3.0.2 | dev |
| 12 | sebastian/code-unit | 3.0.3 | dev |
| 13 | sebastian/code-unit-reverse-lookup | 4.0.1 | dev |
| 14 | sebastian/comparator | 6.3.3 | dev |
| 15 | sebastian/complexity | 4.0.1 | dev |
| 16 | sebastian/diff | 6.0.2 | dev |
| 17 | sebastian/environment | 7.2.1 | dev |
| 18 | sebastian/exporter | 6.3.2 | dev |
| 19 | sebastian/global-state | 7.0.2 | dev |
| 20 | sebastian/lines-of-code | 3.0.1 | dev |
| 21 | sebastian/object-enumerator | 6.0.1 | dev |
| 22 | sebastian/object-reflector | 4.0.1 | dev |
| 23 | sebastian/recursion-context | 6.0.3 | dev |
| 24 | sebastian/type | 5.1.3 | dev |
| 25 | sebastian/version | 5.0.2 | dev |
| 26 | staabm/side-effects-detector | 1.0.6 | dev |
| 27 | theseer/tokenizer | 1.3.1 | dev |

Verificacion cruzada: `vendor/composer/installed.json` confirma las mismas 27 entradas y `phpunit/phpunit 11.5.58` instalado fisicamente en `vendor/`.

---

## Metodologia (API OSV, criterio de coincidencia de version)

**Endpoint consultado:** `POST https://api.osv.dev/v1/query` con `curl -sS -m 20`.

**Dos consultas por paquete (54 en total, todas con respuesta HTTP valida, 0 errores de API):**

1. **Consulta con version instalada** (coincidencia autoritativa del lado del servidor OSV):
   `{"package":{"ecosystem":"Packagist","name":"NOMBRE"},"version":"VERSION"}`
   Archivo guardado: `<vendor>_<paquete>.json` (la barra del nombre se sustituye por `_` para mantener un directorio plano; ej. `phpunit_phpunit.json`).
2. **Consulta sin version** (inventario completo de advisories conocidos del paquete, para documentar los rangos `introduced/fixed` y clasificar los advisories que NO afectan):
   `{"package":{"ecosystem":"Packagist","name":"NOMBRE"}}`
   Archivo guardado: `<vendor>_<paquete>.all.json`.

**Criterio de coincidencia de version (analisis de rango):**

- Un advisory afecta a la version instalada si existe un rango de tipo `ECOSYSTEM` tal que `introduced <= version_instalada < fixed`. Si `version_instalada >= fixed`, la version ya contiene el arreglo y se marca "NO AFECTA (instalada >= fixed)". Si `version_instalada < introduced`, la version es anterior al rango afectado y se marca "NO AFECTA (instalada < introduced)".
- Las comparaciones se realizaron programaticamente sobre las componentes numericas (x.y.z; el unico prefijo `v` fue `nikic/php-parser v5.10.0`, sin advisories en OSV, por lo que la ambiguedad de normalizacion no afecta el resultado).
- Todo resultado manual se contrasto con la respuesta del servidor OSV a la consulta CON version (matching oficial de OSV). Ambos metodos coinciden en el 100% de los casos.

**Sobre severidad:** la API OSV devuelve el vector CVSS en el campo `severity` (ej. `CVSS:3.1/AV:N/...`) y la etiqueta cualitativa en `database_specific.severity` (MODERATE / HIGH / CRITICAL). OSV NO devuelve la puntuacion numerica base para estos advisories; este informe cita los vectores y etiquetas exactos devueltos por la API y NO inventa puntuaciones numericas.

**Limitaciones:** ninguna consulta fallo (54/54 respuestas JSON validas; los paquetes sin advisories devuelven literalmente `{}`). El analisis es una foto de la base OSV a fecha 2026-12-31; advisories publicados despues no estan reflejados. El alcance es el ecosistema Packagist en OSV.

---

## Resultados por paquete

De los 27 paquetes del SBOM, **26 no tienen NINGUN advisory en OSV** (respuesta vacia `{}`, tanto en la consulta con version como en la consulta sin version). Solo `phpunit/phpunit` tiene advisories registrados (5), y **ninguno afecta a la version instalada 11.5.58**.

| Paquete | Version instalada | Advisory OSV | CVE(s) | CVSS | Afecta a la version instalada | Version con arreglo |
|---------|-------------------|--------------|--------|------|-------------------------------|---------------------|
| phpunit/phpunit | 11.5.58 | GHSA-9vw2-f4vp-x7gf | CVE-2026-119193 | CVSS:4.0/AV:L/AC:L/AT:P/PR:L/UI:P/VC:H/VI:H/VA:H/SC:N/SI:N/SA:N (MODERATE) | NO AFECTA (11.5.58 < introduced 13.4.0) | 13.4.4 |
| phpunit/phpunit | 11.5.58 | GHSA-mh6w-vxff-9wqp | (sin CVE asignado) | CVSS:3.1/AV:L/AC:L/PR:L/UI:N/S:U/C:H/I:H/A:H (HIGH) | NO AFECTA (fuera de rangos 12.5.21-12.5.22 y 13.1.5-13.1.6) | 12.5.22 / 13.1.6 |
| phpunit/phpunit | 11.5.58 | GHSA-qrr6-mg7r-m243 | CVE-2026-41570 | CVSS:3.1/AV:L/AC:L/PR:L/UI:N/S:U/C:H/I:H/A:H (HIGH) | NO AFECTA (fuera de rangos 12.5.21-12.5.22 y 13.1.5-13.1.6) | 12.5.22 / 13.1.6 |
| phpunit/phpunit | 11.5.58 | GHSA-r7c9-c69m-rph8 | CVE-2017-9841 | CVSS:3.1/AV:N/AC:L/PR:N/UI:N/S:U/C:H/I:H/A:H/E:H (CRITICAL) | NO AFECTA (11.5.58 >= fixed 5.6.3) | 4.8.28 / 5.6.3 |
| phpunit/phpunit | 11.5.58 | GHSA-vvj3-c3rp-c85p | CVE-2026-24765 | CVSS:3.1/AV:L/AC:L/PR:L/UI:N/S:U/C:H/I:H/A:H (HIGH) | NO AFECTA (11.5.58 >= fixed 11.5.50) | 8.5.52 / 9.6.33 / 10.5.62 / 11.5.50 / 12.5.8 |
| myclabs/deep-copy | 1.14.0 | Ninguno (OSV devuelve `{}`) | - | - | Sin advisories | - |
| nikic/php-parser | v5.10.0 | Ninguno (OSV devuelve `{}`) | - | - | Sin advisories | - |
| phar-io/manifest | 2.0.4 | Ninguno (OSV devuelve `{}`) | - | - | Sin advisories | - |
| phar-io/version | 3.2.1 | Ninguno (OSV devuelve `{}`) | - | - | Sin advisories | - |
| phpunit/php-code-coverage | 11.0.12 | Ninguno (OSV devuelve `{}`) | - | - | Sin advisories | - |
| phpunit/php-file-iterator | 5.1.1 | Ninguno (OSV devuelve `{}`) | - | - | Sin advisories | - |
| phpunit/php-invoker | 5.0.1 | Ninguno (OSV devuelve `{}`) | - | - | Sin advisories | - |
| phpunit/php-text-template | 4.0.1 | Ninguno (OSV devuelve `{}`) | - | - | Sin advisories | - |
| phpunit/php-timer | 7.0.1 | Ninguno (OSV devuelve `{}`) | - | - | Sin advisories | - |
| sebastian/cli-parser | 3.0.2 | Ninguno (OSV devuelve `{}`) | - | - | Sin advisories | - |
| sebastian/code-unit | 3.0.3 | Ninguno (OSV devuelve `{}`) | - | - | Sin advisories | - |
| sebastian/code-unit-reverse-lookup | 4.0.1 | Ninguno (OSV devuelve `{}`) | - | - | Sin advisories | - |
| sebastian/comparator | 6.3.3 | Ninguno (OSV devuelve `{}`) | - | - | Sin advisories | - |
| sebastian/complexity | 4.0.1 | Ninguno (OSV devuelve `{}`) | - | - | Sin advisories | - |
| sebastian/diff | 6.0.2 | Ninguno (OSV devuelve `{}`) | - | - | Sin advisories | - |
| sebastian/environment | 7.2.1 | Ninguno (OSV devuelve `{}`) | - | - | Sin advisories | - |
| sebastian/exporter | 6.3.2 | Ninguno (OSV devuelve `{}`) | - | - | Sin advisories | - |
| sebastian/global-state | 7.0.2 | Ninguno (OSV devuelve `{}`) | - | - | Sin advisories | - |
| sebastian/lines-of-code | 3.0.1 | Ninguno (OSV devuelve `{}`) | - | - | Sin advisories | - |
| sebastian/object-enumerator | 6.0.1 | Ninguno (OSV devuelve `{}`) | - | - | Sin advisories | - |
| sebastian/object-reflector | 4.0.1 | Ninguno (OSV devuelve `{}`) | - | - | Sin advisories | - |
| sebastian/recursion-context | 6.0.3 | Ninguno (OSV devuelve `{}`) | - | - | Sin advisories | - |
| sebastian/type | 5.1.3 | Ninguno (OSV devuelve `{}`) | - | - | Sin advisories | - |
| sebastian/version | 5.0.2 | Ninguno (OSV devuelve `{}`) | - | - | Sin advisories | - |
| staabm/side-effects-detector | 1.0.6 | Ninguno (OSV devuelve `{}`) | - | - | Sin advisories | - |
| theseer/tokenizer | 1.3.1 | Ninguno (OSV devuelve `{}`) | - | - | Sin advisories | - |

Ningun advisory quedo en la categoria "SIN RANGO CLARO": los 5 advisories de phpunit tienen rangos ECOSYSTEM explicitos.

### Detalle de los 5 advisories de phpunit/phpunit (datos textuales de la API)

Fuente verificable: `osv-raw/phpunit_phpunit.all.json` (consulta sin version). La consulta CON version 11.5.58 (`osv-raw/phpunit_phpunit.json`) devuelve `{}` (cero advisories), lo que confirma el matching oficial del servidor OSV.

**1. GHSA-9vw2-f4vp-x7gf**
- Aliases: CVE-2026-119193. Publicado por OSV: 2026-10-30.
- Summary: "PHPUnit vulnerable to code execution by other local users via shared temporary directory in PHPT code coverage handling".
- Severity: `CVSS:4.0/AV:L/AC:L/AT:P/PR:L/UI:P/VC:H/VI:H/VA:H/SC:N/SI:N/SA:N` (database_specific: MODERATE, CWE-379).
- Rango afectado (ECOSYSTEM): introduced 13.4.0, fixed 13.4.4 (versiones afectadas explicitas: 13.4.0, 13.4.1, 13.4.2, 13.4.3).
- EFIX: 13.4.4. Clasificacion: **NO AFECTA** (11.5.58 < 13.4.0; la rama 11.x no esta en el rango).

**2. GHSA-mh6w-vxff-9wqp**
- Aliases: ninguno (sin CVE asignado). Publicado por OSV: 2026-04-22.
- Summary: "PHPUnit: Argument injection via newline in PHP INI values forwarded to child processes".
- Severity: `CVSS:3.1/AV:L/AC:L/PR:L/UI:N/S:U/C:H/I:H/A:H` (database_specific: HIGH, CWE-88, CWE-93).
- Rangos afectados (ECOSYSTEM): [12.5.21, 12.5.22) y [13.1.5, 13.1.6) (version afectada explicita: 12.5.21 y 13.1.5).
- EFIX: 12.5.22 / 13.1.6. Clasificacion: **NO AFECTA** (11.5.58 esta fuera de ambos rangos).

**3. GHSA-qrr6-mg7r-m243**
- Aliases: CVE-2026-41570. Publicado por OSV: 2026-04-18 (NVD: 2026-05-08).
- Summary: "PHPUnit has Argument injection via newline in PHP INI values that are forwarded to child processes".
- Severity: `CVSS:3.1/AV:L/AC:L/PR:L/UI:N/S:U/C:H/I:H/A:H` (database_specific: HIGH, CWE-88, CWE-93).
- Rangos afectados (ECOSYSTEM): [12.5.21, 12.5.22) y [13.1.5, 13.1.6).
- EFIX: 12.5.22 / 13.1.6. Clasificacion: **NO AFECTA** (11.5.58 esta fuera de ambos rangos). Referencia: PR sebastianbergmann/phpunit#6592. Es el advisory original al que remite GHSA-mh6w-vxff-9wqp.

**4. GHSA-r7c9-c69m-rph8**
- Aliases: CVE-2017-9841. Publicado por OSV: 2022-03-26 (NVD: 2017-06-27).
- Summary: "Code Injection in PHPUnit" (inyeccion de codigo via eval-stdin.php, explotado masivamente en instalaciones PHPUnit expuestas en la web).
- Severity: `CVSS:3.1/AV:N/AC:L/PR:N/UI:N/S:U/C:H/I:H/A:H/E:H` (database_specific: CRITICAL, CWE-94).
- Rangos afectados (ECOSYSTEM): [4.8.19, 4.8.28) y [5.0.10, 5.6.3).
- EFIX: 4.8.28 / 5.6.3. Clasificacion: **NO AFECTA** (11.5.58 >= fixed 5.6.3).

**5. GHSA-vvj3-c3rp-c85p** (el mas proximo a la version instalada)
- Aliases: CVE-2026-24765. Publicado por OSV: 2026-01-27.
- Summary: "PHPUnit Vulnerable to Unsafe Deserialization in PHPT Code Coverage Handling".
- Severity: `CVSS:3.1/AV:L/AC:L/PR:L/UI:N/S:U/C:H/I:H/A:H` (database_specific: HIGH, CWE-502).
- Rangos afectados (ECOSYSTEM): [0, 8.5.52), [9.0.0, 9.6.33), [10.0.0, 10.5.62), **[11.0.0, 11.5.50)**, [12.0.0, 12.5.8).
- EFIX: 8.5.52 / 9.6.33 / 10.5.62 / **11.5.50** / 12.5.8. Clasificacion: **NO AFECTA (instalada >= fixed)**: la version instalada 11.5.58 pertenece a la rama 11.x del rango, pero es posterior al arreglo 11.5.50, por lo que ya contiene el parche.

---

## Advisories que NO afectan (con razon: rango de version)

Los 5 advisories conocidos para `phpunit/phpunit` NO afectan a la version instalada 11.5.58:

| Advisory | CVE | Rango(s) afectado(s) | Version instalada | Razon de no afectacion |
|----------|-----|----------------------|-------------------|------------------------|
| GHSA-9vw2-f4vp-x7gf | CVE-2026-119193 | [13.4.0, 13.4.4) | 11.5.58 | NO AFECTA (instalada < introduced 13.4.0; advisory exclusivo de la rama 13.x) |
| GHSA-mh6w-vxff-9wqp | (sin CVE) | [12.5.21, 12.5.22), [13.1.5, 13.1.6) | 11.5.58 | NO AFECTA (instalada < introduced; rangos exclusivos de ramas 12.x y 13.x) |
| GHSA-qrr6-mg7r-m243 | CVE-2026-41570 | [12.5.21, 12.5.22), [13.1.5, 13.1.6) | 11.5.58 | NO AFECTA (instalada < introduced; rangos exclusivos de ramas 12.x y 13.x) |
| GHSA-r7c9-c69m-rph8 | CVE-2017-9841 | [4.8.19, 4.8.28), [5.0.10, 5.6.3) | 11.5.58 | NO AFECTA (instalada >= fixed 5.6.3) |
| GHSA-vvj3-c3rp-c85p | CVE-2026-24765 | [11.0.0, 11.5.50) entre otros | 11.5.58 | NO AFECTA (instalada >= fixed 11.5.50; misma rama 11.x, ya parcheada) |

Corroboration del servidor OSV: la consulta `{"package":{"ecosystem":"Packagist","name":"phpunit/phpunit"},"version":"11.5.58"}` devuelve `{}` (cero advisories), consistente con el analisis manual de rangos anterior.

Los otros 26 paquetes no tienen advisories en OSV (ni aplicables ni no aplicables): respuesta vacia en las dos consultas.

---

## Resumen ejecutivo SCA

**CERO CVEs aplicables a las versiones instaladas.**

Conclusiones:

1. **Ninguna vulnerabilidad conocida en OSV afecta a las versiones instaladas del proyecto.** El unico paquete del SBOM con advisories registrados en OSV es `phpunit/phpunit`; sus 5 advisories (CVE-2017-9841, CVE-2026-24765, CVE-2026-41570, CVE-2026-119193 y GHSA-mh6w-vxff-9wqp sin CVE) tienen rangos que no incluyen la version 11.5.58. La version instalada ya contiene el arreglo del advisory mas cercano (CVE-2026-24765, fixed 11.5.50 < 11.5.58).
2. **Superficie de runtime de terceros: nula.** El `composer.lock` no tiene paquetes en la seccion `packages`; las 27 dependencias son herramientas de desarrollo (PHPUnit y su arbol de dependencias). Ningun codigo de terceros se despliega como dependencia de produccion, lo que reduce el riesgo SCA de produccion a cero paquetes.
3. **Exposicion contextual del dev-tooling:** aun siendo dependencias dev, los advisories mas recientes de PHPUnit (CVE-2026-24765, CWE-502 deserializacion insegura; CVE-2026-41570, CWE-88 inyeccion de argumentos) requieren vector local (AV:L) y ejecucion de la herramienta, por lo que el riesgo practico en el entorno de build/test es bajo y, en la version instalada, inexistente.

Recomendaciones:

- **Mantener** `phpunit/phpunit` en `>= 11.5.50` (instalado: 11.5.58). No se requiere actualizacion correctiva.
- **Restriccion de futura migracion:** si el proyecto migra a PHPUnit 12.x, fijar `>= 12.5.22` (cubre GHSA-vvj3 fixed 12.5.8 y GHSA-qrr6/mh6w fixed 12.5.22); si migra a 13.x, fijar `>= 13.4.4` (cubre GHSA-9vw2). La restriccion actual `^10.5 || ^11.0` del composer.json no permite saltar a 12.x/13.x, pero la rama `^10.5` admite versiones 10.5.0 a 10.5.61, que caen dentro del rango afectado por CVE-2026-24765 ([10.0.0, 10.5.62)); conviene elevar la restriccion a `^11.5.50` o ejecutar `composer update` controlado.
- **Control continuo:** anadir `composer audit` (usa la misma base FriendsOfPHP/OSV) como verificacion de CI en cada build, y repetir este cruce contra OSV al renovar el lockfile.

Limitaciones: OSV no provee puntuacion CVSS numerica para estos advisories (solo vectores y etiquetas cualitativas, citados textualmente); el resultado es valido para la foto de la base OSV del 2026-12-31; todas las consultas a la API tuvieron exito (54/54 respuestas JSON validas), por lo que no hay limitaciones por fallos de API.

### Anexo: inventario de evidencia cruda (osv-raw/)

Por cada paquete, dos archivos: `<vendor>_<paquete>.json` (consulta con version instalada) y `<vendor>_<paquete>.all.json` (consulta sin version, inventario completo).

`myclabs_deep-copy`, `nikic_php-parser`, `phar-io_manifest`, `phar-io_version`, `phpunit_php-code-coverage`, `phpunit_php-file-iterator`, `phpunit_php-invoker`, `phpunit_php-text-template`, `phpunit_php-timer`, `phpunit_phpunit`, `sebastian_cli-parser`, `sebastian_code-unit`, `sebastian_code-unit-reverse-lookup`, `sebastian_comparator`, `sebastian_complexity`, `sebastian_diff`, `sebastian_environment`, `sebastian_exporter`, `sebastian_global-state`, `sebastian_lines-of-code`, `sebastian_object-enumerator`, `sebastian_object-reflector`, `sebastian_recursion-context`, `sebastian_type`, `sebastian_version`, `staabm_side-effects-detector`, `theseer_tokenizer` (54 archivos JSON en total; unico archivo con contenido: `phpunit_phpunit.all.json` con 5 advisories; los demas contienen `{}`).
