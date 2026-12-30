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

/**
 * Escritor PDF 1.4 de reportes SIN LIBRERIAS (misma interfaz interna que
 * CsvWriter y XlsxWriter: generar() devuelve los bytes del archivo).
 *
 * Estructura del documento generado a mano:
 *   1 0 obj  catalogo (/Type /Catalog /Pages 2 0 R)
 *   2 0 obj  arbol de paginas (/Kids [...] /Count N)
 *   3 0 obj  fuente Helvetica (core, /Encoding /WinAnsiEncoding)
 *   4 0 obj  fuente Helvetica-Bold (core, /Encoding /WinAnsiEncoding)
 *   5..      por pagina: objeto pagina + objeto stream de contenido
 *   xref + trailer + startxref + %%EOF
 *
 * DECISIONES DOCUMENTADAS:
 *
 * 1. PAISAJE A4 (842 x 595 puntos): los reportes son tabulares y el paisaje
 *    aprovecha mejor el ancho para las columnas.
 *
 * 2. FUENTES CORE Helvetica/Helvetica-Bold con WinAnsiEncoding: no requieren
 *    archivo de fuente embebido. El texto UTF-8 se convierte a CP1252 con
 *    iconv //TRANSLIT (acentos del espanol intactos; lo no representable se
 *    translitera) y se escapan ( ) \ antes de escribirlo en el stream.
 *
 * 3. ENCABEZADO en cada pagina: 'CIG RESTAURANT' (negrita 13pt), titulo del
 *    reporte (negrita 10pt), subtitulo opcional (meta['subtitulo'], 8pt) y
 *    linea 'Generado: {fecha} | Usuario: {usuario}' (8pt).
 *
 * 4. TABLA: anchos de columna proporcionales al contenido (reparto del ancho
 *    util por longitud maxima de encabezado/valores), fila de encabezados en
 *    negrita con regla inferior, filas a 9pt con salto de pagina automatico
 *    al llegar a la zona del pie. El texto se TRUNCA al ancho de su columna
 *    (aproximacion de 0.55 * tamano por caracter de Helvetica) para nunca
 *    invadir la columna vecina; no hay ajuste multilinea (KISS documentado).
 *
 * 5. PIE en cada pagina: 'SHA-256: {hash}' a la izquierda y 'Página N' a la
 *    derecha (7pt). HASH DE DATOS, NO DEL ARCHIVO: el hash SHA-256 del archivo
 *    PDF completo no puede vivir dentro del propio PDF (auto-referencia
 *    imposible: cambiar un byte del archivo cambia el hash). El pie lleva el
 *    hash SHA-256 de las FILAS DE DATOS canonicas (encabezados y valores
 *    serializados con \n, ver canonico()): garantiza la integridad del
 *    CONTENIDO del reporte y es verificable recalculandolo desde los datos.
 *    El hash del ARCHIVO completo se sirve aparte en la cabecera
 *    X-Integrity-SHA256 de la descarga y se persiste en reportes.hash_integridad.
 *
 * 6. Contenido por pagina en un solo stream de texto (operadores BT/Tf/Td/Tj/ET
 *    y rectangulos 're f' para las reglas de la tabla).
 */
final class PdfWriter
{
    private const ANCHO = 842.0;
    private const ALTO = 595.0;
    private const MARGEN = 36.0;
    private const ZONA_PIE = 34.0;
    private const ALTO_FILA = 15.0;
    private const TAM_FILA = 9.0;
    private const TAM_PIE = 7.0;

    /**
     * @param array<int, string> $encabezados
     * @param array<int, array<int, string|int>> $filas
     * @param array<string, mixed> $meta 'usuario', 'fecha_generacion', 'subtitulo' (decisiones 3 y 5).
     */
    public function generar(array $encabezados, array $filas, string $titulo, array $meta): string
    {
        $usuario = (string) ($meta['usuario'] ?? '');
        $fechaGeneracion = (string) ($meta['fecha_generacion'] ?? '');
        $subtitulo = (string) ($meta['subtitulo'] ?? '');
        $hashDatos = hash('sha256', self::canonico($encabezados, $filas));

        $anchos = $this->repartirColumnas($encabezados, $filas);

        // Paginacion (decision 4): se llena la pagina hasta tocar la zona del pie.
        $paginas = [];
        $contenido = '';
        $y = 0.0;

        $nuevaPagina = function () use (&$paginas, &$contenido, &$y, $titulo, $usuario, $fechaGeneracion, $subtitulo): void {
            $contenido = $this->encabezadoPagina($titulo, $usuario, $fechaGeneracion, $subtitulo);
            $y = $this->yPrimeraFila();
        };
        $cerrarPagina = function () use (&$paginas, &$contenido, $hashDatos): void {
            $paginas[] = $contenido . $this->piePagina(count($paginas) + 1, $hashDatos);
        };

        $nuevaPagina();
        $contenido .= $this->filaEncabezado($encabezados, $anchos, $y);

        foreach ($filas as $fila) {
            $y -= self::ALTO_FILA;
            if ($y < self::MARGEN + self::ZONA_PIE) {
                $cerrarPagina();
                $nuevaPagina();
                $contenido .= $this->filaEncabezado($encabezados, $anchos, $y);
            }
            $contenido .= $this->filaDato($fila, $anchos, $y);
        }
        $cerrarPagina();

        return $this->ensamblar(count($paginas), $paginas);
    }

    /**
     * Canonico de datos (decision 5): encabezados y valores serializados con \n.
     *
     * @param array<int, string> $encabezados
     * @param array<int, array<int, string|int>> $filas
     */
    public static function canonico(array $encabezados, array $filas): string
    {
        $lineas = array_map('strval', $encabezados);
        foreach ($filas as $fila) {
            foreach ($fila as $valor) {
                $lineas[] = (string) $valor;
            }
        }
        return implode("\n", $lineas);
    }

    // ==========================================================================
    // Maquetacion
    // ==========================================================================

    /** Y de la primera fila de la tabla (bajo el encabezado de pagina). */
    private function yPrimeraFila(): float
    {
        return self::ALTO - self::MARGEN - 58.0;
    }

    /**
     * Reparto del ancho util entre columnas proporcional a la longitud maxima
     * de cada una (encabezado y valores).
     *
     * @param array<int, string> $encabezados
     * @param array<int, array<int, string|int>> $filas
     * @return array<int, float>
     */
    private function repartirColumnas(array $encabezados, array $filas): array
    {
        $columnas = count($encabezados);
        $pesos = [];
        for ($c = 0; $c < $columnas; $c++) {
            $largo = mb_strlen((string) ($encabezados[$c] ?? ''));
            foreach ($filas as $fila) {
                $largo = max($largo, mb_strlen((string) ($fila[$c] ?? '')));
            }
            // Piso de 4 caracteres para que una columna corta no colapse.
            $pesos[$c] = max(4.0, (float) $largo);
        }
        $util = self::ANCHO - 2 * self::MARGEN;
        $total = array_sum($pesos);
        $anchos = [];
        foreach ($pesos as $peso) {
            $anchos[] = $util * $peso / $total;
        }
        return $anchos;
    }

    /** @param array<int, string> $titulo nunca vacio: se usa el param $titulo */
    private function encabezadoPagina(string $titulo, string $usuario, string $fechaGeneracion, string $subtitulo): string
    {
        $x = self::MARGEN;
        $y = self::ALTO - self::MARGEN - 12.0;
        $contenido = $this->texto($x, $y, 'CIG RESTAURANT', 'F2', 13.0);
        $y -= 16.0;
        $contenido .= $this->texto($x, $y, $titulo, 'F2', 10.0);
        if ($subtitulo !== '') {
            $y -= 12.0;
            $contenido .= $this->texto($x, $y, $subtitulo, 'F1', 8.0);
        }
        $y -= 12.0;
        $contenido .= $this->texto($x, $y, 'Generado: ' . $fechaGeneracion . ' | Usuario: ' . $usuario, 'F1', 8.0);
        return $contenido;
    }

    /**
     * Fila de encabezados de la tabla: negrita + regla inferior.
     *
     * @param array<int, string> $encabezados
     * @param array<int, float> $anchos
     */
    private function filaEncabezado(array $encabezados, array $anchos, float $y): string
    {
        $contenido = '';
        $x = self::MARGEN;
        foreach (array_values($encabezados) as $columna => $texto) {
            $ancho = $anchos[$columna] ?? 0.0;
            $contenido .= $this->texto($x + 2.0, $y, $this->truncar((string) $texto, $ancho), 'F2', self::TAM_FILA);
            $x += $ancho;
        }
        // Regla inferior del encabezado.
        $contenido .= sprintf(
            "%.2F %.2F %.2F 0.60 re f\n",
            self::MARGEN,
            $y - 4.0,
            self::ANCHO - 2 * self::MARGEN,
        );
        return $contenido;
    }

    /**
     * Fila de datos.
     *
     * @param array<int, string|int> $fila
     * @param array<int, float> $anchos
     */
    private function filaDato(array $fila, array $anchos, float $y): string
    {
        $contenido = '';
        $x = self::MARGEN;
        foreach ($anchos as $columna => $ancho) {
            $valor = (string) ($fila[$columna] ?? '');
            $contenido .= $this->texto($x + 2.0, $y, $this->truncar($valor, $ancho), 'F1', self::TAM_FILA);
            $x += $ancho;
        }
        return $contenido;
    }

    /** Pie de pagina (decision 5): hash de datos + numeracion. */
    private function piePagina(int $numero, string $hashDatos): string
    {
        $y = self::MARGEN / 2 + 6.0;
        $contenido = $this->texto(self::MARGEN, $y, 'SHA-256: ' . $hashDatos, 'F1', self::TAM_PIE);
        $pagina = 'Página ' . $numero;
        $ancho = strlen($pagina) * 0.5 * self::TAM_PIE;
        $contenido .= $this->texto(self::ANCHO - self::MARGEN - $ancho, $y, $pagina, 'F1', self::TAM_PIE);
        return $contenido;
    }

    // ==========================================================================
    // Operadores PDF
    // ==========================================================================

    /** Operador de texto escapado y en CP1252 (decisiones 2 y 6). */
    private function texto(float $x, float $y, string $texto, string $fuente, float $tamano): string
    {
        return sprintf(
            "BT /%s %.2F Tf %.2F %.2F Td (%s) Tj ET\n",
            $fuente,
            $tamano,
            $x,
            $y,
            $this->escapar($texto)
        );
    }

    /** UTF-8 -> CP1252 (//TRANSLIT) + escape de ( ) \. */
    private function escapar(string $texto): string
    {
        $cp1252 = @iconv('UTF-8', 'Windows-1252//TRANSLIT', $texto);
        if ($cp1252 === false) {
            $cp1252 = (string) @iconv('UTF-8', 'Windows-1252//IGNORE', $texto);
        }
        return str_replace(['\\', '(', ')'], ['\\\\', '\\(', '\\)'], $cp1252);
    }

    /** Trunca al ancho de columna (decision 4): ~0.55 pt por caracter de Helvetica. */
    private function truncar(string $texto, float $ancho): string
    {
        $maximo = (int) floor(($ancho - 4.0) / (0.55 * self::TAM_FILA));
        if ($maximo < 1) {
            return '';
        }
        $cp1252 = @iconv('UTF-8', 'Windows-1252//TRANSLIT', $texto);
        if (is_string($cp1252) && strlen($cp1252) > $maximo) {
            $cortado = substr($cp1252, 0, max(1, $maximo - 1)) . '…';
            // Elipsis en CP1252 no existe: puntos suspensivos ASCII.
            $cortado = substr($cp1252, 0, max(1, $maximo - 3)) . '...';
            return $cortado;
        }
        return $texto;
    }

    // ==========================================================================
    // Ensamblado del archivo (objetos + xref + trailer)
    // ==========================================================================

    /** @param array<int, string> $paginas streams de contenido por pagina */
    private function ensamblar(int $total, array $paginas): string
    {
        // Numeracion: 1 catalogo, 2 paginas, 3-4 fuentes, luego pagina y stream por hoja.
        $objetos = [];
        $objetos[1] = "1 0 obj\n<< /Type /Catalog /Pages 2 0 R >>\nendobj\n";

        $kids = [];
        for ($i = 0; $i < $total; $i++) {
            $kids[] = sprintf('%d 0 R', 5 + 2 * $i);
        }
        $objetos[2] = sprintf("2 0 obj\n<< /Type /Pages /Kids [%s] /Count %d >>\nendobj\n", implode(' ', $kids), $total);
        $objetos[3] = "3 0 obj\n<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica /Encoding /WinAnsiEncoding >>\nendobj\n";
        $objetos[4] = "4 0 obj\n<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica-Bold /Encoding /WinAnsiEncoding >>\nendobj\n";

        foreach (array_values($paginas) as $indice => $contenido) {
            $numeroPagina = 5 + 2 * $indice;
            $numeroStream = $numeroPagina + 1;
            $objetos[$numeroPagina] = sprintf(
                "%d 0 obj\n<< /Type /Page /Parent 2 0 R /MediaBox [0 0 %.2F %.2F] /Resources << /Font << /F1 3 0 R /F2 4 0 R >> >> /Contents %d 0 R >>\nendobj\n",
                $numeroPagina,
                self::ANCHO,
                self::ALTO,
                $numeroStream
            );
            $objetos[$numeroStream] = sprintf(
                "%d 0 obj\n<< /Length %d >>\nstream\n%s\nendstream\nendobj\n",
                $numeroStream,
                strlen($contenido),
                $contenido
            );
        }

        $pdf = "%PDF-1.4\n";
        $offsets = [];
        $posicion = strlen($pdf);
        ksort($objetos);
        foreach ($objetos as $numero => $objeto) {
            $offsets[$numero] = $posicion;
            $pdf .= $objeto;
            $posicion += strlen($objeto);
        }

        $inicioXref = $posicion;
        $totalObjetos = count($objetos) + 1;
        $xref = sprintf("xref\n0 %d\n0000000000 65535 f \n", $totalObjetos);
        for ($numero = 1; $numero <= count($objetos); $numero++) {
            $xref .= sprintf("%010d 00000 n \n", $offsets[$numero]);
        }
        $trailer = sprintf("trailer\n<< /Size %d /Root 1 0 R >>\nstartxref\n%d\n%%%%EOF\n", $totalObjetos, $inicioXref);

        return $pdf . $xref . $trailer;
    }
}
