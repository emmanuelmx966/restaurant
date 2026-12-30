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

namespace Cig\Tests\Unit\Modules\Reportes;

use Cig\Core\Config;
use Cig\Core\Database\DatabaseInterface;
use Cig\Core\Database\QueryBuilder;
use Cig\Core\ServerException;
use Cig\Modules\Caja\CajaRepository;
use Cig\Modules\Reportes\ReportService;
use Cig\Modules\Ventas\VentasRepository;
use Cig\Security\AuditLogger;
use Cig\Tests\Support\DbHelper;
use Cig\Tests\Support\NegocioDb;
use Cig\Tests\Support\ReportesDb;
use DateTimeImmutable;
use DateTimeZone;
use PHPUnit\Framework\TestCase;
use ZipArchive;
use function Cig\Core\now_utc;

/**
 * ReportService sobre SQLite con las 14 migraciones reales: generacion de
 * los 8 tipos en los 3 formatos, hash de integridad, descarga verificada y
 * auditada, agrupacion por zona horaria (frontera de dia) y estado FALLIDO
 * cuando el writer falla.
 */
final class ReportServiceTest extends TestCase
{
    private DatabaseInterface $db;
    private Config $config;
    private ReportService $service;
    private string $usuarioId;

    protected function setUp(): void
    {
        $this->db = NegocioDb::crear();
        $this->config = DbHelper::config();
        $this->usuarioId = ReportesDb::seedUsuario($this->db);
        $audit = new AuditLogger($this->db, $this->config);
        $this->service = new ReportService(
            $this->db,
            new QueryBuilder('sqlite'),
            $this->config,
            $audit,
            new CajaRepository($this->db, new QueryBuilder('sqlite'), new VentasRepository($this->db, new QueryBuilder('sqlite')))
        );
    }

    /**
     * Semilla comun: catalogo, cliente, cierre con gasto, venta de hoy con
     * items y pago en efectivo, venta en frontera de dia (07:00 UTC) y
     * registros de auditoria.
     */
    private function sembrar(): void
    {
        NegocioDb::seedCatalogo($this->db);
        $clienteId = NegocioDb::seedCliente($this->db);
        $this->cierreId = ReportesDb::seedCierre($this->db, $this->usuarioId);
        ReportesDb::seedGasto($this->db, $this->cierreId, $this->usuarioId, '20.00');

        $venta1 = ReportesDb::seedVenta($this->db, $this->usuarioId, 1, '100.00', now_utc(), 'COMPLETADA', $clienteId);
        $this->db->execute('UPDATE ventas SET cierre_caja_id = :cierre WHERE id = :id', ['cierre' => $this->cierreId, 'id' => $venta1]);
        ReportesDb::seedItemVenta($this->db, $venta1, NegocioDb::PRODUCTO_HAMBURGUESA, 2, '95.00');
        ReportesDb::seedItemVenta($this->db, $venta1, NegocioDb::PRODUCTO_REFRESCO, 1, '50.00');
        ReportesDb::seedPagoEfectivo($this->db, $venta1, '100.00');

        // 07:00 UTC = 23:00 del dia ANTERIOR en Tijuana (UTC-8).
        $this->frontera = (new DateTimeImmutable('now', new DateTimeZone('UTC')))->setTime(7, 0, 0)->format('Y-m-d H:i:s');
        ReportesDb::seedVenta($this->db, $this->usuarioId, 2, '80.00', $this->frontera);

        ReportesDb::seedAuditoria($this->db, $this->usuarioId, 'CREAR', now_utc());
        ReportesDb::seedAuditoria($this->db, $this->usuarioId, 'ACTUALIZAR', now_utc());
    }

    private string $cierreId = '';
    private string $frontera = '';

    /** @return array<int, array<int, string>> filas de datos de un CSV generado */
    private function filasCsv(string $id): array
    {
        $descarga = $this->service->descargar($id, $this->usuarioId);
        $cuerpo = substr($descarga['bytes'], 3); // BOM
        $filas = [];
        foreach (array_filter(explode("\r\n", $cuerpo), static fn (string $l): bool => $l !== '') as $linea) {
            $filas[] = str_getcsv($linea, ',', '"', '');
        }
        return $filas;
    }

    public function testGeneraLosOchoTiposEnLosTresFormatos(): void
    {
        $this->sembrar();
        $tipos = array_keys($this->service->tipos());
        self::assertCount(8, $tipos);

        foreach ($tipos as $tipo) {
            foreach (['PDF', 'CSV', 'XLSX'] as $formato) {
                $id = $this->service->generar($tipo, $formato, [], $this->usuarioId);
                $detalle = $this->service->detalle($id);
                self::assertSame('COMPLETADO', $detalle['estado'], $tipo . ' ' . $formato);
                self::assertMatchesRegularExpression('/^[0-9a-f]{64}$/', (string) $detalle['hash_integridad']);
                // Contenido decodificable y coherente con el hash.
                $fila = $this->db->queryOne('SELECT contenido FROM reportes WHERE id = :id', ['id' => $id]);
                $bytes = (string) base64_decode((string) $fila['contenido'], true);
                self::assertSame($detalle['hash_integridad'], hash('sha256', $bytes));
            }
        }
    }

    public function testFormatoYTipoInvalidosDan422(): void
    {
        $this->expectException(\Cig\Core\ValidationException::class);
        $this->service->generar('TIPO_INEXISTENTE', 'PDF', [], $this->usuarioId);
    }

    public function testVentasDiariasAgrupaPorZonaHoraria(): void
    {
        $this->sembrar();
        $tz = new DateTimeZone((string) $this->config->get('app.timezone'));
        $hoy = (new DateTimeImmutable('now', $tz))->format('Y-m-d');
        $ayer = (new DateTimeImmutable('now', $tz))->modify('-1 day')->format('Y-m-d');

        $id = $this->service->generar('VENTAS_DIARIAS', 'CSV', [
            'fecha_desde' => $ayer,
            'fecha_hasta' => $hoy,
        ], $this->usuarioId);

        $filas = $this->filasCsv($id);
        self::assertSame(['Dia', 'Ventas', 'Monto total'], $filas[0]);
        $porDia = [];
        foreach (array_slice($filas, 1) as $fila) {
            $porDia[$fila[0]] = $fila;
        }
        // 07:00 UTC cae en el dia ANTERIOR en Tijuana.
        self::assertSame([$ayer, '1', '80.00'], $porDia[$ayer]);
        self::assertSame([$hoy, '1', '100.00'], $porDia[$hoy]);
    }

    public function testVentasSemanalesYMensualesAgrupan(): void
    {
        $this->sembrar();
        $tz = new DateTimeZone((string) $this->config->get('app.timezone'));
        $hoy = new DateTimeImmutable('now', $tz);

        $semanal = $this->filasCsv($this->service->generar('VENTAS_SEMANALES', 'CSV', [], $this->usuarioId));
        self::assertSame(['Semana', 'Ventas', 'Monto total'], $semanal[0]);
        self::assertMatchesRegularExpression('/^\d{4}-W\d{2}$/', $semanal[1][0]);
        $totalSemanas = array_sum(array_map(static fn (array $f): int => (int) $f[1], array_slice($semanal, 1)));
        self::assertSame(2, $totalSemanas, 'la venta de la frontera y la de hoy');

        $mensual = $this->filasCsv($this->service->generar('VENTAS_MENSUALES', 'CSV', [], $this->usuarioId));
        self::assertSame(['Mes', 'Ventas', 'Monto total'], $mensual[0]);
        self::assertSame($hoy->format('Y-m'), $mensual[1][0]);
    }

    public function testProductosTopYClientesTop(): void
    {
        $this->sembrar();
        $clienteId = NegocioDb::CLIENTE_FRECUENTE;

        $productos = $this->filasCsv($this->service->generar('PRODUCTOS_TOP', 'CSV', [], $this->usuarioId));
        self::assertSame(['Posición', 'Producto', 'Unidades vendidas', 'Ingreso total'], $productos[0]);
        self::assertSame(['1', 'Hamburguesa', '2', '190.00'], $productos[1]);
        self::assertSame(['2', 'Refresco', '1', '50.00'], $productos[2]);

        $clientes = $this->filasCsv($this->service->generar('CLIENTES_TOP', 'CSV', [], $this->usuarioId));
        self::assertSame(['Posición', 'Cliente', 'Compras', 'Gasto total', 'Puntos actuales'], $clientes[0]);
        self::assertSame(['1', 'Cliente Frecuente', '1', '100.00', '0'], $clientes[1]);
        self::assertSame($clienteId, NegocioDb::CLIENTE_FRECUENTE);
    }

    public function testConciliacionDeCaja(): void
    {
        $this->sembrar();
        $filas = $this->filasCsv($this->service->generar('CONCILIACION_CAJA', 'CSV', [], $this->usuarioId));

        self::assertSame(['Concepto', 'MXN', 'USD'], $filas[0]);
        $porConcepto = [];
        foreach (array_slice($filas, 1) as $fila) {
            $porConcepto[$fila[0]] = $fila;
        }
        self::assertSame(['Apertura', '1000.00', '50.00'], $porConcepto['Apertura']);
        self::assertSame(['Ventas en efectivo', '100.00', '0.00'], $porConcepto['Ventas en efectivo']);
        self::assertSame(['Gastos', '20.00', '0.00'], $porConcepto['Gastos']);
        self::assertSame(['Efectivo esperado', '1080.00', '50.00'], $porConcepto['Efectivo esperado']);
        self::assertSame(['Efectivo real', '1000.00', '50.00'], $porConcepto['Efectivo real']);
        self::assertSame(['Diferencia', '-80.00', '0.00'], $porConcepto['Diferencia']);
        // Fila meta con datos del cierre.
        self::assertArrayHasKey('Cierre', $porConcepto);
        self::assertStringContainsString($this->cierreId, $porConcepto['Cierre'][1]);
    }

    public function testInventarioActual(): void
    {
        $this->sembrar();
        ReportesDb::seedProductoBajoStock($this->db, NegocioDb::CATEGORIA);
        $filas = $this->filasCsv($this->service->generar('INVENTARIO_ACTUAL', 'CSV', [], $this->usuarioId));

        self::assertSame(
            ['Producto', 'Existencia', 'Stock mínimo', 'Estado', 'Costo unitario', 'Valor inventario'],
            $filas[0]
        );
        $porProducto = [];
        foreach (array_slice($filas, 1) as $fila) {
            $porProducto[$fila[0]] = $fila;
        }
        // Valor inventario = existencia * costo con Money (2 * 5.00 = 10.00).
        self::assertSame(['Producto bajo stock', '2', '5', 'Bajo', '5.00', '10.00'], $porProducto['Producto bajo stock']);
        self::assertSame(['Hamburguesa', '100', '5', 'Normal', '30.00', '3000.00'], $porProducto['Hamburguesa']);
    }

    public function testAuditoriaDescendenteConLimite(): void
    {
        $this->sembrar();
        $filas = $this->filasCsv($this->service->generar('AUDITORIA', 'CSV', ['limite' => 1], $this->usuarioId));
        self::assertSame(['Fecha/Hora', 'Usuario', 'Acción', 'Entidad', 'ID entidad', 'IP'], $filas[0]);
        self::assertCount(2, $filas, 'encabezados + 1 registro por el limite');
        self::assertSame('ACTUALIZAR', $filas[1][2], 'orden descendente: el mas reciente primero');
    }

    public function testDescargarVerificaHashYAudita(): void
    {
        $this->sembrar();
        $id = $this->service->generar('VENTAS_DIARIAS', 'PDF', [], $this->usuarioId);

        $descarga = $this->service->descargar($id, $this->usuarioId);
        self::assertStringStartsWith('%PDF-1.4', $descarga['bytes']);
        self::assertStringContainsString('SHA-256: ', $descarga['bytes']);
        self::assertGreaterThan(500, strlen($descarga['bytes']));
        self::assertSame('application/pdf', $descarga['mime']);
        self::assertSame('pdf', $descarga['extension']);
        self::assertSame(hash('sha256', $descarga['bytes']), $descarga['hash']);

        // Auditoria de la descarga con metadatos {reporte_id, tipo, formato, hash}.
        $audits = $this->db->query(
            "SELECT accion, metadatos FROM registro_auditoria WHERE accion = 'REPORTE_DESCARGADO' AND entidad_id = :id",
            ['id' => $id]
        );
        self::assertCount(1, $audits);
        $metadatos = json_decode((string) $audits[0]['metadatos'], true);
        self::assertSame($id, $metadatos['reporte_id']);
        self::assertSame('VENTAS_DIARIAS', $metadatos['tipo']);
        self::assertSame('PDF', $metadatos['formato']);
        self::assertSame($descarga['hash'], $metadatos['hash']);

        // Hash alterado => ServerException de integridad.
        $this->db->execute(
            "UPDATE reportes SET hash_integridad = '0000000000000000000000000000000000000000000000000000000000000000' WHERE id = :id",
            ['id' => $id]
        );
        $this->expectException(ServerException::class);
        $this->expectExceptionMessage('El archivo no superó la verificación de integridad.');
        $this->service->descargar($id, $this->usuarioId);
    }

    public function testXlsxValidoConZipArchive(): void
    {
        $this->sembrar();
        $id = $this->service->generar('VENTAS_DIARIAS', 'XLSX', [], $this->usuarioId);
        $descarga = $this->service->descargar($id, $this->usuarioId);
        self::assertSame(
            'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            $descarga['mime']
        );

        $ruta = tempnam(sys_get_temp_dir(), 'cigrep');
        file_put_contents($ruta, $descarga['bytes']);
        try {
            $zip = new ZipArchive();
            self::assertTrue($zip->open($ruta));
            $hoja = (string) $zip->getFromName('xl/worksheets/sheet1.xml');
            self::assertStringContainsString('Dia', $hoja);
            self::assertStringContainsString('Monto total', $hoja);
            self::assertStringContainsString('100.00', $hoja);
            $zip->close();
        } finally {
            @unlink($ruta);
        }
    }

    public function testListadoPaginadoSinContenido(): void
    {
        $this->sembrar();
        $this->service->generar('VENTAS_DIARIAS', 'PDF', [], $this->usuarioId);
        $this->service->generar('INVENTARIO_ACTUAL', 'CSV', [], $this->usuarioId);
        $this->service->generar('AUDITORIA', 'XLSX', [], $this->usuarioId);

        $listado = $this->service->listado(1, [], 2);
        self::assertSame(3, $listado['total']);
        self::assertCount(2, $listado['data']);
        self::assertSame(1, $listado['pagina']);
        self::assertSame(2, $listado['por_pagina']);

        foreach ($listado['data'] as $fila) {
            self::assertArrayNotHasKey('contenido', $fila);
            self::assertArrayNotHasKey('error', $fila);
            self::assertSame(16, strlen((string) $fila['hash_integridad']), 'hash recortado a 16 chars');
        }

        // Filtros por tipo y estado.
        $soloInventario = $this->service->listado(1, ['tipo' => 'INVENTARIO_ACTUAL']);
        self::assertSame(1, $soloInventario['total']);
        self::assertSame('CSV', $soloInventario['data'][0]['formato']);
    }

    public function testFallidoCuandoElWriterLanza(): void
    {
        $this->sembrar();
        $service = new class (
            $this->db,
            new QueryBuilder('sqlite'),
            $this->config,
            new AuditLogger($this->db, $this->config),
            new CajaRepository($this->db, new QueryBuilder('sqlite'), new VentasRepository($this->db, new QueryBuilder('sqlite')))
        ) extends ReportService {
            protected function writerPorFormato(string $formato): \Cig\Modules\Reportes\CsvWriter|\Cig\Modules\Reportes\XlsxWriter|\Cig\Modules\Reportes\PdfWriter
            {
                throw new \RuntimeException('Fallo forzado del writer.');
            }
        };

        try {
            $service->generar('VENTAS_DIARIAS', 'PDF', [], $this->usuarioId);
            self::fail('El fallo del writer debe propagarse.');
        } catch (\RuntimeException $e) {
            self::assertSame('Fallo forzado del writer.', $e->getMessage());
        }

        $fila = $this->db->queryOne(
            "SELECT estado, error FROM reportes WHERE tipo = 'VENTAS_DIARIAS'"
        );
        self::assertSame('FALLIDO', $fila['estado']);
        self::assertSame('Fallo forzado del writer.', $fila['error']);
    }
}
