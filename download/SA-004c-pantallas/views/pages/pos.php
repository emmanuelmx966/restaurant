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
use function Cig\Core\e;

include_once dirname(__DIR__) . '/components/iconos.php';

/**
 * Punto de venta (POS). Dos paneles: catalogo (izquierda) y orden (derecha);
 * en pantallas chicas se apilan con pestañas. Toda la logica vive en
 * assets/js/pos.js contra los contratos JSON de docs/DEVELOPMENT.md seccion 12:
 * GET /api/pos/catalogo, POST /api/promociones/vista-previa, GET /api/clientes,
 * GET /api/mesas, POST /api/ventas.
 *
 * Aritmetica de la vista preliminar: centavos enteros en JS (sin flotantes);
 * el importe final lo recalcula y valida el servidor.
 */

/** @var array|null $usuario Usuario autenticado. */
$usuario = $usuario ?? null;
$rol = (string) ($usuario['rol'] ?? '');
?>
<div id="pos-raiz" data-rol="<?= e($rol) ?>">

<div class="cabecera-pagina">
    <div>
        <h1>Punto de venta</h1>
        <p class="texto-suave">Cobro de mostrador con catalogo en vivo</p>
    </div>
    <div class="pos-acciones-cabecera">
        <button type="button" id="pos-recargar" class="btn btn-secundario">
            <?= cig_icono('refrescar', 'icono-chica') ?>
            <span class="btn-texto">Recargar catálogo</span>
        </button>
    </div>
</div>

<div id="pos-banner-caja" class="alerta alerta-error oculto" role="alert">
    <?= cig_icono('alerta') ?>
    <p>
        <strong>Caja cerrada.</strong>
        Debe abrir caja antes de registrar ventas.
        <a href="<?= e(base_url('/caja')) ?>">Ir a Caja</a>
    </p>
</div>

<div class="pos-tabs" role="tablist" aria-label="Secciones del punto de venta">
    <button type="button" id="pos-tab-catalogo" class="chip pos-tab" aria-pressed="true">Catálogo</button>
    <button type="button" id="pos-tab-orden" class="chip pos-tab" aria-pressed="false">
        Orden <span id="pos-tab-orden-conteo" class="insignia insignia-neutral">0</span>
    </button>
</div>

<div class="pos-envoltura">
    <!-- ==================== Panel izquierdo: catálogo ==================== -->
    <section class="pos-panel" id="pos-panel-catalogo" aria-labelledby="pos-titulo-catalogo">
        <h2 id="pos-titulo-catalogo" class="sr-only">Catálogo de productos</h2>

        <div class="campo pos-buscador">
            <label class="campo-etiqueta" for="pos-buscar">Buscar producto</label>
            <input type="search" id="pos-buscar" class="control" autocomplete="off"
                   placeholder="Nombre del producto (Enter agrega el primer resultado)">
        </div>

        <div class="pos-categorias" id="pos-categorias" role="group" aria-label="Filtro por categoría"></div>

        <div class="pos-productos" id="pos-productos" aria-live="polite"></div>

        <div class="estado-vacio oculto" id="pos-vacio">
            <?= cig_icono('buscar', 'icono-grande') ?>
            <p id="pos-vacio-texto">Sin productos</p>
        </div>
        <div class="estado-vacio oculto" id="pos-cargando">
            <span class="cargando" aria-hidden="true"></span>
            <p>Cargando catálogo...</p>
        </div>
    </section>

    <!-- ==================== Panel derecho: orden ==================== -->
    <section class="pos-panel tarjeta pos-panel-orden" id="pos-panel-orden" aria-labelledby="pos-titulo-orden">
        <div class="tarjeta-encabezado">
            <h2 class="tarjeta-titulo" id="pos-titulo-orden">Orden actual</h2>
            <button type="button" id="pos-vaciar" class="btn btn-sm btn-secundario" disabled>
                <?= cig_icono('borrar', 'icono-chica') ?>
                <span class="btn-texto">Vaciar</span>
            </button>
        </div>

        <div class="tarjeta-cuerpo pos-orden-cuerpo">
            <ul class="pos-lineas" id="pos-lineas" aria-label="Productos de la orden"></ul>
            <div class="estado-vacio oculto" id="pos-lineas-vacio">
                <?= cig_icono('pos', 'icono-grande') ?>
                <p>Toca un producto del catálogo para agregarlo</p>
            </div>

            <div class="campo">
                <label class="campo-etiqueta" for="pos-promocion">Promoción</label>
                <select id="pos-promocion" class="control" disabled>
                    <option value="">Sin promoción</option>
                </select>
                <p class="ayuda" id="pos-promocion-info" aria-live="polite">Seleccione productos para aplicar una promoción.</p>
            </div>

            <div class="grid-2 pos-grid-compacto">
                <div class="campo">
                    <label class="campo-etiqueta" for="pos-propina">Propina</label>
                    <input type="text" id="pos-propina" class="control alineacion-derecha" inputmode="decimal"
                           autocomplete="off" value="0.00" aria-describedby="pos-propina-ayuda">
                    <p class="ayuda" id="pos-propina-ayuda">Monto en la moneda de la venta.</p>
                </div>
                <div class="campo">
                    <label class="campo-etiqueta" for="pos-mesa">Mesa</label>
                    <select id="pos-mesa" class="control">
                        <option value="">Sin mesa</option>
                    </select>
                </div>
            </div>

            <div class="campo">
                <label class="campo-etiqueta" for="pos-cliente-buscar">Cliente</label>
                <input type="search" id="pos-cliente-buscar" class="control" autocomplete="off"
                       placeholder="Buscar por nombre, teléfono o correo" aria-describedby="pos-cliente-ayuda">
                <p class="ayuda" id="pos-cliente-ayuda">Opcional: acumula puntos de lealtad.</p>
                <div class="pos-cliente-resultados" id="pos-cliente-resultados" aria-live="polite"></div>
            </div>

            <fieldset class="campo">
                <legend class="campo-etiqueta">Modalidad</legend>
                <div class="pos-modalidades" role="radiogroup" aria-label="Modalidad de la orden">
                    <label class="tema-opcion pos-modalidad"><input type="radio" name="pos-modalidad" value="LOCAL" checked>
                        <span class="tema-opcion-texto">Salón</span></label>
                    <label class="tema-opcion pos-modalidad"><input type="radio" name="pos-modalidad" value="RECOGER">
                        <span class="tema-opcion-texto">Recoger</span></label>
                    <label class="tema-opcion pos-modalidad"><input type="radio" name="pos-modalidad" value="DOMICILIO">
                        <span class="tema-opcion-texto">Domicilio</span></label>
                </div>
            </fieldset>

            <div class="campo">
                <label class="pos-check">
                    <input type="checkbox" id="pos-crear-pedido" checked>
                    <span>Crear pedido de cocina (visible en KDS)</span>
                </label>
            </div>

            <dl class="pos-totales" id="pos-totales" aria-live="polite">
                <div class="pos-total-fila"><dt>Subtotal</dt><dd id="pos-t-subtotal">$0.00</dd></div>
                <div class="pos-total-fila oculto" id="pos-fila-descuento"><dt id="pos-t-descuento-etiqueta">Descuento</dt><dd id="pos-t-descuento">$0.00</dd></div>
                <div class="pos-total-fila"><dt id="pos-t-iva-etiqueta">IVA</dt><dd id="pos-t-iva">$0.00</dd></div>
                <div class="pos-total-fila"><dt>Propina</dt><dd id="pos-t-propina">$0.00</dd></div>
                <div class="pos-total-fila pos-total-final"><dt>Total</dt><dd id="pos-t-total">$0.00</dd></div>
            </dl>
            <p class="ayuda">Cálculo preliminar; el importe final lo valida el servidor.</p>
        </div>

        <div class="tarjeta-acciones">
            <button type="button" id="pos-cobrar" class="btn btn-primario btn-bloque" disabled>
                <?= cig_icono('venta') ?>
                <span class="btn-texto">Cobrar</span>
            </button>
        </div>
    </section>
</div>

<!-- ==================== Modales ==================== -->
<div class="pos-modales">

    <div class="modal" data-modal="pos-config" hidden>
        <div class="modal-fondo" data-cerrar-modal></div>
        <div class="modal-dialogo" role="dialog" aria-modal="true" aria-labelledby="pos-config-titulo">
            <header class="modal-encabezado">
                <h2 class="modal-titulo" id="pos-config-titulo">Configurar producto</h2>
                <button type="button" class="btn-icono btn-fantasma" data-cerrar-modal aria-label="Cerrar ventana">
                    <?= cig_icono('cerrar') ?>
                </button>
            </header>
            <div class="modal-cuerpo" id="pos-config-cuerpo"></div>
            <footer class="modal-acciones">
                <button type="button" class="btn btn-secundario" data-cerrar-modal>Cancelar</button>
                <button type="button" class="btn btn-primario" id="pos-config-agregar">Agregar</button>
            </footer>
        </div>
    </div>

    <div class="modal" data-modal="pos-cobro" hidden>
        <div class="modal-fondo" data-cerrar-modal></div>
        <div class="modal-dialogo" role="dialog" aria-modal="true" aria-labelledby="pos-cobro-titulo">
            <header class="modal-encabezado">
                <h2 class="modal-titulo" id="pos-cobro-titulo">Cobrar venta</h2>
                <button type="button" class="btn-icono btn-fantasma" data-cerrar-modal aria-label="Cerrar ventana">
                    <?= cig_icono('cerrar') ?>
                </button>
            </header>
            <div class="modal-cuerpo" id="pos-cobro-cuerpo">
                <p class="pos-cobro-total">Total a cobrar: <strong id="pos-cobro-total">$0.00</strong></p>

                <h3>Pagos agregados</h3>
                <ul class="pos-lineas" id="pos-cobro-pagos"></ul>
                <p class="ayuda oculto" id="pos-cobro-sin-pagos">Aún no hay pagos agregados.</p>

                <h3 id="pos-cobro-titulo-nuevo">Agregar pago</h3>
                <div class="grid-2 pos-grid-compacto">
                    <div class="campo">
                        <label class="campo-etiqueta" for="pos-pago-metodo">Método</label>
                        <select id="pos-pago-metodo" class="control">
                            <option value="EFECTIVO">Efectivo</option>
                            <option value="TARJETA">Tarjeta</option>
                            <option value="TRANSFERENCIA">Transferencia</option>
                        </select>
                    </div>
                    <div class="campo">
                        <label class="campo-etiqueta" for="pos-pago-moneda">Moneda</label>
                        <select id="pos-pago-moneda" class="control">
                            <option value="MXN">MXN</option>
                            <option value="USD">USD</option>
                        </select>
                    </div>
                </div>
                <div class="grid-2 pos-grid-compacto">
                    <div class="campo">
                        <label class="campo-etiqueta" for="pos-pago-monto">Monto</label>
                        <input type="text" id="pos-pago-monto" class="control alineacion-derecha" inputmode="decimal"
                               autocomplete="off" value="0.00">
                    </div>
                    <div class="campo" id="pos-campo-recibido">
                        <label class="campo-etiqueta" for="pos-pago-recibido">Recibido</label>
                        <input type="text" id="pos-pago-recibido" class="control alineacion-derecha" inputmode="decimal"
                               autocomplete="off" value="" placeholder="Igual al monto">
                    </div>
                </div>
                <div class="campo oculto" id="pos-campo-autorizacion">
                    <label class="campo-etiqueta" for="pos-pago-autorizacion">Código de autorización</label>
                    <input type="text" id="pos-pago-autorizacion" class="control" autocomplete="off">
                </div>
                <div class="campo oculto" id="pos-campo-folio">
                    <label class="campo-etiqueta" for="pos-pago-folio">Folio de operación</label>
                    <input type="text" id="pos-pago-folio" class="control" autocomplete="off">
                </div>
                <p class="campo-error oculto" id="pos-pago-error" role="alert"></p>
                <div class="acciones-formulario">
                    <button type="button" class="btn btn-secundario" id="pos-pago-agregar">
                        <?= cig_icono('mas', 'icono-chica') ?>
                        <span class="btn-texto">Agregar pago</span>
                    </button>
                </div>

                <div class="pos-balance" id="pos-cobro-balance" aria-live="polite">
                    <p id="pos-cobro-balance-texto">Agregue pagos por el total exacto.</p>
                </div>
                <p class="ayuda" id="pos-cobro-cambio">Cambio estimado: $0.00</p>
            </div>
            <footer class="modal-acciones">
                <button type="button" class="btn btn-secundario" data-cerrar-modal>Cancelar</button>
                <button type="button" class="btn btn-exito" id="pos-cobro-confirmar" disabled>
                    <?= cig_icono('exito') ?>
                    <span class="btn-texto">Confirmar cobro</span>
                </button>
            </footer>
        </div>
    </div>

    <div class="modal" data-modal="pos-recibo" hidden>
        <div class="modal-fondo" data-cerrar-modal></div>
        <div class="modal-dialogo modal-lg" role="dialog" aria-modal="true" aria-labelledby="pos-recibo-titulo">
            <header class="modal-encabezado">
                <h2 class="modal-titulo" id="pos-recibo-titulo">Venta registrada</h2>
                <button type="button" class="btn-icono btn-fantasma" data-cerrar-modal aria-label="Cerrar ventana">
                    <?= cig_icono('cerrar') ?>
                </button>
            </header>
            <div class="modal-cuerpo" id="pos-recibo-cuerpo"></div>
            <footer class="modal-acciones">
                <button type="button" class="btn btn-secundario" id="pos-recibo-imprimir">
                    <?= cig_icono('imprimir', 'icono-chica') ?>
                    <span class="btn-texto">Imprimir</span>
                </button>
                <button type="button" class="btn btn-primario" id="pos-recibo-nueva">
                    <?= cig_icono('mas', 'icono-chica') ?>
                    <span class="btn-texto">Nueva venta</span>
                </button>
            </footer>
        </div>
    </div>

</div>
</div>

<style>
/* ==================== POS: disposición de paneles ==================== */
.pos-envoltura {
    display: grid;
    grid-template-columns: minmax(0, 2fr) minmax(0, 1fr);
    gap: 1.25rem;
    align-items: start;
}

.pos-panel {
    min-width: 0;
}

/* Pestañas: solo en pantallas chicas (paneles apilados). */
.pos-tabs {
    display: none;
    gap: 0.5rem;
    margin-bottom: 0.75rem;
}

.pos-tab[aria-pressed="true"] {
    background: var(--cig-primario);
    border-color: var(--cig-primario);
    color: var(--cig-primario-texto);
    font-weight: 700;
}

@media (max-width: 899.98px) {
    .pos-tabs {
        display: flex;
    }

    .pos-envoltura {
        grid-template-columns: minmax(0, 1fr);
    }

    .pos-envoltura.pos-vista-orden .pos-panel-catalogo,
    .pos-envoltura:not(.pos-vista-orden) .pos-panel-orden {
        display: none;
    }
}

/* ==================== POS: catálogo ==================== */
.pos-buscador {
    margin-bottom: 0.6rem;
}

.pos-categorias {
    display: flex;
    flex-wrap: wrap;
    gap: 0.4rem;
    margin-bottom: 0.85rem;
}

.pos-categoria {
    cursor: pointer;
    font: inherit;
}

.pos-categoria[aria-pressed="true"] {
    background: var(--cig-primario);
    border-color: var(--cig-primario);
    color: var(--cig-primario-texto);
    font-weight: 700;
}

.pos-productos {
    display: grid;
    grid-template-columns: repeat(auto-fill, minmax(150px, 1fr));
    gap: 0.6rem;
}

.pos-producto {
    display: flex;
    flex-direction: column;
    gap: 0.3rem;
    padding: 0.7rem 0.75rem;
    min-height: 86px;
    background: var(--cig-superficie);
    border: 1px solid var(--cig-borde-suave);
    border-radius: var(--cig-radio-sm);
    font: inherit;
    text-align: left;
    cursor: pointer;
    transition: border-color 0.15s ease, background-color 0.15s ease;
}

.pos-producto:hover {
    border-color: var(--cig-primario);
    background: var(--cig-superficie-alt);
}

.pos-producto-nombre {
    font-weight: 600;
    color: var(--cig-texto);
    overflow-wrap: anywhere;
}

.pos-producto-precio {
    margin-top: auto;
    font-weight: 700;
    color: var(--cig-primario);
    font-variant-numeric: tabular-nums;
}

/* ==================== POS: líneas de la orden ==================== */
.pos-lineas {
    list-style: none;
    margin: 0 0 0.75rem;
    padding: 0;
    display: flex;
    flex-direction: column;
    gap: 0.45rem;
}

.pos-linea {
    display: grid;
    grid-template-columns: minmax(0, 1fr) auto;
    gap: 0.3rem 0.6rem;
    padding: 0.55rem 0.65rem;
    background: var(--cig-superficie-alt);
    border: 1px solid var(--cig-borde-suave);
    border-radius: var(--cig-radio-sm);
}

.pos-linea-datos {
    min-width: 0;
}

.pos-linea-nombre {
    margin: 0;
    font-weight: 600;
    overflow-wrap: anywhere;
}

.pos-linea-detalle {
    margin: 0;
    font-size: 0.8125rem;
    color: var(--cig-texto-suave);
    overflow-wrap: anywhere;
}

.pos-linea-controles {
    display: flex;
    align-items: center;
    gap: 0.35rem;
}

.pos-linea-cantidad {
    display: inline-flex;
    align-items: center;
    gap: 0.35rem;
}

.pos-linea-cantidad p {
    margin: 0;
    min-width: 1.6em;
    text-align: center;
    font-weight: 700;
    font-variant-numeric: tabular-nums;
}

.pos-cantidad-btn {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    width: 30px;
    height: 30px;
    padding: 0;
    border: 1px solid var(--cig-borde);
    border-radius: var(--cig-radio-sm);
    background: var(--cig-superficie);
    color: var(--cig-texto);
    cursor: pointer;
}

.pos-cantidad-btn:hover {
    background: var(--cig-superficie-alt);
}

.pos-linea-importe {
    margin: 0;
    grid-column: 1 / -1;
    text-align: right;
    font-weight: 700;
    font-variant-numeric: tabular-nums;
}

/* ==================== POS: orden ==================== */
.pos-orden-cuerpo {
    padding: 1rem;
}

.pos-grid-compacto {
    gap: 0.75rem;
}

.pos-cliente-resultados {
    display: flex;
    flex-wrap: wrap;
    gap: 0.35rem;
    margin-top: 0.35rem;
}

.pos-cliente-chip {
    cursor: pointer;
    font: inherit;
}

.pos-cliente-elegido {
    display: flex;
    align-items: center;
    gap: 0.35rem;
}

.pos-modalidades {
    display: grid;
    grid-template-columns: repeat(3, minmax(0, 1fr));
    gap: 0.5rem;
}

.pos-modalidad {
    justify-content: center;
    padding: 0.5rem;
}

.pos-check {
    display: flex;
    align-items: center;
    gap: 0.5rem;
    cursor: pointer;
}

.pos-check input {
    width: 1.05rem;
    height: 1.05rem;
    margin: 0;
    accent-color: var(--cig-primario);
    flex-shrink: 0;
}

.pos-totales {
    margin: 0.75rem 0 0.35rem;
    padding-top: 0.75rem;
    border-top: 1px solid var(--cig-borde);
    display: flex;
    flex-direction: column;
    gap: 0.3rem;
}

.pos-total-fila {
    display: flex;
    justify-content: space-between;
    gap: 1rem;
}

.pos-total-fila dt {
    color: var(--cig-texto-suave);
    font-size: 0.9rem;
}

.pos-total-fila dd {
    margin: 0;
    font-variant-numeric: tabular-nums;
    font-weight: 600;
}

.pos-total-final dt,
.pos-total-final dd {
    font-size: 1.15rem;
    font-weight: 800;
    color: var(--cig-texto);
}

/* ==================== POS: cobro ==================== */
.pos-cobro-total {
    font-size: 1.05rem;
}

.pos-cobro-total strong {
    font-size: 1.5rem;
    color: var(--cig-primario);
    font-variant-numeric: tabular-nums;
}

.pos-balance {
    margin-top: 0.85rem;
    padding: 0.6rem 0.75rem;
    border: 1px solid var(--cig-borde);
    border-radius: var(--cig-radio-sm);
    background: var(--cig-superficie-alt);
}

.pos-balance p {
    margin: 0;
    font-weight: 600;
}

.pos-balance.pos-balance-ok {
    border-color: var(--cig-exito);
    background: var(--cig-exito-suave);
    color: var(--cig-exito);
}

.pos-balance.pos-balance-falta {
    border-color: var(--cig-advertencia);
    background: var(--cig-advertencia-suave);
    color: var(--cig-advertencia);
}

.pos-balance.pos-balance-sobra {
    border-color: var(--cig-error);
    background: var(--cig-error-suave);
    color: var(--cig-error);
}

.pos-recibo {
    font-variant-numeric: tabular-nums;
}

.pos-recibo-numero {
    font-size: 1.6rem;
    font-weight: 800;
    margin: 0 0 0.75rem;
}

.pos-recibo dl {
    margin: 0 0 0.75rem;
    display: flex;
    flex-direction: column;
    gap: 0.3rem;
}

.pos-recibo .pos-total-fila dd {
    font-weight: 700;
}

.pos-recibo-pagos {
    margin: 0 0 0.75rem;
    padding: 0;
    list-style: none;
    display: flex;
    flex-direction: column;
    gap: 0.3rem;
}

.pos-recibo-pagos li {
    display: flex;
    justify-content: space-between;
    gap: 1rem;
    padding: 0.35rem 0;
    border-bottom: 1px dashed var(--cig-borde-suave);
    font-size: 0.9375rem;
}

.pos-recibo-destacado {
    margin: 0 0 0.25rem;
    font-size: 1.1rem;
    font-weight: 700;
}

/* ==================== POS: impresión del recibo ====================
 * Al imprimir (body.imprimiendo-recibo) se oculta el contenido de la
 * pagina y el recibo (.solo-impresion dentro del modal) pasa a flujo
 * normal: la hoja sale con el recibo solamente. */
@media print {
    body.imprimiendo-recibo #pos-raiz > *:not(.pos-modales) {
        display: none !important;
    }

    body.imprimiendo-recibo .pos-modales .modal:not([data-modal="pos-recibo"]) {
        display: none !important;
    }

    body.imprimiendo-recibo .modal[data-modal="pos-recibo"] {
        display: block !important;
        position: static !important;
        inset: auto !important;
        padding: 0 !important;
    }

    body.imprimiendo-recibo .modal[data-modal="pos-recibo"] .modal-fondo,
    body.imprimiendo-recibo .modal[data-modal="pos-recibo"] .modal-encabezado,
    body.imprimiendo-recibo .modal[data-modal="pos-recibo"] .modal-acciones {
        display: none !important;
    }

    body.imprimiendo-recibo .modal[data-modal="pos-recibo"] .modal-dialogo {
        max-width: 100% !important;
        max-height: none !important;
        box-shadow: none !important;
        border: none !important;
    }

    body.imprimiendo-recibo .modal[data-modal="pos-recibo"] .modal-cuerpo {
        overflow: visible !important;
        padding: 0 !important;
    }
}
</style>

<script src="<?= e(asset_url('js/pos.js')) ?>" defer></script>
