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
 * Pedidos multicanal con máquina de estados. APIs: /api/pedidos (módulo Pedidos).
 * Escritura completa: ADMIN, GERENTE, CAJERO. COCINA solo transiciones a
 * EN_PREPARACION / LISTO_PARA_RECOGER (lo filtra el servicio).
 */

/** @var array $usuario */
/** @var bool $puedeEscribir */
$puedeEscribir = $puedeEscribir ?? false;
$rol = (string) ($usuario['rol'] ?? '');
$esCocina = $rol === 'COCINA';
$puedeTransicionar = $puedeEscribir || $esCocina;
?>
<div class="cabecera-pagina">
    <div>
        <h1>Pedidos</h1>
        <p class="texto-suave">Pedidos multicanal, preparación y entregas</p>
    </div>
    <?php if ($puedeEscribir): ?>
        <button type="button" id="btn-nuevo-pedido" class="btn btn-primario">Nuevo pedido</button>
    <?php endif; ?>
</div>

<?php if (!$puedeTransicionar): ?>
    <div class="alerta alerta-aviso" role="status">Vista de solo lectura de pedidos.</div>
<?php elseif ($esCocina): ?>
    <div class="alerta alerta-aviso" role="status">
        Rol COCINA: solo puede marcar pedidos EN_PREPARACION o LISTO_PARA_RECOGER.
    </div>
<?php endif; ?>

<section class="tarjeta" aria-label="Pedidos">
    <div class="tarjeta-cuerpo">
        <form id="form-filtros-pedidos" novalidate>
            <div class="crud-filtros">
                <div class="campo">
                    <label class="campo-etiqueta" for="filtro-estado">Estado</label>
                    <select id="filtro-estado" class="control">
                        <option value="">Todos</option>
                        <option value="PENDIENTE">PENDIENTE</option>
                        <option value="EN_PREPARACION">EN_PREPARACION</option>
                        <option value="LISTO_PARA_RECOGER">LISTO_PARA_RECOGER</option>
                        <option value="EN_CAMINO">EN_CAMINO</option>
                        <option value="ENTREGADO">ENTREGADO</option>
                        <option value="CANCELADO">CANCELADO</option>
                    </select>
                </div>
                <div class="campo">
                    <label class="campo-etiqueta" for="filtro-canal">Canal</label>
                    <select id="filtro-canal" class="control">
                        <option value="">Todos</option>
                        <option value="POS">POS</option>
                        <option value="WHATSAPP">WHATSAPP</option>
                        <option value="TELEFONO">TELEFONO</option>
                        <option value="OTRO">OTRO</option>
                    </select>
                </div>
                <div class="campo">
                    <label class="campo-etiqueta" for="filtro-modalidad">Modalidad</label>
                    <select id="filtro-modalidad" class="control">
                        <option value="">Todas</option>
                        <option value="LOCAL">LOCAL</option>
                        <option value="RECOGER">RECOGER</option>
                        <option value="DOMICILIO">DOMICILIO</option>
                    </select>
                </div>
                <div class="campo">
                    <label class="campo-etiqueta" for="filtro-buscar">Buscar</label>
                    <input type="text" id="filtro-buscar" class="control" placeholder="Nombre o teléfono">
                </div>
                <div class="campo">
                    <label class="campo-etiqueta" for="filtro-retrasados">Retrasados</label>
                    <select id="filtro-retrasados" class="control">
                        <option value="">No</option>
                        <option value="1">Sí</option>
                    </select>
                </div>
                <button type="submit" class="btn btn-secundario btn-sm">Aplicar</button>
            </div>
        </form>
        <div id="tabla-pedidos"></div>
        <nav class="paginacion" id="paginacion-pedidos" aria-label="Paginación de pedidos"></nav>
    </div>
</section>

<?php
$id = 'modal-nuevo-pedido';
$titulo = 'Nuevo pedido';
$cuerpoHtml = '<form id="form-nuevo-pedido" novalidate>
    <div class="grid-2">
        <div class="campo">
            <label class="campo-etiqueta" for="pedido-canal">Canal</label>
            <select id="pedido-canal" class="control">
                <option value="POS">POS</option>
                <option value="WHATSAPP">WHATSAPP</option>
                <option value="TELEFONO">TELEFONO</option>
                <option value="OTRO">OTRO</option>
            </select>
        </div>
        <div class="campo">
            <label class="campo-etiqueta" for="pedido-modalidad">Modalidad</label>
            <select id="pedido-modalidad" class="control">
                <option value="LOCAL">LOCAL</option>
                <option value="RECOGER">RECOGER</option>
                <option value="DOMICILIO">DOMICILIO</option>
            </select>
        </div>
        <div class="campo">
            <label class="campo-etiqueta" for="pedido-nombre">Nombre del cliente</label>
            <input type="text" id="pedido-nombre" class="control" required>
        </div>
        <div class="campo">
            <label class="campo-etiqueta" for="pedido-telefono">Teléfono</label>
            <input type="text" id="pedido-telefono" class="control">
        </div>
        <div class="campo oculto" id="campo-direccion">
            <label class="campo-etiqueta" for="pedido-direccion">Dirección de entrega</label>
            <input type="text" id="pedido-direccion" class="control">
        </div>
        <div class="campo">
            <label class="campo-etiqueta" for="pedido-hora">Hora programada</label>
            <input type="datetime-local" id="pedido-hora" class="control">
        </div>
        <div class="campo">
            <label class="campo-etiqueta" for="pedido-instrucciones">Instrucciones especiales</label>
            <input type="text" id="pedido-instrucciones" class="control">
        </div>
        <div class="campo">
            <label class="campo-etiqueta" for="pedido-notas">Notas</label>
            <input type="text" id="pedido-notas" class="control">
        </div>
    </div>
    <p class="campo-etiqueta">Items del pedido</p>
    <div id="items-pedido"></div>
    <button type="button" class="btn btn-secundario btn-sm" id="btn-agregar-item">Agregar item</button>
</form>';
$accionesHtml = '<button type="button" class="btn btn-secundario" data-cerrar-modal>Cancelar</button>'
    . ($puedeEscribir ? '<button type="button" class="btn btn-primario" id="btn-guardar-pedido">Crear pedido</button>' : '');
include dirname(__DIR__) . '/components/modal.php';

$id = 'modal-reprogramar';
$titulo = 'Reprogramar pedido';
$cuerpoHtml = '<form id="form-reprogramar" novalidate>
    <div class="campo">
        <label class="campo-etiqueta" for="reprogramar-hora">Nueva hora programada</label>
        <input type="datetime-local" id="reprogramar-hora" class="control" required>
        <p class="ayuda">Solo pedidos PENDIENTE o EN_PREPARACION pueden reprogramarse.</p>
    </div>
</form>';
$accionesHtml = '<button type="button" class="btn btn-secundario" data-cerrar-modal>Cancelar</button>'
    . ($puedeEscribir ? '<button type="button" class="btn btn-primario" id="btn-guardar-reprogramar">Guardar</button>' : '');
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
        var esCocina = <?= $esCocina ? 'true' : 'false' ?>;
        var puedeTransicionar = puedeEscribir || esCocina;
        var pagina = 1;
        var total = 0;
        var porPagina = 20;
        var productos = [];

        var TRANSICIONES = {
            PENDIENTE: ['EN_PREPARACION', 'CANCELADO'],
            EN_PREPARACION: ['LISTO_PARA_RECOGER', 'CANCELADO'],
            LISTO_PARA_RECOGER: ['EN_CAMINO', 'ENTREGADO', 'CANCELADO'],
            EN_CAMINO: ['ENTREGADO', 'CANCELADO'],
            ENTREGADO: [],
            CANCELADO: []
        };

        function etiquetasEstado() {
            return { PENDIENTE: 'info', EN_PREPARACION: 'advertencia', LISTO_PARA_RECOGER: 'exito', EN_CAMINO: 'info', ENTREGADO: 'exito', CANCELADO: 'error' };
        }

        function esRetrasado(pedido) {
            if (!pedido.hora_programada || pedido.estado === 'ENTREGADO' || pedido.estado === 'CANCELADO') {
                return false;
            }
            return new Date(String(pedido.hora_programada).replace(' ', 'T')).getTime() < Date.now();
        }

        function cargar() {
            var params = new URLSearchParams();
            params.set('pagina', String(pagina));
            ['estado', 'canal', 'modalidad', 'buscar', 'retrasados'].forEach(function (nombre) {
                var control = document.getElementById('filtro-' + nombre);
                if (control && control.value !== '') {
                    params.set(nombre, control.value);
                }
            });
            CIG.fetch(CIG.url('/api/pedidos?' + params.toString()), { silencioso: true }).then(function (respuesta) {
                var filas = respuesta.data || [];
                total = parseInt(respuesta.total, 10) || 0;
                porPagina = parseInt(respuesta.por_pagina, 10) || 20;
                pintar(filas);
            }).catch(function (error) {
                document.getElementById('tabla-pedidos').innerHTML = '';
                CIG.toast((error && error.error) ? error.error : 'No fue posible cargar los pedidos.', 'error');
            });
        }

        function pintar(filas) {
            var contenedor = document.getElementById('tabla-pedidos');
            contenedor.innerHTML = '';
            var envoltura = document.createElement('div');
            envoltura.className = 'tabla-envoltura';
            var tabla = document.createElement('table');
            tabla.className = 'tabla';
            var thead = document.createElement('thead');
            var tr = document.createElement('tr');
            ['Folio', 'Canal', 'Modalidad', 'Cliente', 'Programado', 'Creado', 'Estado', 'Retrasado', 'Acciones'].forEach(function (titulo, indice) {
                var th = document.createElement('th');
                th.setAttribute('scope', 'col');
                if (indice >= 8) {
                    th.className = 'tabla-acciones alineacion-derecha';
                }
                th.textContent = titulo;
                tr.appendChild(th);
            });
            thead.appendChild(tr);
            tabla.appendChild(thead);
            var tbody = document.createElement('tbody');
            if (filas.length === 0) {
                var trVacio = document.createElement('tr');
                var tdVacio = document.createElement('td');
                tdVacio.colSpan = '9';
                var vacio = document.createElement('div');
                vacio.className = 'estado-vacio';
                var p = document.createElement('p');
                p.textContent = 'Sin pedidos para los filtros aplicados.';
                vacio.appendChild(p);
                tdVacio.appendChild(vacio);
                trVacio.appendChild(tdVacio);
                tbody.appendChild(trVacio);
            }
            filas.forEach(function (pedido) {
                var tr = document.createElement('tr');
                [String(pedido.numero_pedido), pedido.canal, pedido.modalidad, pedido.nombre_cliente,
                 CIG.formatoFechaHora(pedido.hora_programada), CIG.formatoFechaHora(pedido.creado_en)].forEach(function (texto) {
                    var td = document.createElement('td');
                    td.textContent = texto || '--';
                    tr.appendChild(td);
                });
                var tdEstado = document.createElement('td');
                var insignia = document.createElement('span');
                insignia.className = 'insignia insignia-' + (etiquetasEstado()[pedido.estado] || 'neutral');
                insignia.textContent = pedido.estado;
                tdEstado.appendChild(insignia);
                tr.appendChild(tdEstado);
                var tdRetraso = document.createElement('td');
                if (esRetrasado(pedido)) {
                    var insigniaRetraso = document.createElement('span');
                    insigniaRetraso.className = 'insignia insignia-error';
                    insigniaRetraso.textContent = 'RETRASADO';
                    tdRetraso.appendChild(insigniaRetraso);
                } else {
                    tdRetraso.textContent = '--';
                }
                tr.appendChild(tdRetraso);
                var tdAcciones = document.createElement('td');
                tdAcciones.className = 'tabla-acciones alineacion-derecha';
                var botones = document.createElement('div');
                botones.className = 'tabla-acciones-botones';
                if (puedeTransicionar) {
                    (TRANSICIONES[pedido.estado] || []).forEach(function (destino) {
                        if (esCocina && destino !== 'EN_PREPARACION' && destino !== 'LISTO_PARA_RECOGER') {
                            return;
                        }
                        if (destino === 'EN_CAMINO' && pedido.modalidad !== 'DOMICILIO') {
                            return;
                        }
                        var boton = document.createElement('button');
                        boton.type = 'button';
                        boton.className = destino === 'CANCELADO' ? 'btn btn-peligro btn-sm' : 'btn btn-secundario btn-sm';
                        boton.textContent = destino;
                        boton.addEventListener('click', function () {
                            CIG.fetch(CIG.url('/api/pedidos/' + encodeURIComponent(pedido.id) + '/transicion'), {
                                metodo: 'POST', body: { estado: destino }
                            }).then(function (respuesta) {
                                CIG.toast(respuesta.mensaje || 'Estado actualizado.', 'exito');
                                cargar();
                            }).catch(function () { /* toast visible */ });
                        });
                        botones.appendChild(boton);
                    });
                    if (puedeEscribir && (pedido.estado === 'PENDIENTE' || pedido.estado === 'EN_PREPARACION')) {
                        var btnReprogramar = document.createElement('button');
                        btnReprogramar.type = 'button';
                        btnReprogramar.className = 'btn btn-secundario btn-sm';
                        btnReprogramar.textContent = 'Reprogramar';
                        btnReprogramar.addEventListener('click', function () {
                            abrirReprogramar(pedido);
                        });
                        botones.appendChild(btnReprogramar);
                    }
                }
                tdAcciones.appendChild(botones);
                tr.appendChild(tdAcciones);
                tbody.appendChild(tr);
            });
            tabla.appendChild(tbody);
            envoltura.appendChild(tabla);
            contenedor.appendChild(envoltura);

            var nav = document.getElementById('paginacion-pedidos');
            nav.innerHTML = '';
            var paginas = Math.max(1, Math.ceil(total / porPagina));
            var info = document.createElement('p');
            info.className = 'paginacion-info texto-chico';
            info.textContent = 'Página ' + pagina + ' de ' + paginas + ' — total ' + total;
            nav.appendChild(info);
            var lista = document.createElement('ul');
            lista.className = 'paginacion-lista';
            var liPrev = document.createElement('li');
            var btnPrev = document.createElement('button');
            btnPrev.type = 'button';
            btnPrev.className = 'paginacion-enlace';
            btnPrev.textContent = 'Anterior';
            btnPrev.disabled = pagina <= 1;
            btnPrev.addEventListener('click', function () { pagina -= 1; cargar(); });
            liPrev.appendChild(btnPrev);
            lista.appendChild(liPrev);
            var liSig = document.createElement('li');
            var btnSig = document.createElement('button');
            btnSig.type = 'button';
            btnSig.className = 'paginacion-enlace';
            btnSig.textContent = 'Siguiente';
            btnSig.disabled = pagina >= paginas;
            btnSig.addEventListener('click', function () { pagina += 1; cargar(); });
            liSig.appendChild(btnSig);
            lista.appendChild(liSig);
            nav.appendChild(lista);
        }

        document.getElementById('form-filtros-pedidos').addEventListener('submit', function (evento) {
            evento.preventDefault();
            pagina = 1;
            cargar();
        });

        /* Nuevo pedido. */
        var contItems = document.getElementById('items-pedido');

        function filaItem() {
            var fila = document.createElement('div');
            fila.className = 'crud-filtros';
            var producto = document.createElement('select');
            producto.className = 'control';
            producto.setAttribute('aria-label', 'Producto');
            (productos || []).forEach(function (p) {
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
            var notas = document.createElement('input');
            notas.type = 'text';
            notas.className = 'control';
            notas.placeholder = 'Notas del item';
            notas.setAttribute('aria-label', 'Notas del item');
            var borrar = document.createElement('button');
            borrar.type = 'button';
            borrar.className = 'btn btn-peligro btn-sm';
            borrar.textContent = 'Quitar';
            borrar.addEventListener('click', function () { fila.remove(); });
            fila.appendChild(producto);
            fila.appendChild(cantidad);
            fila.appendChild(notas);
            fila.appendChild(borrar);
            contItems.appendChild(fila);
        }

        document.getElementById('btn-agregar-item').addEventListener('click', filaItem);

        document.getElementById('pedido-modalidad').addEventListener('change', function () {
            document.getElementById('campo-direccion').classList.toggle('oculto', this.value !== 'DOMICILIO');
        });

        document.getElementById('btn-nuevo-pedido').addEventListener('click', function () {
            contItems.innerHTML = '';
            filaItem();
            CIG.modal.abrir('modal-nuevo-pedido');
        });

        document.getElementById('btn-guardar-pedido').addEventListener('click', function () {
            var items = [];
            var filas = contItems.querySelectorAll('.crud-filtros');
            for (var i = 0; i < filas.length; i++) {
                var producto = filas[i].querySelector('select');
                var cantidad = filas[i].querySelector('input[type="number"]');
                var notas = filas[i].querySelector('input[type="text"]');
                if (!producto.value || !cantidad.value) {
                    continue;
                }
                var item = { producto_id: producto.value, cantidad: parseInt(cantidad.value, 10) };
                if (notas.value.trim() !== '') {
                    item.notas = notas.value.trim();
                }
                items.push(item);
            }
            if (items.length === 0) {
                CIG.toast('El pedido debe incluir al menos un item.', 'error');
                return;
            }
            var cuerpo = {
                canal: document.getElementById('pedido-canal').value,
                modalidad: document.getElementById('pedido-modalidad').value,
                nombre_cliente: document.getElementById('pedido-nombre').value.trim(),
                items: items
            };
            if (document.getElementById('pedido-telefono').value.trim() !== '') {
                cuerpo.telefono_cliente = document.getElementById('pedido-telefono').value.trim();
            }
            if (cuerpo.modalidad === 'DOMICILIO' && document.getElementById('pedido-direccion').value.trim() !== '') {
                cuerpo.direccion_entrega = document.getElementById('pedido-direccion').value.trim();
            }
            if (document.getElementById('pedido-hora').value !== '') {
                cuerpo.hora_programada = document.getElementById('pedido-hora').value.replace('T', ' ') + ':00';
            }
            if (document.getElementById('pedido-instrucciones').value.trim() !== '') {
                cuerpo.instrucciones_especiales = document.getElementById('pedido-instrucciones').value.trim();
            }
            if (document.getElementById('pedido-notas').value.trim() !== '') {
                cuerpo.notas = document.getElementById('pedido-notas').value.trim();
            }
            var boton = this;
            CIG.botonCargando(boton, true, 'Creando...');
            CIG.fetch(CIG.url('/api/pedidos'), { metodo: 'POST', body: cuerpo }).then(function (respuesta) {
                CIG.botonCargando(boton, false);
                CIG.modal.cerrar('modal-nuevo-pedido');
                CIG.toast(respuesta.mensaje || 'Pedido creado.', 'exito');
                cargar();
            }).catch(function (error) {
                CIG.botonCargando(boton, false);
                if (error && error.status === 422 && error.detalles && error.detalles.errors) {
                    var errores = error.detalles.errors;
                    for (var clave in errores) {
                        if (Object.prototype.hasOwnProperty.call(errores, clave)) {
                            CIG.toast(clave + ': ' + errores[clave].join(' '), 'error');
                        }
                    }
                }
            });
        });

        /* Reprogramar. */
        var pedidoReprogramar = null;

        function abrirReprogramar(pedido) {
            pedidoReprogramar = pedido;
            document.getElementById('reprogramar-hora').value = '';
            CIG.modal.abrir('modal-reprogramar');
        }

        document.getElementById('btn-guardar-reprogramar').addEventListener('click', function () {
            var hora = document.getElementById('reprogramar-hora').value;
            if (hora === '') {
                CIG.toast('Indique la nueva hora.', 'error');
                return;
            }
            var boton = this;
            CIG.botonCargando(boton, true, 'Guardando...');
            CIG.fetch(CIG.url('/api/pedidos/' + encodeURIComponent(pedidoReprogramar.id) + '/reprogramar'), {
                metodo: 'POST', body: { hora_programada: hora.replace('T', ' ') + ':00' }
            }).then(function (respuesta) {
                CIG.botonCargando(boton, false);
                CIG.modal.cerrar('modal-reprogramar');
                CIG.toast(respuesta.mensaje || 'Pedido reprogramado.', 'exito');
                cargar();
            }).catch(function () {
                CIG.botonCargando(boton, false);
            });
        });

        /* Productos para los items. */
        function cargarProductos(paginaActual) {
            return CIG.fetch(CIG.url('/api/catalogo/productos?pagina=' + paginaActual), { silencioso: true }).then(function (respuesta) {
                productos = productos.concat(respuesta.data || []);
                var totalProductos = parseInt(respuesta.total, 10) || 0;
                if (productos.length < totalProductos && paginaActual < 50) {
                    return cargarProductos(paginaActual + 1);
                }
                return null;
            });
        }

        cargarProductos(1).then(cargar).catch(cargar);
    });
})();
</script>
