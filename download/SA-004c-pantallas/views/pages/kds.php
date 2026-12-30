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
 * KDS: pantalla de cocina. Columnas por estado de la maquina de transiciones
 * de Pedidos (PENDIENTE, EN_PREPARACION, LISTO_PARA_RECOGER y EN_CAMINO solo
 * cuando hay pedidos a DOMICILIO). La logica vive en assets/js/kds.js:
 * GET /api/pedidos y POST /api/pedidos/{id}/transicion {estado}.
 *
 * El rol del usuario llega al JS via data-rol: COCINA solo puede marcar
 * EN_PREPARACION y LISTO_PARA_RECOGER (regla del service); el resto de los
 * roles tambien marcan EN_CAMINO (solo DOMICILIO) y ENTREGADO.
 */

/** @var array|null $usuario Usuario autenticado. */
$usuario = $usuario ?? null;
$rol = (string) ($usuario['rol'] ?? '');
?>
<div id="kds-raiz" data-rol="<?= e($rol) ?>">

<div class="cabecera-pagina">
    <div>
        <h1>Pantalla de cocina</h1>
        <p class="texto-suave">Pedidos activos por estado de preparación</p>
    </div>
    <div class="kds-acciones">
        <p class="texto-chico texto-suave kds-actualizado" id="kds-actualizado" aria-live="polite">
            Sin actualizar
        </p>
        <button type="button" id="kds-actualizar" class="btn btn-secundario">
            <?= cig_icono('refrescar', 'icono-chica') ?>
            <span class="btn-texto">Actualizar ahora</span>
        </button>
    </div>
</div>

<div class="kds-canales" id="kds-canales" role="group" aria-label="Filtro por canal">
    <button type="button" class="chip kds-canal" data-canal="" aria-pressed="true">Todos</button>
    <button type="button" class="chip kds-canal" data-canal="POS" aria-pressed="false">POS</button>
    <button type="button" class="chip kds-canal" data-canal="WHATSAPP" aria-pressed="false">WhatsApp</button>
    <button type="button" class="chip kds-canal" data-canal="TELEFONO" aria-pressed="false">Teléfono</button>
    <button type="button" class="chip kds-canal" data-canal="OTRO" aria-pressed="false">Otro</button>
</div>

<div class="grid-4 kds-columnas" id="kds-columnas">
    <section class="kds-columna" data-estado="PENDIENTE" aria-labelledby="kds-titulo-pendiente">
        <h2 class="kds-columna-titulo" id="kds-titulo-pendiente">
            Por preparar <span class="insignia insignia-neutral kds-conteo" data-conteo="PENDIENTE">0</span>
        </h2>
        <div class="kds-tarjetas" data-tarjetas="PENDIENTE"></div>
        <div class="estado-vacio oculto" data-vacio="PENDIENTE">
            <?= cig_icono('pedidos', 'icono-grande') ?>
            <p>Sin pedidos</p>
        </div>
    </section>
    <section class="kds-columna" data-estado="EN_PREPARACION" aria-labelledby="kds-titulo-preparacion">
        <h2 class="kds-columna-titulo" id="kds-titulo-preparacion">
            Preparando <span class="insignia insignia-info kds-conteo" data-conteo="EN_PREPARACION">0</span>
        </h2>
        <div class="kds-tarjetas" data-tarjetas="EN_PREPARACION"></div>
        <div class="estado-vacio oculto" data-vacio="EN_PREPARACION">
            <?= cig_icono('pedidos', 'icono-grande') ?>
            <p>Sin pedidos</p>
        </div>
    </section>
    <section class="kds-columna" data-estado="LISTO_PARA_RECOGER" aria-labelledby="kds-titulo-listo">
        <h2 class="kds-columna-titulo" id="kds-titulo-listo">
            Listo <span class="insignia insignia-exito kds-conteo" data-conteo="LISTO_PARA_RECOGER">0</span>
        </h2>
        <div class="kds-tarjetas" data-tarjetas="LISTO_PARA_RECOGER"></div>
        <div class="estado-vacio oculto" data-vacio="LISTO_PARA_RECOGER">
            <?= cig_icono('pedidos', 'icono-grande') ?>
            <p>Sin pedidos</p>
        </div>
    </section>
    <section class="kds-columna oculto" data-estado="EN_CAMINO" aria-labelledby="kds-titulo-camino" hidden>
        <h2 class="kds-columna-titulo" id="kds-titulo-camino">
            En camino <span class="insignia insignia-advertencia kds-conteo" data-conteo="EN_CAMINO">0</span>
        </h2>
        <div class="kds-tarjetas" data-tarjetas="EN_CAMINO"></div>
        <div class="estado-vacio oculto" data-vacio="EN_CAMINO">
            <?= cig_icono('pedidos', 'icono-grande') ?>
            <p>Sin pedidos</p>
        </div>
    </section>
</div>

<div class="estado-vacio oculto" id="kds-vacio-global">
    <?= cig_icono('kds', 'icono-grande') ?>
    <p>No hay pedidos activos en cocina.</p>
</div>
</div>

<style>
/* ==================== KDS ==================== */
.kds-acciones {
    display: flex;
    align-items: center;
    gap: 0.75rem;
    flex-wrap: wrap;
}

.kds-canales {
    display: flex;
    flex-wrap: wrap;
    gap: 0.4rem;
    margin-bottom: 1rem;
}

.kds-canal {
    cursor: pointer;
    font: inherit;
}

.kds-canal[aria-pressed="true"] {
    background: var(--cig-primario);
    border-color: var(--cig-primario);
    color: var(--cig-primario-texto);
    font-weight: 700;
}

.kds-columnas {
    gap: 0.85rem;
}

.kds-columna {
    min-width: 0;
    padding: 0.65rem;
    background: var(--cig-superficie-alt);
    border: 1px solid var(--cig-borde-suave);
    border-radius: var(--cig-radio);
}

.kds-columna-titulo {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 0.5rem;
    margin: 0 0 0.65rem;
    padding: 0 0.35rem;
    font-size: 0.95rem;
}

.kds-tarjetas {
    display: flex;
    flex-direction: column;
    gap: 0.6rem;
}

.kds-pedido {
    display: flex;
    flex-direction: column;
    gap: 0.4rem;
    padding: 0.75rem;
    background: var(--cig-superficie);
    border: 1px solid var(--cig-borde-suave);
    border-left: 4px solid var(--cig-primario);
    border-radius: var(--cig-radio-sm);
}

.kds-pedido[data-modalidad="DOMICILIO"] {
    border-left-color: var(--cig-acento);
}

.kds-pedido-cabecera {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 0.5rem;
    flex-wrap: wrap;
}

.kds-pedido-numero {
    margin: 0;
    font-size: 1.25rem;
    font-weight: 800;
    line-height: 1.1;
}

.kds-pedido-insignias {
    display: inline-flex;
    gap: 0.3rem;
    flex-wrap: wrap;
}

.kds-pedido-meta {
    margin: 0;
    font-size: 0.8125rem;
    color: var(--cig-texto-suave);
}

.kds-pedido-hora {
    display: inline-flex;
    gap: 0.3rem;
    align-items: center;
    flex-wrap: wrap;
    margin: 0;
    font-size: 0.8125rem;
    color: var(--cig-texto-suave);
}

.kds-retrasado {
    background: var(--cig-error-suave);
    color: var(--cig-error);
    border-color: var(--cig-error);
}

.kds-items {
    list-style: none;
    margin: 0;
    padding: 0;
    display: flex;
    flex-direction: column;
    gap: 0.25rem;
}

.kds-items li {
    font-size: 0.9375rem;
}

.kds-item-notas {
    color: var(--cig-error);
    font-weight: 600;
}

.kds-instrucciones {
    margin: 0;
    font-size: 0.8125rem;
    font-style: italic;
    color: var(--cig-texto-suave);
    overflow-wrap: anywhere;
}

.kds-acciones-pedido {
    display: flex;
    flex-wrap: wrap;
    gap: 0.4rem;
    margin-top: 0.25rem;
}

.kds-actualizado {
    margin: 0;
    white-space: nowrap;
}
</style>

<script src="<?= e(asset_url('js/kds.js')) ?>" defer></script>
