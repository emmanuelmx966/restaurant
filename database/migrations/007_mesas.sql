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

-- Migración 007: Mesas y reservaciones (5 tablas).
-- Tablas: zonas_mesa, mesas, reservas, reserva_mesa, comensales. Portadas de los
-- models ZonaMesa, Mesa, Reserva, ReservaMesa y Comensal del esquema anterior.
-- reserva_mesa es la tabla de unión reserva-mesa con clave primaria compuesta.
-- Al final se agrega la FK diferida de ventas.mesa_id (la columna se declaró en
-- 005_ventas.sql sin FK porque mesas aún no existía).

CREATE TABLE zonas_mesa (
    id VARCHAR(24) NOT NULL,
    nombre VARCHAR(255) NOT NULL,
    descripcion TEXT NULL,
    activo BOOLEAN NOT NULL DEFAULT TRUE,
    orden INT NOT NULL DEFAULT 0,
    creado_en TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT pk_zonas_mesa PRIMARY KEY (id),
    CONSTRAINT uq_zonas_mesa_nombre UNIQUE (nombre)
);

CREATE TABLE mesas (
    id VARCHAR(24) NOT NULL,
    zona_id VARCHAR(24) NOT NULL,
    etiqueta VARCHAR(255) NOT NULL,
    capacidad INT NOT NULL,
    estado VARCHAR(30) NOT NULL DEFAULT 'DISPONIBLE',
    activo BOOLEAN NOT NULL DEFAULT TRUE,
    notas TEXT NULL,
    creado_en TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    actualizado_en TIMESTAMP NULL,
    CONSTRAINT pk_mesas PRIMARY KEY (id),
    CONSTRAINT uq_mesas_etiqueta UNIQUE (etiqueta),
    CONSTRAINT chk_mesas_estado CHECK (estado IN ('DISPONIBLE', 'OCUPADA', 'RESERVADA', 'FUERA_SERVICIO')),
    CONSTRAINT fk_mesas_zona_id FOREIGN KEY (zona_id) REFERENCES zonas_mesa(id)
);

CREATE TABLE reservas (
    id VARCHAR(24) NOT NULL,
    numero_reserva INT NOT NULL,
    mesa_id VARCHAR(24) NULL,
    nombre_cliente VARCHAR(255) NOT NULL,
    telefono_cliente VARCHAR(255) NULL,
    comensales INT NOT NULL,
    fecha_hora TIMESTAMP NOT NULL,
    estado VARCHAR(30) NOT NULL DEFAULT 'CONFIRMADA',
    notas TEXT NULL,
    usuario_id VARCHAR(24) NOT NULL,
    creado_en TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    actualizado_en TIMESTAMP NULL,
    CONSTRAINT pk_reservas PRIMARY KEY (id),
    CONSTRAINT uq_reservas_numero_reserva UNIQUE (numero_reserva),
    CONSTRAINT chk_reservas_estado CHECK (estado IN ('CONFIRMADA', 'CANCELADA', 'COMPLETADA', 'NO_PRESENTADO')),
    CONSTRAINT fk_reservas_mesa_id FOREIGN KEY (mesa_id) REFERENCES mesas(id),
    CONSTRAINT fk_reservas_usuario_id FOREIGN KEY (usuario_id) REFERENCES usuarios(id)
);

CREATE TABLE reserva_mesa (
    reserva_id VARCHAR(24) NOT NULL,
    mesa_id VARCHAR(24) NOT NULL,
    fecha TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT pk_reserva_mesa PRIMARY KEY (reserva_id, mesa_id),
    CONSTRAINT fk_reserva_mesa_reserva_id FOREIGN KEY (reserva_id) REFERENCES reservas(id) ON DELETE CASCADE,
    CONSTRAINT fk_reserva_mesa_mesa_id FOREIGN KEY (mesa_id) REFERENCES mesas(id) ON DELETE CASCADE
);

CREATE TABLE comensales (
    id VARCHAR(24) NOT NULL,
    mesa_id VARCHAR(24) NOT NULL,
    cantidad INT NOT NULL DEFAULT 1,
    registrado_en TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT pk_comensales PRIMARY KEY (id),
    CONSTRAINT fk_comensales_mesa_id FOREIGN KEY (mesa_id) REFERENCES mesas(id) ON DELETE CASCADE
);

ALTER TABLE ventas
    ADD CONSTRAINT fk_ventas_mesa_id FOREIGN KEY (mesa_id) REFERENCES mesas(id);

-- Fin de la migración 007
