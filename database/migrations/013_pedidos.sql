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

-- Migración 013: Pedidos multicanal (3 tablas).
-- Tablas: pedidos, items_pedido, integraciones_delivery. Portadas de los models
-- Pedido, ItemPedido e IntegracionDelivery del esquema anterior. Las comandas y
-- estaciones de trabajo del esquema anterior NO se portan: se consolidan en
-- pedidos (el KDS consume pedidos por estado), según la orden del proyecto.
-- pedidos.venta_id es UNIQUE: la venta POS se registra una sola vez y queda
-- vinculada al pedido de canal POS.

CREATE TABLE pedidos (
    id VARCHAR(24) NOT NULL,
    numero_pedido INT NOT NULL,
    canal VARCHAR(30) NOT NULL DEFAULT 'POS',
    modalidad VARCHAR(30) NOT NULL,
    estado VARCHAR(30) NOT NULL DEFAULT 'PENDIENTE',
    cliente_id VARCHAR(24) NULL,
    nombre_cliente VARCHAR(255) NOT NULL,
    telefono_cliente VARCHAR(255) NOT NULL,
    direccion_entrega TEXT NULL,
    consentimiento_contacto BOOLEAN NOT NULL DEFAULT FALSE,
    hora_programada TIMESTAMP NULL,
    hora_entrega TIMESTAMP NULL,
    instrucciones_especiales TEXT NULL,
    notas TEXT NULL,
    venta_id VARCHAR(24) NULL,
    usuario_id VARCHAR(24) NOT NULL,
    creado_en TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    actualizado_en TIMESTAMP NULL,
    CONSTRAINT pk_pedidos PRIMARY KEY (id),
    CONSTRAINT uq_pedidos_numero_pedido UNIQUE (numero_pedido),
    CONSTRAINT uq_pedidos_venta_id UNIQUE (venta_id),
    CONSTRAINT chk_pedidos_canal CHECK (canal IN ('POS', 'WHATSAPP', 'TELEFONO', 'OTRO')),
    CONSTRAINT chk_pedidos_modalidad CHECK (modalidad IN ('LOCAL', 'RECOGER', 'DOMICILIO')),
    CONSTRAINT chk_pedidos_estado CHECK (estado IN ('PENDIENTE', 'EN_PREPARACION', 'LISTO_PARA_RECOGER', 'EN_CAMINO', 'ENTREGADO', 'CANCELADO')),
    CONSTRAINT fk_pedidos_cliente_id FOREIGN KEY (cliente_id) REFERENCES clientes(id),
    CONSTRAINT fk_pedidos_venta_id FOREIGN KEY (venta_id) REFERENCES ventas(id),
    CONSTRAINT fk_pedidos_usuario_id FOREIGN KEY (usuario_id) REFERENCES usuarios(id)
);

CREATE TABLE items_pedido (
    id VARCHAR(24) NOT NULL,
    pedido_id VARCHAR(24) NOT NULL,
    producto_id VARCHAR(24) NOT NULL,
    cantidad INT NOT NULL,
    precio_unitario DECIMAL(10,2) NOT NULL,
    subtotal DECIMAL(10,2) NOT NULL,
    notas TEXT NULL,
    CONSTRAINT pk_items_pedido PRIMARY KEY (id),
    CONSTRAINT fk_items_pedido_pedido_id FOREIGN KEY (pedido_id) REFERENCES pedidos(id) ON DELETE CASCADE,
    CONSTRAINT fk_items_pedido_producto_id FOREIGN KEY (producto_id) REFERENCES productos(id)
);

CREATE TABLE integraciones_delivery (
    id VARCHAR(24) NOT NULL,
    plataforma VARCHAR(255) NOT NULL,
    activo BOOLEAN NOT NULL DEFAULT FALSE,
    api_key_ref VARCHAR(255) NULL,
    webhook_url VARCHAR(255) NULL,
    config TEXT NULL,
    actualizado_en TIMESTAMP NULL,
    creado_en TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT pk_integraciones_delivery PRIMARY KEY (id),
    CONSTRAINT uq_integraciones_delivery_plataforma UNIQUE (plataforma)
);

-- Fin de la migración 013
