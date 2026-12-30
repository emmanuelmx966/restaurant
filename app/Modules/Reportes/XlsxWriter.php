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
use ZipArchive;

/**
 * Escritor XLSX de reportes (misma interfaz interna que CsvWriter y PdfWriter).
 *
 * GENERADOR MINIMO OOXML VALIDO, SIN LIBRERIAS: produce un contenedor ZIP
 * (ZipArchive) con las seis partes que Excel y LibreOffice exigen para abrir
 * una hoja de calculo:
 *
 *   [Content_Types].xml            tipos de contenido del paquete
 *   _rels/.rels                    relacion raiz -> libro
 *   xl/workbook.xml                libro con una hoja "Reporte"
 *   xl/_rels/workbook.xml.rels     relaciones libro -> hoja y estilos
 *   xl/styles.xml                  formatos: texto, negrita (encabezados),
 *                                  moneda #,##0.00 y fecha yyyy-mm-dd
 *   xl/worksheets/sheet1.xml       la tabla (celdas inlineStr, sin sharedStrings)
 *
 * DECISIONES DOCUMENTADAS:
 *
 * 1. inlineStr en lugar de sharedStrings: cada celda de texto lleva su valor
 *    embebido (<is><t>...</t></is>). Evita la tabla compartida (mas partes,
 *    contabilidad de indices) y ambos ofimaticos la aceptan sin reservas.
 *
 * 2. Fila 1 = encabezados con estilo de fuente NEGRITA (s="1").
 *
 * 3. TIPOS DE COLUMNA: ReportService pasa meta['tipos_columna'] con un tipo por
 *    columna ('texto' | 'moneda' | 'entero' | 'fecha'). 'moneda' se emite como
 *    celda numerica con formato #,##0.00 (estilo 2), 'fecha' como numero de
 *    serie de Excel con formato yyyy-mm-dd (estilo 3, serie = dias desde
 *    1900-01-01: unix/86400 + 25569), 'entero' como numerica plana y el resto
 *    como texto. Un valor no numerico en columna 'moneda'/'entero' degrada a
 *    texto (las filas meta de la conciliacion de caja traen texto).
 *
 * 4. ANCHOS: por columna, maximo de longitud de encabezado y valores + 3,
 *    acotado a [8, 60] para que la hoja sea legible sin columnas kilometricas.
 *
 * 5. Hoja con nombre fijo "Reporte": los nombres de hoja tienen limite de 31
 *    caracteres y caracteres prohibidos; el titulo del reporte viaja en el
 *    encabezado de la tarea (PDF) y en el registro de la tabla reportes.
 */
final class XlsxWriter
{
    private const HOJA = 'Reporte';

    /**
     * @param array<int, string> $encabezados
     * @param array<int, array<int, string|int>> $filas
     * @param array<string, mixed> $meta Requiere 'tipos_columna' (lista paralela a $encabezados).
     */
    public function generar(array $encabezados, array $filas, string $titulo, array $meta): string
    {
        unset($titulo); // decision 5: el titulo no viaja en la hoja.

        $tipos = [];
        if (isset($meta['tipos_columna']) && is_array($meta['tipos_columna'])) {
            $tipos = array_values($meta['tipos_columna']);
        }

        $columnas = count($encabezados);
        $anchos = $this->anchos($encabezados, $filas, $columnas);

        $filasXml = [$this->filaEncabezados($encabezados)];
        foreach (array_values($filas) as $indice => $fila) {
            $filasXml[] = $this->filaDatos($fila, $indice + 2, $columnas, $tipos);
        }

        $hoja = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>' . "\n"
            . '<worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">'
            . $this->cols($anchos)
            . '<sheetData>' . implode('', $filasXml) . '</sheetData>'
            . '</worksheet>';

        return $this->empaquetar($hoja);
    }

    // ==========================================================================
    // Filas y celdas
    // ==========================================================================

    /** @param array<int, string> $encabezados */
    private function filaEncabezados(array $encabezados): string
    {
        $celdas = [];
        foreach (array_values($encabezados) as $columna => $texto) {
            $celdas[] = $this->celdaTexto($columna, 1, (string) $texto, 1); // s=1: negrita.
        }
        return '<row r="1">' . implode('', $celdas) . '</row>';
    }

    /**
     * @param array<int, string|int> $fila
     * @param array<int, string> $tipos
     */
    private function filaDatos(array $fila, int $numero, int $columnas, array $tipos): string
    {
        $celdas = [];
        for ($columna = 0; $columna < $columnas; $columna++) {
            $valor = (string) ($fila[$columna] ?? '');
            $celdas[] = $this->celda($columna, $numero, (string) ($tipos[$columna] ?? 'texto'), $valor);
        }
        return sprintf('<row r="%d">%s</row>', $numero, implode('', $celdas));
    }

    /** Celda segun tipo de columna (decision 3). */
    private function celda(int $columna, int $fila, string $tipo, string $valor): string
    {
        $referencia = self::columna($columna) . $fila;

        if ($tipo === 'fecha' && preg_match('/^\d{4}-\d{2}-\d{2}$/', $valor) === 1) {
            $serie = self::serieExcel(strtotime($valor . ' 00:00:00'));
            return sprintf('<c r="%s" s="3"><v>%d</v></c>', $referencia, $serie);
        }

        if (($tipo === 'moneda' || $tipo === 'entero') && preg_match('/^-?\d+(\.\d+)?$/', $valor) === 1) {
            $estilo = $tipo === 'moneda' ? 2 : 0;
            return sprintf('<c r="%s" s="%d"><v>%s</v></c>', $referencia, $estilo, $valor);
        }

        return $this->celdaTexto($columna, $fila, $valor, 0);
    }

    /** Celda de texto inlineStr (decision 1) con estilo opcional. */
    private function celdaTexto(int $columna, int $fila, string $valor, int $estilo): string
    {
        $referencia = self::columna($columna) . $fila;
        $texto = self::xml((string) $valor);
        return sprintf('<c r="%s" t="inlineStr" s="%d"><is><t>%s</t></is></c>', $referencia, $estilo, $texto);
    }

    /** @param array<int, float> $anchos */
    private function cols(array $anchos): string
    {
        $cols = [];
        foreach (array_values($anchos) as $indice => $ancho) {
            $min = $indice + 1;
            $cols[] = sprintf('<col min="%d" max="%d" width="%.2f" customWidth="1"/>', $min, $min, $ancho);
        }
        return '<cols>' . implode('', $cols) . '</cols>';
    }

    /**
     * Ancho por columna (decision 4): maximo de longitud de encabezado y
     * valores + 3, acotado a [8, 60].
     *
     * @param array<int, string> $encabezados
     * @param array<int, array<int, string|int>> $filas
     * @return array<int, float>
     */
    private function anchos(array $encabezados, array $filas, int $columnas): array
    {
        $anchos = [];
        for ($columna = 0; $columna < $columnas; $columna++) {
            $largo = mb_strlen((string) ($encabezados[$columna] ?? ''));
            foreach ($filas as $fila) {
                $largo = max($largo, mb_strlen((string) ($fila[$columna] ?? '')));
            }
            $anchos[$columna] = min(60.0, max(8.0, (float) $largo + 3.0));
        }
        return $anchos;
    }

    // ==========================================================================
    // Paquete ZIP (partes fijas del OOXML minimo)
    // ==========================================================================

    private function empaquetar(string $hoja): string
    {
        $ruta = tempnam(sys_get_temp_dir(), 'cigxlsx');
        if ($ruta === false) {
            throw new ServerException('No fue posible crear el archivo XLSX.');
        }
        $zip = new ZipArchive();
        $abierto = false;
        try {
            if ($zip->open($ruta, ZipArchive::OVERWRITE) !== true) {
                throw new ServerException('No fue posible empaquetar el archivo XLSX.');
            }
            $abierto = true;
            $zip->addFromString('[Content_Types].xml', $this->contentTypes());
            $zip->addFromString('_rels/.rels', $this->relsRaiz());
            $zip->addFromString('xl/workbook.xml', $this->workbook());
            $zip->addFromString('xl/_rels/workbook.xml.rels', $this->relsWorkbook());
            $zip->addFromString('xl/styles.xml', $this->styles());
            $zip->addFromString('xl/worksheets/sheet1.xml', $hoja);
            if ($zip->close() !== true) {
                throw new ServerException('No fue posible cerrar el archivo XLSX.');
            }
            $abierto = false;
            $bytes = file_get_contents($ruta);
            if ($bytes === false) {
                throw new ServerException('No fue posible leer el archivo XLSX generado.');
            }
        } finally {
            if ($abierto) {
                $zip->close();
            }
            @unlink($ruta);
        }
        return $bytes;
    }

    private function contentTypes(): string
    {
        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>' . "\n"
            . '<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types">'
            . '<Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/>'
            . '<Default Extension="xml" ContentType="application/xml"/>'
            . '<Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/>'
            . '<Override PartName="/xl/worksheets/sheet1.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/>'
            . '<Override PartName="/xl/styles.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.styles+xml"/>'
            . '</Types>';
    }

    private function relsRaiz(): string
    {
        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>' . "\n"
            . '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
            . '<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="xl/workbook.xml"/>'
            . '</Relationships>';
    }

    private function workbook(): string
    {
        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>' . "\n"
            . '<workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main"'
            . ' xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships">'
            . '<sheets><sheet name="' . self::HOJA . '" sheetId="1" r:id="rId1"/></sheets>'
            . '</workbook>';
    }

    private function relsWorkbook(): string
    {
        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>' . "\n"
            . '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
            . '<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet1.xml"/>'
            . '<Relationship Id="rId2" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/styles" Target="styles.xml"/>'
            . '</Relationships>';
    }

    /**
     * Estilos (decision 3): 0 texto plano, 1 negrita (encabezados),
     * 2 moneda #,##0.00, 3 fecha yyyy-mm-dd.
     */
    private function styles(): string
    {
        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>' . "\n"
            . '<styleSheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">'
            . '<numFmts count="2">'
            . '<numFmt numFmtId="164" formatCode="#,##0.00"/>'
            . '<numFmt numFmtId="165" formatCode="yyyy-mm-dd"/>'
            . '</numFmts>'
            . '<fonts count="2">'
            . '<font><sz val="11"/><color theme="1"/><name val="Calibri"/><family val="2"/></font>'
            . '<font><b/><sz val="11"/><color theme="1"/><name val="Calibri"/><family val="2"/></font>'
            . '</fonts>'
            . '<fills count="2">'
            . '<fill><patternFill patternType="none"/></fill>'
            . '<fill><patternFill patternType="gray125"/></fill>'
            . '</fills>'
            . '<borders count="1"><border><left/><right/><top/><bottom/><diagonal/></border></borders>'
            . '<cellStyleXfs count="1"><xf numFmtId="0" fontId="0" fillId="0" borderId="0"/></cellStyleXfs>'
            . '<cellXfs count="4">'
            . '<xf numFmtId="0" fontId="0" fillId="0" borderId="0" xfId="0"/>'
            . '<xf numFmtId="0" fontId="1" fillId="0" borderId="0" xfId="0" applyFont="1"/>'
            . '<xf numFmtId="164" fontId="0" fillId="0" borderId="0" xfId="0" applyNumberFormat="1"/>'
            . '<xf numFmtId="165" fontId="0" fillId="0" borderId="0" xfId="0" applyNumberFormat="1"/>'
            . '</cellXfs>'
            . '<cellStyles count="1"><cellStyle name="Normal" xfId="0" builtinId="0"/></cellStyles>'
            . '</styleSheet>';
    }

    // ==========================================================================
    // Privados estaticos
    // ==========================================================================

    /** Letra(s) de columna OOXML: 0=A, 1=B, ... 26=AA. */
    private static function columna(int $indice): string
    {
        $letras = '';
        $indice++;
        while ($indice > 0) {
            $resto = ($indice - 1) % 26;
            $letras = chr(65 + $resto) . $letras;
            $indice = intdiv($indice - $resto - 1, 26);
        }
        return $letras;
    }

    /** Numero de serie de fecha de Excel (dias desde 1900-01-01). */
    private static function serieExcel(int $unix): int
    {
        return intdiv($unix, 86400) + 25569;
    }

    /** Escapado XML de texto. */
    private static function xml(string $texto): string
    {
        return htmlspecialchars($texto, ENT_XML1 | ENT_QUOTES, 'UTF-8');
    }
}
