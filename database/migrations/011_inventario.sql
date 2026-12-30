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

-- Migración 011: Inventario (5 tablas).
-- Tablas: almacenes, movimientos_inventario, mermas, transferencias_inventario,
-- ajustes_inventario. Portadas de los models Merma, TransferenciaInventario,
-- AjusteInventario y MovimientoInventario del esquema anterior, más la tabla
-- nueva almacenes. Cambios documentados:
--   * almacenes es nueva (multialmacén).
--   * movimientos_inventario agrega almacen_id y almacen_destino_id (FK a
--     almacenes) y sustituye la columna referencia por el par
--     referencia_tipo / referencia_id (auditoría por origen del movimiento).

CREATE TABLE almacenes (
    id VARCHAR(24) NOT NULL,
    codigo VARCHAR(20) NOT NULL,
    nombre VARCHAR(100) NOT NULL,
    descripcion TEXT NULL,
    activo BOOLEAN NOT NULL DEFAULT TRUE,
    creado_en TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT pk_almacenes PRIMARY KEY (id),
    CONSTRAINT uq_almacenes_codigo UNIQUE (codigo)
);

CREATE TABLE movimientos_inventario (
    id VARCHAR(24) NOT NULL,
    tipo VARCHAR(30) NOT NULL,
    producto_id VARCHAR(24) NOT NULL,
    almacen_id VARCHAR(24) NULL,
    almacen_destino_id VARCHAR(24) NULL,
    cantidad DECIMAL(10,3) NOT NULL,
    stock_antes INT NOT NULL,
    stock_despues INT NOT NULL,
    referencia_tipo VARCHAR(40) NULL,
    referencia_id VARCHAR(24) NULL,
    usuario_id VARCHAR(24) NOT NULL,
    fecha TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    creado_en TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT pk_movimientos_inventario PRIMARY KEY (id),
    CONSTRAINT chk_movimientos_inventario_tipo CHECK (tipo IN ('ENTRADA', 'SALIDA', 'AJUSTE', 'TRANSFERENCIA')),
    CONSTRAINT fk_movimientos_inventario_producto_id FOREIGN KEY (producto_id) REFERENCES productos(id),
    CONSTRAINT fk_movimientos_inventario_almacen_id FOREIGN KEY (almacen_id) REFERENCES almacenes(id),
    CONSTRAINT fk_movimientos_inventario_almacen_destino_id FOREIGN KEY (almacen_destino_id) REFERENCES almacenes(id),
    CONSTRAINT fk_movimientos_inventario_usuario_id FOREIGN KEY (usuario_id) REFERENCES usuarios(id)
);

CREATE INDEX idx_movimientos_inventario_producto_id ON movimientos_inventario (producto_id);

CREATE INDEX idx_movimientos_inventario_referencia ON movimientos_inventario (referencia_tipo, referencia_id);

CREATE TABLE mermas (
    id VARCHAR(24) NOT NULL,
    producto_id VARCHAR(24) NOT NULL,
    cantidad DECIMAL(10,3) NOT NULL,
    motivo VARCHAR(255) NOT NULL,
    justificacion TEXT NULL,
    costo_estimado DECIMAL(10,2) NOT NULL DEFAULT 0,
    usuario_id VARCHAR(24) NOT NULL,
    fecha TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT pk_mermas PRIMARY KEY (id),
    CONSTRAINT fk_mermas_producto_id FOREIGN KEY (producto_id) REFERENCES productos(id),
    CONSTRAINT fk_mermas_usuario_id FOREIGN KEY (usuario_id) REFERENCES usuarios(id)
);

CREATE TABLE transferencias_inventario (
    id VARCHAR(24) NOT NULL,
    producto_id VARCHAR(24) NOT NULL,
    origen VARCHAR(255) NOT NULL,
    destino VARCHAR(255) NOT NULL,
    cantidad DECIMAL(10,3) NOT NULL,
    usuario_id VARCHAR(24) NOT NULL,
    estado VARCHAR(30) NOT NULL DEFAULT 'COMPLETADA',
    fecha TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    notas TEXT NULL,
    CONSTRAINT pk_transferencias_inventario PRIMARY KEY (id),
    CONSTRAINT fk_transferencias_inventario_producto_id FOREIGN KEY (producto_id) REFERENCES productos(id),
    CONSTRAINT fk_transferencias_inventario_usuario_id FOREIGN KEY (usuario_id) REFERENCES usuarios(id)
);

CREATE TABLE ajustes_inventario (
    id VARCHAR(24) NOT NULL,
    producto_id VARCHAR(24) NOT NULL,
    cantidad_sistema DECIMAL(10,3) NOT NULL,
    cantidad_fisica DECIMAL(10,3) NOT NULL,
    diferencia DECIMAL(10,3) NOT NULL,
    motivo VARCHAR(255) NOT NULL,
    usuario_id VARCHAR(24) NOT NULL,
    fecha TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT pk_ajustes_inventario PRIMARY KEY (id),
    CONSTRAINT fk_ajustes_inventario_producto_id FOREIGN KEY (producto_id) REFERENCES productos(id),
    CONSTRAINT fk_ajustes_inventario_usuario_id FOREIGN KEY (usuario_id) REFERENCES usuarios(id)
);

-- Fin de la migración 011
