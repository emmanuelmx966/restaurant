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

namespace Cig\Tests\Support;

use Cig\Core\Database\DatabaseInterface;
use Cig\Modules\Instalador\SqlRunner;
use PDO;
use function Cig\Core\new_id;
use function Cig\Core\now_utc;

/**
 * Base de datos SQLite en memoria para las pruebas de los modulos de negocio
 * (Ventas/Caja/Pedidos): corre las 14 MIGRACIONES REALES del proyecto con
 * SqlRunner (DECIMAL a VARCHAR y ALTER TABLE omitidos para sqlite) sobre un
 * PDO con FK activas, y expone semillas minimas coherentes con los doubles
 * de DoublesNegocio.
 */
final class NegocioDb
{
    /** Ids fijos de semilla (24 hex) compartidos por semillas y doubles. */
    public const CATEGORIA = 'aaaaaaaaaaaaaaaaaaaaaaaa';
    public const PRODUCTO_HAMBURGUESA = 'bbbbbbbbbbbbbbbbbbbbbbbb';
    public const PRODUCTO_REFRESCO = 'cccccccccccccccccccccccc';
    public const VARIANTE_DOBLE = 'dddddddddddddddddddddddd';
    public const GRUPO_EXTRAS = 'eeeeeeeeeeeeeeeeeeeeeeee';
    public const GRUPO_SALSAS = 'ffffffffffffffffffffffff';
    public const MOD_TOCINO = '111111111111111111111111';
    public const MOD_QUESO = '222222222222222222222222';
    public const MOD_SALSA = '333333333333333333333333';
    public const MOD_CHIPOTLE = '444444444444444444444444';
    public const CLIENTE_FRECUENTE = '555555555555555555555555';

    public static function crear(): DatabaseInterface
    {
        $pdo = new PDO('sqlite::memory:');
        $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        $pdo->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);
        // Misma integridad referencial que DatabaseSQLite/produccion.
        $pdo->exec('PRAGMA foreign_keys = ON');
        $runner = new SqlRunner();
        foreach (self::migraciones() as $ruta) {
            $runner->ejecutarArchivo($pdo, $ruta);
        }
        return new PdoSqliteDb($pdo);
    }

    /** @return array<int, string> rutas de las migraciones en orden alfabetico */
    private static function migraciones(): array
    {
        $directorio = dirname(__DIR__, 2) . '/database/migrations';
        $archivos = [];
        foreach (scandir($directorio) ?: [] as $nombre) {
            if (str_ends_with($nombre, '.sql')) {
                $archivos[] = $directorio . '/' . $nombre;
            }
        }
        sort($archivos);
        return $archivos;
    }

    /**
     * Semilla de catalogo coherente con el double de CatalogoRepository:
     * hamburguesa 95.00 con variante Doble +25.00, grupo Extras (obligatorio,
     * max 2: Tocino 15.00, Queso 10.00) y grupo Salsas (opcional, max 1:
     * Salsa 5.00, Chipotle 6.00); refresco 50.00 sin grupos.
     *
     * @return array<string, mixed> estructura que consume el double de catalogo
     */
    public static function seedCatalogo(DatabaseInterface $db): array
    {
        $db->execute(
            'INSERT INTO categorias (id, nombre, activo) VALUES (:id, :nombre, 1)',
            ['id' => self::CATEGORIA, 'nombre' => 'Comida']
        );
        $productos = [
            self::PRODUCTO_HAMBURGUESA => 'Hamburguesa',
            self::PRODUCTO_REFRESCO => 'Refresco',
        ];
        foreach ($productos as $id => $nombre) {
            $db->execute(
                'INSERT INTO productos (id, categoria_id, nombre, precio_base_mxn, costo, stock_general, stock_minimo, tiene_variantes, activo)'
                . ' VALUES (:id, :categoria, :nombre, :precio, :costo, 100, 5, :variantes, 1)',
                [
                    'id' => $id,
                    'categoria' => self::CATEGORIA,
                    'nombre' => $nombre,
                    'precio' => $id === self::PRODUCTO_HAMBURGUESA ? '95.00' : '50.00',
                    'costo' => '30.00',
                    'variantes' => $id === self::PRODUCTO_HAMBURGUESA ? 1 : 0,
                ]
            );
        }
        $db->execute(
            'INSERT INTO variantes (id, producto_id, nombre, ajuste_precio, stock_especifico)'
            . ' VALUES (:id, :producto, :nombre, :ajuste, 20)',
            ['id' => self::VARIANTE_DOBLE, 'producto' => self::PRODUCTO_HAMBURGUESA, 'nombre' => 'Doble', 'ajuste' => '25.00']
        );
        $grupos = [
            ['id' => self::GRUPO_EXTRAS, 'nombre' => 'Extras', 'obligatorio' => 1, 'max' => 2, 'mods' => [
                ['id' => self::MOD_TOCINO, 'nombre' => 'Tocino', 'precio' => '15.00'],
                ['id' => self::MOD_QUESO, 'nombre' => 'Queso', 'precio' => '10.00'],
            ]],
            ['id' => self::GRUPO_SALSAS, 'nombre' => 'Salsas', 'obligatorio' => 0, 'max' => 1, 'mods' => [
                ['id' => self::MOD_SALSA, 'nombre' => 'Salsa extra', 'precio' => '5.00'],
                ['id' => self::MOD_CHIPOTLE, 'nombre' => 'Chipotle', 'precio' => '6.00'],
            ]],
        ];
        foreach ($grupos as $grupo) {
            $db->execute(
                'INSERT INTO grupos_modificador (id, producto_id, nombre, es_obligatorio, max_seleccion)'
                . ' VALUES (:id, :producto, :nombre, :obligatorio, :max)',
                [
                    'id' => $grupo['id'],
                    'producto' => self::PRODUCTO_HAMBURGUESA,
                    'nombre' => $grupo['nombre'],
                    'obligatorio' => $grupo['obligatorio'],
                    'max' => $grupo['max'],
                ]
            );
            foreach ($grupo['mods'] as $mod) {
                $db->execute(
                    'INSERT INTO modificadores (id, grupo_id, nombre, precio_adicional) VALUES (:id, :grupo, :nombre, :precio)',
                    ['id' => $mod['id'], 'grupo' => $grupo['id'], 'nombre' => $mod['nombre'], 'precio' => $mod['precio']]
                );
            }
        }

        return [
            'productos' => [
                self::PRODUCTO_HAMBURGUESA => ['id' => self::PRODUCTO_HAMBURGUESA, 'nombre' => 'Hamburguesa', 'categoria_id' => self::CATEGORIA, 'precio_base_mxn' => '95.00', 'activo' => true],
                self::PRODUCTO_REFRESCO => ['id' => self::PRODUCTO_REFRESCO, 'nombre' => 'Refresco', 'categoria_id' => self::CATEGORIA, 'precio_base_mxn' => '50.00', 'activo' => true],
            ],
            'variantes' => [
                self::VARIANTE_DOBLE => ['id' => self::VARIANTE_DOBLE, 'producto_id' => self::PRODUCTO_HAMBURGUESA, 'nombre' => 'Doble', 'ajuste_precio' => '25.00'],
            ],
            'grupos' => [
                self::PRODUCTO_HAMBURGUESA => [
                    ['id' => self::GRUPO_EXTRAS, 'nombre' => 'Extras', 'es_obligatorio' => true, 'max_seleccion' => 2, 'modificadores' => [
                        ['id' => self::MOD_TOCINO, 'nombre' => 'Tocino', 'precio_adicional' => '15.00'],
                        ['id' => self::MOD_QUESO, 'nombre' => 'Queso', 'precio_adicional' => '10.00'],
                    ]],
                    ['id' => self::GRUPO_SALSAS, 'nombre' => 'Salsas', 'es_obligatorio' => false, 'max_seleccion' => 1, 'modificadores' => [
                        ['id' => self::MOD_SALSA, 'nombre' => 'Salsa extra', 'precio_adicional' => '5.00'],
                        ['id' => self::MOD_CHIPOTLE, 'nombre' => 'Chipotle', 'precio_adicional' => '6.00'],
                    ]],
                ],
                self::PRODUCTO_REFRESCO => [],
            ],
        ];
    }

    /** Cliente frecuente activo para ventas con acumulacion de puntos. */
    public static function seedCliente(DatabaseInterface $db): string
    {
        $db->execute(
            'INSERT INTO clientes (id, nombre, telefono, consentimiento_datos, activo, puntos)'
            . " VALUES (:id, 'Cliente Frecuente', '6641234567', 'ACEPTADO', 1, 0)",
            ['id' => self::CLIENTE_FRECUENTE]
        );
        return self::CLIENTE_FRECUENTE;
    }

    /** Programa de lealtad activo (1 punto por moneda) para acumularPuntos. */
    public static function seedProgramaLealtad(DatabaseInterface $db): string
    {
        $db->execute(
            'INSERT INTO programas_lealtad (id, nombre, puntos_por_moneda, activo, nivel_bronce, nivel_plata, nivel_oro)'
            . " VALUES ('666666666666666666666666', 'Puntos CIG', '1.0000', 1, 0, 500, 2000)",
            []
        );
        return '666666666666666666666666';
    }

    /** Mesa ocupada (el cobro de la venta debe liberarla). */
    public static function seedMesa(DatabaseInterface $db, string $estado = 'OCUPADA'): string
    {
        $db->execute(
            "INSERT INTO zonas_mesa (id, nombre, activo, orden) VALUES ('777777777777777777777777', 'Salón', 1, 1)",
            []
        );
        $db->execute(
            'INSERT INTO mesas (id, zona_id, etiqueta, capacidad, estado, activo)'
            . " VALUES ('888888888888888888888888', '777777777777777777777777', 'M1', 4, :estado, 1)",
            ['estado' => $estado]
        );
        return '888888888888888888888888';
    }

    /**
     * Promocion PORCENTAJE activa y vigente con regla PRODUCTO sobre
     * $productoId (para el flujo de descuentos de la venta).
     */
    public static function seedPromocion(DatabaseInterface $db, string $productoId, string $valor = '20.00'): string
    {
        $db->execute(
            'INSERT INTO promociones (id, nombre, tipo, valor, fecha_inicio, fecha_fin, estado, activo)'
            . " VALUES ('c0c0c0c0c0c0c0c0c0c0c001', 'Promo de prueba', 'PORCENTAJE', :valor,"
            . " '2000-01-01 00:00:00', '2099-12-31 23:59:59', 'ACTIVA', 1)",
            ['valor' => $valor]
        );
        $db->execute(
            'INSERT INTO reglas_promocion (id, promocion_id, tipo, valor_id, valor, activo)'
            . " VALUES ('c0c0c0c0c0c0c0c0c0c0c002', 'c0c0c0c0c0c0c0c0c0c0c001', 'PRODUCTO', :producto, 'Producto elegible', 1)",
            ['producto' => $productoId]
        );
        return 'c0c0c0c0c0c0c0c0c0c0c001';
    }

    /**
     * Venta minima persistida directo (pruebas de caja: totales por cierre;
     * pruebas de pedidos: venta existente para el FK de pedidos.venta_id).
     *
     * @param array<int, array{metodo: string, moneda: string, monto: string}> $pagos
     */
    public static function seedVentaDirecta(
        DatabaseInterface $db,
        string $usuarioId,
        ?string $cierreId,
        array $pagos,
        int $numeroVenta = 1,
        string $estado = 'COMPLETADA'
    ): string {
        $ventaId = new_id();
        $db->execute(
            'INSERT INTO ventas (id, numero_venta, usuario_id, cierre_caja_id, monto_subtotal, monto_descuento, monto_iva,'
            . ' monto_total, moneda, estado, fecha_hora) VALUES (:id, :numero, :usuario, :cierre, :subtotal, :descuento,'
            . ' :iva, :total, :moneda, :estado, :fecha)',
            [
                'id' => $ventaId,
                'numero' => $numeroVenta,
                'usuario' => $usuarioId,
                'cierre' => $cierreId,
                'subtotal' => '0.00',
                'descuento' => '0.00',
                'iva' => '0.00',
                'total' => '0.00',
                'moneda' => 'MXN',
                'estado' => $estado,
                'fecha' => now_utc(),
            ]
        );
        foreach ($pagos as $pago) {
            $db->execute(
                'INSERT INTO pagos_venta (id, venta_id, metodo, moneda, monto_pagado, monto_recibido, cambio)'
                . ' VALUES (:id, :venta, :metodo, :moneda, :monto, :monto, :cambio)',
                [
                    'id' => new_id(),
                    'venta' => $ventaId,
                    'metodo' => $pago['metodo'],
                    'moneda' => $pago['moneda'],
                    'monto' => $pago['monto'],
                    'cambio' => '0.00',
                ]
            );
        }
        return $ventaId;
    }
}
