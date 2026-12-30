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
use function Cig\Core\e;

include_once __DIR__ . '/iconos.php';

/**
 * Navegacion lateral por dominios. Los modulos visibles se filtran por rol
 * segun la matriz de permisos de docs/DEVELOPMENT.md seccion 4.
 * INVITADO_AUDITORIA: solo lectura, sin POS ni KDS.
 */

/** @var array|null $usuario Usuario autenticado (['id','email','nombre_completo','rol','empleado_id','tema']). */
$usuario = $usuario ?? null;

if ($usuario === null) {
    return;
}

$rol = (string) ($usuario['rol'] ?? '');

/*
 * Mapa de modulos: ruta => [icono, etiqueta, roles con acceso].
 * Roles: ADMIN, GERENTE, CAJERO, COCINA, INVITADO_AUDITORIA (matriz DEVELOPMENT.md 4).
 */
$modulos = [
    'Operación' => [
        ['/', 'dashboard', 'Dashboard', ['ADMIN', 'GERENTE', 'CAJERO', 'COCINA', 'INVITADO_AUDITORIA']],
        ['/pos', 'pos', 'POS', ['ADMIN', 'GERENTE', 'CAJERO']],
        ['/pedidos', 'pedidos', 'Pedidos', ['ADMIN', 'GERENTE', 'CAJERO', 'COCINA', 'INVITADO_AUDITORIA']],
        ['/kds', 'kds', 'KDS', ['ADMIN', 'GERENTE', 'CAJERO', 'COCINA']],
        ['/mesas', 'mesa', 'Mesas', ['ADMIN', 'GERENTE', 'CAJERO', 'COCINA', 'INVITADO_AUDITORIA']],
        ['/reservaciones', 'reserva', 'Reservaciones', ['ADMIN', 'GERENTE', 'CAJERO', 'COCINA', 'INVITADO_AUDITORIA']],
        ['/ventas', 'venta', 'Ventas', ['ADMIN', 'GERENTE', 'CAJERO', 'INVITADO_AUDITORIA']],
        ['/caja', 'caja', 'Caja', ['ADMIN', 'GERENTE', 'CAJERO', 'INVITADO_AUDITORIA']],
    ],
    'Administración' => [
        ['/catalogo', 'catalogo', 'Catálogo', ['ADMIN', 'GERENTE', 'CAJERO', 'COCINA', 'INVITADO_AUDITORIA']],
        ['/inventario', 'inventario', 'Inventario', ['ADMIN', 'GERENTE', 'CAJERO', 'COCINA', 'INVITADO_AUDITORIA']],
        ['/compras', 'compra', 'Compras', ['ADMIN', 'GERENTE', 'INVITADO_AUDITORIA']],
        ['/proveedores', 'proveedor', 'Proveedores', ['ADMIN', 'GERENTE', 'INVITADO_AUDITORIA']],
        ['/promociones', 'promocion', 'Promociones', ['ADMIN', 'GERENTE', 'CAJERO', 'INVITADO_AUDITORIA']],
        ['/clientes', 'cliente', 'Clientes', ['ADMIN', 'GERENTE', 'CAJERO', 'INVITADO_AUDITORIA']],
        ['/empleados', 'empleado', 'Empleados', ['ADMIN', 'GERENTE', 'CAJERO', 'INVITADO_AUDITORIA']],
        ['/turnos', 'turno', 'Turnos', ['ADMIN', 'GERENTE', 'CAJERO', 'INVITADO_AUDITORIA']],
        ['/usuarios', 'usuario', 'Usuarios', ['ADMIN', 'GERENTE', 'INVITADO_AUDITORIA']],
        ['/reportes', 'reporte', 'Reportes', ['ADMIN', 'GERENTE', 'CAJERO', 'INVITADO_AUDITORIA']],
    ],
    'Sistema' => [
        ['/configuracion', 'configuracion', 'Configuración', ['ADMIN', 'GERENTE', 'INVITADO_AUDITORIA']],
        ['/perfil', 'perfil', 'Perfil', ['ADMIN', 'GERENTE', 'CAJERO', 'COCINA', 'INVITADO_AUDITORIA']],
    ],
];

// Ruta actual (sin query string) para marcar el enlace activo.
$rutaActual = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/';
$rutaActualNormalizada = rtrim($rutaActual, '/');

// Version del sistema: unica fuente de verdad, composer.json de la raiz.
$versionSistema = '0.1.0-beta';
$rutaComposer = dirname(__DIR__, 2) . '/composer.json';
if (is_file($rutaComposer)) {
    $datosComposer = json_decode((string) file_get_contents($rutaComposer), true);
    if (is_array($datosComposer) && !empty($datosComposer['version'])) {
        $versionSistema = (string) $datosComposer['version'];
    }
}
?>
<nav class="sidebar" id="sidebar" aria-label="Navegación principal">
    <div class="sidebar-marca">
        <span class="sidebar-logo" aria-hidden="true">CIG</span>
        <span class="sidebar-nombre">CIG RESTAURANT</span>
    </div>

    <div class="sidebar-scroll">
        <?php foreach ($modulos as $grupo => $entradas): ?>
            <?php
            $visibles = array_filter(
                $entradas,
                static fn (array $entrada): bool => in_array($rol, $entrada[3], true)
            );
            if ($visibles === []) {
                continue;
            }
            ?>
            <div class="sidebar-grupo">
                <p class="sidebar-grupo-titulo"><?= e($grupo) ?></p>
                <ul>
                    <?php foreach ($visibles as [$ruta, $icono, $etiqueta, $roles]): ?>
                        <?php
                        $href = base_url($ruta === '/' ? '/' : $ruta);
                        $rutaHref = parse_url($href, PHP_URL_PATH) ?: '/';
                        $esActiva = rtrim($rutaHref, '/') === $rutaActualNormalizada;
                        ?>
                        <li>
                            <a class="sidebar-enlace<?= $esActiva ? ' sidebar-enlace-activo' : '' ?>"
                               href="<?= e($href) ?>"<?= $esActiva ? ' aria-current="page"' : '' ?>>
                                <?= cig_icono($icono) ?>
                                <span><?= e($etiqueta) ?></span>
                            </a>
                        </li>
                    <?php endforeach; ?>
                </ul>
            </div>
        <?php endforeach; ?>
    </div>

    <div class="sidebar-pie">
        <p class="sidebar-version">Versión <?= e($versionSistema) ?></p>
        <p class="sidebar-negocio">CIG RESTAURANT</p>
    </div>
</nav>
<div class="sidebar-fondo" hidden></div>
