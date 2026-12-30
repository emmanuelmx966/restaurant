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

-- Migración 003: Catálogo (7 tablas).
-- Tablas: categorias, productos, variantes, grupos_modificador, modificadores,
-- recetas, ingredientes_receta. Portadas de los models Categoria, Producto,
-- Variante, GrupoModificador, Modificador, Receta e IngredienteReceta del esquema
-- anterior. Decisiones documentadas:
--   * categorias.nombre es UNIQUE (como en el esquema anterior).
--   * productos.nombre NO es UNIQUE aquí: la unicidad la valida el servicio de
--     catálogo; en la base de datos solo se indexa para búsquedas.

CREATE TABLE categorias (
    id VARCHAR(24) NOT NULL,
    nombre VARCHAR(255) NOT NULL,
    activo BOOLEAN NOT NULL DEFAULT TRUE,
    CONSTRAINT pk_categorias PRIMARY KEY (id),
    CONSTRAINT uq_categorias_nombre UNIQUE (nombre)
);

CREATE TABLE productos (
    id VARCHAR(24) NOT NULL,
    categoria_id VARCHAR(24) NOT NULL,
    nombre VARCHAR(255) NOT NULL,
    descripcion TEXT NULL,
    precio_base_mxn DECIMAL(10,2) NOT NULL,
    costo DECIMAL(10,2) NOT NULL,
    stock_general INT NOT NULL DEFAULT 0,
    stock_minimo INT NOT NULL DEFAULT 5,
    tiempo_preparacion_seg INT NOT NULL DEFAULT 300,
    tiene_variantes BOOLEAN NOT NULL DEFAULT FALSE,
    activo BOOLEAN NOT NULL DEFAULT TRUE,
    CONSTRAINT pk_productos PRIMARY KEY (id),
    CONSTRAINT fk_productos_categoria_id FOREIGN KEY (categoria_id) REFERENCES categorias(id)
);

CREATE INDEX idx_productos_nombre ON productos (nombre);

CREATE TABLE variantes (
    id VARCHAR(24) NOT NULL,
    producto_id VARCHAR(24) NOT NULL,
    nombre VARCHAR(255) NOT NULL,
    ajuste_precio DECIMAL(10,2) NOT NULL,
    stock_especifico INT NOT NULL DEFAULT 0,
    CONSTRAINT pk_variantes PRIMARY KEY (id),
    CONSTRAINT fk_variantes_producto_id FOREIGN KEY (producto_id) REFERENCES productos(id) ON DELETE CASCADE
);

CREATE TABLE grupos_modificador (
    id VARCHAR(24) NOT NULL,
    producto_id VARCHAR(24) NOT NULL,
    nombre VARCHAR(255) NOT NULL,
    es_obligatorio BOOLEAN NOT NULL,
    max_seleccion INT NOT NULL,
    CONSTRAINT pk_grupos_modificador PRIMARY KEY (id),
    CONSTRAINT fk_grupos_modificador_producto_id FOREIGN KEY (producto_id) REFERENCES productos(id) ON DELETE CASCADE
);

CREATE TABLE modificadores (
    id VARCHAR(24) NOT NULL,
    grupo_id VARCHAR(24) NOT NULL,
    nombre VARCHAR(255) NOT NULL,
    precio_adicional DECIMAL(10,2) NOT NULL,
    CONSTRAINT pk_modificadores PRIMARY KEY (id),
    CONSTRAINT fk_modificadores_grupo_id FOREIGN KEY (grupo_id) REFERENCES grupos_modificador(id) ON DELETE CASCADE
);

CREATE TABLE recetas (
    id VARCHAR(24) NOT NULL,
    producto_id VARCHAR(24) NOT NULL,
    nombre VARCHAR(255) NOT NULL,
    rendimiento_porciones INT NOT NULL DEFAULT 1,
    costo_porcion DECIMAL(10,2) NOT NULL DEFAULT 0,
    activo BOOLEAN NOT NULL DEFAULT TRUE,
    creado_en TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    actualizado_en TIMESTAMP NULL,
    CONSTRAINT pk_recetas PRIMARY KEY (id),
    CONSTRAINT uq_recetas_producto_id UNIQUE (producto_id),
    CONSTRAINT fk_recetas_producto_id FOREIGN KEY (producto_id) REFERENCES productos(id)
);

CREATE TABLE ingredientes_receta (
    id VARCHAR(24) NOT NULL,
    receta_id VARCHAR(24) NOT NULL,
    producto_id VARCHAR(24) NOT NULL,
    cantidad_porcion DECIMAL(10,3) NOT NULL,
    es_opcional BOOLEAN NOT NULL DEFAULT FALSE,
    CONSTRAINT pk_ingredientes_receta PRIMARY KEY (id),
    CONSTRAINT fk_ingredientes_receta_receta_id FOREIGN KEY (receta_id) REFERENCES recetas(id) ON DELETE CASCADE,
    CONSTRAINT fk_ingredientes_receta_producto_id FOREIGN KEY (producto_id) REFERENCES productos(id)
);

-- Fin de la migración 003
