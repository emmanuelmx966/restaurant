/*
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

/*
 * Logica de la pantalla de cocina (views/pages/kds.php).
 * - GET /api/pedidos?por_pagina=... : pedidos activos con sus items (detalle).
 * - POST /api/pedidos/{id}/transicion {estado}: maquina de transiciones
 *   (PENDIENTE -> EN_PREPARACION -> LISTO_PARA_RECOGER -> EN_CAMINO (solo
 *   DOMICILIO) -> ENTREGADO).
 *
 * La columna EN_CAMINO solo se muestra cuando hay pedidos DOMICILIO activos.
 * El rol llega en #kds-raiz[data-rol]: COCINA solo ve botones hasta
 * LISTO_PARA_RECOGER (regla del PedidosService); ADMIN/GERENTE/CAJERO ademas
 * pueden marcar EN_CAMINO y ENTREGADO.
 */
(function () {
    'use strict';

    /* Intervalo de auto-refresco de la UI (ms). Valor de presentacion: la
     * consulta es una lectura liviana del listado de pedidos activos. */
    var INTERVALO_REFRESCO_MS = 15000;

    /* Actualizacion del contador de minutos transcurridos (ms). */
    var INTERVALO_MINUTOS_MS = 30000;

    var ESTADOS = ['PENDIENTE', 'EN_PREPARACION', 'LISTO_PARA_RECOGER', 'EN_CAMINO'];
    var ETIQUETAS_MODALIDAD = { LOCAL: 'Salón', RECOGER: 'Recoger', DOMICILIO: 'Domicilio' };

    var rol = '';
    var canalFiltro = '';
    var pedidos = [];      // pedido activo con items
    var temporizador = null;
    var cargando = false;

    function $(id) {
        return document.getElementById(id);
    }

    function nodo(elemento, clases, texto) {
        var n = document.createElement(elemento);
        if (clases) {
            n.className = clases;
        }
        if (texto !== undefined && texto !== null) {
            n.textContent = texto;
        }
        return n;
    }

    /* ------------------------- carga ------------------------- */

    function cargar() {
        if (cargando) {
            return;
        }
        cargando = true;
        // Sin ?estado=: trae todos los estados y la UI reparte por columna.
        // por_pagina alto para cubrir el turno completo de cocina.
        CIG.fetch(CIG.url('/api/pedidos?por_pagina=100'), { silencioso: true })
            .then(function (respuesta) {
                pedidos = respuesta.data || [];
                pintar();
                $('kds-actualizado').textContent = 'Actualizado ' + horaActual();
            })
            .catch(function () {
                CIG.toast('No fue posible actualizar los pedidos.', 'error');
            })
            .then(function () {
                cargando = false;
            });
    }

    function horaActual() {
        var d = new Date();
        var p = function (n) {
            return (n < 10 ? '0' : '') + n;
        };
        return p(d.getHours()) + ':' + p(d.getMinutes()) + ':' + p(d.getSeconds());
    }

    /* ------------------------- pintado ------------------------- */

    function pedidosVisibles() {
        var visibles = [];
        for (var i = 0; i < pedidos.length; i++) {
            if (ESTADOS.indexOf(pedidos[i].estado) === -1) {
                continue;
            }
            if (canalFiltro !== '' && String(pedidos[i].canal) !== canalFiltro) {
                continue;
            }
            visibles.push(pedidos[i]);
        }
        // Mas antiguos primero dentro de cada columna.
        visibles.sort(function (a, b) {
            return String(a.creado_en || '').localeCompare(String(b.creado_en || ''));
        });
        return visibles;
    }

    function pintar() {
        var visibles = pedidosVisibles();
        var porEstado = {};
        var hayDomicilio = false;

        for (var e = 0; e < ESTADOS.length; e++) {
            porEstado[ESTADOS[e]] = [];
        }
        for (var i = 0; i < visibles.length; i++) {
            porEstado[visibles[i].estado].push(visibles[i]);
            if (visibles[i].modalidad === 'DOMICILIO') {
                hayDomicilio = true;
            }
        }

        // Columna EN_CAMINO: solo si hay pedidos a domicilio activos.
        var seccionCamino = document.querySelector('.kds-columna[data-estado="EN_CAMINO"]');
        var mostrarCamino = hayDomicilio && (porEstado.EN_CAMINO.length > 0 || porEstado.LISTO_PARA_RECOGER.length > 0);
        seccionCamino.classList.toggle('oculto', !mostrarCamino);
        seccionCamino.hidden = !mostrarCamino;

        for (var estado in porEstado) {
            if (!Object.prototype.hasOwnProperty.call(porEstado, estado)) {
                continue;
            }
            var contenedor = document.querySelector('[data-tarjetas="' + estado + '"]');
            var vacio = document.querySelector('[data-vacio="' + estado + '"]');
            var conteo = document.querySelector('[data-conteo="' + estado + '"]');
            if (!contenedor) {
                continue;
            }
            contenedor.innerHTML = '';
            var lista = porEstado[estado];
            for (var k = 0; k < lista.length; k++) {
                contenedor.appendChild(tarjetaPedido(lista[k]));
            }
            if (vacio) {
                vacio.classList.toggle('oculto', lista.length > 0);
            }
            if (conteo) {
                conteo.textContent = String(lista.length);
            }
        }

        $('kds-vacio-global').classList.toggle('oculto', visibles.length > 0);
    }

    function parseFecha(valor) {
        if (!valor) {
            return null;
        }
        var t = Date.parse(String(valor).replace(' ', 'T'));
        return isNaN(t) ? null : new Date(t);
    }

    function minutosTranscurridos(pedido) {
        var creado = parseFecha(pedido.creado_en);
        if (creado === null) {
            return null;
        }
        return Math.max(0, Math.floor((Date.now() - creado.getTime()) / 60000));
    }

    function estaRetrasado(pedido) {
        if (pedido.hora_programada === null || pedido.hora_programada === undefined
            || pedido.hora_programada === '') {
            return false;
        }
        var programada = parseFecha(pedido.hora_programada);
        return programada !== null && programada.getTime() < Date.now();
    }

    function formatoHora(valor) {
        var fecha = parseFecha(valor);
        if (fecha === null) {
            return String(valor || '');
        }
        var p = function (n) {
            return (n < 10 ? '0' : '') + n;
        };
        return p(fecha.getHours()) + ':' + p(fecha.getMinutes());
    }

    function tarjetaPedido(pedido) {
        var tarjeta = nodo('article', 'kds-pedido');
        tarjeta.dataset.modalidad = String(pedido.modalidad || '');
        tarjeta.dataset.id = String(pedido.id);

        var cabecera = nodo('div', 'kds-pedido-cabecera');
        cabecera.appendChild(nodo('p', 'kds-pedido-numero',
            '#' + (pedido.numero_pedido !== undefined ? pedido.numero_pedido : '')));
        var insignias = nodo('span', 'kds-pedido-insignias');
        insignias.appendChild(nodo('span', 'insignia insignia-info', String(pedido.canal || '')));
        insignias.appendChild(nodo('span', 'insignia insignia-neutral',
            ETIQUETAS_MODALIDAD[pedido.modalidad] || String(pedido.modalidad || '')));
        cabecera.appendChild(insignias);
        tarjeta.appendChild(cabecera);

        var meta = nodo('p', 'kds-pedido-meta', (pedido.nombre_cliente || ''));
        if (pedido.modalidad === 'DOMICILIO' && pedido.direccion_entrega) {
            meta.textContent += ' - ' + pedido.direccion_entrega;
        }
        tarjeta.appendChild(meta);

        // Hora programada (con RETRASADO) + hora de creado + tiempo transcurrido.
        var horas = nodo('p', 'kds-pedido-hora');
        if (pedido.hora_programada) {
            horas.appendChild(nodo('span', '',
                'Programado ' + formatoHora(pedido.hora_programada)));
            if (estaRetrasado(pedido)) {
                horas.appendChild(nodo('span', 'insignia insignia-error kds-retrasado', 'Retrasado'));
            }
        }
        horas.appendChild(nodo('span', '', 'Creado ' + formatoHora(pedido.creado_en)));
        var minutos = minutosTranscurridos(pedido);
        if (minutos !== null) {
            horas.appendChild(nodo('span', 'kds-minutos', 'Transcurridos ' + minutos + ' min'));
        }
        tarjeta.appendChild(horas);

        var items = nodo('ul', 'kds-items');
        var listaItems = pedido.items || [];
        for (var i = 0; i < listaItems.length; i++) {
            var li = nodo('li');
            li.appendChild(nodo('strong', '', (listaItems[i].cantidad || 1) + ' x '
                + (listaItems[i].nombre_producto || '')));
            if (listaItems[i].notas) {
                li.appendChild(nodo('span', 'kds-item-notas', ' - ' + listaItems[i].notas));
            }
            items.appendChild(li);
        }
        tarjeta.appendChild(items);

        if (pedido.instrucciones_especiales) {
            tarjeta.appendChild(nodo('p', 'kds-instrucciones',
                'Instrucciones: ' + pedido.instrucciones_especiales));
        }

        var acciones = nodo('div', 'kds-acciones-pedido');
        var botones = botonesPara(pedido);
        for (var b = 0; b < botones.length; b++) {
            acciones.appendChild(botonTransicion(pedido, botones[b][0], botones[b][1], botones[b][2]));
        }
        tarjeta.appendChild(acciones);

        return tarjeta;
    }

    /** [estadoDestino, etiqueta, clase] segun estado actual y rol. */
    function botonesPara(pedido) {
        var botones = [];
        var cocina = rol === 'COCINA';
        var entrega = rol === 'ADMIN' || rol === 'GERENTE' || rol === 'CAJERO';
        if (pedido.estado === 'PENDIENTE') {
            botones.push(['EN_PREPARACION', 'Comenzar', 'btn-primario']);
        } else if (pedido.estado === 'EN_PREPARACION') {
            botones.push(['LISTO_PARA_RECOGER', 'Marcar listo', 'btn-exito']);
        } else if (pedido.estado === 'LISTO_PARA_RECOGER') {
            if (pedido.modalidad === 'DOMICILIO' && !cocina) {
                botones.push(['EN_CAMINO', 'En camino', 'btn-secundario']);
            }
            if (entrega) {
                botones.push(['ENTREGADO', 'Entregado', 'btn-exito']);
            }
        } else if (pedido.estado === 'EN_CAMINO' && entrega) {
            botones.push(['ENTREGADO', 'Entregado', 'btn-exito']);
        }
        return botones;
    }

    function botonTransicion(pedido, estadoDestino, etiqueta, clase) {
        var boton = nodo('button', 'btn btn-sm ' + clase, etiqueta);
        boton.type = 'button';
        boton.addEventListener('click', function () {
            boton.disabled = true;
            CIG.fetch(CIG.url('/api/pedidos/' + encodeURIComponent(String(pedido.id)) + '/transicion'), {
                metodo: 'POST',
                body: { estado: estadoDestino }
            }).then(function () {
                CIG.toast('Pedido #' + pedido.numero_pedido + ': ' + etiqueta.toLowerCase() + '.', 'exito');
                cargar();
            }).catch(function () {
                boton.disabled = false;
                /* el toast de error lo emite CIG.fetch */
            });
        });
        return boton;
    }

    /** Refresca solo los contadores de minutos (sin consulta HTTP). */
    function refrescarMinutos() {
        var tarjetas = document.querySelectorAll('.kds-pedido[data-id]');
        for (var i = 0; i < tarjetas.length; i++) {
            var id = tarjetas[i].dataset.id;
            var pedido = null;
            for (var k = 0; k < pedidos.length; k++) {
                if (String(pedidos[k].id) === id) {
                    pedido = pedidos[k];
                }
            }
            var span = tarjetas[i].querySelector('.kds-minutos');
            if (pedido && span) {
                var minutos = minutosTranscurridos(pedido);
                if (minutos !== null) {
                    span.textContent = 'Transcurridos ' + minutos + ' min';
                }
            }
        }
    }

    /* ------------------------- arranque ------------------------- */

    function iniciar() {
        if (!window.CIG) {
            return;
        }
        var raiz = $('kds-raiz');
        rol = raiz ? String(raiz.dataset.rol || '') : '';

        $('kds-actualizar').addEventListener('click', cargar);

        var canales = document.querySelectorAll('.kds-canal');
        for (var i = 0; i < canales.length; i++) {
            canales[i].addEventListener('click', function () {
                canalFiltro = this.dataset.canal || '';
                for (var j = 0; j < canales.length; j++) {
                    canales[j].setAttribute('aria-pressed', canales[j] === this ? 'true' : 'false');
                }
                pintar();
            });
        }

        cargar();
        temporizador = window.setInterval(cargar, INTERVALO_REFRESCO_MS);
        window.setInterval(refrescarMinutos, INTERVALO_MINUTOS_MS);

        // Al volver a la pestaña, refrescar de inmediato si el ciclo ya paso.
        document.addEventListener('visibilitychange', function () {
            if (document.visibilityState === 'visible') {
                cargar();
            }
        });
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', iniciar);
    } else {
        iniciar();
    }
})();
