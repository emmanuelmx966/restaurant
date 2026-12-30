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

# CVEs IDENTIFICADOS, SU ESTADO Y VERSION QUE LOS RESUELVE — TASK-PENTEST-001-30-12-2026

Fuente de consulta: base OSV (osv.dev), API `POST /api/v1/query`, ecosistema Packagist. 54 consultas (una por paquete con la version exacta instalada y una de inventario completo por paquete); respuestas crudas verificables en `evidencia/osv-raw/` e informe completo del metodo en `evidencia/sca-osv.md`.

## 1. Contexto del SBOM

- **Dependencias de runtime: CERO paquetes de terceros.** `composer.json` solo exige `php >= 8.1` y extensiones nativas (pdo, bcmath, mbstring, openssl, json, ctype). No existe `vendor/` en produccion y, por tanto, no existe superficie CVE de terceros en ejecucion.
- **Dependencias de desarrollo (27 paquetes, arbol PHPUnit):** listado exacto en `evidencia/sca-osv.md`.

## 2. CVEs encontrados en la consulta OSV

Todos los advisories devueltos corresponden a `phpunit/phpunit`. De los 27 paquetes del arbol, 26 devuelven literalmente `{}` (cero advisories). Para cada advisory se compara el rango afectado contra la version EXACTA instalada (11.5.58):

| CVE / GHSA | Severidad OSV | Rango afectado (introduced, fixed) | Version instalada | Afecta? | Version que lo resuelve |
| --- | --- | --- | --- | --- | --- |
| CVE-2017-9841 (GHSA-r7c9-c69m-rph8) | CRITICAL | [4.8.19, 4.8.28) y [5.0.10, 5.6.3) | 11.5.58 | NO (instalada >= fixed 5.6.3) | >= 5.6.3 (eval-stdin.php eliminado) |
| CVE-2026-24765 (GHSA-vvj3-c3rp-c85p) | HIGH | rama 11.x: [11.0.0, 11.5.50) | 11.5.58 | NO (instalada >= fixed 11.5.50) | >= 11.5.50 (ya incluida en la instalada) |
| CVE-2026-41570 (GHSA-qrr6-mg7r-m243) | HIGH | [13.1.5, 13.1.6) | 11.5.58 | NO (rama 13, no instalada) | >= 13.1.6 |
| CVE-2026-119193 (GHSA-9vw2-f4vp-x7gf) | MODERATE (CVSS:4.0 AV:L) | [13.4.0, 13.4.4) | 11.5.58 | NO (rama 13, no instalada) | >= 13.4.4 |
| GHSA-mh6w-vxff-9wqp | HIGH | [12.5.21, 12.5.22) | 11.5.58 | NO (rama 12, no instalada) | >= 12.5.22 |

**Conclusion: CERO CVEs aplicables a las versiones instaladas.** La consulta con la version exacta (`{"package":{"ecosystem":"Packagist","name":"phpunit/phpunit"},"version":"11.5.58"}`) devuelve `{}` (cero advisories), lo que corrobora el analisis de rangos. OSV no publica puntuacion CVSS 3.1 numerica para estos advisories; se listan las etiquetas y vectores exactos devueltos por la API.

## 3. Mitigacion preventiva aplicada en este sprint

| Cambio | Motivo |
| --- | --- |
| `require-dev: phpunit/phpunit ^10.5 \|\| ^11.0` elevado a `^11.5.50` | La rama `^10.5` antes admitida permitia resolver versiones 10.5.x dentro de ramas con advisories conocidos de phpunit; con `^11.5.50` todo `composer install` futuro resuelve una version >= 11.5.50 (por encima del ultimo fixed publicado de la rama 11). |
| `composer.lock` regenerado y sincronizado | Coherencia lock/manifiesto; el auditor integrado de Composer corrobora en la salida: "No security vulnerability advisories found". |
| Recomendacion anotada en riesgos residuales | Anadir `composer audit` al CI del proyecto para deteccion continua de advisories. |

## 4. Estado final

- CVEs identificados en la consulta: 5 (mas 1 GHSA sin alias CVE).
- CVEs APLICABLES a las versiones instaladas: 0.
- CVEs CERRADOS por actualizacion: no se requirio actualizacion correctiva (ninguno aplicaba); se aplico la mitigacion preventiva de restriccion de rama descrita arriba.
- Hallazgos CVE del propio codigo (no de dependencias): ninguno de los defectos H-01 a H-09 tiene CVE asignado (son defectos propios sin identificador publico).
