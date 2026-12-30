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

-- Migración 006: Auditoría (1 tabla).
-- Tabla: registro_auditoria. Portada del model RegistroAuditoria del esquema
-- anterior con ajustes de la orden: estados y metadatos por defecto en texto
-- plano vacío ('{}'), tolerancia de nulos para ip_address y user_agent, y la
-- marca de tiempo con valor por defecto. Los valores por defecto de columnas
-- TEXT se escriben entre paréntesis (DEFAULT ('{}')) porque MySQL 8 solo acepta
-- valores por defecto de expresión en columnas TEXT; PostgreSQL y SQLite
-- aceptan la misma sintaxis.

CREATE TABLE registro_auditoria (
    id VARCHAR(24) NOT NULL,
    usuario_id VARCHAR(24) NOT NULL,
    accion VARCHAR(100) NOT NULL,
    tipo_entidad VARCHAR(100) NOT NULL,
    entidad_id VARCHAR(64) NOT NULL,
    estado_anterior TEXT NOT NULL DEFAULT ('{}'),
    estado_nuevo TEXT NOT NULL DEFAULT ('{}'),
    metadatos TEXT NOT NULL DEFAULT ('{}'),
    ip_address VARCHAR(45) NULL,
    user_agent VARCHAR(255) NULL,
    fecha_hora TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT pk_registro_auditoria PRIMARY KEY (id)
);

-- La columna usuario_id NO lleva clave foranea a proposito: el registro de
-- auditoria es inmutable y no debe perder filas por integridad referencial
-- cuando el usuario desaparece o la accion es del sistema (usuario_id =
-- 'SISTEMA' en operaciones sin sesion, como intentos de login fallidos).

CREATE INDEX idx_registro_auditoria_entidad ON registro_auditoria (entidad_id, tipo_entidad);

CREATE INDEX idx_registro_auditoria_fecha_hora ON registro_auditoria (fecha_hora);

-- Fin de la migración 006
