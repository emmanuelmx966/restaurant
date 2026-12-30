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
 * @latest edition 2026-12-31
 */

declare(strict_types=1);

namespace Cig\Modules\Configuracion;

use Cig\Core\Config;
use Cig\Core\ConfigWriter;
use Cig\Core\Request;
use Cig\Core\Response;
use Cig\Core\UnauthorizedException;
use Cig\Core\ValidationException;
use Cig\Security\AuditLogger;
use Cig\Security\MfaService;
use Cig\Security\PasswordHasher;
use Cig\Security\SessionManager;
use Cig\Security\Validator;

/**
 * Endpoints HTTP del modulo Configuracion:
 *
 * - GET  /api/configuracion      (ADMIN, GERENTE, INVITADO_AUDITORIA)
 * - PUT  /api/configuracion      (solo ADMIN): subconjunto de claves editables
 * - GET  /api/configuracion/mfa  (ADMIN, GERENTE, INVITADO_AUDITORIA)
 * - PUT  /api/configuracion/mfa  (solo ADMIN): politicas MFA por rol
 *
 * La logica de negocio (validaciones y persistencia) vive aqui porque es fina:
 * se usa Config/ConfigWriter/MfaService directamente, sin service propio.
 */
final class ConfiguracionController
{
    /** Roles validos de la politica MFA (5 roles del sistema). */
    private const ROLES = ['ADMIN', 'GERENTE', 'CAJERO', 'COCINA', 'INVITADO_AUDITORIA'];

    public function __construct(
        private readonly Config $config,
        private readonly ConfigWriter $writer,
        private readonly MfaService $mfa,
        private readonly PasswordHasher $hasher,
        private readonly AuditLogger $audit,
        private readonly SessionManager $sesion
    ) {
    }

    /** GET /api/configuracion: configuracion general + temas + politicas MFA + algoritmo. */
    public function index(Request $req, array $params): Response
    {
        return Response::json(['data' => $this->vistaConfiguracion()]);
    }

    /**
     * PUT /api/configuracion (solo ADMIN): body con subconjunto de claves
     * editables; persiste con ConfigWriter->merge('app', ...) y refleja en
     * memoria con Config->set para la respuesta.
     */
    public function update(Request $req, array $params): Response
    {
        $cuerpo = $req->body();
        if ($cuerpo === []) {
            throw new ValidationException('Datos de configuración inválidos.', [
                'cuerpo' => ['Envíe al menos una clave editable.'],
            ]);
        }

        $estadoAnterior = $this->extraerEditables();
        [$overrides, $sets] = $this->validar($cuerpo);

        // Persistencia: merge sobre config/app.php (anida iva/caja correctamente).
        $this->writer->merge('app', $overrides);
        // Reflejo en memoria para la respuesta inmediata.
        foreach ($sets as $clave => $valor) {
            $this->config->set($clave, $valor);
        }

        $estadoNuevo = $this->extraerEditables();
        $this->audit->log(
            'CONFIGURACION_ACTUALIZADA',
            'configuracion',
            'app',
            $estadoAnterior,
            $estadoNuevo,
            ['usuario_id' => $this->usuarioId()]
        );

        return Response::json(['data' => $this->vistaConfiguracion()]);
    }

    /** GET /api/configuracion/mfa: politicas MFA por rol. */
    public function mfaIndex(Request $req, array $params): Response
    {
        return Response::json(['data' => ['politicas' => $this->mfa->politicas()]]);
    }

    /** PUT /api/configuracion/mfa (solo ADMIN) {politicas: [{rol, requerido}]}. */
    public function mfaUpdate(Request $req, array $params): Response
    {
        $cuerpo = $req->body();
        $politicas = $cuerpo['politicas'] ?? null;
        if (!is_array($politicas) || $politicas === []) {
            throw new ValidationException('Datos de política MFA inválidos.', [
                'politicas' => ['Envíe al menos una política: [{rol, requerido}].'],
            ]);
        }

        $anteriores = [];
        foreach ($this->mfa->politicas() as $fila) {
            $anteriores[(string) $fila['rol']] = (bool) filter_var($fila['requerido'], FILTER_VALIDATE_BOOL);
        }

        // Upserts independientes (sin transaccion, decision del modulo).
        $aplicadas = [];
        foreach (array_values($politicas) as $indice => $politica) {
            if (!is_array($politica)) {
                throw new ValidationException('Datos de política MFA inválidos.', [
                    'politicas.' . $indice => ['Cada política debe ser un objeto {rol, requerido}.'],
                ]);
            }
            $validador = Validator::make($politica, [
                'rol' => 'required|in:' . implode(',', self::ROLES),
                'requerido' => 'required|boolean',
            ]);
            if ($validador->fails()) {
                throw new ValidationException('Datos de política MFA inválidos.', [
                    'politicas.' . $indice => array_values($validador->errors())[0] ?? ['Política inválida.'],
                ]);
            }
            $datos = $validador->validated();
            $rol = (string) $datos['rol'];
            $requerido = filter_var($datos['requerido'], FILTER_VALIDATE_BOOL);
            $this->mfa->setPolitica($rol, $requerido);
            $aplicadas[] = ['rol' => $rol, 'requerido' => $requerido];
        }

        $this->audit->log(
            'MFA_POLITICA_ACTUALIZADA',
            'mfa_config',
            'politicas',
            ['politicas' => $anteriores],
            ['politicas' => $aplicadas],
            ['usuario_id' => $this->usuarioId()]
        );

        return Response::json(['data' => ['politicas' => $this->mfa->politicas()]]);
    }

    // ==========================================================================
    // Privados
    // ==========================================================================

    /**
     * Vista completa de la configuracion (contrato del modulo).
     *
     * @return array<string, mixed>
     */
    private function vistaConfiguracion(): array
    {
        return [
            'general' => [
                'url' => (string) $this->config->get('app.url', ''),
                'timezone' => (string) $this->config->get('app.timezone', 'America/Tijuana'),
                'moneda' => (string) $this->config->get('app.moneda', 'MXN'),
                'iva' => [
                    'tasa' => (string) $this->config->get('app.iva.tasa', '16.00'),
                    'incluido_en_precio' => (bool) $this->config->get('app.iva.incluido_en_precio', true),
                ],
                'tema' => (string) $this->config->get('app.tema', 'theme-light'),
                'por_pagina' => (int) $this->config->get('app.por_pagina', 20),
                'propina_sugerida' => (string) $this->config->get('app.propina_sugerida', '0.00'),
                'reserva_duracion_minutos' => (int) $this->config->get('app.reserva_duracion_minutos', 90),
                'caja' => [
                    'tolerancia_porcentaje' => (string) $this->config->get('app.caja.tolerancia_porcentaje', '1.00'),
                ],
            ],
            'temas' => (array) $this->config->get('themes.disponibles', []),
            'mfa' => $this->mfa->politicas(),
            'algoritmo_password' => $this->hasher->algoritmo(),
        ];
    }

    /**
     * Validacion del cuerpo de PUT /api/configuracion: SOLO claves editables
     * (cualquier otra => ValidationException 'Clave no editable: {k}'). Se
     * aceptan claves con punto ('iva.tasa') y objetos anidados ('iva' => {...}).
     *
     * @param array<string, mixed> $cuerpo
     * @return array{0: array<string, mixed>, 1: array<string, mixed>} [overrides para ConfigWriter, sets en memoria]
     */
    private function validar(array $cuerpo): array
    {
        // Normalizacion: objetos anidados iva/caja -> claves con punto.
        $plano = [];
        foreach ($cuerpo as $clave => $valor) {
            $clave = (string) $clave;
            if (($clave === 'iva' || $clave === 'caja')) {
                if (!is_array($valor)) {
                    $plano[$clave] = $valor; // dispara 'Clave no editable' abajo.
                    continue;
                }
                foreach ($valor as $subclave => $subvalor) {
                    $plano[$clave . '.' . $subclave] = $subvalor;
                }
                continue;
            }
            $plano[$clave] = $valor;
        }

        $reglas = [
            // URL publica del sistema: '' o URL COMPLETA con esquema http/https
            // (verificacion fina abajo). Nunca un hostname suelto: era el valor
            // que producia rutas internas rotas al concatenarse (TASK-PENTEST-001).
            'url' => 'max_bytes:255',
            'timezone' => 'max_bytes:64',
            'moneda' => 'in:MXN,USD',
            'tema' => 'max_bytes:64',
            'por_pagina' => 'integer|min:5|max:100',
            'propina_sugerida' => 'money',
            'reserva_duracion_minutos' => 'integer|min:15|max:480',
            'iva.tasa' => 'money',
            'iva.incluido_en_precio' => 'boolean',
            'caja.tolerancia_porcentaje' => 'money',
        ];

        $errores = [];
        $aValidar = [];
        foreach ($plano as $clave => $valor) {
            if (!array_key_exists($clave, $reglas)) {
                $errores[$clave] = [sprintf('Clave no editable: %s', $clave)];
                continue;
            }
            $aValidar[$clave] = $valor;
        }
        if ($errores !== []) {
            throw new ValidationException('Datos de configuración inválidos.', $errores);
        }

        $validador = Validator::make($aValidar, array_intersect_key($reglas, $aValidar));
        $errores = $validador->fails() ? $validador->errors() : [];
        $validados = $validador->validated();

        // Rangos de los montos: Validator aplica max/min por LONGITUD a los
        // strings, asi que el rango numerico de las tasas se verifica con
        // bccomp (comparacion decimal exacta, no aritmetica de montos).
        $rangos = [
            'propina_sugerida' => ['0', null],
            'iva.tasa' => ['0', '100'],
            'caja.tolerancia_porcentaje' => ['0', '100'],
        ];
        foreach ($rangos as $clave => [$minimo, $maximo]) {
            if (!array_key_exists($clave, $validados)) {
                continue;
            }
            $valor = (string) $validados[$clave];
            $fuera = bccomp($valor, $minimo, 4) < 0
                || ($maximo !== null && bccomp($valor, $maximo, 4) > 0);
            if ($fuera) {
                $mensaje = $maximo === null
                    ? sprintf('El valor de %s debe ser mayor o igual que %s.', $clave, $minimo)
                    : sprintf('El valor de %s debe estar entre %s y %s.', $clave, $minimo, $maximo);
                $errores[$clave] = [$mensaje];
            }
        }
        // URL del sistema (correccion TASK-PENTEST-001): '' o URL COMPLETA con
        // esquema http/https; el hostname suelto que producia las rutas rotas
        // '/localhost/...' se rechaza en el mismo lote de errores.
        if (array_key_exists('url', $validados)) {
            $url = trim((string) $validados['url']);
            if ($url !== ''
                && preg_match('~^https?://[A-Za-z0-9](?:[A-Za-z0-9\-]{0,61}[A-Za-z0-9])?(?:\.[A-Za-z0-9](?:[A-Za-z0-9\-]{0,61}[A-Za-z0-9])?)*(?::\d{1,5})?$~i', $url) !== 1
            ) {
                $errores['url'] = ['La URL del sistema debe ser una URL completa con http:// o https:// (por ejemplo https://cig.midominio.com) o estar vacía.'];
            }
        }
        if ($errores !== []) {
            throw new ValidationException('Datos de configuración inválidos.', $errores);
        }

        // Validaciones extra que Validator no expresa.
        if (array_key_exists('timezone', $validados)
            && !in_array((string) $validados['timezone'], timezone_identifiers_list(), true)) {
            throw new ValidationException('Datos de configuración inválidos.', [
                'timezone' => ['La zona horaria no es un identificador IANA válido.'],
            ]);
        }
        $temas = array_keys((array) $this->config->get('themes.disponibles', []));
        if (array_key_exists('tema', $validados) && !in_array((string) $validados['tema'], $temas, true)) {
            throw new ValidationException('Datos de configuración inválidos.', [
                'tema' => ['El tema no está entre los disponibles.'],
            ]);
        }

        // Overrides anidados para ConfigWriter + sets con notacion de punto.
        $overrides = [];
        $sets = [];
        foreach ($validados as $clave => $valor) {
            if ($clave === 'iva.tasa' || $clave === 'iva.incluido_en_precio') {
                $valorFinal = $clave === 'iva.incluido_en_precio'
                    ? filter_var($valor, FILTER_VALIDATE_BOOL)
                    : $valor;
                $overrides['iva'][substr($clave, 4)] = $valorFinal;
            } elseif ($clave === 'caja.tolerancia_porcentaje') {
                $overrides['caja']['tolerancia_porcentaje'] = $valor;
                $valorFinal = $valor;
            } else {
                $overrides[$clave] = $valor;
                $valorFinal = $valor;
            }
            $sets['app.' . $clave] = $valorFinal;
        }
        return [$overrides, $sets];
    }

    /**
     * Estado saneado de las claves editables (para auditoria anterior/nuevo).
     *
     * @return array<string, mixed>
     */
    private function extraerEditables(): array
    {
        $vista = $this->vistaConfiguracion();
        return $vista['general'];
    }

    /** Usuario autenticado de la sesion (auth middleware ya valido acceso). */
    private function usuarioId(): string
    {
        $usuario = $this->sesion->usuario();
        $id = $usuario['id'] ?? null;
        if (!is_string($id) || $id === '') {
            throw new UnauthorizedException();
        }
        return $id;
    }
}
