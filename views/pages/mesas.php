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
 * Mapa de mesas por zona con acciones por mesa + zonas CRUD.
 * APIs: /api/mesas/* (módulo Mesas). Escritura: ADMIN, GERENTE y CAJERO.
 * COCINA e INVITADO_AUDITORIA solo ven el mapa.
 */

/** @var bool $puedeEscribir */
$puedeEscribir = $puedeEscribir ?? false;
?>
<div class="cabecera-pagina">
    <div>
        <h1>Mesas</h1>
        <p class="texto-suave">Mapa por zonas, estados y comensales</p>
    </div>
    <button type="button" id="btn-refrescar-mesas" class="btn btn-secundario">
        <?= cig_icono('refrescar', 'icono-chica') ?><span class="btn-texto">Actualizar</span>
    </button>
</div>

<?php if (!$puedeEscribir): ?>
    <div class="alerta alerta-aviso" role="status">Vista de solo lectura: su rol no tiene permiso de escritura en mesas.</div>
<?php endif; ?>

<section aria-label="Mapa de mesas" id="mapa-mesas"></section>

<section class="tarjeta" aria-label="Administración de mesas y zonas">
    <div class="tarjeta-encabezado"><h2 class="tarjeta-titulo">Administración</h2></div>
    <div class="tarjeta-cuerpo">
        <h3>Mesas</h3>
        <div id="crud-mesas"></div>
        <h3>Zonas</h3>
        <div id="crud-zonas"></div>
    </div>
</section>

<?php
$id = 'modal-mesa';
$titulo = 'Mesa';
$cuerpoHtml = '<div id="detalle-mesa"></div>
<form id="form-mesa-estado" novalidate>
    <div class="grid-2">
        <div class="campo">
            <label class="campo-etiqueta" for="mesa-estado">Estado</label>
            <select id="mesa-estado" name="estado" class="control">
                <option value="DISPONIBLE">DISPONIBLE</option>
                <option value="OCUPADA">OCUPADA</option>
                <option value="RESERVADA">RESERVADA</option>
                <option value="FUERA_SERVICIO">FUERA_SERVICIO</option>
            </select>
        </div>
        <div class="campo">
            <label class="campo-etiqueta" for="mesa-comensales">Registrar comensales</label>
            <input type="number" id="mesa-comensales" name="cantidad" class="control" min="1" step="1">
        </div>
    </div>
</form>';
$accionesHtml = '<button type="button" class="btn btn-secundario" data-cerrar-modal>Cerrar</button>'
    . ($puedeEscribir
        ? '<button type="button" class="btn btn-primario" id="btn-guardar-mesa-estado">Guardar estado</button>'
          . '<button type="button" class="btn btn-exito" id="btn-guardar-comensales">Registrar comensales</button>'
        : '');
include dirname(__DIR__) . '/components/modal.php';
?>

<script src="<?= e(asset_url('js/paginas.js')) ?>" defer></script>
<style>
    .mapa-mesas{display:grid;grid-template-columns:repeat(auto-fill,minmax(180px,1fr));gap:12px}
    .mesa-chip{display:flex;flex-direction:column;align-items:flex-start;gap:4px;padding:14px;border:1px solid var(--cig-borde);border-radius:12px;background:var(--cig-superficie);cursor:pointer;text-align:left;font:inherit;color:inherit}
    .mesa-chip:hover,.mesa-chip:focus-visible{border-color:var(--cig-primario)}
    .mesa-chip strong{font-size:1.05rem}
</style>
<script>
(function () {
    'use strict';
    document.addEventListener('DOMContentLoaded', function () {
        if (!window.CIG || !CIG.crud) {
            return;
        }
        var puedeEscribir = <?= $puedeEscribir ? 'true' : 'false' ?>;
        var mapa = [];
        var todasMesas = [];
        var mesaSeleccionada = null;

        var coloresEstado = { DISPONIBLE: 'exito', OCUPADA: 'error', RESERVADA: 'advertencia', FUERA_SERVICIO: 'neutral' };

        function pintarMapa() {
            var contenedor = document.getElementById('mapa-mesas');
            contenedor.innerHTML = '';
            if (mapa.length === 0) {
                var tarjeta = document.createElement('section');
                tarjeta.className = 'tarjeta';
                var cuerpo = document.createElement('div');
                cuerpo.className = 'tarjeta-cuerpo';
                var vacio = document.createElement('div');
                vacio.className = 'estado-vacio';
                var p = document.createElement('p');
                p.textContent = 'No hay zonas ni mesas registradas.';
                vacio.appendChild(p);
                cuerpo.appendChild(vacio);
                tarjeta.appendChild(cuerpo);
                contenedor.appendChild(tarjeta);
                return;
            }
            mapa.forEach(function (zona) {
                var tarjeta = document.createElement('section');
                tarjeta.className = 'tarjeta';
                var encabezado = document.createElement('div');
                encabezado.className = 'tarjeta-encabezado';
                var titulo = document.createElement('h2');
                titulo.className = 'tarjeta-titulo';
                titulo.textContent = zona.zona.nombre;
                encabezado.appendChild(titulo);
                var cuerpo = document.createElement('div');
                cuerpo.className = 'tarjeta-cuerpo mapa-mesas';
                (zona.mesas || []).forEach(function (mesa) {
                    var chip = document.createElement('button');
                    chip.type = 'button';
                    chip.className = 'mesa-chip';
                    chip.setAttribute('aria-label', 'Mesa ' + mesa.etiqueta + ', capacidad ' + mesa.capacidad + ', estado ' + mesa.estado);
                    var nombre = document.createElement('strong');
                    nombre.textContent = mesa.etiqueta;
                    var capacidad = document.createElement('span');
                    capacidad.className = 'texto-suave texto-chico';
                    capacidad.textContent = 'Capacidad: ' + mesa.capacidad;
                    var insignia = document.createElement('span');
                    insignia.className = 'insignia insignia-' + (coloresEstado[mesa.estado] || 'neutral');
                    insignia.textContent = mesa.estado;
                    chip.appendChild(nombre);
                    chip.appendChild(capacidad);
                    chip.appendChild(insignia);
                    chip.addEventListener('click', function () {
                        abrirMesa(mesa);
                    });
                    cuerpo.appendChild(chip);
                });
                if ((zona.mesas || []).length === 0) {
                    var p = document.createElement('p');
                    p.className = 'texto-suave';
                    p.textContent = 'Sin mesas en esta zona.';
                    cuerpo.appendChild(p);
                }
                tarjeta.appendChild(encabezado);
                tarjeta.appendChild(cuerpo);
                contenedor.appendChild(tarjeta);
            });
        }

        function cargarMapa() {
            CIG.fetch(CIG.url('/api/mesas'), { silencioso: true }).then(function (respuesta) {
                mapa = respuesta.data || [];
                todasMesas = [];
                mapa.forEach(function (zona) {
                    (zona.mesas || []).forEach(function (mesa) {
                        todasMesas.push({ id: mesa.id, etiqueta: mesa.etiqueta });
                    });
                });
                pintarMapa();
                crudMesas.refrescar();
                crudZonas.refrescar();
            }).catch(function () {
                CIG.toast('No fue posible cargar el mapa de mesas.', 'error');
            });
        }

        function abrirMesa(mesa) {
            mesaSeleccionada = mesa;
            document.querySelector('#modal-mesa .modal-titulo').textContent = 'Mesa ' + mesa.etiqueta;
            document.getElementById('mesa-estado').value = mesa.estado;
            document.getElementById('mesa-comensales').value = '';
            var detalle = document.getElementById('detalle-mesa');
            detalle.innerHTML = '';
            CIG.fetch(CIG.url('/api/mesas/' + encodeURIComponent(mesa.id) + '/comensales'), { silencioso: true })
                .then(function (respuesta) {
                    detalle.innerHTML = '';
                    var p = document.createElement('p');
                    p.className = 'texto-suave';
                    p.textContent = 'Comensales registrados actualmente: ' + ((respuesta.data || {}).cantidad || 0)
                        + ' | Capacidad: ' + mesa.capacidad;
                    detalle.appendChild(p);
                }).catch(function () {
                    detalle.innerHTML = '';
                    var p = document.createElement('p');
                    p.className = 'texto-suave';
                    p.textContent = 'Capacidad: ' + mesa.capacidad;
                    detalle.appendChild(p);
                });
            CIG.modal.abrir('modal-mesa');
        }

        document.getElementById('btn-guardar-mesa-estado').addEventListener('click', function () {
            var boton = this;
            CIG.botonCargando(boton, true, 'Guardando...');
            CIG.fetch(CIG.url('/api/mesas/' + encodeURIComponent(mesaSeleccionada.id) + '/estado'), {
                metodo: 'POST', body: { estado: document.getElementById('mesa-estado').value }
            }).then(function (respuesta) {
                CIG.botonCargando(boton, false);
                CIG.modal.cerrar('modal-mesa');
                CIG.toast(respuesta.mensaje || 'Estado de mesa actualizado.', 'exito');
                cargarMapa();
            }).catch(function () {
                CIG.botonCargando(boton, false);
            });
        });

        document.getElementById('btn-guardar-comensales').addEventListener('click', function () {
            var cantidad = document.getElementById('mesa-comensales').value;
            if (!cantidad || parseInt(cantidad, 10) < 1) {
                CIG.toast('Indique la cantidad de comensales.', 'error');
                return;
            }
            var boton = this;
            CIG.botonCargando(boton, true, 'Registrando...');
            CIG.fetch(CIG.url('/api/mesas/' + encodeURIComponent(mesaSeleccionada.id) + '/comensales'), {
                metodo: 'POST', body: { cantidad: parseInt(cantidad, 10) }
            }).then(function (respuesta) {
                CIG.botonCargando(boton, false);
                CIG.modal.cerrar('modal-mesa');
                CIG.toast(respuesta.mensaje || 'Comensales registrados.', 'exito');
                cargarMapa();
            }).catch(function () {
                CIG.botonCargando(boton, false);
            });
        });

        document.getElementById('btn-refrescar-mesas').addEventListener('click', cargarMapa);

        /* CRUD de mesas y zonas. */
        var zonas = [];
        function opcionesZonas() {
            return zonas.map(function (z) { return { valor: z.id, etiqueta: z.nombre }; });
        }
        function opcionesMesas() {
            return todasMesas.map(function (m) { return { valor: m.id, etiqueta: m.etiqueta }; });
        }

        var crudMesas = CIG.crud(document.getElementById('crud-mesas'), {
            endpoint: '/api/mesas',
            crear: puedeEscribir ? '/api/mesas' : null,
            actualizar: puedeEscribir ? '/api/mesas/{id}' : null,
            eliminar: puedeEscribir ? '/api/mesas/{id}' : null,
            etiquetaRegistro: 'mesa',
            nombreRegistro: function (fila) { return fila.etiqueta; },
            textoNuevo: 'Nueva mesa',
            filtros: [],
            columnas: [
                { clave: 'etiqueta', etiqueta: 'Etiqueta' },
                { clave: 'capacidad', etiqueta: 'Capacidad', alinear: 'derecha' },
                { clave: 'estado', etiqueta: 'Estado', formato: 'insignia', variantes: coloresEstado }
            ],
            formulario: [
                { nombre: 'etiqueta', etiqueta: 'Etiqueta', tipo: 'texto', obligatorio: true },
                { nombre: 'zona_id', etiqueta: 'Zona', tipo: 'select', obligatorio: true, placeholder: 'Seleccione', opciones: opcionesZonas },
                { nombre: 'capacidad', etiqueta: 'Capacidad', tipo: 'numero', obligatorio: true, min: 1, max: 50 },
                { nombre: 'notas', etiqueta: 'Notas', tipo: 'textarea' }
            ]
        });

        var crudZonas = CIG.crud(document.getElementById('crud-zonas'), {
            endpoint: '/api/mesas/zonas',
            crear: puedeEscribir ? '/api/mesas/zonas' : null,
            actualizar: puedeEscribir ? '/api/mesas/zonas/{id}' : null,
            eliminar: puedeEscribir ? '/api/mesas/zonas/{id}' : null,
            etiquetaRegistro: 'zona',
            nombreRegistro: function (fila) { return fila.nombre; },
            textoNuevo: 'Nueva zona',
            columnas: [
                { clave: 'nombre', etiqueta: 'Nombre' },
                { clave: 'descripcion', etiqueta: 'Descripción' },
                { clave: 'orden', etiqueta: 'Orden', alinear: 'derecha' }
            ],
            formulario: [
                { nombre: 'nombre', etiqueta: 'Nombre', tipo: 'texto', obligatorio: true },
                { nombre: 'descripcion', etiqueta: 'Descripción', tipo: 'textarea' },
                { nombre: 'orden', etiqueta: 'Orden', tipo: 'numero', min: 0 }
            ]
        });

        CIG.fetch(CIG.url('/api/mesas/zonas'), { silencioso: true }).then(function (respuesta) {
            zonas = respuesta.data || [];
            cargarMapa();
        }).catch(function () {
            CIG.toast('No fue posible cargar las zonas.', 'error');
            cargarMapa();
        });
    });
})();
</script>
