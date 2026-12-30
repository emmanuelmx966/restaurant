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
 * Catálogo: productos, categorías, variantes/grupos de modificadores y recetas.
 * APIs: /api/catalogo/* (módulo Catálogo). Escritura: ADMIN y GERENTE.
 */

/** @var array $usuario */
/** @var bool $puedeEscribir */
$puedeEscribir = $puedeEscribir ?? false;
?>
<div class="cabecera-pagina">
    <div>
        <h1>Catálogo</h1>
        <p class="texto-suave">Productos, categorías, variantes, modificadores y recetas</p>
    </div>
</div>

<?php if (!$puedeEscribir): ?>
    <div class="alerta alerta-aviso" role="status">Vista de solo lectura: su rol no tiene permiso de escritura en el catálogo.</div>
<?php endif; ?>

<div class="crud-tabs" role="tablist" aria-label="Secciones del catálogo">
    <button type="button" class="btn btn-secundario btn-sm" data-tab="productos" aria-pressed="true">Productos</button>
    <button type="button" class="btn btn-secundario btn-sm" data-tab="categorias" aria-pressed="false">Categorías</button>
    <button type="button" class="btn btn-secundario btn-sm" data-tab="detalle" aria-pressed="false">Variantes, grupos y receta</button>
</div>

<section id="tab-productos" class="tarjeta" aria-label="Productos">
    <div class="tarjeta-cuerpo" id="crud-productos"></div>
</section>

<section id="tab-categorias" class="tarjeta oculto" aria-label="Categorías">
    <div class="tarjeta-cuerpo" id="crud-categorias"></div>
</section>

<section id="tab-detalle" class="tarjeta oculto" aria-label="Variantes, grupos y receta">
    <div class="tarjeta-cuerpo">
        <div class="campo">
            <label class="campo-etiqueta" for="selector-producto">Producto a gestionar</label>
            <select id="selector-producto" class="control"></select>
            <p class="ayuda">Seleccione un producto para administrar sus variantes, grupos de modificadores y receta.</p>
        </div>
        <h2 class="tarjeta-titulo">Variantes</h2>
        <div id="crud-variantes"></div>
        <h2 class="tarjeta-titulo">Grupos de modificadores</h2>
        <div id="crud-grupos"></div>
        <h2 class="tarjeta-titulo">Receta</h2>
        <form id="form-receta" novalidate>
            <div class="grid-2">
                <div class="campo">
                    <label class="campo-etiqueta" for="receta-nombre">Nombre de la receta</label>
                    <input type="text" id="receta-nombre" name="nombre" class="control" required>
                </div>
                <div class="campo">
                    <label class="campo-etiqueta" for="receta-porciones">Rendimiento (porciones)</label>
                    <input type="number" id="receta-porciones" name="rendimiento_porciones" class="control" min="1" step="1" required>
                </div>
            </div>
            <p class="campo-etiqueta">Ingredientes (por porción)</p>
            <div id="receta-ingredientes"></div>
            <div class="acciones-formulario">
                <button type="button" class="btn btn-secundario btn-sm" id="btn-agregar-ingrediente">Agregar ingrediente</button>
                <button type="submit" class="btn btn-primario btn-sm" id="btn-guardar-receta">Guardar receta</button>
            </div>
        </form>
    </div>
</section>

<?php
$id = 'modal-modificadores';
$titulo = 'Modificadores del grupo';
$cuerpoHtml = '<div id="lista-modificadores"></div>'
    . '<form id="form-modificador" novalidate><div class="grid-2">'
    . '<div class="campo"><label class="campo-etiqueta" for="mod-nombre">Nombre</label>'
    . '<input type="text" id="mod-nombre" name="nombre" class="control" required></div>'
    . '<div class="campo"><label class="campo-etiqueta" for="mod-precio">Precio adicional</label>'
    . '<input type="text" id="mod-precio" name="precio_adicional" class="control" required placeholder="0.00"></div>'
    . '</div></form>';
$accionesHtml = '<button type="button" class="btn btn-secundario" data-cerrar-modal>Cerrar</button>'
    . ($puedeEscribir ? '<button type="button" class="btn btn-primario" id="btn-guardar-modificador">Agregar</button>' : '');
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
        var categorias = [];
        var productos = [];
        var productoId = '';

        function opcionesCategorias() {
            return categorias.map(function (c) {
                return { valor: c.id, etiqueta: c.nombre };
            });
        }
        function opcionesProductos() {
            return productos.map(function (p) {
                return { valor: p.id, etiqueta: p.nombre };
            });
        }

        /* Pestañas. */
        var botones = document.querySelectorAll('.crud-tabs [data-tab]');
        for (var i = 0; i < botones.length; i++) {
            botones[i].addEventListener('click', function () {
                for (var j = 0; j < botones.length; j++) {
                    botones[j].setAttribute('aria-pressed', botones[j] === this ? 'true' : 'false');
                }
                var mapa = { productos: 'tab-productos', categorias: 'tab-categorias', detalle: 'tab-detalle' };
                for (var clave in mapa) {
                    if (Object.prototype.hasOwnProperty.call(mapa, clave)) {
                        document.getElementById(mapa[clave]).classList.toggle('oculto', clave !== this.dataset.tab);
                    }
                }
            });
        }

        /* Productos. */
        var crudProductos = CIG.crud(document.getElementById('crud-productos'), {
            endpoint: '/api/catalogo/productos',
            crear: puedeEscribir ? '/api/catalogo/productos' : null,
            actualizar: puedeEscribir ? '/api/catalogo/productos/{id}' : null,
            eliminar: puedeEscribir ? '/api/catalogo/productos/{id}' : null,
            etiquetaRegistro: 'producto',
            nombreRegistro: function (fila) { return fila.nombre; },
            textoNuevo: 'Nuevo producto',
            filtros: [
                { nombre: 'buscar', etiqueta: 'Buscar', tipo: 'texto', placeholder: 'Nombre del producto' },
                { nombre: 'categoria_id', etiqueta: 'Categoría', tipo: 'select', placeholder: 'Todas', opciones: opcionesCategorias },
                { nombre: 'incluir_inactivos', etiqueta: 'Incluir inactivos', tipo: 'select', placeholder: 'No', opciones: [{ valor: '1', etiqueta: 'Sí' }] }
            ],
            columnas: [
                { clave: 'nombre', etiqueta: 'Nombre' },
                { clave: 'categoria_nombre', etiqueta: 'Categoría' },
                { clave: 'precio_base_mxn', etiqueta: 'Precio', formato: 'moneda', alinear: 'derecha' },
                { clave: 'costo', etiqueta: 'Costo', formato: 'moneda', alinear: 'derecha' },
                { clave: 'stock_general', etiqueta: 'Stock', alinear: 'derecha' },
                { clave: 'stock_minimo', etiqueta: 'Mínimo', alinear: 'derecha' },
                { clave: 'tiempo_preparacion_seg', etiqueta: 'Preparación (s)', alinear: 'derecha' },
                { clave: 'tiene_variantes', etiqueta: 'Variantes', formato: 'booleano' }
            ],
            formulario: [
                { nombre: 'nombre', etiqueta: 'Nombre', tipo: 'texto', obligatorio: true },
                { nombre: 'categoria_id', etiqueta: 'Categoría', tipo: 'select', obligatorio: true, placeholder: 'Seleccione', opciones: opcionesCategorias },
                { nombre: 'precio_base', etiqueta: 'Precio base', tipo: 'moneda', obligatorio: true, ayuda: 'Monto decimal, por ejemplo 95.00' },
                { nombre: 'costo', etiqueta: 'Costo', tipo: 'moneda', obligatorio: true },
                { nombre: 'stock_general', etiqueta: 'Stock general', tipo: 'numero', min: 0 },
                { nombre: 'stock_minimo', etiqueta: 'Stock mínimo', tipo: 'numero', min: 0 },
                { nombre: 'tiempo_preparacion_seg', etiqueta: 'Tiempo de preparación (segundos)', tipo: 'numero', min: 0 },
                { nombre: 'tiene_variantes', etiqueta: 'El producto tiene variantes', tipo: 'checkbox' },
                { nombre: 'descripcion', etiqueta: 'Descripción', tipo: 'textarea' }
            ]
        });

        /* Categorías. */
        var crudCategorias = CIG.crud(document.getElementById('crud-categorias'), {
            endpoint: '/api/catalogo/categorias',
            crear: puedeEscribir ? '/api/catalogo/categorias' : null,
            actualizar: puedeEscribir ? '/api/catalogo/categorias/{id}' : null,
            eliminar: puedeEscribir ? '/api/catalogo/categorias/{id}' : null,
            etiquetaRegistro: 'categoría',
            nombreRegistro: function (fila) { return fila.nombre; },
            textoNuevo: 'Nueva categoría',
            filtros: [
                { nombre: 'incluir_inactivas', etiqueta: 'Incluir inactivas', tipo: 'select', placeholder: 'No', opciones: [{ valor: '1', etiqueta: 'Sí' }] }
            ],
            columnas: [
                { clave: 'nombre', etiqueta: 'Nombre' },
                { clave: 'activo', etiqueta: 'Activa', formato: 'insignia', variantes: { '1': 'exito', 'true': 'exito', '0': 'neutral', 'false': 'neutral', '': 'neutral' } }
            ],
            formulario: [
                { nombre: 'nombre', etiqueta: 'Nombre', tipo: 'texto', obligatorio: true }
            ]
        });

        /* Variantes, grupos y receta por producto. */
        var crudVariantes = null;
        var crudGrupos = null;

        function montarDetalle() {
            var contV = document.getElementById('crud-variantes');
            var contG = document.getElementById('crud-grupos');
            contV.innerHTML = '';
            contG.innerHTML = '';
            if (!productoId) {
                contV.innerHTML = '<p class="texto-suave">Seleccione un producto arriba.</p>';
                contG.innerHTML = '<p class="texto-suave">Seleccione un producto arriba.</p>';
                return;
            }
            crudVariantes = CIG.crud(contV, {
                endpoint: '/api/catalogo/productos/' + encodeURIComponent(productoId) + '/variantes',
                crear: puedeEscribir ? '/api/catalogo/productos/' + encodeURIComponent(productoId) + '/variantes' : null,
                actualizar: puedeEscribir ? '/api/catalogo/variantes/{id}' : null,
                eliminar: puedeEscribir ? '/api/catalogo/variantes/{id}' : null,
                etiquetaRegistro: 'variante',
                nombreRegistro: function (fila) { return fila.nombre; },
                textoNuevo: 'Nueva variante',
                columnas: [
                    { clave: 'nombre', etiqueta: 'Nombre' },
                    { clave: 'ajuste_precio', etiqueta: 'Ajuste de precio', formato: 'moneda', alinear: 'derecha' },
                    { clave: 'stock_especifico', etiqueta: 'Stock específico', alinear: 'derecha' }
                ],
                formulario: [
                    { nombre: 'nombre', etiqueta: 'Nombre', tipo: 'texto', obligatorio: true },
                    { nombre: 'ajuste_precio', etiqueta: 'Ajuste de precio', tipo: 'moneda', obligatorio: true, ayuda: 'Puede ser negativo o positivo, por ejemplo 25.00' },
                    { nombre: 'stock_especifico', etiqueta: 'Stock específico', tipo: 'numero', min: 0 }
                ]
            });
            crudGrupos = CIG.crud(contG, {
                endpoint: '/api/catalogo/grupos?producto_id=' + encodeURIComponent(productoId),
                crear: puedeEscribir ? '/api/catalogo/grupos' : null,
                actualizar: puedeEscribir ? '/api/catalogo/grupos/{id}' : null,
                eliminar: puedeEscribir ? '/api/catalogo/grupos/{id}' : null,
                etiquetaRegistro: 'grupo',
                nombreRegistro: function (fila) { return fila.nombre; },
                textoNuevo: 'Nuevo grupo',
                columnas: [
                    { clave: 'nombre', etiqueta: 'Grupo' },
                    { clave: 'es_obligatorio', etiqueta: 'Obligatorio', formato: 'booleano' },
                    { clave: 'max_seleccion', etiqueta: 'Máx. selección', alinear: 'derecha' }
                ],
                acciones: puedeEscribir ? [{
                    etiqueta: 'Modificadores',
                    clase: 'btn btn-secundario btn-sm',
                    alClick: function (grupo) {
                        abrirModificadores(grupo);
                    }
                }] : [],
                formulario: [
                    { nombre: 'producto_id', etiqueta: 'Producto', tipo: 'select', obligatorio: true, soloCrear: true, opciones: [{ valor: productoId, etiqueta: nombreProductoActual() }] },
                    { nombre: 'nombre', etiqueta: 'Nombre del grupo', tipo: 'texto', obligatorio: true },
                    { nombre: 'es_obligatorio', etiqueta: 'Es obligatorio', tipo: 'checkbox' },
                    { nombre: 'max_seleccion', etiqueta: 'Máximo de selección', tipo: 'numero', min: 1 }
                ]
            });
            cargarReceta();
        }

        function nombreProductoActual() {
            for (var i = 0; i < productos.length; i++) {
                if (productos[i].id === productoId) {
                    return productos[i].nombre;
                }
            }
            return productoId;
        }

        /* Receta. */
        var contIngredientes = document.getElementById('receta-ingredientes');

        /* Modificadores de un grupo (modal). */
        var grupoActual = null;

        function abrirModificadores(grupo) {
            grupoActual = grupo;
            CIG.modal.abrir('modal-modificadores');
            var lista = document.getElementById('lista-modificadores');
            lista.innerHTML = '<p class="texto-suave">Cargando...</p>';
            CIG.fetch(CIG.url('/api/catalogo/grupos/' + encodeURIComponent(grupo.id) + '/modificadores'), { silencioso: true })
                .then(function (respuesta) {
                    CIG.tablaDatos(lista, [
                        { clave: 'nombre', etiqueta: 'Nombre' },
                        { clave: 'precio_adicional', etiqueta: 'Precio adicional', formato: 'moneda', alinear: 'derecha' }
                    ], respuesta.data || []);
                    if (puedeEscribir) {
                        var tabla = lista.querySelector('table');
                        if (tabla) {
                            var th = document.createElement('th');
                            th.textContent = 'Acciones';
                            tabla.querySelector('tr').appendChild(th);
                            var filas = tabla.querySelectorAll('tbody tr');
                            for (var i = 0; i < filas.length; i++) {
                                (function (fila, indice) {
                                    var td = document.createElement('td');
                                    td.className = 'tabla-acciones alineacion-derecha';
                                    var btn = document.createElement('button');
                                    btn.type = 'button';
                                    btn.className = 'btn btn-peligro btn-sm';
                                    btn.textContent = 'Eliminar';
                                    btn.addEventListener('click', function () {
                                        var modificador = (respuesta.data || [])[indice];
                                        CIG.confirmar('¿Eliminar el modificador "' + modificador.nombre + '"?').then(function (ok) {
                                            if (!ok) {
                                                return;
                                            }
                                            CIG.fetch(CIG.url('/api/catalogo/modificadores/' + encodeURIComponent(modificador.id)), { metodo: 'DELETE' })
                                                .then(function () {
                                                    CIG.toast('Modificador eliminado.', 'exito');
                                                    abrirModificadores(grupo);
                                                });
                                        });
                                    });
                                    td.appendChild(btn);
                                    fila.appendChild(td);
                                })(filas[i], i);
                            }
                        }
                    }
                }).catch(function (error) {
                    lista.innerHTML = '';
                    var p = document.createElement('p');
                    p.className = 'texto-suave';
                    p.textContent = (error && error.error) ? error.error : 'No fue posible cargar los modificadores.';
                    lista.appendChild(p);
                });
        }

        document.getElementById('form-modificador').addEventListener('submit', function (evento) {
            evento.preventDefault();
            if (!grupoActual || !puedeEscribir) {
                return;
            }
            var nombre = document.getElementById('mod-nombre').value.trim();
            var precio = document.getElementById('mod-precio').value.trim();
            if (nombre === '' || precio === '') {
                CIG.toast('Nombre y precio son obligatorios.', 'error');
                return;
            }
            var boton = document.getElementById('btn-guardar-modificador');
            CIG.botonCargando(boton, true, 'Guardando...');
            CIG.fetch(CIG.url('/api/catalogo/grupos/' + encodeURIComponent(grupoActual.id) + '/modificadores'), {
                metodo: 'POST', body: { nombre: nombre, precio_adicional: precio }
            }).then(function (respuesta) {
                CIG.botonCargando(boton, false);
                CIG.toast(respuesta.mensaje || 'Modificador creado.', 'exito');
                document.getElementById('mod-nombre').value = '';
                document.getElementById('mod-precio').value = '';
                abrirModificadores(grupoActual);
            }).catch(function () {
                CIG.botonCargando(boton, false);
            });
        });
        document.getElementById('btn-guardar-modificador').addEventListener('click', function () {
            document.getElementById('form-modificador').dispatchEvent(new Event('submit', { cancelable: true }));
        });


        function filaIngrediente(productoIdIng, cantidad) {
            var fila = document.createElement('div');
            fila.className = 'grid-2 crud-filtros';
            var sel = document.createElement('select');
            sel.className = 'control';
            sel.setAttribute('aria-label', 'Ingrediente');
            for (var i = 0; i < productos.length; i++) {
                var op = document.createElement('option');
                op.value = productos[i].id;
                op.textContent = productos[i].nombre;
                sel.appendChild(op);
            }
            sel.value = productoIdIng || (productos.length > 0 ? productos[0].id : '');
            var cantidadInput = document.createElement('input');
            cantidadInput.type = 'text';
            cantidadInput.className = 'control';
            cantidadInput.setAttribute('aria-label', 'Cantidad por porción');
            cantidadInput.placeholder = 'Cantidad por porción (hasta 3 decimales)';
            cantidadInput.value = cantidad || '';
            var borrar = document.createElement('button');
            borrar.type = 'button';
            borrar.className = 'btn btn-peligro btn-sm';
            borrar.textContent = 'Quitar';
            borrar.addEventListener('click', function () {
                fila.remove();
            });
            fila.appendChild(sel);
            var envoltura = document.createElement('div');
            envoltura.className = 'crud-filtros';
            envoltura.appendChild(cantidadInput);
            envoltura.appendChild(borrar);
            fila.appendChild(envoltura);
            contIngredientes.appendChild(fila);
            fila.dataset.producto = '';
            fila.querySelector('select').addEventListener('change', function () {
                fila.dataset.producto = this.value;
            });
            fila.dataset.producto = sel.value;
        }

        document.getElementById('btn-agregar-ingrediente').addEventListener('click', function () {
            filaIngrediente('', '');
        });

        function cargarReceta() {
            contIngredientes.innerHTML = '';
            if (!puedeEscribir) {
                document.getElementById('form-receta').classList.add('oculto');
            }
            CIG.fetch(CIG.url('/api/catalogo/productos/' + encodeURIComponent(productoId) + '/receta'), { silencioso: true }).then(function (respuesta) {
                var receta = respuesta.data || {};
                document.getElementById('receta-nombre').value = receta.nombre || '';
                document.getElementById('receta-porciones').value = receta.rendimiento_porciones || 1;
                var ingredientes = receta.ingredientes || [];
                for (var i = 0; i < ingredientes.length; i++) {
                    filaIngrediente(ingredientes[i].producto_id, ingredientes[i].cantidad_porcion);
                }
                if (ingredientes.length === 0) {
                    filaIngrediente('', '');
                }
            }).catch(function () {
                document.getElementById('receta-nombre').value = '';
                document.getElementById('receta-porciones').value = 1;
                filaIngrediente('', '');
            });
        }

        document.getElementById('form-receta').addEventListener('submit', function (evento) {
            evento.preventDefault();
            var ingredientes = [];
            var filas = contIngredientes.querySelectorAll('.grid-2');
            for (var i = 0; i < filas.length; i++) {
                var select = filas[i].querySelector('select');
                var cantidad = filas[i].querySelector('input');
                if (select && select.value && cantidad && cantidad.value.trim() !== '') {
                    ingredientes.push({ producto_id: select.value, cantidad_porcion: cantidad.value.trim() });
                }
            }
            var cuerpo = {
                nombre: document.getElementById('receta-nombre').value.trim(),
                rendimiento_porciones: parseInt(document.getElementById('receta-porciones').value, 10) || 1,
                ingredientes: ingredientes
            };
            var boton = document.getElementById('btn-guardar-receta');
            CIG.botonCargando(boton, true, 'Guardando...');
            CIG.fetch(CIG.url('/api/catalogo/productos/' + encodeURIComponent(productoId) + '/receta'), {
                metodo: 'PUT', body: cuerpo
            }).then(function (respuesta) {
                CIG.toast(respuesta.mensaje || 'Receta guardada.', 'exito');
            }).catch(function () {
                /* El toast de error lo muestra CIG.fetch. */
            }).then(function () {
                CIG.botonCargando(boton, false);
            });
        });

        /* Carga inicial de catálogos para los selects. */
        Promise.all([
            CIG.fetch(CIG.url('/api/catalogo/categorias'), { silencioso: true }),
            CIG.fetch(CIG.url('/api/catalogo/productos?incluir_inactivos=1&pagina=1'), { silencioso: true })
        ]).then(function (resultados) {
            categorias = resultados[0].data || [];
            var primera = resultados[1];
            productos = primera.data || [];
            var pagina = 2;
            var total = parseInt(primera.total, 10) || productos.length;
            var cargas = [];
            while (productos.length < total && pagina <= 50) {
                cargas.push(CIG.fetch(CIG.url('/api/catalogo/productos?incluir_inactivos=1&pagina=' + pagina), { silencioso: true })
                    .then(function (r) {
                        productos = productos.concat(r.data || []);
                    }));
                pagina += 1;
            }
            return Promise.all(cargas);
        }).then(function () {
            var selector = document.getElementById('selector-producto');
            selector.innerHTML = '';
            for (var i = 0; i < productos.length; i++) {
                var op = document.createElement('option');
                op.value = productos[i].id;
                op.textContent = productos[i].nombre;
                selector.appendChild(op);
            }
            productoId = productos.length > 0 ? productos[0].id : '';
            selector.addEventListener('change', function () {
                productoId = this.value;
                montarDetalle();
            });
            montarDetalle();
            crudProductos.refrescar();
            crudCategorias.refrescar();
        }).catch(function () {
            CIG.toast('No fue posible cargar categorías y productos.', 'error');
        });
    });
})();
</script>
