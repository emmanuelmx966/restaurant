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
 * Promociones con reglas (viajan dentro del POST/PUT de la promoción) y vista previa.
 * APIs: /api/promociones (módulo Promociones), /api/catalogo/* para los selects.
 * Escritura: ADMIN y GERENTE. CAJERO e INVITADO_AUDITORIA solo lectura.
 */

/** @var bool $puedeEscribir */
$puedeEscribir = $puedeEscribir ?? false;
?>
<div class="cabecera-pagina">
    <div>
        <h1>Promociones</h1>
        <p class="texto-suave">Descuentos, reglas de aplicación y vista previa</p>
    </div>
</div>

<?php if (!$puedeEscribir): ?>
    <div class="alerta alerta-aviso" role="status">Vista de solo lectura: su rol no tiene permiso de escritura en promociones.</div>
<?php endif; ?>

<section class="tarjeta" aria-label="Promociones">
    <div class="tarjeta-cuerpo" id="crud-promociones"></div>
</section>

<?php
$id = 'modal-reglas';
$titulo = 'Reglas de la promoción';
$cuerpoHtml = '<div id="contenido-reglas"></div>';
$accionesHtml = '<button type="button" class="btn btn-secundario" data-cerrar-modal>Cerrar</button>';
include dirname(__DIR__) . '/components/modal.php';

$id = 'modal-vista-previa';
$titulo = 'Vista previa de descuento';
$cuerpoHtml = '<form id="form-vista-previa" novalidate>
    <div id="items-vista-previa"></div>
    <button type="button" class="btn btn-secundario btn-sm" id="btn-agregar-item-vp">Agregar item</button>
</form>
<div id="resultado-vista-previa"></div>';
$accionesHtml = '<button type="button" class="btn btn-secundario" data-cerrar-modal>Cerrar</button>'
    . '<button type="button" class="btn btn-primario" id="btn-calcular-vp">Calcular</button>';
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
        var categorias = [];
        var promocionReglas = null;
        var promocionVistaPrevia = null;

        var DIAS = { 1: 'Lunes', 2: 'Martes', 3: 'Miércoles', 4: 'Jueves', 5: 'Viernes', 6: 'Sábado', 7: 'Domingo' };

        function opcionesProductos() {
            return productos.map(function (p) { return { valor: p.id, etiqueta: p.nombre }; });
        }
        function opcionesCategorias() {
            return categorias.map(function (c) { return { valor: c.id, etiqueta: c.nombre }; });
        }

        var crud = CIG.crud(document.getElementById('crud-promociones'), {
            endpoint: '/api/promociones',
            crear: puedeEscribir ? '/api/promociones' : null,
            actualizar: puedeEscribir ? '/api/promociones/{id}' : null,
            eliminar: puedeEscribir ? '/api/promociones/{id}' : null,
            etiquetaRegistro: 'promoción',
            nombreRegistro: function (fila) { return fila.nombre; },
            textoNuevo: 'Nueva promoción',
            columnas: [
                { clave: 'nombre', etiqueta: 'Nombre' },
                { clave: 'tipo', etiqueta: 'Tipo', formato: 'insignia', variantes: { PORCENTAJE: 'info', MONTO_FIJO: 'advertencia', NXD: 'exito' } },
                { clave: 'valor', etiqueta: 'Valor', alinear: 'derecha' },
                { clave: 'fecha_inicio', etiqueta: 'Inicio', formato: 'fecha' },
                { clave: 'fecha_fin', etiqueta: 'Fin', formato: 'fecha' },
                { clave: 'estado', etiqueta: 'Estado', formato: 'insignia', variantes: { ACTIVA: 'exito', INACTIVA: 'neutral', VENCIDA: 'error' } },
                { clave: 'etiqueta', etiqueta: 'Etiqueta' }
            ],
            acciones: [
                { etiqueta: 'Reglas', clase: 'btn btn-secundario btn-sm', alClick: function (fila) { abrirReglas(fila); } },
                { etiqueta: 'Vista previa', clase: 'btn btn-secundario btn-sm', alClick: function (fila) { abrirVistaPrevia(fila); } }
            ],
            formulario: [
                { nombre: 'nombre', etiqueta: 'Nombre', tipo: 'texto', obligatorio: true },
                { nombre: 'tipo', etiqueta: 'Tipo', tipo: 'select', obligatorio: true, placeholder: 'Seleccione', opciones: [
                    { valor: 'PORCENTAJE', etiqueta: 'PORCENTAJE' },
                    { valor: 'MONTO_FIJO', etiqueta: 'MONTO_FIJO' },
                    { valor: 'NXD', etiqueta: 'NXD' }
                ] },
                { nombre: 'valor', etiqueta: 'Valor', tipo: 'moneda', obligatorio: true, ayuda: 'PORCENTAJE: 1 a 100. NXD: N (paga N-1). MONTO_FIJO: monto.' },
                { nombre: 'fecha_inicio', etiqueta: 'Fecha inicio (YYYY-MM-DD)', tipo: 'fecha', obligatorio: true },
                { nombre: 'fecha_fin', etiqueta: 'Fecha fin (YYYY-MM-DD)', tipo: 'fecha', obligatorio: true },
                { nombre: 'descripcion', etiqueta: 'Descripción', tipo: 'textarea' }
            ]
        });

        /* Reglas: se editan enviando el arreglo completo en PUT. */
        function abrirReglas(fila) {
            promocionReglas = fila;
            var destino = document.getElementById('contenido-reglas');
            destino.innerHTML = '<p class="texto-suave">Cargando...</p>';
            document.querySelector('#modal-reglas .modal-titulo').textContent = 'Reglas: ' + fila.nombre;
            CIG.modal.abrir('modal-reglas');
            CIG.fetch(CIG.url('/api/promociones/' + encodeURIComponent(fila.id)), { silencioso: true }).then(function (respuesta) {
                var reglas = (respuesta.data || {}).reglas || [];
                pintarReglas(destino, reglas);
            }).catch(function () {
                destino.innerHTML = '<p class="texto-suave">No fue posible cargar las reglas.</p>';
            });
        }

        function pintarReglas(destino, reglas) {
            destino.innerHTML = '';
            var p = document.createElement('p');
            p.className = 'texto-suave texto-chico';
            p.textContent = 'Todas las reglas se evalúan en conjunto (AND). Los cambios se guardan enviando el arreglo completo.';
            destino.appendChild(p);
            var tabla = document.createElement('div');
            destino.appendChild(tabla);
            var filas = reglas.filter(function (regla) { return regla.activo !== false && regla.activo !== 0; }).map(function (regla) {
                return {
                    tipo: regla.tipo,
                    valor: regla.tipo === 'DIA_SEMANA' ? (DIAS[regla.valor] || regla.valor) : regla.valor,
                    valor_id: regla.tipo === 'PRODUCTO' ? nombreProducto(regla.valor_id) : (regla.tipo === 'CATEGORIA' ? nombreCategoria(regla.valor_id) : (regla.valor_id || '--'))
                };
            });
            CIG.tablaDatos(tabla, [
                { clave: 'tipo', etiqueta: 'Tipo', formato: 'insignia', variantes: { PRODUCTO: 'info', CATEGORIA: 'advertencia', DIA_SEMANA: 'exito', HORARIO: 'neutral' } },
                { clave: 'valor_id', etiqueta: 'Producto / categoría' },
                { clave: 'valor', etiqueta: 'Valor / día / horario' }
            ], filas);
            if (!puedeEscribir) {
                return;
            }
            var titulo = document.createElement('p');
            titulo.className = 'campo-etiqueta';
            titulo.textContent = 'Agregar regla';
            destino.appendChild(titulo);
            var form = document.createElement('form');
            form.id = 'form-nueva-regla';
            form.noValidate = true;
            var rejilla = document.createElement('div');
            rejilla.className = 'grid-2';
            form.innerHTML = ''
                + '<div class="campo"><label class="campo-etiqueta" for="regla-tipo">Tipo</label>'
                + '<select id="regla-tipo" class="control"><option value="PRODUCTO">PRODUCTO</option><option value="CATEGORIA">CATEGORIA</option>'
                + '<option value="DIA_SEMANA">DIA_SEMANA</option><option value="HORARIO">HORARIO</option></select></div>'
                + '<div class="campo" id="envoltura-regla-valor-id"><label class="campo-etiqueta" for="regla-valor-id">Producto / categoría</label>'
                + '<select id="regla-valor-id" class="control"></select></div>'
                + '<div class="campo oculto" id="envoltura-regla-valor"><label class="campo-etiqueta" for="regla-valor">Día u horario</label>'
                + '<select id="regla-valor-dia" class="control"><option value="1">Lunes</option><option value="2">Martes</option><option value="3">Miércoles</option>'
                + '<option value="4">Jueves</option><option value="5">Viernes</option><option value="6">Sábado</option><option value="7">Domingo</option></select>'
                + '<input type="text" id="regla-valor-texto" class="control oculto" placeholder="HH:MM-HH:MM"></div></div>';
            destino.appendChild(form);
            var boton = document.createElement('button');
            boton.type = 'button';
            boton.className = 'btn btn-primario btn-sm';
            boton.textContent = 'Guardar reglas';
            destino.appendChild(boton);

            function sincronizarCampos() {
                var tipo = document.getElementById('regla-tipo').value;
                var envolturaId = document.getElementById('envoltura-regla-valor-id');
                var envolturaValor = document.getElementById('envoltura-regla-valor');
                envolturaId.classList.toggle('oculto', tipo === 'DIA_SEMANA' || tipo === 'HORARIO');
                envolturaValor.classList.toggle('oculto', tipo === 'PRODUCTO' || tipo === 'CATEGORIA');
                var selector = document.getElementById('regla-valor-id');
                selector.innerHTML = '';
                (tipo === 'CATEGORIA' ? opcionesCategorias() : opcionesProductos()).forEach(function (op) {
                    var option = document.createElement('option');
                    option.value = op.valor;
                    option.textContent = op.etiqueta;
                    selector.appendChild(option);
                });
                document.getElementById('regla-valor-dia').classList.toggle('oculto', tipo !== 'DIA_SEMANA');
                document.getElementById('regla-valor-texto').classList.toggle('oculto', tipo !== 'HORARIO');
            }
            document.getElementById('regla-tipo').addEventListener('change', sincronizarCampos);
            sincronizarCampos();

            boton.addEventListener('click', function () {
                var tipo = document.getElementById('regla-tipo').value;
                var nueva = { tipo: tipo, valor: '', valor_id: null };
                if (tipo === 'PRODUCTO' || tipo === 'CATEGORIA') {
                    nueva.valor_id = document.getElementById('regla-valor-id').value;
                    nueva.valor = String(nueva.valor_id);
                } else if (tipo === 'DIA_SEMANA') {
                    nueva.valor = document.getElementById('regla-valor-dia').value;
                } else {
                    nueva.valor = document.getElementById('regla-valor-texto').value.trim();
                }
                if (nueva.valor === '') {
                    CIG.toast('Complete el valor de la regla.', 'error');
                    return;
                }
                var cuerpo = { reglas: reglas.filter(function (r) { return r.activo !== false && r.activo !== 0; }).concat([nueva]) };
                CIG.botonCargando(boton, true, 'Guardando...');
                CIG.fetch(CIG.url('/api/promociones/' + encodeURIComponent(promocionReglas.id)), {
                    metodo: 'PUT', body: cuerpo
                }).then(function () {
                    CIG.botonCargando(boton, false);
                    CIG.toast('Reglas guardadas.', 'exito');
                    crud.refrescar();
                    abrirReglas(promocionReglas);
                }).catch(function () { CIG.botonCargando(boton, false); });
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
        function nombreCategoria(id) {
            for (var i = 0; i < categorias.length; i++) {
                if (categorias[i].id === id) {
                    return categorias[i].nombre;
                }
            }
            return String(id || '--');
        }

        /* Vista previa. */
        function abrirVistaPrevia(fila) {
            promocionVistaPrevia = fila;
            var cont = document.getElementById('items-vista-previa');
            cont.innerHTML = '';
            agregarItemVp();
            document.getElementById('resultado-vista-previa').innerHTML = '';
            CIG.modal.abrir('modal-vista-previa');
        }

        function agregarItemVp() {
            var fila = document.createElement('div');
            fila.className = 'crud-filtros';
            var producto = document.createElement('select');
            producto.className = 'control';
            producto.setAttribute('aria-label', 'Producto');
            opcionesProductos().forEach(function (op) {
                var option = document.createElement('option');
                option.value = op.valor;
                option.textContent = op.etiqueta;
                producto.appendChild(option);
            });
            var cantidad = document.createElement('input');
            cantidad.type = 'number';
            cantidad.min = '1';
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
            document.getElementById('items-vista-previa').appendChild(fila);
        }

        document.getElementById('btn-agregar-item-vp').addEventListener('click', agregarItemVp);

        document.getElementById('btn-calcular-vp').addEventListener('click', function () {
            var items = [];
            var filas = document.querySelectorAll('#items-vista-previa .crud-filtros');
            for (var i = 0; i < filas.length; i++) {
                var producto = filas[i].querySelectorAll('select')[0];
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
            var boton = this;
            CIG.botonCargando(boton, true, 'Calculando...');
            CIG.fetch(CIG.url('/api/promociones/vista-previa'), {
                metodo: 'POST', body: { promocion_id: promocionVistaPrevia.id, items: items }
            }).then(function (respuesta) {
                CIG.botonCargando(boton, false);
                var datos = respuesta.data || {};
                var destino = document.getElementById('resultado-vista-previa');
                destino.innerHTML = '';
                var p = document.createElement('p');
                if (datos.aplica) {
                    p.className = 'alerta alerta-exito';
                    p.textContent = 'Aplica: ' + (datos.etiqueta || '') + ' — descuento ' + CIG.formatoMoneda(datos.monto);
                } else {
                    p.className = 'alerta alerta-aviso';
                    p.textContent = 'La promoción no aplica a los items indicados.';
                }
                destino.appendChild(p);
            }).catch(function () { CIG.botonCargando(boton, false); });
        });

        /* Catálogos. */
        Promise.all([
            CIG.fetch(CIG.url('/api/catalogo/productos?pagina=1'), { silencioso: true }),
            CIG.fetch(CIG.url('/api/catalogo/categorias'), { silencioso: true })
        ]).then(function (resultados) {
            productos = resultados[0].data || [];
            categorias = resultados[1].data || [];
            var total = parseInt(resultados[0].total, 10) || productos.length;
            var pagina = 2;
            var cargas = [];
            while (productos.length < total && pagina <= 50) {
                (function (numero) {
                    cargas.push(CIG.fetch(CIG.url('/api/catalogo/productos?pagina=' + numero), { silencioso: true }).then(function (r) {
                        productos = productos.concat(r.data || []);
                    }));
                })(pagina);
                pagina += 1;
            }
            return Promise.all(cargas);
        }).then(function () {
            crud.refrescar();
        }).catch(function () {
            CIG.toast('No fue posible cargar productos y categorías.', 'error');
        });
    });
})();
</script>
