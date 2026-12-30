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

-- Migración 010: Proveedores y compras (5 tablas).
-- Tablas: proveedores, ordenes_compra, items_orden_compra, recepciones_mercancia,
-- cuentas_por_pagar. Portadas de los models Proveedor, OrdenCompra,
-- ItemOrdenCompra, RecepcionMercancia y CuentaPorPagar del esquema anterior.
-- Ajuste documentado: recepciones_mercancia.items era un campo binario del
-- esquema anterior y aquí es TEXT (detalle de la recepción en texto); y
-- cuentas_por_pagar.gasto_operativo_id NO lleva FK porque el esquema anterior
-- tampoco definía esa relación (solo la referencia lógica al gasto de caja).

CREATE TABLE proveedores (
    id VARCHAR(24) NOT NULL,
    razon_social VARCHAR(255) NOT NULL,
    contacto VARCHAR(255) NULL,
    email VARCHAR(255) NULL,
    telefono VARCHAR(255) NULL,
    direccion TEXT NULL,
    activo BOOLEAN NOT NULL DEFAULT TRUE,
    creado_en TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    actualizado_en TIMESTAMP NULL,
    CONSTRAINT pk_proveedores PRIMARY KEY (id),
    CONSTRAINT uq_proveedores_razon_social UNIQUE (razon_social)
);

CREATE TABLE ordenes_compra (
    id VARCHAR(24) NOT NULL,
    numero_orden INT NOT NULL,
    proveedor_id VARCHAR(24) NOT NULL,
    estado VARCHAR(30) NOT NULL DEFAULT 'EMITIDA',
    fecha_emision TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    fecha_recepcion TIMESTAMP NULL,
    notas TEXT NULL,
    usuario_id VARCHAR(24) NOT NULL,
    creado_en TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    actualizado_en TIMESTAMP NULL,
    CONSTRAINT pk_ordenes_compra PRIMARY KEY (id),
    CONSTRAINT uq_ordenes_compra_numero_orden UNIQUE (numero_orden),
    CONSTRAINT chk_ordenes_compra_estado CHECK (estado IN ('EMITIDA', 'PARCIALMENTE_RECIBIDA', 'RECIBIDA', 'CANCELADA')),
    CONSTRAINT fk_ordenes_compra_proveedor_id FOREIGN KEY (proveedor_id) REFERENCES proveedores(id),
    CONSTRAINT fk_ordenes_compra_usuario_id FOREIGN KEY (usuario_id) REFERENCES usuarios(id)
);

CREATE TABLE items_orden_compra (
    id VARCHAR(24) NOT NULL,
    orden_id VARCHAR(24) NOT NULL,
    producto_id VARCHAR(24) NOT NULL,
    cantidad_ordenada INT NOT NULL,
    cantidad_recibida INT NOT NULL DEFAULT 0,
    precio_unitario DECIMAL(10,2) NOT NULL,
    subtotal DECIMAL(10,2) NOT NULL,
    CONSTRAINT pk_items_orden_compra PRIMARY KEY (id),
    CONSTRAINT fk_items_orden_compra_orden_id FOREIGN KEY (orden_id) REFERENCES ordenes_compra(id) ON DELETE CASCADE,
    CONSTRAINT fk_items_orden_compra_producto_id FOREIGN KEY (producto_id) REFERENCES productos(id)
);

CREATE TABLE recepciones_mercancia (
    id VARCHAR(24) NOT NULL,
    orden_id VARCHAR(24) NOT NULL,
    usuario_id VARCHAR(24) NOT NULL,
    fecha TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    notas TEXT NULL,
    items TEXT NULL,
    CONSTRAINT pk_recepciones_mercancia PRIMARY KEY (id),
    CONSTRAINT fk_recepciones_mercancia_orden_id FOREIGN KEY (orden_id) REFERENCES ordenes_compra(id),
    CONSTRAINT fk_recepciones_mercancia_usuario_id FOREIGN KEY (usuario_id) REFERENCES usuarios(id)
);

CREATE TABLE cuentas_por_pagar (
    id VARCHAR(24) NOT NULL,
    proveedor_id VARCHAR(24) NOT NULL,
    orden_compra_id VARCHAR(24) NULL,
    monto DECIMAL(10,2) NOT NULL,
    monto_pagado DECIMAL(10,2) NOT NULL DEFAULT 0,
    estado VARCHAR(30) NOT NULL DEFAULT 'PENDIENTE',
    fecha_emision TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    fecha_vencimiento TIMESTAMP NOT NULL,
    fecha_pago TIMESTAMP NULL,
    gasto_operativo_id VARCHAR(24) NULL,
    notas TEXT NULL,
    creado_en TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    actualizado_en TIMESTAMP NULL,
    CONSTRAINT pk_cuentas_por_pagar PRIMARY KEY (id),
    CONSTRAINT chk_cuentas_por_pagar_estado CHECK (estado IN ('PENDIENTE', 'PARCIALMENTE_PAGADA', 'PAGADA', 'VENCIDA')),
    CONSTRAINT fk_cuentas_por_pagar_proveedor_id FOREIGN KEY (proveedor_id) REFERENCES proveedores(id),
    CONSTRAINT fk_cuentas_por_pagar_orden_compra_id FOREIGN KEY (orden_compra_id) REFERENCES ordenes_compra(id)
);

-- Fin de la migración 010
