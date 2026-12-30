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
 * es posible mediante procesos legales aplicables. El uso, copia, modificación o
 * distribución no autorizada está estrictamente prohibida.
 * @version 0.1.0
 * @creation date 2026-12-30
 * @latest edition 2026-12-30
 */

declare(strict_types=1);

use function Cig\Core\base_url;
use function Cig\Core\e;

include_once dirname(__DIR__) . '/components/iconos.php';

/**
 * Panel de control con KPIs en tiempo real. Los valores se poblan por JS con
 * GET /api/dashboard/kpis (contrato JSON de docs/DEVELOPMENT.md seccion 12).
 */

/** @var array|null $usuario Usuario autenticado. */
$usuario = $usuario ?? null;
$rol = (string) ($usuario['rol'] ?? '');

$diasSemana = ['Domingo', 'Lunes', 'Martes', 'Miércoles', 'Jueves', 'Viernes', 'Sábado'];
$meses = ['enero', 'febrero', 'marzo', 'abril', 'mayo', 'junio',
    'julio', 'agosto', 'septiembre', 'octubre', 'noviembre', 'diciembre'];
$fechaHoy = $diasSemana[(int) date('w')] . ' ' . date('j') . ' de '
    . $meses[(int) date('n') - 1] . ' de ' . date('Y');

// Accesos rapidos segun rol (INVITADO_AUDITORIA: solo lectura).
$accesosRapidos = [];
if (in_array($rol, ['ADMIN', 'GERENTE', 'CAJERO'], true)) {
    $accesosRapidos[] = ['/pos', 'pos', 'Abrir POS', 'Ir al punto de venta'];
    $accesosRapidos[] = ['/reservaciones', 'reserva', 'Nueva reserva', 'Gestionar reservaciones'];
}
if (in_array($rol, ['ADMIN', 'GERENTE', 'CAJERO', 'INVITADO_AUDITORIA'], true)) {
    $accesosRapidos[] = ['/reportes', 'reporte', 'Ver reportes', 'Consultar reportes'];
}

$kpis = [
    ['ventas_hoy_monto', 'ventas_hoy_conteo', 'venta', 'Ventas de hoy'],
    ['ticket_promedio', null, 'pos', 'Ticket promedio'],
    ['pedidos_activos', null, 'pedidos', 'Pedidos activos'],
    ['reservas_hoy', null, 'reserva', 'Reservas de hoy'],
    ['productos_bajo_stock', null, 'inventario', 'Productos bajo stock'],
    ['clientes_total', null, 'cliente', 'Clientes registrados'],
];
?>
<div class="cabecera-pagina">
    <div>
        <h1>Panel de control</h1>
        <p class="texto-suave"><?= e($fechaHoy) ?></p>
    </div>
    <button type="button" id="btn-actualizar-kpis" class="btn btn-secundario">
        <?= cig_icono('refrescar', 'icono-chica') ?>
        <span class="btn-texto">Actualizar</span>
    </button>
</div>

<div class="kpi-grid">
    <?php foreach ($kpis as [$claveValor, $claveDetalle, $icono, $etiqueta]): ?>
        <div class="tarjeta-kpi" data-kpi-tarjeta="<?= e($claveValor) ?>">
            <div class="kpi-cabecera">
                <span class="kpi-icono"><?= cig_icono($icono) ?></span>
                <p class="kpi-etiqueta"><?= e($etiqueta) ?></p>
            </div>
            <p class="kpi-valor" data-kpi="<?= e($claveValor) ?>">--</p>
            <?php if ($claveDetalle !== null): ?>
                <p class="kpi-detalle texto-chico" data-kpi="<?= e($claveDetalle) ?>">--</p>
            <?php endif; ?>
            <div class="estado-vacio kpi-vacio oculto">
                <?= cig_icono('alerta', 'icono-chica') ?>
                <p class="texto-chico">Sin datos</p>
            </div>
        </div>
    <?php endforeach; ?>

    <div class="tarjeta-kpi" data-kpi-tarjeta="caja_abierta">
        <div class="kpi-cabecera">
            <span class="kpi-icono"><?= cig_icono('caja') ?></span>
            <p class="kpi-etiqueta">Estado de caja</p>
        </div>
        <p class="kpi-valor kpi-valor-insignia" data-kpi="caja_abierta">
            <span class="insignia insignia-neutral">Sin datos</span>
        </p>
        <p class="kpi-detalle texto-chico">Sesión del turno actual</p>
        <div class="estado-vacio kpi-vacio oculto">
            <?= cig_icono('alerta', 'icono-chica') ?>
            <p class="texto-chico">Sin datos</p>
        </div>
    </div>
</div>

<div class="grid-2 dashboard-columnas">
    <section class="tarjeta" aria-labelledby="titulo-grafica-ventas">
        <div class="tarjeta-encabezado">
            <h2 class="tarjeta-titulo" id="titulo-grafica-ventas">Ventas de los últimos 7 días</h2>
        </div>
        <div class="tarjeta-cuerpo">
            <canvas id="grafica-ventas" class="grafica" role="img"
                    aria-label="Gráfica de barras con el monto de ventas de cada uno de los últimos 7 días"></canvas>
            <div class="tabla-envoltura oculto" id="envoltura-tabla-ventas">
                <table class="tabla" id="tabla-ventas-semana">
                    <caption class="sr-only">Ventas de los últimos 7 días</caption>
                    <thead>
                        <tr>
                            <th scope="col">Día</th>
                            <th scope="col" class="alineacion-derecha">Monto</th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr>
                            <td colspan="2">
                                <div class="estado-vacio">
                                    <?= cig_icono('buscar', 'icono-grande') ?>
                                    <p>Sin datos</p>
                                </div>
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </div>
    </section>

    <?php if ($accesosRapidos !== []): ?>
        <section class="tarjeta" aria-labelledby="titulo-accesos-rapidos">
            <div class="tarjeta-encabezado">
                <h2 class="tarjeta-titulo" id="titulo-accesos-rapidos">Accesos rápidos</h2>
            </div>
            <div class="tarjeta-cuerpo accesos-rapidos">
                <?php foreach ($accesosRapidos as [$ruta, $icono, $etiqueta, $descripcion]): ?>
                    <a class="acceso-rapido" href="<?= e(base_url($ruta)) ?>">
                        <?= cig_icono($icono, 'icono-mediana') ?>
                        <span>
                            <span class="acceso-rapido-titulo"><?= e($etiqueta) ?></span>
                            <span class="acceso-rapido-descripcion texto-chico"><?= e($descripcion) ?></span>
                        </span>
                        <?= cig_icono('chevron', 'icono-chica acceso-rapido-chevron') ?>
                    </a>
                <?php endforeach; ?>
            </div>
        </section>
    <?php endif; ?>
</div>

<script>
(function () {
    'use strict';

    document.addEventListener('DOMContentLoaded', function () {
        if (!window.CIG) {
            return;
        }

        var datosSemana = null;
        var monedaSemana = 'MXN';
        var canvas = document.getElementById('grafica-ventas');
        var envolturaTabla = document.getElementById('envoltura-tabla-ventas');

        function texto(nodo, valor) {
            if (nodo) {
                nodo.textContent = valor;
            }
        }

        function variableCss(nombre) {
            return getComputedStyle(document.documentElement).getPropertyValue(nombre).trim();
        }

        function marcarSinDatos() {
            var tarjetas = document.querySelectorAll('.tarjeta-kpi');
            for (var i = 0; i < tarjetas.length; i++) {
                var vacio = tarjetas[i].querySelector('.kpi-vacio');
                var valor = tarjetas[i].querySelector('.kpi-valor');
                var detalle = tarjetas[i].querySelector('.kpi-detalle');
                if (vacio) {
                    vacio.classList.remove('oculto');
                }
                if (valor) {
                    valor.classList.add('oculto');
                }
                if (detalle) {
                    detalle.classList.add('oculto');
                }
            }
            var tabla = document.querySelector('#tabla-ventas-semana tbody');
            if (tabla) {
                tabla.innerHTML = '<tr><td colspan="2"><div class="estado-vacio"><p>Sin datos</p></div></td></tr>';
            }
        }

        function pintarInsigniaCaja(abierta) {
            var nodo = document.querySelector('[data-kpi="caja_abierta"]');
            if (!nodo) {
                return;
            }
            nodo.innerHTML = '';
            var insignia = document.createElement('span');
            insignia.className = 'insignia ' + (abierta ? 'insignia-exito' : 'insignia-advertencia');
            insignia.textContent = abierta ? 'Abierta' : 'Cerrada';
            nodo.appendChild(insignia);
        }

        function pintarTablaSemana() {
            var tabla = document.querySelector('#tabla-ventas-semana tbody');
            if (!tabla || !datosSemana) {
                return;
            }
            tabla.innerHTML = '';
            for (var i = 0; i < datosSemana.length; i++) {
                var fila = document.createElement('tr');
                var celdaDia = document.createElement('td');
                var partes = String(datosSemana[i].dia || '').split('-');
                celdaDia.textContent = partes.length === 3 ? partes[2] + '/' + partes[1] : String(datosSemana[i].dia);
                var celdaMonto = document.createElement('td');
                celdaMonto.className = 'alineacion-derecha';
                celdaMonto.textContent = CIG.formatoMoneda(datosSemana[i].monto, monedaSemana);
                fila.appendChild(celdaDia);
                fila.appendChild(celdaMonto);
                tabla.appendChild(fila);
            }
        }

        function dibujarGrafica() {
            if (!canvas || !canvas.getContext || !datosSemana || datosSemana.length === 0) {
                return;
            }
            var ctx = canvas.getContext('2d');
            if (!ctx) {
                return;
            }
            var ratio = window.devicePixelRatio || 1;
            var anchoCss = canvas.clientWidth || canvas.parentElement.clientWidth || 600;
            var altoCss = 260;
            canvas.width = Math.round(anchoCss * ratio);
            canvas.height = Math.round(altoCss * ratio);
            canvas.style.height = altoCss + 'px';
            ctx.setTransform(ratio, 0, 0, ratio, 0, 0);
            ctx.clearRect(0, 0, anchoCss, altoCss);

            var margenIzq = 64;
            var margenDer = 12;
            var margenSup = 24;
            var margenInf = 30;
            var areaW = anchoCss - margenIzq - margenDer;
            var areaH = altoCss - margenSup - margenInf;

            var maximo = 0;
            for (var i = 0; i < datosSemana.length; i++) {
                maximo = Math.max(maximo, parseFloat(datosSemana[i].monto) || 0);
            }
            if (maximo <= 0) {
                maximo = 1;
            }

            var colorTexto = variableCss('--cig-texto-suave') || '#666';
            var colorBorde = variableCss('--cig-borde-suave') || '#ccc';
            var colorPrimario = variableCss('--cig-primario') || '#0f4c81';
            var colorEtiqueta = variableCss('--cig-texto') || '#111';

            ctx.font = '11px system-ui, sans-serif';
            ctx.textAlign = 'right';
            ctx.textBaseline = 'middle';

            var lineas = 4;
            for (var g = 0; g <= lineas; g++) {
                var y = margenSup + areaH - (areaH * g / lineas);
                ctx.strokeStyle = colorBorde;
                ctx.lineWidth = 1;
                ctx.beginPath();
                ctx.moveTo(margenIzq, y);
                ctx.lineTo(anchoCss - margenDer, y);
                ctx.stroke();
                ctx.fillStyle = colorTexto;
                ctx.fillText(CIG.formatoMoneda(maximo * g / lineas, monedaSemana), margenIzq - 8, y);
            }

            var n = datosSemana.length;
            var anchoBarra = Math.min(48, (areaW / n) * 0.55);
            var paso = areaW / n;

            for (var b = 0; b < n; b++) {
                var monto = parseFloat(datosSemana[b].monto) || 0;
                var altura = areaH * (monto / maximo);
                var x = margenIzq + paso * b + (paso - anchoBarra) / 2;
                var yBarra = margenSup + areaH - altura;
                ctx.fillStyle = colorPrimario;
                ctx.fillRect(x, yBarra, anchoBarra, altura);
                ctx.fillStyle = colorEtiqueta;
                ctx.textAlign = 'center';
                ctx.fillText(CIG.formatoMoneda(monto, monedaSemana), x + anchoBarra / 2, yBarra - 8);
                var partesDia = String(datosSemana[b].dia || '').split('-');
                ctx.fillStyle = colorTexto;
                ctx.fillText(
                    partesDia.length === 3 ? partesDia[2] + '/' + partesDia[1] : String(datosSemana[b].dia),
                    x + anchoBarra / 2,
                    margenSup + areaH + 14
                );
                ctx.textAlign = 'right';
            }

            canvas.setAttribute(
                'aria-label',
                'Ventas de los últimos 7 días. Máximo diario: '
                    + CIG.formatoMoneda(maximo, monedaSemana) + '.'
            );
        }

        function pintarKpis(datos) {
            var nodoVentas = document.querySelector('[data-kpi="ventas_hoy_monto"]');
            if (nodoVentas && datos.ventas_hoy) {
                texto(nodoVentas, CIG.formatoMoneda(datos.ventas_hoy.monto, datos.ventas_hoy.moneda || 'MXN'));
                var conteo = document.querySelector('[data-kpi="ventas_hoy_conteo"]');
                texto(conteo, (datos.ventas_hoy.conteo || 0) + (datos.ventas_hoy.conteo === 1 ? ' venta' : ' ventas'));
            }
            var ticket = document.querySelector('[data-kpi="ticket_promedio"]');
            if (ticket && typeof datos.ticket_promedio !== 'undefined') {
                texto(ticket, CIG.formatoMoneda(datos.ticket_promedio, monedaSemana));
            }
            texto(document.querySelector('[data-kpi="pedidos_activos"]'), String(datos.pedidos_activos || 0));
            texto(document.querySelector('[data-kpi="reservas_hoy"]'), String(datos.reservas_hoy || 0));
            texto(document.querySelector('[data-kpi="productos_bajo_stock"]'), String(datos.productos_bajo_stock || 0));
            texto(document.querySelector('[data-kpi="clientes_total"]'), String(datos.clientes_total || 0));
            pintarInsigniaCaja(Boolean(datos.caja_abierta));

            datosSemana = Array.isArray(datos.ventas_semana) ? datos.ventas_semana : [];
            if (datos.ventas_hoy && datos.ventas_hoy.moneda) {
                monedaSemana = datos.ventas_hoy.moneda;
            }
            pintarTablaSemana();
            dibujarGrafica();
        }

        function restaurarTarjetas() {
            var tarjetas = document.querySelectorAll('.tarjeta-kpi');
            for (var i = 0; i < tarjetas.length; i++) {
                var vacio = tarjetas[i].querySelector('.kpi-vacio');
                var valor = tarjetas[i].querySelector('.kpi-valor');
                var detalle = tarjetas[i].querySelector('.kpi-detalle');
                if (vacio) {
                    vacio.classList.add('oculto');
                }
                if (valor) {
                    valor.classList.remove('oculto');
                }
                if (detalle) {
                    detalle.classList.remove('oculto');
                }
            }
        }

        function cargarKpis() {
            var boton = document.getElementById('btn-actualizar-kpis');
            CIG.botonCargando(boton, true, 'Actualizando...');
            CIG.fetch(CIG.url('/api/dashboard/kpis')).then(function (respuesta) {
                restaurarTarjetas();
                pintarKpis(respuesta.data || {});
            }).catch(function () {
                marcarSinDatos();
            }).then(function () {
                CIG.botonCargando(boton, false);
            });
        }

        var botonActualizar = document.getElementById('btn-actualizar-kpis');
        if (botonActualizar) {
            botonActualizar.addEventListener('click', cargarKpis);
        }

        // Fallback: sin canvas se muestra la tabla con los mismos datos.
        if (canvas && !canvas.getContext) {
            if (canvas.parentNode) {
                canvas.classList.add('oculto');
            }
            if (envolturaTabla) {
                envolturaTabla.classList.remove('oculto');
            }
        } else if (canvas && !canvas.getContext('2d')) {
            canvas.classList.add('oculto');
            if (envolturaTabla) {
                envolturaTabla.classList.remove('oculto');
            }
        }

        window.addEventListener('resize', CIG.debounce(dibujarGrafica, 200));
        document.addEventListener('cig:tema', dibujarGrafica);
        cargarKpis();
    });
})();
</script>
