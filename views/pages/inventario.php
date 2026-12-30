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
 * Inventario: existencias, movimientos, almacenes, ajustes, transferencias y mermas.
 * APIs: /api/inventario/* y /api/catalogo/productos. Escritura: ADMIN y GERENTE.
 */

/** @var bool $puedeEscribir */
$puedeEscribir = $puedeEscribir ?? false;
?>
<div class="cabecera-pagina">
    <div>
        <h1>Inventario</h1>
        <p class="texto-suave">Existencias, movimientos, almacenes y mermas</p>
    </div>
    <?php if ($puedeEscribir): ?>
        <div class="crud-filtros">
            <button type="button" class="btn btn-secundario" id="btn-ajuste">Ajuste</button>
            <button type="button" class="btn btn-secundario" id="btn-transferencia">Transferencia</button>
            <button type="button" class="btn btn-peligro" id="btn-merma">Merma</button>
        </div>
    <?php endif; ?>
</div>

<?php if (!$puedeEscribir): ?>
    <div class="alerta alerta-aviso" role="status">Vista de solo lectura: su rol no tiene permiso de escritura en inventario.</div>
<?php endif; ?>

<div class="crud-tabs" role="tablist" aria-label="Secciones de inventario">
    <button type="button" class="btn btn-secundario btn-sm" data-tab="existencias" aria-pressed="true">Existencias</button>
    <button type="button" class="btn btn-secundario btn-sm" data-tab="movimientos" aria-pressed="false">Movimientos</button>
    <button type="button" class="btn btn-secundario btn-sm" data-tab="almacenes" aria-pressed="false">Almacenes</button>
</div>

<section id="tab-existencias" class="tarjeta" aria-label="Existencias">
    <div class="tarjeta-cuerpo">
        <form id="form-existencias" novalidate>
            <div class="crud-filtros">
                <div class="campo">
                    <label class="campo-etiqueta" for="existencias-buscar">Buscar producto</label>
                    <input type="text" id="existencias-buscar" class="control" placeholder="Nombre del producto">
                </div>
                <div class="campo">
                    <label class="campo-etiqueta" for="existencias-bajo">Solo bajo stock</label>
                    <select id="existencias-bajo" class="control">
                        <option value="">No</option>
                        <option value="1">Sí</option>
                    </select>
                </div>
                <button type="submit" class="btn btn-secundario btn-sm">Aplicar</button>
            </div>
        </form>
        <div id="tabla-existencias"></div>
    </div>
</section>

<section id="tab-movimientos" class="tarjeta oculto" aria-label="Movimientos">
    <div class="tarjeta-cuerpo" id="crud-movimientos"></div>
</section>

<section id="tab-almacenes" class="tarjeta oculto" aria-label="Almacenes">
    <div class="tarjeta-cuerpo" id="crud-almacenes"></div>
</section>

<?php
$id = 'modal-ajuste';
$titulo = 'Ajuste de inventario';
$cuerpoHtml = '<form id="form-ajuste" novalidate>
    <div class="campo"><label class="campo-etiqueta" for="ajuste-producto">Producto</label>
        <select id="ajuste-producto" class="control" required></select></div>
    <div class="campo"><label class="campo-etiqueta" for="ajuste-cantidad">Cantidad física contada</label>
        <input type="text" id="ajuste-cantidad" class="control" required placeholder="0.00"></div>
    <div class="campo"><label class="campo-etiqueta" for="ajuste-motivo">Motivo</label>
        <input type="text" id="ajuste-motivo" class="control" required></div>
</form>';
$accionesHtml = '<button type="button" class="btn btn-secundario" data-cerrar-modal>Cancelar</button>'
    . ($puedeEscribir ? '<button type="button" class="btn btn-primario" id="btn-guardar-ajuste">Registrar ajuste</button>' : '');
include dirname(__DIR__) . '/components/modal.php';

$id = 'modal-transferencia';
$titulo = 'Transferencia entre almacenes';
$cuerpoHtml = '<form id="form-transferencia" novalidate>
    <div class="campo"><label class="campo-etiqueta" for="trans-producto">Producto</label>
        <select id="trans-producto" class="control" required></select></div>
    <div class="grid-2">
        <div class="campo"><label class="campo-etiqueta" for="trans-cantidad">Cantidad</label>
            <input type="number" id="trans-cantidad" class="control" min="1" step="1" required></div>
        <div class="campo"><label class="campo-etiqueta" for="trans-origen">Almacén origen</label>
            <select id="trans-origen" class="control" required></select></div>
        <div class="campo"><label class="campo-etiqueta" for="trans-destino">Almacén destino</label>
            <select id="trans-destino" class="control" required></select></div>
    </div>
    <div class="campo"><label class="campo-etiqueta" for="trans-notas">Notas</label>
        <input type="text" id="trans-notas" class="control"></div>
</form>';
$accionesHtml = '<button type="button" class="btn btn-secundario" data-cerrar-modal>Cancelar</button>'
    . ($puedeEscribir ? '<button type="button" class="btn btn-primario" id="btn-guardar-trans">Registrar transferencia</button>' : '');
include dirname(__DIR__) . '/components/modal.php';

$id = 'modal-merma';
$titulo = 'Registrar merma';
$cuerpoHtml = '<form id="form-merma" novalidate>
    <div class="campo"><label class="campo-etiqueta" for="merma-producto">Producto</label>
        <select id="merma-producto" class="control" required></select></div>
    <div class="grid-2">
        <div class="campo"><label class="campo-etiqueta" for="merma-cantidad">Cantidad</label>
            <input type="text" id="merma-cantidad" class="control" required placeholder="0.000"></div>
        <div class="campo"><label class="campo-etiqueta" for="merma-motivo">Motivo</label>
            <input type="text" id="merma-motivo" class="control" required></div>
    </div>
    <div class="campo"><label class="campo-etiqueta" for="merma-justificacion">Justificación</label>
        <textarea id="merma-justificacion" class="control" rows="3"></textarea></div>
</form>';
$accionesHtml = '<button type="button" class="btn btn-secundario" data-cerrar-modal>Cancelar</button>'
    . ($puedeEscribir ? '<button type="button" class="btn btn-peligro" id="btn-guardar-merma">Registrar merma</button>' : '');
include dirname(__DIR__) . '/components/modal.php';
?>

<script src="<?= e(asset_url('js/paginas.js')) ?>" defer></script>
<script>
(function () {
    'use strict';
    document.addEventListener('DOMContentLoaded', function () {
        if (!window.CIG || !CIG.crud) {
            return;
        }
        var puedeEscribir = <?= $puedeEscribir ? 'true' : 'false' ?>;
        var productos = [];
        var almacenes = [];
        var existencias = [];

        function opcionesProductos() {
            return productos.map(function (p) { return { valor: p.id, etiqueta: p.nombre }; });
        }
        function opcionesAlmacenes() {
            return almacenes.map(function (a) { return { valor: a.id, etiqueta: a.nombre }; });
        }

        var botones = document.querySelectorAll('.crud-tabs [data-tab]');
        for (var i = 0; i < botones.length; i++) {
            botones[i].addEventListener('click', function () {
                for (var j = 0; j < botones.length; j++) {
                    botones[j].setAttribute('aria-pressed', botones[j] === this ? 'true' : 'false');
                }
                ['existencias', 'movimientos', 'almacenes'].forEach(function (tab) {
                    document.getElementById('tab-' + tab).classList.toggle('oculto', tab !== this.dataset.tab);
                }, this);
            });
        }

        /* Existencias con buscador local. */
        function cargarExistencias() {
            var bajo = document.getElementById('existencias-bajo').value === '1';
            var url = CIG.url('/api/inventario/existencias' + (bajo ? '?bajo_stock=1' : ''));
            CIG.fetch(url, { silencioso: true }).then(function (respuesta) {
                existencias = respuesta.data || [];
                pintarExistencias();
            }).catch(function (error) {
                CIG.toast((error && error.error) ? error.error : 'No fue posible cargar las existencias.', 'error');
            });
        }

        function pintarExistencias() {
            var buscar = document.getElementById('existencias-buscar').value.trim().toLowerCase();
            var filas = existencias.filter(function (fila) {
                return buscar === '' || String(fila.nombre || '').toLowerCase().indexOf(buscar) !== -1;
            }).map(function (fila) {
                return {
                    nombre: fila.nombre,
                    existencia: fila.existencia,
                    stock_minimo: fila.stock_minimo,
                    costo: fila.costo,
                    situacion: parseFloat(fila.existencia) <= parseFloat(fila.stock_minimo) ? 'BAJO STOCK' : 'OK'
                };
            });
            CIG.tablaDatos(document.getElementById('tabla-existencias'), [
                { clave: 'nombre', etiqueta: 'Producto' },
                { clave: 'existencia', etiqueta: 'Existencia', alinear: 'derecha' },
                { clave: 'stock_minimo', etiqueta: 'Mínimo', alinear: 'derecha' },
                { clave: 'costo', etiqueta: 'Costo', formato: 'moneda', alinear: 'derecha' },
                { clave: 'situacion', etiqueta: 'Situación', formato: 'insignia', variantes: { 'BAJO STOCK': 'error', OK: 'exito' } }
            ], filas);
        }

        document.getElementById('form-existencias').addEventListener('submit', function (evento) {
            evento.preventDefault();
            cargarExistencias();
        });

        /* Movimientos (solo lectura, paginado). */
        var crudMovimientos = CIG.crud(document.getElementById('crud-movimientos'), {
            endpoint: '/api/inventario/movimientos',
            etiquetaRegistro: 'movimiento',
            nombreRegistro: function (fila) { return fila.producto_nombre || fila.producto_id; },
            filtros: [
                { nombre: 'producto_id', etiqueta: 'ID de producto', tipo: 'texto', placeholder: 'Ej. a1b2c3...' },
                { nombre: 'tipo', etiqueta: 'Tipo', tipo: 'select', placeholder: 'Todos', opciones: [
                    { valor: 'ENTRADA', etiqueta: 'ENTRADA' },
                    { valor: 'SALIDA', etiqueta: 'SALIDA' },
                    { valor: 'AJUSTE', etiqueta: 'AJUSTE' },
                    { valor: 'TRANSFERENCIA', etiqueta: 'TRANSFERENCIA' }
                ] },
                { nombre: 'referencia_tipo', etiqueta: 'Referencia', tipo: 'texto', placeholder: 'Ej. VENTA, COMPRA' },
                { nombre: 'fecha_desde', etiqueta: 'Desde (YYYY-MM-DD)', tipo: 'texto', placeholder: 'YYYY-MM-DD' },
                { nombre: 'fecha_hasta', etiqueta: 'Hasta (YYYY-MM-DD)', tipo: 'texto', placeholder: 'YYYY-MM-DD' }
            ],
            columnas: [
                { clave: 'fecha', etiqueta: 'Fecha', formato: 'fecha_hora' },
                { clave: 'tipo', etiqueta: 'Tipo', formato: 'insignia', variantes: { ENTRADA: 'exito', SALIDA: 'advertencia', AJUSTE: 'info', TRANSFERENCIA: 'neutral' } },
                { clave: 'producto_nombre', etiqueta: 'Producto' },
                { clave: 'cantidad', etiqueta: 'Cantidad', alinear: 'derecha' },
                { clave: 'stock_antes', etiqueta: 'Stock antes', alinear: 'derecha' },
                { clave: 'stock_despues', etiqueta: 'Stock después', alinear: 'derecha' },
                { clave: 'referencia_tipo', etiqueta: 'Referencia' },
                { clave: 'usuario_nombre', etiqueta: 'Usuario' }
            ]
        });

        /* Almacenes. */
        var crudAlmacenes = CIG.crud(document.getElementById('crud-almacenes'), {
            endpoint: '/api/inventario/almacenes',
            crear: puedeEscribir ? '/api/inventario/almacenes' : null,
            actualizar: puedeEscribir ? '/api/inventario/almacenes/{id}' : null,
            eliminar: puedeEscribir ? '/api/inventario/almacenes/{id}' : null,
            etiquetaRegistro: 'almacén',
            nombreRegistro: function (fila) { return fila.nombre; },
            textoNuevo: 'Nuevo almacén',
            columnas: [
                { clave: 'codigo', etiqueta: 'Código' },
                { clave: 'nombre', etiqueta: 'Nombre' },
                { clave: 'descripcion', etiqueta: 'Descripción' },
                { clave: 'activo', etiqueta: 'Activo', formato: 'booleano' }
            ],
            formulario: [
                { nombre: 'codigo', etiqueta: 'Código', tipo: 'texto', obligatorio: true },
                { nombre: 'nombre', etiqueta: 'Nombre', tipo: 'texto', obligatorio: true },
                { nombre: 'descripcion', etiqueta: 'Descripción', tipo: 'textarea' }
            ]
        });

        /* Ajuste / transferencia / merma. */
        function llenarSelect(id, opciones) {
            var selector = document.getElementById(id);
            selector.innerHTML = '';
            opciones.forEach(function (op) {
                var option = document.createElement('option');
                option.value = op.valor;
                option.textContent = op.etiqueta;
                selector.appendChild(option);
            });
        }

        document.getElementById('btn-ajuste').addEventListener('click', function () {
            llenarSelect('ajuste-producto', opcionesProductos());
            CIG.modal.abrir('modal-ajuste');
        });
        document.getElementById('btn-transferencia').addEventListener('click', function () {
            llenarSelect('trans-producto', opcionesProductos());
            llenarSelect('trans-origen', opcionesAlmacenes());
            llenarSelect('trans-destino', opcionesAlmacenes());
            CIG.modal.abrir('modal-transferencia');
        });
        document.getElementById('btn-merma').addEventListener('click', function () {
            llenarSelect('merma-producto', opcionesProductos());
            CIG.modal.abrir('modal-merma');
        });

        document.getElementById('btn-guardar-ajuste').addEventListener('click', function () {
            var boton = this;
            CIG.botonCargando(boton, true, 'Registrando...');
            CIG.fetch(CIG.url('/api/inventario/ajustes'), {
                metodo: 'POST',
                body: {
                    producto_id: document.getElementById('ajuste-producto').value,
                    cantidad_fisica: document.getElementById('ajuste-cantidad').value.trim(),
                    motivo: document.getElementById('ajuste-motivo').value.trim()
                }
            }).then(function (respuesta) {
                CIG.botonCargando(boton, false);
                CIG.modal.cerrar('modal-ajuste');
                CIG.toast(respuesta.mensaje || 'Ajuste registrado.', 'exito');
                cargarExistencias();
                crudMovimientos.refrescar();
            }).catch(function () { CIG.botonCargando(boton, false); });
        });

        document.getElementById('btn-guardar-trans').addEventListener('click', function () {
            var boton = this;
            CIG.botonCargando(boton, true, 'Registrando...');
            CIG.fetch(CIG.url('/api/inventario/transferencias'), {
                metodo: 'POST',
                body: {
                    producto_id: document.getElementById('trans-producto').value,
                    cantidad: parseInt(document.getElementById('trans-cantidad').value, 10),
                    origen: document.getElementById('trans-origen').value,
                    destino: document.getElementById('trans-destino').value,
                    notas: document.getElementById('trans-notas').value.trim()
                }
            }).then(function (respuesta) {
                CIG.botonCargando(boton, false);
                CIG.modal.cerrar('modal-transferencia');
                CIG.toast(respuesta.mensaje || 'Transferencia registrada.', 'exito');
                crudMovimientos.refrescar();
            }).catch(function () { CIG.botonCargando(boton, false); });
        });

        document.getElementById('btn-guardar-merma').addEventListener('click', function () {
            var boton = this;
            CIG.botonCargando(boton, true, 'Registrando...');
            CIG.fetch(CIG.url('/api/inventario/mermas'), {
                metodo: 'POST',
                body: {
                    producto_id: document.getElementById('merma-producto').value,
                    cantidad: document.getElementById('merma-cantidad').value.trim(),
                    motivo: document.getElementById('merma-motivo').value.trim(),
                    justificacion: document.getElementById('merma-justificacion').value.trim()
                }
            }).then(function (respuesta) {
                CIG.botonCargando(boton, false);
                CIG.modal.cerrar('modal-merma');
                CIG.toast(respuesta.mensaje || 'Merma registrada.', 'exito');
                cargarExistencias();
                crudMovimientos.refrescar();
            }).catch(function () { CIG.botonCargando(boton, false); });
        });

        /* Catálogos de apoyo. */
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

        Promise.all([
            cargarProductos(1),
            CIG.fetch(CIG.url('/api/inventario/almacenes'), { silencioso: true })
        ]).then(function (resultados) {
            almacenes = resultados[1].data || [];
            cargarExistencias();
            crudAlmacenes.refrescar();
        }).catch(function () {
            cargarExistencias();
        });
    });
})();
</script>
