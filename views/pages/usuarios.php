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
 * Usuarios del sistema. APIs: /api/usuarios/* (módulo Usuarios).
 * La escritura (incluido bloquear) es exclusiva de ADMIN (sección 4).
 */

/** @var array $usuario */
/** @var bool $puedeEscribir */
$puedeEscribir = $puedeEscribir ?? false;
?>
<div class="cabecera-pagina">
    <div>
        <h1>Usuarios</h1>
        <p class="texto-suave">Cuentas de acceso, roles y bloqueos</p>
    </div>
</div>

<?php if (!$puedeEscribir): ?>
    <div class="alerta alerta-aviso" role="status">
        Vista de solo lectura: solo ADMIN puede crear, editar o bloquear usuarios.
    </div>
<?php endif; ?>

<div class="alerta alerta-aviso" role="note">
    La asociación de empleado es obligatoria para todo rol salvo INVITADO_AUDITORIA
    (cuenta de solo lectura sin empleado vinculado).
</div>

<section class="tarjeta" aria-label="Usuarios">
    <div class="tarjeta-cuerpo" id="crud-usuarios"></div>
</section>

<?php
$id = 'modal-bloquear';
$titulo = 'Bloqueo de usuario';
$cuerpoHtml = '<form id="form-bloquear" novalidate>
    <div class="campo">
        <label class="campo-etiqueta" for="bloquear-motivo">Motivo</label>
        <input type="text" id="bloquear-motivo" name="motivo" class="control">
        <p class="ayuda">Obligatorio al bloquear. Un usuario bloqueado no puede iniciar sesión.</p>
    </div>
</form>';
$accionesHtml = '<button type="button" class="btn btn-secundario" data-cerrar-modal>Cancelar</button>'
    . ($puedeEscribir ? '<button type="button" class="btn btn-primario" id="btn-guardar-bloqueo">Guardar</button>' : '');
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
        var empleadosActivos = [];

        function opcionesEmpleados() {
            return empleadosActivos.map(function (emp) {
                return {
                    valor: emp.id,
                    etiqueta: (emp.codigo_empleado || '') + ' - ' + emp.nombre + ' ' + (emp.apellido_paterno || '')
                };
            });
        }

        var crud = CIG.crud(document.getElementById('crud-usuarios'), {
            endpoint: '/api/usuarios',
            crear: puedeEscribir ? '/api/usuarios' : null,
            actualizar: puedeEscribir ? '/api/usuarios/{id}' : null,
            eliminar: null,
            etiquetaRegistro: 'usuario',
            nombreRegistro: function (fila) { return fila.nombre_completo; },
            textoNuevo: 'Nuevo usuario',
            filtros: [
                { nombre: 'buscar', etiqueta: 'Buscar', tipo: 'texto', placeholder: 'Correo o nombre' },
                { nombre: 'rol', etiqueta: 'Rol', tipo: 'select', placeholder: 'Todos', opciones: [
                    { valor: 'ADMIN', etiqueta: 'ADMIN' },
                    { valor: 'GERENTE', etiqueta: 'GERENTE' },
                    { valor: 'CAJERO', etiqueta: 'CAJERO' },
                    { valor: 'COCINA', etiqueta: 'COCINA' },
                    { valor: 'INVITADO_AUDITORIA', etiqueta: 'INVITADO_AUDITORIA' }
                ] },
                { nombre: 'activo', etiqueta: 'Activo', tipo: 'select', placeholder: 'Todos', opciones: [
                    { valor: '1', etiqueta: 'Sí' },
                    { valor: '0', etiqueta: 'No' }
                ] },
                { nombre: 'bloqueado', etiqueta: 'Bloqueado', tipo: 'select', placeholder: 'Todos', opciones: [
                    { valor: '1', etiqueta: 'Sí' },
                    { valor: '0', etiqueta: 'No' }
                ] }
            ],
            columnas: [
                { clave: 'email', etiqueta: 'Correo' },
                { clave: 'nombre_completo', etiqueta: 'Nombre' },
                { clave: 'rol', etiqueta: 'Rol', formato: 'insignia', variantes: { ADMIN: 'info', GERENTE: 'exito', CAJERO: 'advertencia', COCINA: 'neutral', INVITADO_AUDITORIA: 'neutral' } },
                { clave: 'empleado_nombre', etiqueta: 'Empleado' },
                { clave: 'activo', etiqueta: 'Activo', formato: 'booleano' },
                { clave: 'bloqueado', etiqueta: 'Bloqueado', formato: 'insignia', variantes: {} }
            ],
            acciones: puedeEscribir ? [{
                etiqueta: 'Bloquear',
                clase: 'btn btn-peligro btn-sm',
                visible: function (fila) { return !fila.bloqueado; },
                alClick: function (fila, refrescar) {
                    abrirBloqueo(fila, true, refrescar);
                }
            }, {
                etiqueta: 'Desbloquear',
                clase: 'btn btn-secundario btn-sm',
                visible: function (fila) { return Boolean(fila.bloqueado); },
                alClick: function (fila, refrescar) {
                    abrirBloqueo(fila, false, refrescar);
                }
            }] : [],
            formulario: [
                { nombre: 'email', etiqueta: 'Correo', tipo: 'texto', obligatorio: true },
                { nombre: 'nombre_completo', etiqueta: 'Nombre completo', tipo: 'texto', obligatorio: true },
                { nombre: 'password', etiqueta: 'Contraseña', tipo: 'password', obligatorio: true, omitirSiVacio: true, ayuda: 'Mínimo 8 caracteres. Al editar, déjela vacía para conservar la actual.' },
                { nombre: 'rol', etiqueta: 'Rol', tipo: 'select', obligatorio: true, placeholder: 'Seleccione', opciones: [
                    { valor: 'ADMIN', etiqueta: 'ADMIN' },
                    { valor: 'GERENTE', etiqueta: 'GERENTE' },
                    { valor: 'CAJERO', etiqueta: 'CAJERO' },
                    { valor: 'COCINA', etiqueta: 'COCINA' },
                    { valor: 'INVITADO_AUDITORIA', etiqueta: 'INVITADO_AUDITORIA' }
                ] },
                { nombre: 'empleado_id', etiqueta: 'Empleado asociado', tipo: 'select', placeholder: 'Sin empleado', opciones: opcionesEmpleados, ayuda: 'Obligatorio salvo INVITADO_AUDITORIA.' },
                { nombre: 'activo', etiqueta: 'Cuenta activa', tipo: 'checkbox' }
            ],
            alAbrirModal: function (fila, form) {
                var rol = form.querySelector('[name="rol"]');
                var empleado = form.querySelector('[name="empleado_id"]');
                function sincronizar() {
                    if (rol.value === 'INVITADO_AUDITORIA') {
                        empleado.disabled = true;
                        empleado.value = '';
                    } else {
                        empleado.disabled = false;
                    }
                }
                if (!rol.dataset.cigEscuchado) {
                    rol.addEventListener('change', sincronizar);
                    rol.dataset.cigEscuchado = '1';
                }
                sincronizar();
            },
            alCargar: function (fila, td, columna) {
                if (columna.clave !== 'bloqueado') {
                    return;
                }
                td.innerHTML = '';
                var insignia = document.createElement('span');
                insignia.className = 'insignia ' + (fila.bloqueado ? 'insignia-error' : 'insignia-exito');
                insignia.textContent = fila.bloqueado ? 'BLOQUEADO' : 'LIBRE';
                td.appendChild(insignia);
            }
        });

        var filaBloqueo = null;
        var bloquear = true;
        var refrescarBloqueo = null;

        function abrirBloqueo(fila, bloquearValor, refrescar) {
            filaBloqueo = fila;
            bloquear = bloquearValor;
            refrescarBloqueo = refrescar;
            document.getElementById('bloquear-motivo').value = '';
            document.getElementById('bloquear-motivo').disabled = !bloquearValor;
            document.querySelector('#modal-bloquear .modal-titulo').textContent =
                bloquearValor ? 'Bloquear usuario' : 'Desbloquear usuario';
            CIG.modal.abrir('modal-bloquear');
        }

        document.getElementById('btn-guardar-bloqueo').addEventListener('click', function () {
            var motivo = document.getElementById('bloquear-motivo').value.trim();
            if (bloquear && motivo === '') {
                CIG.toast('El motivo es obligatorio para bloquear.', 'error');
                return;
            }
            var cuerpo = { bloquear: bloquear };
            if (bloquear) {
                cuerpo.motivo = motivo;
            }
            var boton = this;
            CIG.botonCargando(boton, true, 'Guardando...');
            CIG.fetch(CIG.url('/api/usuarios/' + encodeURIComponent(filaBloqueo.id) + '/bloquear'), {
                metodo: 'POST', body: cuerpo
            }).then(function (respuesta) {
                CIG.botonCargando(boton, false);
                CIG.modal.cerrar('modal-bloquear');
                CIG.toast(respuesta.mensaje || 'Estado de bloqueo actualizado.', 'exito');
                if (refrescarBloqueo) {
                    refrescarBloqueo();
                }
            }).catch(function () {
                CIG.botonCargando(boton, false);
            });
        });

        /* Empleados activos para el select de asociación. */
        CIG.fetch(CIG.url('/api/empleados?estado=ACTIVO&por_pagina=200'), { silencioso: true }).then(function (respuesta) {
            empleadosActivos = respuesta.data || [];
            crud.refrescar();
        }).catch(function () {
            CIG.toast('No fue posible cargar los empleados activos.', 'error');
        });
    });
})();
</script>
