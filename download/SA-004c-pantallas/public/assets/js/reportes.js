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
 * Logica de la pantalla de reportes (views/pages/reportes.php). Endpoints:
 * - GET  /api/reportes/tipos   catalogo {tipo, nombre, descripcion, formatos, parametros}
 * - POST /api/reportes         {tipo, formato, parametros}
 * - GET  /api/reportes         paginado {data, total, pagina, por_pagina}
 * - GET  /api/reportes/{id}    detalle (parametros + hash completo)
 * - GET  /api/reportes/{id}/descargar  (blob; hash de integridad en X-Integrity-SHA256)
 */
(function () {
    'use strict';

    var POR_PAGINA = 20;

    var tipos = [];          // catalogo de /api/reportes/tipos
    var tipoActual = null;   // definicion del tipo seleccionado
    var pagina = 1;
    var total = 0;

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

    /* ------------------------- tipos de reporte ------------------------- */

    function cargarTipos() {
        var select = $('reportes-tipo');
        var filtro = $('reportes-filtro-tipo');
        if (!select && !filtro) {
            return;
        }
        CIG.fetch(CIG.url('/api/reportes/tipos')).then(function (respuesta) {
            tipos = respuesta.data || [];
            if (select) {
                select.innerHTML = '';
                var opcionVacia = nodo('option', '', 'Seleccione un tipo');
                opcionVacia.value = '';
                select.appendChild(opcionVacia);
                for (var i = 0; i < tipos.length; i++) {
                    var opcion = nodo('option', '', tipos[i].nombre || tipos[i].tipo);
                    opcion.value = String(tipos[i].tipo);
                    select.appendChild(opcion);
                }
            }
            if (filtro) {
                for (var f = 0; f < tipos.length; f++) {
                    var opcionFiltro = nodo('option', '', (tipos[f].nombre || tipos[f].tipo));
                    opcionFiltro.value = String(tipos[f].tipo);
                    filtro.appendChild(opcionFiltro);
                }
            }
        }).catch(function () {
            if (select) {
                select.innerHTML = '';
                var error = nodo('option', '', 'No fue posible cargar los tipos');
                error.value = '';
                select.appendChild(error);
            }
        });
    }

    function seleccionarTipo(tipoValor) {
        tipoActual = null;
        for (var i = 0; i < tipos.length; i++) {
            if (String(tipos[i].tipo) === tipoValor) {
                tipoActual = tipos[i];
            }
        }
        $('reportes-tipo-descripcion').textContent = tipoActual ? (tipoActual.descripcion || '') : '';
        pintarParametros();
        pintarFormatos();
    }

    function pintarParametros() {
        var contenedor = $('reportes-parametros');
        contenedor.innerHTML = '';
        if (!tipoActual) {
            return;
        }
        var parametros = tipoActual.parametros || [];
        for (var i = 0; i < parametros.length; i++) {
            contenedor.appendChild(campoParametro(parametros[i]));
        }
    }

    function campoParametro(definicion) {
        var nombre = String(definicion.nombre);
        var campo = nodo('div', 'campo');
        var id = 'reportes-param-' + nombre;

        var etiqueta = document.createElement('label');
        etiqueta.className = 'campo-etiqueta';
        etiqueta.htmlFor = id;
        etiqueta.textContent = definicion.etiqueta || nombre;
        if (definicion.obligatorio) {
            etiqueta.appendChild(nodo('span', 'etiqueta-obligatoria', ' *'));
        }
        campo.appendChild(etiqueta);

        var input;
        if (definicion.tipo === 'date') {
            input = document.createElement('input');
            input.type = 'date';
        } else if (definicion.tipo === 'integer') {
            input = document.createElement('input');
            input.type = 'number';
            input.step = '1';
        } else {
            input = document.createElement('input');
            input.type = 'text';
        }
        input.className = 'control';
        input.id = id;
        input.dataset.nombre = nombre;
        input.dataset.tipoParametro = String(definicion.tipo || 'string');
        input.dataset.obligatorio = definicion.obligatorio ? '1' : '0';
        if (definicion.defecto !== undefined && definicion.defecto !== null && definicion.defecto !== '') {
            input.value = String(definicion.defecto);
        }
        campo.appendChild(input);
        return campo;
    }

    function pintarFormatos() {
        var contenedor = $('reportes-formatos');
        contenedor.innerHTML = '';
        var formatos = tipoActual ? (tipoActual.formatos || []) : [];
        for (var i = 0; i < formatos.length; i++) {
            var etiqueta = nodo('label', 'tema-opcion');
            var input = document.createElement('input');
            input.type = 'radio';
            input.name = 'reportes-formato';
            input.value = String(formatos[i]);
            if (i === 0) {
                input.checked = true;
            }
            etiqueta.appendChild(input);
            etiqueta.appendChild(nodo('span', 'tema-opcion-texto', String(formatos[i])));
            contenedor.appendChild(etiqueta);
        }
        $('reportes-generar').disabled = !tipoActual;
    }

    function generar() {
        var boton = $('reportes-generar');
        var parametros = {};
        var valido = true;

        var entradas = $('reportes-parametros').querySelectorAll('input[data-nombre]');
        for (var i = 0; i < entradas.length; i++) {
            var valor = entradas[i].value.trim();
            if (entradas[i].dataset.obligatorio === '1' && valor === '') {
                entradas[i].classList.add('error-input');
                valido = false;
                continue;
            }
            entradas[i].classList.remove('error-input');
            if (valor === '') {
                continue;
            }
            if (entradas[i].dataset.tipoParametro === 'integer') {
                if (!/^-?\d+$/.test(valor)) {
                    entradas[i].classList.add('error-input');
                    valido = false;
                    continue;
                }
                parametros[entradas[i].dataset.nombre] = parseInt(valor, 10);
            } else {
                parametros[entradas[i].dataset.nombre] = valor;
            }
        }
        if (!valido) {
            CIG.toast('Revise los parámetros marcados.', 'error');
            return;
        }

        var formato = '';
        var radios = document.querySelectorAll('input[name="reportes-formato"]');
        for (var r = 0; r < radios.length; r++) {
            if (radios[r].checked) {
                formato = radios[r].value;
            }
        }

        CIG.botonCargando(boton, true, 'Generando...');
        CIG.fetch(CIG.url('/api/reportes'), {
            metodo: 'POST',
            body: { tipo: tipoActual.tipo, formato: formato, parametros: parametros }
        }).then(function () {
            CIG.toast('Reporte generado correctamente.', 'exito');
            pagina = 1;
            cargarHistorial();
        }).catch(function () {
            /* toast automatico de CIG.fetch */
        }).then(function () {
            CIG.botonCargando(boton, false);
        });
    }

    /* ------------------------- historial ------------------------- */

    function cargarHistorial() {
        var cuerpo = $('reportes-cuerpo');
        cuerpo.innerHTML = '';
        var filaCarga = nodo('tr');
        var celda = nodo('td', '', '');
        celda.colSpan = 6;
        var vacio = nodo('div', 'estado-vacio');
        vacio.appendChild(nodo('span', 'cargando'));
        vacio.appendChild(nodo('p', '', 'Cargando historial...'));
        celda.appendChild(vacio);
        filaCarga.appendChild(celda);
        cuerpo.appendChild(filaCarga);

        var url = CIG.url('/api/reportes') + '?pagina=' + pagina + '&por_pagina=' + POR_PAGINA;
        var filtro = $('reportes-filtro-tipo').value;
        if (filtro !== '') {
            url += '&tipo=' + encodeURIComponent(filtro);
        }
        CIG.fetch(url, { silencioso: true }).then(function (respuesta) {
            total = respuesta.total || 0;
            pintarHistorial(respuesta.data || []);
        }).catch(function () {
            cuerpo.innerHTML = '';
            cuerpo.appendChild(filaVacia('No fue posible cargar el historial.'));
        });
    }

    function filaVacia(texto) {
        var fila = nodo('tr');
        var celda = nodo('td');
        celda.colSpan = 6;
        var vacio = nodo('div', 'estado-vacio');
        vacio.appendChild(nodo('p', '', texto));
        celda.appendChild(vacio);
        fila.appendChild(celda);
        return fila;
    }

    function insigniaEstado(estado) {
        var tipo = 'neutral';
        if (estado === 'COMPLETADO') {
            tipo = 'exito';
        } else if (estado === 'FALLIDO') {
            tipo = 'error';
        }
        return nodo('span', 'insignia insignia-' + tipo, String(estado || ''));
    }

    function nombreTipo(tipo) {
        for (var i = 0; i < tipos.length; i++) {
            if (String(tipos[i].tipo) === String(tipo)) {
                return tipos[i].nombre || tipos[i].tipo;
            }
        }
        return String(tipo || '');
    }

    function pintarHistorial(filas) {
        var cuerpo = $('reportes-cuerpo');
        cuerpo.innerHTML = '';
        if (filas.length === 0) {
            cuerpo.appendChild(filaVacia('Sin reportes generados todavía.'));
        }
        for (var i = 0; i < filas.length; i++) {
            cuerpo.appendChild(filaReporte(filas[i]));
        }
        pintarPaginacion();
    }

    function filaReporte(fila) {
        var tr = nodo('tr');
        tr.dataset.id = String(fila.id || '');

        var celdaFecha = nodo('td', 'texto-chico', String(fila.fecha_generado || ''));
        var celdaTipo = nodo('td', '', nombreTipo(fila.tipo));
        var celdaFormato = nodo('td', '', String(fila.formato || ''));
        var celdaEstado = nodo('td', '', '');
        celdaEstado.appendChild(insigniaEstado(fila.estado));

        var celdaHash = nodo('td', '');
        var hash = String(fila.hash_integridad || '');
        if (hash !== '') {
            var recorte = nodo('span', 'reportes-hash', hash.substring(0, 16) + '...');
            recorte.title = hash;
            celdaHash.appendChild(recorte);
        } else {
            celdaHash.appendChild(nodo('span', 'texto-suave texto-chico', 'No disponible'));
        }

        var celdaAcciones = nodo('td', 'tabla-acciones');
        var botones = nodo('div', 'tabla-acciones-botones');
        if (fila.estado === 'COMPLETADO') {
            var btnDescargar = nodo('button', 'btn btn-sm btn-secundario', 'Descargar');
            btnDescargar.type = 'button';
            btnDescargar.addEventListener('click', function () {
                descargar(String(fila.id));
            });
            botones.appendChild(btnDescargar);
        }
        var btnDetalle = nodo('button', 'btn btn-sm btn-fantasma', 'Detalle');
        btnDetalle.type = 'button';
        btnDetalle.addEventListener('click', function () {
            abrirDetalle(String(fila.id));
        });
        botones.appendChild(btnDetalle);
        celdaAcciones.appendChild(botones);

        tr.appendChild(celdaFecha);
        tr.appendChild(celdaTipo);
        tr.appendChild(celdaFormato);
        tr.appendChild(celdaEstado);
        tr.appendChild(celdaHash);
        tr.appendChild(celdaAcciones);
        return tr;
    }

    function pintarPaginacion() {
        var nav = $('reportes-paginacion');
        nav.innerHTML = '';
        var totalPaginas = Math.max(1, Math.ceil(total / POR_PAGINA));
        var info = nodo('p', 'paginacion-info texto-chico',
            'Página ' + pagina + ' de ' + totalPaginas + ' (' + total + ' registros)');
        nav.appendChild(info);

        var lista = nodo('ul', 'paginacion-lista');
        function enlace(destino, etiqueta, deshabilitado) {
            var li = nodo('li');
            var enlaceNodo;
            if (destino === pagina || deshabilitado) {
                enlaceNodo = nodo('span', 'paginacion-enlace paginacion-deshabilitada', etiqueta);
            } else if (destino === pagina) {
                enlaceNodo = nodo('span', 'paginacion-enlace paginacion-actual', etiqueta);
            } else {
                enlaceNodo = nodo('a', 'paginacion-enlace', etiqueta);
                enlaceNodo.href = '#';
                enlaceNodo.addEventListener('click', function (evento) {
                    evento.preventDefault();
                    pagina = destino;
                    cargarHistorial();
                });
            }
            li.appendChild(enlaceNodo);
            return li;
        }
        lista.appendChild(enlace(pagina - 1, 'Anterior', pagina <= 1));
        // Ventana de 5 numeros centrada en la pagina actual.
        var inicio = Math.max(1, pagina - 2);
        var fin = Math.min(totalPaginas, inicio + 4);
        for (var p = inicio; p <= fin; p++) {
            lista.appendChild(enlace(p, String(p), false));
        }
        lista.appendChild(enlace(pagina + 1, 'Siguiente', pagina >= totalPaginas));
        nav.appendChild(lista);
    }

    /* ------------------------- descarga y detalle ------------------------- */

    function nombreDesdeDisposition(valor) {
        if (!valor) {
            return '';
        }
        var coincidencia = /filename="?([^";]+)"?/i.exec(valor);
        return coincidencia ? coincidencia[1] : '';
    }

    function descargar(id) {
        // fetch nativo (blob): CIG.fetch parsea JSON y aqui se espera binario.
        fetch(CIG.url('/api/reportes/' + encodeURIComponent(id) + '/descargar'), {
            credentials: 'same-origin',
            headers: { 'X-CSRF-Token': CIG.csrfToken() }
        }).then(function (respuesta) {
            if (!respuesta.ok) {
                throw new Error('Error ' + respuesta.status);
            }
            var hash = respuesta.headers.get('X-Integrity-SHA256') || '';
            var nombre = nombreDesdeDisposition(respuesta.headers.get('Content-Disposition'));
            return respuesta.blob().then(function (blob) {
                return { blob: blob, nombre: nombre, hash: hash };
            });
        }).then(function (datos) {
            var url = URL.createObjectURL(datos.blob);
            var enlace = document.createElement('a');
            enlace.href = url;
            enlace.download = datos.nombre !== '' ? datos.nombre : 'reporte';
            document.body.appendChild(enlace);
            enlace.click();
            document.body.removeChild(enlace);
            window.setTimeout(function () {
                URL.revokeObjectURL(url);
            }, 5000);
            if (datos.hash !== '') {
                CIG.toast('Integridad SHA-256: ' + datos.hash, 'aviso');
            }
        }).catch(function () {
            CIG.toast('No fue posible descargar el reporte.', 'error');
        });
    }

    function abrirDetalle(id) {
        var cuerpo = $('reportes-detalle-cuerpo');
        cuerpo.innerHTML = '';
        cuerpo.appendChild(nodo('p', '', 'Cargando detalle...'));
        CIG.fetch(CIG.url('/api/reportes/' + encodeURIComponent(id))).then(function (respuesta) {
            var fila = respuesta.data || {};
            cuerpo.innerHTML = '';

            var lista = nodo('dl', 'listado-datos');
            function dato(etiqueta, valor) {
                var par = nodo('div', 'listado-dato');
                par.appendChild(nodo('dt', '', etiqueta));
                par.appendChild(nodo('dd', '', valor));
                lista.appendChild(par);
            }
            dato('Fecha de generación', String(fila.fecha_generado || ''));
            dato('Tipo', nombreTipo(fila.tipo));
            dato('Formato', String(fila.formato || ''));
            dato('Estado', String(fila.estado || ''));

            var parametros = fila.parametros;
            if (typeof parametros === 'string' && parametros !== '') {
                try {
                    parametros = JSON.parse(parametros);
                } catch (e) {
                    parametros = { entrada: parametros };
                }
            }
            if (parametros && typeof parametros === 'object') {
                for (var clave in parametros) {
                    if (Object.prototype.hasOwnProperty.call(parametros, clave)) {
                        dato('Parámetro: ' + clave, String(parametros[clave]));
                    }
                }
            }
            dato('Hash de integridad', String(fila.hash_integridad || 'No disponible'));
            if (fila.error) {
                dato('Error', String(fila.error));
            }
            cuerpo.appendChild(lista);
            CIG.modal.abrir('reportes-detalle');
        }).catch(function () {
            cuerpo.innerHTML = '';
            cuerpo.appendChild(nodo('p', '', 'No fue posible cargar el detalle.'));
            CIG.modal.abrir('reportes-detalle');
        });
    }

    /* ------------------------- arranque ------------------------- */

    function iniciar() {
        if (!window.CIG) {
            return;
        }
        var selectTipo = $('reportes-tipo');
        if (selectTipo) {
            selectTipo.addEventListener('change', function () {
                seleccionarTipo(this.value);
            });
            $('reportes-generar').addEventListener('click', generar);
        }
        $('reportes-filtro-tipo').addEventListener('change', function () {
            pagina = 1;
            cargarHistorial();
        });

        cargarTipos();
        cargarHistorial();
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', iniciar);
    } else {
        iniciar();
    }
})();
