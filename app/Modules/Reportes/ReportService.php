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

namespace Cig\Modules\Reportes;

use Cig\Core\Config;
use Cig\Core\Database\DatabaseInterface;
use Cig\Core\Database\QueryBuilder;
use Cig\Core\Money;
use Cig\Core\NotFoundException;
use Cig\Core\ServerException;
use Cig\Core\ValidationException;
use Cig\Modules\Caja\CajaRepository;
use Cig\Security\AuditLogger;
use DateTimeImmutable;
use DateTimeZone;
use Throwable;
use function Cig\Core\new_id;
use function Cig\Core\now_utc;

/**
 * Reglas de negocio del modulo Reportes.
 *
 * LECTURAS TRANSVERSALES (excepcion documentada de la seccion 7 de
 * DEVELOPMENT.md): un reporte es una LECTURA AGREGADA transversal por
 * naturaleza; este servicio ejecuta SELECT de solo lectura sobre tablas de
 * otros modulos (ventas, items_venta, clientes, productos, registro_auditoria)
 * para agruparlas. NUNCA escribe en tablas ajenas. Caja se consume por su
 * contrato publico (CajaRepository) y las etiquetas de promociones por
 * PromocionesService->etiqueta (inyectado SOLO para eso).
 *
 * MONTOS: toda suma pasa por Money (BCMath) en PHP; el motor nunca acumula
 * (no hay SUM() en los SQL de montos).
 *
 * ESTADOS del reporte: EN_COLA (insert) -> GENERANDO -> COMPLETADO (con
 * contenido base64 + hash_integridad + fecha_generado) o FALLIDO (con error);
 * ante cualquier fallo se marca FALLIDO y se RELANZA la excepcion original.
 *
 * INTEGRIDAD (ver PdfWriter decision 5): hash_integridad es el SHA-256 de los
 * BYTES del archivo; el pie de pagina del PDF lleva el SHA-256 de las filas de
 * datos canonicas (el hash del archivo no puede vivir dentro del archivo).
 */
class ReportService
{
    private const FORMATOS = ['PDF', 'CSV', 'XLSX'];

    /** Rango por defecto (dias hacia atras, incluido hoy) para reportes de fechas. */
    private const DIAS_DEFECTO = 30;

    public function __construct(
        private readonly DatabaseInterface $db,
        private readonly QueryBuilder $qb,
        private readonly Config $config,
        private readonly AuditLogger $audit,
        private readonly CajaRepository $caja
    ) {
    }

    // ==========================================================================
    // Catalogo de tipos
    // ==========================================================================

    /**
     * Catalogo estatico de tipos de reporte.
     *
     * @return array<string, array<string, mixed>> tipo => definicion
     */
    public function tipos(): array
    {
        $rango = [
            ['nombre' => 'fecha_desde', 'etiqueta' => 'Fecha desde', 'tipo' => 'date', 'obligatorio' => false, 'defecto' => null],
            ['nombre' => 'fecha_hasta', 'etiqueta' => 'Fecha hasta', 'tipo' => 'date', 'obligatorio' => false, 'defecto' => null],
        ];
        return [
            'VENTAS_DIARIAS' => [
                'tipo' => 'VENTAS_DIARIAS', 'nombre' => 'Ventas diarias',
                'descripcion' => 'Ventas completadas agrupadas por dia local (zona horaria del sistema).',
                'formatos' => self::FORMATOS, 'parametros' => $rango,
            ],
            'VENTAS_SEMANALES' => [
                'tipo' => 'VENTAS_SEMANALES', 'nombre' => 'Ventas semanales',
                'descripcion' => 'Ventas completadas agrupadas por semana ISO (anio-semana) calculada en PHP desde la fecha local.',
                'formatos' => self::FORMATOS, 'parametros' => $rango,
            ],
            'VENTAS_MENSUALES' => [
                'tipo' => 'VENTAS_MENSUALES', 'nombre' => 'Ventas mensuales',
                'descripcion' => 'Ventas completadas agrupadas por mes (YYYY-MM) de la fecha local.',
                'formatos' => self::FORMATOS, 'parametros' => $rango,
            ],
            'PRODUCTOS_TOP' => [
                'tipo' => 'PRODUCTOS_TOP', 'nombre' => 'Productos mas vendidos',
                'descripcion' => 'Ranking de productos por unidades e ingreso en un rango de fechas.',
                'formatos' => self::FORMATOS,
                'parametros' => array_merge($rango, [
                    ['nombre' => 'limite', 'etiqueta' => 'Limite de productos', 'tipo' => 'integer', 'obligatorio' => false, 'defecto' => 20],
                ]),
            ],
            'CONCILIACION_CAJA' => [
                'tipo' => 'CONCILIACION_CAJA', 'nombre' => 'Conciliacion de caja',
                'descripcion' => 'Cuadre del cierre de caja: apertura, ventas en efectivo, gastos, esperado, real y diferencia.',
                'formatos' => self::FORMATOS,
                'parametros' => [
                    ['nombre' => 'cierre_caja_id', 'etiqueta' => 'Cierre de caja', 'tipo' => 'string', 'obligatorio' => false, 'defecto' => null],
                ],
            ],
            'INVENTARIO_ACTUAL' => [
                'tipo' => 'INVENTARIO_ACTUAL', 'nombre' => 'Inventario actual',
                'descripcion' => 'Existencias, stock minimo, estado y valor del inventario de productos activos.',
                'formatos' => self::FORMATOS, 'parametros' => [],
            ],
            'CLIENTES_TOP' => [
                'tipo' => 'CLIENTES_TOP', 'nombre' => 'Mejores clientes',
                'descripcion' => 'Ranking de clientes por compras y gasto total en un rango de fechas.',
                'formatos' => self::FORMATOS,
                'parametros' => array_merge($rango, [
                    ['nombre' => 'limite', 'etiqueta' => 'Limite de clientes', 'tipo' => 'integer', 'obligatorio' => false, 'defecto' => 20],
                ]),
            ],
            'AUDITORIA' => [
                'tipo' => 'AUDITORIA', 'nombre' => 'Registro de auditoria',
                'descripcion' => 'Ultimas acciones del registro de auditoria en orden descendente.',
                'formatos' => self::FORMATOS,
                'parametros' => array_merge($rango, [
                    ['nombre' => 'limite', 'etiqueta' => 'Limite de registros', 'tipo' => 'integer', 'obligatorio' => false, 'defecto' => 100],
                ]),
            ],
        ];
    }

    // ==========================================================================
    // Generacion
    // ==========================================================================

    /**
     * Genera un reporte de forma transaccional de estados (EN_COLA ->
     * GENERANDO -> COMPLETADO/FALLIDO) y devuelve el id.
     *
     * @param array<string, mixed> $parametros
     */
    public function generar(string $tipo, string $formato, array $parametros, string $usuarioId): string
    {
        $tipos = $this->tipos();
        if (!isset($tipos[$tipo])) {
            throw new ValidationException('Tipo de reporte desconocido.', ['tipo' => ['El tipo de reporte no existe.']]);
        }
        if (!in_array($formato, self::FORMATOS, true)) {
            throw new ValidationException('Formato de reporte inválido.', ['formato' => ['El formato debe ser PDF, CSV o XLSX.']]);
        }

        $reporteId = new_id();
        $this->db->execute(
            'INSERT INTO reportes (id, tipo, formato, parametros, estado, usuario_id, fecha_generado)'
            . ' VALUES (:id, :tipo, :formato, :parametros, :estado, :usuario_id, :fecha)',
            [
                'id' => $reporteId,
                'tipo' => $tipo,
                'formato' => $formato,
                'parametros' => (string) json_encode($parametros, JSON_UNESCAPED_UNICODE),
                'estado' => 'EN_COLA',
                'usuario_id' => $usuarioId,
                'fecha' => now_utc(),
            ]
        );

        try {
            $this->marcar($reporteId, ['estado' => 'GENERANDO']);

            $datos = $this->construir($tipo, $parametros);
            $writer = $this->writerPorFormato($formato);
            $bytes = $writer->generar($datos['encabezados'], $datos['filas'], $datos['titulo'], $datos['meta']);
            $hash = hash('sha256', $bytes);

            $this->marcar($reporteId, [
                'estado' => 'COMPLETADO',
                'contenido' => base64_encode($bytes),
                'hash_integridad' => $hash,
                'error' => null,
                'fecha_generado' => now_utc(),
            ]);

            $this->audit->log(
                'REPORTE_GENERADO',
                'reportes',
                $reporteId,
                null,
                ['estado' => 'COMPLETADO'],
                ['tipo' => $tipo, 'formato' => $formato, 'usuario_id' => $usuarioId, 'hash' => $hash]
            );
            return $reporteId;
        } catch (Throwable $e) {
            $this->marcar($reporteId, [
                'estado' => 'FALLIDO',
                'error' => mb_substr($e->getMessage(), 0, 1000),
                'fecha_generado' => now_utc(),
            ]);
            throw $e;
        }
    }

    /** Punto de extension para pruebas: writer concreto por formato. */
    protected function writerPorFormato(string $formato): CsvWriter|XlsxWriter|PdfWriter
    {
        return match ($formato) {
            'CSV' => new CsvWriter(),
            'XLSX' => new XlsxWriter(),
            default => new PdfWriter(),
        };
    }

    /**
     * Construye encabezados/filas/titulo/meta del tipo pedido.
     *
     * @param array<string, mixed> $parametros
     * @return array{titulo: string, encabezados: array<int, string>, filas: array<int, array<int, string|int>>, meta: array<string, mixed>}
     */
    private function construir(string $tipo, array $parametros): array
    {
        return match ($tipo) {
            'VENTAS_DIARIAS' => $this->ventasAgrupadas($parametros, 'diario'),
            'VENTAS_SEMANALES' => $this->ventasAgrupadas($parametros, 'semana'),
            'VENTAS_MENSUALES' => $this->ventasAgrupadas($parametros, 'mes'),
            'PRODUCTOS_TOP' => $this->productosTop($parametros),
            'CONCILIACION_CAJA' => $this->conciliacionCaja($parametros),
            'INVENTARIO_ACTUAL' => $this->inventarioActual(),
            'CLIENTES_TOP' => $this->clientesTop($parametros),
            'AUDITORIA' => $this->auditoria($parametros),
            default => throw new ValidationException('Tipo de reporte desconocido.'),
        };
    }

    // ==========================================================================
    // Tipos: ventas agrupadas
    // ==========================================================================

    /**
     * VENTAS_DIARIAS / VENTAS_SEMANALES / VENTAS_MENSUALES.
     *
     * El agrupado diario/mensual usa la expresion dialectal
     * QueryBuilder::dateInTimezone (mysql CONVERT_TZ, pgsql AT TIME ZONE,
     * sqlite offset) sobre ventas.fecha_hora; el semanal calcula la semana
     * ISO en PHP desde la fecha local de cada venta (portable).
     *
     * @param array<string, mixed> $parametros
     * @return array{titulo: string, encabezados: array<int, string>, filas: array<int, array<int, string|int>>, meta: array<string, mixed>}
     */
    private function ventasAgrupadas(array $parametros, string $granularidad): array
    {
        [$desde, $hasta] = $this->rangoFechas($parametros);
        $tz = $this->timezone();
        $expresion = $this->qb->dateInTimezone('fecha_hora', $tz);

        // Lectura transversal documentada (ventas es del modulo Ventas).
        $filas = $this->db->query(
            'SELECT ' . $expresion . ' AS dia_local, monto_total FROM ventas'
            . ' WHERE estado = :estado AND fecha_hora >= :desde AND fecha_hora <= :hasta'
            . ' ORDER BY fecha_hora ASC',
            ['estado' => 'COMPLETADA', 'desde' => $this->aUtc($desde, true), 'hasta' => $this->aUtc($hasta, false)]
        );

        $acumulado = [];
        foreach ($filas as $fila) {
            $clave = match ($granularidad) {
                'semana' => $this->semanaIso((string) $fila['dia_local']),
                'mes' => substr((string) $fila['dia_local'], 0, 7),
                default => (string) $fila['dia_local'],
            };
            if (!isset($acumulado[$clave])) {
                $acumulado[$clave] = ['monto' => Money::zero(), 'conteo' => 0];
            }
            $acumulado[$clave]['monto'] = $acumulado[$clave]['monto']->add(Money::fromString((string) $fila['monto_total']));
            $acumulado[$clave]['conteo']++;
        }
        ksort($acumulado);

        $salida = [];
        foreach ($acumulado as $clave => $valores) {
            $salida[] = [$clave, $valores['conteo'], $valores['monto']->amount()];
        }

        $titulos = [
            'diario' => 'Ventas diarias',
            'semana' => 'Ventas semanales',
            'mes' => 'Ventas mensuales',
        ];

        return [
            'titulo' => $titulos[$granularidad],
            'encabezados' => match ($granularidad) {
                'semana' => ['Semana', 'Ventas', 'Monto total'],
                'mes' => ['Mes', 'Ventas', 'Monto total'],
                default => ['Dia', 'Ventas', 'Monto total'],
            },
            'filas' => $salida,
            'meta' => [
                'subtitulo' => sprintf('Periodo: %s a %s | Zona horaria: %s', $desde, $hasta, $tz),
                'tipos_columna' => ['texto', 'entero', 'moneda'],
            ],
        ];
    }

    // ==========================================================================
    // Tipos: productos / clientes top
    // ==========================================================================

    /** @param array<string, mixed> $parametros */
    private function productosTop(array $parametros): array
    {
        [$desde, $hasta] = $this->rangoFechas($parametros);
        $limite = $this->limite($parametros, 20);

        // Lectura transversal documentada (items_venta/ventas: Ventas; productos: Catalogo).
        $filas = $this->db->query(
            'SELECT iv.producto_id, p.nombre AS producto, iv.cantidad, iv.subtotal'
            . ' FROM items_venta iv'
            . ' INNER JOIN ventas v ON v.id = iv.venta_id'
            . ' INNER JOIN productos p ON p.id = iv.producto_id'
            . ' WHERE v.estado = :estado AND v.fecha_hora >= :desde AND v.fecha_hora <= :hasta',
            ['estado' => 'COMPLETADA', 'desde' => $this->aUtc($desde, true), 'hasta' => $this->aUtc($hasta, false)]
        );

        $acumulado = [];
        foreach ($filas as $fila) {
            $id = (string) $fila['producto_id'];
            if (!isset($acumulado[$id])) {
                $acumulado[$id] = ['nombre' => (string) $fila['producto'], 'unidades' => 0, 'ingreso' => Money::zero()];
            }
            $acumulado[$id]['unidades'] += (int) $fila['cantidad'];
            $acumulado[$id]['ingreso'] = $acumulado[$id]['ingreso']->add(Money::fromString((string) $fila['subtotal']));
        }
        usort($acumulado, static fn (array $a, array $b): int => Money::compare($b['ingreso'], $a['ingreso']));
        $acumulado = array_slice($acumulado, 0, $limite);

        $salida = [];
        foreach (array_values($acumulado) as $indice => $valor) {
            $salida[] = [$indice + 1, $valor['nombre'], $valor['unidades'], $valor['ingreso']->amount()];
        }

        return [
            'titulo' => 'Productos más vendidos',
            'encabezados' => ['Posición', 'Producto', 'Unidades vendidas', 'Ingreso total'],
            'filas' => $salida,
            'meta' => [
                'subtitulo' => sprintf('Periodo: %s a %s | Top %d', $desde, $hasta, $limite),
                'tipos_columna' => ['entero', 'texto', 'entero', 'moneda'],
            ],
        ];
    }

    /** @param array<string, mixed> $parametros */
    private function clientesTop(array $parametros): array
    {
        [$desde, $hasta] = $this->rangoFechas($parametros);
        $limite = $this->limite($parametros, 20);

        // Lectura transversal documentada (ventas: Ventas; clientes: Clientes).
        $filas = $this->db->query(
            'SELECT v.cliente_id, c.nombre AS cliente, c.puntos, v.monto_total'
            . ' FROM ventas v'
            . ' INNER JOIN clientes c ON c.id = v.cliente_id'
            . ' WHERE v.estado = :estado AND v.cliente_id IS NOT NULL'
            . ' AND v.fecha_hora >= :desde AND v.fecha_hora <= :hasta',
            ['estado' => 'COMPLETADA', 'desde' => $this->aUtc($desde, true), 'hasta' => $this->aUtc($hasta, false)]
        );

        $acumulado = [];
        foreach ($filas as $fila) {
            $id = (string) $fila['cliente_id'];
            if (!isset($acumulado[$id])) {
                $acumulado[$id] = ['nombre' => (string) $fila['cliente'], 'compras' => 0, 'gasto' => Money::zero(), 'puntos' => (int) $fila['puntos']];
            }
            $acumulado[$id]['compras']++;
            $acumulado[$id]['gasto'] = $acumulado[$id]['gasto']->add(Money::fromString((string) $fila['monto_total']));
        }
        usort($acumulado, static fn (array $a, array $b): int => Money::compare($b['gasto'], $a['gasto']));
        $acumulado = array_slice($acumulado, 0, $limite);

        $salida = [];
        foreach (array_values($acumulado) as $indice => $valor) {
            $salida[] = [$indice + 1, $valor['nombre'], $valor['compras'], $valor['gasto']->amount(), $valor['puntos']];
        }

        return [
            'titulo' => 'Mejores clientes',
            'encabezados' => ['Posición', 'Cliente', 'Compras', 'Gasto total', 'Puntos actuales'],
            'filas' => $salida,
            'meta' => [
                'subtitulo' => sprintf('Periodo: %s a %s | Top %d', $desde, $hasta, $limite),
                'tipos_columna' => ['entero', 'texto', 'entero', 'moneda', 'entero'],
            ],
        ];
    }

    // ==========================================================================
    // Tipos: conciliacion / inventario / auditoria
    // ==========================================================================

    /** @param array<string, mixed> $parametros */
    private function conciliacionCaja(array $parametros): array
    {
        $cierreId = trim((string) ($parametros['cierre_caja_id'] ?? ''));
        if ($cierreId === '') {
            // Default: ultimo cierre abierto (sesion activa) o el mas reciente.
            $sesion = $this->caja->sesionActiva();
            if ($sesion !== null) {
                $cierreId = (string) $sesion['id'];
            } else {
                $ultimo = $this->caja->findBy([], ['fecha_apertura' => 'DESC'], 1);
                if ($ultimo === []) {
                    throw new NotFoundException('No hay cierres de caja para conciliar.');
                }
                $cierreId = (string) $ultimo[0]['id'];
            }
        }
        $cierre = $this->caja->findOrFail($cierreId);
        $resumen = $this->caja->resumen($cierreId);

        $aperturaMxn = Money::fromString((string) $cierre['apertura_mxn']);
        $aperturaUsd = Money::fromString((string) $cierre['apertura_usd']);
        $ventasMxn = Money::fromString($resumen['ventas_efectivo_mxn']);
        $ventasUsd = Money::fromString($resumen['ventas_efectivo_usd']);
        $gastosMxn = Money::fromString($resumen['gastos_mxn']);
        $gastosUsd = Money::fromString($resumen['gastos_usd']);
        $esperadoMxn = $aperturaMxn->add($ventasMxn)->subtract($gastosMxn);
        $esperadoUsd = $aperturaUsd->add($ventasUsd)->subtract($gastosUsd);
        $realMxn = Money::fromString((string) $cierre['efectivo_real_mxn']);
        $realUsd = Money::fromString((string) $cierre['efectivo_real_usd']);
        $diferenciaMxn = $realMxn->subtract($esperadoMxn);
        $diferenciaUsd = $realUsd->subtract($esperadoUsd);

        $filas = [
            ['Apertura', $aperturaMxn->amount(), $aperturaUsd->amount()],
            ['Ventas en efectivo', $ventasMxn->amount(), $ventasUsd->amount()],
            ['Gastos', $gastosMxn->amount(), $gastosUsd->amount()],
            ['Efectivo esperado', $esperadoMxn->amount(), $esperadoUsd->amount()],
            ['Efectivo real', $realMxn->amount(), $realUsd->amount()],
            ['Diferencia', $diferenciaMxn->amount(), $diferenciaUsd->amount()],
            ['Cierre', sprintf(
                '%s | Apertura: %s | Cierre: %s | Usuario: %s',
                (string) $cierre['id'],
                (string) $cierre['fecha_apertura'],
                $cierre['fecha_cierre'] !== null ? (string) $cierre['fecha_cierre'] : 'sesion abierta',
                (string) $cierre['usuario_id']
            ), ''],
            ['Notas', (string) ($cierre['notas_cierre'] ?? ''), ''],
        ];

        return [
            'titulo' => 'Conciliación de caja',
            'encabezados' => ['Concepto', 'MXN', 'USD'],
            'filas' => $filas,
            'meta' => [
                'subtitulo' => sprintf('Cierre %s (apertura %s)', (string) $cierre['id'], (string) $cierre['fecha_apertura']),
                'tipos_columna' => ['texto', 'moneda', 'moneda'],
            ],
        ];
    }

    private function inventarioActual(): array
    {
        // Lectura transversal documentada (productos es del modulo Catalogo).
        $productos = $this->db->query('SELECT nombre, stock_general, stock_minimo, costo FROM productos WHERE activo = 1 ORDER BY nombre ASC');

        $filas = [];
        foreach ($productos as $producto) {
            $existencia = (int) $producto['stock_general'];
            $minimo = (int) $producto['stock_minimo'];
            $valor = Money::fromString((string) $producto['costo'])->multiply((string) $existencia);
            $filas[] = [
                (string) $producto['nombre'],
                $existencia,
                $minimo,
                $existencia <= $minimo ? 'Bajo' : 'Normal',
                (string) $producto['costo'],
                $valor->amount(),
            ];
        }

        return [
            'titulo' => 'Inventario actual',
            'encabezados' => ['Producto', 'Existencia', 'Stock mínimo', 'Estado', 'Costo unitario', 'Valor inventario'],
            'filas' => $filas,
            'meta' => [
                'subtitulo' => sprintf('Productos activos: %d', count($filas)),
                'tipos_columna' => ['texto', 'entero', 'entero', 'texto', 'moneda', 'moneda'],
            ],
        ];
    }

    /** @param array<string, mixed> $parametros */
    private function auditoria(array $parametros): array
    {
        [$desde, $hasta] = $this->rangoFechas($parametros);
        $limite = $this->limite($parametros, 100);

        // Lectura transversal documentada (registro_auditoria es de Auditoria).
        $filas = $this->db->query(
            'SELECT fecha_hora, usuario_id, accion, tipo_entidad, entidad_id, ip_address'
            . ' FROM registro_auditoria'
            . ' WHERE fecha_hora >= :desde AND fecha_hora <= :hasta'
            . ' ORDER BY fecha_hora DESC'
            . $this->qb->limitClause($limite, null),
            ['desde' => $this->aUtc($desde, true), 'hasta' => $this->aUtc($hasta, false)]
        );

        $salida = [];
        foreach ($filas as $fila) {
            $salida[] = [
                (string) $fila['fecha_hora'],
                (string) $fila['usuario_id'],
                (string) $fila['accion'],
                (string) $fila['tipo_entidad'],
                (string) $fila['entidad_id'],
                (string) ($fila['ip_address'] ?? ''),
            ];
        }

        return [
            'titulo' => 'Registro de auditoría',
            'encabezados' => ['Fecha/Hora', 'Usuario', 'Acción', 'Entidad', 'ID entidad', 'IP'],
            'filas' => $salida,
            'meta' => [
                'subtitulo' => sprintf('Periodo: %s a %s | Máximo %d registros', $desde, $hasta, $limite),
                'tipos_columna' => ['texto', 'texto', 'texto', 'texto', 'texto', 'texto'],
            ],
        ];
    }

    // ==========================================================================
    // Listado / detalle / descarga
    // ==========================================================================

    /**
     * Listado paginado con filtros tipo/estado. NUNCA expone contenido; el
     * hash se recorta a 16 caracteres para display.
     *
     * @param array<string, mixed> $filtros
     * @return array{data: array<int, array<string, mixed>>, total: int, pagina: int, por_pagina: int}
     */
    public function listado(int $pagina, array $filtros = [], ?int $porPagina = null): array
    {
        $porPaginaFinal = $porPagina ?? (int) $this->config->get('app.por_pagina', 20);
        $where = [];
        $tipo = strtoupper(trim((string) ($filtros['tipo'] ?? '')));
        if ($tipo !== '') {
            if (!isset($this->tipos()[$tipo])) {
                throw new ValidationException('Filtro de tipo inválido.', ['tipo' => ['El tipo de reporte no existe.']]);
            }
            $where['tipo'] = $tipo;
        }
        $estado = strtoupper(trim((string) ($filtros['estado'] ?? '')));
        if ($estado !== '') {
            if (!in_array($estado, ['EN_COLA', 'GENERANDO', 'COMPLETADO', 'FALLIDO'], true)) {
                throw new ValidationException('Filtro de estado inválido.', ['estado' => ['El estado del reporte no es válido.']]);
            }
            $where['estado'] = $estado;
        }

        $pagina = max(1, $pagina);
        $offset = ($pagina - 1) * $porPaginaFinal;

        [$sqlCount, $paramsCount] = $this->qb->count('reportes', $where);
        $total = (int) $this->db->scalar($sqlCount, $paramsCount);
        [$sql, $params] = $this->qb->select(
            'reportes',
            ['id', 'tipo', 'formato', 'parametros', 'estado', 'hash_integridad', 'usuario_id', 'fecha_generado'],
            $where,
            ['fecha_generado' => 'DESC'],
            $porPaginaFinal,
            $offset
        );

        $data = [];
        foreach ($this->db->query($sql, $params) as $fila) {
            $fila['hash_integridad'] = $fila['hash_integridad'] !== null
                ? substr((string) $fila['hash_integridad'], 0, 16)
                : null;
            $fila['parametros'] = json_decode((string) $fila['parametros'], true);
            $data[] = $fila;
        }

        return ['data' => $data, 'total' => $total, 'pagina' => $pagina, 'por_pagina' => $porPaginaFinal];
    }

    /**
     * Detalle de un reporte: datos + hash COMPLETO + parametros. El contenido
     * NO se expone por el API (se descarga por /descargar).
     *
     * @return array<string, mixed>
     */
    public function detalle(string $id): array
    {
        $fila = $this->db->queryOne(
            'SELECT id, tipo, formato, parametros, estado, hash_integridad, error, usuario_id, fecha_generado'
            . ' FROM reportes WHERE id = :id',
            ['id' => $id]
        );
        if ($fila === null) {
            throw new NotFoundException('El reporte indicado no existe.');
        }
        $fila['parametros'] = json_decode((string) $fila['parametros'], true);
        return $fila;
    }

    /**
     * Descarga: decodifica el contenido, RECALCULA el SHA-256 y lo compara
     * con hash_integridad. Difieren => ServerException (integridad rota).
     * Audita REPORTE_DESCARGADO.
     *
     * @return array{bytes: string, mime: string, extension: string, hash: string}
     */
    public function descargar(string $id, string $usuarioId): array
    {
        $fila = $this->db->queryOne(
            'SELECT id, tipo, formato, estado, hash_integridad, contenido FROM reportes WHERE id = :id',
            ['id' => $id]
        );
        if ($fila === null) {
            throw new NotFoundException('El reporte indicado no existe.');
        }
        if ((string) $fila['estado'] !== 'COMPLETADO') {
            throw new NotFoundException('El reporte no está disponible para descarga.');
        }

        $bytes = (string) base64_decode((string) $fila['contenido'], true);
        $hash = hash('sha256', $bytes);
        if ($hash !== (string) $fila['hash_integridad']) {
            throw new ServerException('El archivo no superó la verificación de integridad.');
        }

        $this->audit->log(
            'REPORTE_DESCARGADO',
            'reportes',
            $id,
            null,
            null,
            ['reporte_id' => $id, 'tipo' => (string) $fila['tipo'], 'formato' => (string) $fila['formato'], 'hash' => $hash]
        );

        return [
            'bytes' => $bytes,
            'mime' => self::MIMES[(string) $fila['formato']] ?? 'application/octet-stream',
            'extension' => strtolower((string) $fila['formato']),
            'hash' => $hash,
        ];
    }

    /** @var array<string, string> formato => mime */
    private const MIMES = [
        'PDF' => 'application/pdf',
        'CSV' => 'text/csv',
        'XLSX' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
    ];

    // ==========================================================================
    // Privados
    // ==========================================================================

    /** UPDATE de estado del reporte. @param array<string, mixed> $datos */
    private function marcar(string $id, array $datos): void
    {
        [$sql, $params] = $this->qb->update('reportes', $datos, ['id' => $id]);
        $this->db->execute($sql, $params);
    }

    /** Zona horaria del sistema (config app.timezone). */
    private function timezone(): string
    {
        return (string) $this->config->get('app.timezone', 'America/Tijuana');
    }

    /**
     * Rango efectivo de fechas: parametros o ultimos DIAS_DEFECTO dias
     * (incluye hoy). Las fechas se interpretan en la zona horaria del sistema.
     *
     * @param array<string, mixed> $parametros
     * @return array{0: string, 1: string} [desde, hasta] en YYYY-MM-DD local
     */
    private function rangoFechas(array $parametros): array
    {
        $tz = new DateTimeZone($this->timezone());
        $hoy = new DateTimeImmutable('now', $tz);

        $desde = trim((string) ($parametros['fecha_desde'] ?? ''));
        $hasta = trim((string) ($parametros['fecha_hasta'] ?? ''));

        if ($hasta === '') {
            $hasta = $hoy->format('Y-m-d');
        }
        if ($desde === '') {
            $desde = $hoy->modify('-' . (self::DIAS_DEFECTO - 1) . ' days')->format('Y-m-d');
        }
        foreach ([['fecha_desde', $desde], ['fecha_hasta', $hasta]] as [$campo, $valor]) {
            $fecha = DateTimeImmutable::createFromFormat('Y-m-d', $valor);
            if (!$fecha instanceof DateTimeImmutable || $fecha->format('Y-m-d') !== $valor) {
                throw new ValidationException('Parámetro de fecha inválido.', [$campo => ['La fecha debe tener formato YYYY-MM-DD.']]);
            }
        }
        if ($desde > $hasta) {
            throw new ValidationException('Rango de fechas inválido.', ['fecha_desde' => ['fecha_desde no puede ser posterior a fecha_hasta.']]);
        }
        return [$desde, $hasta];
    }

    /**
     * Convierte una fecha local (YYYY-MM-DD) al instante UTC equivalente para
     * el filtrado SQL de ventas.fecha_hora (que se guarda en UTC).
     * $inicioDia: true => 00:00:00 local, false => 23:59:59 local.
     */
    private function aUtc(string $fechaLocal, bool $inicioDia): string
    {
        $tz = new DateTimeZone($this->timezone());
        $hora = $inicioDia ? '00:00:00' : '23:59:59';
        return (new DateTimeImmutable($fechaLocal . ' ' . $hora, $tz))
            ->setTimezone(new DateTimeZone('UTC'))
            ->format('Y-m-d H:i:s');
    }

    /** Semana ISO (anio-semana) de una fecha local YYYY-MM-DD, en PHP. */
    private function semanaIso(string $fechaLocal): string
    {
        $fecha = DateTimeImmutable::createFromFormat('Y-m-d', $fechaLocal);
        return $fecha instanceof DateTimeImmutable ? $fecha->format('o-\WW') : $fechaLocal;
    }

    /** @param array<string, mixed> $parametros */
    private function limite(array $parametros, int $defecto): int
    {
        $limite = (int) ($parametros['limite'] ?? $defecto);
        return max(1, min(500, $limite));
    }
}
