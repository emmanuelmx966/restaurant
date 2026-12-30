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
use function Cig\Core\format_datetime_es;

include_once dirname(__DIR__) . '/components/iconos.php';
include_once dirname(__DIR__) . '/components/badge.php';
include_once dirname(__DIR__) . '/components/form.php';

// Esta pagina requiere la utilidad de QR para configurar MFA.
$GLOBALS['__cig_con_qr'] = true;

/**
 * Perfil propio: informacion de la cuenta, apariencia (tema) y MFA.
 * Contratos: POST /perfil/tema, GET /perfil/mfa/setup, POST /perfil/mfa/activar,
 * POST /perfil/mfa/desactivar (docs/DEVELOPMENT.md seccion 12).
 */

/** @var array $usuario Usuario autenticado. */
$usuario = $usuario ?? [];
/** @var bool $mfaActivo MFA configurado para el usuario. */
$mfaActivo = $mfaActivo ?? false;
/** @var bool $politicaRolMfa El rol del usuario exige MFA. */
$politicaRolMfa = $politicaRolMfa ?? false;
/** @var string|null $ultimoAcceso Fecha/hora del ultimo acceso (formato BD). */
$ultimoAcceso = $ultimoAcceso ?? null;
/** @var string $tema Tema activo. */
$tema = $tema ?? 'theme-light';
/** @var array<string,string> $temasDisponibles Temas del sistema. */
$temasDisponibles = $temasDisponibles ?? [];

$tiposInsigniaRol = [
    'ADMIN' => 'info',
    'GERENTE' => 'exito',
    'CAJERO' => 'advertencia',
    'COCINA' => 'neutral',
    'INVITADO_AUDITORIA' => 'neutral',
];
$tipoRol = $tiposInsigniaRol[$usuario['rol'] ?? ''] ?? 'neutral';

$esInvitado = ($usuario['rol'] ?? '') === 'INVITADO_AUDITORIA';
if ($esInvitado) {
    $empleadoTexto = 'Invitado de auditoría (sin empleado)';
} elseif (!empty($usuario['empleado_id'])) {
    $empleadoTexto = 'Vinculado';
} else {
    $empleadoTexto = 'No vinculado';
}
?>
<div class="cabecera-pagina">
    <div>
        <h1>Perfil</h1>
        <p class="texto-suave">Información de su cuenta, apariencia y seguridad</p>
    </div>
</div>

<div class="grid-2">
    <section class="tarjeta" aria-labelledby="titulo-info-cuenta">
        <div class="tarjeta-encabezado">
            <h2 class="tarjeta-titulo" id="titulo-info-cuenta">Información de la cuenta</h2>
        </div>
        <div class="tarjeta-cuerpo">
            <dl class="listado-datos">
                <div class="listado-dato">
                    <dt>Nombre</dt>
                    <dd><?= e((string) ($usuario['nombre_completo'] ?? '')) ?></dd>
                </div>
                <div class="listado-dato">
                    <dt>Correo</dt>
                    <dd><?= e((string) ($usuario['email'] ?? '')) ?></dd>
                </div>
                <div class="listado-dato">
                    <dt>Rol</dt>
                    <dd><?= cig_insignia((string) ($usuario['rol'] ?? ''), $tipoRol) ?></dd>
                </div>
                <div class="listado-dato">
                    <dt>Empleado</dt>
                    <dd>
                        <?php if (!$esInvitado && !empty($usuario['empleado_id'])): ?>
                            Vinculado <code class="codigo-inline"><?= e((string) $usuario['empleado_id']) ?></code>
                        <?php else: ?>
                            <?= e($empleadoTexto) ?>
                        <?php endif; ?>
                    </dd>
                </div>
                <div class="listado-dato">
                    <dt>Último acceso</dt>
                    <dd><?= $ultimoAcceso !== null && $ultimoAcceso !== ''
                        ? e(format_datetime_es($ultimoAcceso))
                        : 'Sin registro' ?></dd>
                </div>
            </dl>
        </div>
    </section>

    <section class="tarjeta" aria-labelledby="titulo-apariencia">
        <div class="tarjeta-encabezado">
            <h2 class="tarjeta-titulo" id="titulo-apariencia">Apariencia</h2>
        </div>
        <div class="tarjeta-cuerpo">
            <p class="texto-suave texto-chico">Elija el tema visual del sistema. Se aplica de inmediato.</p>
            <?php if ($temasDisponibles !== []): ?>
                <div class="tema-opciones" role="radiogroup" aria-labelledby="titulo-apariencia">
                    <?php foreach ($temasDisponibles as $clave => $etiqueta): ?>
                        <label class="tema-opcion">
                            <input type="radio" name="tema" value="<?= e($clave) ?>"
                                   class="selector-tema"<?= $clave === $tema ? ' checked' : '' ?>>
                            <span class="tema-muestra tema-muestra-<?= e($clave) ?>" aria-hidden="true">
                                <span class="m-dot m-fondo"></span>
                                <span class="m-dot m-superficie"></span>
                                <span class="m-dot m-primario"></span>
                            </span>
                            <span class="tema-opcion-texto"><?= e($etiqueta) ?></span>
                        </label>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </div>
    </section>
</div>

<section class="tarjeta tarjeta-mfa" aria-labelledby="titulo-mfa">
    <div class="tarjeta-encabezado">
        <h2 class="tarjeta-titulo" id="titulo-mfa">Autenticación multifactor (MFA)</h2>
        <p id="estado-mfa" class="tarjeta-estado">
            <?= cig_insignia($mfaActivo ? 'Activa' : 'Inactiva', $mfaActivo ? 'exito' : 'neutral') ?>
        </p>
    </div>
    <div class="tarjeta-cuerpo">
        <div class="alerta alerta-aviso<?= $politicaRolMfa ? '' : ' oculto' ?>" role="note">
            <?= cig_icono('alerta', 'icono-chica') ?>
            <p>Su rol exige MFA obligatorio.</p>
        </div>

        <div class="alerta alerta-error oculto" role="alert" id="error-mfa">
            <?= cig_icono('error', 'icono-chica') ?>
            <p id="error-mfa-texto"></p>
        </div>

        <?php if (!$mfaActivo): ?>
            <p class="texto-suave">Añada una segunda capa de seguridad con su aplicación de autenticación.</p>
            <button type="button" id="btn-activar-mfa" class="btn btn-primario">
                <?= cig_icono('qr', 'icono-chica') ?>
                <span class="btn-texto">Activar MFA</span>
            </button>

            <div id="panel-setup-mfa" class="panel-setup-mfa oculto">
                <ol class="listado listado-pasos">
                    <li>Instale una aplicación de autenticación (Google Authenticator, Authy, FreeOTP).</li>
                    <li>Escanee el código QR o copie el secreto manualmente.</li>
                    <li>Introduzca el código de 6 dígitos para confirmar.</li>
                </ol>

                <div class="setup-mfa-datos">
                    <div id="qr-mfa" class="qr-mfa" role="img"
                         aria-label="Código QR de configuración de la autenticación multifactor"></div>
                    <div class="setup-mfa-secreto">
                        <p class="texto-chico texto-suave">Secreto (guárdelo en un lugar seguro):</p>
                        <p class="secreto-envoltura">
                            <code id="secreto-mfa" class="codigo-secreto">--</code>
                            <button type="button" id="btn-copiar-secreto" class="btn btn-secundario btn-sm">
                                <?= cig_icono('copiar', 'icono-chica') ?>
                                <span class="btn-texto">Copiar secreto</span>
                            </button>
                        </p>
                        <p id="aviso-qr" class="ayuda oculto">No se pudo generar el código QR; configure su aplicación con el secreto manualmente.</p>
                    </div>
                </div>

                <?= cig_campo(
                    'codigo_totp',
                    'Código de confirmación',
                    [
                        'inputmode' => 'numeric',
                        'autocomplete' => 'one-time-code',
                        'placeholder' => '6 dígitos',
                        'maxlength' => 10,
                        'pattern' => '[0-9]+',
                        'ayuda' => 'Código actual que muestra su aplicación de autenticación.',
                    ],
                    null,
                    null,
                    true,
                    'text'
                ) ?>

                <div class="acciones-formulario">
                    <button type="button" id="btn-confirmar-mfa" class="btn btn-exito">
                        <?= cig_icono('candado', 'icono-chica') ?>
                        <span class="btn-texto">Confirmar activación</span>
                    </button>
                </div>
            </div>
        <?php else: ?>
            <p class="texto-suave">Su cuenta exige un código de un solo uso al iniciar sesión.</p>
            <?php if (!$politicaRolMfa): ?>
                <form id="form-desactivar-mfa" novalidate>
                    <p class="texto-chico texto-suave">Para desactivar MFA verifique un código actual y su contraseña.</p>
                    <div class="grid-2">
                        <?= cig_campo(
                            'codigo_desactivar',
                            'Código actual',
                            [
                                'inputmode' => 'numeric',
                                'autocomplete' => 'one-time-code',
                                'placeholder' => '6 dígitos',
                                'maxlength' => 10,
                            ],
                            null,
                            null,
                            true,
                            'text'
                        ) ?>
                        <?= cig_campo(
                            'password_desactivar',
                            'Contraseña',
                            ['autocomplete' => 'current-password'],
                            null,
                            null,
                            true,
                            'password'
                        ) ?>
                    </div>
                    <div class="acciones-formulario">
                        <button type="submit" id="btn-desactivar-mfa" class="btn btn-peligro">
                            <?= cig_icono('cerrar', 'icono-chica') ?>
                            <span class="btn-texto">Desactivar MFA</span>
                        </button>
                    </div>
                </form>
            <?php endif; ?>
        <?php endif; ?>
    </div>
</section>

<script>
(function () {
    'use strict';

    document.addEventListener('DOMContentLoaded', function () {
        if (!window.CIG) {
            return;
        }

        var errorCaja = document.getElementById('error-mfa');
        var errorTexto = document.getElementById('error-mfa-texto');

        function mostrarError(mensaje) {
            if (!errorCaja || !errorTexto) {
                CIG.toast(mensaje, 'error');
                return;
            }
            errorTexto.textContent = mensaje;
            errorCaja.classList.remove('oculto');
        }

        function ocultarError() {
            if (errorCaja) {
                errorCaja.classList.add('oculto');
            }
        }

        function valorCampo(id) {
            var campo = document.getElementById(id);
            return campo ? String(campo.value || '').trim() : '';
        }

        // ----- Apariencia: cambio de tema inmediato (CIG.cambiarTema persiste). -----
        var radios = document.querySelectorAll('input.selector-tema[type="radio"]');
        for (var r = 0; r < radios.length; r++) {
            radios[r].addEventListener('change', function () {
                if (this.checked) {
                    CIG.cambiarTema(this.value);
                }
            });
        }

        // ----- MFA: activacion con QR. -----
        var btnActivar = document.getElementById('btn-activar-mfa');
        var panelSetup = document.getElementById('panel-setup-mfa');

        if (btnActivar && panelSetup) {
            btnActivar.addEventListener('click', function () {
                ocultarError();
                CIG.botonCargando(btnActivar, true, 'Generando...');
                CIG.fetch(CIG.url('/perfil/mfa/setup')).then(function (respuesta) {
                    var datos = respuesta.data || {};
                    var secreto = document.getElementById('secreto-mfa');
                    if (secreto) {
                        secreto.textContent = datos.secreto || '';
                    }
                    pintarQr(datos.uri || '');
                    panelSetup.classList.remove('oculto');
                    btnActivar.classList.add('oculto');
                    var codigo = document.getElementById('campo-codigo-totp');
                    if (codigo) {
                        codigo.focus();
                    }
                }).catch(function (error) {
                    mostrarError(error && error.error ? error.error : 'No se pudo iniciar la configuración de MFA.');
                }).then(function () {
                    CIG.botonCargando(btnActivar, false);
                });
            });
        }

        function pintarQr(uri) {
            var contenedor = document.getElementById('qr-mfa');
            var aviso = document.getElementById('aviso-qr');
            if (!contenedor || !uri) {
                if (aviso) {
                    aviso.classList.remove('oculto');
                }
                return;
            }
            try {
                var qr = window.qrcode(0, 'M');
                qr.addData(uri);
                qr.make();
                contenedor.innerHTML = qr.createSvgTag(4, 2);
                var svg = contenedor.querySelector('svg');
                if (svg) {
                    svg.removeAttribute('width');
                    svg.removeAttribute('height');
                }
            } catch (e) {
                contenedor.innerHTML = '';
                if (aviso) {
                    aviso.classList.remove('oculto');
                }
            }
        }

        var btnCopiar = document.getElementById('btn-copiar-secreto');
        if (btnCopiar) {
            btnCopiar.addEventListener('click', function () {
                var secreto = document.getElementById('secreto-mfa');
                var texto = secreto ? String(secreto.textContent || '').trim() : '';
                if (!texto) {
                    return;
                }
                function copiado() {
                    CIG.toast('Secreto copiado al portapapeles', 'exito');
                }
                function alternativo() {
                    var area = document.createElement('textarea');
                    area.value = texto;
                    area.setAttribute('readonly', '');
                    area.className = 'sr-only';
                    document.body.appendChild(area);
                    area.select();
                    try {
                        document.execCommand('copy');
                        copiado();
                    } catch (e) {
                        CIG.toast('No se pudo copiar; seleccione el secreto manualmente', 'aviso');
                    }
                    document.body.removeChild(area);
                }
                if (navigator.clipboard && navigator.clipboard.writeText) {
                    navigator.clipboard.writeText(texto).then(copiado, alternativo);
                } else {
                    alternativo();
                }
            });
        }

        var btnConfirmar = document.getElementById('btn-confirmar-mfa');
        if (btnConfirmar) {
            btnConfirmar.addEventListener('click', function () {
                ocultarError();
                var codigo = valorCampo('campo-codigo-totp');
                if (!codigo) {
                    mostrarError('Introduzca el código de 6 dígitos de su aplicación.');
                    return;
                }
                CIG.botonCargando(btnConfirmar, true, 'Confirmando...');
                CIG.fetch(CIG.url('/perfil/mfa/activar'), {
                    metodo: 'POST',
                    body: { codigo_totp: codigo }
                }).then(function () {
                    CIG.toast('Autenticación multifactor activada', 'exito');
                    window.setTimeout(function () {
                        window.location.reload();
                    }, 900);
                }).catch(function (error) {
                    CIG.botonCargando(btnConfirmar, false);
                    mostrarError(error && error.error ? error.error : 'El código no es válido o expiró.');
                });
            });
        }

        // ----- MFA: desactivacion. -----
        var formDesactivar = document.getElementById('form-desactivar-mfa');
        if (formDesactivar) {
            formDesactivar.addEventListener('submit', function (evento) {
                evento.preventDefault();
                ocultarError();
                var codigo = valorCampo('campo-codigo-desactivar');
                var password = valorCampo('campo-password-desactivar');
                if (!codigo || !password) {
                    mostrarError('Introduzca el código actual y su contraseña.');
                    return;
                }
                var boton = document.getElementById('btn-desactivar-mfa');
                CIG.botonCargando(boton, true, 'Desactivando...');
                CIG.fetch(CIG.url('/perfil/mfa/desactivar'), {
                    metodo: 'POST',
                    body: { codigo_totp: codigo, password: password }
                }).then(function () {
                    CIG.toast('Autenticación multifactor desactivada', 'exito');
                    window.setTimeout(function () {
                        window.location.reload();
                    }, 900);
                }).catch(function (error) {
                    CIG.botonCargando(boton, false);
                    mostrarError(error && error.error ? error.error : 'No se pudo desactivar MFA.');
                });
            });
        }
    });
})();
</script>
