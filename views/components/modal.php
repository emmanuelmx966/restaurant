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

include_once __DIR__ . '/iconos.php';

/**
 * Modal reutilizable. La apertura/cierre la gestiona CIG.modal en app.js:
 * CIG.modal.abrir(id) agrega .modal-abierto; Escape y clic fuera cierran.
 */

/** @var string $id Identificador (atributo data-modal). */
$id = $id ?? '';
/** @var string $titulo Titulo del dialogo. */
$titulo = $titulo ?? '';
/** @var string $cuerpoHtml HTML del cuerpo (ya formado por el llamador). */
$cuerpoHtml = $cuerpoHtml ?? '';
/** @var string $accionesHtml HTML de botones de accion del pie. */
$accionesHtml = $accionesHtml ?? '';
/** @var string $tamanio '' | 'sm' | 'lg' */
$tamanio = $tamanio ?? '';

$claseTamanio = $tamanio === '' ? '' : ' modal-' . e($tamanio);
?>
<div class="modal" data-modal="<?= e($id) ?>" hidden>
    <div class="modal-fondo" data-cerrar-modal></div>
    <div class="modal-dialogo<?= $claseTamanio ?>" role="dialog" aria-modal="true"
         aria-labelledby="<?= e($id) ?>-titulo">
        <header class="modal-encabezado">
            <h2 class="modal-titulo" id="<?= e($id) ?>-titulo"><?= e($titulo) ?></h2>
            <button type="button" class="btn-icono btn-fantasma" data-cerrar-modal
                    aria-label="Cerrar ventana">
                <?= cig_icono('cerrar') ?>
            </button>
        </header>
        <div class="modal-cuerpo">
            <?= $cuerpoHtml ?>
        </div>
        <?php if ($accionesHtml !== ''): ?>
            <footer class="modal-acciones">
                <?= $accionesHtml ?>
            </footer>
        <?php endif; ?>
    </div>
</div>
