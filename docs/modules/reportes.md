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

# Modulo Reportes

Generacion y descarga verificada de reportes de negocio en PDF, CSV y XLSX,
todo con PHP puro (SIN librerias externas).

## Proposito

Centralizar los reportes agregados del sistema: ventas por dia/semana/mes, top
de productos y clientes, conciliacion de caja, inventario actual y auditoria.
Cada reporte queda persistido en la tabla `reportes` con su hash de integridad
SHA-256 y se sirve tras RECALCULAR y verificar ese hash.

## Tablas involucradas

- `reportes` (escritura, tabla propia del modulo): id, tipo, formato,
  parametros (JSON), estado (EN_COLA/GENERANDO/COMPLETADO/FALLIDO),
  hash_integridad (SHA-256 de los bytes del archivo), contenido (base64),
  error, usuario_id, fecha_generado.
- LECTURAS TRANSVERSALES (excepcion documentada de la seccion 7: los reportes
  son lecturas agregadas transversales; NUNCA se escribe en tablas ajenas):
  `ventas` e `items_venta` (Ventas), `productos` (Catalogo), `clientes`
  (Clientes), `registro_auditoria` (Auditoria).
- Contratos publicos consumidos: `CajaRepository` (cierre, sesion activa,
  resumen de la conciliacion).

## Endpoints (lectura ADMIN/GERENTE/CAJERO/INVITADO_AUDITORIA; generacion ADMIN/GERENTE)

| Metodo | Ruta | Descripcion |
|---|---|---|
| GET | /api/reportes?pagina=&tipo=&estado= | Listado paginado (hash recortado a 16 chars, NUNCA contenido) |
| POST | /api/reportes {tipo, formato, parametros} | Genera un reporte (201) |
| GET | /api/reportes/tipos | Catalogo de tipos con parametros |
| GET | /api/reportes/{id} | Detalle (hash completo + parametros, sin contenido) |
| GET | /api/reportes/{id}/descargar | Archivo con `X-Integrity-SHA256` y nombre `reporte-{tipo}-{fecha}.{ext}` |

MIME por formato: `application/pdf`, `text/csv`,
`application/vnd.openxmlformats-officedocument.spreadsheetml.sheet`.

## Tipos de reporte (8, exactos)

| Tipo | Parametros | Columnas |
|---|---|---|
| VENTAS_DIARIAS | fecha_desde/fecha_hasta (default ultimos 30 dias) | Dia, Ventas, Monto total |
| VENTAS_SEMANALES | idem | Semana (ISO o-W), Ventas, Monto total |
| VENTAS_MENSUALES | idem | Mes (YYYY-MM), Ventas, Monto total |
| PRODUCTOS_TOP | fechas + limite (default 20, max 500) | Posicion, Producto, Unidades vendidas, Ingreso total |
| CONCILIACION_CAJA | cierre_caja_id (default: sesion activa o ultimo cierre) | Concepto, MXN, USD + filas meta (Cierre, Notas) |
| INVENTARIO_ACTUAL | sin parametros | Producto, Existencia, Stock minimo, Estado (Bajo/Normal), Costo unitario, Valor inventario |
| CLIENTES_TOP | fechas + limite (default 20) | Posicion, Cliente, Compras, Gasto total, Puntos actuales |
| AUDITORIA | fechas + limite (default 100) | Fecha/Hora, Usuario, Accion, Entidad, ID entidad, IP |

## Reglas de negocio

1. ESTADOS: INSERT EN_COLA -> UPDATE GENERANDO -> construccion de datos ->
   writer -> bytes -> UPDATE COMPLETADO (contenido base64 + hash_integridad +
   fecha_generado). Cualquier fallo marca FALLIDO con el mensaje de error y
   RELANZA la excepcion original.
2. MONTOS: todas las sumas con `Money` (BCMath) en PHP; sin `SUM()` del motor.
3. ZONA HORARIA: el agrupado diario/mensual usa `dateInTimezone` sobre
   `ventas.fecha_hora`; el semanal calcula la semana ISO en PHP desde la fecha
   local de cada venta (portable). Las ventas se guardan en UTC y el rango
   UTC se deriva de las fechas locales de los parametros.
4. INTEGRIDAD (decision documentada): el hash SHA-256 del ARCHIVO no puede
   vivir dentro del propio PDF (auto-referencia imposible). Por eso:
   - El pie de pagina del PDF lleva el SHA-256 de las FILAS DE DATOS canonicas
     (encabezados + valores serializados con salto de linea, ver
     `PdfWriter::canonico`): integridad del CONTENIDO, verificable
     recalculandolo desde los datos.
   - El hash del ARCHIVO completo se persiste en `reportes.hash_integridad` y
     se sirve en la cabecera `X-Integrity-SHA256` al descargar.
   - `descargar()` decodifica el contenido, RECALCULA el SHA-256 y lo compara;
     si difiere lanza `ServerException('El archivo no supero la verificacion
     de integridad.')`.
5. AUDITORIA: `REPORTE_GENERADO` y `REPORTE_DESCARGADO` (con metadatos
   {reporte_id, tipo, formato, hash}).
6. CONCILIACION: apertura/real del cierre + ventas en efectivo y gastos vivos
   de `CajaRepository::resumen`; esperado = apertura + ventas - gastos
   (Money); diferencia = real - esperado. Incluye filas meta con id, fechas,
   usuario y notas del cierre.
7. FILTROS del listado: tipo valido del catalogo y estado
   EN_COLA/GENERANDO/COMPLETADO/FALLIDO (422 en otro caso).

## Escritores (PHP puro)

- `CsvWriter`: BOM UTF-8 + `fputcsv` con delimitador inyectable (default
  coma), escape vacio puro RFC 4180 (duplicado de comillas) y CRLF. Datos
  puros: el titulo/meta NO viajan como filas (consumo automatizado).
- `XlsxWriter`: XLSX REAL con ZipArchive (OOXML minimo valido que Excel y
  LibreOffice abren): [Content_Types].xml, _rels/.rels, xl/workbook.xml,
  xl/_rels/workbook.xml.rels, xl/styles.xml (texto, negrita para encabezados,
  moneda `#,##0.00`, fecha `yyyy-mm-dd`) y xl/worksheets/sheet1.xml con
  inlineStr (sin sharedStrings). Anchos por contenido acotados [8, 60].
- `PdfWriter`: PDF 1.4 a mano (catalogo, paginas, contenido, xref, trailer),
  A4 horizontal, fuentes core Helvetica/Helvetica-Bold con WinAnsiEncoding
  (UTF-8 a CP1252 con iconv //TRANSLIT, escape de parentesis/barra inversa),
  encabezado por pagina (CIG RESTAURANT + titulo + subtitulo + fecha y
  usuario), tabla con anchos proporcionales, salto de pagina automatico,
  numeracion de pagina y pie con el SHA-256 de los datos.

## Ejemplo

```
POST /api/reportes {"tipo": "VENTAS_DIARIAS", "formato": "PDF", "parametros": {"fecha_desde": "2026-12-01", "fecha_hasta": "2026-12-30"}}
-> 201 {"data": {"id": "abc123...", "tipo": "VENTAS_DIARIAS", "formato": "PDF", "estado": "COMPLETADO",
       "hash_integridad": "e3b0c44298fc1c149afbf4c8996fb92427ae41e4649b934ca495991b7852b855", ...},
       "mensaje": "Reporte generado correctamente."}

GET /api/reportes/abc123.../descargar -> 200, application/pdf,
   Content-Disposition: attachment; filename="reporte-ventas_diarias-20261230-141530.pdf",
   X-Integrity-SHA256: e3b0c44298fc1c149afbf4c8996fb92427ae41e4649b934ca495991b7852b855
```

## Archivos

- `app/Modules/Reportes/{CsvWriter,XlsxWriter,PdfWriter,ReportService,ReportController}.php`
- `app/Modules/Reportes/{routes,bindings}.php`
- Pruebas: `tests/Unit/Modules/Reportes/{ReportServiceTest,WritersTest}.php`
  y soporte `tests/Support/ReportesDb.php`.
