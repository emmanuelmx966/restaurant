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

-- Migración 005: Ventas (5 tablas).
-- Tablas: ventas, items_venta, modificadores_aplicados_venta, pagos_venta,
-- descuentos_aplicados. Portadas de los models Venta, ItemVenta,
-- ModificadorAplicadoVenta, PagoVenta y DescuentoAplicado del esquema anterior.
-- Cambios documentados:
--   * ventas agrega el desglose fiscal monto_subtotal, monto_descuento y
--     monto_iva (la orden exige el desglose de impuestos por venta).
--   * Las FK de ventas.mesa_id y ventas.cliente_id se agregan con ALTER TABLE al
--     final de 007_mesas.sql y 008_clientes.sql, porque esas tablas se crean
--     después de ésta (las FK solo apuntan a tablas ya existentes).
--   * La FK de descuentos_aplicados.promocion_id se agrega en 012_promociones.sql
--     por la misma razón.

CREATE TABLE ventas (
    id VARCHAR(24) NOT NULL,
    numero_venta INT NOT NULL,
    usuario_id VARCHAR(24) NOT NULL,
    cierre_caja_id VARCHAR(24) NULL,
    monto_subtotal DECIMAL(10,2) NOT NULL,
    monto_descuento DECIMAL(10,2) NOT NULL DEFAULT 0,
    monto_iva DECIMAL(10,2) NOT NULL DEFAULT 0,
    monto_total DECIMAL(10,2) NOT NULL,
    moneda VARCHAR(30) NOT NULL,
    tipo_cambio DECIMAL(10,4) NULL,
    estado VARCHAR(30) NOT NULL DEFAULT 'COMPLETADA',
    fecha_hora TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    mesa_id VARCHAR(24) NULL,
    cliente_id VARCHAR(24) NULL,
    CONSTRAINT pk_ventas PRIMARY KEY (id),
    CONSTRAINT uq_ventas_numero_venta UNIQUE (numero_venta),
    CONSTRAINT chk_ventas_moneda CHECK (moneda IN ('MXN', 'USD')),
    CONSTRAINT chk_ventas_estado CHECK (estado IN ('COMPLETADA', 'ANULADA')),
    CONSTRAINT fk_ventas_usuario_id FOREIGN KEY (usuario_id) REFERENCES usuarios(id),
    CONSTRAINT fk_ventas_cierre_caja_id FOREIGN KEY (cierre_caja_id) REFERENCES cierres_caja(id)
);

CREATE INDEX idx_ventas_fecha_hora ON ventas (fecha_hora);

CREATE INDEX idx_ventas_cierre_caja_id ON ventas (cierre_caja_id);

CREATE TABLE items_venta (
    id VARCHAR(24) NOT NULL,
    venta_id VARCHAR(24) NOT NULL,
    producto_id VARCHAR(24) NOT NULL,
    variante_id VARCHAR(24) NULL,
    cantidad INT NOT NULL,
    precio_unitario_congelado DECIMAL(10,2) NOT NULL,
    subtotal DECIMAL(10,2) NOT NULL,
    notas TEXT NULL,
    CONSTRAINT pk_items_venta PRIMARY KEY (id),
    CONSTRAINT fk_items_venta_venta_id FOREIGN KEY (venta_id) REFERENCES ventas(id) ON DELETE CASCADE,
    CONSTRAINT fk_items_venta_producto_id FOREIGN KEY (producto_id) REFERENCES productos(id),
    CONSTRAINT fk_items_venta_variante_id FOREIGN KEY (variante_id) REFERENCES variantes(id)
);

CREATE TABLE modificadores_aplicados_venta (
    id VARCHAR(24) NOT NULL,
    item_venta_id VARCHAR(24) NOT NULL,
    modificador_id_original VARCHAR(24) NOT NULL,
    nombre_modificador_copia VARCHAR(255) NOT NULL,
    precio_cobrado_copia DECIMAL(10,2) NOT NULL,
    CONSTRAINT pk_modificadores_aplicados_venta PRIMARY KEY (id),
    CONSTRAINT fk_modificadores_aplicados_venta_item_venta_id FOREIGN KEY (item_venta_id) REFERENCES items_venta(id) ON DELETE CASCADE,
    CONSTRAINT fk_modificadores_aplicados_venta_modificador_id_original FOREIGN KEY (modificador_id_original) REFERENCES modificadores(id)
);

CREATE TABLE pagos_venta (
    id VARCHAR(24) NOT NULL,
    venta_id VARCHAR(24) NOT NULL,
    metodo VARCHAR(30) NOT NULL,
    moneda VARCHAR(30) NOT NULL DEFAULT 'MXN',
    monto_pagado DECIMAL(10,2) NOT NULL,
    monto_recibido DECIMAL(10,2) NOT NULL,
    cambio DECIMAL(10,2) NOT NULL,
    codigo_autorizacion VARCHAR(255) NULL,
    folio_operacion VARCHAR(255) NULL,
    CONSTRAINT pk_pagos_venta PRIMARY KEY (id),
    CONSTRAINT chk_pagos_venta_metodo CHECK (metodo IN ('EFECTIVO', 'TARJETA', 'TRANSFERENCIA')),
    CONSTRAINT chk_pagos_venta_moneda CHECK (moneda IN ('MXN', 'USD')),
    CONSTRAINT fk_pagos_venta_venta_id FOREIGN KEY (venta_id) REFERENCES ventas(id) ON DELETE CASCADE
);

CREATE TABLE descuentos_aplicados (
    id VARCHAR(24) NOT NULL,
    venta_id VARCHAR(24) NOT NULL,
    promocion_id VARCHAR(24) NULL,
    monto DECIMAL(10,2) NOT NULL,
    porcentaje DECIMAL(5,2) NULL,
    motivo VARCHAR(255) NOT NULL,
    autorizado_por_id VARCHAR(24) NULL,
    tipo VARCHAR(20) NOT NULL DEFAULT 'MANUAL',
    fecha TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT pk_descuentos_aplicados PRIMARY KEY (id),
    CONSTRAINT chk_descuentos_aplicados_tipo CHECK (tipo IN ('MANUAL', 'PROMOCION')),
    CONSTRAINT fk_descuentos_aplicados_venta_id FOREIGN KEY (venta_id) REFERENCES ventas(id),
    CONSTRAINT fk_descuentos_aplicados_autorizado_por_id FOREIGN KEY (autorizado_por_id) REFERENCES usuarios(id)
);

-- Fin de la migración 005
