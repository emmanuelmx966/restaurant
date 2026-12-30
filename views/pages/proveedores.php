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
 * Proveedores. APIs: /api/proveedores (módulo Proveedores).
 * Escritura: ADMIN y GERENTE. INVITADO_AUDITORIA solo lectura.
 */

/** @var bool $puedeEscribir */
$puedeEscribir = $puedeEscribir ?? false;
?>
<div class="cabecera-pagina">
    <div>
        <h1>Proveedores</h1>
        <p class="texto-suave">Directorio de proveedores, órdenes y cuentas</p>
    </div>
</div>

<?php if (!$puedeEscribir): ?>
    <div class="alerta alerta-aviso" role="status">Vista de solo lectura: su rol no tiene permiso de escritura en proveedores.</div>
<?php endif; ?>

<section class="tarjeta" aria-label="Proveedores">
    <div class="tarjeta-cuerpo" id="crud-proveedores"></div>
</section>

<?php
$id = 'modal-ordenes';
$titulo = 'Órdenes y cuentas del proveedor';
$cuerpoHtml = '<div id="contenido-ordenes"></div>';
$accionesHtml = '<button type="button" class="btn btn-secundario" data-cerrar-modal>Cerrar</button>';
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

        var crud = CIG.crud(document.getElementById('crud-proveedores'), {
            endpoint: '/api/proveedores',
            crear: puedeEscribir ? '/api/proveedores' : null,
            actualizar: puedeEscribir ? '/api/proveedores/{id}' : null,
            eliminar: puedeEscribir ? '/api/proveedores/{id}' : null,
            etiquetaRegistro: 'proveedor',
            nombreRegistro: function (fila) { return fila.razon_social; },
            textoNuevo: 'Nuevo proveedor',
            filtros: [
                { nombre: 'buscar', etiqueta: 'Buscar', tipo: 'texto', placeholder: 'Razón social o contacto' },
                { nombre: 'activo', etiqueta: 'Activo', tipo: 'select', placeholder: 'Todos', opciones: [
                    { valor: '1', etiqueta: 'Sí' },
                    { valor: '0', etiqueta: 'No' }
                ] }
            ],
            columnas: [
                { clave: 'razon_social', etiqueta: 'Razón social' },
                { clave: 'contacto', etiqueta: 'Contacto' },
                { clave: 'telefono', etiqueta: 'Teléfono' },
                { clave: 'email', etiqueta: 'Correo' },
                { clave: 'activo', etiqueta: 'Activo', formato: 'booleano' }
            ],
            acciones: [{
                etiqueta: 'Ver órdenes',
                clase: 'btn btn-secundario btn-sm',
                alClick: verOrdenes
            }],
            formulario: [
                { nombre: 'razon_social', etiqueta: 'Razón social', tipo: 'texto', obligatorio: true },
                { nombre: 'contacto', etiqueta: 'Contacto', tipo: 'texto' },
                { nombre: 'email', etiqueta: 'Correo', tipo: 'texto' },
                { nombre: 'telefono', etiqueta: 'Teléfono', tipo: 'texto' },
                { nombre: 'direccion', etiqueta: 'Dirección', tipo: 'textarea' },
                { nombre: 'activo', etiqueta: 'Proveedor activo', tipo: 'checkbox' }
            ]
        });

        function verOrdenes(fila) {
            var destino = document.getElementById('contenido-ordenes');
            destino.innerHTML = '<p class="texto-suave">Cargando...</p>';
            document.querySelector('#modal-ordenes .modal-titulo').textContent = 'Órdenes y cuentas: ' + fila.razon_social;
            CIG.modal.abrir('modal-ordenes');
            CIG.fetch(CIG.url('/api/proveedores/' + encodeURIComponent(fila.id)), { silencioso: true })
                .then(function (respuesta) {
                    var datos = respuesta.data || {};
                    destino.innerHTML = '';
                    var tituloOrdenes = document.createElement('h4');
                    tituloOrdenes.textContent = 'Órdenes de compra';
                    destino.appendChild(tituloOrdenes);
                    CIG.tablaDatos((function () { var d = document.createElement('div'); destino.appendChild(d); return d; })(), [
                        { clave: 'numero_orden', etiqueta: 'Folio', alinear: 'derecha' },
                        { clave: 'estado', etiqueta: 'Estado', formato: 'insignia', variantes: { EMITIDA: 'info', PARCIALMENTE_RECIBIDA: 'advertencia', RECIBIDA: 'exito', CANCELADA: 'error' } },
                        { clave: 'fecha_emision', etiqueta: 'Emisión', formato: 'fecha' },
                        { clave: 'monto_total', etiqueta: 'Total', formato: 'moneda', alinear: 'derecha' }
                    ], datos.ordenes_compra || []);
                    var tituloCuentas = document.createElement('h4');
                    tituloCuentas.textContent = 'Cuentas por pagar';
                    destino.appendChild(tituloCuentas);
                    CIG.tablaDatos((function () { var d = document.createElement('div'); destino.appendChild(d); return d; })(), [
                        { clave: 'monto', etiqueta: 'Monto', formato: 'moneda', alinear: 'derecha' },
                        { clave: 'monto_pagado', etiqueta: 'Pagado', formato: 'moneda', alinear: 'derecha' },
                        { clave: 'estado', etiqueta: 'Estado', formato: 'insignia', variantes: { PENDIENTE: 'advertencia', PARCIALMENTE_PAGADA: 'info', PAGADA: 'exito', VENCIDA: 'error' } },
                        { clave: 'fecha_vencimiento', etiqueta: 'Vencimiento', formato: 'fecha' }
                    ], datos.cuentas_por_pagar || []);
                }).catch(function (error) {
                    destino.innerHTML = '';
                    var p = document.createElement('p');
                    p.className = 'texto-suave';
                    p.textContent = (error && error.error) ? error.error : 'No fue posible cargar la información.';
                    destino.appendChild(p);
                });
        }
    });
})();
</script>
