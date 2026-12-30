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

use function Cig\Core\asset_url;
use function Cig\Core\base_url;
use function Cig\Core\csrf_token;
use function Cig\Core\e;

/**
 * Layout principal. Variables:
 * - $titulo    string  Titulo de la pagina.
 * - $tema      string  Tema activo (archivo css/theme-*.css).
 * - $usuario   array|null  Usuario autenticado o null (pantalla de acceso).
 * - $contenido string  HTML de la pagina (el motor de vistas lo pasa como $content).
 * - $conQr     bool    Incluye assets/js/qrcode.js (perfil con MFA). Las paginas que
 *                      necesitan QR pueden activarlo con $GLOBALS['__cig_con_qr'] = true.
 * - $temasDisponibles array<string,string> Selector de tema del encabezado.
 */

$titulo = $titulo ?? '';
$usuario = $usuario ?? null;
$contenido = $contenido ?? ($content ?? '');
$conQr = ($conQr ?? false) || !empty($GLOBALS['__cig_con_qr'] ?? false);

if (!isset($temasDisponibles) || !is_array($temasDisponibles) || $temasDisponibles === []) {
    $rutaTemas = dirname(__DIR__, 2) . '/config/themes.php';
    $configTemas = is_file($rutaTemas) ? (array) require $rutaTemas : [];
    $temasDisponibles = is_array($configTemas['disponibles'] ?? null) ? $configTemas['disponibles'] : [];
    if (!isset($tema) || !is_string($tema) || $tema === '') {
        $tema = is_string($configTemas['activo'] ?? null) ? $configTemas['activo'] : 'theme-light';
    }
}
$tema = $tema ?? 'theme-light';

$tituloDocumento = trim($titulo) !== '' ? $titulo . ' - CIG RESTAURANT' : 'CIG RESTAURANT';
?>
<!doctype html>
<html lang="es" data-tema="<?= e($tema) ?>">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="<?= e(csrf_token()) ?>">
    <meta name="base-url" content="<?= e(base_url('/')) ?>">
    <title><?= e($tituloDocumento) ?></title>
    <link rel="stylesheet" id="hoja-tema" href="<?= e(asset_url('css/' . $tema . '.css')) ?>">
    <link rel="stylesheet" href="<?= e(asset_url('css/app.css')) ?>">
    <script src="<?= e(asset_url('js/app.js')) ?>" defer></script>
    <?php if ($conQr): ?>
        <script src="<?= e(asset_url('js/qrcode.js')) ?>" defer></script>
    <?php endif; ?>
</head>
<body<?= $usuario !== null ? ' data-autenticado="1"' : '' ?>>
<a class="enlace-salto" href="#contenido">Saltar al contenido</a>

<div class="layout">
    <?php if ($usuario !== null): ?>
        <?php include dirname(__DIR__) . '/components/sidebar.php'; ?>
    <?php endif; ?>

    <div class="zona-principal">
        <?php include dirname(__DIR__) . '/components/header.php'; ?>

        <main id="contenido" class="contenido-principal" tabindex="-1">
            <?= $contenido ?>
        </main>

        <?php include dirname(__DIR__) . '/components/footer.php'; ?>
    </div>
</div>

<div class="toast-contenedor" aria-live="polite"></div>
<div id="contenedor-modales"></div>
</body>
</html>
