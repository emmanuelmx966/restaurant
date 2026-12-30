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
use function Cig\Core\new_id;
use function Cig\Core\now_utc;

/**
 * Semillas para las pruebas de Dashboard y Reportes sobre la base SQLite en
 * memoria de NegocioDb (14 migraciones reales). Reusa seedCatalogo/seedCliente
 * de NegocioDb y agrega inserciones directas con CONTROL de fecha_hora y
 * montos (las pruebas de zona horaria necesitan timestamps exactos).
 */
final class ReportesDb
{
    /** Usuario minimo (hash irrelevante para reportes: nunca se verifica). */
    public static function seedUsuario(DatabaseInterface $db, string $rol = 'ADMIN'): string
    {
        static $secuencia = 0;
        $secuencia++;
        $id = new_id();
        $db->execute(
            'INSERT INTO usuarios (id, email, password_hash, nombre_completo, rol, activo, bloqueado, creado_en)'
            . ' VALUES (:id, :email, :hash, :nombre, :rol, 1, 0, :creado)',
            [
                'id' => $id,
                'email' => sprintf('reportes%d@cig.test', $secuencia),
                'hash' => 'x-no-verificado',
                'nombre' => 'Usuario Reportes',
                'rol' => $rol,
                'creado' => now_utc(),
            ]
        );
        return $id;
    }

    /** Venta con fecha_hora y monto_total exactos (para pruebas de zona horaria). */
    public static function seedVenta(
        DatabaseInterface $db,
        string $usuarioId,
        int $numeroVenta,
        string $montoTotal,
        string $fechaHora,
        string $estado = 'COMPLETADA',
        ?string $clienteId = null
    ): string {
        $id = new_id();
        $db->execute(
            'INSERT INTO ventas (id, numero_venta, usuario_id, monto_subtotal, monto_descuento, monto_iva,'
            . ' monto_total, moneda, estado, fecha_hora, cliente_id)'
            . ' VALUES (:id, :numero, :usuario, :total, :descuento, :iva, :total2, :moneda, :estado, :fecha, :cliente)',
            [
                'id' => $id,
                'numero' => $numeroVenta,
                'usuario' => $usuarioId,
                'total' => $montoTotal,
                'descuento' => '0.00',
                'iva' => '0.00',
                'total2' => $montoTotal,
                'moneda' => 'MXN',
                'estado' => $estado,
                'fecha' => $fechaHora,
                'cliente' => $clienteId,
            ]
        );
        return $id;
    }

    /** Item de venta congelado. */
    public static function seedItemVenta(
        DatabaseInterface $db,
        string $ventaId,
        string $productoId,
        int $cantidad,
        string $precioUnitario
    ): string {
        $subtotal = \Cig\Core\Money::fromString($precioUnitario)->multiply((string) $cantidad)->amount();
        $id = new_id();
        $db->execute(
            'INSERT INTO items_venta (id, venta_id, producto_id, cantidad, precio_unitario_congelado, subtotal)'
            . ' VALUES (:id, :venta, :producto, :cantidad, :precio, :subtotal)',
            [
                'id' => $id,
                'venta' => $ventaId,
                'producto' => $productoId,
                'cantidad' => $cantidad,
                'precio' => $precioUnitario,
                'subtotal' => $subtotal,
            ]
        );
        return $id;
    }

    /**
     * Cierre de caja completo (sesion ABIERTA por defecto, tipo de cambio
     * '17.2500' como el contrato del POS).
     *
     * @param array<string, mixed> $sobrescribir
     */
    public static function seedCierre(DatabaseInterface $db, string $usuarioId, array $sobrescribir = []): string
    {
        $fila = array_merge([
            'id' => new_id(),
            'usuario_id' => $usuarioId,
            'apertura_mxn' => '1000.00',
            'apertura_usd' => '50.00',
            'tipo_cambio_dia' => '17.2500',
            'efectivo_esperado_mxn' => '1000.00',
            'efectivo_esperado_usd' => '50.00',
            'efectivo_real_mxn' => '1000.00',
            'efectivo_real_usd' => '50.00',
            'diferencia_mxn' => '0.00',
            'diferencia_usd' => '0.00',
            'fecha_apertura' => now_utc(),
            'fecha_cierre' => null,
        ], $sobrescribir);
        $db->execute(
            'INSERT INTO cierres_caja (id, usuario_id, apertura_mxn, apertura_usd, tipo_cambio_dia,'
            . ' efectivo_esperado_mxn, efectivo_esperado_usd, efectivo_real_mxn, efectivo_real_usd,'
            . ' diferencia_mxn, diferencia_usd, fecha_apertura, fecha_cierre)'
            . ' VALUES (:id, :usuario_id, :apertura_mxn, :apertura_usd, :tipo_cambio_dia,'
            . ' :efectivo_esperado_mxn, :efectivo_esperado_usd, :efectivo_real_mxn, :efectivo_real_usd,'
            . ' :diferencia_mxn, :diferencia_usd, :fecha_apertura, :fecha_cierre)',
            $fila
        );
        return (string) $fila['id'];
    }

    public static function seedGasto(DatabaseInterface $db, string $cierreId, string $usuarioId, string $monto, string $moneda = 'MXN'): string
    {
        $id = new_id();
        $db->execute(
            'INSERT INTO gastos_operativos (id, cierre_caja_id, usuario_id, descripcion, monto, moneda, fecha_hora)'
            . " VALUES (:id, :cierre, :usuario, 'Gasto de prueba', :monto, :moneda, :fecha)",
            ['id' => $id, 'cierre' => $cierreId, 'usuario' => $usuarioId, 'monto' => $monto, 'moneda' => $moneda, 'fecha' => now_utc()]
        );
        return $id;
    }

    /** Pago en efectivo de una venta (para ventas en efectivo de la conciliacion). */
    public static function seedPagoEfectivo(DatabaseInterface $db, string $ventaId, string $monto, string $moneda = 'MXN'): string
    {
        $id = new_id();
        $db->execute(
            'INSERT INTO pagos_venta (id, venta_id, metodo, moneda, monto_pagado, monto_recibido, cambio)'
            . " VALUES (:id, :venta, 'EFECTIVO', :moneda, :monto, :monto, '0.00')",
            ['id' => $id, 'venta' => $ventaId, 'moneda' => $moneda, 'monto' => $monto]
        );
        return $id;
    }

    public static function seedAuditoria(DatabaseInterface $db, string $usuarioId, string $accion, string $fechaHora): string
    {
        $id = new_id();
        $db->execute(
            'INSERT INTO registro_auditoria (id, usuario_id, accion, tipo_entidad, entidad_id, ip_address, fecha_hora)'
            . " VALUES (:id, :usuario, :accion, 'pruebas', 'entidad-1', '127.0.0.1', :fecha)",
            ['id' => $id, 'usuario' => $usuarioId, 'accion' => $accion, 'fecha' => $fechaHora]
        );
        return $id;
    }

    public static function seedPedido(DatabaseInterface $db, string $usuarioId, int $numero, string $estado): string
    {
        $id = new_id();
        $db->execute(
            'INSERT INTO pedidos (id, numero_pedido, canal, modalidad, estado, nombre_cliente, telefono_cliente, usuario_id, creado_en)'
            . " VALUES (:id, :numero, 'POS', 'LOCAL', :estado, 'Cliente POS', '6640000000', :usuario, :creado)",
            ['id' => $id, 'numero' => $numero, 'estado' => $estado, 'usuario' => $usuarioId, 'creado' => now_utc()]
        );
        return $id;
    }

    public static function seedReserva(DatabaseInterface $db, string $usuarioId, int $numero, string $fechaHora, string $estado = 'CONFIRMADA'): string
    {
        $id = new_id();
        $db->execute(
            'INSERT INTO reservas (id, numero_reserva, nombre_cliente, comensales, fecha_hora, estado, usuario_id, creado_en)'
            . " VALUES (:id, :numero, 'Reserva Prueba', 2, :fecha, :estado, :usuario, :creado)",
            ['id' => $id, 'numero' => $numero, 'fecha' => $fechaHora, 'estado' => $estado, 'usuario' => $usuarioId, 'creado' => now_utc()]
        );
        return $id;
    }

    /** Producto activo con stock bajo (existencia <= stock_minimo). */
    public static function seedProductoBajoStock(DatabaseInterface $db, string $categoriaId): string
    {
        $id = new_id();
        $db->execute(
            'INSERT INTO productos (id, categoria_id, nombre, precio_base_mxn, costo, stock_general, stock_minimo, activo)'
            . " VALUES (:id, :categoria, 'Producto bajo stock', '10.00', '5.00', 2, 5, 1)",
            ['id' => $id, 'categoria' => $categoriaId]
        );
        return $id;
    }
}
