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

namespace Cig\Tests\Unit\Modules\Dashboard;

use Cig\Core\Config;
use Cig\Core\Database\DatabaseInterface;
use Cig\Core\Database\QueryBuilder;
use Cig\Modules\Caja\CajaRepository;
use Cig\Modules\Dashboard\DashboardService;
use Cig\Modules\Ventas\VentasRepository;
use Cig\Tests\Support\DbHelper;
use Cig\Tests\Support\NegocioDb;
use Cig\Tests\Support\ReportesDb;
use DateTimeImmutable;
use DateTimeZone;
use PHPUnit\Framework\TestCase;
use function Cig\Core\now_utc;

/**
 * KPIs del dashboard sobre SQLite con las 14 migraciones reales: contrato de
 * la seccion 12 de DEVELOPMENT.md, sumas Money exactas, conteos y agrupacion
 * por zona horaria del sistema (America/Tijuana en config).
 */
final class DashboardServiceTest extends TestCase
{
    private DatabaseInterface $db;
    private Config $config;
    private DashboardService $service;
    private string $usuarioId;
    private DateTimeZone $tz;

    protected function setUp(): void
    {
        $this->db = NegocioDb::crear();
        $this->config = DbHelper::config();
        $this->usuarioId = ReportesDb::seedUsuario($this->db);
        $this->tz = new DateTimeZone((string) $this->config->get('app.timezone', 'America/Tijuana'));

        $this->service = new DashboardService(
            $this->db,
            new QueryBuilder('sqlite'),
            $this->config,
            new CajaRepository($this->db, new QueryBuilder('sqlite'), new VentasRepository($this->db, new QueryBuilder('sqlite')))
        );
    }

    public function testKpisVacios(): void
    {
        $kpis = $this->service->kpis();

        self::assertSame(['monto' => '0.00', 'conteo' => 0, 'moneda' => 'MXN'], $kpis['ventas_hoy']);
        self::assertSame('0.00', $kpis['ticket_promedio']);
        self::assertSame(0, $kpis['pedidos_activos']);
        self::assertSame(0, $kpis['reservas_hoy']);
        self::assertSame(0, $kpis['productos_bajo_stock']);
        self::assertSame(0, $kpis['clientes_total']);
        self::assertFalse($kpis['caja_abierta']);

        // Semana: 7 dias ascendentes terminando hoy, todos en '0.00'.
        self::assertCount(7, $kpis['ventas_semana']);
        $hoy = (new DateTimeImmutable('now', $this->tz))->format('Y-m-d');
        self::assertSame($hoy, $kpis['ventas_semana'][6]['dia']);
        foreach ($kpis['ventas_semana'] as $dia) {
            self::assertSame('0.00', $dia['monto']);
        }
        $dias = array_column($kpis['ventas_semana'], 'dia');
        $ordenados = $dias;
        sort($ordenados);
        self::assertSame($ordenados, $dias, 'ventas_semana debe ir en orden ascendente');
    }

    public function testKpisConVentasDeHoy(): void
    {
        // Dos ventas COMPLETADA hoy (now_utc cae en el dia local de hoy).
        ReportesDb::seedVenta($this->db, $this->usuarioId, 1, '100.00', now_utc());
        ReportesDb::seedVenta($this->db, $this->usuarioId, 2, '50.50', now_utc());
        // Una ANULADA hoy: no cuenta.
        ReportesDb::seedVenta($this->db, $this->usuarioId, 3, '999.00', now_utc(), 'ANULADA');

        // Pedidos: 2 activos + 1 entregado (no activo).
        ReportesDb::seedPedido($this->db, $this->usuarioId, 1, 'PENDIENTE');
        ReportesDb::seedPedido($this->db, $this->usuarioId, 2, 'EN_CAMINO');
        ReportesDb::seedPedido($this->db, $this->usuarioId, 3, 'ENTREGADO');

        // Reservas: 1 CONFIRMADA hoy, 1 CANCELADA hoy (no cuenta).
        ReportesDb::seedReserva($this->db, $this->usuarioId, 1, now_utc(), 'CONFIRMADA');
        ReportesDb::seedReserva($this->db, $this->usuarioId, 2, now_utc(), 'CANCELADA');

        // Catalogo (stock 100/min 5) + producto bajo stock.
        NegocioDb::seedCatalogo($this->db);
        ReportesDb::seedProductoBajoStock($this->db, NegocioDb::CATEGORIA);

        // Clientes: 1 activo + 1 inactivo (no cuenta).
        NegocioDb::seedCliente($this->db);
        $this->db->execute(
            "INSERT INTO clientes (id, nombre, consentimiento_datos, activo, puntos, creado_en)"
            . " VALUES ('999999999999999999999999', 'Inactivo', 'PENDIENTE', 0, 0, :creado)",
            ['creado' => now_utc()]
        );

        // Caja abierta (cierre directo con fecha_cierre NULL).
        ReportesDb::seedCierre($this->db, $this->usuarioId);

        $kpis = $this->service->kpis();

        self::assertSame(['monto' => '150.50', 'conteo' => 2, 'moneda' => 'MXN'], $kpis['ventas_hoy']);
        // Ticket promedio exacto con Money::divide: 150.50 / 2 = 75.25.
        self::assertSame('75.25', $kpis['ticket_promedio']);
        self::assertSame(2, $kpis['pedidos_activos']);
        self::assertSame(1, $kpis['reservas_hoy']);
        self::assertSame(1, $kpis['productos_bajo_stock']);
        self::assertSame(1, $kpis['clientes_total']);
        self::assertTrue($kpis['caja_abierta']);

        // La venta de hoy cae en el ultimo dia de la semana.
        self::assertSame('150.50', $kpis['ventas_semana'][6]['monto']);
        self::assertSame('0.00', $kpis['ventas_semana'][0]['monto']);
    }

    public function testTicketPromedioConRedondeoHalfUp(): void
    {
        // 100.00 / 3 = 33.333... => 33.33 (HALF_UP a 2 decimales).
        ReportesDb::seedVenta($this->db, $this->usuarioId, 1, '100.00', now_utc());
        ReportesDb::seedVenta($this->db, $this->usuarioId, 2, '0.00', now_utc());
        ReportesDb::seedVenta($this->db, $this->usuarioId, 3, '0.00', now_utc());

        $kpis = $this->service->kpis();
        self::assertSame('33.33', $kpis['ticket_promedio']);
    }

    public function testVentasSemanaSieteDiasConVentaAnterior(): void
    {
        // Venta local de hace 3 dias al mediodia local -> instante UTC equivalente.
        $haceTres = (new DateTimeImmutable('now', $this->tz))
            ->modify('-3 days')->setTime(12, 0, 0)
            ->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d H:i:s');
        ReportesDb::seedVenta($this->db, $this->usuarioId, 1, '200.00', $haceTres);

        $kpis = $this->service->kpis();
        self::assertCount(7, $kpis['ventas_semana']);

        $diaEsperado = (new DateTimeImmutable('now', $this->tz))->modify('-3 days')->format('Y-m-d');
        $porDia = [];
        foreach ($kpis['ventas_semana'] as $dia) {
            $porDia[$dia['dia']] = $dia['monto'];
        }
        self::assertSame('200.00', $porDia[$diaEsperado]);
        self::assertSame('0.00', $porDia[(new DateTimeImmutable('now', $this->tz))->modify('-6 days')->format('Y-m-d')]);
        self::assertSame('0.00', $porDia[(new DateTimeImmutable('now', $this->tz))->format('Y-m-d')]);
    }

    public function testVentaEnFronteraDeDiaCuentaEnElDiaLocalCorrecto(): void
    {
        // 07:00 UTC = 23:00 del dia ANTERIOR en Tijuana (UTC-8): la venta NO
        // cuenta para el KPI de hoy pero si para el dia local anterior.
        $hoyUtc = new DateTimeImmutable('now', new DateTimeZone('UTC'));
        $frontera = $hoyUtc->setTime(7, 0, 0)->format('Y-m-d H:i:s');
        ReportesDb::seedVenta($this->db, $this->usuarioId, 1, '80.00', $frontera);

        $kpis = $this->service->kpis();
        self::assertSame(0, $kpis['ventas_hoy']['conteo'], '07:00 UTC es el dia anterior en Tijuana');
        self::assertSame('0.00', $kpis['ventas_hoy']['monto']);

        // La venta cae en el penultimo dia de la semana (ayer local), salvo
        // que hoy-1 salga del rango de 7 dias (imposible: el rango incluye 6
        // dias hacia atras).
        $ayer = (new DateTimeImmutable('now', $this->tz))->modify('-1 day')->format('Y-m-d');
        $porDia = [];
        foreach ($kpis['ventas_semana'] as $dia) {
            $porDia[$dia['dia']] = $dia['monto'];
        }
        self::assertSame('80.00', $porDia[$ayer]);
    }
}
