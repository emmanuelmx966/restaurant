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

use function Cig\Core\e;

/**
 * Helpers de formularios accesibles: campos con label for/id, mensajes de error
 * vinculados por aria-describedby y ayuda contextual.
 */

if (!function_exists('cig_atributos_campo')) {
    /**
     * Serializa un array de atributos HTML a string (escapando valores).
     * Los valores true renderizan solo el nombre del atributo; false/null se omiten.
     *
     * @param array<string, mixed> $attrs
     */
    function cig_atributos_campo(array $attrs): string
    {
        $salida = [];
        foreach ($attrs as $nombre => $valor) {
            if ($valor === false || $valor === null) {
                continue;
            }
            $nombreAttr = preg_replace('/[^a-zA-Z0-9_:.-]/', '', (string) $nombre) ?? '';
            if ($nombreAttr === '') {
                continue;
            }
            if ($valor === true) {
                $salida[] = $nombreAttr;
                continue;
            }
            $salida[] = $nombreAttr . '="' . e((string) $valor) . '"';
        }
        return $salida === [] ? '' : ' ' . implode(' ', $salida);
    }
}

if (!function_exists('cig_id_campo')) {
    /** Genera un id valido para el campo a partir de su nombre (guiones bajos a guiones). */
    function cig_id_campo(string $nombre): string
    {
        $id = trim(preg_replace('/[^a-zA-Z0-9-]+/', '-', $nombre) ?? '', '-');
        return $id === '' ? 'campo' : 'campo-' . $id;
    }
}

if (!function_exists('cig_etiqueta_campo')) {
    /** Renderiza el label con marca de obligatorio accesible. */
    function cig_etiqueta_campo(string $nombre, string $etiqueta, bool $obligatorio): string
    {
        $marca = $obligatorio
            ? ' <span class="etiqueta-obligatoria" aria-hidden="true">*</span>'
                . '<span class="sr-only">(obligatorio)</span>'
            : '';
        return '<label class="campo-etiqueta" for="' . e(cig_id_campo($nombre)) . '">'
            . e($etiqueta) . $marca . '</label>';
    }
}

if (!function_exists('cig_describedby_campo')) {
    /** Construye el valor de aria-describedby con ayuda y error del campo. */
    function cig_describedby_campo(string $nombre, bool $conAyuda, bool $conError): string
    {
        $ids = [];
        if ($conAyuda) {
            $ids[] = cig_id_campo($nombre) . '-ayuda';
        }
        if ($conError) {
            $ids[] = cig_id_campo($nombre) . '-error';
        }
        return $ids === [] ? '' : ' aria-describedby="' . e(implode(' ', $ids)) . '"';
    }
}

if (!function_exists('cig_ayuda_campo')) {
    /** Renderiza el texto de ayuda del campo. */
    function cig_ayuda_campo(string $nombre, ?string $ayuda): string
    {
        if ($ayuda === null || $ayuda === '') {
            return '';
        }
        return '<p class="ayuda" id="' . e(cig_id_campo($nombre)) . '-ayuda">' . e($ayuda) . '</p>';
    }
}

if (!function_exists('cig_error_campo')) {
    /** Renderiza el mensaje de error del campo. */
    function cig_error_campo(string $nombre, ?string $error): string
    {
        if ($error === null || $error === '') {
            return '';
        }
        include_once __DIR__ . '/iconos.php';
        return '<p class="campo-error" id="' . e(cig_id_campo($nombre)) . '-error">'
            . cig_icono('alerta', 'icono-chica')
            . '<span>' . e($error) . '</span></p>';
    }
}

if (!function_exists('cig_campo')) {
    /**
     * Campo de formulario (input) con etiqueta, ayuda y error accesibles.
     *
     * @param string      $nombre       Atributo name (tambien deriva el id).
     * @param string      $etiqueta     Texto del label.
     * @param array       $attrs        Atributos extra del input (placeholder, autocomplete, min, max...).
     *                                  Clave especial 'ayuda': texto de ayuda contextual.
     * @param string|null $valor        Valor actual (repoblado por el controlador).
     * @param string|null $error        Mensaje de error del backend para este campo.
     * @param bool        $obligatorio  Marca el campo como requerido.
     * @param string      $tipo         type del input (text, email, password, number...).
     */
    function cig_campo(
        string $nombre,
        string $etiqueta,
        array $attrs = [],
        ?string $valor = null,
        ?string $error = null,
        bool $obligatorio = false,
        string $tipo = 'text'
    ): string {
        $ayuda = isset($attrs['ayuda']) && is_string($attrs['ayuda']) ? $attrs['ayuda'] : null;
        unset($attrs['ayuda']);

        $conError = $error !== null && $error !== '';
        $claseError = $conError ? ' error-input' : '';

        $attrsInput = array_merge($attrs, [
            'type' => $tipo,
            'id' => cig_id_campo($nombre),
            'name' => $nombre,
            'value' => (string) ($valor ?? ''),
            'aria-invalid' => $conError ? 'true' : null,
        ]);
        if ($obligatorio) {
            $attrsInput['required'] = true;
        }

        return '<div class="campo' . ($conError ? ' campo-con-error' : '') . '">'
            . cig_etiqueta_campo($nombre, $etiqueta, $obligatorio)
            . '<input class="control' . $claseError . '"'
            . cig_atributos_campo($attrsInput)
            . cig_describedby_campo($nombre, $ayuda !== null, $conError)
            . '>'
            . cig_ayuda_campo($nombre, $ayuda)
            . cig_error_campo($nombre, $error)
            . '</div>';
    }
}

if (!function_exists('cig_campo_select')) {
    /**
     * Campo select con opciones [valor => etiquiqueta].
     *
     * @param string               $nombre       Atributo name.
     * @param string               $etiqueta     Texto del label.
     * @param array<string,string> $opciones     Opciones del select.
     * @param string|null          $valorActual  Valor seleccionado.
     * @param array                $attrs        Atributos extra (incluye 'ayuda' y 'placeholder' para opcion vacia).
     * @param string|null          $error        Mensaje de error del backend.
     * @param bool                 $obligatorio  Marca el campo como requerido.
     */
    function cig_campo_select(
        string $nombre,
        string $etiqueta,
        array $opciones,
        ?string $valorActual = null,
        array $attrs = [],
        ?string $error = null,
        bool $obligatorio = false
    ): string {
        $ayuda = isset($attrs['ayuda']) && is_string($attrs['ayuda']) ? $attrs['ayuda'] : null;
        $placeholder = isset($attrs['placeholder']) && is_string($attrs['placeholder']) ? $attrs['placeholder'] : null;
        unset($attrs['ayuda'], $attrs['placeholder']);

        $conError = $error !== null && $error !== '';

        $htmlOpciones = '';
        if ($placeholder !== null) {
            $htmlOpciones .= '<option value="">' . e($placeholder) . '</option>';
        }
        foreach ($opciones as $valor => $texto) {
            $seleccionada = ((string) $valor) === ((string) ($valorActual ?? ''));
            $htmlOpciones .= '<option value="' . e((string) $valor) . '"'
                . ($seleccionada ? ' selected' : '') . '>' . e((string) $texto) . '</option>';
        }

        $attrsSelect = array_merge($attrs, [
            'id' => cig_id_campo($nombre),
            'name' => $nombre,
            'aria-invalid' => $conError ? 'true' : null,
        ]);
        if ($obligatorio) {
            $attrsSelect['required'] = true;
        }

        return '<div class="campo' . ($conError ? ' campo-con-error' : '') . '">'
            . cig_etiqueta_campo($nombre, $etiqueta, $obligatorio)
            . '<select class="control' . ($conError ? ' error-input' : '') . '"'
            . cig_atributos_campo($attrsSelect)
            . cig_describedby_campo($nombre, $ayuda !== null, $conError)
            . '>'
            . $htmlOpciones
            . '</select>'
            . cig_ayuda_campo($nombre, $ayuda)
            . cig_error_campo($nombre, $error)
            . '</div>';
    }
}

if (!function_exists('cig_campo_textarea')) {
    /**
     * Campo textarea con etiqueta, ayuda y error accesibles.
     *
     * @param string      $nombre       Atributo name.
     * @param string      $etiqueta     Texto del label.
     * @param array       $attrs        Atributos extra (rows, maxlength, placeholder, 'ayuda').
     * @param string|null $valor        Contenido actual.
     * @param string|null $error        Mensaje de error del backend.
     * @param bool        $obligatorio  Marca el campo como requerido.
     */
    function cig_campo_textarea(
        string $nombre,
        string $etiqueta,
        array $attrs = [],
        ?string $valor = null,
        ?string $error = null,
        bool $obligatorio = false
    ): string {
        $ayuda = isset($attrs['ayuda']) && is_string($attrs['ayuda']) ? $attrs['ayuda'] : null;
        unset($attrs['ayuda']);

        $conError = $error !== null && $error !== '';
        if (!isset($attrs['rows'])) {
            $attrs['rows'] = 4;
        }

        $attrsArea = array_merge($attrs, [
            'id' => cig_id_campo($nombre),
            'name' => $nombre,
            'aria-invalid' => $conError ? 'true' : null,
        ]);
        if ($obligatorio) {
            $attrsArea['required'] = true;
        }

        return '<div class="campo' . ($conError ? ' campo-con-error' : '') . '">'
            . cig_etiqueta_campo($nombre, $etiqueta, $obligatorio)
            . '<textarea class="control' . ($conError ? ' error-input' : '') . '"'
            . cig_atributos_campo($attrsArea)
            . cig_describedby_campo($nombre, $ayuda !== null, $conError)
            . '>' . e((string) ($valor ?? '')) . '</textarea>'
            . cig_ayuda_campo($nombre, $ayuda)
            . cig_error_campo($nombre, $error)
            . '</div>';
    }
}
