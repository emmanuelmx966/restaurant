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

-- Migración 004: Caja (2 tablas).
-- Tablas: cierres_caja, gastos_operativos. Portadas de los models CierreCaja y
-- GastoOperativo del esquema anterior. La sesión de caja se abre con una fila por
-- turno (fecha_cierre NULL mientras está abierta); los montos de cierre se
-- calculan con BCMath en la aplicación y se escriben al cerrar.

CREATE TABLE cierres_caja (
    id VARCHAR(24) NOT NULL,
    usuario_id VARCHAR(24) NOT NULL,
    apertura_mxn DECIMAL(10,2) NOT NULL,
    apertura_usd DECIMAL(10,2) NOT NULL,
    tipo_cambio_dia DECIMAL(10,4) NOT NULL,
    total_ventas_efectivo_mxn DECIMAL(10,2) NOT NULL DEFAULT 0,
    total_ventas_efectivo_usd DECIMAL(10,2) NOT NULL DEFAULT 0,
    total_gastos_mxn DECIMAL(10,2) NOT NULL DEFAULT 0,
    efectivo_esperado_mxn DECIMAL(10,2) NOT NULL,
    efectivo_esperado_usd DECIMAL(10,2) NOT NULL,
    efectivo_real_mxn DECIMAL(10,2) NOT NULL,
    efectivo_real_usd DECIMAL(10,2) NOT NULL,
    diferencia_mxn DECIMAL(10,2) NOT NULL,
    diferencia_usd DECIMAL(10,2) NOT NULL,
    notas_cierre TEXT NULL,
    fecha_apertura TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    fecha_cierre TIMESTAMP NULL,
    CONSTRAINT pk_cierres_caja PRIMARY KEY (id),
    CONSTRAINT fk_cierres_caja_usuario_id FOREIGN KEY (usuario_id) REFERENCES usuarios(id)
);

CREATE TABLE gastos_operativos (
    id VARCHAR(24) NOT NULL,
    cierre_caja_id VARCHAR(24) NOT NULL,
    usuario_id VARCHAR(24) NOT NULL,
    descripcion TEXT NOT NULL,
    monto DECIMAL(10,2) NOT NULL,
    moneda VARCHAR(30) NOT NULL,
    fecha_hora TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT pk_gastos_operativos PRIMARY KEY (id),
    CONSTRAINT chk_gastos_operativos_moneda CHECK (moneda IN ('MXN', 'USD')),
    CONSTRAINT fk_gastos_operativos_cierre_caja_id FOREIGN KEY (cierre_caja_id) REFERENCES cierres_caja(id),
    CONSTRAINT fk_gastos_operativos_usuario_id FOREIGN KEY (usuario_id) REFERENCES usuarios(id)
);

-- Fin de la migración 004
