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

-- Migración 012: Promociones (2 tablas).
-- Tablas: promociones, reglas_promocion. Portadas de los models Promocion y
-- ReglaPromocion del esquema anterior. El tipo de regla se restringe con CHECK a
-- los cuatro valores documentados en el esquema (PRODUCTO, CATEGORIA,
-- DIA_SEMANA, HORARIO). Al final se agrega la FK diferida de
-- descuentos_aplicados.promocion_id (la columna se declaró en 005_ventas.sql
-- sin FK porque promociones aún no existía).

CREATE TABLE promociones (
    id VARCHAR(24) NOT NULL,
    nombre VARCHAR(255) NOT NULL,
    descripcion TEXT NULL,
    tipo VARCHAR(30) NOT NULL,
    valor DECIMAL(10,2) NOT NULL,
    fecha_inicio TIMESTAMP NOT NULL,
    fecha_fin TIMESTAMP NOT NULL,
    estado VARCHAR(30) NOT NULL DEFAULT 'ACTIVA',
    activo BOOLEAN NOT NULL DEFAULT TRUE,
    creado_en TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    actualizado_en TIMESTAMP NULL,
    CONSTRAINT pk_promociones PRIMARY KEY (id),
    CONSTRAINT uq_promociones_nombre UNIQUE (nombre),
    CONSTRAINT chk_promociones_tipo CHECK (tipo IN ('PORCENTAJE', 'MONTO_FIJO', 'NXD')),
    CONSTRAINT chk_promociones_estado CHECK (estado IN ('ACTIVA', 'INACTIVA', 'VENCIDA'))
);

CREATE TABLE reglas_promocion (
    id VARCHAR(24) NOT NULL,
    promocion_id VARCHAR(24) NOT NULL,
    tipo VARCHAR(30) NOT NULL,
    valor_id VARCHAR(255) NULL,
    valor VARCHAR(255) NOT NULL,
    activo BOOLEAN NOT NULL DEFAULT TRUE,
    CONSTRAINT pk_reglas_promocion PRIMARY KEY (id),
    CONSTRAINT chk_reglas_promocion_tipo CHECK (tipo IN ('PRODUCTO', 'CATEGORIA', 'DIA_SEMANA', 'HORARIO')),
    CONSTRAINT fk_reglas_promocion_promocion_id FOREIGN KEY (promocion_id) REFERENCES promociones(id) ON DELETE CASCADE
);

ALTER TABLE descuentos_aplicados
    ADD CONSTRAINT fk_descuentos_aplicados_promocion_id FOREIGN KEY (promocion_id) REFERENCES promociones(id);

-- Fin de la migración 012
