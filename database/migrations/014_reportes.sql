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

-- Migración 014: Reportes (1 tabla).
-- Tabla: reportes. Portada del model Reporte del esquema anterior. Los models
-- Dashboard y Metrica del esquema anterior NO se portan: los KPIs se calculan
-- en vivo (decisión documentada del proyecto). contenido guarda los bytes del
-- archivo generado en base64 y hash_integridad su huella SHA-256 verificada
-- antes de servir la descarga.

CREATE TABLE reportes (
    id VARCHAR(24) NOT NULL,
    tipo VARCHAR(40) NOT NULL,
    formato VARCHAR(30) NOT NULL,
    parametros TEXT NOT NULL,
    estado VARCHAR(30) NOT NULL DEFAULT 'EN_COLA',
    hash_integridad VARCHAR(64) NULL,
    contenido TEXT NULL,
    error TEXT NULL,
    usuario_id VARCHAR(24) NOT NULL,
    fecha_generado TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT pk_reportes PRIMARY KEY (id),
    CONSTRAINT chk_reportes_formato CHECK (formato IN ('PDF', 'CSV', 'XLSX')),
    CONSTRAINT chk_reportes_estado CHECK (estado IN ('EN_COLA', 'GENERANDO', 'COMPLETADO', 'FALLIDO')),
    CONSTRAINT fk_reportes_usuario_id FOREIGN KEY (usuario_id) REFERENCES usuarios(id)
);

-- Fin de la migración 014
