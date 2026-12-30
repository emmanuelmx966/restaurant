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
 * Configuración del sistema: parámetros generales, tema y políticas MFA.
 * APIs: GET|PUT /api/configuracion y GET|PUT /api/configuracion/mfa
 * (sección 5 de docs/DEVELOPMENT.md). Escritura de formularios: solo ADMIN.
 */

/** @var array $usuario */
/** @var bool $puedeEscribir */
/** @var bool $esInvitado */
/** @var array<string, string> $temasDisponibles */
$puedeEscribir = $puedeEscribir ?? false;
$esInvitado = $esInvitado ?? false;
$temasDisponibles = $temasDisponibles ?? [];
$rol = (string) ($usuario['rol'] ?? '');
$esAdmin = $rol === 'ADMIN';
$habilitado = $esAdmin; /* solo ADMIN edita */
?>
<div class="cabecera-pagina">
    <div>
        <h1>Configuración</h1>
        <p class="texto-suave">Parámetros del sistema, tema visual y políticas MFA</p>
    </div>
</div>

<?php if ($esInvitado): ?>
    <div class="alerta alerta-aviso" role="status">Vista de solo lectura.</div>
<?php elseif (!$esAdmin): ?>
    <div class="alerta alerta-aviso" role="status">Vista de solo lectura: solo ADMIN puede modificar la configuración.</div>
<?php endif; ?>

<section class="tarjeta" aria-label="Parámetros generales">
    <div class="tarjeta-encabezado"><h2 class="tarjeta-titulo">Parámetros generales</h2></div>
    <div class="tarjeta-cuerpo">
        <form id="form-general" novalidate>
            <div class="grid-2">
                <div class="campo">
                    <label class="campo-etiqueta" for="cfg-url">URL del sistema</label>
                    <input type="text" id="cfg-url" name="url" class="control"<?= $habilitado ? '' : ' disabled' ?>>
                </div>
                <div class="campo">
                    <label class="campo-etiqueta" for="cfg-timezone">Zona horaria (IANA)</label>
                    <input type="text" id="cfg-timezone" name="timezone" class="control" list="lista-timezones"<?= $habilitado ? '' : ' disabled' ?>>
                    <datalist id="lista-timezones">
                        <?php foreach (DateTimeZone::listIdentifiers() as $zona): ?>
                            <option value="<?= e($zona) ?>"></option>
                        <?php endforeach; ?>
                    </datalist>
                </div>
                <div class="campo">
                    <label class="campo-etiqueta" for="cfg-moneda">Moneda base</label>
                    <select id="cfg-moneda" name="moneda" class="control"<?= $habilitado ? '' : ' disabled' ?>>
                        <option value="MXN">MXN</option>
                        <option value="USD">USD</option>
                    </select>
                </div>
                <div class="campo">
                    <label class="campo-etiqueta" for="cfg-iva">Tasa de IVA (%)</label>
                    <input type="text" id="cfg-iva" name="iva_tasa" class="control"<?= $habilitado ? '' : ' disabled' ?> placeholder="16.00">
                </div>
                <div class="campo">
                    <label class="campo-etiqueta" for="cfg-por-pagina">Elementos por página</label>
                    <input type="number" id="cfg-por-pagina" name="por_pagina" class="control" min="1" step="1"<?= $habilitado ? '' : ' disabled' ?>>
                </div>
                <div class="campo">
                    <label class="campo-etiqueta" for="cfg-propina">Propina sugerida (%)</label>
                    <input type="text" id="cfg-propina" name="propina_sugerida" class="control"<?= $habilitado ? '' : ' disabled' ?> placeholder="0.00">
                </div>
                <div class="campo">
                    <label class="campo-etiqueta" for="cfg-reserva">Duración de reserva (minutos)</label>
                    <input type="number" id="cfg-reserva" name="reserva_duracion_minutos" class="control" min="1" step="1"<?= $habilitado ? '' : ' disabled' ?>>
                </div>
                <div class="campo">
                    <label class="campo-etiqueta" for="cfg-tolerancia">Tolerancia de cierre de caja (%)</label>
                    <input type="text" id="cfg-tolerancia" name="tolerancia_porcentaje" class="control"<?= $habilitado ? '' : ' disabled' ?> placeholder="1.00">
                </div>
            </div>
            <div class="campo">
                <label class="campo-etiqueta" for="cfg-iva-incluido">
                    <input type="checkbox" id="cfg-iva-incluido" name="iva_incluido_en_precio" class="control"<?= $habilitado ? '' : ' disabled' ?>>
                    Los precios del catálogo ya incluyen IVA
                </label>
            </div>
            <?php if ($habilitado): ?>
                <button type="submit" class="btn btn-primario" id="btn-guardar-general">Guardar parámetros</button>
            <?php endif; ?>
        </form>
        <p class="texto-suave texto-chico" id="nota-algoritmo"></p>
    </div>
</section>

<section class="tarjeta" aria-label="Tema visual">
    <div class="tarjeta-encabezado"><h2 class="tarjeta-titulo">Tema visual</h2></div>
    <div class="tarjeta-cuerpo">
        <form id="form-tema" novalidate>
            <div class="tema-opciones" role="radiogroup" aria-label="Tema del sistema">
                <?php foreach ($temasDisponibles as $clave => $etiqueta): ?>
                    <label class="tema-opcion">
                        <input type="radio" name="tema" value="<?= e($clave) ?>" class="selector-tema"
                               data-tema-radio<?= $habilitado ? '' : ' disabled' ?>>
                        <span class="tema-muestra tema-muestra-<?= e($clave) ?>" aria-hidden="true"></span>
                        <span class="tema-opcion-texto"><?= e($etiqueta) ?></span>
                    </label>
                <?php endforeach; ?>
            </div>
            <?php if ($habilitado): ?>
                <button type="submit" class="btn btn-primario" id="btn-guardar-tema">Guardar tema</button>
            <?php endif; ?>
            <p class="ayuda">Al guardar se aplica el tema en vivo para todos los usuarios.</p>
        </form>
    </div>
</section>

<section class="tarjeta" aria-label="Políticas MFA">
    <div class="tarjeta-encabezado"><h2 class="tarjeta-titulo">Políticas MFA por rol</h2></div>
    <div class="tarjeta-cuerpo">
        <div id="tabla-mfa"></div>
        <?php if ($habilitado): ?>
            <button type="button" class="btn btn-primario" id="btn-guardar-mfa">Guardar políticas</button>
        <?php endif; ?>
        <p class="ayuda">Un rol con MFA requerido exige la configuración de segundo factor al iniciar sesión; ese rol no puede desactivarla desde su perfil.</p>
    </div>
</section>

<script src="<?= e(asset_url('js/paginas.js')) ?>" defer></script>
<script>
(function () {
    'use strict';
    document.addEventListener('DOMContentLoaded', function () {
        if (!window.CIG || !CIG.tablaDatos) {
            return;
        }
        var habilitado = <?= $habilitado ? 'true' : 'false' ?>;
        var ROLES = ['ADMIN', 'GERENTE', 'CAJERO', 'COCINA', 'INVITADO_AUDITORIA'];
        var politicas = {};

        /* Acepta la respuesta con las claves en la raíz o anidadas (contrato
         * de la sección 5: claves de negocio editables). */
        function valor(datos, clave) {
            if (datos === null || typeof datos !== 'object') {
                return undefined;
            }
            if (datos[clave] !== undefined) {
                return datos[clave];
            }
            var iva = datos.iva || {};
            var caja = (datos.caja || {});
            if (clave === 'iva_tasa') {
                return iva.tasa;
            }
            if (clave === 'iva_incluido_en_precio') {
                return iva.incluido_en_precio;
            }
            if (clave === 'tolerancia_porcentaje') {
                return caja.tolerancia_porcentaje;
            }
            return undefined;
        }

        function cargar() {
            CIG.fetch(CIG.url('/api/configuracion'), { silencioso: true }).then(function (respuesta) {
                var datos = respuesta.data || {};
                var general = datos.general && typeof datos.general === 'object' ? datos.general : datos;
                var mapa = { url: 'cfg-url', timezone: 'cfg-timezone', moneda: 'cfg-moneda', iva_tasa: 'cfg-iva',
                             por_pagina: 'cfg-por-pagina', propina_sugerida: 'cfg-propina',
                             reserva_duracion_minutos: 'cfg-reserva', tolerancia_porcentaje: 'cfg-tolerancia' };
                for (var clave in mapa) {
                    if (Object.prototype.hasOwnProperty.call(mapa, clave)) {
                        var valorCampo = valor(general, clave);
                        if (valorCampo !== undefined && valorCampo !== null) {
                            document.getElementById(mapa[clave]).value = String(valorCampo);
                        }
                    }
                }
                var incluido = valor(general, 'iva_incluido_en_precio');
                document.getElementById('cfg-iva-incluido').checked = Boolean(incluido);
                var tema = valor(general, 'tema') || datos.tema;
                if (tema) {
                    var radios = document.querySelectorAll('[data-tema-radio]');
                    for (var i = 0; i < radios.length; i++) {
                        radios[i].checked = radios[i].value === tema;
                    }
                }
                var algoritmo = valor(general, 'algoritmo_password') || datos.algoritmo_password;
                var nota = document.getElementById('nota-algoritmo');
                nota.textContent = algoritmo
                    ? 'Algoritmo de hash de contraseñas del sistema: ' + algoritmo + '.'
                    : 'Algoritmo de hash de contraseñas: no informado por la API.';
            }).catch(function (error) {
                CIG.toast((error && error.error) ? error.error : 'No fue posible cargar la configuración.', 'error');
            });

            CIG.fetch(CIG.url('/api/configuracion/mfa'), { silencioso: true }).then(function (respuesta) {
                var datos = respuesta.data || {};
                var lista = datos.politicas || datos;
                politicas = {};
                ROLES.forEach(function (rol) {
                    politicas[rol] = false;
                });
                if (Array.isArray(lista)) {
                    lista.forEach(function (entrada) {
                        if (entrada && entrada.rol) {
                            politicas[entrada.rol] = Boolean(entrada.requerido);
                        }
                    });
                } else {
                    ROLES.forEach(function (rol) {
                        var entrada = lista[rol];
                        if (typeof entrada === 'boolean') {
                            politicas[rol] = entrada;
                        } else if (entrada && typeof entrada === 'object') {
                            politicas[rol] = Boolean(entrada.requerido);
                        }
                    });
                }
                pintarMfa();
            }).catch(function (error) {
                CIG.toast((error && error.error) ? error.error : 'No fue posible cargar las políticas MFA.', 'error');
            });
        }

        function pintarMfa() {
            var destino = document.getElementById('tabla-mfa');
            destino.innerHTML = '';
            var envoltura = document.createElement('div');
            envoltura.className = 'tabla-envoltura';
            var tabla = document.createElement('table');
            tabla.className = 'tabla';
            var thead = document.createElement('thead');
            var tr = document.createElement('tr');
            ['Rol', 'MFA requerido'].forEach(function (titulo) {
                var th = document.createElement('th');
                th.setAttribute('scope', 'col');
                th.textContent = titulo;
                tr.appendChild(th);
            });
            thead.appendChild(tr);
            tabla.appendChild(thead);
            var tbody = document.createElement('tbody');
            ROLES.forEach(function (rol) {
                var fila = document.createElement('tr');
                var tdRol = document.createElement('td');
                tdRol.textContent = rol;
                var tdCheck = document.createElement('td');
                var check = document.createElement('input');
                check.type = 'checkbox';
                check.className = 'control';
                check.checked = Boolean(politicas[rol]);
                check.disabled = !habilitado;
                check.setAttribute('aria-label', 'MFA requerido para ' + rol);
                check.addEventListener('change', function () {
                    politicas[rol] = this.checked;
                });
                tdCheck.appendChild(check);
                fila.appendChild(tdRol);
                fila.appendChild(tdCheck);
                tbody.appendChild(fila);
            });
            tabla.appendChild(tbody);
            envoltura.appendChild(tabla);
            destino.appendChild(envoltura);
        }

        document.getElementById('form-general').addEventListener('submit', function (evento) {
            evento.preventDefault();
            var cuerpo = {
                url: document.getElementById('cfg-url').value,
                timezone: document.getElementById('cfg-timezone').value,
                moneda: document.getElementById('cfg-moneda').value,
                iva: {
                    tasa: document.getElementById('cfg-iva').value,
                    incluido_en_precio: document.getElementById('cfg-iva-incluido').checked
                },
                por_pagina: document.getElementById('cfg-por-pagina').value,
                propina_sugerida: document.getElementById('cfg-propina').value,
                reserva_duracion_minutos: document.getElementById('cfg-reserva').value,
                caja: { tolerancia_porcentaje: document.getElementById('cfg-tolerancia').value }
            };
            var boton = document.getElementById('btn-guardar-general');
            CIG.botonCargando(boton, true, 'Guardando...');
            CIG.fetch(CIG.url('/api/configuracion'), { metodo: 'PUT', body: cuerpo }).then(function (respuesta) {
                CIG.botonCargando(boton, false);
                CIG.toast(respuesta.mensaje || 'Configuración guardada.', 'exito');
            }).catch(function () { CIG.botonCargando(boton, false); });
        });

        document.getElementById('form-tema').addEventListener('submit', function (evento) {
            evento.preventDefault();
            var seleccionado = document.querySelector('[data-tema-radio]:checked');
            if (!seleccionado) {
                CIG.toast('Seleccione un tema.', 'error');
                return;
            }
            var boton = document.getElementById('btn-guardar-tema');
            CIG.botonCargando(boton, true, 'Guardando...');
            CIG.fetch(CIG.url('/api/configuracion'), { metodo: 'PUT', body: { tema: seleccionado.value } }).then(function () {
                CIG.botonCargando(boton, false);
                CIG.cambiarTema(seleccionado.value);
                CIG.toast('Tema guardado.', 'exito');
            }).catch(function () { CIG.botonCargando(boton, false); });
        });

        document.getElementById('btn-guardar-mfa').addEventListener('click', function () {
            var boton = this;
            var lista = ROLES.map(function (rol) {
                return { rol: rol, requerido: Boolean(politicas[rol]) };
            });
            CIG.botonCargando(boton, true, 'Guardando...');
            CIG.fetch(CIG.url('/api/configuracion/mfa'), {
                metodo: 'PUT',
                body: { politicas: lista }
            }).then(function (respuesta) {
                CIG.botonCargando(boton, false);
                CIG.toast(respuesta.mensaje || 'Políticas MFA guardadas.', 'exito');
            }).catch(function () { CIG.botonCargando(boton, false); });
        });

        cargar();
    });
})();
</script>
