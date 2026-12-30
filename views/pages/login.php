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

use function Cig\Core\base_url;
use function Cig\Core\csrf_field;
use function Cig\Core\e;
use function Cig\Core\flash;

include_once dirname(__DIR__) . '/components/iconos.php';
include_once dirname(__DIR__) . '/components/form.php';

/**
 * Pantalla de acceso. Se renderiza con el layout base en modo anonimo
 * ($usuario = null: sin sidebar ni menu de usuario).
 *
 * Variables del controlador:
 * - $error        array{tipo: string, mensaje: string}|null  Mensaje flash.
 * - $email        string  Correo repoblado tras un intento fallido.
 * - $mfaRequerido bool    La cuenta exige codigo TOTP en este intento.
 */

$error = $error ?? (session_status() === PHP_SESSION_ACTIVE ? flash() : null);
$email = $email ?? '';
$mfaRequerido = $mfaRequerido ?? false;

$tiposAlerta = ['exito', 'error', 'aviso'];
$tipoAlerta = is_array($error) && in_array($error['tipo'] ?? '', $tiposAlerta, true)
    ? $error['tipo']
    : 'error';
$iconosAlerta = ['exito' => 'exito', 'error' => 'error', 'aviso' => 'alerta'];
?>
<div class="login-envoltura">
    <section class="login-caja" aria-labelledby="login-titulo">
        <div class="login-marca">
            <p class="login-logo" aria-hidden="true">CIG</p>
            <h1 class="login-titulo" id="login-titulo">Sistema de Gestión Integral</h1>
        </div>

        <?php if (is_array($error) && !empty($error['mensaje'])): ?>
            <div class="alerta alerta-<?= e($tipoAlerta) ?>" role="alert">
                <?= cig_icono($iconosAlerta[$tipoAlerta], 'icono-chica') ?>
                <p><?= e((string) $error['mensaje']) ?></p>
            </div>
        <?php endif; ?>

        <form id="form-login" class="login-formulario" method="post" action="<?= e(base_url('/login')) ?>">
            <?= csrf_field() ?>

            <?= cig_campo(
                'email',
                'Correo electrónico',
                [
                    'autocomplete' => 'username',
                    'placeholder' => 'usuario@empresa.com',
                    'maxlength' => 190,
                    'autofocus' => !$mfaRequerido,
                ],
                $email,
                null,
                true,
                'email'
            ) ?>

            <?= cig_campo(
                'password',
                'Contraseña',
                ['autocomplete' => 'current-password', 'placeholder' => '********'],
                null,
                null,
                true,
                'password'
            ) ?>

            <?php if ($mfaRequerido): ?>
                <?= cig_campo(
                    'codigo_totp',
                    'Código de autenticación (MFA)',
                    [
                        'inputmode' => 'numeric',
                        'autocomplete' => 'one-time-code',
                        'placeholder' => '6 dígitos',
                        'maxlength' => 10,
                        'pattern' => '[0-9]+',
                        'autofocus' => true,
                        'ayuda' => 'Código de 6 dígitos de su aplicación de autenticación.',
                    ],
                    null,
                    null,
                    true,
                    'text'
                ) ?>
            <?php endif; ?>

            <button type="submit" id="btn-ingresar" class="btn btn-primario btn-bloque">
                <?= cig_icono('candado', 'icono-chica') ?>
                <span class="btn-texto">Ingresar</span>
            </button>
        </form>

        <p class="login-ayuda texto-chico">¿Problemas para entrar? Contacte al administrador del sistema.</p>
    </section>
</div>
<script>
(function () {
    'use strict';
    document.addEventListener('DOMContentLoaded', function () {
        var formulario = document.getElementById('form-login');
        var boton = document.getElementById('btn-ingresar');
        if (!formulario || !boton) {
            return;
        }
        formulario.addEventListener('submit', function () {
            if (!formulario.checkValidity()) {
                return;
            }
            boton.disabled = true;
            boton.setAttribute('aria-busy', 'true');
            boton.querySelector('.btn-texto').textContent = 'Verificando...';
        });
    });
})();
</script>
