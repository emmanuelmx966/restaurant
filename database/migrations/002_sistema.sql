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

-- Migración 002: Sistema (2 tablas).
-- Tablas: configuracion, migrations_log. La primera porta las claves de negocio
-- editables desde la UI (portada del model Configuracion del esquema anterior,
-- agregando actualizado_en); la segunda es nueva y la usa el instalador web para
-- registrar qué archivos de migración ya se aplicaron.

CREATE TABLE configuracion (
    id VARCHAR(24) NOT NULL,
    clave VARCHAR(100) NOT NULL,
    valor TEXT NOT NULL,
    descripcion TEXT NULL,
    actualizado_en TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT pk_configuracion PRIMARY KEY (id),
    CONSTRAINT uq_configuracion_clave UNIQUE (clave)
);

CREATE TABLE migrations_log (
    id VARCHAR(24) NOT NULL,
    version VARCHAR(255) NOT NULL,
    aplicada_en TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT pk_migrations_log PRIMARY KEY (id),
    CONSTRAINT uq_migrations_log_version UNIQUE (version)
);

-- Fin de la migración 002
