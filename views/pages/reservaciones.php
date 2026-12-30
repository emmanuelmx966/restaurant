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

/**
 * Reservaciones. APIs: /api/reservas (módulo Mesas).
 * Escritura: ADMIN, GERENTE y CAJERO. COCINA e INVITADO_AUDITORIA solo lectura.
 */

/** @var bool $puedeEscribir */
$puedeEscribir = $puedeEscribir ?? false;
?>
<div class="cabecera-pagina">
    <div>
        <h1>Reservaciones</h1>
        <p class="texto-suave">Reservas de mesas por fecha y estado</p>
    </div>
</div>

<?php if (!$puedeEscribir): ?>
    <div class="alerta alerta-aviso" role="status">Vista de solo lectura: su rol no tiene permiso de escritura en reservaciones.</div>
<?php endif; ?>

<section class="tarjeta" aria-label="Reservaciones">
    <div class="tarjeta-cuerpo" id="crud-reservas"></div>
</section>

<script src="<?= e(asset_url('js/paginas.js')) ?>" defer></script>
<script>
(function () {
    'use strict';
    document.addEventListener('DOMContentLoaded', function () {
        if (!window.CIG || !CIG.crud) {
            return;
        }
        var puedeEscribir = <?= $puedeEscribir ? 'true' : 'false' ?>;
        var mesas = [];

        function opcionesMesas() {
            return mesas.map(function (m) { return { valor: m.id, etiqueta: m.etiqueta }; });
        }

        function cambiarEstado(fila, estado, refargar) {
            CIG.confirmar('¿Marcar la reserva ' + fila.numero_reserva + ' de ' + fila.nombre_cliente + ' como ' + estado + '?').then(function (ok) {
                if (!ok) {
                    return;
                }
                CIG.fetch(CIG.url('/api/reservas/' + encodeURIComponent(fila.id) + '/estado'), {
                    metodo: 'POST', body: { estado: estado }
                }).then(function (respuesta) {
                    CIG.toast(respuesta.mensaje || 'Estado de reserva actualizado.', 'exito');
                    recargar();
                }).catch(function () { /* toast visible */ });
            });
        }

        var crud = null;
        function recargar() {
            if (crud) {
                crud.refrescar();
            }
        }

        crud = CIG.crud(document.getElementById('crud-reservas'), {
            endpoint: '/api/reservas',
            crear: puedeEscribir ? '/api/reservas' : null,
            actualizar: puedeEscribir ? '/api/reservas/{id}' : null,
            eliminar: puedeEscribir ? '/api/reservas/{id}' : null,
            etiquetaRegistro: 'reserva',
            nombreRegistro: function (fila) { return fila.nombre_cliente + ' (' + fila.numero_reserva + ')'; },
            textoNuevo: 'Nueva reserva',
            filtros: [
                { nombre: 'estado', etiqueta: 'Estado', tipo: 'select', placeholder: 'Todos', opciones: [
                    { valor: 'CONFIRMADA', etiqueta: 'CONFIRMADA' },
                    { valor: 'CANCELADA', etiqueta: 'CANCELADA' },
                    { valor: 'COMPLETADA', etiqueta: 'COMPLETADA' },
                    { valor: 'NO_PRESENTADO', etiqueta: 'NO_PRESENTADO' }
                ] }
            ],
            columnas: [
                { clave: 'numero_reserva', etiqueta: 'Folio', alinear: 'derecha' },
                { clave: 'nombre_cliente', etiqueta: 'Cliente' },
                { clave: 'telefono_cliente', etiqueta: 'Teléfono' },
                { clave: 'comensales', etiqueta: 'Comensales', alinear: 'derecha' },
                { clave: 'fecha_hora', etiqueta: 'Fecha y hora', formato: 'fecha_hora' },
                { clave: 'estado', etiqueta: 'Estado', formato: 'insignia', variantes: { CONFIRMADA: 'info', CANCELADA: 'error', COMPLETADA: 'exito', NO_PRESENTADO: 'advertencia' } },
                { clave: 'notas', etiqueta: 'Notas' }
            ],
            acciones: puedeEscribir ? [
                { etiqueta: 'Completar', clase: 'btn btn-exito btn-sm', visible: function (f) { return f.estado === 'CONFIRMADA'; }, alClick: function (f) { cambiarEstado(f, 'COMPLETADA'); } },
                { etiqueta: 'Cancelar', clase: 'btn btn-peligro btn-sm', visible: function (f) { return f.estado === 'CONFIRMADA'; }, alClick: function (f) { cambiarEstado(f, 'CANCELADA'); } },
                { etiqueta: 'No presentado', clase: 'btn btn-secundario btn-sm', visible: function (f) { return f.estado === 'CONFIRMADA'; }, alClick: function (f) { cambiarEstado(f, 'NO_PRESENTADO'); } }
            ] : [],
            formulario: [
                { nombre: 'nombre_cliente', etiqueta: 'Nombre del cliente', tipo: 'texto', obligatorio: true },
                { nombre: 'telefono_cliente', etiqueta: 'Teléfono', tipo: 'texto' },
                { nombre: 'comensales', etiqueta: 'Comensales', tipo: 'numero', obligatorio: true, min: 1 },
                { nombre: 'fecha_hora', etiqueta: 'Fecha y hora', tipo: 'datetime-local', obligatorio: true },
                { nombre: 'mesa_id', etiqueta: 'Mesa', tipo: 'select', placeholder: 'Sin mesa asignada', opciones: opcionesMesas },
                { nombre: 'notas', etiqueta: 'Notas', tipo: 'textarea' }
            ]
        });

        /* Mesas para el select. */
        CIG.fetch(CIG.url('/api/mesas'), { silencioso: true }).then(function (respuesta) {
            mesas = [];
            (respuesta.data || []).forEach(function (zona) {
                (zona.mesas || []).forEach(function (mesa) {
                    mesas.push(mesa);
                });
            });
            crud.refrescar();
        }).catch(function () {
            CIG.toast('No fue posible cargar las mesas.', 'error');
        });
    });
})();
</script>
