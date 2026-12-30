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

-- Semilla 001: datos mínimos del sistema (15 filas con ids fijos de 24
-- caracteres hexadecimales; el resto de los ids los genera la aplicación con
-- Cig\Core\new_id()). Contenido:
--   * Politica MFA por rol (5 filas, requerido FALSE: la política se configura
--     después en la UI de configuración).
--   * Almacén principal ALM-001.
--   * Clave configuracion.sistema_instalado_en (vacía: la llena el instalador).
--   * Puesto 'Administrador' y departamento 'Administración' (el instalador
--     vincula ahí al usuario administrador).
--   * Tres zonas de mesa del salón (orden 1, 2, 3).
--   * Programa de lealtad 'Puntos CIG' con dos recompensas de ejemplo.
-- Idempotencia: el instalador omite TODO el archivo si alguno de estos ids ya
-- existe en la base de datos, por eso cada INSERT es de una sola fila y usa
-- ids literales.
-- NO se siembran usuarios (los crea el instalador) ni productos.

INSERT INTO mfa_config (id, rol, requerido) VALUES ('0a1b2c3d4e5f60718293a4b1', 'ADMIN', FALSE);

INSERT INTO mfa_config (id, rol, requerido) VALUES ('0a1b2c3d4e5f60718293a4b2', 'GERENTE', FALSE);

INSERT INTO mfa_config (id, rol, requerido) VALUES ('0a1b2c3d4e5f60718293a4b3', 'CAJERO', FALSE);

INSERT INTO mfa_config (id, rol, requerido) VALUES ('0a1b2c3d4e5f60718293a4b4', 'COCINA', FALSE);

INSERT INTO mfa_config (id, rol, requerido) VALUES ('0a1b2c3d4e5f60718293a4b5', 'INVITADO_AUDITORIA', FALSE);

INSERT INTO almacenes (id, codigo, nombre, descripcion, activo) VALUES ('0a1b2c3d4e5f60718293a4b6', 'ALM-001', 'Almacén Principal', 'Almacén principal del establecimiento', TRUE);

INSERT INTO configuracion (id, clave, valor, descripcion) VALUES ('0a1b2c3d4e5f60718293a4ba', 'sistema_instalado_en', '', 'Fecha y hora en que el instalador completó la instalación del sistema');

INSERT INTO puestos (id, nombre, descripcion, nivel, activo) VALUES ('0a1b2c3d4e5f60718293a4bb', 'Administrador', 'Puesto del usuario administrador del sistema', NULL, TRUE);

INSERT INTO departamentos (id, nombre, descripcion, activo) VALUES ('0a1b2c3d4e5f60718293a4bc', 'Administración', 'Administración general del establecimiento', TRUE);

INSERT INTO zonas_mesa (id, nombre, descripcion, activo, orden) VALUES ('0a1b2c3d4e5f60718293a4bd', 'Salón Interior', 'Mesas del salón interior', TRUE, 1);

INSERT INTO zonas_mesa (id, nombre, descripcion, activo, orden) VALUES ('0a1b2c3d4e5f60718293a4be', 'Terraza', 'Mesas de la terraza', TRUE, 2);

INSERT INTO zonas_mesa (id, nombre, descripcion, activo, orden) VALUES ('0a1b2c3d4e5f60718293a4bf', 'Barra', 'Mesas de la barra', TRUE, 3);

INSERT INTO programas_lealtad (id, nombre, descripcion, puntos_por_moneda, activo, nivel_bronce, nivel_plata, nivel_oro) VALUES ('0a1b2c3d4e5f60718293a4b7', 'Puntos CIG', 'Programa de lealtad por defecto del sistema', 1.0000, TRUE, 0, 500, 2000);

INSERT INTO recompensas (id, programa_id, nombre, descripcion, puntos_requeridos, activo) VALUES ('0a1b2c3d4e5f60718293a4b8', '0a1b2c3d4e5f60718293a4b7', 'Bebida gratis', 'Bebida de cortesía canjeable con puntos de lealtad', 100, TRUE);

INSERT INTO recompensas (id, programa_id, nombre, descripcion, puntos_requeridos, activo) VALUES ('0a1b2c3d4e5f60718293a4b9', '0a1b2c3d4e5f60718293a4b7', 'Postre gratis', 'Postre de cortesía canjeable con puntos de lealtad', 150, TRUE);

-- Fin de la semilla 001
