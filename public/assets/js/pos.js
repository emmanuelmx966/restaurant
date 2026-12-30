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
 * Logica del punto de venta (views/pages/pos.php). Contratos que consume
 * (docs/DEVELOPMENT.md seccion 12):
 * - GET  /api/pos/catalogo            (productos, promociones, moneda, IVA, caja, tipo de cambio)
 * - POST /api/promociones/vista-previa {items, promocion_id}
 * - GET  /api/clientes?buscar=         (selector de cliente)
 * - GET  /api/mesas                    (selector de mesa por zonas)
 * - POST /api/ventas                   (registro; el servidor recalcula TODO)
 *
 * ARITMETICA: la vista preliminar de totales se calcula en CENTAVOS ENTEROS
 * (int) en JS, sin flotantes; el importe final lo recalcula y valida el
 * servidor con Money/BCMath. La conversion de pagos USD/MXN usa el
 * tipo_cambio_dia del catalogo en unidades enteras de 4 decimales.
 */
(function () {
    'use strict';

    /* ------------------------- utilidades de dinero ------------------------- */

    /** '123.4' | '123.45' | '123' -> 12345 (centavos enteros). Invalido -> null. */
    function aCentavos(valor) {
        var texto = String(valor === null || valor === undefined ? '' : valor).trim();
        if (texto === '') {
            return null;
        }
        var partes = texto.split('.');
        if (partes.length > 2 || !/^\d+$/.test(partes[0]) || partes[0] === '') {
            return null;
        }
        var enteros = parseInt(partes[0], 10) * 100;
        if (partes.length === 1) {
            return enteros;
        }
        if (!/^\d+$/.test(partes[1])) {
            return null;
        }
        var decimales = (partes[1] + '00').substring(0, 2);
        return enteros + parseInt(decimales, 10);
    }

    /** 12345 -> '123.45' (string Money de 2 decimales, sin flotantes). */
    function deCentavos(centavos) {
        var valor = Math.round(centavos);
        var negativo = valor < 0;
        var abs = Math.abs(valor);
        var enteros = Math.floor(abs / 100);
        var resto = abs % 100;
        return (negativo ? '-' : '') + enteros + '.' + (resto < 10 ? '0' : '') + resto;
    }

    /** '17.2500' -> 172500 (unidades enteras de 4 decimales, p. ej. tipo de cambio). Invalido -> null. */
    function aMicro(valor) {
        var texto = String(valor === null || valor === undefined ? '' : valor).trim();
        if (texto === '') {
            return null;
        }
        var partes = texto.split('.');
        if (partes.length > 2 || !/^\d+$/.test(partes[0]) || partes[0] === '') {
            return null;
        }
        var enteros = parseInt(partes[0], 10) * 10000;
        if (partes.length === 1) {
            return enteros;
        }
        if (!/^\d+$/.test(partes[1])) {
            return null;
        }
        return enteros + parseInt((partes[1] + '0000').substring(0, 4), 10);
    }

    /** Formatea centavos enteros con el formato monetario del sistema. */
    function formato(centavos, moneda) {
        return CIG.formatoMoneda(deCentavos(centavos), moneda || monedaBase);
    }

    /* ------------------------- estado ------------------------- */

    var catalogo = null;          // respuesta de /api/pos/catalogo
    var monedaBase = 'MXN';       // catalogo.moneda
    var tipoCambioMicro = 0;      // tipo_cambio_dia en unidades de 4 decimales
    var cajaAbierta = true;       // catalogo.caja_abierta
    var carrito = [];             // lineas {uid, producto, variante, modificadores, cantidad, notas, precioCentavos}
    var secuencia = 1;
    var categoriaActiva = '';     // '' = todas
    var busqueda = '';
    var promocion = null;         // {id, etiqueta, montoCentavos} cuando aplica
    var propinaCentavos = 0;
    var cliente = null;           // {id, nombre}
    var modalidad = 'LOCAL';
    var crearPedido = true;
    var pagos = [];               // {metodo, moneda, montoCentavos, recibidoCentavos, codigo, folio}
    var productosVisibles = [];   // resultado del filtro actual (para Enter en el buscador)

    /* ------------------------- acceso al DOM ------------------------- */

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

    /* ------------------------- carga del catalogo ------------------------- */

    function cargarCatalogo() {
        $('pos-cargando').classList.remove('oculto');
        $('pos-vacio').classList.add('oculto');
        $('pos-productos').classList.add('oculto');
        CIG.fetch(CIG.url('/api/pos/catalogo')).then(function (respuesta) {
            catalogo = respuesta.data || {};
            monedaBase = catalogo.moneda || 'MXN';
            var tc = aMicro(catalogo.tipo_cambio_dia);
            tipoCambioMicro = tc === null ? 0 : tc;
            fijarCaja(catalogo.caja_abierta !== false);
            pintarCategorias();
            pintarPromociones();
            pintarProductos();
            $('pos-cargando').classList.add('oculto');
            $('pos-productos').classList.remove('oculto');
        }).catch(function () {
            $('pos-cargando').classList.add('oculto');
            $('pos-vacio').classList.remove('oculto');
            $('pos-vacio-texto').textContent = 'No fue posible cargar el catálogo.';
        });
    }

    function fijarCaja(abierta) {
        cajaAbierta = abierta;
        $('pos-banner-caja').classList.toggle('oculto', abierta);
        actualizarBotonCobrar();
    }

    /* ------------------------- catalogo: categorias y productos ------------------------- */

    function pintarCategorias() {
        var contenedor = $('pos-categorias');
        contenedor.innerHTML = '';
        var categorias = catalogo.categorias || [];

        function agregar(texto, valor) {
            var boton = nodo('button', 'chip pos-categoria', texto);
            boton.type = 'button';
            boton.setAttribute('aria-pressed', valor === categoriaActiva ? 'true' : 'false');
            boton.addEventListener('click', function () {
                categoriaActiva = valor;
                pintarCategorias();
                pintarProductos();
            });
            contenedor.appendChild(boton);
        }

        agregar('Todas', '');
        for (var i = 0; i < categorias.length; i++) {
            agregar(categorias[i].nombre, String(categorias[i].id));
        }
    }

    function pintarPromociones() {
        var select = $('pos-promocion');
        var valorActual = select.value;
        select.innerHTML = '';
        var sinPromo = nodo('option', '', 'Sin promoción');
        sinPromo.value = '';
        select.appendChild(sinPromo);
        var promociones = catalogo.promociones || [];
        for (var i = 0; i < promociones.length; i++) {
            var opcion = nodo('option', '', (promociones[i].nombre || '') + ' - ' + (promociones[i].etiqueta || ''));
            opcion.value = String(promociones[i].id);
            select.appendChild(opcion);
        }
        select.disabled = carrito.length === 0 || promociones.length === 0;
        select.value = valorActual && promociones.length > 0 ? valorActual : '';
        if (select.value !== valorActual) {
            promocion = null;
            select.value = '';
        }
    }

    function productoAgotado(producto) {
        var variantes = producto.variantes || [];
        if (producto.tiene_variantes && variantes.length > 0) {
            for (var i = 0; i < variantes.length; i++) {
                if (Number(variantes[i].stock_especifico) > 0) {
                    return false;
                }
            }
            return true;
        }
        return producto.stock_general !== null && producto.stock_general !== undefined
            && Number(producto.stock_general) <= 0;
    }

    function pintarProductos() {
        var contenedor = $('pos-productos');
        contenedor.innerHTML = '';
        productosVisibles = [];
        var productos = catalogo ? (catalogo.productos || []) : [];
        var filtro = busqueda.toLowerCase();

        for (var i = 0; i < productos.length; i++) {
            var producto = productos[i];
            if (categoriaActiva !== '' && String(producto.categoria_id) !== categoriaActiva) {
                continue;
            }
            if (filtro !== '' && String(producto.nombre || '').toLowerCase().indexOf(filtro) === -1) {
                continue;
            }
            productosVisibles.push(producto);
            contenedor.appendChild(tarjetaProducto(producto));
        }

        var vacio = $('pos-vacio');
        var texto = $('pos-vacio-texto');
        if (productosVisibles.length === 0) {
            texto.textContent = filtro !== '' || categoriaActiva !== ''
                ? 'Sin resultados para el filtro actual.'
                : 'El catálogo no tiene productos activos.';
            vacio.classList.remove('oculto');
        } else {
            vacio.classList.add('oculto');
        }
    }

    function tarjetaProducto(producto) {
        var boton = nodo('button', 'pos-producto');
        boton.type = 'button';
        boton.setAttribute('aria-label', 'Agregar ' + (producto.nombre || ''));

        var nombre = nodo('p', 'pos-producto-nombre', producto.nombre);
        var precio = nodo('p', 'pos-producto-precio',
            CIG.formatoMoneda(producto.precio_base || '0.00', monedaBase));
        boton.appendChild(nombre);
        boton.appendChild(precio);

        if (productoAgotado(producto)) {
            var insignia = nodo('span', 'insignia insignia-error', 'Agotado');
            boton.appendChild(insignia);
            boton.setAttribute('aria-label', 'Agregar ' + (producto.nombre || '') + ' (agotado)');
        }

        boton.addEventListener('click', function () {
            clickProducto(producto);
        });
        return boton;
    }

    function clickProducto(producto) {
        var variantes = producto.variantes || [];
        var grupos = producto.grupos || [];
        if (variantes.length > 0 || grupos.length > 0) {
            abrirConfiguracion(producto);
        } else {
            agregarLinea(producto, null, [], 1, '');
        }
    }

    /* ------------------------- modal de configuracion ------------------------- */

    var configActual = null;

    function abrirConfiguracion(producto) {
        var cuerpo = $('pos-config-cuerpo');
        cuerpo.innerHTML = '';
        configActual = { producto: producto, varianteId: null, grupos: [], cantidad: 1 };

        var variantes = producto.variantes || [];
        var grupos = producto.grupos || [];

        // Variantes: radio, primera preseleccionada.
        if (variantes.length > 0) {
            var campoVariante = nodo('div', 'campo');
            var etiquetaVar = nodo('span', 'campo-etiqueta', 'Variante');
            campoVariante.appendChild(etiquetaVar);
            for (var v = 0; v < variantes.length; v++) {
                var opcion = nodo('label', 'tema-opcion pos-modalidad');
                var input = document.createElement('input');
                input.type = 'radio';
                input.name = 'pos-config-variante';
                input.value = String(variantes[v].id);
                if (v === 0) {
                    input.checked = true;
                }
                var texto = nodo('span', 'tema-opcion-texto',
                    variantes[v].nombre + (Number(variantes[v].ajuste_precio) !== 0
                        ? ' (' + (Number(variantes[v].ajuste_precio) > 0 ? '+' : '') + variantes[v].ajuste_precio + ')'
                        : ''));
                opcion.appendChild(input);
                opcion.appendChild(texto);
                campoVariante.appendChild(opcion);
            }
            cuerpo.appendChild(campoVariante);
            configActual.varianteId = String(variantes[0].id);
        }

        // Grupos de modificadores: max_seleccion 1 = radio; si no, checkboxes con tope.
        for (var g = 0; g < grupos.length; g++) {
            cuerpo.appendChild(campoGrupo(grupos[g]));
        }

        // Cantidad.
        var campoCantidad = nodo('div', 'campo');
        campoCantidad.appendChild(nodo('span', 'campo-etiqueta', 'Cantidad'));
        var filaCantidad = nodo('div', 'pos-linea-cantidad');
        var btnMenos = nodo('button', 'pos-cantidad-btn');
        btnMenos.type = 'button';
        btnMenos.textContent = '-';
        btnMenos.setAttribute('aria-label', 'Restar uno');
        var cifra = nodo('p', '', '1');
        cifra.id = 'pos-config-cantidad';
        var btnMas = nodo('button', 'pos-cantidad-btn');
        btnMas.type = 'button';
        btnMas.textContent = '+';
        btnMas.setAttribute('aria-label', 'Sumar uno');
        filaCantidad.appendChild(btnMenos);
        filaCantidad.appendChild(cifra);
        filaCantidad.appendChild(btnMas);
        campoCantidad.appendChild(filaCantidad);
        cuerpo.appendChild(campoCantidad);

        btnMenos.addEventListener('click', function () {
            configActual.cantidad = Math.max(1, configActual.cantidad - 1);
            cifra.textContent = String(configActual.cantidad);
        });
        btnMas.addEventListener('click', function () {
            configActual.cantidad = Math.min(999, configActual.cantidad + 1);
            cifra.textContent = String(configActual.cantidad);
        });

        // Notas por producto.
        var campoNotas = nodo('div', 'campo');
        var etiquetaNotas = document.createElement('label');
        etiquetaNotas.className = 'campo-etiqueta';
        etiquetaNotas.htmlFor = 'pos-config-notas';
        etiquetaNotas.textContent = 'Notas para cocina';
        var notas = document.createElement('textarea');
        notas.className = 'control';
        notas.id = 'pos-config-notas';
        notas.maxLength = 500;
        notas.placeholder = 'sin cebolla, término medio...';
        campoNotas.appendChild(etiquetaNotas);
        campoNotas.appendChild(notas);
        cuerpo.appendChild(campoNotas);

        // Precio unitario en vivo.
        var precioVivo = nodo('p', 'ayuda', '');
        precioVivo.id = 'pos-config-precio';
        cuerpo.appendChild(precioVivo);
        actualizarPrecioConfig();

        $('pos-config-titulo').textContent = 'Configurar: ' + (producto.nombre || '');
        CIG.modal.abrir('pos-config');
    }

    function campoGrupo(grupo) {
        var maxSeleccion = Number(grupo.max_seleccion || 0);
        var esRadio = maxSeleccion === 1;
        var campo = nodo('div', 'campo');
        campo.dataset.grupoId = String(grupo.id);

        var titulo = (grupo.nombre || '') + (grupo.es_obligatorio ? ' (obligatorio)' : '')
            + (maxSeleccion > 1 ? ' (máx. ' + maxSeleccion + ')' : '');
        campo.appendChild(nodo('span', 'campo-etiqueta', titulo));

        var modificadores = grupo.modificadores || [];
        for (var i = 0; i < modificadores.length; i++) {
            var etiqueta = nodo('label', 'pos-check');
            var input = document.createElement('input');
            input.type = esRadio ? 'radio' : 'checkbox';
            input.name = 'pos-config-grupo-' + grupo.id;
            input.value = String(modificadores[i].id);
            input.dataset.precioCentavos = String(aCentavos(modificadores[i].precio_adicional || '0.00'));
            etiqueta.appendChild(input);
            etiqueta.appendChild(nodo('span', '',
                (modificadores[i].nombre || '') + (Number(modificadores[i].precio_adicional) > 0
                    ? ' (+' + modificadores[i].precio_adicional + ')'
                    : '')));
            campo.appendChild(etiqueta);
        }
        return campo;
    }

    /** Relee el formulario del modal hacia configActual y aplica el tope por grupo. */
    function leerSeleccionConfig() {
        var producto = configActual.producto;
        configActual.varianteId = null;
        var radiosVariante = document.querySelectorAll('input[name="pos-config-variante"]');
        for (var r = 0; r < radiosVariante.length; r++) {
            if (radiosVariante[r].checked) {
                configActual.varianteId = radiosVariante[r].value;
            }
        }

        configActual.grupos = [];
        var campos = $('pos-config-cuerpo').querySelectorAll('.campo[data-grupo-id]');
        for (var c = 0; c < campos.length; c++) {
            var grupoId = campos[c].dataset.grupoId;
            var definicion = null;
            var grupos = producto.grupos || [];
            for (var gd = 0; gd < grupos.length; gd++) {
                if (String(grupos[gd].id) === grupoId) {
                    definicion = grupos[gd];
                }
            }
            var entradas = campos[c].querySelectorAll('input');
            var seleccion = [];
            for (var i = 0; i < entradas.length; i++) {
                if (entradas[i].checked) {
                    seleccion.push(entradas[i].value);
                }
            }
            configActual.grupos.push({ grupo: definicion, seleccion: seleccion });

            // Tope max_seleccion en checkboxes: al alcanzarlo se deshabilitan los libres.
            if (definicion && Number(definicion.max_seleccion || 0) > 1) {
                var max = Number(definicion.max_seleccion);
                for (var d = 0; d < entradas.length; d++) {
                    if (!entradas[d].checked) {
                        entradas[d].disabled = seleccion.length >= max;
                    }
                }
            }
        }
    }

    function precioUnitarioCentavos(producto, varianteId, modificadorIds) {
        var centavos = aCentavos(producto.precio_base || '0.00') || 0;
        var variantes = producto.variantes || [];
        for (var v = 0; v < variantes.length; v++) {
            if (varianteId !== null && String(variantes[v].id) === String(varianteId)) {
                centavos += aCentavos(variantes[v].ajuste_precio || '0.00') || 0;
            }
        }
        var grupos = producto.grupos || [];
        for (var g = 0; g < grupos.length; g++) {
            var modificadores = grupos[g].modificadores || [];
            for (var m = 0; m < modificadores.length; m++) {
                if (modificadorIds.indexOf(String(modificadores[m].id)) !== -1) {
                    centavos += aCentavos(modificadores[m].precio_adicional || '0.00') || 0;
                }
            }
        }
        return centavos;
    }

    function modificadorPorId(producto, modificadorId) {
        var grupos = producto.grupos || [];
        for (var g = 0; g < grupos.length; g++) {
            var modificadores = grupos[g].modificadores || [];
            for (var m = 0; m < modificadores.length; m++) {
                if (String(modificadores[m].id) === String(modificadorId)) {
                    return modificadores[m];
                }
            }
        }
        return null;
    }

    function actualizarPrecioConfig() {
        var seleccion = seleccionActualConfig();
        var centavos = precioUnitarioCentavos(configActual.producto, seleccion.varianteId, seleccion.modificadorIds);
        $('pos-config-precio').textContent = 'Precio unitario: ' + formato(centavos);
    }

    function seleccionActualConfig() {
        var modificadorIds = [];
        for (var g = 0; g < configActual.grupos.length; g++) {
            var seleccion = configActual.grupos[g].seleccion || [];
            for (var s = 0; s < seleccion.length; s++) {
                if (modificadorIds.indexOf(seleccion[s]) === -1) {
                    modificadorIds.push(seleccion[s]);
                }
            }
        }
        return { varianteId: configActual.varianteId, modificadorIds: modificadorIds };
    }

    function confirmarConfiguracion() {
        leerSeleccionConfig();

        // Grupos obligatorios sin seleccion: error en linea, no se agrega.
        for (var g = 0; g < configActual.grupos.length; g++) {
            var entrada = configActual.grupos[g];
            if (entrada.grupo && entrada.grupo.es_obligatorio && (entrada.seleccion || []).length === 0) {
                CIG.toast('El grupo ' + (entrada.grupo.nombre || '') + ' es obligatorio.', 'error');
                return;
            }
        }
        var seleccion = seleccionActualConfig();
        var notas = $('pos-config-notas') ? $('pos-config-notas').value.trim() : '';
        agregarLinea(configActual.producto, seleccion.varianteId, seleccion.modificadorIds,
            configActual.cantidad, notas);
        CIG.modal.cerrar('pos-config');
    }

    /* ------------------------- carrito ------------------------- */

    function agregarLinea(producto, varianteId, modificadorIds, cantidad, notas) {
        var nombresMods = [];
        for (var i = 0; i < modificadorIds.length; i++) {
            var modificador = modificadorPorId(producto, modificadorIds[i]);
            if (modificador) {
                nombresMods.push(modificador.nombre);
            }
        }
        carrito.push({
            uid: secuencia++,
            producto: producto,
            varianteId: varianteId,
            modificadorIds: modificadorIds.slice(),
            modificadorNombres: nombresMods,
            cantidad: cantidad,
            notas: notas,
            precioCentavos: precioUnitarioCentavos(producto, varianteId, modificadorIds)
        });
        alCambiarCarrito();
    }

    function nombreVariante(linea) {
        var variantes = linea.producto.variantes || [];
        for (var i = 0; i < variantes.length; i++) {
            if (String(variantes[i].id) === String(linea.varianteId)) {
                return variantes[i].nombre;
            }
        }
        return '';
    }

    function pintarCarrito() {
        var lista = $('pos-lineas');
        lista.innerHTML = '';

        for (var i = 0; i < carrito.length; i++) {
            lista.appendChild(filaLinea(carrito[i]));
        }
        $('pos-lineas-vacio').classList.toggle('oculto', carrito.length > 0);
        $('pos-vaciar').disabled = carrito.length === 0;
        $('pos-tab-orden-conteo').textContent = String(carrito.length);
        $('pos-promocion').disabled = carrito.length === 0;
    }

    function filaLinea(linea) {
        var li = nodo('li', 'pos-linea');
        li.dataset.uid = String(linea.uid);

        var datos = nodo('div', 'pos-linea-datos');
        var nombre = nodo('p', 'pos-linea-nombre', linea.producto.nombre);
        datos.appendChild(nombre);
        var partes = [];
        var variante = nombreVariante(linea);
        if (variante) {
            partes.push(variante);
        }
        if (linea.modificadorNombres.length > 0) {
            partes.push(linea.modificadorNombres.join(', '));
        }
        if (linea.notas) {
            partes.push('Notas: ' + linea.notas);
        }
        if (partes.length > 0) {
            datos.appendChild(nodo('p', 'pos-linea-detalle', partes.join(' - ')));
        }

        var controles = nodo('div', 'pos-linea-controles');
        var grupoCantidad = nodo('div', 'pos-linea-cantidad');
        var btnMenos = nodo('button', 'pos-cantidad-btn', '-');
        btnMenos.type = 'button';
        btnMenos.setAttribute('aria-label', 'Restar uno de ' + linea.producto.nombre);
        var cifra = nodo('p', '', String(linea.cantidad));
        var btnMas = nodo('button', 'pos-cantidad-btn', '+');
        btnMas.type = 'button';
        btnMas.setAttribute('aria-label', 'Sumar uno de ' + linea.producto.nombre);
        grupoCantidad.appendChild(btnMenos);
        grupoCantidad.appendChild(cifra);
        grupoCantidad.appendChild(btnMas);

        var btnQuitar = nodo('button', 'pos-cantidad-btn', 'x');
        btnQuitar.type = 'button';
        btnQuitar.setAttribute('aria-label', 'Quitar ' + linea.producto.nombre + ' de la orden');

        controles.appendChild(grupoCantidad);
        controles.appendChild(btnQuitar);

        var importe = nodo('p', 'pos-linea-importe',
            formato(linea.precioCentavos * linea.cantidad));

        li.appendChild(datos);
        li.appendChild(controles);
        li.appendChild(importe);

        btnMenos.addEventListener('click', function () {
            linea.cantidad = Math.max(1, linea.cantidad - 1);
            alCambiarCarrito();
        });
        btnMas.addEventListener('click', function () {
            linea.cantidad = Math.min(999, linea.cantidad + 1);
            alCambiarCarrito();
        });
        btnQuitar.addEventListener('click', function () {
            carrito = carrito.filter(function (otra) {
                return otra.uid !== linea.uid;
            });
            alCambiarCarrito();
        });
        return li;
    }

    /** Central de cambios del carrito: repinta, revalida promocion y totales. */
    function alCambiarCarrito() {
        pintarCarrito();
        if (carrito.length === 0) {
            promocion = null;
            $('pos-promocion').value = '';
            $('pos-promocion-info').textContent =
                'Seleccione productos para aplicar una promoción.';
            recalcularTotales();
            return;
        }
        if ($('pos-promocion').value !== '') {
            solicitarVistaPrevia($('pos-promocion').value);
        } else {
            recalcularTotales();
        }
    }

    /* ------------------------- promociones (vista previa del backend) ------------------------- */

    function itemsParaBackend() {
        var items = [];
        for (var i = 0; i < carrito.length; i++) {
            var linea = carrito[i];
            items.push({
                producto_id: String(linea.producto.id),
                cantidad: linea.cantidad,
                precio_unitario: deCentavos(linea.precioCentavos),
                categoria_id: linea.producto.categoria_id ? String(linea.producto.categoria_id) : null,
                variante_id: linea.varianteId ? String(linea.varianteId) : null
            });
        }
        return items;
    }

    function solicitarVistaPrevia(promocionId) {
        CIG.fetch(CIG.url('/api/promociones/vista-previa'), {
            metodo: 'POST',
            body: { items: itemsParaBackend(), promocion_id: promocionId }
        }).then(function (respuesta) {
            var datos = respuesta.data || {};
            var monto = aCentavos(datos.monto || '0.00') || 0;
            if (datos.aplica && monto > 0) {
                promocion = { id: promocionId, etiqueta: datos.etiqueta || '', montoCentavos: monto };
                $('pos-promocion-info').textContent =
                    'Descuento: ' + formato(monto) + ' (' + (datos.etiqueta || 'promoción') + ')';
            } else {
                promocion = null;
                $('pos-promocion').value = '';
                $('pos-promocion-info').textContent = 'No aplica a estos productos.';
            }
            recalcularTotales();
        }).catch(function () {
            promocion = null;
            $('pos-promocion').value = '';
            recalcularTotales();
        });
    }

    /* ------------------------- totales (centavos enteros, preliminares) ------------------------- */

    function recalcularTotales() {
        var subtotal = 0;
        for (var i = 0; i < carrito.length; i++) {
            subtotal += carrito[i].precioCentavos * carrito[i].cantidad;
        }
        var descuento = promocion ? promocion.montoCentavos : 0;
        var base = Math.max(0, subtotal - descuento);

        var iva = { tasaCentecimos: 0, incluido: true };
        if (catalogo && catalogo.iva) {
            iva.tasaCentecimos = aCentavos(catalogo.iva.tasa || '0.00') || 0;
            iva.incluido = catalogo.iva.incluido_en_precio !== false;
        }
        var montoIva;
        if (iva.incluido) {
            montoIva = Math.round(base * iva.tasaCentecimos / (10000 + iva.tasaCentecimos));
        } else {
            montoIva = Math.round(base * iva.tasaCentecimos / 10000);
        }
        var total = iva.incluido ? base : base + montoIva;
        var totalConPropina = total + propinaCentavos;

        $('pos-t-subtotal').textContent = formato(subtotal);
        $('pos-t-descuento').textContent = formato(descuento);
        $('pos-t-iva').textContent = formato(montoIva);
        $('pos-t-propina').textContent = formato(propinaCentavos);
        $('pos-t-total').textContent = formato(totalConPropina);
        $('pos-t-iva-etiqueta').textContent = iva.incluido ? 'IVA (incluido en precio)' : 'IVA';

        var filaDescuento = $('pos-fila-descuento');
        if (promocion) {
            filaDescuento.classList.remove('oculto');
            $('pos-t-descuento-etiqueta').textContent =
                'Descuento (' + (promocion.etiqueta || 'promoción') + ')';
        } else {
            filaDescuento.classList.add('oculto');
        }

        actualizarBotonCobrar();
        return { subtotal: subtotal, descuento: descuento, iva: montoIva, total: total, totalConPropina: totalConPropina };
    }

    function actualizarBotonCobrar() {
        $('pos-cobrar').disabled = carrito.length === 0 || !cajaAbierta;
    }

    /* ------------------------- mesa, cliente, modalidad ------------------------- */

    function cargarMesas() {
        CIG.fetch(CIG.url('/api/mesas'), { silencioso: true }).then(function (respuesta) {
            var select = $('pos-mesa');
            var valorActual = select.value;
            select.innerHTML = '';
            var sinMesa = nodo('option', '', 'Sin mesa');
            sinMesa.value = '';
            select.appendChild(sinMesa);

            var zonas = respuesta.data || [];
            for (var z = 0; z < zonas.length; z++) {
                var mesas = zonas[z].mesas || [];
                if (mesas.length === 0) {
                    continue;
                }
                var grupo = nodo('optgroup', '');
                grupo.label = (zonas[z].zona && zonas[z].zona.nombre) || 'Zona';
                for (var m = 0; m < mesas.length; m++) {
                    var etiqueta = (mesas[m].etiqueta || 'Mesa')
                        + ' (cap. ' + (mesas[m].capacidad || '?') + ')';
                    if (mesas[m].estado && mesas[m].estado !== 'DISPONIBLE') {
                        etiqueta += ' - ' + mesas[m].estado;
                    }
                    var opcion = nodo('option', '', etiqueta);
                    opcion.value = String(mesas[m].id);
                    grupo.appendChild(opcion);
                }
                select.appendChild(grupo);
            }
            select.value = valorActual;
        }).catch(function () {
            /* sin mesas el POS sigue operando: la venta no exige mesa */
        });
    }

    function buscarClientes(texto) {
        var contenedor = $('pos-cliente-resultados');
        contenedor.innerHTML = '';
        if (cliente) {
            return;
        }
        if (texto.trim() === '') {
            return;
        }
        var url = CIG.url('/api/clientes') + '?buscar=' + encodeURIComponent(texto.trim()) + '&pagina=1';
        CIG.fetch(url, { silencioso: true }).then(function (respuesta) {
            var filas = respuesta.data || [];
            if (cliente) {
                return;
            }
            if (filas.length === 0) {
                contenedor.appendChild(nodo('p', 'ayuda', 'Sin resultados.'));
                return;
            }
            for (var i = 0; i < Math.min(filas.length, 8); i++) {
                contenedor.appendChild(chipCliente(filas[i]));
            }
        }).catch(function () {
            /* busqueda silenciosa: el toast generico no ayuda en cada tecla */
        });
    }

    function chipCliente(fila) {
        var etiqueta = fila.nombre || '';
        if (fila.telefono) {
            etiqueta += ' - ' + fila.telefono;
        }
        var boton = nodo('button', 'chip pos-cliente-chip', etiqueta);
        boton.type = 'button';
        boton.addEventListener('click', function () {
            cliente = { id: String(fila.id), nombre: fila.nombre || '' };
            pintarCliente();
        });
        return boton;
    }

    function pintarCliente() {
        var contenedor = $('pos-cliente-resultados');
        contenedor.innerHTML = '';
        $('pos-cliente-buscar').value = '';
        if (!cliente) {
            return;
        }
        var chip = nodo('span', 'chip pos-cliente-elegido', cliente.nombre);
        var quitar = nodo('button', 'pos-cantidad-btn', 'x');
        quitar.type = 'button';
        quitar.setAttribute('aria-label', 'Quitar cliente seleccionado');
        quitar.addEventListener('click', function () {
            cliente = null;
            pintarCliente();
        });
        chip.appendChild(quitar);
        contenedor.appendChild(chip);
    }

    /* ------------------------- cobro ------------------------- */

    function convertirABase(centavos, moneda) {
        if (moneda === monedaBase || tipoCambioMicro === 0) {
            return centavos;
        }
        if (moneda === 'MXN' && monedaBase === 'USD') {
            return Math.round(centavos * 10000 / tipoCambioMicro);
        }
        return Math.round(centavos * tipoCambioMicro / 10000);
    }

    function abrirCobro() {
        pagos = [];
        limpiarEditorPago();
        $('pos-cobro-total').textContent = formato(recalcularTotales().totalConPropina);
        pintarPagos();
        CIG.modal.abrir('pos-cobro');
    }

    function limpiarEditorPago() {
        $('pos-pago-metodo').value = 'EFECTIVO';
        $('pos-pago-moneda').value = monedaBase;
        $('pos-pago-monto').value = '0.00';
        $('pos-pago-recibido').value = '';
        $('pos-pago-autorizacion').value = '';
        $('pos-pago-folio').value = '';
        $('pos-pago-error').classList.add('oculto');
        ajustarEditorPago();
    }

    function ajustarEditorPago() {
        var metodo = $('pos-pago-metodo').value;
        $('pos-campo-recibido').classList.toggle('oculto', metodo !== 'EFECTIVO');
        $('pos-campo-autorizacion').classList.toggle('oculto', metodo !== 'TARJETA');
        $('pos-campo-folio').classList.toggle('oculto', metodo !== 'TRANSFERENCIA');
    }

    function agregarPago() {
        var error = $('pos-pago-error');
        error.classList.add('oculto');

        var metodo = $('pos-pago-metodo').value;
        var moneda = $('pos-pago-moneda').value;
        var monto = aCentavos($('pos-pago-monto').value);
        if (monto === null || monto <= 0) {
            error.textContent = 'El monto del pago debe ser mayor a cero.';
            error.classList.remove('oculto');
            return;
        }
        var recibido = monto;
        if (metodo === 'EFECTIVO') {
            var recibidoTexto = $('pos-pago-recibido').value.trim();
            if (recibidoTexto !== '') {
                recibido = aCentavos(recibidoTexto);
                if (recibido === null || recibido < monto) {
                    error.textContent = 'El monto recibido no puede ser menor al monto a cobrar.';
                    error.classList.remove('oculto');
                    return;
                }
            }
        }
        var codigo = null;
        var folio = null;
        if (metodo === 'TARJETA') {
            codigo = $('pos-pago-autorizacion').value.trim();
            if (codigo === '') {
                error.textContent = 'Los pagos con tarjeta requieren el código de autorización.';
                error.classList.remove('oculto');
                return;
            }
        } else if (metodo === 'TRANSFERENCIA') {
            folio = $('pos-pago-folio').value.trim();
            if (folio === '') {
                error.textContent = 'Los pagos por transferencia requieren el folio de operación.';
                error.classList.remove('oculto');
                return;
            }
        }

        pagos.push({
            metodo: metodo,
            moneda: moneda,
            montoCentavos: monto,
            recibidoCentavos: recibido,
            codigo: codigo,
            folio: folio
        });
        limpiarEditorPago();
        pintarPagos();
    }

    function pintarPagos() {
        var lista = $('pos-cobro-pagos');
        lista.innerHTML = '';
        for (var i = 0; i < pagos.length; i++) {
            lista.appendChild(filaPago(pagos[i], i));
        }
        $('pos-cobro-sin-pagos').classList.toggle('oculto', pagos.length > 0);
        $('pos-pago-agregar').disabled = pagos.length >= 3;
        actualizarBalance();
    }

    function filaPago(pago, indice) {
        var li = nodo('li', 'pos-linea');
        var texto = pago.metodo + ' ' + pago.moneda + ' '
            + formato(pago.montoCentavos, pago.moneda);
        if (pago.metodo === 'EFECTIVO' && pago.recibidoCentavos > pago.montoCentavos) {
            texto += ' (recibido ' + formato(pago.recibidoCentavos, pago.moneda) + ')';
        }
        var datos = nodo('div', 'pos-linea-datos');
        datos.appendChild(nodo('p', 'pos-linea-nombre', texto));
        li.appendChild(datos);

        var controles = nodo('div', 'pos-linea-controles');
        var btnQuitar = nodo('button', 'pos-cantidad-btn', 'x');
        btnQuitar.type = 'button';
        btnQuitar.setAttribute('aria-label', 'Quitar pago ' + (indice + 1));
        btnQuitar.addEventListener('click', function () {
            pagos.splice(indice, 1);
            pintarPagos();
        });
        controles.appendChild(btnQuitar);
        li.appendChild(controles);
        return li;
    }

    function actualizarBalance() {
        var totales = recalcularTotales();
        var balance = $('pos-cobro-balance');
        var texto = $('pos-cobro-balance-texto');
        balance.classList.remove('pos-balance-ok', 'pos-balance-falta', 'pos-balance-sobra');

        var suma = 0;
        var cambioEstimado = 0;
        for (var i = 0; i < pagos.length; i++) {
            suma += convertirABase(pagos[i].montoCentavos, pagos[i].moneda);
            if (pagos[i].metodo === 'EFECTIVO') {
                cambioEstimado += convertirABase(
                    Math.max(0, pagos[i].recibidoCentavos - pagos[i].montoCentavos),
                    pagos[i].moneda
                );
            }
        }
        $('pos-cobro-cambio').textContent = 'Cambio estimado: ' + formato(cambioEstimado);

        if (pagos.length === 0) {
            texto.textContent = 'Agregue pagos por el total exacto.';
        } else if (suma < totales.totalConPropina) {
            texto.textContent = 'Faltan ' + formato(totales.totalConPropina - suma);
            balance.classList.add('pos-balance-falta');
        } else if (suma > totales.totalConPropina) {
            texto.textContent = 'Sobran ' + formato(suma - totales.totalConPropina);
            balance.classList.add('pos-balance-sobra');
        } else {
            texto.textContent = 'Pagos completos: cuadra con el total.';
            balance.classList.add('pos-balance-ok');
        }
        $('pos-cobro-confirmar').disabled = !(pagos.length > 0 && suma === totales.totalConPropina);
    }

    function mostrarErroresCobro(errores) {
        var cuerpo = $('pos-cobro-cuerpo');
        var previo = $('pos-cobro-errores');
        if (previo) {
            previo.parentNode.removeChild(previo);
        }
        if (!errores) {
            return;
        }
        var contenedor = nodo('div', 'campo-error');
        contenedor.id = 'pos-cobro-errores';
        var primera = '';
        for (var campo in errores) {
            if (Object.prototype.hasOwnProperty.call(errores, campo) && errores[campo][0]) {
                primera = errores[campo][0];
                break;
            }
        }
        contenedor.textContent = primera !== '' ? primera : 'Revise los datos del cobro.';
        cuerpo.insertBefore(contenedor, cuerpo.firstChild);
    }

    function confirmarCobro() {
        var boton = $('pos-cobro-confirmar');
        CIG.botonCargando(boton, true, 'Registrando...');

        var cuerpo = {
            cliente_id: cliente ? cliente.id : null,
            mesa_id: modalidad === 'LOCAL' && $('pos-mesa').value !== '' ? $('pos-mesa').value : null,
            moneda: monedaBase,
            propina: deCentavos(propinaCentavos),
            promocion_id: promocion ? promocion.id : null,
            items: [],
            pagos: [],
            crear_pedido: crearPedido
        };
        for (var i = 0; i < carrito.length; i++) {
            cuerpo.items.push({
                producto_id: String(carrito[i].producto.id),
                variante_id: carrito[i].varianteId,
                cantidad: carrito[i].cantidad,
                modificador_ids: carrito[i].modificadorIds.slice(),
                notas: carrito[i].notas !== '' ? carrito[i].notas : null
            });
        }
        for (var p = 0; p < pagos.length; p++) {
            cuerpo.pagos.push({
                metodo: pagos[p].metodo,
                moneda: pagos[p].moneda,
                monto: deCentavos(pagos[p].montoCentavos),
                monto_recibido: deCentavos(pagos[p].recibidoCentavos),
                codigo_autorizacion: pagos[p].codigo,
                folio_operacion: pagos[p].folio
            });
        }

        CIG.fetch(CIG.url('/api/ventas'), { metodo: 'POST', body: cuerpo, silencioso: true })
            .then(function (respuesta) {
                CIG.botonCargando(boton, false);
                CIG.modal.cerrar('pos-cobro');
                pintarRecibo(respuesta.data || {}, cuerpo);
                CIG.modal.abrir('pos-recibo');
            })
            .catch(function (error) {
                CIG.botonCargando(boton, false);
                if (error.status === 409) {
                    // Sin caja abierta (o conflicto de turno): banner + bloqueo del cobro.
                    fijarCaja(false);
                    CIG.modal.cerrar('pos-cobro');
                }
                CIG.toast(error.error || 'No fue posible registrar la venta.', 'error');
                if (error.status === 422 && error.detalles && error.detalles.errors) {
                    mostrarErroresCobro(error.detalles.errors);
                }
            });
    }

    /* ------------------------- recibo ------------------------- */

    function pintarRecibo(datos, cuerpoEnviado) {
        var cuerpo = $('pos-recibo-cuerpo');
        cuerpo.innerHTML = '';
        var envoltura = nodo('div', 'pos-recibo solo-impresion');

        envoltura.appendChild(nodo('p', 'pos-recibo-numero',
            'Venta #' + (datos.numero_venta !== undefined && datos.numero_venta !== null
                ? datos.numero_venta : '')));

        var desglose = nodo('dl');
        function fila(etiqueta, valor) {
            var div = nodo('div', 'pos-total-fila');
            div.appendChild(nodo('dt', '', etiqueta));
            div.appendChild(nodo('dd', '', valor));
            desglose.appendChild(div);
        }
        fila('Subtotal', CIG.formatoMoneda(datos.monto_subtotal || '0.00', monedaBase));
        var etiquetaDescuento = 'Descuento';
        if (promocion && promocion.etiqueta) {
            etiquetaDescuento += ' (' + promocion.etiqueta + ')';
        }
        fila(etiquetaDescuento, CIG.formatoMoneda(datos.monto_descuento || '0.00', monedaBase));
        fila('IVA', CIG.formatoMoneda(datos.monto_iva || '0.00', monedaBase));
        fila('Propina', CIG.formatoMoneda(cuerpoEnviado.propina, monedaBase));
        fila('Total', CIG.formatoMoneda(datos.monto_total || '0.00', monedaBase));
        envoltura.appendChild(desglose);

        envoltura.appendChild(nodo('h3', '', 'Pagos'));
        var listaPagos = nodo('ul', 'pos-recibo-pagos');
        for (var i = 0; i < pagos.length; i++) {
            var li = nodo('li');
            var concepto = nodo('span', '', pagos[i].metodo + ' ' + pagos[i].moneda);
            var importe = nodo('span', '', formato(pagos[i].montoCentavos, pagos[i].moneda));
            if (pagos[i].metodo === 'EFECTIVO' && pagos[i].recibidoCentavos > pagos[i].montoCentavos) {
                importe.textContent += ' (recibido '
                    + formato(pagos[i].recibidoCentavos, pagos[i].moneda) + ')';
            }
            li.appendChild(concepto);
            li.appendChild(importe);
            listaPagos.appendChild(li);
        }
        envoltura.appendChild(listaPagos);

        envoltura.appendChild(nodo('p', 'pos-recibo-destacado',
            'Cambio: ' + CIG.formatoMoneda(datos.cambio || '0.00', monedaBase)));

        if (datos.puntos_ganados !== null && datos.puntos_ganados !== undefined) {
            envoltura.appendChild(nodo('p', '', 'Puntos ganados: ' + datos.puntos_ganados));
        }
        if (datos.pedido_id) {
            envoltura.appendChild(nodo('p', '', 'Pedido de cocina: ' + datos.pedido_id));
        }
        envoltura.appendChild(nodo('p', 'texto-suave texto-chico', 'Gracias por su compra.'));
        cuerpo.appendChild(envoltura);
    }

    function imprimirRecibo() {
        document.body.classList.add('imprimiendo-recibo');
        var limpiar = function () {
            document.body.classList.remove('imprimiendo-recibo');
            window.removeEventListener('afterprint', limpiar);
        };
        window.addEventListener('afterprint', limpiar);
        window.setTimeout(limpiar, 30000);
        window.print();
    }

    /** Limpia la orden completa para iniciar la siguiente venta. */
    function nuevaVenta() {
        carrito = [];
        pagos = [];
        promocion = null;
        cliente = null;
        propinaCentavos = 0;
        $('pos-propina').value = '0.00';
        $('pos-mesa').value = '';
        $('pos-cliente-resultados').innerHTML = '';
        $('pos-promocion').value = '';
        $('pos-promocion-info').textContent = 'Seleccione productos para aplicar una promoción.';
        var radioLocal = document.querySelector('input[name="pos-modalidad"][value="LOCAL"]');
        if (radioLocal) {
            radioLocal.checked = true;
        }
        modalidad = 'LOCAL';
        $('pos-mesa').disabled = false;
        $('pos-crear-pedido').checked = true;
        crearPedido = true;
        alCambiarCarrito();
        CIG.modal.cerrar('pos-recibo');
        $('pos-buscar').focus();
    }

    /* ------------------------- arranque y eventos ------------------------- */

    function iniciar() {
        if (!window.CIG) {
            return;
        }

        $('pos-recargar').addEventListener('click', function () {
            cargarCatalogo();
            cargarMesas();
        });

        $('pos-buscar').addEventListener('input', CIG.debounce(function () {
            busqueda = this.value;
            pintarProductos();
        }, 250));

        $('pos-buscar').addEventListener('keydown', function (evento) {
            if (evento.key === 'Enter') {
                evento.preventDefault();
                if (productosVisibles.length > 0) {
                    clickProducto(productosVisibles[0]);
                }
            }
        });

        $('pos-vaciar').addEventListener('click', function () {
            CIG.confirmar('¿Vaciar la orden actual?').then(function (confirmado) {
                if (confirmado) {
                    carrito = [];
                    alCambiarCarrito();
                }
            });
        });

        $('pos-promocion').addEventListener('change', function () {
            if (this.value === '') {
                promocion = null;
                $('pos-promocion-info').textContent = 'Sin promoción aplicada.';
                recalcularTotales();
                return;
            }
            solicitarVistaPrevia(this.value);
        });

        $('pos-propina').addEventListener('input', function () {
            var centavos = aCentavos(this.value);
            propinaCentavos = (centavos === null || centavos < 0) ? 0 : centavos;
            recalcularTotales();
        });

        $('pos-cliente-buscar').addEventListener('input', CIG.debounce(function () {
            buscarClientes(this.value);
        }, 300));

        var radiosModalidad = document.querySelectorAll('input[name="pos-modalidad"]');
        for (var i = 0; i < radiosModalidad.length; i++) {
            radiosModalidad[i].addEventListener('change', function () {
                if (this.checked) {
                    modalidad = this.value;
                    // La mesa solo aplica a consumo en salon.
                    $('pos-mesa').disabled = modalidad !== 'LOCAL';
                    if (modalidad !== 'LOCAL') {
                        $('pos-mesa').value = '';
                    }
                }
            });
        }

        $('pos-crear-pedido').addEventListener('change', function () {
            crearPedido = this.checked;
        });

        $('pos-config-agregar').addEventListener('click', confirmarConfiguracion);
        // Un solo listener para el modal de configuracion (el cuerpo se
        // reconstruye en cada apertura; el contenedor persiste).
        $('pos-config-cuerpo').addEventListener('change', function () {
            if (configActual) {
                leerSeleccionConfig();
                actualizarPrecioConfig();
            }
        });

        $('pos-cobrar').addEventListener('click', abrirCobro);
        $('pos-pago-metodo').addEventListener('change', ajustarEditorPago);
        $('pos-pago-agregar').addEventListener('click', agregarPago);
        $('pos-cobro-confirmar').addEventListener('click', confirmarCobro);

        $('pos-recibo-imprimir').addEventListener('click', imprimirRecibo);
        $('pos-recibo-nueva').addEventListener('click', nuevaVenta);

        // Pestañas moviles.
        var envoltura = document.querySelector('.pos-envoltura');
        $('pos-tab-catalogo').addEventListener('click', function () {
            envoltura.classList.remove('pos-vista-orden');
            this.setAttribute('aria-pressed', 'true');
            $('pos-tab-orden').setAttribute('aria-pressed', 'false');
        });
        $('pos-tab-orden').addEventListener('click', function () {
            envoltura.classList.add('pos-vista-orden');
            this.setAttribute('aria-pressed', 'true');
            $('pos-tab-catalogo').setAttribute('aria-pressed', 'false');
        });

        cargarCatalogo();
        cargarMesas();
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', iniciar);
    } else {
        iniciar();
    }
})();
