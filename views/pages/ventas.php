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
 * es posible mediante procesos legales aplicados. El uso, copia, modificación o
 * distribución no autorizada está estrictamente prohibida.
 * @version 0.1.0
 * @creation date 2026-12-30
 * @latest edition 2026-12-30
 */

declare(strict_types=1);

use function Cig\Core\asset_url;
use function Cig\Core\e;

include_once dirname(__DIR__) . '/components/iconos.php';
include_once dirname(__DIR__) . '/components/modal.php';

/**
 * Ventas: listado, detalle y anulación (solo ADMIN/GERENTE).
 * APIs: /api/ventas (módulo Ventas).
 */

/** @var array $usuario */
/** @var bool $puedeEscribir */
$puedeEscribir = $puedeEscribir ?? false;
$rol = (string) ($usuario['rol'] ?? '');
$puedeAnular = in_array($rol, ['ADMIN', 'GERENTE'], true);
?>
<div class="cabecera-pagina">
    <div>
        <h1>Ventas</h1>
        <p class="texto-suave">Listado, detalle y anulación</p>
    </div>
</div>

<section class="tarjeta" aria-label="Ventas">
    <div class="tarjeta-cuerpo" id="crud-ventas"></div>
</section>

<?php
$id = 'modal-detalle-venta';
$titulo = 'Detalle de venta';
$cuerpoHtml = '<div id="contenido-detalle-venta"></div>';
$accionesHtml = '<button type="button" class="btn btn-secundario" data-cerrar-modal>Cerrar</button>';
include dirname(__DIR__) . '/components/modal.php';

$id = 'modal-anular-venta';
$titulo = 'Anular venta';
$cuerpoHtml = '<form id="form-anular-venta" novalidate>
    <div class="campo">
        <label class="campo-etiqueta" for="anular-motivo">Motivo</label>
        <input type="text" id="anular-motivo" class="control" required>
        <p class="ayuda">La anulación restaura inventario y puntos de lealtad, y queda bloqueada si la caja está cerrada.</p>
    </div>
</form>';
$accionesHtml = '<button type="button" class="btn btn-secundario" data-cerrar-modal>Cancelar</button>'
    . ($puedeAnular ? '<button type="button" class="btn btn-peligro" id="btn-guardar-anulacion">Anular venta</button>' : '');
include dirname(__DIR__) . '/components/modal.php';
?>

<script src="<?= e(asset_url('js/paginas.js')) ?>" defer></script>
<script>
(function () {
    'use strict';
    document.addEventListener('DOMContentLoaded', function () {
        if (!window.CIG || !CIG.crud || !CIG.tablaDatos) {
            return;
        }
        var puedeAnular = <?= $puedeAnular ? 'true' : 'false' ?>;
        var ventaAnular = null;
        var crud = null;

        function verVenta(fila) {
            var destino = document.getElementById('contenido-detalle-venta');
            destino.innerHTML = '<p class="texto-suave">Cargando...</p>';
            CIG.modal.abrir('modal-detalle-venta');
            CIG.fetch(CIG.url('/api/ventas/' + encodeURIComponent(fila.id)), { silencioso: true }).then(function (respuesta) {
                var venta = respuesta.data || {};
                destino.innerHTML = '';
                var titulo = document.createElement('p');
                titulo.className = 'texto-suave';
                titulo.textContent = 'Venta #' + venta.numero_venta + ' del ' + CIG.formatoFechaHora(venta.fecha_hora);
                destino.appendChild(titulo);
                var estado = document.createElement('p');
                var insignia = document.createElement('span');
                insignia.className = 'insignia ' + (venta.estado === 'COMPLETADA' ? 'insignia-exito' : 'insignia-error');
                insignia.textContent = venta.estado;
                estado.appendChild(insignia);
                destino.appendChild(estado);

                function seccion(tituloTexto, columnas, filas) {
                    var h4 = document.createElement('h4');
                    h4.textContent = tituloTexto;
                    destino.appendChild(h4);
                    var div = document.createElement('div');
                    destino.appendChild(div);
                    CIG.tablaDatos(div, columnas, filas);
                }

                seccion('Items', [
                    { clave: 'nombre_producto', etiqueta: 'Producto' },
                    { clave: 'nombre_variante', etiqueta: 'Variante' },
                    { clave: 'cantidad', etiqueta: 'Cantidad', alinear: 'derecha' },
                    { clave: 'precio_unitario_congelado', etiqueta: 'Precio', formato: 'moneda', alinear: 'derecha' },
                    { clave: 'subtotal', etiqueta: 'Subtotal', formato: 'moneda', alinear: 'derecha' },
                    { clave: 'notas', etiqueta: 'Notas' }
                ], (venta.items || []).map(function (item) {
                    var copia = {};
                    for (var clave in item) {
                        if (Object.prototype.hasOwnProperty.call(item, clave) && clave !== 'modificadores') {
                            copia[clave] = item[clave];
                        }
                    }
                    copia.modificadores_texto = (item.modificadores || []).map(function (mod) {
                        return mod.nombre_modificador_copia + ' (' + CIG.formatoMoneda(mod.precio_cobrado_copia) + ')';
                    }).join(', ');
                    return copia;
                }));
                seccion('Pagos', [
                    { clave: 'metodo', etiqueta: 'Método' },
                    { clave: 'moneda', etiqueta: 'Moneda' },
                    { clave: 'monto_pagado', etiqueta: 'Pagado', formato: 'moneda', alinear: 'derecha' },
                    { clave: 'monto_recibido', etiqueta: 'Recibido', formato: 'moneda', alinear: 'derecha' },
                    { clave: 'cambio', etiqueta: 'Cambio', formato: 'moneda', alinear: 'derecha' }
                ], venta.pagos || []);
                seccion('Descuentos', [
                    { clave: 'motivo', etiqueta: 'Motivo' },
                    { clave: 'tipo', etiqueta: 'Tipo' },
                    { clave: 'monto', etiqueta: 'Monto', formato: 'moneda', alinear: 'derecha' }
                ], venta.descuentos || []);

                var totales = document.createElement('dl');
                totales.className = 'listado-datos';
                [['Subtotal', venta.monto_subtotal], ['Descuento', venta.monto_descuento], ['IVA', venta.monto_iva],
                 ['Total', venta.monto_total], ['Moneda', venta.moneda], ['Mesa', venta.mesa_id], ['Cliente', venta.cliente_id]]
                    .forEach(function (par) {
                        if (par[1] === null || par[1] === undefined || par[1] === '') {
                            return;
                        }
                        var div = document.createElement('div');
                        div.className = 'listado-dato';
                        var dt = document.createElement('dt');
                        dt.textContent = par[0];
                        var dd = document.createElement('dd');
                        dd.textContent = par[0] === 'Total' || par[0] === 'Subtotal' || par[0] === 'Descuento' || par[0] === 'IVA'
                            ? CIG.formatoMoneda(par[1], venta.moneda) : String(par[1]);
                        div.appendChild(dt);
                        div.appendChild(dd);
                        totales.appendChild(div);
                    });
                destino.appendChild(totales);
            }).catch(function (error) {
                destino.innerHTML = '';
                var p = document.createElement('p');
                p.className = 'texto-suave';
                p.textContent = (error && error.error) ? error.error : 'No fue posible cargar la venta.';
                destino.appendChild(p);
            });
        }

        function abrirAnular(fila) {
            ventaAnular = fila;
            document.getElementById('anular-motivo').value = '';
            CIG.modal.abrir('modal-anular-venta');
        }

        document.getElementById('btn-guardar-anulacion').addEventListener('click', function () {
            var motivo = document.getElementById('anular-motivo').value.trim();
            if (motivo === '') {
                CIG.toast('El motivo es obligatorio.', 'error');
                return;
            }
            var boton = this;
            CIG.botonCargando(boton, true, 'Anulando...');
            CIG.fetch(CIG.url('/api/ventas/' + encodeURIComponent(ventaAnular.id) + '/anular'), {
                metodo: 'POST', body: { motivo: motivo }
            }).then(function (respuesta) {
                CIG.botonCargando(boton, false);
                CIG.modal.cerrar('modal-anular-venta');
                CIG.toast(respuesta.mensaje || 'Venta anulada.', 'exito');
                crud.refrescar();
            }).catch(function () { CIG.botonCargando(boton, false); });
        });

        crud = CIG.crud(document.getElementById('crud-ventas'), {
            endpoint: '/api/ventas',
            etiquetaRegistro: 'venta',
            nombreRegistro: function (fila) { return '#' + fila.numero_venta; },
            filtros: [
                { nombre: 'estado', etiqueta: 'Estado', tipo: 'select', placeholder: 'Todos', opciones: [
                    { valor: 'COMPLETADA', etiqueta: 'COMPLETADA' },
                    { valor: 'ANULADA', etiqueta: 'ANULADA' }
                ] },
                { nombre: 'fecha_desde', etiqueta: 'Desde (YYYY-MM-DD)', tipo: 'texto', placeholder: 'YYYY-MM-DD' },
                { nombre: 'fecha_hasta', etiqueta: 'Hasta (YYYY-MM-DD)', tipo: 'texto', placeholder: 'YYYY-MM-DD' }
            ],
            columnas: [
                { clave: 'numero_venta', etiqueta: 'Folio', alinear: 'derecha' },
                { clave: 'fecha_hora', etiqueta: 'Fecha', formato: 'fecha_hora' },
                { clave: 'monto_total', etiqueta: 'Total', formato: 'moneda', alinear: 'derecha' },
                { clave: 'estado', etiqueta: 'Estado', formato: 'insignia', variantes: { COMPLETADA: 'exito', ANULADA: 'error' } }
            ],
            acciones: [
                { etiqueta: 'Ver', clase: 'btn btn-secundario btn-sm', alClick: function (fila) { verVenta(fila); } },
                { etiqueta: 'Anular', clase: 'btn btn-peligro btn-sm', visible: function (fila) { return puedeAnular && fila.estado === 'COMPLETADA'; }, alClick: function (fila) { abrirAnular(fila); } }
            ],
            alCargar: function () {},
            trasGuardar: null
        });

        /* Total mostrado de la página actual (informativo). */
        var envoltura = document.getElementById('crud-ventas');
        var observer = new MutationObserver(function () {
            var filas = envoltura.querySelectorAll('tbody tr');
            var suma = 0;
            var cantidad = 0;
            filas.forEach(function (tr) {
                var celdas = tr.querySelectorAll('td');
                if (celdas.length >= 3) {
                    var texto = celdas[2].textContent.replace(/[^0-9.-]/g, '');
                    var monto = parseFloat(texto);
                    if (!isNaN(monto)) {
                        suma += monto;
                        cantidad += 1;
                    }
                }
            });
            var info = document.getElementById('total-mostrado');
            if (!info) {
                info = document.createElement('p');
                info.id = 'total-mostrado';
                info.className = 'texto-suave texto-chico';
                envoltura.querySelector('.tabla-envoltura').appendChild(info);
            }
            info.textContent = cantidad > 0
                ? 'Total mostrado: ' + CIG.formatoMoneda(suma.toFixed(2)) + ' (' + cantidad + ' ventas en la página)'
                : '';
        });
        observer.observe(envoltura, { childList: true, subtree: true });
    });
})();
</script>
