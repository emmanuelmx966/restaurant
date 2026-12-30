<?php
/**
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
 */

declare(strict_types=1);

namespace Cig\Modules\Reportes;

use Cig\Core\ServerException;

/**
 * Escritor CSV de reportes (misma interfaz interna que XlsxWriter y PdfWriter:
 * generar($encabezados, $filas, $titulo, $meta) devuelve los bytes del archivo).
 *
 * DECISIONES DOCUMENTADAS:
 *
 * 1. DATOS PUROS: el archivo contiene SOLO el BOM UTF-8, la fila de encabezados
 *    y las filas de datos. El titulo del reporte y los metadatos NO se serializan
 *    como filas: un CSV es formato de consumo automatizado (importadores,
 *    str_getcsv) y filas de texto libre romperian esa lectura. El titulo y la
 *    metadata viajan en los demas formatos (PDF/XLSX) y en el registro de la
 *    tabla reportes.
 *
 * 2. BOM UTF-8 inicial ("\xEF\xBB\xBF"): Excel lo necesita para detectar la
 *    codificacion al abrir el archivo con doble clic.
 *
 * 3. RFC 4180: delimitador inyectable por constructor (default ','), campos con
 *    comillas, valores con coma/salto envueltos entre comillas y comillas
 *    internas duplicadas (lo hace fputcsv), escape VACIO ('' = sin caracter de
 *    escape propietario con barra inversa, que esta deprecado desde PHP 8.4) y
 *    fin de linea CRLF exigido por el RFC.
 *
 * 4. fputcsv escribe sobre php://temp (memoria con respaldo en disco) para no
 *    cargar buffers manuales.
 */
final class CsvWriter
{
    public function __construct(private readonly string $delimitador = ',')
    {
    }

    /**
     * @param array<int, string> $encabezados Encabezados de columna.
     * @param array<int, array<int, string|int>> $filas Filas de datos.
     * @param array<string, mixed> $meta Metadatos del reporte (no serializados: decision 1).
     */
    public function generar(array $encabezados, array $filas, string $titulo, array $meta): string
    {
        unset($titulo, $meta); // decision 1: CSV de datos puros.

        $flujo = fopen('php://temp', 'r+');
        if ($flujo === false) {
            throw new ServerException('No fue posible generar el archivo CSV.');
        }
        try {
            fwrite($flujo, "\xEF\xBB\xBF");
            fputcsv($flujo, $encabezados, $this->delimitador, '"', '', "\r\n");
            foreach ($filas as $fila) {
                fputcsv($flujo, $fila, $this->delimitador, '"', '', "\r\n");
            }
            rewind($flujo);
            $bytes = (string) stream_get_contents($flujo);
        } finally {
            fclose($flujo);
        }
        return $bytes;
    }
}
