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
use function Cig\Core\e;

include_once dirname(__DIR__) . '/components/iconos.php';

/**
 * Reportes: generacion (ADMIN/GERENTE segun matriz de la seccion 4) e
 * historial con descarga y detalle. La logica vive en assets/js/reportes.js
 * contra: GET /api/reportes/tipos, POST /api/reportes, GET /api/reportes,
 * GET /api/reportes/{id}, GET /api/reportes/{id}/descargar.
 *
 * CAJERO e INVITADO_AUDITORIA solo ven historial + descarga (lectura);
 * el boton Generar se oculta por rol en este render.
 */

/** @var array|null $usuario Usuario autenticado. */
$usuario = $usuario ?? null;
$rol = (string) ($usuario['rol'] ?? '');
$puedeGenerar = in_array($rol, ['ADMIN', 'GERENTE'], true);
?>
<div id="reportes-raiz" data-rol="<?= e($rol) ?>">

<div class="cabecera-pagina">
    <div>
        <h1>Reportes</h1>
        <p class="texto-suave">Generación y descarga de reportes del sistema</p>
    </div>
</div>

<div class="grid-2 reportes-columnas">
    <?php if ($puedeGenerar): ?>
    <section class="tarjeta" aria-labelledby="reportes-titulo-generar">
        <div class="tarjeta-encabezado">
            <h2 class="tarjeta-titulo" id="reportes-titulo-generar">Generar reporte</h2>
        </div>
        <div class="tarjeta-cuerpo">
            <div class="campo">
                <label class="campo-etiqueta" for="reportes-tipo">Tipo de reporte</label>
                <select id="reportes-tipo" class="control">
                    <option value="">Cargando tipos...</option>
                </select>
                <p class="ayuda" id="reportes-tipo-descripcion" aria-live="polite"></p>
            </div>

            <div id="reportes-parametros"></div>

            <fieldset class="campo">
                <legend class="campo-etiqueta">Formato</legend>
                <div class="reportes-formatos" id="reportes-formatos" role="radiogroup" aria-label="Formato del archivo"></div>
            </fieldset>

            <div class="acciones-formulario">
                <button type="button" class="btn btn-primario" id="reportes-generar" disabled>
                    <?= cig_icono('reporte') ?>
                    <span class="btn-texto">Generar</span>
                </button>
            </div>
        </div>
    </section>
    <?php endif; ?>

    <section class="tarjeta <?= $puedeGenerar ? '' : 'reportes-historial-completo' ?>"
             aria-labelledby="reportes-titulo-historial">
        <div class="tarjeta-encabezado">
            <h2 class="tarjeta-titulo" id="reportes-titulo-historial">Historial</h2>
        </div>
        <div class="tarjeta-cuerpo">
            <div class="campo">
                <label class="campo-etiqueta" for="reportes-filtro-tipo">Filtrar por tipo</label>
                <select id="reportes-filtro-tipo" class="control">
                    <option value="">Todos los tipos</option>
                </select>
            </div>

            <div class="tabla-envoltura">
                <table class="tabla" id="reportes-tabla">
                    <caption class="sr-only">Reportes generados</caption>
                    <thead>
                        <tr>
                            <th scope="col">Fecha</th>
                            <th scope="col">Tipo</th>
                            <th scope="col">Formato</th>
                            <th scope="col">Estado</th>
                            <th scope="col">Hash</th>
                            <th scope="col" class="tabla-acciones">Acciones</th>
                        </tr>
                    </thead>
                    <tbody id="reportes-cuerpo">
                        <tr><td colspan="6">
                            <div class="estado-vacio">
                                <span class="cargando" aria-hidden="true"></span>
                                <p>Cargando historial...</p>
                            </div>
                        </td></tr>
                    </tbody>
                </table>
            </div>

            <nav class="paginacion" aria-label="Paginación de reportes" id="reportes-paginacion"></nav>
        </div>
    </section>
</div>

<div class="modal" data-modal="reportes-detalle" hidden>
    <div class="modal-fondo" data-cerrar-modal></div>
    <div class="modal-dialogo" role="dialog" aria-modal="true" aria-labelledby="reportes-detalle-titulo">
        <header class="modal-encabezado">
            <h2 class="modal-titulo" id="reportes-detalle-titulo">Detalle del reporte</h2>
            <button type="button" class="btn-icono btn-fantasma" data-cerrar-modal aria-label="Cerrar ventana">
                <?= cig_icono('cerrar') ?>
            </button>
        </header>
        <div class="modal-cuerpo" id="reportes-detalle-cuerpo"></div>
        <footer class="modal-acciones">
            <button type="button" class="btn btn-secundario" data-cerrar-modal>Cerrar</button>
        </footer>
    </div>
</div>

</div>

<style>
.reportes-formatos {
    display: flex;
    gap: 0.6rem;
    flex-wrap: wrap;
}

.reportes-formatos .tema-opcion {
    padding: 0.5rem 0.75rem;
}

.reportes-historial-completo {
    grid-column: 1 / -1;
}

.reportes-hash {
    font-family: ui-monospace, SFMono-Regular, Menlo, Consolas, monospace;
    font-size: 0.8125rem;
}
</style>

<script src="<?= e(asset_url('js/reportes.js')) ?>" defer></script>
