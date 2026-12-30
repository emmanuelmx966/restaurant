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
 * Compras: órdenes de compra y cuentas por pagar.
 * APIs: /api/compras/* y /api/proveedores (módulos Compras y Proveedores).
 * Escritura: ADMIN y GERENTE. INVITADO_AUDITORIA solo lectura.
 */

/** @var bool $puedeEscribir */
$puedeEscribir = $puedeEscribir ?? false;
?>
<div class="cabecera-pagina">
    <div>
        <h1>Compras</h1>
        <p class="texto-suave">Órdenes de compra, recepciones y cuentas por pagar</p>
    </div>
</div>

<?php if (!$puedeEscribir): ?>
    <div class="alerta alerta-aviso" role="status">Vista de solo lectura: su rol no tiene permiso de escritura en compras.</div>
<?php endif; ?>

<div class="crud-tabs" role="tablist" aria-label="Secciones de compras">
    <button type="button" class="btn btn-secundario btn-sm" data-tab="ordenes" aria-pressed="true">Órdenes de compra</button>
    <button type="button" class="btn btn-secundario btn-sm" data-tab="cuentas" aria-pressed="false">Cuentas por pagar</button>
</div>

<section id="tab-ordenes" class="tarjeta" aria-label="Órdenes de compra">
    <div class="tarjeta-cuerpo" id="lista-ordenes"></div>
</section>

<section id="tab-cuentas" class="tarjeta oculto" aria-label="Cuentas por pagar">
    <div class="tarjeta-cuerpo" id="lista-cuentas"></div>
</section>

<?php
$id = 'modal-nueva-orden';
$titulo = 'Nueva orden de compra';
$cuerpoHtml = '<form id="form-nueva-orden" novalidate>
    <div class="campo">
        <label class="campo-etiqueta" for="orden-proveedor">Proveedor</label>
        <select id="orden-proveedor" class="control" required></select>
    </div>
    <div class="campo">
        <label class="campo-etiqueta" for="orden-notas">Notas</label>
        <input type="text" id="orden-notas" class="control">
    </div>
    <p class="campo-etiqueta">Items (producto, cantidad, precio unitario)</p>
    <div id="items-orden"></div>
    <button type="button" class="btn btn-secundario btn-sm" id="btn-agregar-item-orden">Agregar item</button>
</form>';
$accionesHtml = '<button type="button" class="btn btn-secundario" data-cerrar-modal>Cancelar</button>'
    . ($puedeEscribir ? '<button type="button" class="btn btn-primario" id="btn-guardar-orden">Crear orden</button>' : '');
include dirname(__DIR__) . '/components/modal.php';

$id = 'modal-recibir';
$titulo = 'Recibir orden de compra';
$cuerpoHtml = '<div id="contenido-recibir"></div>';
$accionesHtml = '<button type="button" class="btn btn-secundario" data-cerrar-modal>Cancelar</button>'
    . ($puedeEscribir ? '<button type="button" class="btn btn-primario" id="btn-guardar-recibir">Registrar recepción</button>' : '');
include dirname(__DIR__) . '/components/modal.php';

$id = 'modal-cancelar-orden';
$titulo = 'Cancelar orden de compra';
$cuerpoHtml = '<form id="form-cancelar-orden" novalidate>
    <div class="campo">
        <label class="campo-etiqueta" for="cancelar-motivo">Motivo</label>
        <input type="text" id="cancelar-motivo" class="control" required>
    </div>
</form>';
$accionesHtml = '<button type="button" class="btn btn-secundario" data-cerrar-modal>Cancelar</button>'
    . ($puedeEscribir ? '<button type="button" class="btn btn-peligro" id="btn-guardar-cancelar">Cancelar orden</button>' : '');
include dirname(__DIR__) . '/components/modal.php';

$id = 'modal-pagar';
$titulo = 'Pagar cuenta';
$cuerpoHtml = '<form id="form-pagar" novalidate>
    <div class="grid-2">
        <div class="campo">
            <label class="campo-etiqueta" for="pagar-monto">Monto</label>
            <input type="text" id="pagar-monto" class="control" required placeholder="0.00">
        </div>
        <div class="campo">
            <label class="campo-etiqueta" for="pagar-metodo">Método</label>
            <select id="pagar-metodo" class="control">
                <option value="EFECTIVO">EFECTIVO</option>
                <option value="TARJETA">TARJETA</option>
                <option value="TRANSFERENCIA">TRANSFERENCIA</option>
            </select>
        </div>
    </div>
    <div class="campo">
        <label class="campo-etiqueta" for="pagar-notas">Notas</label>
        <input type="text" id="pagar-notas" class="control">
    </div>
</form>';
$accionesHtml = '<button type="button" class="btn btn-secundario" data-cerrar-modal>Cancelar</button>'
    . ($puedeEscribir ? '<button type="button" class="btn btn-primario" id="btn-guardar-pago">Registrar pago</button>' : '');
include dirname(__DIR__) . '/components/modal.php';
?>

<script src="<?= e(asset_url('js/paginas.js')) ?>" defer></script>
<script>
(function () {
    'use strict';
    document.addEventListener('DOMContentLoaded', function () {
        if (!window.CIG || !CIG.tablaDatos) {
            return;
        }
        var puedeEscribir = <?= $puedeEscribir ? 'true' : 'false' ?>;
        var proveedores = [];
        var productos = [];
        var paginaOrdenes = 1;
        var paginaCuentas = 1;
        var ordenRecibir = null;
        var cuentaPagar = null;

        function nombreProveedor(id) {
            for (var i = 0; i < proveedores.length; i++) {
                if (proveedores[i].id === id) {
                    return proveedores[i].razon_social;
                }
            }
            return String(id || '--');
        }

        /* Pestañas. */
        var botones = document.querySelectorAll('.crud-tabs [data-tab]');
        for (var i = 0; i < botones.length; i++) {
            botones[i].addEventListener('click', function () {
                for (var j = 0; j < botones.length; j++) {
                    botones[j].setAttribute('aria-pressed', botones[j] === this ? 'true' : 'false');
                }
                document.getElementById('tab-ordenes').classList.toggle('oculto', this.dataset.tab !== 'ordenes');
                document.getElementById('tab-cuentas').classList.toggle('oculto', this.dataset.tab !== 'cuentas');
            });
        }

        /* Órdenes. */
        function cargarOrdenes() {
            CIG.fetch(CIG.url('/api/compras/ordenes?pagina=' + paginaOrdenes), { silencioso: true }).then(function (respuesta) {
                var filas = (respuesta.data || []).map(function (orden) {
                    return {
                        numero_orden: orden.numero_orden,
                        proveedor: nombreProveedor(orden.proveedor_id),
                        estado: orden.estado,
                        fecha_emision: orden.fecha_emision,
                        total: '--'
                    };
                });
                var cont = document.getElementById('lista-ordenes');
                cont.innerHTML = '';
                if (puedeEscribir) {
                    var btn = document.createElement('button');
                    btn.type = 'button';
                    btn.className = 'btn btn-primario';
                    btn.textContent = 'Nueva orden';
                    btn.addEventListener('click', prepararNuevaOrden);
                    cont.appendChild(btn);
                }
                var tabla = document.createElement('div');
                cont.appendChild(tabla);
                CIG.tablaDatos(tabla, [
                    { clave: 'numero_orden', etiqueta: 'Folio', alinear: 'derecha' },
                    { clave: 'proveedor', etiqueta: 'Proveedor' },
                    { clave: 'estado', etiqueta: 'Estado', formato: 'insignia', variantes: { EMITIDA: 'info', PARCIALMENTE_RECIBIDA: 'advertencia', RECIBIDA: 'exito', CANCELADA: 'error' } },
                    { clave: 'fecha_emision', etiqueta: 'Emisión', formato: 'fecha' }
                ], filas);
                /* Botones por fila: ver detalle (total), recibir, cancelar. */
                var filasTabla = tabla.querySelectorAll('tbody tr');
                (respuesta.data || []).forEach(function (orden, indice) {
                    var td = document.createElement('td');
                    td.className = 'tabla-acciones alineacion-derecha';
                    var botones = document.createElement('div');
                    botones.className = 'tabla-acciones-botones';
                    var btnVer = document.createElement('button');
                    btnVer.type = 'button';
                    btnVer.className = 'btn btn-secundario btn-sm';
                    btnVer.textContent = 'Ver';
                    btnVer.addEventListener('click', function () { verOrden(orden); });
                    botones.appendChild(btnVer);
                    if (puedeEscribir && (orden.estado === 'EMITIDA' || orden.estado === 'PARCIALMENTE_RECIBIDA')) {
                        var btnRecibir = document.createElement('button');
                        btnRecibir.type = 'button';
                        btnRecibir.className = 'btn btn-exito btn-sm';
                        btnRecibir.textContent = 'Recibir';
                        btnRecibir.addEventListener('click', function () { abrirRecibir(orden); });
                        botones.appendChild(btnRecibir);
                        var btnCancelar = document.createElement('button');
                        btnCancelar.type = 'button';
                        btnCancelar.className = 'btn btn-peligro btn-sm';
                        btnCancelar.textContent = 'Cancelar';
                        btnCancelar.addEventListener('click', function () { abrirCancelar(orden); });
                        botones.appendChild(btnCancelar);
                    }
                    td.appendChild(botones);
                    filasTabla[indice].appendChild(td);
                });
                if (filasTabla.length > 0) {
                    var encabezado = tabla.querySelector('thead tr');
                    var th = document.createElement('th');
                    th.className = 'tabla-acciones alineacion-derecha';
                    th.textContent = 'Acciones';
                    encabezado.appendChild(th);
                }
                pintarPaginacion(cont, respuesta, paginaOrdenes, function (nueva) { paginaOrdenes = nueva; cargarOrdenes(); });
            }).catch(function () { CIG.toast('No fue posible cargar las órdenes.', 'error'); });
        }

        function pintarPaginacion(cont, respuesta, paginaActual, ir) {
            var paginas = Math.max(1, Math.ceil((parseInt(respuesta.total, 10) || 0) / (parseInt(respuesta.por_pagina, 10) || 20)));
            var nav = document.createElement('nav');
            nav.className = 'paginacion';
            var info = document.createElement('p');
            info.className = 'paginacion-info texto-chico';
            info.textContent = 'Página ' + paginaActual + ' de ' + paginas + ' — total ' + (respuesta.total || 0);
            nav.appendChild(info);
            var lista = document.createElement('ul');
            lista.className = 'paginacion-lista';
            var liPrev = document.createElement('li');
            var btnPrev = document.createElement('button');
            btnPrev.type = 'button';
            btnPrev.className = 'paginacion-enlace';
            btnPrev.textContent = 'Anterior';
            btnPrev.disabled = paginaActual <= 1;
            btnPrev.addEventListener('click', function () { ir(Math.max(1, paginaActual - 1)); });
            liPrev.appendChild(btnPrev);
            lista.appendChild(liPrev);
            var liSig = document.createElement('li');
            var btnSig = document.createElement('button');
            btnSig.type = 'button';
            btnSig.className = 'paginacion-enlace';
            btnSig.textContent = 'Siguiente';
            btnSig.disabled = paginaActual >= paginas;
            btnSig.addEventListener('click', function () { ir(paginaActual + 1); });
            liSig.appendChild(btnSig);
            lista.appendChild(liSig);
            nav.appendChild(lista);
            cont.appendChild(nav);
        }

        function verOrden(orden) {
            CIG.fetch(CIG.url('/api/compras/ordenes/' + encodeURIComponent(orden.id)), { silencioso: true }).then(function (respuesta) {
                var datos = respuesta.data || {};
                CIG.confirmar('Orden ' + datos.numero_orden + ' | Total: ' + CIG.formatoMoneda(datos.total)
                    + '\nItems: ' + (datos.items || []).map(function (item) {
                        return nombreProducto(item.producto_id) + ' x' + item.cantidad_ordenada + ' (recibido: ' + item.cantidad_recibida + ')';
                    }).join(', '), { titulo: 'Detalle de la orden', textoAceptar: 'Cerrar', claseAceptar: 'btn-primario' });
            });
        }

        function nombreProducto(id) {
            for (var i = 0; i < productos.length; i++) {
                if (productos[i].id === id) {
                    return productos[i].nombre;
                }
            }
            return String(id || '--');
        }

        function prepararNuevaOrden() {
            var selector = document.getElementById('orden-proveedor');
            selector.innerHTML = '';
            proveedores.forEach(function (proveedor) {
                var op = document.createElement('option');
                op.value = proveedor.id;
                op.textContent = proveedor.razon_social;
                selector.appendChild(op);
            });
            document.getElementById('items-orden').innerHTML = '';
            agregarItemOrden();
            CIG.modal.abrir('modal-nueva-orden');
        }

        function agregarItemOrden() {
            var fila = document.createElement('div');
            fila.className = 'crud-filtros';
            var producto = document.createElement('select');
            producto.className = 'control';
            producto.setAttribute('aria-label', 'Producto');
            productos.forEach(function (p) {
                var op = document.createElement('option');
                op.value = p.id;
                op.textContent = p.nombre;
                producto.appendChild(op);
            });
            var cantidad = document.createElement('input');
            cantidad.type = 'number';
            cantidad.min = '1';
            cantidad.step = '1';
            cantidad.value = '1';
            cantidad.className = 'control';
            cantidad.setAttribute('aria-label', 'Cantidad');
            var precio = document.createElement('input');
            precio.type = 'text';
            precio.className = 'control';
            precio.placeholder = 'Precio unitario';
            precio.setAttribute('aria-label', 'Precio unitario');
            var borrar = document.createElement('button');
            borrar.type = 'button';
            borrar.className = 'btn btn-peligro btn-sm';
            borrar.textContent = 'Quitar';
            borrar.addEventListener('click', function () { fila.remove(); });
            fila.appendChild(producto);
            fila.appendChild(cantidad);
            fila.appendChild(precio);
            fila.appendChild(borrar);
            document.getElementById('items-orden').appendChild(fila);
        }

        document.getElementById('btn-agregar-item-orden').addEventListener('click', agregarItemOrden);

        document.getElementById('btn-guardar-orden').addEventListener('click', function () {
            var items = [];
            var filas = document.querySelectorAll('#items-orden .crud-filtros');
            for (var i = 0; i < filas.length; i++) {
                var producto = filas[i].querySelector('select');
                var cantidad = filas[i].querySelector('input[type="number"]');
                var precio = filas[i].querySelector('input[type="text"]');
                if (producto.value && cantidad.value && precio.value.trim() !== '') {
                    items.push({ producto_id: producto.value, cantidad: parseInt(cantidad.value, 10), precio_unitario: precio.value.trim() });
                }
            }
            if (items.length === 0) {
                CIG.toast('Agregue al menos un item con precio.', 'error');
                return;
            }
            var cuerpo = { proveedor_id: document.getElementById('orden-proveedor').value, items: items };
            if (document.getElementById('orden-notas').value.trim() !== '') {
                cuerpo.notas = document.getElementById('orden-notas').value.trim();
            }
            var boton = this;
            CIG.botonCargando(boton, true, 'Creando...');
            CIG.fetch(CIG.url('/api/compras/ordenes'), { metodo: 'POST', body: cuerpo }).then(function (respuesta) {
                CIG.botonCargando(boton, false);
                CIG.modal.cerrar('modal-nueva-orden');
                CIG.toast(respuesta.mensaje || 'Orden creada.', 'exito');
                cargarOrdenes();
            }).catch(function () { CIG.botonCargando(boton, false); });
        });

        /* Recepción. */
        function abrirRecibir(orden) {
            ordenRecibir = orden;
            var destino = document.getElementById('contenido-recibir');
            destino.innerHTML = '<p class="texto-suave">Cargando items...</p>';
            CIG.modal.abrir('modal-recibir');
            CIG.fetch(CIG.url('/api/compras/ordenes/' + encodeURIComponent(orden.id)), { silencioso: true }).then(function (respuesta) {
                var datos = respuesta.data || {};
                destino.innerHTML = '';
                var tabla = document.createElement('div');
                destino.appendChild(tabla);
                CIG.tablaDatos(tabla, [
                    { clave: 'producto', etiqueta: 'Producto' },
                    { clave: 'cantidad_ordenada', etiqueta: 'Ordenado', alinear: 'derecha' },
                    { clave: 'cantidad_recibida', etiqueta: 'Recibido', alinear: 'derecha' },
                    { clave: 'precio_unitario', etiqueta: 'Precio', formato: 'moneda', alinear: 'derecha' }
                ], (datos.items || []).map(function (item) {
                    return { id: item.id, producto: nombreProducto(item.producto_id), cantidad_ordenada: item.cantidad_ordenada, cantidad_recibida: item.cantidad_recibida, precio_unitario: item.precio_unitario };
                }));
                var titulo = document.createElement('p');
                titulo.className = 'campo-etiqueta';
                titulo.textContent = 'Cantidad a recibir por item (item_orden_id: cantidad)';
                destino.appendChild(titulo);
                (datos.items || []).forEach(function (item) {
                    var campo = document.createElement('div');
                    campo.className = 'campo';
                    var label = document.createElement('label');
                    label.className = 'campo-etiqueta';
                    label.textContent = nombreProducto(item.producto_id) + ' (ordenado ' + item.cantidad_ordenada + ', recibido ' + item.cantidad_recibida + ')';
                    var input = document.createElement('input');
                    input.type = 'number';
                    input.min = '0';
                    input.step = '1';
                    input.className = 'control recibir-cantidad';
                    input.dataset.itemId = item.id;
                    label.appendChild(input);
                    campo.appendChild(label);
                    destino.appendChild(campo);
                });
            });
        }

        document.getElementById('btn-guardar-recibir').addEventListener('click', function () {
            var items = [];
            document.querySelectorAll('.recibir-cantidad').forEach(function (input) {
                var cantidad = parseInt(input.value, 10) || 0;
                if (cantidad > 0) {
                    items.push({ item_orden_id: input.dataset.itemId, cantidad: cantidad });
                }
            });
            if (items.length === 0) {
                CIG.toast('Indique al menos una cantidad a recibir.', 'error');
                return;
            }
            var boton = this;
            CIG.botonCargando(boton, true, 'Registrando...');
            CIG.fetch(CIG.url('/api/compras/ordenes/' + encodeURIComponent(ordenRecibir.id) + '/recibir'), {
                metodo: 'POST', body: { items: items }
            }).then(function (respuesta) {
                CIG.botonCargando(boton, false);
                CIG.modal.cerrar('modal-recibir');
                CIG.toast('Recepción registrada.', 'exito');
                cargarOrdenes();
            }).catch(function () { CIG.botonCargando(boton, false); });
        });

        function abrirCancelar(orden) {
            ordenRecibir = orden;
            document.getElementById('cancelar-motivo').value = '';
            CIG.modal.abrir('modal-cancelar-orden');
        }

        document.getElementById('btn-guardar-cancelar').addEventListener('click', function () {
            var motivo = document.getElementById('cancelar-motivo').value.trim();
            if (motivo === '') {
                CIG.toast('El motivo es obligatorio.', 'error');
                return;
            }
            var boton = this;
            CIG.botonCargando(boton, true, 'Cancelando...');
            CIG.fetch(CIG.url('/api/compras/ordenes/' + encodeURIComponent(ordenRecibir.id) + '/cancelar'), {
                metodo: 'POST', body: { motivo: motivo }
            }).then(function () {
                CIG.botonCargando(boton, false);
                CIG.modal.cerrar('modal-cancelar-orden');
                CIG.toast('Orden cancelada.', 'exito');
                cargarOrdenes();
            }).catch(function () { CIG.botonCargando(boton, false); });
        });

        /* Cuentas por pagar. */
        function cargarCuentas() {
            CIG.fetch(CIG.url('/api/compras/cuentas-pagar?pagina=' + paginaCuentas), { silencioso: true }).then(function (respuesta) {
                var cont = document.getElementById('lista-cuentas');
                cont.innerHTML = '';
                var filas = (respuesta.data || []).map(function (cuenta) {
                    var vencida = cuenta.estado === 'VENCIDA' || (cuenta.estado !== 'PAGADA' && new Date(String(cuenta.fecha_vencimiento).replace(' ', 'T')).getTime() < Date.now());
                    return {
                        proveedor: nombreProveedor(cuenta.proveedor_id),
                        monto: cuenta.monto,
                        monto_pagado: cuenta.monto_pagado,
                        estado: cuenta.estado,
                        fecha_vencimiento: cuenta.fecha_vencimiento,
                        vencida: vencida ? 'VENCIDA' : 'OK'
                    };
                });
                var tabla = document.createElement('div');
                cont.appendChild(tabla);
                CIG.tablaDatos(tabla, [
                    { clave: 'proveedor', etiqueta: 'Proveedor' },
                    { clave: 'monto', etiqueta: 'Monto', formato: 'moneda', alinear: 'derecha' },
                    { clave: 'monto_pagado', etiqueta: 'Pagado', formato: 'moneda', alinear: 'derecha' },
                    { clave: 'estado', etiqueta: 'Estado', formato: 'insignia', variantes: { PENDIENTE: 'advertencia', PARCIALMENTE_PAGADA: 'info', PAGADA: 'exito', VENCIDA: 'error' } },
                    { clave: 'fecha_vencimiento', etiqueta: 'Vencimiento', formato: 'fecha' },
                    { clave: 'vencida', etiqueta: 'Situación', formato: 'insignia', variantes: { VENCIDA: 'error', OK: 'exito' } }
                ], filas);
                var filasTabla = tabla.querySelectorAll('tbody tr');
                (respuesta.data || []).forEach(function (cuenta, indice) {
                    var td = document.createElement('td');
                    td.className = 'tabla-acciones alineacion-derecha';
                    var botones = document.createElement('div');
                    botones.className = 'tabla-acciones-botones';
                    if (puedeEscribir && cuenta.estado !== 'PAGADA') {
                        var btnPagar = document.createElement('button');
                        btnPagar.type = 'button';
                        btnPagar.className = 'btn btn-exito btn-sm';
                        btnPagar.textContent = 'Pagar';
                        btnPagar.addEventListener('click', function () { abrirPagar(cuenta); });
                        botones.appendChild(btnPagar);
                    }
                    td.appendChild(botones);
                    filasTabla[indice].appendChild(td);
                });
                if (filasTabla.length > 0) {
                    var encabezado = tabla.querySelector('thead tr');
                    var th = document.createElement('th');
                    th.className = 'tabla-acciones alineacion-derecha';
                    th.textContent = 'Acciones';
                    encabezado.appendChild(th);
                }
                pintarPaginacion(cont, respuesta, paginaCuentas, function (nueva) { paginaCuentas = nueva; cargarCuentas(); });
            }).catch(function () { CIG.toast('No fue posible cargar las cuentas.', 'error'); });
        }

        function abrirPagar(cuenta) {
            cuentaPagar = cuenta;
            document.getElementById('pagar-monto').value = '';
            document.getElementById('pagar-notas').value = '';
            CIG.modal.abrir('modal-pagar');
        }

        document.getElementById('btn-guardar-pago').addEventListener('click', function () {
            var monto = document.getElementById('pagar-monto').value.trim();
            if (monto === '') {
                CIG.toast('Indique el monto.', 'error');
                return;
            }
            var cuerpo = { monto: monto, metodo: document.getElementById('pagar-metodo').value };
            if (document.getElementById('pagar-notas').value.trim() !== '') {
                cuerpo.notas = document.getElementById('pagar-notas').value.trim();
            }
            var boton = this;
            CIG.botonCargando(boton, true, 'Registrando...');
            CIG.fetch(CIG.url('/api/compras/cuentas-pagar/' + encodeURIComponent(cuentaPagar.id) + '/pagar'), {
                metodo: 'POST', body: cuerpo
            }).then(function () {
                CIG.botonCargando(boton, false);
                CIG.modal.cerrar('modal-pagar');
                CIG.toast('Pago registrado.', 'exito');
                cargarCuentas();
            }).catch(function () { CIG.botonCargando(boton, false); });
        });

        /* Catálogos de apoyo. */
        function cargarProveedores(paginaActual) {
            return CIG.fetch(CIG.url('/api/proveedores?pagina=' + paginaActual), { silencioso: true }).then(function (respuesta) {
                proveedores = proveedores.concat(respuesta.data || []);
                var total = parseInt(respuesta.total, 10) || 0;
                if (proveedores.length < total && paginaActual < 50) {
                    return cargarProveedores(paginaActual + 1);
                }
                return null;
            });
        }
        function cargarProductos(paginaActual) {
            return CIG.fetch(CIG.url('/api/catalogo/productos?pagina=' + paginaActual), { silencioso: true }).then(function (respuesta) {
                productos = productos.concat(respuesta.data || []);
                var total = parseInt(respuesta.total, 10) || 0;
                if (productos.length < total && paginaActual < 50) {
                    return cargarProductos(paginaActual + 1);
                }
                return null;
            });
        }

        Promise.all([cargarProveedores(1), cargarProductos(1)]).then(function () {
            cargarOrdenes();
            cargarCuentas();
        }).catch(function () {
            cargarOrdenes();
            cargarCuentas();
        });
    });
})();
</script>
