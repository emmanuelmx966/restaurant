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

namespace Cig\Modules\Dashboard;

use Cig\Core\Config;
use Cig\Core\Database\DatabaseInterface;
use Cig\Core\Database\QueryBuilder;
use Cig\Core\Money;
use Cig\Modules\Caja\CajaRepository;
use DateTimeImmutable;
use DateTimeZone;

/**
 * KPIs del dashboard en vivo (contrato JSON de la seccion 12 de
 * DEVELOPMENT.md, EXACTO).
 *
 * DECISIONES DOCUMENTADAS:
 *
 * 1. SIN REPOSITORY: el modulo es de solo lectura y agrega 6 tablas de otros
 *    modulos (ventas, pedidos, reservas, productos, clientes, cierres_caja);
 *    un repositorio de tabla unica no aporta. Se usa DatabaseInterface +
 *    QueryBuilder directo (SELECT transversales documentados: lecturas
 *    agregadas, nunca escrituras de tablas ajenas). La sesion de caja SI se
 *    consume por el contrato publico CajaRepository::sesionActiva (seccion 7).
 *
 * 2. ZONA HORARIA: "hoy" y la semana se agrupan en la zona horaria del sistema
 *    (config app.timezone). La fecha local de hoy se calcula EN PHP con
 *    DateTimeZone(tz); la comparacion SQL usa QueryBuilder::dateInTimezone
 *    (mysql CONVERT_TZ, pgsql AT TIME ZONE, sqlite offset).
 *
 * 3. MONTOS: la suma de ventas del dia/semana se acumula con Money en PHP
 *    fila a fila (NUNCA SUM() del motor: preserva la exactitud de centavos en
 *    los tres drivers). El ticket promedio es Money::divide(monto, conteo).
 *
 * 4. ventas_semana: ultimos 7 dias (incluye hoy), orden ASCENDENTE; los dias
 *    sin ventas se incluyen con '0.00'.
 */
final class DashboardService
{
    public function __construct(
        private readonly DatabaseInterface $db,
        private readonly QueryBuilder $qb,
        private readonly Config $config,
        private readonly CajaRepository $caja
    ) {
    }

    /**
     * KPIs del contrato de la seccion 12.
     *
     * @return array<string, mixed>
     */
    public function kpis(): array
    {
        $tzNombre = $this->timezone();
        $tz = new DateTimeZone($tzNombre);
        $hoy = new DateTimeImmutable('now', $tz);
        $hoyLocal = $hoy->format('Y-m-d');

        $ventasHoy = $this->ventasPorDia([$hoyLocal], $hoyLocal, $hoyLocal)[$hoyLocal];
        $moneda = (string) $this->config->get('app.moneda', 'MXN');

        return [
            'ventas_hoy' => [
                'monto' => $ventasHoy['monto']->amount(),
                'conteo' => $ventasHoy['conteo'],
                'moneda' => $moneda,
            ],
            'ticket_promedio' => $ventasHoy['conteo'] > 0
                ? $ventasHoy['monto']->divide((string) $ventasHoy['conteo'])->amount()
                : '0.00',
            'pedidos_activos' => $this->pedidosActivos(),
            'reservas_hoy' => $this->reservasHoy($tzNombre, $hoyLocal),
            'productos_bajo_stock' => $this->productosBajoStock(),
            'clientes_total' => $this->clientesTotal(),
            'caja_abierta' => $this->caja->sesionActiva() !== null,
            'ventas_semana' => $this->ventasSemana($tz, $hoy),
        ];
    }

    // ==========================================================================
    // Privados
    // ==========================================================================

    /** Zona horaria del sistema (config app.timezone). */
    private function timezone(): string
    {
        return (string) $this->config->get('app.timezone', 'America/Tijuana');
    }

    /**
     * Ventas COMPLETADAS de la fecha local hoy: la comparacion de fecha local
     * la hace el motor con dateInTimezone; la suma y el conteo en PHP con Money.
     *
     * @return array{monto: Money, conteo: int}
     */
    private function ventasHoy(string $tz, string $hoyLocal): array
    {
        $expresion = $this->qb->dateInTimezone('fecha_hora', $tz);
        $filas = $this->db->query(
            'SELECT monto_total FROM ventas WHERE estado = :estado AND ' . $expresion . ' = :hoy',
            ['estado' => 'COMPLETADA', 'hoy' => $hoyLocal]
        );
        $monto = Money::zero();
        foreach ($filas as $fila) {
            $monto = $monto->add(Money::fromString((string) $fila['monto_total']));
        }
        return ['monto' => $monto, 'conteo' => count($filas)];
    }

    /**
     * Ventas COMPLETADAS agrupadas por dia local para los dias pedidos.
     * Trae todas las ventas del rango UTC que cubre los dias locales y agrupa
     * en PHP (misma regla: suma con Money, nunca SUM() del motor).
     *
     * @param array<int, string> $dias dias locales YYYY-MM-DD
     * @return array<string, array{monto: Money, conteo: int}> dia => totales
     */
    private function ventasPorDia(array $dias, string $desdeLocal, string $hastaLocal): array
    {
        $totales = [];
        foreach ($dias as $dia) {
            $totales[$dia] = ['monto' => Money::zero(), 'conteo' => 0];
        }

        $tz = new DateTimeZone($this->timezone());
        $inicioUtc = (new DateTimeImmutable($desdeLocal . ' 00:00:00', $tz))
            ->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d H:i:s');
        // Margen de un dia hacia atras y adelante: el dia local se determina
        // con dateInTimezone, el rango UTC solo acota el escaneo.
        $finUtc = (new DateTimeImmutable($hastaLocal . ' 23:59:59', $tz))
            ->setTimezone(new DateTimeZone('UTC'))->modify('+1 day')->format('Y-m-d H:i:s');
        $inicioUtc = (new DateTimeImmutable($inicioUtc))->modify('-1 day')->format('Y-m-d H:i:s');

        $expresion = $this->qb->dateInTimezone('fecha_hora', $this->timezone());
        $filas = $this->db->query(
            'SELECT ' . $expresion . ' AS dia_local, monto_total FROM ventas'
            . ' WHERE estado = :estado AND fecha_hora >= :desde AND fecha_hora <= :hasta',
            ['estado' => 'COMPLETADA', 'desde' => $inicioUtc, 'hasta' => $finUtc]
        );
        foreach ($filas as $fila) {
            $dia = (string) $fila['dia_local'];
            if (!isset($totales[$dia])) {
                continue;
            }
            $totales[$dia]['monto'] = $totales[$dia]['monto']->add(Money::fromString((string) $fila['monto_total']));
            $totales[$dia]['conteo']++;
        }
        return $totales;
    }

    /** Pedidos en estados activos de preparacion/entrega. */
    private function pedidosActivos(): int
    {
        [$sql, $params] = $this->qb->count('pedidos', [
            'estado IN' => ['PENDIENTE', 'EN_PREPARACION', 'LISTO_PARA_RECOGER', 'EN_CAMINO'],
        ]);
        return (int) $this->db->scalar($sql, $params);
    }

    /** Reservas CONFIRMADA cuya fecha local es hoy (decision 2). */
    private function reservasHoy(string $tz, string $hoyLocal): int
    {
        $expresion = $this->qb->dateInTimezone('fecha_hora', $tz);
        return (int) $this->db->scalar(
            'SELECT COUNT(*) FROM reservas WHERE estado = :estado AND ' . $expresion . ' = :hoy',
            ['estado' => 'CONFIRMADA', 'hoy' => $hoyLocal]
        );
    }

    /** Productos activos con stock_general <= stock_minimo. */
    private function productosBajoStock(): int
    {
        // La comparacion entre columnas no la expresa el where de QueryBuilder:
        // SELECT explicito (lectura transversal documentada de productos).
        return (int) $this->db->scalar(
            'SELECT COUNT(*) FROM productos WHERE activo = 1 AND stock_general <= stock_minimo'
        );
    }

    /** Clientes activos. */
    private function clientesTotal(): int
    {
        [$sql, $params] = $this->qb->count('clientes', ['activo' => 1]);
        return (int) $this->db->scalar($sql, $params);
    }

    /**
     * ventas_semana: ultimos 7 dias locales (incluye hoy), ascendente, con
     * '0.00' en los dias sin ventas (decision 4).
     *
     * @return array<int, array{dia: string, monto: string}>
     */
    private function ventasSemana(DateTimeZone $tz, DateTimeImmutable $hoy): array
    {
        $dias = [];
        for ($i = 6; $i >= 0; $i--) {
            $dias[] = $hoy->modify(sprintf('-%d days', $i))->format('Y-m-d');
        }
        $totales = $this->ventasPorDia($dias, $dias[0], $dias[6]);

        $salida = [];
        foreach ($dias as $dia) {
            $salida[] = ['dia' => $dia, 'monto' => $totales[$dia]['monto']->amount()];
        }
        return $salida;
    }
}
