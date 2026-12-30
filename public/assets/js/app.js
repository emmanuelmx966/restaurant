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
 * Nucleo JS del sistema (vanilla, sin frameworks). Unica variable global: window.CIG.
 * Expone: csrfToken, fetch, toast, confirmar, modal, cambiarTema, formatoMoneda,
 * debounce, botonCargando, url.
 */
(function () {
    'use strict';

    var NOMBRE_STORAGE_TEMA = 'cig-tema';
    var CIG = {};

    /* ------------------------- utilidades internas ------------------------- */

    function escapeHtml(texto) {
        var div = document.createElement('div');
        div.textContent = String(texto === null || texto === undefined ? '' : texto);
        return div.innerHTML;
    }

    function valorMeta(nombre) {
        var meta = document.querySelector('meta[name="' + nombre + '"]');
        return meta ? (meta.getAttribute('content') || '') : '';
    }

    function selectorSeguro(valor) {
        return String(valor).replace(/\\/g, '\\\\').replace(/"/g, '\\"');
    }

    /* Trazos SVG propios (mismo estilo que views/components/iconos.php)
     * para los elementos que crea el JS (toasts y confirmacion). */
    var TRAZOS_JS = {
        exito: '<circle cx="12" cy="12" r="9"/><path d="M8 12.5l2.7 2.7 5.3-6"/>',
        error: '<circle cx="12" cy="12" r="9"/><path d="M9 9l6 6"/><path d="M15 9l-6 6"/>',
        alerta: '<path d="M12 3.8 2.6 19.6a1 1 0 0 0 .9 1.5h17a1 1 0 0 0 .9-1.5z"/><path d="M12 9.5V14"/><path d="M12 17.2v.01"/>',
        cerrar: '<path d="M6 6l12 12"/><path d="M18 6 6 18"/>'
    };

    function svgIcono(nombre, clase) {
        return '<svg class="icono ' + (clase || 'icono-chica') + '" viewBox="0 0 24 24" width="24" height="24"'
            + ' fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"'
            + ' stroke-linejoin="round" aria-hidden="true" focusable="false">'
            + (TRAZOS_JS[nombre] || TRAZOS_JS.alerta) + '</svg>';
    }

    function dispararEvento(nombre, detalle) {
        try {
            document.dispatchEvent(new CustomEvent(nombre, { detail: detalle || null }));
        } catch (e) {
            /* Navegadores sin CustomEvent constructor: se omite el evento. */
        }
    }

    /* ------------------------- URL y CSRF ------------------------- */

    /** Token CSRF de la sesion (meta del head). */
    CIG.csrfToken = function () {
        return valorMeta('csrf-token');
    };

    /** Resuelve una ruta del sistema contra la URL base configurada. */
    CIG.url = function (ruta) {
        var base = valorMeta('base-url') || '/';
        return base.replace(/\/+$/, '') + '/' + String(ruta || '').replace(/^\/+/, '');
    };

    /* ------------------------- Toasts ------------------------- */

    function contenedorToasts() {
        var contenedor = document.querySelector('.toast-contenedor');
        if (!contenedor) {
            contenedor = document.createElement('div');
            contenedor.className = 'toast-contenedor';
            contenedor.setAttribute('aria-live', 'polite');
            document.body.appendChild(contenedor);
        }
        return contenedor;
    }

    /**
     * Muestra una notificacion temporal (auto-cierre a los 4 segundos).
     * @param {string} mensaje Texto visible.
     * @param {string} tipo 'exito' | 'error' | 'aviso'.
     */
    CIG.toast = function (mensaje, tipo) {
        var t = (tipo === 'error' || tipo === 'aviso') ? tipo : 'exito';
        var contenedor = contenedorToasts();
        var toast = document.createElement('div');
        toast.className = 'toast toast-' + t;

        var icono = document.createElement('span');
        icono.className = 'toast-icono';
        icono.innerHTML = svgIcono(t === 'exito' ? 'exito' : t, 'icono-chica');

        var texto = document.createElement('p');
        texto.textContent = String(mensaje || '');

        var botonCerrar = document.createElement('button');
        botonCerrar.type = 'button';
        botonCerrar.className = 'toast-boton-cerrar';
        botonCerrar.setAttribute('aria-label', 'Cerrar notificacion');
        botonCerrar.innerHTML = svgIcono('cerrar', 'icono-chica');

        toast.appendChild(icono);
        toast.appendChild(texto);
        toast.appendChild(botonCerrar);
        contenedor.appendChild(toast);

        var temporizador = window.setTimeout(cerrar, 4000);

        function cerrar() {
            window.clearTimeout(temporizador);
            if (toast.parentNode) {
                toast.classList.add('toast-cerrando');
                window.setTimeout(function () {
                    if (toast.parentNode) {
                        toast.parentNode.removeChild(toast);
                    }
                }, 260);
            }
        }

        botonCerrar.addEventListener('click', cerrar);
        return toast;
    };

    /* ------------------------- Fetch con CSRF y errores ------------------------- */

    /**
     * Wrapper de fetch: agrega X-CSRF-Token, JSON cuando hay body, parsea la
     * respuesta y lanza {status, error, detalles} cuando !ok (con toast
     * automatico salvo opciones.silencioso). Red caida: toast 'Error de conexion'.
     *
     * @param {string} url Ruta absoluta o relativa.
     * @param {Object} opciones { metodo, body (objeto|string), silencioso, headers }
     */
    CIG.fetch = function (url, opciones) {
        opciones = opciones || {};
        var metodo = String(
            opciones.metodo || opciones.method || (opciones.body !== undefined && opciones.body !== null ? 'POST' : 'GET')
        ).toUpperCase();

        var cabeceras = {};
        var propias = opciones.headers || {};
        for (var clave in propias) {
            if (Object.prototype.hasOwnProperty.call(propias, clave)) {
                cabeceras[clave] = propias[clave];
            }
        }
        var token = CIG.csrfToken();
        if (token) {
            cabeceras['X-CSRF-Token'] = token;
        }

        var cuerpo = null;
        if (opciones.body !== undefined && opciones.body !== null) {
            if (typeof opciones.body === 'string') {
                cuerpo = opciones.body;
            } else {
                cabeceras['Content-Type'] = 'application/json';
                cuerpo = JSON.stringify(opciones.body);
            }
        }

        var config = { method: metodo, headers: cabeceras, credentials: 'same-origin' };
        if (metodo !== 'GET' && metodo !== 'HEAD') {
            config.body = cuerpo;
        }

        return fetch(url, config).then(function (respuesta) {
            return respuesta.text().then(function (texto) {
                var json = null;
                if (texto !== '') {
                    try {
                        json = JSON.parse(texto);
                    } catch (e) {
                        json = null;
                    }
                }
                if (!respuesta.ok) {
                    var mensaje = (json && json.error) ? json.error : 'Error ' + respuesta.status;
                    var error = new Error(mensaje);
                    error.status = respuesta.status;
                    error.error = mensaje;
                    error.detalles = json ? json.detalles : null;
                    if (!opciones.silencioso) {
                        CIG.toast(mensaje, 'error');
                    }
                    throw error;
                }
                return json === null ? {} : json;
            });
        }, function () {
            var error = new Error('Error de conexion');
            error.status = 0;
            error.error = 'Error de conexion';
            error.detalles = null;
            if (!opciones.silencioso) {
                CIG.toast('Error de conexion', 'error');
            }
            throw error;
        });
    };

    /* ------------------------- Confirmacion accesible ------------------------- */

    /**
     * Dialogo de confirmacion. Promise<boolean>: true al aceptar, false al
     * cancelar (Escape o clic fuera). Enter confirma.
     *
     * @param {string} mensaje Texto de la pregunta.
     * @param {Object} opciones { titulo, textoAceptar, textoCancelar, claseAceptar }
     */
    CIG.confirmar = function (mensaje, opciones) {
        opciones = opciones || {};
        return new Promise(function (resolver) {
            var focoPrevio = document.activeElement;

            var nodo = document.createElement('div');
            nodo.className = 'modal modal-abierto';
            nodo.innerHTML =
                '<div class="modal-fondo"></div>'
                + '<div class="modal-dialogo modal-sm" role="dialog" aria-modal="true" aria-labelledby="cig-confirmar-titulo">'
                + '<header class="modal-encabezado"><h2 class="modal-titulo" id="cig-confirmar-titulo">'
                + escapeHtml(opciones.titulo || 'Confirmar accion')
                + '</h2></header>'
                + '<div class="modal-cuerpo"><p class="modal-mensaje">' + escapeHtml(mensaje) + '</p></div>'
                + '<footer class="modal-acciones">'
                + '<button type="button" class="btn btn-secundario" data-cig-rol="cancelar">'
                + escapeHtml(opciones.textoCancelar || 'Cancelar') + '</button>'
                + '<button type="button" class="btn ' + (opciones.claseAceptar || 'btn-peligro') + '" data-cig-rol="aceptar">'
                + escapeHtml(opciones.textoAceptar || 'Aceptar') + '</button>'
                + '</footer></div>';

            var contenedor = document.getElementById('contenedor-modales') || document.body;
            contenedor.appendChild(nodo);

            var btnAceptar = nodo.querySelector('[data-cig-rol="aceptar"]');
            var btnCancelar = nodo.querySelector('[data-cig-rol="cancelar"]');
            var fondo = nodo.querySelector('.modal-fondo');

            document.body.classList.add('sin-scroll');
            btnAceptar.focus();

            function finalizar(resultado) {
                document.removeEventListener('keydown', alTeclar, true);
                document.body.classList.remove('sin-scroll');
                if (nodo.parentNode) {
                    nodo.parentNode.removeChild(nodo);
                }
                if (focoPrevio && typeof focoPrevio.focus === 'function') {
                    try {
                        focoPrevio.focus();
                    } catch (e) {
                        /* elemento ya no enfocable */
                    }
                }
                resolver(resultado);
            }

            function alTeclar(evento) {
                if (evento.key === 'Escape') {
                    evento.preventDefault();
                    finalizar(false);
                    return;
                }
                if (evento.key === 'Enter' && evento.target !== btnCancelar) {
                    evento.preventDefault();
                    finalizar(true);
                    return;
                }
                if (evento.key === 'Tab') {
                    var focos = [btnCancelar, btnAceptar];
                    var primero = focos[0];
                    var ultimo = focos[focos.length - 1];
                    if (evento.shiftKey && document.activeElement === primero) {
                        evento.preventDefault();
                        ultimo.focus();
                    } else if (!evento.shiftKey && document.activeElement === ultimo) {
                        evento.preventDefault();
                        primero.focus();
                    }
                }
            }

            document.addEventListener('keydown', alTeclar, true);
            btnAceptar.addEventListener('click', function () {
                finalizar(true);
            });
            btnCancelar.addEventListener('click', function () {
                finalizar(false);
            });
            fondo.addEventListener('click', function () {
                finalizar(false);
            });
        });
    };

    /* ------------------------- Gestion de modales estaticos ------------------------- */

    var modalesAbiertos = [];

    function dialogoDe(modal) {
        return modal ? modal.querySelector('.modal-dialogo') : null;
    }

    function focosEnDialogo(dialogo) {
        if (!dialogo) {
            return [];
        }
        var candidatos = dialogo.querySelectorAll(
            'a[href], button:not([disabled]), input:not([disabled]), select:not([disabled]),'
            + ' textarea:not([disabled]), [tabindex]:not([tabindex="-1"])'
        );
        var visibles = [];
        for (var i = 0; i < candidatos.length; i++) {
            if (candidatos[i].offsetParent !== null || candidatos[i] === document.activeElement) {
                visibles.push(candidatos[i]);
            }
        }
        return visibles;
    }

    /**
     * Gestion de modales estaticos (.modal[data-modal]).
     * CIG.modal.abrir('identificador') / CIG.modal.cerrar('identificador').
     */
    CIG.modal = {
        abrir: function (id) {
            var modal = document.querySelector('.modal[data-modal="' + selectorSeguro(id) + '"]');
            if (!modal) {
                return false;
            }
            if (modal.classList.contains('modal-abierto')) {
                return true;
            }
            var focoPrevio = document.activeElement;
            modal.dataset.focoPrevio = focoPrevio && focoPrevio.id ? '#' + focoPrevio.id : '';
            modal.hidden = false;
            modal.classList.add('modal-abierto');
            document.body.classList.add('sin-scroll');
            modalesAbiertos.push(modal);

            var dialogo = dialogoDe(modal);
            if (dialogo && !dialogo.hasAttribute('tabindex')) {
                dialogo.setAttribute('tabindex', '-1');
            }
            var focos = focosEnDialogo(dialogo);
            var destino = focos.length > 0 ? focos[0] : dialogo;
            if (destino) {
                destino.focus();
            }
            return true;
        },

        cerrar: function (idOElemento) {
            var modal = typeof idOElemento === 'string'
                ? document.querySelector('.modal[data-modal="' + selectorSeguro(idOElemento) + '"]')
                : idOElemento;
            if (!modal || !modal.classList.contains('modal-abierto')) {
                return false;
            }
            modal.classList.remove('modal-abierto');
            modal.hidden = true;
            modalesAbiertos = modalesAbiertos.filter(function (m) {
                return m !== modal;
            });
            if (modalesAbiertos.length === 0) {
                document.body.classList.remove('sin-scroll');
            }
            var selectorPrevio = modal.dataset.focoPrevio;
            if (selectorPrevio) {
                var previo = document.querySelector(selectorPrevio);
                if (previo) {
                    previo.focus();
                }
            }
            return true;
        }
    };

    function iniciarModales() {
        document.addEventListener('click', function (evento) {
            if (!evento.target || !evento.target.closest) {
                return;
            }
            var cerrador = evento.target.closest('[data-cerrar-modal]');
            if (cerrador) {
                var modalPorBoton = cerrador.closest('.modal');
                if (modalPorBoton) {
                    evento.preventDefault();
                    CIG.modal.cerrar(modalPorBoton);
                }
                return;
            }
            if (evento.target.classList.contains('modal-fondo')) {
                var modalPorFondo = evento.target.closest('.modal');
                if (modalPorFondo) {
                    CIG.modal.cerrar(modalPorFondo);
                }
            }
        });

        document.addEventListener('keydown', function (evento) {
            if (modalesAbiertos.length === 0) {
                return;
            }
            var superior = modalesAbiertos[modalesAbiertos.length - 1];
            if (evento.key === 'Escape') {
                evento.preventDefault();
                CIG.modal.cerrar(superior);
                return;
            }
            if (evento.key === 'Tab') {
                var focos = focosEnDialogo(dialogoDe(superior));
                if (focos.length === 0) {
                    return;
                }
                var primero = focos[0];
                var ultimo = focos[focos.length - 1];
                if (evento.shiftKey && document.activeElement === primero) {
                    evento.preventDefault();
                    ultimo.focus();
                } else if (!evento.shiftKey && document.activeElement === ultimo) {
                    evento.preventDefault();
                    primero.focus();
                }
            }
        });
    }

    /* ------------------------- Tema visual ------------------------- */

    function enlaceTema() {
        return document.getElementById('hoja-tema');
    }

    function temaActual() {
        return document.documentElement.getAttribute('data-tema') || 'theme-light';
    }

    function temasConocidos() {
        var opciones = document.querySelectorAll('#selector-tema option');
        var lista = [];
        for (var i = 0; i < opciones.length; i++) {
            lista.push(opciones[i].value);
        }
        return lista;
    }

    function esTemaValido(nombre) {
        var lista = temasConocidos();
        if (lista.length > 0) {
            return lista.indexOf(nombre) !== -1;
        }
        return /^theme-[a-z0-9-]+$/.test(String(nombre));
    }

    function aplicarHojaTema(nombre) {
        var enlace = enlaceTema();
        if (!enlace) {
            return;
        }
        try {
            var url = new URL(enlace.href, window.location.href);
            url.pathname = url.pathname.replace(/[^/]*$/, encodeURIComponent(nombre) + '.css');
            enlace.href = url.href;
        } catch (e) {
            enlace.href = enlace.href.replace(/[^/]*(\?|$)/, encodeURIComponent(nombre) + '.css$1');
        }
        document.documentElement.setAttribute('data-tema', nombre);
    }

    function sincronizarControlesTema(nombre) {
        var selects = document.querySelectorAll('select.selector-tema');
        for (var i = 0; i < selects.length; i++) {
            selects[i].value = nombre;
        }
        var radios = document.querySelectorAll('input.selector-tema[type="radio"]');
        for (var j = 0; j < radios.length; j++) {
            radios[j].checked = radios[j].value === nombre;
        }
    }

    /**
     * Cambia el tema visual: intercambia la hoja #hoja-tema, persiste en
     * localStorage y, si hay sesion, hace POST /perfil/tema silencioso
     * (los 401/403 se ignoran sin notificacion).
     */
    CIG.cambiarTema = function (nombre) {
        if (!esTemaValido(nombre)) {
            return false;
        }
        aplicarHojaTema(nombre);
        sincronizarControlesTema(nombre);
        try {
            localStorage.setItem(NOMBRE_STORAGE_TEMA, nombre);
        } catch (e) {
            /* almacenamiento no disponible */
        }
        if (document.body.hasAttribute('data-autenticado')) {
            CIG.fetch(CIG.url('/perfil/tema'), {
                metodo: 'POST',
                body: { tema: nombre },
                silencioso: true
            }).catch(function () {
                /* la preferencia local ya se aplico; el servidor la rechazo */
            });
        }
        dispararEvento('cig:tema', { tema: nombre });
        return true;
    };

    function iniciarTema() {
        var guardado = null;
        try {
            guardado = localStorage.getItem(NOMBRE_STORAGE_TEMA);
        } catch (e) {
            guardado = null;
        }
        // Solo aplica si el usuario cambio el tema en una sesion previa
        // (el servidor ya inyecto su preferencia guardada en #hoja-tema).
        if (guardado && guardado !== temaActual() && esTemaValido(guardado)) {
            aplicarHojaTema(guardado);
            sincronizarControlesTema(guardado);
        }

        var selects = document.querySelectorAll('select.selector-tema');
        for (var i = 0; i < selects.length; i++) {
            selects[i].addEventListener('change', function () {
                CIG.cambiarTema(this.value);
            });
        }
    }

    /* ------------------------- Sidebar movil ------------------------- */

    function iniciarSidebar() {
        var boton = document.getElementById('btn-menu');
        var fondo = document.querySelector('.sidebar-fondo');
        var sidebar = document.getElementById('sidebar');
        var body = document.body;

        function fijar(abierto) {
            body.classList.toggle('sidebar-abierto', abierto);
            if (boton) {
                boton.setAttribute('aria-expanded', abierto ? 'true' : 'false');
                boton.setAttribute('aria-label', abierto ? 'Cerrar menu de navegacion' : 'Abrir menu de navegacion');
            }
            if (fondo) {
                fondo.hidden = !abierto;
            }
        }

        if (boton) {
            boton.addEventListener('click', function () {
                fijar(!body.classList.contains('sidebar-abierto'));
            });
        }
        if (fondo) {
            fondo.addEventListener('click', function () {
                fijar(false);
            });
        }
        if (sidebar) {
            // Cierra al navegar por cualquier enlace del menu.
            sidebar.addEventListener('click', function (evento) {
                if (evento.target && evento.target.closest && evento.target.closest('a')) {
                    fijar(false);
                }
            });
        }
        document.addEventListener('keydown', function (evento) {
            if (evento.key === 'Escape' && body.classList.contains('sidebar-abierto')) {
                fijar(false);
            }
        });
        window.addEventListener('resize', function () {
            if (window.innerWidth >= 1024) {
                fijar(false);
            }
        });
    }

    /* ------------------------- Menu desplegable del usuario ------------------------- */

    function iniciarMenuUsuario() {
        var menus = document.querySelectorAll('.menu-usuario');

        function cerrarMenu(menu) {
            menu.classList.remove('abierto');
            var boton = menu.querySelector('.menu-usuario-boton');
            var desplegable = menu.querySelector('.menu-desplegable');
            if (boton) {
                boton.setAttribute('aria-expanded', 'false');
            }
            if (desplegable) {
                desplegable.hidden = true;
            }
        }

        for (var i = 0; i < menus.length; i++) {
            (function (menu) {
                var boton = menu.querySelector('.menu-usuario-boton');
                var desplegable = menu.querySelector('.menu-desplegable');
                if (!boton || !desplegable) {
                    return;
                }
                boton.addEventListener('click', function (evento) {
                    evento.stopPropagation();
                    var abierto = menu.classList.contains('abierto');
                    menu.classList.toggle('abierto', !abierto);
                    boton.setAttribute('aria-expanded', !abierto ? 'true' : 'false');
                    desplegable.hidden = abierto;
                });
                desplegable.addEventListener('click', function (evento) {
                    if (evento.target && evento.target.closest && evento.target.closest('a, button')) {
                        cerrarMenu(menu);
                    }
                });
            })(menus[i]);
        }

        document.addEventListener('click', function (evento) {
            var abiertos = document.querySelectorAll('.menu-usuario.abierto');
            for (var j = 0; j < abiertos.length; j++) {
                if (!abiertos[j].contains(evento.target)) {
                    cerrarMenu(abiertos[j]);
                }
            }
        });

        document.addEventListener('keydown', function (evento) {
            if (evento.key !== 'Escape') {
                return;
            }
            var abiertos = document.querySelectorAll('.menu-usuario.abierto');
            for (var k = 0; k < abiertos.length; k++) {
                cerrarMenu(abiertos[k]);
            }
        });
    }

    /* ------------------------- Formato y utilidades publicas ------------------------- */

    /**
     * Formatea montos para presentacion: '$1,234.56' (MXN) o 'US$1,234.56' (USD).
     * @param {string|number} valor Monto.
     * @param {string} moneda 'MXN' | 'USD' (por defecto MXN).
     */
    CIG.formatoMoneda = function (valor, moneda) {
        var numero = typeof valor === 'number' ? valor : parseFloat(String(valor).replace(/,/g, ''));
        if (!isFinite(numero)) {
            numero = 0;
        }
        var texto = numero.toLocaleString('es-MX', {
            minimumFractionDigits: 2,
            maximumFractionDigits: 2
        });
        return (moneda === 'USD' ? 'US$' : '$') + texto;
    };

    /** Devuelve una version con retardo de fn hasta ms sin llamadas. */
    CIG.debounce = function (fn, ms) {
        var temporizador = null;
        return function () {
            var contexto = this;
            var argumentos = arguments;
            window.clearTimeout(temporizador);
            temporizador = window.setTimeout(function () {
                fn.apply(contexto, argumentos);
            }, ms || 250);
        };
    };

    /**
     * Estado de carga en botones: deshabilita, muestra un giro CSS y cambia
     * el texto. Con cargando=false restaura el contenido original.
     */
    CIG.botonCargando = function (boton, cargando, textoCarga) {
        if (!boton) {
            return;
        }
        if (cargando) {
            if (!boton.getAttribute('data-texto-original')) {
                boton.setAttribute('data-texto-original', boton.innerHTML);
            }
            boton.disabled = true;
            boton.setAttribute('aria-busy', 'true');
            boton.textContent = textoCarga || 'Procesando...';
            var giro = document.createElement('span');
            giro.className = 'cargando cargando-chica';
            giro.setAttribute('aria-hidden', 'true');
            boton.insertBefore(giro, boton.firstChild);
        } else {
            boton.disabled = false;
            boton.removeAttribute('aria-busy');
            var original = boton.getAttribute('data-texto-original');
            if (original) {
                boton.innerHTML = original;
                boton.removeAttribute('data-texto-original');
            }
        }
    };

    /* ------------------------- Arranque ------------------------- */

    function iniciar() {
        iniciarTema();
        iniciarSidebar();
        iniciarMenuUsuario();
        iniciarModales();
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', iniciar);
    } else {
        iniciar();
    }

    window.CIG = CIG;
})();
