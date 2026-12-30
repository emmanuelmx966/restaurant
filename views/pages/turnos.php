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

/**
 * Turnos, asistencias y propinas. APIs: /api/turnos/* (módulo Turnos).
 * Escritura: ADMIN y GERENTE. COCINA sin acceso (lo filtra la ruta de la página).
 */

/** @var bool $puedeEscribir */
$puedeEscribir = $puedeEscribir ?? false;
?>
<div class="cabecera-pagina">
    <div>
        <h1>Turnos y propinas</h1>
        <p class="texto-suave">Programación de turnos, asistencias y distribución de propinas</p>
    </div>
</div>

<?php if (!$puedeEscribir): ?>
    <div class="alerta alerta-aviso" role="status">Vista de solo lectura: su rol no tiene permiso de escritura en turnos.</div>
<?php endif; ?>

<section class="tarjeta" aria-label="Turnos">
    <div class="tarjeta-encabezado"><h2 class="tarjeta-titulo">Turnos</h2></div>
    <div class="tarjeta-cuerpo" id="crud-turnos"></div>
</section>

<section class="tarjeta" aria-label="Propinas">
    <div class="tarjeta-encabezado"><h2 class="tarjeta-titulo">Propinas</h2></div>
    <div class="tarjeta-cuerpo">
        <h3>Configuración de distribución</h3>
        <form id="form-config-propinas" novalidate>
            <div class="grid-3">
                <div class="campo">
                    <label class="campo-etiqueta" for="propinas-metodo">Método</label>
                    <select id="propinas-metodo" name="metodo" class="control"<?= $puedeEscribir ? '' : ' disabled' ?>>
                        <option value="IGUAL">Igual para todos</option>
                        <option value="POR_HORAS">Por horas trabajadas</option>
                        <option value="POR_VENTAS">Por ventas</option>
                    </select>
                </div>
                <div class="campo">
                    <label class="campo-etiqueta" for="propinas-cocina">% cocina</label>
                    <input type="number" id="propinas-cocina" name="porcentaje_cocina" class="control" min="0" max="100" step="0.01"<?= $puedeEscribir ? '' : ' disabled' ?>>
                </div>
                <div class="campo">
                    <label class="campo-etiqueta" for="propinas-servicio">% servicio</label>
                    <input type="number" id="propinas-servicio" name="porcentaje_servicio" class="control" min="0" max="100" step="0.01"<?= $puedeEscribir ? '' : ' disabled' ?>>
                </div>
            </div>
            <?php if ($puedeEscribir): ?>
                <button type="submit" class="btn btn-primario btn-sm" id="btn-guardar-propinas">Guardar configuración</button>
            <?php endif; ?>
            <p class="ayuda">Los porcentajes de cocina y servicio deben sumar exactamente 100.</p>
        </form>

        <h3>Distribución por turno</h3>
        <form id="form-distribucion" novalidate>
            <div class="crud-filtros">
                <div class="campo">
                    <label class="campo-etiqueta" for="selector-turno">Turno</label>
                    <select id="selector-turno" class="control"></select>
                </div>
                <button type="submit" class="btn btn-secundario btn-sm">Ver distribución</button>
            </div>
        </form>
        <div id="resultado-distribucion"></div>
    </div>
</section>

<script src="<?= e(asset_url('js/paginas.js')) ?>" defer></script>
<script>
(function () {
    'use strict';
    document.addEventListener('DOMContentLoaded', function () {
        if (!window.CIG || !CIG.crud) {
            return;
        }
        var puedeEscribir = <?= $puedeEscribir ? 'true' : 'false' ?>;
        var usuarios = [];

        function opcionesUsuarios() {
            return usuarios.map(function (u) { return { valor: u.id, etiqueta: u.nombre_completo }; });
        }

        var crud = CIG.crud(document.getElementById('crud-turnos'), {
            endpoint: '/api/turnos',
            crear: puedeEscribir ? '/api/turnos' : null,
            actualizar: puedeEscribir ? '/api/turnos/{id}' : null,
            eliminar: puedeEscribir ? '/api/turnos/{id}' : null,
            etiquetaRegistro: 'turno',
            nombreRegistro: function (fila) { return (fila.usuario_nombre || fila.usuario_id) + ' (' + String(fila.fecha || '').slice(0, 10) + ')'; },
            textoNuevo: 'Nuevo turno',
            filtros: [
                { nombre: 'estado', etiqueta: 'Estado', tipo: 'select', placeholder: 'Todos', opciones: [
                    { valor: 'PROGRAMADO', etiqueta: 'PROGRAMADO' },
                    { valor: 'EN_CURSO', etiqueta: 'EN_CURSO' },
                    { valor: 'CERRADO', etiqueta: 'CERRADO' },
                    { valor: 'AUSENTE', etiqueta: 'AUSENTE' }
                ] },
                { nombre: 'fecha', etiqueta: 'Fecha', tipo: 'texto', placeholder: 'YYYY-MM-DD' }
            ],
            columnas: [
                { clave: 'fecha', etiqueta: 'Fecha', formato: 'fecha' },
                { clave: 'usuario_nombre', etiqueta: 'Usuario' },
                { clave: 'hora_inicio', etiqueta: 'Inicio', formato: 'fecha_hora' },
                { clave: 'hora_fin', etiqueta: 'Fin', formato: 'fecha_hora' },
                { clave: 'estado', etiqueta: 'Estado', formato: 'insignia', variantes: { PROGRAMADO: 'info', EN_CURSO: 'exito', CERRADO: 'neutral', AUSENTE: 'error' } },
                { clave: 'notas', etiqueta: 'Notas' }
            ],
            acciones: puedeEscribir ? [
                { etiqueta: 'Iniciar', clase: 'btn btn-exito btn-sm', visible: function (f) { return f.estado === 'PROGRAMADO'; }, alClick: accionTurno('iniciar', 'Turno iniciado.') },
                { etiqueta: 'Cerrar', clase: 'btn btn-secundario btn-sm', visible: function (f) { return f.estado === 'EN_CURSO'; }, alClick: accionTurno('cerrar', 'Turno cerrado.') },
                { etiqueta: 'Marcar ausente', clase: 'btn btn-peligro btn-sm', visible: function (f) { return f.estado === 'PROGRAMADO'; }, alClick: accionTurno('marcar-ausente', 'Turno marcado como ausente.') },
                { etiqueta: 'Entrada', clase: 'btn btn-secundario btn-sm', visible: function (f) { return f.estado === 'EN_CURSO'; }, alClick: accionAsistencia('entrada') },
                { etiqueta: 'Salida', clase: 'btn btn-secundario btn-sm', visible: function (f) { return f.estado === 'EN_CURSO'; }, alClick: accionAsistencia('salida') }
            ] : [],
            formulario: [
                { nombre: 'usuario_id', etiqueta: 'Usuario', tipo: 'select', obligatorio: true, placeholder: 'Seleccione', opciones: opcionesUsuarios },
                { nombre: 'fecha', etiqueta: 'Fecha (YYYY-MM-DD)', tipo: 'fecha', ayuda: 'Si se omite se toma la fecha de la hora de inicio.' },
                { nombre: 'hora_inicio', etiqueta: 'Hora de inicio', tipo: 'datetime-local', obligatorio: true },
                { nombre: 'hora_fin', etiqueta: 'Hora de fin', tipo: 'datetime-local', obligatorio: true },
                { nombre: 'notas', etiqueta: 'Notas', tipo: 'textarea' }
            ]
        });

        function accionTurno(accion, mensaje) {
            return function (fila, refrescar) {
                CIG.fetch(CIG.url('/api/turnos/' + encodeURIComponent(fila.id) + '/' + accion), { metodo: 'POST' })
                    .then(function () {
                        CIG.toast(mensaje, 'exito');
                        refrescar();
                    }).catch(function () { /* toast visible */ });
            };
        }

        function accionAsistencia(accion) {
            return function (fila, refrescar) {
                CIG.fetch(CIG.url('/api/turnos/' + encodeURIComponent(fila.id) + '/asistencia'), {
                    metodo: 'POST', body: { accion: accion }
                }).then(function () {
                    CIG.toast('Asistencia registrada.', 'exito');
                    refrescar();
                }).catch(function () { /* toast visible */ });
            };
        }

        /* Configuración de propinas. */
        CIG.fetch(CIG.url('/api/turnos/propinas/config'), { silencioso: true }).then(function (respuesta) {
            var config = respuesta.data || {};
            document.getElementById('propinas-metodo').value = config.metodo || 'IGUAL';
            document.getElementById('propinas-cocina').value = config.porcentaje_cocina;
            document.getElementById('propinas-servicio').value = config.porcentaje_servicio;
        }).catch(function () {
            CIG.toast('No hay configuración de propinas activa.', 'aviso');
        });

        document.getElementById('form-config-propinas').addEventListener('submit', function (evento) {
            evento.preventDefault();
            var boton = document.getElementById('btn-guardar-propinas');
            CIG.botonCargando(boton, true, 'Guardando...');
            CIG.fetch(CIG.url('/api/turnos/propinas/config'), {
                metodo: 'PUT',
                body: {
                    metodo: document.getElementById('propinas-metodo').value,
                    porcentaje_cocina: document.getElementById('propinas-cocina').value,
                    porcentaje_servicio: document.getElementById('propinas-servicio').value
                }
            }).then(function (respuesta) {
                CIG.toast('Configuración de propinas guardada.', 'exito');
            }).catch(function () { /* toast visible */ }).then(function () {
                CIG.botonCargando(boton, false);
            });
        });

        /* Distribución por turno. */
        function cargarSelectorTurnos() {
            var selector = document.getElementById('selector-turno');
            selector.innerHTML = '';
            CIG.fetch(CIG.url('/api/turnos?por_pagina=100'), { silencioso: true }).then(function (respuesta) {
                (respuesta.data || []).forEach(function (turno) {
                    var op = document.createElement('option');
                    op.value = turno.id;
                    op.textContent = (turno.usuario_nombre || turno.usuario_id) + ' - ' + String(turno.fecha || '').slice(0, 10) + ' (' + turno.estado + ')';
                    selector.appendChild(op);
                });
            });
        }

        document.getElementById('form-distribucion').addEventListener('submit', function (evento) {
            evento.preventDefault();
            var turnoId = document.getElementById('selector-turno').value;
            if (!turnoId) {
                return;
            }
            var destino = document.getElementById('resultado-distribucion');
            destino.innerHTML = '<p class="texto-suave">Calculando...</p>';
            CIG.fetch(CIG.url('/api/turnos/propinas/distribucion?turno_id=' + encodeURIComponent(turnoId)), { silencioso: true })
                .then(function (respuesta) {
                    var datos = respuesta.data || {};
                    destino.innerHTML = '';
                    var resumen = document.createElement('p');
                    resumen.className = 'texto-suave';
                    resumen.textContent = 'Total de propinas: ' + CIG.formatoMoneda(datos.total_propinas)
                        + ' | Método: ' + (datos.metodo || '') + ' | % cocina: ' + (datos.porcentaje_cocina || 0);
                    destino.appendChild(resumen);
                    var tituloServicio = document.createElement('h4');
                    tituloServicio.textContent = 'Servicio';
                    destino.appendChild(tituloServicio);
                    CIG.tablaDatos((function () { var d = document.createElement('div'); destino.appendChild(d); return d; })(), [
                        { clave: 'nombre', etiqueta: 'Persona' },
                        { clave: 'monto', etiqueta: 'Monto', formato: 'moneda', alinear: 'derecha' },
                        { clave: 'detalle', etiqueta: 'Detalle' }
                    ], datos.desglose || []);
                    var tituloCocina = document.createElement('h4');
                    tituloCocina.textContent = 'Cocina';
                    destino.appendChild(tituloCocina);
                    CIG.tablaDatos((function () { var d = document.createElement('div'); destino.appendChild(d); return d; })(), [
                        { clave: 'nombre', etiqueta: 'Persona' },
                        { clave: 'monto', etiqueta: 'Monto', formato: 'moneda', alinear: 'derecha' },
                        { clave: 'detalle', etiqueta: 'Detalle' }
                    ], datos.cocina || []);
                }).catch(function (error) {
                    destino.innerHTML = '';
                    var p = document.createElement('p');
                    p.className = 'texto-suave';
                    p.textContent = (error && error.error) ? error.error : 'No fue posible calcular la distribución.';
                    destino.appendChild(p);
                });
        });

        /* Usuarios activos para el select y el selector de turnos. */
        CIG.fetch(CIG.url('/api/usuarios?activo=1&por_pagina=200'), { silencioso: true }).then(function (respuesta) {
            usuarios = respuesta.data || [];
            crud.refrescar();
            cargarSelectorTurnos();
        }).catch(function () {
            CIG.toast('No fue posible cargar los usuarios.', 'error');
        });
    });
})();
</script>
