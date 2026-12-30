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

namespace Cig\Tests\Unit\Modules\Reportes;

use Cig\Modules\Reportes\CsvWriter;
use Cig\Modules\Reportes\PdfWriter;
use Cig\Modules\Reportes\XlsxWriter;
use PHPUnit\Framework\TestCase;
use ZipArchive;

/**
 * Los tres escritores con una tabla simple: bytes validos, acentos del
 * espanol (N, a e i o u) correctos en PDF (CP1252) y CSV (UTF-8 con BOM) y
 * montos formateados.
 */
final class WritersTest extends TestCase
{
    /** @return array{0: array<int, string>, 1: array<int, array<int, string|int>>} */
    private static function tabla(): array
    {
        return [
            ['Producto', 'Día', 'Monto total'],
            [
                ['Hamburguesa con Ñ', '2026-12-29', '1234.50'],
                ['Sopa de á é í ó ú', '2026-12-30', '0.00'],
                [1, 2, 3],
            ],
        ];
    }

    public function testCsvConBomUtf8YAcentos(): void
    {
        [$encabezados, $filas] = self::tabla();
        $bytes = (new CsvWriter())->generar($encabezados, $filas, 'Título', []);

        // BOM UTF-8 inicial (Excel detecta la codificacion).
        self::assertSame("\xEF\xBB\xBF", substr($bytes, 0, 3));
        $cuerpo = substr($bytes, 3);

        // Acentos en UTF-8.
        self::assertStringContainsString('Hamburguesa con Ñ', $cuerpo);
        self::assertStringContainsString('Sopa de á é í ó ú', $cuerpo);
        // CRLF de RFC 4180.
        self::assertStringContainsString("\r\n", $cuerpo);

        // Filas parseables con str_getcsv (montos como Money-string).
        $lineas = array_values(array_filter(explode("\r\n", $cuerpo), static fn (string $l): bool => $l !== ''));
        self::assertSame(['Producto', 'Día', 'Monto total'], str_getcsv($lineas[0], ',', '"', ''));
        self::assertSame(['Hamburguesa con Ñ', '2026-12-29', '1234.50'], str_getcsv($lineas[1], ',', '"', ''));
        self::assertSame(['1', '2', '3'], str_getcsv($lineas[3], ',', '"', ''));
    }

    public function testCsvDelimitadorPersonalizado(): void
    {
        [$encabezados, $filas] = self::tabla();
        $bytes = (new CsvWriter(';'))->generar($encabezados, [$filas[0]], 'Título', []);
        $lineas = array_values(array_filter(explode("\r\n", substr($bytes, 3)), static fn (string $l): bool => $l !== ''));
        self::assertSame(['Producto', 'Día', 'Monto total'], str_getcsv($lineas[0], ';', '"', ''));
        self::assertSame(['Hamburguesa con Ñ', '2026-12-29', '1234.50'], str_getcsv($lineas[1], ';', '"', ''));
    }

    public function testPdfEncabezadoPieYPaginacion(): void
    {
        [$encabezados, $filas] = self::tabla();
        $bytes = (new PdfWriter())->generar($encabezados, $filas, 'Ventas diarias', [
            'usuario' => 'Gerente de Prueba',
            'fecha_generacion' => '30/12/2026 12:00',
            'subtitulo' => 'Periodo de prueba',
        ]);

        self::assertStringStartsWith('%PDF-1.4', $bytes);
        self::assertStringEndsWith("%%EOF\n", $bytes);
        self::assertGreaterThan(500, strlen($bytes));
        // Encabezado de pagina y pie con el hash de datos.
        self::assertStringContainsString('CIG RESTAURANT', $bytes);
        self::assertStringContainsString('Ventas diarias', $bytes);
        self::assertStringContainsString('SHA-256: ', $bytes);
        self::assertStringContainsString("P\xE1gina 1", $bytes);
        // Usuario y fecha de generacion en el encabezado.
        self::assertStringContainsString('Gerente de Prueba', $bytes);
        self::assertStringContainsString('30/12/2026 12:00', $bytes);

        // El pie lleva el SHA-256 del canonico de datos (verificable).
        $hashEsperado = hash('sha256', PdfWriter::canonico($encabezados, $filas));
        self::assertStringContainsString($hashEsperado, $bytes);

        // Acentos convertidos a CP1252: 'Día' viaja como D\xEDa (no UTF-8).
        self::assertStringContainsString("D\xEDa", $bytes);
        self::assertStringNotContainsString("\xC3\xAD", $bytes, 'el PDF no lleva UTF-8 crudo');
    }

    public function testPdfSaltaDePaginaConMuchasFilas(): void
    {
        $encabezados = ['Col'];
        $filas = [];
        for ($i = 1; $i <= 60; $i++) {
            $filas[] = ['Fila número ' . $i . ' con contenido'];
        }
        $bytes = (new PdfWriter())->generar($encabezados, $filas, 'Reporte largo', [
            'usuario' => 'SISTEMA',
            'fecha_generacion' => '30/12/2026 12:00',
        ]);

        self::assertStringContainsString("P\xE1gina 1", $bytes);
        self::assertStringContainsString("P\xE1gina 2", $bytes);
        // Estructura xref/trailer coherente.
        self::assertStringContainsString('xref', $bytes);
        self::assertStringContainsString('/Type /Pages', $bytes);
        self::assertMatchesRegularExpression('#/Count [2-9]#', $bytes);
    }

    public function testXlsxZipValidoConEncabezadosYValores(): void
    {
        [$encabezados, $filas] = self::tabla();
        $bytes = (new XlsxWriter())->generar($encabezados, $filas, 'Título', [
            'tipos_columna' => ['texto', 'fecha', 'moneda'],
        ]);

        self::assertStringStartsWith("PK\x03\x04", $bytes, 'XLSX es un contenedor ZIP');

        $ruta = tempnam(sys_get_temp_dir(), 'cigxlsxtest');
        file_put_contents($ruta, $bytes);
        try {
            $zip = new ZipArchive();
            self::assertTrue($zip->open($ruta));
            $partes = [];
            for ($i = 0; $i < $zip->numFiles; $i++) {
                $partes[] = $zip->getNameIndex($i);
            }
            self::assertContains('[Content_Types].xml', $partes);
            self::assertContains('_rels/.rels', $partes);
            self::assertContains('xl/workbook.xml', $partes);
            self::assertContains('xl/_rels/workbook.xml.rels', $partes);
            self::assertContains('xl/styles.xml', $partes);
            self::assertContains('xl/worksheets/sheet1.xml', $partes);

            $hoja = (string) $zip->getFromName('xl/worksheets/sheet1.xml');
            // Encabezados y valores presentes (inlineStr, sin sharedStrings).
            self::assertStringContainsString('Producto', $hoja);
            self::assertStringContainsString('Monto total', $hoja);
            self::assertStringContainsString('Hamburguesa con Ñ', $hoja);
            self::assertStringContainsString('Sopa de á é í ó ú', $hoja);
            self::assertStringNotContainsString('sharedStrings', $hoja);
            // Fila 1 = encabezados con estilo de negrita (s="1").
            self::assertStringContainsString('<row r="1"><c r="A1" t="inlineStr" s="1">', $hoja);
            // Columna moneda: celda numerica con estilo 2.
            self::assertStringContainsString('<c r="C2" s="2"><v>1234.50</v></c>', $hoja);
            // Columna fecha: numero de serie de Excel con estilo 3
            // (2026-12-29 => dias desde 1900-01-01).
            $serie = intdiv(strtotime('2026-12-29 00:00:00'), 86400) + 25569;
            self::assertStringContainsString(sprintf('<c r="B2" s="3"><v>%d</v></c>', $serie), $hoja);
            // Estilos con formato de moneda y fecha.
            $estilos = (string) $zip->getFromName('xl/styles.xml');
            self::assertStringContainsString('formatCode="#,##0.00"', $estilos);
            self::assertStringContainsString('formatCode="yyyy-mm-dd"', $estilos);
            // Anchos razonables por contenido.
            self::assertStringContainsString('<cols>', $hoja);
            self::assertStringContainsString('customWidth="1"', $hoja);
            $zip->close();
        } finally {
            @unlink($ruta);
        }
    }
}
