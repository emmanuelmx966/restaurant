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
 * @latest edition 2026-12-31
 */

declare(strict_types=1);

namespace Cig\Modules\Caja;

use Cig\Core\ConflictException;
use Cig\Core\Database\BaseRepository;
use Cig\Core\Database\DatabaseInterface;
use Cig\Core\Database\QueryBuilder;
use Cig\Core\Money;
use Cig\Modules\Ventas\VentasRepository;
use Closure;
use function Cig\Core\new_id;
use function Cig\Core\now_utc;

/**
 * Repositorio de la caja (cierres_caja + gastos_operativos).
 *
 * REGLA DE MODULOS: los totales de ventas en efectivo de un cierre NO se
 * recalculan aqui con SQL sobre pagos_venta (tabla del modulo Ventas): se
 * consumen de VentasRepository::totalEfectivoPorCierre (contrato publico),
 * que acumula con Money. Este repositorio solo suma SU tabla gastos_operativos.
 */
final class CajaRepository extends BaseRepository
{
    /**
     * Candado asesor de la caja (correccion TASK-PENTEST-001-30-12-2026):
     * serializa apertura, cierre, registro de ventas y anulaciones entre
     * peticiones concurrentes. Espacio 910xxx reservado a folios/candados
     * del sistema (VENTAS usa 910010).
     */
    public const LOCK_CAJA = 910020;

    /** cierres_caja usa fecha_apertura/fecha_cierre, no creado_en/actualizado_en. */
    protected bool $conTimestamps = false;

    public function __construct(
        DatabaseInterface $db,
        QueryBuilder $qb,
        private readonly VentasRepository $ventas
    ) {
        parent::__construct($db, $qb, 'cierres_caja');
    }

    /**
     * Toma el candado asesor de la caja. Requiere transaccion activa del
     * llamador (pg_advisory_xact_lock se libera en el commit/rollback; el
     * GET_LOCK de MySQL vive hasta el cierre de la conexion al final de la
     * peticion). SQLite es no-op (pruebas de un solo proceso).
     */
    public function tomarCandado(): void
    {
        $this->qb->advisoryLock(self::LOCK_CAJA);
    }

    /**
     * Ejecuta $fn dentro de una transaccion propia con el candado de caja
     * tomado. Es el punto de serializacion de apertura y cierre.
     *
     * @template T
     * @param Closure(): T $fn
     * @return T
     */
    public function conCandado(Closure $fn): mixed
    {
        return $this->db->transactional(function () use ($fn): mixed {
            $this->qb->advisoryLock(self::LOCK_CAJA);
            return $fn();
        });
    }

    /**
     * Apertura serializada: candado + re-verificacion DENTRO de la transaccion.
     * Dos aperturas simultaneas ya no pueden crear dos sesiones activas
     * (la comprobacion previa fuera de transaccion tenia una ventana TOCTOU).
     *
     * @param array<string, mixed> $datos INSERT INTO cierres_caja
     */
    public function abrirConCandado(array $datos): string
    {
        return $this->conCandado(function () use ($datos): string {
            if ($this->sesionActiva() !== null) {
                throw new ConflictException('Ya existe una caja abierta.');
            }
            return $this->insertarCierre($datos);
        });
    }

    /**
     * CONTRATO (seccion 7): sesion de caja activa (fecha_cierre IS NULL) o
     * null. El servicio garantiza que a lo sumo exista una (la apertura
     * rechaza abrir con sesion activa).
     *
     * @return array<string, mixed>|null
     */
    public function sesionActiva(): ?array
    {
        [$sql, $params] = $this->qb->select(
            'cierres_caja',
            ['*'],
            ['fecha_cierre IS' => null],
            ['fecha_apertura' => 'DESC'],
            1
        );
        return $this->db->queryOne($sql, $params);
    }

    /** @param array<string, mixed> $datos INSERT INTO cierres_caja @return string id */
    public function insertarCierre(array $datos): string
    {
        return $this->insert($datos);
    }

    /**
     * Congela el cierre: totales finales + fecha_cierre = now UTC.
     *
     * Correccion TASK-PENTEST-001-30-12-2026: el UPDATE exige que la sesion
     * SIGA abierta (fecha_cierre IS NULL) y verifica las filas afectadas; si
     * otra peticion cerro primero, lanza ConflictException en lugar de
     * sobrescribir silenciosamente el cierre ya congelado.
     *
     * @param array<string, mixed> $totales columnas finales del cierre
     */
    public function cerrarCierre(string $id, array $totales): void
    {
        $totales['fecha_cierre'] = now_utc();
        [$sql, $params] = $this->qb->update(
            $this->table,
            $totales,
            ['id' => $id, 'fecha_cierre IS' => null]
        );
        if ($this->db->execute($sql, $params) !== 1) {
            throw new ConflictException('La sesión de caja ya fue cerrada por otra petición.');
        }
    }

    /**
     * Gastos operativos del cierre, paginados (mas recientes primero).
     *
     * @return array{rows: array<int, array<string, mixed>>, total: int, pagina: int, por_pagina: int}
     */
    public function gastos(string $cierreId, int $pagina = 1, int $porPagina = 20): array
    {
        $pagina = max(1, $pagina);
        $porPagina = max(1, $porPagina);
        $offset = ($pagina - 1) * $porPagina;
        $where = ['cierre_caja_id' => $cierreId];

        [$sqlCount, $paramsCount] = $this->qb->count('gastos_operativos', $where);
        $total = (int) $this->db->scalar($sqlCount, $paramsCount);

        [$sql, $params] = $this->qb->select(
            'gastos_operativos',
            ['*'],
            $where,
            ['fecha_hora' => 'DESC'],
            $porPagina,
            $offset
        );
        return [
            'rows' => $this->db->query($sql, $params),
            'total' => $total,
            'pagina' => $pagina,
            'por_pagina' => $porPagina,
        ];
    }

    /** @param array<string, mixed> $datos INSERT INTO gastos_operativos @return string id */
    public function insertarGasto(array $datos): string
    {
        if (!array_key_exists('id', $datos) || $datos['id'] === null || $datos['id'] === '') {
            $datos = ['id' => new_id()] + $datos;
        }
        [$sql, $params] = $this->qb->insert('gastos_operativos', $datos);
        $this->db->execute($sql, $params);
        return (string) $datos['id'];
    }

    /**
     * CONTRATO para otros modulos (p. ej. Compras al pagar una cuenta por
     * pagar con gasto operativo): registra un gasto en la SESION ACTIVA y
     * devuelve el id del gasto. Corre DENTRO de la transaccion del llamador
     * (igual que el resto de metodos del repositorio). Sin sesion activa no
     * hay turno al que imputar el gasto: ConflictException.
     */
    public function insertaGasto(string $descripcion, string $monto, string $moneda, string $usuarioId): string
    {
        $sesion = $this->sesionActiva();
        if ($sesion === null) {
            throw new ConflictException('No hay una sesión de caja abierta.');
        }
        return $this->insertarGasto([
            'cierre_caja_id' => (string) $sesion['id'],
            'usuario_id' => $usuarioId,
            'descripcion' => $descripcion,
            'monto' => $monto,
            'moneda' => strtoupper(trim($moneda)),
            'fecha_hora' => now_utc(),
        ]);
    }

    /**
     * Resumen del cierre: ventas en efectivo por moneda (via contrato de
     * VentasRepository) y gastos por moneda (tabla propia, acumulados con
     * Money en la aplicacion, no en el motor).
     *
     * @return array{ventas_efectivo_mxn: string, ventas_efectivo_usd: string, gastos_mxn: string, gastos_usd: string}
     */
    public function resumen(string $cierreId): array
    {
        $ventas = $this->ventas->totalEfectivoPorCierre($cierreId);

        $filas = $this->db->query(
            'SELECT moneda, monto FROM gastos_operativos WHERE cierre_caja_id = :cierre',
            ['cierre' => $cierreId]
        );
        $gastos = ['MXN' => Money::zero(), 'USD' => Money::zero()];
        foreach ($filas as $fila) {
            $moneda = (string) ($fila['moneda'] ?? '');
            if (!array_key_exists($moneda, $gastos)) {
                continue; // el CHECK del esquema garantiza MXN|USD
            }
            $gastos[$moneda] = $gastos[$moneda]->add(Money::fromString((string) $fila['monto']));
        }

        return [
            'ventas_efectivo_mxn' => $ventas['MXN'],
            'ventas_efectivo_usd' => $ventas['USD'],
            'gastos_mxn' => $gastos['MXN']->amount(),
            'gastos_usd' => $gastos['USD']->amount(),
        ];
    }
}
