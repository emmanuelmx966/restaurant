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

-- Migración 008: Clientes y lealtad (5 tablas).
-- Tablas: clientes, historial_clientes, programas_lealtad, recompensas,
-- recompensas_redimidas. Portadas de los models Cliente, HistorialCliente,
-- ProgramaLealtad, Recompensa y RecompensaRedimida del esquema anterior.
-- Al final se agrega la FK diferida de ventas.cliente_id (la columna se declaró
-- en 005_ventas.sql sin FK porque clientes aún no existía).

CREATE TABLE clientes (
    id VARCHAR(24) NOT NULL,
    nombre VARCHAR(255) NOT NULL,
    telefono VARCHAR(255) NULL,
    email VARCHAR(255) NULL,
    direccion TEXT NULL,
    fecha_nacimiento TIMESTAMP NULL,
    consentimiento_datos VARCHAR(30) NOT NULL DEFAULT 'PENDIENTE',
    consentimiento_fecha TIMESTAMP NULL,
    consentimiento_canal VARCHAR(255) NULL,
    notas TEXT NULL,
    activo BOOLEAN NOT NULL DEFAULT TRUE,
    puntos INT NOT NULL DEFAULT 0,
    nivel VARCHAR(30) NOT NULL DEFAULT 'BRONCE',
    creado_en TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    actualizado_en TIMESTAMP NULL,
    CONSTRAINT pk_clientes PRIMARY KEY (id),
    CONSTRAINT uq_clientes_email UNIQUE (email),
    CONSTRAINT chk_clientes_consentimiento_datos CHECK (consentimiento_datos IN ('PENDIENTE', 'ACEPTADO', 'RECHAZADO'))
);

CREATE TABLE historial_clientes (
    id VARCHAR(24) NOT NULL,
    cliente_id VARCHAR(24) NOT NULL,
    tipo_evento VARCHAR(255) NOT NULL,
    descripcion TEXT NOT NULL,
    puntos_ganados INT NOT NULL DEFAULT 0,
    puntos_gastados INT NOT NULL DEFAULT 0,
    fecha_evento TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT pk_historial_clientes PRIMARY KEY (id),
    CONSTRAINT fk_historial_clientes_cliente_id FOREIGN KEY (cliente_id) REFERENCES clientes(id) ON DELETE CASCADE
);

CREATE TABLE programas_lealtad (
    id VARCHAR(24) NOT NULL,
    nombre VARCHAR(255) NOT NULL,
    descripcion TEXT NULL,
    puntos_por_moneda DECIMAL(10,4) NOT NULL DEFAULT 1,
    activo BOOLEAN NOT NULL DEFAULT TRUE,
    nivel_bronce INT NOT NULL DEFAULT 0,
    nivel_plata INT NOT NULL DEFAULT 500,
    nivel_oro INT NOT NULL DEFAULT 2000,
    creado_en TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    actualizado_en TIMESTAMP NULL,
    CONSTRAINT pk_programas_lealtad PRIMARY KEY (id),
    CONSTRAINT uq_programas_lealtad_nombre UNIQUE (nombre)
);

CREATE TABLE recompensas (
    id VARCHAR(24) NOT NULL,
    programa_id VARCHAR(24) NOT NULL,
    nombre VARCHAR(255) NOT NULL,
    descripcion TEXT NULL,
    puntos_requeridos INT NOT NULL,
    activo BOOLEAN NOT NULL DEFAULT TRUE,
    creado_en TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT pk_recompensas PRIMARY KEY (id),
    CONSTRAINT fk_recompensas_programa_id FOREIGN KEY (programa_id) REFERENCES programas_lealtad(id)
);

CREATE TABLE recompensas_redimidas (
    id VARCHAR(24) NOT NULL,
    cliente_id VARCHAR(24) NOT NULL,
    recompensa_id VARCHAR(24) NOT NULL,
    puntos_gastados INT NOT NULL,
    venta_id VARCHAR(24) NULL,
    usuario_id VARCHAR(24) NOT NULL,
    fecha TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT pk_recompensas_redimidas PRIMARY KEY (id),
    CONSTRAINT fk_recompensas_redimidas_cliente_id FOREIGN KEY (cliente_id) REFERENCES clientes(id),
    CONSTRAINT fk_recompensas_redimidas_recompensa_id FOREIGN KEY (recompensa_id) REFERENCES recompensas(id),
    CONSTRAINT fk_recompensas_redimidas_venta_id FOREIGN KEY (venta_id) REFERENCES ventas(id),
    CONSTRAINT fk_recompensas_redimidas_usuario_id FOREIGN KEY (usuario_id) REFERENCES usuarios(id)
);

ALTER TABLE ventas
    ADD CONSTRAINT fk_ventas_cliente_id FOREIGN KEY (cliente_id) REFERENCES clientes(id);

-- Fin de la migración 008
