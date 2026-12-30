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
use Cig\Core\Database\QueryBuilder;
use Cig\Modules\Empleados\EmpleadosRepository;
use Cig\Modules\Empleados\EmpleadosService;
use Cig\Modules\Mesas\MesasRepository;
use Cig\Modules\Mesas\MesasService;
use Cig\Modules\Turnos\TurnosRepository;
use Cig\Modules\Turnos\TurnosService;
use Cig\Modules\Usuarios\UsuariosRepository;
use Cig\Modules\Usuarios\UsuariosService;
use Cig\Security\AuditLogger;
use Cig\Security\PasswordHasher;
use function Cig\Core\new_id;
use function Cig\Core\now_utc;

/**
 * Helper de pruebas de los módulos de negocio (Empleados, Usuarios, Turnos,
 * Mesas): EXTIENDE tests/Support/DbHelper.php (reusa su config() real del
 * proyecto) y agrega la base SQLite en memoria con las tablas de las
 * migraciones 001, 005 (ventas, mínima), 007 y 009 que esos módulos tocan,
 * además de registro_auditoria para AuditLogger.
 *
 * DECIMAL(p,s) se crea como VARCHAR (misma traducción que
 * QueryBuilder::translateDdl para SQLite): la precisión de BCMath viaja en
 * el texto y las sumas se hacen con Money en PHP.
 */
final class ModulosDbHelper
{
    /** Hash cacheado de la contraseña de prueba (uno por proceso). */
    private static ?string $hashPrueba = null;

    /** Base SQLite en memoria con el esquema completo de los módulos. */
    public static function db(): DatabaseSQLite
    {
        $db = new DatabaseSQLite(['database' => ':memory:']);
        $db->connect(); // aplica PRAGMA foreign_keys = ON del driver.
        self::crearTablas($db);
        return $db;
    }

    /** Configuración real del proyecto (la misma de DbHelper). */
    public static function config(): Config
    {
        return DbHelper::config();
    }

    /** QueryBuilder del driver sqlite (candado asesor no-op en pruebas). */
    public static function qb(): QueryBuilder
    {
        return new QueryBuilder('sqlite');
    }

    /** AuditLogger sin sesión (usuario 'SISTEMA' en las pruebas). */
    public static function audit(DatabaseInterface $db): AuditLogger
    {
        return new AuditLogger($db, self::config());
    }

    // ==========================================================================
    // Fábricas de servicios (cableado igual que los bindings de cada módulo)
    // ==========================================================================

    public static function empleadosService(DatabaseInterface $db): EmpleadosService
    {
        return new EmpleadosService(
            $db,
            new EmpleadosRepository($db, self::qb()),
            new UsuariosRepository($db, self::qb()),
            self::audit($db)
        );
    }

    public static function usuariosService(DatabaseInterface $db): UsuariosService
    {
        return new UsuariosService(
            new UsuariosRepository($db, self::qb()),
            new EmpleadosRepository($db, self::qb()),
            new PasswordHasher(self::config()),
            self::audit($db)
        );
    }

    public static function turnosService(DatabaseInterface $db): TurnosService
    {
        return new TurnosService(
            $db,
            new TurnosRepository($db, self::qb()),
            new UsuariosRepository($db, self::qb()),
            self::audit($db)
        );
    }

    public static function mesasService(DatabaseInterface $db): MesasService
    {
        return new MesasService(
            $db,
            new MesasRepository($db, self::qb(), self::audit($db)),
            self::config(),
            self::audit($db)
        );
    }

    // ==========================================================================
    // Semillas
    // ==========================================================================

    /**
     * Inserta un departamento y devuelve la fila.
     *
     * @param array<string, mixed> $sobrescribir
     * @return array<string, mixed>
     */
    public static function seedDepartamento(DatabaseInterface $db, array $sobrescribir = []): array
    {
        $fila = array_merge([
            'id' => new_id(),
            'nombre' => 'Servicio',
            'descripcion' => null,
            'activo' => 1,
            'creado_en' => now_utc(),
        ], $sobrescribir);
        $db->execute(
            'INSERT INTO departamentos (id, nombre, descripcion, activo, creado_en)'
            . ' VALUES (:id, :nombre, :descripcion, :activo, :creado_en)',
            $fila
        );
        return $fila;
    }

    /**
     * Inserta un puesto y devuelve la fila.
     *
     * @param array<string, mixed> $sobrescribir
     * @return array<string, mixed>
     */
    public static function seedPuesto(DatabaseInterface $db, array $sobrescribir = []): array
    {
        $fila = array_merge([
            'id' => new_id(),
            'nombre' => 'Mesero',
            'descripcion' => null,
            'nivel' => null,
            'activo' => 1,
            'creado_en' => now_utc(),
        ], $sobrescribir);
        $db->execute(
            'INSERT INTO puestos (id, nombre, descripcion, nivel, activo, creado_en)'
            . ' VALUES (:id, :nombre, :descripcion, :nivel, :activo, :creado_en)',
            $fila
        );
        return $fila;
    }

    /**
     * Inserta un empleado y devuelve la fila.
     *
     * @param array<string, mixed> $sobrescribir
     * @return array<string, mixed>
     */
    public static function seedEmpleado(DatabaseInterface $db, array $sobrescribir = []): array
    {
        static $secuencia = 0;
        $secuencia++;
        $fila = array_merge([
            'id' => new_id(),
            'codigo_empleado' => sprintf('EMP-%04d', $secuencia),
            'nombre' => 'Empleado',
            'apellido_paterno' => 'De Prueba',
            'apellido_materno' => null,
            'fecha_nacimiento' => null,
            'telefono' => null,
            'email' => null,
            'direccion' => null,
            'puesto_id' => null,
            'departamento_id' => null,
            'fecha_ingreso' => now_utc(),
            'estado' => 'ACTIVO',
            'motivo_baja' => null,
            'notas' => null,
            'creado_en' => now_utc(),
        ], $sobrescribir);
        $db->execute(
            'INSERT INTO empleados (id, codigo_empleado, nombre, apellido_paterno, apellido_materno,'
            . ' fecha_nacimiento, telefono, email, direccion, puesto_id, departamento_id, fecha_ingreso,'
            . ' estado, motivo_baja, notas, creado_en)'
            . ' VALUES (:id, :codigo_empleado, :nombre, :apellido_paterno, :apellido_materno,'
            . ' :fecha_nacimiento, :telefono, :email, :direccion, :puesto_id, :departamento_id,'
            . ' :fecha_ingreso, :estado, :motivo_baja, :notas, :creado_en)',
            $fila
        );
        return $fila;
    }

    /**
     * Inserta un usuario y devuelve la fila (hash real de 'PasswordSegura1').
     *
     * @param array<string, mixed> $sobrescribir
     * @return array<string, mixed>
     */
    public static function seedUsuario(DatabaseInterface $db, array $sobrescribir = []): array
    {
        if (self::$hashPrueba === null) {
            self::$hashPrueba = (new PasswordHasher(self::config()))->hash('PasswordSegura1');
        }
        $fila = array_merge([
            'id' => new_id(),
            'email' => 'usuario' . bin2hex(random_bytes(4)) . '@cig.test',
            'password_hash' => self::$hashPrueba,
            'nombre_completo' => 'Usuario De Prueba',
            'rol' => 'CAJERO',
            'empleado_id' => null,
            'activo' => 1,
            'bloqueado' => 0,
            'motivo_bloqueo' => null,
            'tema' => 'theme-light',
            'creado_en' => now_utc(),
        ], $sobrescribir);
        $db->execute(
            'INSERT INTO usuarios (id, email, password_hash, nombre_completo, rol, empleado_id,'
            . ' activo, bloqueado, motivo_bloqueo, tema, creado_en)'
            . ' VALUES (:id, :email, :password_hash, :nombre_completo, :rol, :empleado_id,'
            . ' :activo, :bloqueado, :motivo_bloqueo, :tema, :creado_en)',
            $fila
        );
        return $fila;
    }

    /**
     * Inserta una zona de mesas y devuelve la fila.
     *
     * @param array<string, mixed> $sobrescribir
     * @return array<string, mixed>
     */
    public static function seedZona(DatabaseInterface $db, array $sobrescribir = []): array
    {
        $fila = array_merge([
            'id' => new_id(),
            'nombre' => 'Salon principal',
            'descripcion' => null,
            'activo' => 1,
            'orden' => 1,
            'creado_en' => now_utc(),
        ], $sobrescribir);
        $db->execute(
            'INSERT INTO zonas_mesa (id, nombre, descripcion, activo, orden, creado_en)'
            . ' VALUES (:id, :nombre, :descripcion, :activo, :orden, :creado_en)',
            $fila
        );
        return $fila;
    }

    /**
     * Inserta una mesa y devuelve la fila.
     *
     * @param array<string, mixed> $sobrescribir
     * @return array<string, mixed>
     */
    public static function seedMesa(DatabaseInterface $db, array $sobrescribir = []): array
    {
        static $secuencia = 0;
        $secuencia++;
        $fila = array_merge([
            'id' => new_id(),
            'zona_id' => null,
            'etiqueta' => 'M-' . $secuencia,
            'capacidad' => 4,
            'estado' => 'DISPONIBLE',
            'activo' => 1,
            'notas' => null,
            'creado_en' => now_utc(),
        ], $sobrescribir);
        $db->execute(
            'INSERT INTO mesas (id, zona_id, etiqueta, capacidad, estado, activo, notas, creado_en)'
            . ' VALUES (:id, :zona_id, :etiqueta, :capacidad, :estado, :activo, :notas, :creado_en)',
            $fila
        );
        return $fila;
    }

    /**
     * Inserta un turno y devuelve la fila.
     *
     * @param array<string, mixed> $sobrescribir
     * @return array<string, mixed>
     */
    public static function seedTurno(DatabaseInterface $db, string $usuarioId, string $horaInicio, string $horaFin, array $sobrescribir = []): array
    {
        $fila = array_merge([
            'id' => new_id(),
            'usuario_id' => $usuarioId,
            'fecha' => substr($horaInicio, 0, 10) . ' 00:00:00',
            'hora_inicio' => $horaInicio,
            'hora_fin' => $horaFin,
            'estado' => 'PROGRAMADO',
            'notas' => null,
            'creado_en' => now_utc(),
        ], $sobrescribir);
        $db->execute(
            'INSERT INTO turnos (id, usuario_id, fecha, hora_inicio, hora_fin, estado, notas, creado_en)'
            . ' VALUES (:id, :usuario_id, :fecha, :hora_inicio, :hora_fin, :estado, :notas, :creado_en)',
            $fila
        );
        return $fila;
    }

    /**
     * Inserta una asistencia y devuelve la fila.
     *
     * @param array<string, mixed> $sobrescribir
     * @return array<string, mixed>
     */
    public static function seedAsistencia(DatabaseInterface $db, string $turnoId, string $usuarioId, string $entrada, array $sobrescribir = []): array
    {
        $fila = array_merge([
            'id' => new_id(),
            'turno_id' => $turnoId,
            'usuario_id' => $usuarioId,
            'entrada' => $entrada,
            'salida' => null,
            'minutos_trabajados' => 0,
            'creado_en' => now_utc(),
        ], $sobrescribir);
        $db->execute(
            'INSERT INTO asistencias (id, turno_id, usuario_id, entrada, salida, minutos_trabajados, creado_en)'
            . ' VALUES (:id, :turno_id, :usuario_id, :entrada, :salida, :minutos_trabajados, :creado_en)',
            $fila
        );
        return $fila;
    }

    /**
     * Inserta una venta y devuelve la fila.
     *
     * @param array<string, mixed> $sobrescribir
     * @return array<string, mixed>
     */
    public static function seedVenta(DatabaseInterface $db, string $usuarioId, string $montoTotal, string $fechaHora, array $sobrescribir = []): array
    {
        static $secuencia = 0;
        $secuencia++;
        $fila = array_merge([
            'id' => new_id(),
            'numero_venta' => $secuencia,
            'usuario_id' => $usuarioId,
            'monto_total' => $montoTotal,
            'moneda' => 'MXN',
            'estado' => 'COMPLETADA',
            'fecha_hora' => $fechaHora,
            'creado_en' => now_utc(),
        ], $sobrescribir);
        $db->execute(
            'INSERT INTO ventas (id, numero_venta, usuario_id, monto_total, moneda, estado, fecha_hora, creado_en)'
            . ' VALUES (:id, :numero_venta, :usuario_id, :monto_total, :moneda, :estado, :fecha_hora, :creado_en)',
            $fila
        );
        return $fila;
    }

    /**
     * Inserta una propina y devuelve la fila.
     *
     * @param array<string, mixed> $sobrescribir
     * @return array<string, mixed>
     */
    public static function seedPropina(DatabaseInterface $db, string $ventaId, string $usuarioId, string $monto, array $sobrescribir = []): array
    {
        $fila = array_merge([
            'id' => new_id(),
            'venta_id' => $ventaId,
            'usuario_id' => $usuarioId,
            'monto' => $monto,
            'moneda' => 'MXN',
            'origen' => 'VENTA',
            'fecha' => now_utc(),
        ], $sobrescribir);
        $db->execute(
            'INSERT INTO propinas (id, venta_id, usuario_id, monto, moneda, origen, fecha)'
            . ' VALUES (:id, :venta_id, :usuario_id, :monto, :moneda, :origen, :fecha)',
            $fila
        );
        return $fila;
    }

    /**
     * Inserta la configuración de propinas activa y devuelve la fila.
     *
     * @param array<string, mixed> $sobrescribir
     * @return array<string, mixed>
     */
    public static function seedConfigPropinas(DatabaseInterface $db, string $usuarioId, array $sobrescribir = []): array
    {
        $fila = array_merge([
            'id' => new_id(),
            'metodo' => 'IGUAL',
            'activo' => 1,
            'porcentaje_cocina' => '0.00',
            'porcentaje_servicio' => '100.00',
            'usuario_id' => $usuarioId,
            'creado_en' => now_utc(),
        ], $sobrescribir);
        $db->execute(
            'INSERT INTO configuracion_propinas (id, metodo, activo, porcentaje_cocina, porcentaje_servicio, usuario_id, creado_en)'
            . ' VALUES (:id, :metodo, :activo, :porcentaje_cocina, :porcentaje_servicio, :usuario_id, :creado_en)',
            $fila
        );
        return $fila;
    }

    // ==========================================================================
    // Esquema
    // ==========================================================================

    private static function crearTablas(DatabaseInterface $db): void
    {
        // Migración 001 (identidad, tablas de empleados y usuarios).
        $db->execute(
            'CREATE TABLE puestos ('
            . ' id VARCHAR(24) PRIMARY KEY,'
            . ' nombre VARCHAR(255) NOT NULL UNIQUE,'
            . ' descripcion TEXT NULL,'
            . ' nivel VARCHAR(255) NULL,'
            . ' activo BOOLEAN NOT NULL DEFAULT 1,'
            . ' creado_en TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP)'
        );
        $db->execute(
            'CREATE TABLE departamentos ('
            . ' id VARCHAR(24) PRIMARY KEY,'
            . ' nombre VARCHAR(255) NOT NULL UNIQUE,'
            . ' descripcion TEXT NULL,'
            . ' activo BOOLEAN NOT NULL DEFAULT 1,'
            . ' creado_en TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP)'
        );
        $db->execute(
            'CREATE TABLE empleados ('
            . ' id VARCHAR(24) PRIMARY KEY,'
            . ' codigo_empleado VARCHAR(255) NOT NULL UNIQUE,'
            . ' nombre VARCHAR(255) NOT NULL,'
            . ' apellido_paterno VARCHAR(255) NOT NULL,'
            . ' apellido_materno VARCHAR(255) NULL,'
            . ' fecha_nacimiento TIMESTAMP NULL,'
            . ' telefono VARCHAR(255) NULL,'
            . ' email VARCHAR(255) NULL,'
            . ' direccion TEXT NULL,'
            . ' puesto_id VARCHAR(24) NULL REFERENCES puestos(id),'
            . ' departamento_id VARCHAR(24) NULL REFERENCES departamentos(id),'
            . ' fecha_ingreso TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,'
            . ' estado VARCHAR(30) NOT NULL DEFAULT \'ACTIVO\','
            . ' motivo_baja VARCHAR(255) NULL,'
            . ' notas TEXT NULL,'
            . ' creado_en TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,'
            . ' actualizado_en TIMESTAMP NULL)'
        );
        $db->execute(
            'CREATE TABLE usuarios ('
            . ' id VARCHAR(24) PRIMARY KEY,'
            . ' email VARCHAR(255) NOT NULL UNIQUE,'
            . ' password_hash VARCHAR(255) NOT NULL,'
            . ' nombre_completo VARCHAR(255) NOT NULL,'
            . ' rol VARCHAR(30) NOT NULL,'
            . ' activo BOOLEAN NOT NULL DEFAULT 1,'
            . ' empleado_id VARCHAR(24) NULL UNIQUE REFERENCES empleados(id),'
            . ' bloqueado BOOLEAN NOT NULL DEFAULT 0,'
            . ' motivo_bloqueo TEXT NULL,'
            . ' ultimo_acceso TIMESTAMP NULL,'
            . ' tema VARCHAR(30) NULL,'
            . ' creado_en TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,'
            . ' actualizado_en TIMESTAMP NULL)'
        );

        // Migración 005 (ventas: columnas que usan las propinas del turno).
        $db->execute(
            'CREATE TABLE ventas ('
            . ' id VARCHAR(24) PRIMARY KEY,'
            . ' numero_venta INT NOT NULL UNIQUE,'
            . ' usuario_id VARCHAR(24) NOT NULL REFERENCES usuarios(id),'
            . ' monto_total VARCHAR(13) NOT NULL,'
            . ' moneda VARCHAR(30) NOT NULL,'
            . ' estado VARCHAR(30) NOT NULL DEFAULT \'COMPLETADA\','
            . ' fecha_hora TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,'
            . ' mesa_id VARCHAR(24) NULL,'
            . ' cliente_id VARCHAR(24) NULL,'
            . ' creado_en TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP)'
        );

        // Migración 007 (mesas y reservas).
        $db->execute(
            'CREATE TABLE zonas_mesa ('
            . ' id VARCHAR(24) PRIMARY KEY,'
            . ' nombre VARCHAR(255) NOT NULL UNIQUE,'
            . ' descripcion TEXT NULL,'
            . ' activo BOOLEAN NOT NULL DEFAULT 1,'
            . ' orden INT NOT NULL DEFAULT 0,'
            . ' creado_en TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP)'
        );
        $db->execute(
            'CREATE TABLE mesas ('
            . ' id VARCHAR(24) PRIMARY KEY,'
            . ' zona_id VARCHAR(24) NOT NULL REFERENCES zonas_mesa(id),'
            . ' etiqueta VARCHAR(255) NOT NULL UNIQUE,'
            . ' capacidad INT NOT NULL,'
            . ' estado VARCHAR(30) NOT NULL DEFAULT \'DISPONIBLE\','
            . ' activo BOOLEAN NOT NULL DEFAULT 1,'
            . ' notas TEXT NULL,'
            . ' creado_en TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,'
            . ' actualizado_en TIMESTAMP NULL)'
        );
        $db->execute(
            'CREATE TABLE reservas ('
            . ' id VARCHAR(24) PRIMARY KEY,'
            . ' numero_reserva INT NOT NULL UNIQUE,'
            . ' mesa_id VARCHAR(24) NULL REFERENCES mesas(id),'
            . ' nombre_cliente VARCHAR(255) NOT NULL,'
            . ' telefono_cliente VARCHAR(255) NULL,'
            . ' comensales INT NOT NULL,'
            . ' fecha_hora TIMESTAMP NOT NULL,'
            . ' estado VARCHAR(30) NOT NULL DEFAULT \'CONFIRMADA\','
            . ' notas TEXT NULL,'
            . ' usuario_id VARCHAR(24) NOT NULL REFERENCES usuarios(id),'
            . ' creado_en TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,'
            . ' actualizado_en TIMESTAMP NULL)'
        );
        $db->execute(
            'CREATE TABLE reserva_mesa ('
            . ' reserva_id VARCHAR(24) NOT NULL REFERENCES reservas(id) ON DELETE CASCADE,'
            . ' mesa_id VARCHAR(24) NOT NULL REFERENCES mesas(id) ON DELETE CASCADE,'
            . ' fecha TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,'
            . ' PRIMARY KEY (reserva_id, mesa_id))'
        );
        $db->execute(
            'CREATE TABLE comensales ('
            . ' id VARCHAR(24) PRIMARY KEY,'
            . ' mesa_id VARCHAR(24) NOT NULL REFERENCES mesas(id) ON DELETE CASCADE,'
            . ' cantidad INT NOT NULL DEFAULT 1,'
            . ' registrado_en TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP)'
        );

        // Migración 009 (turnos).
        $db->execute(
            'CREATE TABLE turnos ('
            . ' id VARCHAR(24) PRIMARY KEY,'
            . ' usuario_id VARCHAR(24) NOT NULL REFERENCES usuarios(id),'
            . ' fecha TIMESTAMP NOT NULL,'
            . ' hora_inicio TIMESTAMP NOT NULL,'
            . ' hora_fin TIMESTAMP NOT NULL,'
            . ' estado VARCHAR(30) NOT NULL DEFAULT \'PROGRAMADO\','
            . ' notas TEXT NULL,'
            . ' creado_en TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,'
            . ' actualizado_en TIMESTAMP NULL)'
        );
        $db->execute(
            'CREATE TABLE asistencias ('
            . ' id VARCHAR(24) PRIMARY KEY,'
            . ' turno_id VARCHAR(24) NOT NULL REFERENCES turnos(id) ON DELETE CASCADE,'
            . ' usuario_id VARCHAR(24) NOT NULL REFERENCES usuarios(id),'
            . ' entrada TIMESTAMP NOT NULL,'
            . ' salida TIMESTAMP NULL,'
            . ' minutos_trabajados INT NOT NULL DEFAULT 0,'
            . ' creado_en TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP)'
        );
        $db->execute(
            'CREATE TABLE propinas ('
            . ' id VARCHAR(24) PRIMARY KEY,'
            . ' venta_id VARCHAR(24) NOT NULL UNIQUE REFERENCES ventas(id),'
            . ' usuario_id VARCHAR(24) NOT NULL REFERENCES usuarios(id),'
            . ' monto VARCHAR(10) NOT NULL,'
            . ' moneda VARCHAR(30) NOT NULL DEFAULT \'MXN\','
            . ' origen VARCHAR(30) NOT NULL DEFAULT \'VENTA\','
            . ' fecha TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP)'
        );
        $db->execute(
            'CREATE TABLE configuracion_propinas ('
            . ' id VARCHAR(24) PRIMARY KEY,'
            . ' metodo VARCHAR(30) NOT NULL,'
            . ' activo BOOLEAN NOT NULL DEFAULT 1,'
            . ' porcentaje_cocina VARCHAR(10) NOT NULL DEFAULT \'0.00\','
            . ' porcentaje_servicio VARCHAR(10) NOT NULL DEFAULT \'100.00\','
            . ' usuario_id VARCHAR(24) NOT NULL REFERENCES usuarios(id),'
            . ' creado_en TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,'
            . ' actualizado_en TIMESTAMP NULL)'
        );

        // Auditoría (para AuditLogger de toda escritura).
        $db->execute(
            'CREATE TABLE registro_auditoria ('
            . ' id VARCHAR(24) PRIMARY KEY,'
            . ' usuario_id VARCHAR(24) NOT NULL,'
            . ' accion VARCHAR(60) NOT NULL,'
            . ' tipo_entidad VARCHAR(60) NOT NULL,'
            . ' entidad_id VARCHAR(64) NOT NULL,'
            . ' estado_anterior TEXT NOT NULL,'
            . ' estado_nuevo TEXT NOT NULL,'
            . ' metadatos TEXT NOT NULL,'
            . ' ip_address VARCHAR(45) NULL,'
            . ' user_agent VARCHAR(255) NULL,'
            . ' fecha_hora TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP)'
        );
    }
}
