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

use Cig\Core\Config;
use Cig\Core\Database\DatabaseInterface;
use Cig\Core\Database\DatabaseSQLite;
use Cig\Modules\Clientes\ClientesRepository;
use Cig\Modules\Clientes\ClientesService;
use Cig\Modules\Compras\ComprasRepository;
use Cig\Modules\Compras\ComprasService;
use Cig\Modules\Promociones\PromocionesRepository;
use Cig\Modules\Promociones\PromocionesService;
use Cig\Modules\Proveedores\ProveedoresRepository;
use Cig\Modules\Proveedores\ProveedoresService;
use Cig\Security\AuditLogger;
use function Cig\Core\new_id;
use function Cig\Core\now_utc;

/**
 * Base de pruebas de los modulos de negocio (SA-003d): SQLite en memoria con
 * el esquema de las migraciones 008_clientes, 010_compras y 012_promociones
 * (DECIMAL como VARCHAR para conservar la precision de los strings Money,
 * misma politica que QueryBuilder::translateDdl), mas registro_auditoria
 * para el AuditLogger real.
 *
 * Los modulos vecinos (Catalogo, Inventario, Caja) no existen en el esquema
 * de pruebas: sus colaboradores entran como DOUBLES (clases *Doble).
 */
final class NegocioEsquema
{
    /** Base nueva en memoria con el esquema completo. */
    public static function crear(): DatabaseInterface
    {
        $db = new DatabaseSQLite(['database' => ':memory:']);
        foreach (self::ddl() as $sql) {
            $db->execute($sql);
        }
        return $db;
    }

    /** Configuracion real del proyecto (app.por_pagina, security.audit...). */
    public static function config(): Config
    {
        return new Config(dirname(__DIR__, 2) . '/config');
    }

    public static function auditor(DatabaseInterface $db): AuditLogger
    {
        return new AuditLogger($db, self::config());
    }

    /** ComprasService con colaboradores double (catalogo, inventario, caja). */
    public static function compras(
        DatabaseInterface $db,
        ?CatalogoRepositoryDoble $catalogo = null,
        ?InventarioServiceDoble $inventario = null,
        ?CajaRepositoryDoble $caja = null
    ): ComprasService {
        return new ComprasService(
            $db,
            new ComprasRepository($db, self::qb($db)),
            new ProveedoresRepository($db, self::qb($db)),
            $catalogo ?? new CatalogoRepositoryDoble(),
            $inventario ?? new InventarioServiceDoble(),
            $caja ?? new CajaRepositoryDoble(),
            self::auditor($db),
            self::config()
        );
    }

    public static function proveedores(DatabaseInterface $db): ProveedoresService
    {
        return new ProveedoresService(
            new ProveedoresRepository($db, self::qb($db)),
            new ComprasRepository($db, self::qb($db)),
            self::auditor($db),
            self::config()
        );
    }

    public static function promociones(DatabaseInterface $db, ?CatalogoRepositoryDoble $catalogo = null): PromocionesService
    {
        return new PromocionesService(
            $db,
            new PromocionesRepository($db, self::qb($db)),
            $catalogo ?? new CatalogoRepositoryDoble(),
            self::auditor($db)
        );
    }

    public static function clientes(DatabaseInterface $db): ClientesService
    {
        return new ClientesService(
            $db,
            new ClientesRepository($db, self::qb($db)),
            self::auditor($db),
            self::config()
        );
    }

    // ------------------------------------------------------------------
    // Siembra directa (filas concretas para arreglos especificos)
    // ------------------------------------------------------------------

    /** Inserta un proveedor y devuelve su id. @param array<string, mixed> $datos */
    public static function proveedor(DatabaseInterface $db, array $datos = []): string
    {
        $id = $datos['id'] ?? new_id();
        $db->execute(
            'INSERT INTO proveedores (id, razon_social, contacto, email, telefono, direccion, activo, creado_en)'
            . ' VALUES (:id, :razon_social, :contacto, :email, :telefono, :direccion, :activo, :creado_en)',
            [
                'id' => $id,
                'razon_social' => (string) ($datos['razon_social'] ?? 'Proveedor de Prueba'),
                'contacto' => $datos['contacto'] ?? null,
                'email' => $datos['email'] ?? null,
                'telefono' => $datos['telefono'] ?? null,
                'direccion' => $datos['direccion'] ?? null,
                'activo' => (int) ($datos['activo'] ?? 1),
                'creado_en' => now_utc(),
            ]
        );
        return $id;
    }

    /** Inserta una promocion con reglas y devuelve su id. @param array<string, mixed> $datos @param array<int, array<string, mixed>> $reglas */
    public static function promocion(DatabaseInterface $db, array $datos, array $reglas = []): string
    {
        $id = $datos['id'] ?? new_id();
        $db->execute(
            'INSERT INTO promociones (id, nombre, descripcion, tipo, valor, fecha_inicio, fecha_fin, estado, activo, creado_en)'
            . ' VALUES (:id, :nombre, :descripcion, :tipo, :valor, :fecha_inicio, :fecha_fin, :estado, :activo, :creado_en)',
            [
                'id' => $id,
                'nombre' => (string) ($datos['nombre'] ?? 'Promocion de Prueba'),
                'descripcion' => $datos['descripcion'] ?? null,
                'tipo' => (string) ($datos['tipo'] ?? 'PORCENTAJE'),
                'valor' => (string) ($datos['valor'] ?? '10.00'),
                'fecha_inicio' => (string) ($datos['fecha_inicio'] ?? '2000-01-01 00:00:00'),
                'fecha_fin' => (string) ($datos['fecha_fin'] ?? '2099-12-31 23:59:59'),
                'estado' => (string) ($datos['estado'] ?? 'ACTIVA'),
                'activo' => (int) ($datos['activo'] ?? 1),
                'creado_en' => now_utc(),
            ]
        );
        foreach ($reglas as $regla) {
            $db->execute(
                'INSERT INTO reglas_promocion (id, promocion_id, tipo, valor_id, valor, activo)'
                . ' VALUES (:id, :promocion_id, :tipo, :valor_id, :valor, :activo)',
                [
                    'id' => new_id(),
                    'promocion_id' => $id,
                    'tipo' => (string) $regla['tipo'],
                    'valor_id' => $regla['valor_id'] ?? null,
                    'valor' => (string) $regla['valor'],
                    'activo' => (int) ($regla['activo'] ?? 1),
                ]
            );
        }
        return $id;
    }

    /** Inserta un cliente y devuelve su id. @param array<string, mixed> $datos */
    public static function cliente(DatabaseInterface $db, array $datos = []): string
    {
        $id = $datos['id'] ?? new_id();
        $db->execute(
            'INSERT INTO clientes (id, nombre, telefono, email, direccion, fecha_nacimiento,'
            . ' consentimiento_datos, consentimiento_fecha, consentimiento_canal, notas, activo, puntos, nivel, creado_en)'
            . ' VALUES (:id, :nombre, :telefono, :email, :direccion, :fecha_nacimiento,'
            . ' :consentimiento_datos, :consentimiento_fecha, :consentimiento_canal, :notas, :activo, :puntos, :nivel, :creado_en)',
            [
                'id' => $id,
                'nombre' => (string) ($datos['nombre'] ?? 'Cliente de Prueba'),
                'telefono' => $datos['telefono'] ?? null,
                'email' => $datos['email'] ?? null,
                'direccion' => $datos['direccion'] ?? null,
                'fecha_nacimiento' => $datos['fecha_nacimiento'] ?? null,
                'consentimiento_datos' => (string) ($datos['consentimiento_datos'] ?? 'PENDIENTE'),
                'consentimiento_fecha' => $datos['consentimiento_fecha'] ?? null,
                'consentimiento_canal' => $datos['consentimiento_canal'] ?? null,
                'notas' => $datos['notas'] ?? null,
                'activo' => (int) ($datos['activo'] ?? 1),
                'puntos' => (int) ($datos['puntos'] ?? 0),
                'nivel' => (string) ($datos['nivel'] ?? 'BRONCE'),
                'creado_en' => now_utc(),
            ]
        );
        return $id;
    }

    /**
     * Inserta un programa de lealtad y devuelve su id.
     *
     * @param array<string, mixed> $datos
     */
    public static function programa(DatabaseInterface $db, array $datos = []): string
    {
        $id = $datos['id'] ?? new_id();
        $db->execute(
            'INSERT INTO programas_lealtad (id, nombre, descripcion, puntos_por_moneda, activo,'
            . ' nivel_bronce, nivel_plata, nivel_oro, creado_en)'
            . ' VALUES (:id, :nombre, :descripcion, :puntos_por_moneda, :activo,'
            . ' :nivel_bronce, :nivel_plata, :nivel_oro, :creado_en)',
            [
                'id' => $id,
                'nombre' => (string) ($datos['nombre'] ?? 'Programa de Prueba'),
                'descripcion' => $datos['descripcion'] ?? null,
                'puntos_por_moneda' => (string) ($datos['puntos_por_moneda'] ?? '1.0000'),
                'activo' => (int) ($datos['activo'] ?? 1),
                'nivel_bronce' => (int) ($datos['nivel_bronce'] ?? 0),
                'nivel_plata' => (int) ($datos['nivel_plata'] ?? 500),
                'nivel_oro' => (int) ($datos['nivel_oro'] ?? 2000),
                'creado_en' => now_utc(),
            ]
        );
        return $id;
    }

    /** Inserta una recompensa y devuelve su id. @param array<string, mixed> $datos */
    public static function recompensa(DatabaseInterface $db, string $programaId, array $datos = []): string
    {
        $id = $datos['id'] ?? new_id();
        $db->execute(
            'INSERT INTO recompensas (id, programa_id, nombre, descripcion, puntos_requeridos, activo, creado_en)'
            . ' VALUES (:id, :programa_id, :nombre, :descripcion, :puntos_requeridos, :activo, :creado_en)',
            [
                'id' => $id,
                'programa_id' => $programaId,
                'nombre' => (string) ($datos['nombre'] ?? 'Recompensa de Prueba'),
                'descripcion' => $datos['descripcion'] ?? null,
                'puntos_requeridos' => (int) ($datos['puntos_requeridos'] ?? 100),
                'activo' => (int) ($datos['activo'] ?? 1),
                'creado_en' => now_utc(),
            ]
        );
        return $id;
    }

    // ------------------------------------------------------------------
    // Privados
    // ------------------------------------------------------------------

    private static function qb(DatabaseInterface $db): \Cig\Core\Database\QueryBuilder
    {
        return new \Cig\Core\Database\QueryBuilder($db->driver(), $db);
    }

    /** @return array<int, string> */
    private static function ddl(): array
    {
        return [
            // Migracion 010: compras.
            'CREATE TABLE proveedores (
                id VARCHAR(24) PRIMARY KEY,
                razon_social VARCHAR(255) NOT NULL UNIQUE,
                contacto VARCHAR(255) NULL,
                email VARCHAR(255) NULL,
                telefono VARCHAR(255) NULL,
                direccion TEXT NULL,
                activo BOOLEAN NOT NULL DEFAULT 1,
                creado_en TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
                actualizado_en TIMESTAMP NULL
            )',
            'CREATE TABLE ordenes_compra (
                id VARCHAR(24) PRIMARY KEY,
                numero_orden INT NOT NULL UNIQUE,
                proveedor_id VARCHAR(24) NOT NULL,
                estado VARCHAR(30) NOT NULL DEFAULT \'EMITIDA\',
                fecha_emision TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
                fecha_recepcion TIMESTAMP NULL,
                notas TEXT NULL,
                usuario_id VARCHAR(24) NOT NULL,
                creado_en TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
                actualizado_en TIMESTAMP NULL
            )',
            'CREATE TABLE items_orden_compra (
                id VARCHAR(24) PRIMARY KEY,
                orden_id VARCHAR(24) NOT NULL,
                producto_id VARCHAR(24) NOT NULL,
                cantidad_ordenada INT NOT NULL,
                cantidad_recibida INT NOT NULL DEFAULT 0,
                precio_unitario VARCHAR(13) NOT NULL,
                subtotal VARCHAR(13) NOT NULL
            )',
            'CREATE TABLE recepciones_mercancia (
                id VARCHAR(24) PRIMARY KEY,
                orden_id VARCHAR(24) NOT NULL,
                usuario_id VARCHAR(24) NOT NULL,
                fecha TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
                notas TEXT NULL,
                items TEXT NULL
            )',
            'CREATE TABLE cuentas_por_pagar (
                id VARCHAR(24) PRIMARY KEY,
                proveedor_id VARCHAR(24) NOT NULL,
                orden_compra_id VARCHAR(24) NULL,
                monto VARCHAR(13) NOT NULL,
                monto_pagado VARCHAR(13) NOT NULL DEFAULT \'0.00\',
                estado VARCHAR(30) NOT NULL DEFAULT \'PENDIENTE\',
                fecha_emision TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
                fecha_vencimiento TIMESTAMP NOT NULL,
                fecha_pago TIMESTAMP NULL,
                gasto_operativo_id VARCHAR(24) NULL,
                notas TEXT NULL,
                creado_en TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
                actualizado_en TIMESTAMP NULL
            )',
            // Migracion 012: promociones.
            'CREATE TABLE promociones (
                id VARCHAR(24) PRIMARY KEY,
                nombre VARCHAR(255) NOT NULL UNIQUE,
                descripcion TEXT NULL,
                tipo VARCHAR(30) NOT NULL,
                valor VARCHAR(13) NOT NULL,
                fecha_inicio TIMESTAMP NOT NULL,
                fecha_fin TIMESTAMP NOT NULL,
                estado VARCHAR(30) NOT NULL DEFAULT \'ACTIVA\',
                activo BOOLEAN NOT NULL DEFAULT 1,
                creado_en TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
                actualizado_en TIMESTAMP NULL
            )',
            'CREATE TABLE reglas_promocion (
                id VARCHAR(24) PRIMARY KEY,
                promocion_id VARCHAR(24) NOT NULL,
                tipo VARCHAR(30) NOT NULL,
                valor_id VARCHAR(255) NULL,
                valor VARCHAR(255) NOT NULL,
                activo BOOLEAN NOT NULL DEFAULT 1
            )',
            // Migracion 008: clientes y lealtad.
            'CREATE TABLE clientes (
                id VARCHAR(24) PRIMARY KEY,
                nombre VARCHAR(255) NOT NULL,
                telefono VARCHAR(255) NULL,
                email VARCHAR(255) NULL UNIQUE,
                direccion TEXT NULL,
                fecha_nacimiento TIMESTAMP NULL,
                consentimiento_datos VARCHAR(30) NOT NULL DEFAULT \'PENDIENTE\',
                consentimiento_fecha TIMESTAMP NULL,
                consentimiento_canal VARCHAR(255) NULL,
                notas TEXT NULL,
                activo BOOLEAN NOT NULL DEFAULT 1,
                puntos INT NOT NULL DEFAULT 0,
                nivel VARCHAR(30) NOT NULL DEFAULT \'BRONCE\',
                creado_en TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
                actualizado_en TIMESTAMP NULL
            )',
            'CREATE TABLE historial_clientes (
                id VARCHAR(24) PRIMARY KEY,
                cliente_id VARCHAR(24) NOT NULL,
                tipo_evento VARCHAR(255) NOT NULL,
                descripcion TEXT NOT NULL,
                puntos_ganados INT NOT NULL DEFAULT 0,
                puntos_gastados INT NOT NULL DEFAULT 0,
                fecha_evento TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
            )',
            'CREATE TABLE programas_lealtad (
                id VARCHAR(24) PRIMARY KEY,
                nombre VARCHAR(255) NOT NULL UNIQUE,
                descripcion TEXT NULL,
                puntos_por_moneda VARCHAR(14) NOT NULL DEFAULT \'1.0000\',
                activo BOOLEAN NOT NULL DEFAULT 1,
                nivel_bronce INT NOT NULL DEFAULT 0,
                nivel_plata INT NOT NULL DEFAULT 500,
                nivel_oro INT NOT NULL DEFAULT 2000,
                creado_en TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
                actualizado_en TIMESTAMP NULL
            )',
            'CREATE TABLE recompensas (
                id VARCHAR(24) PRIMARY KEY,
                programa_id VARCHAR(24) NOT NULL,
                nombre VARCHAR(255) NOT NULL,
                descripcion TEXT NULL,
                puntos_requeridos INT NOT NULL,
                activo BOOLEAN NOT NULL DEFAULT 1,
                creado_en TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
            )',
            'CREATE TABLE recompensas_redimidas (
                id VARCHAR(24) PRIMARY KEY,
                cliente_id VARCHAR(24) NOT NULL,
                recompensa_id VARCHAR(24) NOT NULL,
                puntos_gastados INT NOT NULL,
                venta_id VARCHAR(24) NULL,
                usuario_id VARCHAR(24) NOT NULL,
                fecha TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
            )',
            // Auditoria (para el AuditLogger real de los servicios).
            'CREATE TABLE registro_auditoria (
                id VARCHAR(24) PRIMARY KEY,
                usuario_id VARCHAR(24) NOT NULL,
                accion VARCHAR(60) NOT NULL,
                tipo_entidad VARCHAR(60) NOT NULL,
                entidad_id VARCHAR(64) NOT NULL,
                estado_anterior TEXT NOT NULL,
                estado_nuevo TEXT NOT NULL,
                metadatos TEXT NOT NULL,
                ip_address VARCHAR(45) NULL,
                user_agent VARCHAR(255) NULL,
                fecha_hora TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
            )',
        ];
    }
}
