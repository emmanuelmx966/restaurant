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
 * Caja: apertura, resumen con refresco periódico, gastos y cierre con tolerancia.
 * APIs: /api/caja/* (módulo Caja). Escritura: ADMIN, GERENTE y CAJERO.
 * INVITADO_AUDITORIA ve el estado en solo lectura.
 */

/** @var bool $puedeEscribir */
$puedeEscribir = $puedeEscribir ?? false;
?>
<div class="cabecera-pagina">
    <div>
        <h1>Caja</h1>
        <p class="texto-suave">Sesión del turno: apertura, gastos y cierre</p>
    </div>
</div>

<?php if (!$puedeEscribir): ?>
    <div class="alerta alerta-aviso" role="status">Vista de solo lectura del estado de caja.</div>
<?php endif; ?>

<section id="seccion-cerrada" class="tarjeta oculto" aria-label="Caja cerrada">
    <div class="tarjeta-encabezado"><h2 class="tarjeta-titulo">Caja cerrada</h2></div>
    <div class="tarjeta-cuerpo">
        <p class="texto-suave">No hay una sesión de caja abierta.</p>
        <form id="form-apertura" novalidate class="<?= $puedeEscribir ? '' : 'oculto' ?>">
            <div class="grid-3">
                <div class="campo">
                    <label class="campo-etiqueta" for="apertura-mxn">Apertura MXN</label>
                    <input type="text" id="apertura-mxn" class="control" required placeholder="0.00">
                </div>
                <div class="campo">
                    <label class="campo-etiqueta" for="apertura-usd">Apertura USD</label>
                    <input type="text" id="apertura-usd" class="control" required placeholder="0.00">
                </div>
                <div class="campo">
                    <label class="campo-etiqueta" for="apertura-tipo-cambio">Tipo de cambio del día</label>
                    <input type="text" id="apertura-tipo-cambio" class="control" required placeholder="17.2500">
                </div>
            </div>
            <button type="submit" class="btn btn-primario" id="btn-abrir-caja">Abrir caja</button>
        </form>
    </div>
</section>

<section id="seccion-abierta" class="oculto" aria-label="Caja abierta">
    <div class="tarjeta">
        <div class="tarjeta-encabezado"><h2 class="tarjeta-titulo">Resumen de la sesión</h2></div>
        <div class="tarjeta-cuerpo">
            <dl class="listado-datos" id="resumen-caja"></dl>
            <?php if ($puedeEscribir): ?>
                <div class="acciones-formulario">
                    <button type="button" class="btn btn-secundario" id="btn-refrescar-caja">Actualizar</button>
                    <button type="button" class="btn btn-peligro" id="btn-cerrar-caja">Cerrar caja</button>
                </div>
            <?php endif; ?>
            <p class="texto-suave texto-chico">El resumen se actualiza automáticamente cada 30 segundos.</p>
        </div>
    </div>

    <div class="tarjeta">
        <div class="tarjeta-encabezado"><h2 class="tarjeta-titulo">Gastos del turno</h2></div>
        <div class="tarjeta-cuerpo">
            <?php if ($puedeEscribir): ?>
                <button type="button" class="btn btn-primario btn-sm" id="btn-registrar-gasto">Registrar gasto</button>
            <?php endif; ?>
            <div id="tabla-gastos"></div>
        </div>
    </div>
</section>

<?php
$id = 'modal-gasto';
$titulo = 'Registrar gasto';
$cuerpoHtml = '<form id="form-gasto" novalidate>
    <div class="campo"><label class="campo-etiqueta" for="gasto-descripcion">Descripción</label>
        <input type="text" id="gasto-descripcion" class="control" required></div>
    <div class="grid-2">
        <div class="campo"><label class="campo-etiqueta" for="gasto-monto">Monto</label>
            <input type="text" id="gasto-monto" class="control" required placeholder="0.00"></div>
        <div class="campo"><label class="campo-etiqueta" for="gasto-moneda">Moneda</label>
            <select id="gasto-moneda" class="control"><option value="MXN">MXN</option><option value="USD">USD</option></select></div>
    </div>
</form>';
$accionesHtml = '<button type="button" class="btn btn-secundario" data-cerrar-modal>Cancelar</button>'
    . ($puedeEscribir ? '<button type="button" class="btn btn-primario" id="btn-guardar-gasto">Registrar</button>' : '');
include dirname(__DIR__) . '/components/modal.php';

$id = 'modal-cierre';
$titulo = 'Cerrar caja';
$cuerpoHtml = '<form id="form-cierre" novalidate>
    <div class="grid-2">
        <div class="campo"><label class="campo-etiqueta" for="cierre-mxn">Efectivo real MXN</label>
            <input type="text" id="cierre-mxn" class="control" required placeholder="0.00"></div>
        <div class="campo"><label class="campo-etiqueta" for="cierre-usd">Efectivo real USD</label>
            <input type="text" id="cierre-usd" class="control" required placeholder="0.00"></div>
    </div>
    <div class="campo"><label class="campo-etiqueta" for="cierre-notas">Notas</label>
        <textarea id="cierre-notas" class="control" rows="3"></textarea></div>
    <div class="campo" id="campo-autorizacion">
        <label class="campo-etiqueta" for="cierre-password">Contraseña de autorización</label>
        <input type="password" id="cierre-password" class="control">
        <p class="ayuda">Requerida solo si la diferencia excede la tolerancia configurada. Debe ser la contraseña de un ADMIN o GERENTE activo.</p>
    </div>
    <p class="campo-error oculto" id="error-cierre" role="alert"></p>
</form>';
$accionesHtml = '<button type="button" class="btn btn-secundario" data-cerrar-modal>Cancelar</button>'
    . ($puedeEscribir ? '<button type="button" class="btn btn-peligro" id="btn-guardar-cierre">Cerrar caja</button>' : '');
include dirname(__DIR__) . '/components/modal.php';

$id = 'modal-desglose';
$titulo = 'Cierre registrado';
$cuerpoHtml = '<div id="contenido-desglose"></div>';
$accionesHtml = '<button type="button" class="btn btn-secundario" data-cerrar-modal>Aceptar</button>';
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
        var temporizador = null;

        function pintarResumen(datos) {
            var sesion = datos.sesion || {};
            var destino = document.getElementById('resumen-caja');
            destino.innerHTML = '';
            [['Apertura MXN', CIG.formatoMoneda(datos.ventas_efectivo_mxn !== undefined ? sesion.apertura_mxn : '0')],
             ['Apertura USD', CIG.formatoMoneda(sesion.apertura_usd, 'USD')],
             ['Tipo de cambio del día', sesion.tipo_cambio_dia],
             ['Abierta', CIG.formatoFechaHora(sesion.fecha_apertura)],
             ['Ventas efectivo MXN', CIG.formatoMoneda(datos.ventas_efectivo_mxn)],
             ['Ventas efectivo USD', CIG.formatoMoneda(datos.ventas_efectivo_usd, 'USD')],
             ['Gastos MXN', CIG.formatoMoneda(datos.gastos_mxn)],
             ['Gastos USD', CIG.formatoMoneda(datos.gastos_usd, 'USD')],
             ['Esperado MXN', CIG.formatoMoneda(datos.esperado_mxn)],
             ['Esperado USD', CIG.formatoMoneda(datos.esperado_usd, 'USD')]]
                .forEach(function (par) {
                    var div = document.createElement('div');
                    div.className = 'listado-dato';
                    var dt = document.createElement('dt');
                    dt.textContent = par[0];
                    var dd = document.createElement('dd');
                    dd.textContent = par[1] === undefined || par[1] === null || par[1] === '' ? '--' : String(par[1]);
                    div.appendChild(dt);
                    div.appendChild(dd);
                    destino.appendChild(div);
                });
        }

        function cargarGastos() {
            CIG.fetch(CIG.url('/api/caja/gastos?pagina=1'), { silencioso: true }).then(function (respuesta) {
                CIG.tablaDatos(document.getElementById('tabla-gastos'), [
                    { clave: 'fecha_hora', etiqueta: 'Fecha', formato: 'fecha_hora' },
                    { clave: 'descripcion', etiqueta: 'Descripción' },
                    { clave: 'monto', etiqueta: 'Monto', formato: 'moneda', alinear: 'derecha' },
                    { clave: 'moneda', etiqueta: 'Moneda' }
                ], respuesta.data || []);
            }).catch(function () { /* sin gastos visibles */ });
        }

        function evaluarEstado() {
            CIG.fetch(CIG.url('/api/caja/actual'), { silencioso: true }).then(function (respuesta) {
                var sesion = respuesta.data;
                var abierta = Boolean(sesion && sesion.fecha_cierre === null);
                document.getElementById('seccion-cerrada').classList.toggle('oculto', abierta);
                document.getElementById('seccion-abierta').classList.toggle('oculto', !abierta);
                if (abierta) {
                    CIG.fetch(CIG.url('/api/caja/resumen'), { silencioso: true }).then(function (res) {
                        pintarResumen(res.data || {});
                    });
                    cargarGastos();
                    if (temporizador) {
                        window.clearInterval(temporizador);
                    }
                    temporizador = window.setInterval(evaluarEstado, 30000);
                } else if (temporizador) {
                    window.clearInterval(temporizador);
                    temporizador = null;
                }
            }).catch(function (error) {
                CIG.toast((error && error.error) ? error.error : 'No fue posible consultar la caja.', 'error');
            });
        }

        /* Apertura. */
        document.getElementById('form-apertura').addEventListener('submit', function (evento) {
            evento.preventDefault();
            var boton = document.getElementById('btn-abrir-caja');
            CIG.botonCargando(boton, true, 'Abriendo...');
            CIG.fetch(CIG.url('/api/caja/apertura'), {
                metodo: 'POST',
                body: {
                    apertura_mxn: document.getElementById('apertura-mxn').value.trim(),
                    apertura_usd: document.getElementById('apertura-usd').value.trim(),
                    tipo_cambio_dia: document.getElementById('apertura-tipo-cambio').value.trim()
                }
            }).then(function (respuesta) {
                CIG.botonCargando(boton, false);
                CIG.toast(respuesta.mensaje || 'Caja abierta.', 'exito');
                evaluarEstado();
            }).catch(function () { CIG.botonCargando(boton, false); });
        });

        /* Gastos. */
        document.getElementById('btn-registrar-gasto').addEventListener('click', function () {
            document.getElementById('gasto-descripcion').value = '';
            document.getElementById('gasto-monto').value = '';
            CIG.modal.abrir('modal-gasto');
        });

        document.getElementById('btn-guardar-gasto').addEventListener('click', function () {
            var boton = this;
            CIG.botonCargando(boton, true, 'Registrando...');
            CIG.fetch(CIG.url('/api/caja/gastos'), {
                metodo: 'POST',
                body: {
                    descripcion: document.getElementById('gasto-descripcion').value.trim(),
                    monto: document.getElementById('gasto-monto').value.trim(),
                    moneda: document.getElementById('gasto-moneda').value
                }
            }).then(function (respuesta) {
                CIG.botonCargando(boton, false);
                CIG.modal.cerrar('modal-gasto');
                CIG.toast(respuesta.mensaje || 'Gasto registrado.', 'exito');
                evaluarEstado();
            }).catch(function () { CIG.botonCargando(boton, false); });
        });

        /* Cierre. */
        document.getElementById('btn-cerrar-caja').addEventListener('click', function () {
            document.getElementById('cierre-mxn').value = '';
            document.getElementById('cierre-usd').value = '';
            document.getElementById('cierre-notas').value = '';
            document.getElementById('cierre-password').value = '';
            document.getElementById('error-cierre').classList.add('oculto');
            document.getElementById('cierre-password').classList.remove('error-input');
            CIG.modal.abrir('modal-cierre');
        });

        document.getElementById('btn-guardar-cierre').addEventListener('click', function () {
            var cuerpo = {
                efectivo_real_mxn: document.getElementById('cierre-mxn').value.trim(),
                efectivo_real_usd: document.getElementById('cierre-usd').value.trim()
            };
            var notas = document.getElementById('cierre-notas').value.trim();
            if (notas !== '') {
                cuerpo.notas = notas;
            }
            var password = document.getElementById('cierre-password').value;
            if (password !== '') {
                cuerpo.autorizacion_password = password;
            }
            var boton = this;
            CIG.botonCargando(boton, true, 'Cerrando...');
            CIG.fetch(CIG.url('/api/caja/cierre'), { metodo: 'POST', body: cuerpo }).then(function (respuesta) {
                CIG.botonCargando(boton, false);
                CIG.modal.cerrar('modal-cierre');
                var datos = respuesta.data || {};
                var desglose = datos.desglose || {};
                var destino = document.getElementById('contenido-desglose');
                destino.innerHTML = '';
                [['Ventas efectivo MXN', desglose.ventas_efectivo_mxn], ['Ventas efectivo USD', desglose.ventas_efectivo_usd],
                 ['Gastos MXN', desglose.gastos_mxn], ['Gastos USD', desglose.gastos_usd],
                 ['Esperado MXN', desglose.esperado_mxn], ['Esperado USD', desglose.esperado_usd],
                 ['Real MXN', datos.efectivo_real_mxn], ['Real USD', datos.efectivo_real_usd],
                 ['Diferencia MXN', desglose.diferencia_mxn], ['Diferencia USD', desglose.diferencia_usd]]
                    .forEach(function (par) {
                        var p = document.createElement('p');
                        p.className = 'texto-suave';
                        p.textContent = par[0] + ': ' + CIG.formatoMoneda(par[1], par[0].indexOf('USD') !== -1 ? 'USD' : 'MXN');
                        destino.appendChild(p);
                    });
                if (desglose.autorizado_por) {
                    var autorizado = document.createElement('p');
                    autorizado.className = 'texto-chico';
                    autorizado.textContent = 'Autorizado por: ' + desglose.autorizado_por;
                    destino.appendChild(autorizado);
                }
                CIG.modal.abrir('modal-desglose');
                evaluarEstado();
            }).catch(function (error) {
                CIG.botonCargando(boton, false);
                if (error && error.status === 403) {
                    var aviso = document.getElementById('error-cierre');
                    aviso.textContent = error.error || 'Se requiere autorización de gerencia.';
                    aviso.classList.remove('oculto');
                    document.getElementById('cierre-password').classList.add('error-input');
                    document.getElementById('cierre-password').focus();
                }
            });
        });

        document.getElementById('btn-refrescar-caja').addEventListener('click', evaluarEstado);
        evaluarEstado();
    });
})();
</script>
