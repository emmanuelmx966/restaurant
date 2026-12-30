/*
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

/*
 * Motor CRUD declarativo de las páginas de gestión (vanilla, sobre window.CIG).
 * CIG.crud(montaje, config): tabla con filtros, paginación, modal de formulario,
 * acciones Editar/Eliminar/extraídas y errores 422 por campo.
 * CIG.tablaDatos(montaje, columnas, filas): tabla de solo lectura.
 */
(function () {
    'use strict';

    var contadorInstancias = 0;

    /* Estilos mínimos de las barras del motor (el resto son clases de app.css). */
    function inyectarEstilos() {
        if (document.getElementById('cig-crud-estilos')) {
            return;
        }
        var estilo = document.createElement('style');
        estilo.id = 'cig-crud-estilos';
        estilo.textContent = ''
            + '.crud-barra{display:flex;gap:12px;flex-wrap:wrap;align-items:flex-end;margin-bottom:12px}'
            + '.crud-filtros{display:flex;gap:12px;flex-wrap:wrap;align-items:flex-end;flex:1;min-width:0}'
            + '.crud-filtros .campo{flex:1;min-width:150px;margin:0}'
            + '.crud-barra .campo{margin:0}'
            + '.crud-tabs{display:flex;gap:8px;flex-wrap:wrap;margin-bottom:16px}'
            + '.tabla-acciones-botones{display:flex;gap:6px;justify-content:flex-end;flex-wrap:wrap}';
        document.head.appendChild(estilo);
    }
    inyectarEstilos();

    function escapeHtml(texto) {
        var div = document.createElement('div');
        div.textContent = String(texto === null || texto === undefined ? '' : texto);
        return div.innerHTML;
    }

    function esVacio(valor) {
        return valor === null || valor === undefined || String(valor).trim() === '';
    }

    function valorFila(fila, clave) {
        var partes = String(clave).split('.');
        var actual = fila;
        for (var i = 0; i < partes.length; i++) {
            if (actual === null || actual === undefined) {
                return null;
            }
            actual = actual[partes[i]];
        }
        return actual;
    }

    /** Normaliza 'YYYY-MM-DD HH:MM:SS' al valor que espera un input date/datetime-local. */
    function valorParaInput(tipo, valor) {
        if (valor === null || valor === undefined) {
            return '';
        }
        var texto = String(valor).replace(' ', 'T');
        if (tipo === 'fecha') {
            return texto.slice(0, 10);
        }
        if (tipo === 'datetime-local') {
            return texto.slice(0, 16);
        }
        return String(valor);
    }

    CIG.formatoFecha = function (valor) {
        if (esVacio(valor)) {
            return '--';
        }
        var fecha = new Date(String(valor).replace(' ', 'T'));
        if (isNaN(fecha.getTime())) {
            return String(valor);
        }
        return fecha.toLocaleDateString('es-MX', { year: 'numeric', month: '2-digit', day: '2-digit' });
    };

    CIG.formatoFechaHora = function (valor) {
        if (esVacio(valor)) {
            return '--';
        }
        var fecha = new Date(String(valor).replace(' ', 'T'));
        if (isNaN(fecha.getTime())) {
            return String(valor);
        }
        return fecha.toLocaleString('es-MX', {
            year: 'numeric', month: '2-digit', day: '2-digit', hour: '2-digit', minute: '2-digit'
        });
    };

    var VARIANTES_INSIGNIA = ['exito', 'error', 'advertencia', 'info', 'neutral'];

    /** Construye el nodo (span con texto o insignia) para una celda según el formato. */
    function nodoCelda(formato, valor, variantes) {
        if (formato === 'insignia') {
            var texto = esVacio(valor) ? '--' : String(valor);
            var tipo = variantes && variantes[texto] ? variantes[texto] : 'neutral';
            if (VARIANTES_INSIGNIA.indexOf(tipo) === -1) {
                tipo = 'neutral';
            }
            var insignia = document.createElement('span');
            insignia.className = 'insignia insignia-' + tipo;
            insignia.textContent = texto;
            return insignia;
        }
        if (formato === 'moneda') {
            return document.createTextNode(CIG.formatoMoneda(valor));
        }
        if (formato === 'fecha') {
            return document.createTextNode(CIG.formatoFecha(valor));
        }
        if (formato === 'fecha_hora') {
            return document.createTextNode(CIG.formatoFechaHora(valor));
        }
        if (formato === 'numero') {
            return document.createTextNode(esVacio(valor) ? '0' : String(valor));
        }
        if (formato === 'booleano') {
            return document.createTextNode(valor ? 'Sí' : 'No');
        }
        return document.createTextNode(esVacio(valor) ? '--' : String(valor));
    }

    /** Encabezado thead a partir de la configuración de columnas. */
    function construirEncabezado(tabla, columnas, conAcciones, tituloAcciones) {
        var thead = document.createElement('thead');
        var tr = document.createElement('tr');
        for (var i = 0; i < columnas.length; i++) {
            var th = document.createElement('th');
            th.setAttribute('scope', 'col');
            if (columnas[i].alinear === 'derecha') {
                th.className = 'alineacion-derecha';
            }
            th.textContent = columnas[i].etiqueta;
            tr.appendChild(th);
        }
        if (conAcciones) {
            var thAcc = document.createElement('th');
            thAcc.setAttribute('scope', 'col');
            thAcc.className = 'tabla-acciones alineacion-derecha';
            thAcc.textContent = tituloAcciones || 'Acciones';
            tr.appendChild(thAcc);
        }
        thead.appendChild(tr);
        tabla.appendChild(thead);
    }

    function filaVacia(tbody, columnas, conAcciones, mensaje) {
        var tr = document.createElement('tr');
        var td = document.createElement('td');
        td.colSpan = String(columnas.length + (conAcciones ? 1 : 0));
        var vacio = document.createElement('div');
        vacio.className = 'estado-vacio';
        vacio.innerHTML = '<svg class="icono icono-grande" viewBox="0 0 24 24" width="24" height="24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false"><circle cx="10.5" cy="10.5" r="6.5"/><path d="M15.3 15.3 21 21"/></svg>';
        var p = document.createElement('p');
        p.textContent = mensaje;
        vacio.appendChild(p);
        td.appendChild(vacio);
        tr.appendChild(td);
        tbody.appendChild(tr);
    }

    function nodoCargando(tbody, columnas, conAcciones, mensaje) {
        var tr = document.createElement('tr');
        var td = document.createElement('td');
        td.colSpan = String(columnas.length + (conAcciones ? 1 : 0));
        var carga = document.createElement('div');
        carga.className = 'estado-vacio';
        var giro = document.createElement('span');
        giro.className = 'cargando';
        giro.setAttribute('aria-hidden', 'true');
        var p = document.createElement('p');
        p.textContent = mensaje || 'Cargando...';
        carga.appendChild(giro);
        carga.appendChild(p);
        td.appendChild(carga);
        tr.appendChild(td);
        tbody.appendChild(tr);
    }

    /* ============================ Motor CRUD ============================ */

    /**
     * @param {Element|string} montaje  Contenedor (o selector) donde montar la tabla.
     * @param {Object} config  Configuración declarativa.
     * @return {{refrescar: Function}} instancia con refrescar().
     */
    CIG.crud = function (montaje, config) {
        var raiz = typeof montaje === 'string' ? document.querySelector(montaje) : montaje;
        if (!raiz) {
            return { refrescar: function () {} };
        }
        contadorInstancias += 1;
        var sufijo = 'crud' + contadorInstancias;

        var columnas = config.columnas || [];
        var filtros = config.filtros || [];
        var formulario = config.formulario || [];
        var acciones = config.acciones || [];
        var tieneAcciones = Boolean(config.actualizar || config.eliminar || acciones.length > 0);

        var estado = { pagina: 1, total: 0, paginas: 1 };
        var editandoId = null;

        /* ---------- estructura base ---------- */
        raiz.classList.add('crud');
        var barra = document.createElement('div');
        barra.className = 'tarjeta tarjeta-cuerpo crud-barra';

        var envoltura = document.createElement('div');
        envoltura.className = 'tabla-envoltura';
        var tabla = document.createElement('table');
        tabla.className = 'tabla';
        var caption = document.createElement('caption');
        caption.className = 'sr-only';
        caption.textContent = config.etiquetaTabla || 'Listado de registros';
        tabla.appendChild(caption);
        var thead = document.createElement('thead');
        var tbody = document.createElement('tbody');
        construirEncabezado(tabla, columnas, tieneAcciones, config.tituloAcciones);
        tabla.appendChild(tbody);
        envoltura.appendChild(tabla);

        var paginacion = document.createElement('nav');
        paginacion.className = 'paginacion';
        paginacion.setAttribute('aria-label', 'Paginación de resultados');

        var formFiltros = null;
        if (filtros.length > 0) {
            formFiltros = document.createElement('form');
            formFiltros.className = 'crud-filtros';
            formFiltros.setAttribute('role', 'search');
            for (var i = 0; i < filtros.length; i++) {
                formFiltros.appendChild(crearControlFiltro(filtros[i]));
            }
            var btnAplicar = document.createElement('button');
            btnAplicar.type = 'submit';
            btnAplicar.className = 'btn btn-secundario btn-sm';
            btnAplicar.textContent = 'Aplicar';
            formFiltros.appendChild(btnAplicar);
            barra.appendChild(formFiltros);
        }
        if (config.crear) {
            var btnNuevo = document.createElement('button');
            btnNuevo.type = 'button';
            btnNuevo.className = 'btn btn-primario';
            btnNuevo.textContent = config.textoNuevo || 'Nuevo';
            btnNuevo.addEventListener('click', function () {
                abrirFormulario(null);
            });
            barra.appendChild(btnNuevo);
        }
        raiz.appendChild(barra);
        raiz.appendChild(envoltura);
        raiz.appendChild(paginacion);

        function crearControlFiltro(filtro) {
            var campo = document.createElement('div');
            campo.className = 'campo';
            var id = sufijo + '-filtro-' + filtro.nombre;
            var label = document.createElement('label');
            label.className = 'campo-etiqueta';
            label.setAttribute('for', id);
            label.textContent = filtro.etiqueta;
            campo.appendChild(label);
            var control;
            if (filtro.tipo === 'select') {
                control = document.createElement('select');
                control.className = 'control';
                if (filtro.placeholder) {
                    var opcional = document.createElement('option');
                    opcional.value = '';
                    opcional.textContent = filtro.placeholder;
                    control.appendChild(opcional);
                }
                var opciones = typeof filtro.opciones === 'function' ? filtro.opciones() : (filtro.opciones || []);
                for (var j = 0; j < opciones.length; j++) {
                    var opcion = document.createElement('option');
                    opcion.value = String(opciones[j].valor);
                    opcion.textContent = opciones[j].etiqueta;
                    control.appendChild(opcion);
                }
            } else {
                control = document.createElement('input');
                control.type = 'text';
                control.className = 'control';
                if (filtro.placeholder) {
                    control.placeholder = filtro.placeholder;
                }
            }
            control.id = id;
            control.name = filtro.nombre;
            campo.appendChild(control);
            return campo;
        }

        /* ---------- carga del listado ---------- */
        function cargar() {
            nodoCargando(tbody, columnas, tieneAcciones, 'Cargando registros...');
            var base = typeof config.endpoint === 'function' ? config.endpoint() : config.endpoint;
            var url = CIG.url(base) + construirQuery();
            CIG.fetch(url, { silencioso: true }).then(function (respuesta) {
                var filas = respuesta && Array.isArray(respuesta.data) ? respuesta.data : [];
                if (respuesta && typeof respuesta.total !== 'undefined') {
                    estado.total = parseInt(respuesta.total, 10) || 0;
                    estado.pagina = parseInt(respuesta.pagina, 10) || 1;
                    estado.paginas = Math.max(1, Math.ceil(estado.total / (parseInt(respuesta.por_pagina, 10) || estado.total || 1)));
                } else {
                    estado.total = filas.length;
                    estado.pagina = 1;
                    estado.paginas = 1;
                }
                pintar(filas);
            }).catch(function (error) {
                tbody.innerHTML = '';
                filaVacia(tbody, columnas, tieneAcciones, error && error.error ? error.error : 'No fue posible cargar los datos.');
                pintarPaginacion();
            });
        }

        function construirQuery() {
            var partes = ['pagina=' + estado.pagina];
            if (formFiltros) {
                var controles = formFiltros.querySelectorAll('input, select');
                for (var i = 0; i < controles.length; i++) {
                    var valor = controles[i].value;
                    if (String(valor).trim() !== '') {
                        partes.push(encodeURIComponent(controles[i].name) + '=' + encodeURIComponent(valor));
                    }
                }
            }
            return '?' + partes.join('&');
        }

        function pintar(filas) {
            tbody.innerHTML = '';
            if (!filas || filas.length === 0) {
                filaVacia(tbody, columnas, tieneAcciones, config.textoVacio || 'Sin registros para mostrar.');
                pintarPaginacion();
                return;
            }
            for (var i = 0; i < filas.length; i++) {
                tbody.appendChild(crearFila(filas[i]));
            }
            pintarPaginacion();
        }

        function crearFila(fila) {
            var tr = document.createElement('tr');
            for (var i = 0; i < columnas.length; i++) {
                var td = document.createElement('td');
                if (columnas[i].alinear === 'derecha') {
                    td.className = 'alineacion-derecha';
                }
                var valor = valorFila(fila, columnas[i].clave);
                td.appendChild(nodoCelda(columnas[i].formato || 'texto', valor, columnas[i].variantes));
                if (typeof config.alCargar === 'function') {
                    config.alCargar(fila, td, columnas[i]);
                }
                tr.appendChild(td);
            }
            if (tieneAcciones) {
                var tdAcc = document.createElement('td');
                tdAcc.className = 'tabla-acciones alineacion-derecha';
                var accionesDiv = document.createElement('div');
                accionesDiv.className = 'tabla-acciones-botones';
                for (var j = 0; j < acciones.length; j++) {
                    accionesDiv.appendChild(crearBotonAccion(acciones[j], fila));
                }
                if (config.actualizar) {
                    var btnEditar = document.createElement('button');
                    btnEditar.type = 'button';
                    btnEditar.className = 'btn-icono btn-fantasma';
                    btnEditar.title = 'Editar';
                    btnEditar.setAttribute('aria-label', 'Editar ' + nombreDe(fila));
                    btnEditar.innerHTML = '<svg class="icono icono-chica" viewBox="0 0 24 24" width="24" height="24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false"><path d="M12.5 20.5H21"/><path d="M16.5 3.5a2.12 2.12 0 0 1 3 3L7 19l-4 1 1-4z"/></svg>';
                    btnEditar.addEventListener('click', (function (f) {
                        return function () {
                            abrirFormulario(f);
                        };
                    })(fila));
                    accionesDiv.appendChild(btnEditar);
                }
                if (config.eliminar) {
                    var btnBorrar = document.createElement('button');
                    btnBorrar.type = 'button';
                    btnBorrar.className = 'btn-icono btn-fantasma';
                    btnBorrar.title = 'Eliminar';
                    btnBorrar.setAttribute('aria-label', 'Eliminar ' + nombreDe(fila));
                    btnBorrar.innerHTML = '<svg class="icono icono-chica" viewBox="0 0 24 24" width="24" height="24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false"><path d="M4 7h16"/><path d="M9.5 7V4.5A1.5 1.5 0 0 1 11 3h2a1.5 1.5 0 0 1 1.5 1.5V7"/><path d="M6.5 7l1 12.5a1.5 1.5 0 0 0 1.5 1.4h6a1.5 1.5 0 0 0 1.5-1.4l1-12.5"/><path d="M10 11v6"/><path d="M14 11v6"/></svg>';
                    btnBorrar.addEventListener('click', (function (f) {
                        return function () {
                            eliminarRegistro(f);
                        };
                    })(fila));
                    accionesDiv.appendChild(btnBorrar);
                }
                tdAcc.appendChild(accionesDiv);
                tr.appendChild(tdAcc);
            }
            return tr;
        }

        function crearBotonAccion(accion, fila) {
            var boton = document.createElement('button');
            boton.type = 'button';
            boton.className = accion.clase || 'btn btn-secundario btn-sm';
            boton.textContent = accion.etiqueta;
            if (typeof accion.visible === 'function' && !accion.visible(fila)) {
                boton.hidden = true;
            }
            boton.addEventListener('click', (function (f) {
                return function () {
                    accion.alClick(f, function () {
                        cargar();
                    });
                };
            })(fila));
            return boton;
        }

        function nombreDe(fila) {
            if (typeof config.nombreRegistro === 'function') {
                return config.nombreRegistro(fila);
            }
            return String(valorFila(fila, 'nombre') || valorFila(fila, 'id') || '');
        }

        function pintarPaginacion() {
            paginacion.innerHTML = '';
            if (estado.paginas <= 1 && estado.total === 0) {
                return;
            }
            var info = document.createElement('p');
            info.className = 'paginacion-info texto-chico';
            info.textContent = 'Página ' + estado.pagina + ' de ' + estado.paginas + ' — total ' + estado.total;
            paginacion.appendChild(info);
            var lista = document.createElement('ul');
            lista.className = 'paginacion-lista';

            var liPrev = document.createElement('li');
            var btnPrev = document.createElement('button');
            btnPrev.type = 'button';
            btnPrev.className = 'paginacion-enlace';
            btnPrev.textContent = 'Anterior';
            btnPrev.disabled = estado.pagina <= 1;
            btnPrev.addEventListener('click', function () {
                if (estado.pagina > 1) {
                    estado.pagina -= 1;
                    cargar();
                }
            });
            liPrev.appendChild(btnPrev);
            lista.appendChild(liPrev);

            var liSig = document.createElement('li');
            var btnSig = document.createElement('button');
            btnSig.type = 'button';
            btnSig.className = 'paginacion-enlace';
            btnSig.textContent = 'Siguiente';
            btnSig.disabled = estado.pagina >= estado.paginas;
            btnSig.addEventListener('click', function () {
                if (estado.pagina < estado.paginas) {
                    estado.pagina += 1;
                    cargar();
                }
            });
            liSig.appendChild(btnSig);
            lista.appendChild(liSig);
            paginacion.appendChild(lista);
        }

        /* ---------- eliminación ---------- */
        function eliminarRegistro(fila) {
            var nombre = nombreDe(fila);
            var mensaje = '¿Eliminar ' + (config.etiquetaRegistro || 'el registro') + ' "' + nombre + '"?';
            CIG.confirmar(mensaje).then(function (ok) {
                if (!ok) {
                    return;
                }
                var url = CIG.url(config.eliminar.replace('{id}', encodeURIComponent(String(fila.id))));
                CIG.fetch(url, { metodo: 'DELETE' }).then(function (respuesta) {
                    CIG.toast(respuesta && respuesta.mensaje ? respuesta.mensaje : 'Registro eliminado.', 'exito');
                    cargar();
                }).catch(function () {
                    /* CIG.fetch ya mostró el toast de error. */
                });
            });
        }

        /* ---------- modal de formulario ---------- */
        var modal = null;
        var form = null;
        var campos = {};

        function construirModal() {
            modal = document.createElement('div');
            modal.className = 'modal';
            modal.setAttribute('data-modal', sufijo + '-modal');
            modal.hidden = true;
            var fondo = document.createElement('div');
            fondo.className = 'modal-fondo';
            fondo.setAttribute('data-cerrar-modal', '');
            var dialogo = document.createElement('div');
            dialogo.className = 'modal-dialogo modal-lg';
            dialogo.setAttribute('role', 'dialog');
            dialogo.setAttribute('aria-modal', 'true');
            dialogo.setAttribute('aria-labelledby', sufijo + '-titulo');
            var encabezado = document.createElement('header');
            encabezado.className = 'modal-encabezado';
            var titulo = document.createElement('h2');
            titulo.className = 'modal-titulo';
            titulo.id = sufijo + '-titulo';
            var btnCerrar = document.createElement('button');
            btnCerrar.type = 'button';
            btnCerrar.className = 'btn-icono btn-fantasma';
            btnCerrar.setAttribute('data-cerrar-modal', '');
            btnCerrar.setAttribute('aria-label', 'Cerrar ventana');
            btnCerrar.innerHTML = '<svg class="icono" viewBox="0 0 24 24" width="24" height="24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false"><path d="M6 6l12 12"/><path d="M18 6 6 18"/></svg>';
            encabezado.appendChild(titulo);
            encabezado.appendChild(btnCerrar);

            form = document.createElement('form');
            form.noValidate = true;
            var cuerpo = document.createElement('div');
            cuerpo.className = 'modal-cuerpo';
            var rejilla = document.createElement('div');
            rejilla.className = 'grid-2';
            campos = {};
            for (var i = 0; i < formulario.length; i++) {
                var par = crearCampo(formulario[i]);
                rejilla.appendChild(par.envoltura);
                campos[formulario[i].nombre] = par;
            }
            cuerpo.appendChild(rejilla);
            var pie = document.createElement('footer');
            pie.className = 'modal-acciones';
            var btnCancelar = document.createElement('button');
            btnCancelar.type = 'button';
            btnCancelar.className = 'btn btn-secundario';
            btnCancelar.setAttribute('data-cerrar-modal', '');
            btnCancelar.textContent = 'Cancelar';
            var btnGuardar = document.createElement('button');
            btnGuardar.type = 'submit';
            btnGuardar.className = 'btn btn-primario';
            btnGuardar.textContent = 'Guardar';
            pie.appendChild(btnCancelar);
            pie.appendChild(btnGuardar);

            form.appendChild(cuerpo);
            form.appendChild(pie);
            dialogo.appendChild(encabezado);
            dialogo.appendChild(form);
            modal.appendChild(fondo);
            modal.appendChild(dialogo);
            (document.getElementById('contenedor-modales') || document.body).appendChild(modal);

            form.addEventListener('submit', function (evento) {
                evento.preventDefault();
                guardar();
            });
        }

        function crearCampo(def) {
            var envoltura = document.createElement('div');
            envoltura.className = 'campo';
            var id = sufijo + '-campo-' + def.nombre;
            var control;

            if (def.tipo === 'checkbox') {
                var labelCheck = document.createElement('label');
                labelCheck.className = 'campo-etiqueta';
                labelCheck.setAttribute('for', id);
                control = document.createElement('input');
                control.type = 'checkbox';
                control.id = id;
                control.name = def.nombre;
                control.className = 'control';
                labelCheck.appendChild(control);
                var texto = document.createElement('span');
                texto.textContent = ' ' + def.etiqueta + (def.obligatorio ? ' *' : '');
                labelCheck.appendChild(texto);
                envoltura.appendChild(labelCheck);
            } else {
                var label = document.createElement('label');
                label.className = 'campo-etiqueta';
                label.setAttribute('for', id);
                label.textContent = def.etiqueta + (def.obligatorio ? ' *' : '');
                envoltura.appendChild(label);

                if (def.tipo === 'textarea') {
                    control = document.createElement('textarea');
                    control.rows = def.filas || 3;
                } else if (def.tipo === 'select') {
                    control = document.createElement('select');
                } else {
                    control = document.createElement('input');
                    control.type = def.tipo === 'numero' ? 'number' : (def.tipo === 'moneda' ? 'text' : (def.tipo === 'fecha' ? 'date' : (def.tipo === 'datetime-local' ? 'datetime-local' : (def.tipo === 'password' ? 'password' : 'text'))));
                }
                control.id = id;
                control.name = def.nombre;
                control.className = 'control';
                if (def.min !== undefined) {
                    control.min = String(def.min);
                }
                if (def.max !== undefined) {
                    control.max = String(def.max);
                }
                if (def.paso) {
                    control.step = String(def.paso);
                }
                if (def.ayuda) {
                    control.setAttribute('aria-describedby', id + '-ayuda');
                }
                envoltura.appendChild(control);
            }
            if (def.ayuda) {
                var ayuda = document.createElement('p');
                ayuda.className = 'ayuda';
                ayuda.id = id + '-ayuda';
                ayuda.textContent = def.ayuda;
                envoltura.appendChild(ayuda);
            }
            var error = document.createElement('p');
            error.className = 'campo-error';
            error.id = id + '-error';
            error.hidden = true;
            envoltura.appendChild(error);
            return { envoltura: envoltura, control: control, definicion: def, error: error };
        }

        function abrirFormulario(fila) {
            if (!modal) {
                construirModal();
            }
            editandoId = fila ? String(fila.id) : null;
            modal.querySelector('.modal-titulo').textContent = fila
                ? ('Editar ' + (config.etiquetaRegistro || 'registro') + ': ' + nombreDe(fila))
                : (config.textoNuevo || 'Nuevo ' + (config.etiquetaRegistro || 'registro'));
            limpiarErrores();
            for (var i = 0; i < formulario.length; i++) {
                var def = formulario[i];
                var par = campos[def.nombre];
                var control = par.control;
                if (typeof def.opciones === 'function' && control.tagName === 'SELECT') {
                    llenarSelect(control, def.opciones(), def.placeholder);
                }
                if (def.tipo === 'checkbox') {
                    control.checked = fila ? Boolean(valorFila(fila, def.nombre)) : Boolean(def.valorDefecto);
                } else if (def.tipo === 'select') {
                    control.value = fila ? String(valorFila(fila, def.nombre) || '') : String(def.valorDefecto || '');
                } else {
                    control.value = fila ? valorParaInput(def.tipo, valorFila(fila, def.nombre)) : (def.valorDefecto || '');
                }
                if (def.soloCrear && editandoId !== null) {
                    control.disabled = true;
                } else {
                    control.disabled = false;
                }
            }
            CIG.modal.abrir(sufijo + '-modal');
            var primero = form.querySelector('input:not([type="checkbox"]), select, textarea');
            if (primero) {
                primero.focus();
            }
            if (typeof config.alAbrirModal === 'function') {
                config.alAbrirModal(fila, form, campos);
            }
        }

        function llenarSelect(select, opciones, placeholder) {
            select.innerHTML = '';
            if (placeholder !== undefined) {
                var vacia = document.createElement('option');
                vacia.value = '';
                vacia.textContent = placeholder;
                select.appendChild(vacia);
            }
            for (var i = 0; i < opciones.length; i++) {
                var opcion = document.createElement('option');
                opcion.value = String(opciones[i].valor);
                opcion.textContent = opciones[i].etiqueta;
                select.appendChild(opcion);
            }
        }

        function limpiarErrores() {
            for (var nombre in campos) {
                if (Object.prototype.hasOwnProperty.call(campos, nombre)) {
                    var par = campos[nombre];
                    par.error.hidden = true;
                    par.error.textContent = '';
                    if (par.control.classList) {
                        par.control.classList.remove('error-input');
                    }
                }
            }
        }

        function mostrarErrores(errores) {
            for (var campo in errores) {
                if (!Object.prototype.hasOwnProperty.call(errores, campo)) {
                    continue;
                }
                var par = campos[campo];
                var mensajes = errores[campo];
                var texto = Array.isArray(mensajes) ? mensajes.join(' ') : String(mensajes);
                if (par) {
                    par.error.textContent = texto;
                    par.error.hidden = false;
                    par.control.classList.add('error-input');
                } else {
                    CIG.toast(texto, 'error');
                }
            }
        }

        function guardar() {
            var cuerpo = {};
            for (var i = 0; i < formulario.length; i++) {
                var def = formulario[i];
                if (def.soloCrear && editandoId !== null) {
                    continue;
                }
                var control = campos[def.nombre].control;
                if (def.tipo === 'checkbox') {
                    cuerpo[def.nombre] = control.checked;
                } else {
                    if (def.omitirSiVacio && editandoId !== null && String(control.value).trim() === '') {
                        continue;
                    }
                    cuerpo[def.nombre] = control.value;
                }
            }
            var boton = form.querySelector('button[type="submit"]');
            CIG.botonCargando(boton, true, 'Guardando...');
            var promesa;
            if (editandoId !== null) {
                promesa = CIG.fetch(CIG.url(config.actualizar.replace('{id}', encodeURIComponent(editandoId))), {
                    metodo: 'PUT', body: cuerpo
                });
            } else {
                promesa = CIG.fetch(CIG.url(config.crear), { metodo: 'POST', body: cuerpo });
            }
            promesa.then(function (respuesta) {
                CIG.botonCargando(boton, false);
                CIG.modal.cerrar(sufijo + '-modal');
                CIG.toast(respuesta && respuesta.mensaje ? respuesta.mensaje : 'Registro guardado.', 'exito');
                if (typeof config.trasGuardar === 'function') {
                    config.trasGuardar(editandoId, cuerpo);
                }
                cargar();
            }).catch(function (error) {
                CIG.botonCargando(boton, false);
                if (error && error.status === 422 && error.detalles && error.detalles.errors) {
                    mostrarErrores(error.detalles.errors);
                }
                /* CIG.fetch ya mostró el toast con el mensaje general. */
            });
        }

        /* ---------- filtros ---------- */
        if (formFiltros) {
            formFiltros.addEventListener('submit', function (evento) {
                evento.preventDefault();
                estado.pagina = 1;
                cargar();
            });
        }

        cargar();
        return { refrescar: cargar };
    };

    /* ======================= Tabla de solo lectura ======================= */

    /**
     * Tabla de datos sin CRUD ( páginas que solo muestran información ).
     * @param {Element|string} montaje  Contenedor o selector.
     * @param {Array} columnas  [{clave, etiqueta, formato, variantes, alinear}]
     * @param {Array} filas     Filas de datos.
     */
    CIG.tablaDatos = function (montaje, columnas, filas) {
        var raiz = typeof montaje === 'string' ? document.querySelector(montaje) : montaje;
        if (!raiz) {
            return;
        }
        raiz.innerHTML = '';
        var envoltura = document.createElement('div');
        envoltura.className = 'tabla-envoltura';
        var tabla = document.createElement('table');
        tabla.className = 'tabla';
        var thead = document.createElement('thead');
        var tr = document.createElement('tr');
        for (var i = 0; i < columnas.length; i++) {
            var th = document.createElement('th');
            th.setAttribute('scope', 'col');
            if (columnas[i].alinear === 'derecha') {
                th.className = 'alineacion-derecha';
            }
            th.textContent = columnas[i].etiqueta;
            tr.appendChild(th);
        }
        thead.appendChild(tr);
        tabla.appendChild(thead);
        var tbody = document.createElement('tbody');
        if (!filas || filas.length === 0) {
            filaVacia(tbody, columnas, false, 'Sin datos para mostrar.');
        } else {
            for (var j = 0; j < filas.length; j++) {
                var trFila = document.createElement('tr');
                for (var k = 0; k < columnas.length; k++) {
                    var td = document.createElement('td');
                    if (columnas[k].alinear === 'derecha') {
                        td.className = 'alineacion-derecha';
                    }
                    td.appendChild(nodoCelda(columnas[k].formato || 'texto', valorFila(filas[j], columnas[k].clave), columnas[k].variantes));
                    trFila.appendChild(td);
                }
                tbody.appendChild(trFila);
            }
        }
        tabla.appendChild(tbody);
        envoltura.appendChild(tabla);
        raiz.appendChild(envoltura);
    };
})();
