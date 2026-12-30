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

include_once __DIR__ . '/iconos.php';
include_once __DIR__ . '/badge.php';

/**
 * Barra superior: titulo de la pagina, menu movil, selector de tema y
 * menu del usuario (perfil y salida). En modo anonimo (login) solo muestra
 * la marca y el selector de tema.
 */

/** @var string $titulo Titulo de la pagina. */
$titulo = $titulo ?? '';
/** @var array|null $usuario Usuario autenticado o null. */
$usuario = $usuario ?? null;
/** @var string $tema Tema activo (theme-light | theme-dark | theme-corporate). */
$tema = $tema ?? 'theme-light';
/** @var array<string,string> $temasDisponibles Temas del sistema (clave => etiqueta). */
$temasDisponibles = $temasDisponibles ?? [];

$tiposInsigniaRol = [
    'ADMIN' => 'info',
    'GERENTE' => 'exito',
    'CAJERO' => 'advertencia',
    'COCINA' => 'neutral',
    'INVITADO_AUDITORIA' => 'neutral',
];
$tipoRol = $tiposInsigniaRol[$usuario['rol'] ?? ''] ?? 'neutral';
?>
<header class="navbar">
    <div class="navbar-izq">
        <?php if ($usuario !== null): ?>
            <button type="button" id="btn-menu" class="btn-icono btn-menu" aria-label="Abrir menú de navegación"
                    aria-controls="sidebar" aria-expanded="false">
                <?= cig_icono('menu') ?>
            </button>
        <?php endif; ?>
        <p class="navbar-titulo"><?= e($titulo) ?></p>
    </div>

    <div class="navbar-acciones">
        <?php if ($temasDisponibles !== []): ?>
            <div class="selector-tema-envoltura">
                <?= cig_icono('tema', 'icono-chica') ?>
                <label class="sr-only" for="selector-tema">Tema visual</label>
                <select id="selector-tema" class="selector-tema">
                    <?php foreach ($temasDisponibles as $clave => $etiqueta): ?>
                        <option value="<?= e($clave) ?>"<?= $clave === $tema ? ' selected' : '' ?>>
                            <?= e($etiqueta) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
        <?php endif; ?>

        <?php if ($usuario !== null): ?>
            <div class="menu-usuario">
                <button type="button" class="menu-usuario-boton" aria-expanded="false" aria-haspopup="true">
                    <?= cig_icono('usuario', 'icono-chica') ?>
                    <span class="usuario-nombre"><?= e((string) ($usuario['nombre_completo'] ?? '')) ?></span>
                    <?= cig_insignia((string) ($usuario['rol'] ?? ''), $tipoRol) ?>
                    <?= cig_icono('chevron', 'icono-chica menu-usuario-chevron') ?>
                </button>
                <div class="menu-desplegable" hidden>
                    <p class="menu-usuario-correo texto-chico"><?= e((string) ($usuario['email'] ?? '')) ?></p>
                    <a class="menu-item" href="<?= e(base_url('/perfil')) ?>">
                        <?= cig_icono('perfil', 'icono-chica') ?>
                        <span>Perfil</span>
                    </a>
                    <form method="post" action="<?= e(base_url('/logout')) ?>" class="menu-form-salir">
                        <?= csrf_field() ?>
                        <button type="submit" class="menu-item menu-item-salir">
                            <?= cig_icono('salir', 'icono-chica') ?>
                            <span>Salir</span>
                        </button>
                    </form>
                </div>
            </div>
        <?php else: ?>
            <p class="navbar-marca">CIG RESTAURANT</p>
        <?php endif; ?>
    </div>
</header>
