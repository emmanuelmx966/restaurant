-- CIG RESTAURANT - Sistema de Gestión Integral
-- Copyright (c) 2026-Emmanuel Caballero De La Rosa. Todos los derechos reservados.
-- Ubicación: Tijuana, Baja California, México.
-- Contacto: caballeroemanuel966@gmail.com | emmanuel@emmanuel-mx.com
-- ADVERTENCIA LEGAL DE PROPIEDAD EXCLUSIVA: El uso de la denominación "CIG" o cualquier
-- mención a esta organización no figura en una cesión directa de derechos. Emmanuel
-- Caballero De La Rosa es el único y absoluto propietario de todos los derechos de autor,
-- propiedad intelectual y activos derivados de este sistema. Cualquier transferencia solo
-- es posible mediante procesos legales. El uso, copia, modificación o distribución no
-- autorizada está estrictamente prohibida.
-- @version 0.1.0
-- @creation date 2026-12-30
-- @latest edition 2026-12-30

-- Migración 001: Identidad (7 tablas).
-- Tablas: puestos, departamentos, empleados, usuarios, intentos_login, mfa_config,
-- user_mfa. Portadas de los models Puesto, Departamento, Empleado y Usuario del
-- esquema del sistema anterior, más las tablas nuevas de seguridad exigidas por la
-- orden. Cambios documentados:
--   * El rol AUDITOR_EXTERNO pasa a llamarse INVITADO_AUDITORIA.
--   * El secreto MFA ya NO vive en usuarios: se registra cifrado en user_mfa.
--   * usuarios agrega la columna tema (preferencia visual).
-- Los ids los genera la aplicación (Cig\Core\new_id(), 24 caracteres hexadecimales):
-- por eso ninguna tabla usa valores por defecto de base de datos para la clave primaria.

CREATE TABLE puestos (
    id VARCHAR(24) NOT NULL,
    nombre VARCHAR(255) NOT NULL,
    descripcion TEXT NULL,
    nivel VARCHAR(255) NULL,
    activo BOOLEAN NOT NULL DEFAULT TRUE,
    creado_en TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    actualizado_en TIMESTAMP NULL,
    CONSTRAINT pk_puestos PRIMARY KEY (id),
    CONSTRAINT uq_puestos_nombre UNIQUE (nombre)
);

CREATE TABLE departamentos (
    id VARCHAR(24) NOT NULL,
    nombre VARCHAR(255) NOT NULL,
    descripcion TEXT NULL,
    activo BOOLEAN NOT NULL DEFAULT TRUE,
    creado_en TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    actualizado_en TIMESTAMP NULL,
    CONSTRAINT pk_departamentos PRIMARY KEY (id),
    CONSTRAINT uq_departamentos_nombre UNIQUE (nombre)
);

CREATE TABLE empleados (
    id VARCHAR(24) NOT NULL,
    codigo_empleado VARCHAR(255) NOT NULL,
    nombre VARCHAR(255) NOT NULL,
    apellido_paterno VARCHAR(255) NOT NULL,
    apellido_materno VARCHAR(255) NULL,
    fecha_nacimiento TIMESTAMP NULL,
    telefono VARCHAR(255) NULL,
    email VARCHAR(255) NULL,
    direccion TEXT NULL,
    puesto_id VARCHAR(24) NULL,
    departamento_id VARCHAR(24) NULL,
    fecha_ingreso TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    estado VARCHAR(30) NOT NULL DEFAULT 'ACTIVO',
    motivo_baja VARCHAR(255) NULL,
    notas TEXT NULL,
    creado_en TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    actualizado_en TIMESTAMP NULL,
    CONSTRAINT pk_empleados PRIMARY KEY (id),
    CONSTRAINT uq_empleados_codigo_empleado UNIQUE (codigo_empleado),
    CONSTRAINT chk_empleados_estado CHECK (estado IN ('ACTIVO', 'INACTIVO', 'BAJA')),
    CONSTRAINT fk_empleados_puesto_id FOREIGN KEY (puesto_id) REFERENCES puestos(id),
    CONSTRAINT fk_empleados_departamento_id FOREIGN KEY (departamento_id) REFERENCES departamentos(id)
);

CREATE TABLE usuarios (
    id VARCHAR(24) NOT NULL,
    email VARCHAR(255) NOT NULL,
    password_hash VARCHAR(255) NOT NULL,
    nombre_completo VARCHAR(255) NOT NULL,
    rol VARCHAR(30) NOT NULL,
    activo BOOLEAN NOT NULL DEFAULT TRUE,
    empleado_id VARCHAR(24) NULL,
    bloqueado BOOLEAN NOT NULL DEFAULT FALSE,
    motivo_bloqueo TEXT NULL,
    ultimo_acceso TIMESTAMP NULL,
    tema VARCHAR(30) NULL,
    creado_en TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    actualizado_en TIMESTAMP NULL,
    CONSTRAINT pk_usuarios PRIMARY KEY (id),
    CONSTRAINT uq_usuarios_email UNIQUE (email),
    CONSTRAINT uq_usuarios_empleado_id UNIQUE (empleado_id),
    CONSTRAINT chk_usuarios_rol CHECK (rol IN ('ADMIN', 'GERENTE', 'CAJERO', 'COCINA', 'INVITADO_AUDITORIA')),
    CONSTRAINT fk_usuarios_empleado_id FOREIGN KEY (empleado_id) REFERENCES empleados(id)
);

CREATE TABLE intentos_login (
    id VARCHAR(24) NOT NULL,
    email VARCHAR(255) NOT NULL,
    ip VARCHAR(45) NOT NULL,
    exito BOOLEAN NOT NULL,
    intentado_en TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT pk_intentos_login PRIMARY KEY (id)
);

CREATE INDEX idx_intentos_email_ip_fecha ON intentos_login (email, ip, intentado_en);

CREATE TABLE mfa_config (
    id VARCHAR(24) NOT NULL,
    rol VARCHAR(30) NOT NULL,
    requerido BOOLEAN NOT NULL DEFAULT FALSE,
    actualizado_en TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT pk_mfa_config PRIMARY KEY (id),
    CONSTRAINT uq_mfa_config_rol UNIQUE (rol),
    CONSTRAINT chk_mfa_config_rol CHECK (rol IN ('ADMIN', 'GERENTE', 'CAJERO', 'COCINA', 'INVITADO_AUDITORIA'))
);

CREATE TABLE user_mfa (
    id VARCHAR(24) NOT NULL,
    usuario_id VARCHAR(24) NOT NULL,
    secreto_cifrado VARCHAR(512) NOT NULL,
    activo BOOLEAN NOT NULL DEFAULT FALSE,
    creado_en TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT pk_user_mfa PRIMARY KEY (id),
    CONSTRAINT uq_user_mfa_usuario_id UNIQUE (usuario_id),
    CONSTRAINT fk_user_mfa_usuario_id FOREIGN KEY (usuario_id) REFERENCES usuarios(id) ON DELETE CASCADE
);

-- Fin de la migración 001
