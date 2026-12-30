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
 * Clientes y lealtad. APIs: /api/clientes/* (módulo Clientes).
 * Escritura: ADMIN, GERENTE y CAJERO.
 */

/** @var bool $puedeEscribir */
$puedeEscribir = $puedeEscribir ?? false;
?>
<div class="cabecera-pagina">
    <div>
        <h1>Clientes</h1>
        <p class="texto-suave">Directorio, lealtad y consentimiento de datos</p>
    </div>
</div>

<?php if (!$puedeEscribir): ?>
    <div class="alerta alerta-aviso" role="status">Vista de solo lectura: su rol no tiene permiso de escritura en clientes.</div>
<?php endif; ?>

<section class="tarjeta" aria-label="Clientes">
    <div class="tarjeta-cuerpo" id="crud-clientes"></div>
</section>

<?php
$id = 'modal-historial';
$titulo = 'Historial del cliente';
$cuerpoHtml = '<div id="contenido-historial"></div>';
$accionesHtml = '<button type="button" class="btn btn-secundario" data-cerrar-modal>Cerrar</button>';
include dirname(__DIR__) . '/components/modal.php';

$id = 'modal-redimir';
$titulo = 'Redimir recompensa';
$cuerpoHtml = '<form id="form-redimir" novalidate>
    <div class="campo">
        <label class="campo-etiqueta" for="redimir-recompensa">ID de la recompensa</label>
        <input type="text" id="redimir-recompensa" name="recompensa_id" class="control" required>
        <p class="ayuda">Identificador de la recompensa del programa de lealtad (tabla recompensas).</p>
    </div>
    <div class="campo">
        <label class="campo-etiqueta" for="redimir-venta">ID de venta (opcional)</label>
        <input type="text" id="redimir-venta" name="venta_id" class="control">
    </div>
</form>';
$accionesHtml = '<button type="button" class="btn btn-secundario" data-cerrar-modal>Cancelar</button>'
    . ($puedeEscribir ? '<button type="button" class="btn btn-primario" id="btn-guardar-redimir">Redimir</button>' : '');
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

        var crud = CIG.crud(document.getElementById('crud-clientes'), {
            endpoint: '/api/clientes',
            crear: puedeEscribir ? '/api/clientes' : null,
            actualizar: puedeEscribir ? '/api/clientes/{id}' : null,
            eliminar: puedeEscribir ? '/api/clientes/{id}' : null,
            etiquetaRegistro: 'cliente',
            nombreRegistro: function (fila) { return fila.nombre; },
            textoNuevo: 'Nuevo cliente',
            filtros: [
                { nombre: 'buscar', etiqueta: 'Buscar', tipo: 'texto', placeholder: 'Nombre, teléfono o correo' },
                { nombre: 'activo', etiqueta: 'Activo', tipo: 'select', placeholder: 'Todos', opciones: [
                    { valor: '1', etiqueta: 'Sí' },
                    { valor: '0', etiqueta: 'No' }
                ] }
            ],
            columnas: [
                { clave: 'nombre', etiqueta: 'Nombre' },
                { clave: 'telefono', etiqueta: 'Teléfono' },
                { clave: 'email', etiqueta: 'Correo' },
                { clave: 'puntos', etiqueta: 'Puntos', alinear: 'derecha' },
                { clave: 'nivel', etiqueta: 'Nivel', formato: 'insignia', variantes: { BRONCE: 'neutral', PLATA: 'info', ORO: 'exito' } },
                { clave: 'consentimiento_datos', etiqueta: 'Consentimiento', formato: 'insignia', variantes: { ACEPTADO: 'exito', PENDIENTE: 'advertencia', RECHAZADO: 'error' } },
                { clave: 'activo', etiqueta: 'Activo', formato: 'booleano' }
            ],
            acciones: [
                { etiqueta: 'Historial', clase: 'btn btn-secundario btn-sm', alClick: verHistorial },
                { etiqueta: 'Redimir', clase: 'btn btn-secundario btn-sm', visible: function () { return puedeEscribir; }, alClick: abrirRedimir }
            ],
            formulario: [
                { nombre: 'nombre', etiqueta: 'Nombre', tipo: 'texto', obligatorio: true },
                { nombre: 'telefono', etiqueta: 'Teléfono', tipo: 'texto' },
                { nombre: 'email', etiqueta: 'Correo', tipo: 'texto' },
                { nombre: 'direccion', etiqueta: 'Dirección', tipo: 'textarea' },
                { nombre: 'fecha_nacimiento', etiqueta: 'Fecha de nacimiento', tipo: 'fecha' },
                { nombre: 'consentimiento_datos', etiqueta: 'Consentimiento de datos', tipo: 'select', placeholder: 'PENDIENTE', opciones: [
                    { valor: 'PENDIENTE', etiqueta: 'PENDIENTE' },
                    { valor: 'ACEPTADO', etiqueta: 'ACEPTADO' },
                    { valor: 'RECHAZADO', etiqueta: 'RECHAZADO' }
                ] },
                { nombre: 'consentimiento_canal', etiqueta: 'Canal del consentimiento', tipo: 'texto', ayuda: 'Se registra al marcar ACEPTADO (por ejemplo: presencial, correo).' },
                { nombre: 'notas', etiqueta: 'Notas', tipo: 'textarea' },
                { nombre: 'activo', etiqueta: 'Cliente activo', tipo: 'checkbox' }
            ]
        });

        function verHistorial(fila) {
            var destino = document.getElementById('contenido-historial');
            destino.innerHTML = '<p class="texto-suave">Cargando...</p>';
            CIG.modal.abrir('modal-historial');
            CIG.fetch(CIG.url('/api/clientes/' + encodeURIComponent(fila.id) + '/historial'), { silencioso: true })
                .then(function (respuesta) {
                    var datos = respuesta.data || {};
                    destino.innerHTML = '';
                    var resumen = document.createElement('p');
                    resumen.className = 'texto-suave';
                    var r = datos.resumen || {};
                    resumen.textContent = 'Puntos actuales: ' + ((datos.cliente || {}).puntos || 0)
                        + ' | Nivel: ' + ((datos.cliente || {}).nivel || '')
                        + ' | Eventos: ' + (r.eventos || 0)
                        + ' | Ganados: ' + (r.puntos_ganados || 0)
                        + ' | Gastados: ' + (r.puntos_gastados || 0);
                    destino.appendChild(resumen);
                    CIG.tablaDatos((function () { var d = document.createElement('div'); destino.appendChild(d); return d; })(), [
                        { clave: 'fecha_evento', etiqueta: 'Fecha', formato: 'fecha_hora' },
                        { clave: 'tipo_evento', etiqueta: 'Evento' },
                        { clave: 'descripcion', etiqueta: 'Descripción' },
                        { clave: 'puntos_ganados', etiqueta: 'Ganados', alinear: 'derecha' },
                        { clave: 'puntos_gastados', etiqueta: 'Gastados', alinear: 'derecha' }
                    ], datos.eventos || []);
                }).catch(function (error) {
                    destino.innerHTML = '';
                    var p = document.createElement('p');
                    p.className = 'texto-suave';
                    p.textContent = (error && error.error) ? error.error : 'No fue posible cargar el historial.';
                    destino.appendChild(p);
                });
        }

        var filaRedimir = null;

        function abrirRedimir(fila, refrescar) {
            filaRedimir = fila;
            document.getElementById('redimir-recompensa').value = '';
            document.getElementById('redimir-venta').value = '';
            CIG.modal.abrir('modal-redimir');
        }

        document.getElementById('btn-guardar-redimir').addEventListener('click', function () {
            var recompensa = document.getElementById('redimir-recompensa').value.trim();
            if (recompensa === '') {
                CIG.toast('Indique el ID de la recompensa.', 'error');
                return;
            }
            var cuerpo = { recompensa_id: recompensa };
            var venta = document.getElementById('redimir-venta').value.trim();
            if (venta !== '') {
                cuerpo.venta_id = venta;
            }
            var boton = this;
            CIG.botonCargando(boton, true, 'Redimiendo...');
            CIG.fetch(CIG.url('/api/clientes/' + encodeURIComponent(filaRedimir.id) + '/recompensas'), {
                metodo: 'POST', body: cuerpo
            }).then(function (respuesta) {
                CIG.botonCargando(boton, false);
                CIG.modal.cerrar('modal-redimir');
                CIG.toast('Recompensa redimida.', 'exito');
                crud.refrescar();
            }).catch(function () {
                CIG.botonCargando(boton, false);
            });
        });
    });
})();
</script>
