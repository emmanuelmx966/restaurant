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

namespace Cig\Modules\Ventas;

use Cig\Core\Database\BaseRepository;
use Cig\Core\Database\DatabaseInterface;
use Cig\Core\Database\QueryBuilder;
use Cig\Core\Money;
use function Cig\Core\new_id;

/**
 * Repositorio de la venta transaccional (tablas ventas, items_venta,
 * modificadores_aplicados_venta, pagos_venta y descuentos_aplicados).
 *
 * Politica de precios congelados (heredada del sistema anterior): items_venta
 * persiste SOLO ids + precio_unitario_congelado + subtotal; los NOMBRES de
 * producto/variante NO se congelan en items_venta (el esquema no tiene
 * columnas de copia para ellos, solo modificadores_aplicados_venta congela
 * nombre y precio). porId() resuelve el nombre ACTUAL via JOIN a
 * productos/variantes para la vista de venta; si un producto cambia de nombre
 * despues de la venta, el desglose muestra el nombre vigente, mientras el
 * importe queda congelado. Lecturas de tablas ajenas (productos/variantes)
 * documentadas: solo para presentacion, nunca escritura.
 */
final class VentasRepository extends BaseRepository
{
    /** Candado asesor del folio numero_venta (DEVELOPMENT.md seccion 8). */
    public const LOCK_NUMERO_VENTA = 910010;

    /** ventas usa fecha_hora, no creado_en/actualizado_en. */
    protected bool $conTimestamps = false;

    public function __construct(DatabaseInterface $db, QueryBuilder $qb)
    {
        parent::__construct($db, $qb, 'ventas');
    }

    /**
     * Siguiente folio de venta: candado asesor + COALESCE(MAX(numero_venta),0)+1.
     *
     * DEBE llamarse DENTRO de la transaccion del servicio llamador (regla
     * anti-folios-duplicados del sistema anterior): el candado pgsql se
     * retiene hasta el commit y el MAX ve la propia transaccion.
     */
    public function siguienteNumeroVenta(): int
    {
        return $this->nextFolio('numero_venta', self::LOCK_NUMERO_VENTA);
    }

    /** @param array<string, mixed> $datos INSERT INTO ventas @return string id */
    public function insertarVenta(array $datos): string
    {
        return $this->insert($datos);
    }

    /** @param array<string, mixed> $datos INSERT INTO items_venta @return string id */
    public function insertarItem(array $datos): string
    {
        return $this->insertarEn('items_venta', $datos);
    }

    /** @param array<string, mixed> $datos INSERT INTO modificadores_aplicados_venta */
    public function insertarModificadorAplicado(array $datos): void
    {
        $this->insertarEn('modificadores_aplicados_venta', $datos);
    }

    /** @param array<string, mixed> $datos INSERT INTO pagos_venta */
    public function insertarPago(array $datos): void
    {
        $this->insertarEn('pagos_venta', $datos);
    }

    /** @param array<string, mixed> $datos INSERT INTO descuentos_aplicados */
    public function insertarDescuento(array $datos): void
    {
        $this->insertarEn('descuentos_aplicados', $datos);
    }

    /**
     * Venta completa para la vista: fila de ventas + subarrays items (con
     * nombre ACTUAL de producto/variante por JOIN y sus modificadores
     * congelados), pagos y descuentos. null si no existe.
     *
     * @return array<string, mixed>|null
     */
    public function porId(string $id): ?array
    {
        $venta = $this->find($id);
        if ($venta === null) {
            return null;
        }

        $items = $this->db->query(
            'SELECT iv.*, p.nombre AS nombre_producto, v.nombre AS nombre_variante'
            . ' FROM items_venta iv'
            . ' LEFT JOIN productos p ON p.id = iv.producto_id'
            . ' LEFT JOIN variantes v ON v.id = iv.variante_id'
            . ' WHERE iv.venta_id = :venta_id',
            ['venta_id' => $id]
        );
        foreach ($items as $indice => $item) {
            $items[$indice]['modificadores'] = $this->db->query(
                'SELECT * FROM modificadores_aplicados_venta WHERE item_venta_id = :item_id',
                ['item_id' => (string) $item['id']]
            );
        }
        $venta['items'] = $items;
        $venta['pagos'] = $this->db->query(
            'SELECT * FROM pagos_venta WHERE venta_id = :venta_id',
            ['venta_id' => $id]
        );
        $venta['descuentos'] = $this->db->query(
            'SELECT * FROM descuentos_aplicados WHERE venta_id = :venta_id',
            ['venta_id' => $id]
        );
        return $venta;
    }

    /**
     * Listado paginado con filtros: estado (COMPLETADA|ANULADA), fecha_desde y
     * fecha_hasta (YYYY-MM-DD, rango inclusive sobre fecha_hora), usuario_id,
     * mesa_id y cliente_id. El servicio pasa por_pagina desde config
     * app.por_pagina; 20 es solo el respaldo del parametro opcional.
     *
     * @param array<string, mixed> $filtros
     * @return array{rows: array<int, array<string, mixed>>, total: int, pagina: int, por_pagina: int}
     */
    public function listado(array $filtros, int $pagina = 1, ?int $porPagina = null): array
    {
        $where = [];
        $estado = trim((string) ($filtros['estado'] ?? ''));
        if ($estado !== '') {
            $where['estado'] = $estado;
        }
        $fechaDesde = trim((string) ($filtros['fecha_desde'] ?? ''));
        if ($fechaDesde !== '') {
            $where['fecha_hora >='] = $fechaDesde . ' 00:00:00';
        }
        $fechaHasta = trim((string) ($filtros['fecha_hasta'] ?? ''));
        if ($fechaHasta !== '') {
            $where['fecha_hora <='] = $fechaHasta . ' 23:59:59';
        }
        foreach (['usuario_id', 'mesa_id', 'cliente_id'] as $campo) {
            $valor = trim((string) ($filtros[$campo] ?? ''));
            if ($valor !== '') {
                $where[$campo] = $valor;
            }
        }

        return $this->paginate(
            $pagina,
            $porPagina ?? 20,
            $where,
            ['fecha_hora' => 'DESC', 'numero_venta' => 'DESC']
        );
    }

    /**
     * Total de pagos EFECTIVO de las ventas COMPLETADAS de un cierre, agrupado
     * por moneda del PAGO (regla del sistema anterior: la divisa la define
     * cada pago, el efectivo fisico entra al cajon en la divisa entregada).
     * La suma se acumula con Money (BCMath), nunca en el motor, para mantener
     * la exactitud de centavos en los tres drivers.
     *
     * @return array{MXN: string, USD: string}
     */
    public function totalEfectivoPorCierre(string $cierreId): array
    {
        $filas = $this->db->query(
            'SELECT pv.moneda, pv.monto_pagado'
            . ' FROM pagos_venta pv'
            . ' INNER JOIN ventas v ON v.id = pv.venta_id'
            . ' WHERE pv.metodo = :metodo AND v.cierre_caja_id = :cierre AND v.estado = :estado',
            ['metodo' => 'EFECTIVO', 'cierre' => $cierreId, 'estado' => 'COMPLETADA']
        );
        $totales = ['MXN' => Money::zero(), 'USD' => Money::zero()];
        foreach ($filas as $fila) {
            $moneda = (string) ($fila['moneda'] ?? '');
            if (!array_key_exists($moneda, $totales)) {
                continue; // el CHECK del esquema garantiza MXN|USD
            }
            $totales[$moneda] = $totales[$moneda]->add(Money::fromString((string) $fila['monto_pagado']));
        }
        return ['MXN' => $totales['MXN']->amount(), 'USD' => $totales['USD']->amount()];
    }

    /**
     * Ventas vinculadas a un cierre (incluye ANULADAS para conciliacion y
     * auditoria; los totales de caja usan totalEfectivoPorCierre que filtra
     * COMPLETADAS).
     *
     * @return array<int, array<string, mixed>>
     */
    public function ventasPorCierre(string $cierreId): array
    {
        return $this->findBy(['cierre_caja_id' => $cierreId], ['fecha_hora' => 'DESC', 'numero_venta' => 'DESC']);
    }

    /**
     * INSERT en una tabla del modulo con id generado por la aplicacion.
     *
     * @param array<string, mixed> $datos
     */
    private function insertarEn(string $tabla, array $datos): string
    {
        if (!array_key_exists('id', $datos) || $datos['id'] === null || $datos['id'] === '') {
            $datos = ['id' => new_id()] + $datos;
        }
        [$sql, $params] = $this->qb->insert($tabla, $datos);
        $this->db->execute($sql, $params);
        return (string) $datos['id'];
    }
}
