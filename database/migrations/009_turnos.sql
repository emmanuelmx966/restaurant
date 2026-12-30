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

-- Migración 009: Empleados y turnos (4 tablas).
-- Tablas: turnos, asistencias, propinas, configuracion_propinas. Portadas de los
-- models Turno, Asistencia, Propina y ConfiguracionPropinas del esquema anterior.
-- propinas.venta_id es UNIQUE: cada venta genera a lo sumo un registro de
-- propina; su distribución entre empleados se calcula con el método de
-- configuracion_propinas.

CREATE TABLE turnos (
    id VARCHAR(24) NOT NULL,
    usuario_id VARCHAR(24) NOT NULL,
    fecha TIMESTAMP NOT NULL,
    hora_inicio TIMESTAMP NOT NULL,
    hora_fin TIMESTAMP NOT NULL,
    estado VARCHAR(30) NOT NULL DEFAULT 'PROGRAMADO',
    notas TEXT NULL,
    creado_en TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    actualizado_en TIMESTAMP NULL,
    CONSTRAINT pk_turnos PRIMARY KEY (id),
    CONSTRAINT chk_turnos_estado CHECK (estado IN ('PROGRAMADO', 'EN_CURSO', 'CERRADO', 'AUSENTE')),
    CONSTRAINT fk_turnos_usuario_id FOREIGN KEY (usuario_id) REFERENCES usuarios(id)
);

CREATE TABLE asistencias (
    id VARCHAR(24) NOT NULL,
    turno_id VARCHAR(24) NOT NULL,
    usuario_id VARCHAR(24) NOT NULL,
    entrada TIMESTAMP NOT NULL,
    salida TIMESTAMP NULL,
    minutos_trabajados INT NOT NULL DEFAULT 0,
    creado_en TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT pk_asistencias PRIMARY KEY (id),
    CONSTRAINT fk_asistencias_turno_id FOREIGN KEY (turno_id) REFERENCES turnos(id) ON DELETE CASCADE,
    CONSTRAINT fk_asistencias_usuario_id FOREIGN KEY (usuario_id) REFERENCES usuarios(id)
);

CREATE TABLE propinas (
    id VARCHAR(24) NOT NULL,
    venta_id VARCHAR(24) NOT NULL,
    usuario_id VARCHAR(24) NOT NULL,
    monto DECIMAL(10,2) NOT NULL,
    moneda VARCHAR(30) NOT NULL DEFAULT 'MXN',
    origen VARCHAR(30) NOT NULL DEFAULT 'VENTA',
    fecha TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT pk_propinas PRIMARY KEY (id),
    CONSTRAINT uq_propinas_venta_id UNIQUE (venta_id),
    CONSTRAINT chk_propinas_moneda CHECK (moneda IN ('MXN', 'USD')),
    CONSTRAINT fk_propinas_venta_id FOREIGN KEY (venta_id) REFERENCES ventas(id),
    CONSTRAINT fk_propinas_usuario_id FOREIGN KEY (usuario_id) REFERENCES usuarios(id)
);

CREATE TABLE configuracion_propinas (
    id VARCHAR(24) NOT NULL,
    metodo VARCHAR(30) NOT NULL,
    activo BOOLEAN NOT NULL DEFAULT TRUE,
    porcentaje_cocina DECIMAL(5,2) NOT NULL DEFAULT 0,
    porcentaje_servicio DECIMAL(5,2) NOT NULL DEFAULT 100,
    usuario_id VARCHAR(24) NOT NULL,
    creado_en TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    actualizado_en TIMESTAMP NULL,
    CONSTRAINT pk_configuracion_propinas PRIMARY KEY (id),
    CONSTRAINT chk_configuracion_propinas_metodo CHECK (metodo IN ('IGUAL', 'POR_HORAS', 'POR_VENTAS')),
    CONSTRAINT fk_configuracion_propinas_usuario_id FOREIGN KEY (usuario_id) REFERENCES usuarios(id)
);

-- Fin de la migración 009
