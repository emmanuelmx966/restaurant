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
 * Empleados: CRUD con cambio de estado + puestos y departamentos.
 * APIs: /api/empleados/* (módulo Empleados). Escritura: ADMIN y GERENTE.
 */

/** @var bool $puedeEscribir */
$puedeEscribir = $puedeEscribir ?? false;
?>
<div class="cabecera-pagina">
    <div>
        <h1>Empleados</h1>
        <p class="texto-suave">Plantilla, puestos y departamentos</p>
    </div>
</div>

<?php if (!$puedeEscribir): ?>
    <div class="alerta alerta-aviso" role="status">Vista de solo lectura: su rol no tiene permiso de escritura en empleados.</div>
<?php endif; ?>

<section class="tarjeta" aria-label="Empleados">
    <div class="tarjeta-cuerpo" id="crud-empleados"></div>
</section>

<section class="tarjeta" aria-label="Puestos y departamentos">
    <div class="tarjeta-encabezado">
        <h2 class="tarjeta-titulo">Puestos y departamentos</h2>
        <button type="button" class="btn btn-secundario btn-sm" id="btn-puestos" aria-expanded="false"
                aria-controls="seccion-puestos">Mostrar / ocultar</button>
    </div>
    <div class="tarjeta-cuerpo oculto" id="seccion-puestos">
        <h3>Puestos</h3>
        <div id="crud-puestos"></div>
        <h3>Departamentos</h3>
        <div id="crud-departamentos"></div>
    </div>
</section>

<?php
$id = 'modal-estado-empleado';
$titulo = 'Cambiar estado del empleado';
$cuerpoHtml = '<form id="form-estado-empleado" novalidate>
    <div class="campo">
        <label class="campo-etiqueta" for="estado-empleado">Nuevo estado</label>
        <select id="estado-empleado" name="estado" class="control" required>
            <option value="ACTIVO">ACTIVO</option>
            <option value="INACTIVO">INACTIVO</option>
            <option value="BAJA">BAJA</option>
        </select>
        <p class="ayuda">BAJA exige motivo y no se permite con usuarios activos asociados. Un empleado con BAJA no puede reactivarse.</p>
    </div>
    <div class="campo oculto" id="campo-motivo-baja">
        <label class="campo-etiqueta" for="motivo-baja">Motivo de baja</label>
        <input type="text" id="motivo-baja" name="motivo_baja" class="control">
    </div>
</form>';
$accionesHtml = '<button type="button" class="btn btn-secundario" data-cerrar-modal>Cancelar</button>'
    . ($puedeEscribir ? '<button type="button" class="btn btn-primario" id="btn-guardar-estado">Guardar</button>' : '');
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
        var puestos = [];
        var departamentos = [];

        function opcionesPuestos() {
            return puestos.map(function (p) { return { valor: p.id, etiqueta: p.nombre }; });
        }
        function opcionesDepartamentos() {
            return departamentos.map(function (d) { return { valor: d.id, etiqueta: d.nombre }; });
        }

        var crudEmpleados = CIG.crud(document.getElementById('crud-empleados'), {
            endpoint: '/api/empleados',
            crear: puedeEscribir ? '/api/empleados' : null,
            actualizar: puedeEscribir ? '/api/empleados/{id}' : null,
            eliminar: null,
            etiquetaRegistro: 'empleado',
            nombreRegistro: function (fila) { return fila.nombre + ' ' + (fila.apellido_paterno || ''); },
            textoNuevo: 'Nuevo empleado',
            filtros: [
                { nombre: 'buscar', etiqueta: 'Buscar', tipo: 'texto', placeholder: 'Nombre, código o apellido' },
                { nombre: 'estado', etiqueta: 'Estado', tipo: 'select', placeholder: 'Todos', opciones: [
                    { valor: 'ACTIVO', etiqueta: 'ACTIVO' },
                    { valor: 'INACTIVO', etiqueta: 'INACTIVO' },
                    { valor: 'BAJA', etiqueta: 'BAJA' }
                ] },
                { nombre: 'departamento_id', etiqueta: 'Departamento', tipo: 'select', placeholder: 'Todos', opciones: opcionesDepartamentos },
                { nombre: 'puesto_id', etiqueta: 'Puesto', tipo: 'select', placeholder: 'Todos', opciones: opcionesPuestos }
            ],
            columnas: [
                { clave: 'codigo_empleado', etiqueta: 'Código' },
                { clave: 'nombre', etiqueta: 'Nombre' },
                { clave: 'apellido_paterno', etiqueta: 'Apellido paterno' },
                { clave: 'puesto_nombre', etiqueta: 'Puesto' },
                { clave: 'departamento_nombre', etiqueta: 'Departamento' },
                { clave: 'telefono', etiqueta: 'Teléfono' },
                { clave: 'estado', etiqueta: 'Estado', formato: 'insignia', variantes: { ACTIVO: 'exito', INACTIVO: 'advertencia', BAJA: 'error' } }
            ],
            acciones: puedeEscribir ? [{
                etiqueta: 'Cambiar estado',
                clase: 'btn btn-secundario btn-sm',
                visible: function (fila) { return fila.estado !== 'BAJA'; },
                alClick: function (fila, refrescar) {
                    abrirModalEstado(fila, refrescar);
                }
            }] : [],
            formulario: [
                { nombre: 'nombre', etiqueta: 'Nombre', tipo: 'texto', obligatorio: true },
                { nombre: 'apellido_paterno', etiqueta: 'Apellido paterno', tipo: 'texto', obligatorio: true },
                { nombre: 'apellido_materno', etiqueta: 'Apellido materno', tipo: 'texto' },
                { nombre: 'fecha_nacimiento', etiqueta: 'Fecha de nacimiento', tipo: 'fecha' },
                { nombre: 'telefono', etiqueta: 'Teléfono', tipo: 'texto' },
                { nombre: 'email', etiqueta: 'Correo', tipo: 'texto' },
                { nombre: 'direccion', etiqueta: 'Dirección', tipo: 'textarea' },
                { nombre: 'puesto_id', etiqueta: 'Puesto', tipo: 'select', placeholder: 'Sin puesto', opciones: opcionesPuestos },
                { nombre: 'departamento_id', etiqueta: 'Departamento', tipo: 'select', placeholder: 'Sin departamento', opciones: opcionesDepartamentos },
                { nombre: 'fecha_ingreso', etiqueta: 'Fecha de ingreso', tipo: 'fecha' },
                { nombre: 'notas', etiqueta: 'Notas', tipo: 'textarea' }
            ]
        });

        var filaEstado = null;
        var refrescarEstado = null;

        function abrirModalEstado(fila, refrescar) {
            filaEstado = fila;
            refrescarEstado = refrescar;
            document.getElementById('estado-empleado').value = fila.estado || 'ACTIVO';
            actualizarMotivo();
            CIG.modal.abrir('modal-estado-empleado');
        }

        function actualizarMotivo() {
            var esBaja = document.getElementById('estado-empleado').value === 'BAJA';
            document.getElementById('campo-motivo-baja').classList.toggle('oculto', !esBaja);
        }

        document.getElementById('estado-empleado').addEventListener('change', actualizarMotivo);

        document.getElementById('btn-guardar-estado').addEventListener('click', function () {
            var estado = document.getElementById('estado-empleado').value;
            var motivo = document.getElementById('motivo-baja').value.trim();
            if (estado === 'BAJA' && motivo === '') {
                CIG.toast('El motivo de baja es obligatorio.', 'error');
                return;
            }
            var cuerpo = { estado: estado };
            if (estado === 'BAJA') {
                cuerpo.motivo_baja = motivo;
            }
            var boton = this;
            CIG.botonCargando(boton, true, 'Guardando...');
            CIG.fetch(CIG.url('/api/empleados/' + encodeURIComponent(filaEstado.id) + '/cambiar-estado'), {
                metodo: 'POST', body: cuerpo
            }).then(function (respuesta) {
                CIG.botonCargando(boton, false);
                CIG.modal.cerrar('modal-estado-empleado');
                CIG.toast(respuesta.mensaje || 'Estado actualizado.', 'exito');
                if (refrescarEstado) {
                    refrescarEstado();
                }
            }).catch(function () {
                CIG.botonCargando(boton, false);
            });
        });

        /* Puestos y departamentos. */
        document.getElementById('btn-puestos').addEventListener('click', function () {
            var seccion = document.getElementById('seccion-puestos');
            var oculto = seccion.classList.toggle('oculto');
            this.setAttribute('aria-expanded', oculto ? 'false' : 'true');
        });

        var crudPuestos = CIG.crud(document.getElementById('crud-puestos'), {
            endpoint: '/api/empleados/puestos',
            crear: puedeEscribir ? '/api/empleados/puestos' : null,
            actualizar: puedeEscribir ? '/api/empleados/puestos/{id}' : null,
            eliminar: puedeEscribir ? '/api/empleados/puestos/{id}' : null,
            etiquetaRegistro: 'puesto',
            nombreRegistro: function (fila) { return fila.nombre; },
            textoNuevo: 'Nuevo puesto',
            columnas: [
                { clave: 'nombre', etiqueta: 'Nombre' },
                { clave: 'nivel', etiqueta: 'Nivel' },
                { clave: 'descripcion', etiqueta: 'Descripción' }
            ],
            formulario: [
                { nombre: 'nombre', etiqueta: 'Nombre', tipo: 'texto', obligatorio: true },
                { nombre: 'nivel', etiqueta: 'Nivel', tipo: 'texto' },
                { nombre: 'descripcion', etiqueta: 'Descripción', tipo: 'textarea' }
            ]
        });

        var crudDepartamentos = CIG.crud(document.getElementById('crud-departamentos'), {
            endpoint: '/api/empleados/departamentos',
            crear: puedeEscribir ? '/api/empleados/departamentos' : null,
            actualizar: puedeEscribir ? '/api/empleados/departamentos/{id}' : null,
            eliminar: puedeEscribir ? '/api/empleados/departamentos/{id}' : null,
            etiquetaRegistro: 'departamento',
            nombreRegistro: function (fila) { return fila.nombre; },
            textoNuevo: 'Nuevo departamento',
            columnas: [
                { clave: 'nombre', etiqueta: 'Nombre' },
                { clave: 'descripcion', etiqueta: 'Descripción' }
            ],
            formulario: [
                { nombre: 'nombre', etiqueta: 'Nombre', tipo: 'texto', obligatorio: true },
                { nombre: 'descripcion', etiqueta: 'Descripción', tipo: 'textarea' }
            ]
        });

        /* Carga de puestos y departamentos para los selects. */
        Promise.all([
            CIG.fetch(CIG.url('/api/empleados/puestos'), { silencioso: true }),
            CIG.fetch(CIG.url('/api/empleados/departamentos'), { silencioso: true })
        ]).then(function (resultados) {
            puestos = resultados[0].data || [];
            departamentos = resultados[1].data || [];
            crudEmpleados.refrescar();
            crudPuestos.refrescar();
            crudDepartamentos.refrescar();
        }).catch(function () {
            CIG.toast('No fue posible cargar puestos y departamentos.', 'error');
        });
    });
})();
</script>
