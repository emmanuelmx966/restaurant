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
 * es posible mediante procesos legales aplicables. El uso, copia, modificación o
 * distribución no autorizada está estrictamente prohibida.
 * @version 0.1.0
 * @creation date 2026-12-30
 * @latest edition 2026-12-30
 */

declare(strict_types=1);

namespace Cig\Modules\Clientes;

use Cig\Core\Config;
use Cig\Core\ConflictException;
use Cig\Core\Database\DatabaseInterface;
use Cig\Core\Money;
use Cig\Core\NotFoundException;
use Cig\Core\ValidationException;
use Cig\Security\AuditLogger;
use DateTimeImmutable;
use InvalidArgumentException;
use function Cig\Core\new_id;
use function Cig\Core\now_utc;

/**
 * Servicio del modulo Clientes y Lealtad (migracion 008_clientes.sql).
 * PRODUCTOR de los contratos de la seccion 7 de DEVELOPMENT.md consumidos
 * por Ventas/POS (anulacion de venta):
 *
 * - acumularPuntos(string $clienteId, string $montoTotal, ?string $ventaId = null): void
 * - deshacerPuntos(string $ventaId, string $usuarioId): void
 *
 * Ambos corren DENTRO de la transaccion del invocador cuando ya hay una
 * activa (DatabaseInterface::transactional anida), y NUNCA rompen la venta:
 * si el cliente no existe/esta inactivo o no hay programa activo, retornan
 * en silencio (la venta no debe fallar por la lealtad).
 *
 * LFPDPPP: el consentimiento de datos (PENDIENTE/ACEPTADO/RECHAZADO) se
 * registra con fecha y canal; solo con consentimiento ACEPTADO se estampa la
 * fecha/canal. El programa de lealtad acumula puntos de clientes ACTIVOS con
 * independencia del consentimiento de MARKETING (los datos de contacto solo
 * se usan para marketing cuando consentimiento_datos = ACEPTADO).
 *
 * Puntos: la acumulacion es bcmul(monto, puntos_por_moneda, 0) — truncamiento
 * que equivale a floor para positivos. Los puntos son contadores ENTEROS, no
 * montos: su aritmetica es nativa permitida (la regla BCMath es para dinero).
 */
final class ClientesService
{
    public function __construct(
        private readonly DatabaseInterface $db,
        private readonly ClientesRepository $clientes,
        private readonly AuditLogger $auditor,
        private readonly Config $config
    ) {
    }

    // ------------------------------------------------------------------
    // Contratos de la seccion 7 (consumidos por Ventas/POS)
    // ------------------------------------------------------------------

    /**
     * Acumula puntos por una compra y recalcula el nivel del cliente.
     *
     * - Cliente inexistente o inactivo: retorno silencioso (documentado: la
     *   venta no debe fallar por el cliente).
     * - Sin programa de lealtad activo: retorno silencioso.
     * - puntos = floor(montoTotal x puntos_por_moneda) via bcmul escala 0.
     * - nivel: puntos >= nivel_oro => ORO; >= nivel_plata => PLATA; si no BRONCE.
     * - Inserta historial tipo COMPRA con descripcion 'Compra por ${monto}'
     *   y, cuando llega ventaId, ' (venta {id})' — la marca con la que
     *   deshacerPuntos localiza el evento.
     */
    public function acumularPuntos(string $clienteId, string $montoTotal, ?string $ventaId = null): void
    {
        $cliente = $this->clientes->find($clienteId);
        if ($cliente === null || !self::esActivo($cliente['activo'])) {
            return;
        }

        $programa = $this->clientes->programaActivo();
        if ($programa === null) {
            return;
        }

        try {
            $monto = Money::fromString($montoTotal);
        } catch (InvalidArgumentException) {
            // Contrato defensivo: un monto malformado no debe romper la venta.
            return;
        }

        $puntos = (int) bcmul($monto->amount(), (string) $programa['puntos_por_moneda'], 0);
        if ($puntos <= 0) {
            return;
        }

        $nuevosPuntos = (int) $cliente['puntos'] + $puntos;
        $nivel = $this->nivelPara($nuevosPuntos, $programa);

        $descripcion = 'Compra por ' . $monto->format('MXN');
        if ($ventaId !== null && $ventaId !== '') {
            $descripcion .= ' (venta ' . $ventaId . ')';
        }

        $this->db->transactional(function () use ($clienteId, $nuevosPuntos, $nivel, $puntos, $descripcion): void {
            $this->clientes->update($clienteId, [
                'puntos' => $nuevosPuntos,
                'nivel' => $nivel,
            ]);
            $this->clientes->insertarHistorial([
                'id' => new_id(),
                'cliente_id' => $clienteId,
                'tipo_evento' => 'COMPRA',
                'descripcion' => $descripcion,
                'puntos_ganados' => $puntos,
                'puntos_gastados' => 0,
                'fecha_evento' => now_utc(),
            ]);
        });

        $this->auditor->log('CLIENTE_PUNTOS_ACUMULADOS', 'CLIENTE', $clienteId, null, null, [
            'puntos_ganados' => $puntos,
            'puntos_totales' => $nuevosPuntos,
            'nivel' => $nivel,
            'venta_id' => $ventaId,
        ]);
    }

    /**
     * Revierte los puntos de una venta anulada.
     *
     * Busca el evento COMPRA de la venta en el historial (por descripcion
     * LIKE, ver el trade-off documentado en ClientesRepository::compraPorVenta),
     * resta los puntos ganados (con clamp a 0 si el cliente ya los gasto: el
     * saldo nunca queda negativo), recalcula el nivel y registra el evento
     * COMPRA_ANULADA con los puntos revertidos en puntos_gastados.
     *
     * Si no hay evento de esa venta (venta sin cliente o sin puntos), retorna
     * en silencio: la anulacion no debe fallar por la lealtad.
     */
    public function deshacerPuntos(string $ventaId, string $usuarioId): void
    {
        $evento = $this->clientes->compraPorVenta($ventaId);
        if ($evento === null) {
            return;
        }

        $cliente = $this->clientes->find((string) $evento['cliente_id']);
        if ($cliente === null) {
            return;
        }

        $puntosRevertidos = (int) $evento['puntos_ganados'];
        if ($puntosRevertidos <= 0) {
            return;
        }

        $actuales = (int) $cliente['puntos'];
        $nuevosPuntos = max(0, $actuales - $puntosRevertidos); // clamp a 0.

        $programa = $this->clientes->programaActivo();
        $nivel = $programa !== null
            ? $this->nivelPara($nuevosPuntos, $programa)
            : (string) $cliente['nivel'];

        $this->db->transactional(
            function () use ($cliente, $nuevosPuntos, $nivel, $puntosRevertidos, $ventaId): void {
                $this->clientes->update((string) $cliente['id'], [
                    'puntos' => $nuevosPuntos,
                    'nivel' => $nivel,
                ]);
                $this->clientes->insertarHistorial([
                    'id' => new_id(),
                    'cliente_id' => (string) $cliente['id'],
                    'tipo_evento' => 'COMPRA_ANULADA',
                    'descripcion' => sprintf('Anulación de la venta %s', $ventaId),
                    'puntos_ganados' => 0,
                    'puntos_gastados' => $puntosRevertidos,
                    'fecha_evento' => now_utc(),
                ]);
            }
        );

        $this->auditor->log('CLIENTE_PUNTOS_REVERTIDOS', 'CLIENTE', (string) $cliente['id'], null, null, [
            'venta_id' => $ventaId,
            'puntos_revertidos' => $puntosRevertidos,
            'puntos_totales' => $nuevosPuntos,
            'nivel' => $nivel,
            'acoto_a_cero' => $nuevosPuntos === 0,
            'usuario_id' => $usuarioId,
        ]);
    }

    // ------------------------------------------------------------------
    // CRUD de clientes
    // ------------------------------------------------------------------

    /**
     * Listado paginado con busqueda por nombre/telefono/email.
     *
     * @param array{buscar?: string, activo?: bool} $filtros
     * @return array{data: array<int, array<string, mixed>>, total: int, pagina: int, por_pagina: int}
     */
    public function listar(int $pagina = 1, array $filtros = []): array
    {
        $resultado = $this->clientes->buscar(
            max(1, $pagina),
            (int) $this->config->get('app.por_pagina', 20),
            trim((string) ($filtros['buscar'] ?? '')),
            array_key_exists('activo', $filtros) ? (bool) $filtros['activo'] : null
        );
        return [
            'data' => $resultado['rows'],
            'total' => $resultado['total'],
            'pagina' => $resultado['pagina'],
            'por_pagina' => $resultado['por_pagina'],
        ];
    }

    /**
     * Detalle de un cliente con resumen de lealtad.
     *
     * @return array<string, mixed>
     */
    public function detalle(string $clienteId): array
    {
        $cliente = $this->findOrFail($clienteId);
        $cliente['resumen'] = $this->resumen($clienteId);
        return $cliente;
    }

    /**
     * Crea un cliente y devuelve su id.
     *
     * LFPDPPP: con consentimiento ACEPTADO se exige el canal y se estampa la
     * fecha; consentimiento por defecto PENDIENTE. email es UNIQUE y nullable.
     *
     * @param array<string, mixed> $datos
     */
    public function crear(array $datos): string
    {
        $datos = $this->validar($datos, null);

        $id = $this->clientes->insert([
            'nombre' => $datos['nombre'],
            'telefono' => $datos['telefono'],
            'email' => $datos['email'],
            'direccion' => $datos['direccion'],
            'fecha_nacimiento' => $datos['fecha_nacimiento'],
            'consentimiento_datos' => $datos['consentimiento_datos'],
            'consentimiento_fecha' => $datos['consentimiento_fecha'],
            'consentimiento_canal' => $datos['consentimiento_canal'],
            'notas' => $datos['notas'],
            'activo' => 1,
            'puntos' => 0,
            'nivel' => 'BRONCE',
        ]);

        $this->auditor->log('CLIENTE_CREADO', 'CLIENTE', $id, null, $this->clientes->find($id));
        return $id;
    }

    /**
     * Actualiza un cliente (solo campos presentes). Un cambio de
     * consentimiento re-estampa la fecha; pasar a ACEPTADO exige canal.
     *
     * @param array<string, mixed> $datos
     * @return array<string, mixed>
     */
    public function actualizar(string $clienteId, array $datos): array
    {
        $actual = $this->findOrFail($clienteId);
        $sano = $this->validar($datos, $actual);

        $cambios = [];
        foreach (['nombre', 'telefono', 'email', 'direccion', 'fecha_nacimiento', 'notas'] as $campo) {
            if (array_key_exists($campo, $sano)) {
                $cambios[$campo] = $sano[$campo];
            }
        }
        if (array_key_exists('consentimiento_datos', $sano)) {
            $cambios['consentimiento_datos'] = $sano['consentimiento_datos'];
            $cambios['consentimiento_fecha'] = now_utc();
            $cambios['consentimiento_canal'] = $sano['consentimiento_canal']
                ?? ($actual['consentimiento_canal'] ?? null);
        }
        if (array_key_exists('activo', $sano)) {
            $cambios['activo'] = $sano['activo'] ? 1 : 0;
        }

        if ($cambios !== []) {
            $this->clientes->update($clienteId, $cambios);
        }

        $nuevo = $this->clientes->find($clienteId);
        $this->auditor->log('CLIENTE_ACTUALIZADO', 'CLIENTE', $clienteId, $actual, $nuevo);
        return $nuevo;
    }

    /** Soft delete de un cliente: activo = 0. */
    public function eliminar(string $clienteId): void
    {
        $actual = $this->findOrFail($clienteId);
        $this->clientes->update($clienteId, ['activo' => 0]);
        $this->auditor->log('CLIENTE_ELIMINADO', 'CLIENTE', $clienteId, $actual, $this->clientes->find($clienteId));
    }

    // ------------------------------------------------------------------
    // Lealtad: historial, niveles, redenciones
    // ------------------------------------------------------------------

    /**
     * Historial de un cliente: eventos + resumen de puntos.
     *
     * DOCUMENTADO: el detalle de ventas vive en el modulo Ventas (filtro
     * cliente_id); aqui el 'historial de compras' son los eventos de
     * historial_clientes (visitas, compras, redenciones, anotaciones) mas las
     * estadisticas de puntos.
     *
     * @return array{cliente: array<string, mixed>, eventos: array<int, array<string, mixed>>, resumen: array<string, int|string>}
     */
    public function historial(string $clienteId): array
    {
        $cliente = $this->findOrFail($clienteId);
        return [
            'cliente' => [
                'id' => $cliente['id'],
                'nombre' => $cliente['nombre'],
                'puntos' => (int) $cliente['puntos'],
                'nivel' => (string) $cliente['nivel'],
            ],
            'eventos' => $this->clientes->historial($clienteId),
            'resumen' => $this->resumen($clienteId),
        ];
    }

    /**
     * Programa de lealtad activo con umbrales de nivel y recompensas.
     *
     * @return array<string, mixed>
     */
    public function niveles(): array
    {
        $programa = $this->clientes->programaActivo();
        if ($programa === null) {
            throw new NotFoundException('No hay un programa de lealtad activo.');
        }

        $programa['niveles'] = [
            ['nivel' => 'BRONCE', 'puntos_minimos' => (int) $programa['nivel_bronce']],
            ['nivel' => 'PLATA', 'puntos_minimos' => (int) $programa['nivel_plata']],
            ['nivel' => 'ORO', 'puntos_minimos' => (int) $programa['nivel_oro']],
        ];
        $programa['recompensas'] = $this->clientes->recompensasDePrograma((string) $programa['id']);
        return $programa;
    }

    /**
     * Redime una recompensa: descuenta puntos y registra la redencion.
     *
     * - Recompensa inexistente o inactiva: NotFoundException.
     * - Puntos insuficientes: ConflictException
     *   'Puntos insuficientes: tiene {x}, requiere {y}.'
     */
    public function redimirRecompensa(string $clienteId, string $recompensaId, ?string $ventaId, string $usuarioId): void
    {
        $cliente = $this->findOrFail($clienteId);

        $recompensa = $this->clientes->encontrarRecompensa($recompensaId);
        if ($recompensa === null || !self::esActivo($recompensa['activo'] ?? 0)) {
            throw new NotFoundException('La recompensa indicada no existe o está inactiva.');
        }

        $puntos = (int) $cliente['puntos'];
        $requiere = (int) $recompensa['puntos_requeridos'];
        if ($puntos < $requiere) {
            throw new ConflictException(sprintf('Puntos insuficientes: tiene %d, requiere %d.', $puntos, $requiere));
        }

        $nuevosPuntos = $puntos - $requiere;
        $programa = $this->clientes->programaActivo();
        $nivel = $programa !== null
            ? $this->nivelPara($nuevosPuntos, $programa)
            : (string) $cliente['nivel'];

        $this->db->transactional(
            function () use ($cliente, $recompensa, $ventaId, $usuarioId, $nuevosPuntos, $nivel, $requiere): void {
                $this->clientes->update((string) $cliente['id'], [
                    'puntos' => $nuevosPuntos,
                    'nivel' => $nivel,
                ]);
                $this->clientes->insertarRedencion([
                    'id' => new_id(),
                    'cliente_id' => (string) $cliente['id'],
                    'recompensa_id' => (string) $recompensa['id'],
                    'puntos_gastados' => $requiere,
                    'venta_id' => $ventaId,
                    'usuario_id' => $usuarioId,
                    'fecha' => now_utc(),
                ]);
                $this->clientes->insertarHistorial([
                    'id' => new_id(),
                    'cliente_id' => (string) $cliente['id'],
                    'tipo_evento' => 'REDENCION',
                    'descripcion' => sprintf('Recompensa "%s" redimida', (string) $recompensa['nombre']),
                    'puntos_ganados' => 0,
                    'puntos_gastados' => $requiere,
                    'fecha_evento' => now_utc(),
                ]);
            }
        );

        $this->auditor->log('RECOMPENSA_REDIMIDA', 'CLIENTE', $clienteId, null, null, [
            'recompensa_id' => $recompensaId,
            'puntos_gastados' => $requiere,
            'puntos_restantes' => $nuevosPuntos,
            'venta_id' => $ventaId,
            'usuario_id' => $usuarioId,
        ]);
    }

    /** @return array<string, mixed> */
    public function findOrFail(string $clienteId): array
    {
        $cliente = $this->clientes->find($clienteId);
        if ($cliente === null) {
            throw new NotFoundException('El cliente indicado no existe.');
        }
        return $cliente;
    }

    // ------------------------------------------------------------------
    // Privados
    // ------------------------------------------------------------------

    /**
     * Nivel del programa para un total de puntos: >= nivel_oro => ORO,
     * >= nivel_plata => PLATA, si no BRONCE (nivel_bronce es el piso).
     *
     * @param array<string, mixed> $programa
     */
    private function nivelPara(int $puntos, array $programa): string
    {
        if ($puntos >= (int) $programa['nivel_oro']) {
            return 'ORO';
        }
        if ($puntos >= (int) $programa['nivel_plata']) {
            return 'PLATA';
        }
        return 'BRONCE';
    }

    /**
     * Resumen de lealtad de un cliente (puntos, nivel y totales de historial).
     *
     * @return array<string, int|string>
     */
    private function resumen(string $clienteId): array
    {
        $cliente = $this->clientes->find($clienteId) ?? [];
        $totales = $this->clientes->resumenHistorial($clienteId);
        return [
            'puntos' => (int) ($cliente['puntos'] ?? 0),
            'nivel' => (string) ($cliente['nivel'] ?? 'BRONCE'),
            'eventos_total' => $totales['eventos'],
            'puntos_ganados_totales' => $totales['puntos_ganados'],
            'puntos_gastados_totales' => $totales['puntos_gastados'],
        ];
    }

    /**
     * Validacion comun de crear/actualizar (mismas reglas del modulo
     * Clientes del sistema anterior). En actualizacion solo se devuelven los
     * campos presentes.
     *
     * @param array<string, mixed> $datos
     * @param array<string, mixed>|null $actual
     * @return array<string, mixed>
     */
    private function validar(array $datos, ?array $actual): array
    {
        $esCreacion = $actual === null;
        $errores = [];
        $sano = [];

        $nombre = trim((string) ($datos['nombre'] ?? ''));
        if ($nombre === '' && ($esCreacion || array_key_exists('nombre', $datos))) {
            $errores['nombre'][] = 'El campo nombre es obligatorio.';
        } elseif ($nombre !== '') {
            if (mb_strlen($nombre) > 255) {
                $errores['nombre'][] = 'El campo nombre no debe exceder 255 caracteres.';
            } else {
                $sano['nombre'] = $nombre;
            }
        }

        // email: opcional, formato y UNIQUE contra la tabla.
        if (array_key_exists('email', $datos)) {
            $email = trim((string) ($datos['email'] ?? ''));
            if ($email !== '') {
                if (filter_var($email, FILTER_VALIDATE_EMAIL) === false) {
                    $errores['email'][] = 'El campo email debe ser un correo electrónico válido.';
                } else {
                    $duplicado = $this->clientes->findOneBy(['email' => $email]);
                    if ($duplicado !== null && ($esCreacion || $duplicado['id'] !== $actual['id'])) {
                        throw new ConflictException('Ya existe un cliente con ese correo electrónico.');
                    }
                    $sano['email'] = $email;
                }
            } else {
                $sano['email'] = null;
            }
        } elseif ($esCreacion) {
            $sano['email'] = null;
        }

        foreach (['telefono', 'direccion', 'notas'] as $campo) {
            if (!array_key_exists($campo, $datos)) {
                if ($esCreacion) {
                    $sano[$campo] = null;
                }
                continue;
            }
            $valor = $datos[$campo];
            if ($valor !== null && mb_strlen((string) $valor) > 255 && $campo === 'telefono') {
                $errores['telefono'][] = 'El campo telefono no debe exceder 255 caracteres.';
                continue;
            }
            $valor = $valor === null ? null : trim((string) $valor);
            $sano[$campo] = $valor === '' ? null : $valor;
        }

        // fecha_nacimiento: 'Y-m-d' opcional.
        if (array_key_exists('fecha_nacimiento', $datos)) {
            $fecha = trim((string) ($datos['fecha_nacimiento'] ?? ''));
            if ($fecha === '') {
                $sano['fecha_nacimiento'] = null;
            } else {
                $dt = DateTimeImmutable::createFromFormat('Y-m-d', $fecha);
                if ($dt === false || $dt->format('Y-m-d') !== $fecha) {
                    $errores['fecha_nacimiento'][] = 'El campo fecha_nacimiento debe ser una fecha válida (YYYY-MM-DD).';
                } else {
                    $sano['fecha_nacimiento'] = $fecha . ' 00:00:00';
                }
            }
        } elseif ($esCreacion) {
            $sano['fecha_nacimiento'] = null;
        }

        // Consentimiento LFPDPPP. En creacion, por defecto PENDIENTE; con
        // ACEPTADO se exige el canal y se estampa la fecha.
        if (array_key_exists('consentimiento_datos', $datos) || $esCreacion) {
            $consentimiento = strtoupper(trim((string) ($datos['consentimiento_datos'] ?? 'PENDIENTE')));
            if (!in_array($consentimiento, ['PENDIENTE', 'ACEPTADO', 'RECHAZADO'], true)) {
                $errores['consentimiento_datos'][] =
                    'El campo consentimiento_datos debe ser PENDIENTE, ACEPTADO o RECHAZADO.';
            } else {
                $canal = trim((string) ($datos['consentimiento_canal'] ?? ''));
                if ($consentimiento === 'ACEPTADO' && $canal === '') {
                    $errores['consentimiento_canal'][] =
                        'El consentimiento aceptado exige declarar el canal (p.ej. VERBAL, ESCRITO, WEB).';
                } else {
                    $sano['consentimiento_datos'] = $consentimiento;
                    $sano['consentimiento_canal'] = $canal === '' ? null : $canal;
                    // La fecha se estampa con el reloj de la aplicacion.
                    $sano['consentimiento_fecha'] = $consentimiento === 'ACEPTADO' ? now_utc() : null;
                }
            }
        }

        if (!$esCreacion && array_key_exists('activo', $datos)) {
            $sano['activo'] = in_array($datos['activo'], [true, 1, '1', 'true'], true);
        }

        if ($errores !== []) {
            throw new ValidationException('Datos de entrada inválidos.', $errores);
        }

        return $sano;
    }

    /**
     * Normaliza el booleano activo tal como lo devuelven los tres drivers.
     */
    private static function esActivo(mixed $valor): bool
    {
        return $valor === true || $valor === 1 || $valor === '1';
    }
}
