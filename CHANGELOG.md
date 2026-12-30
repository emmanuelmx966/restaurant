<!--
 * CIG RESTAURANT - Sistema de Gestión Integral
 * Copyright (c) 2026-Emmanuel Caballero De La Rosa. Todos los derechos reservados.
 * Ubicación: Tijuana, Baja California, México.
 * Contacto: caballeroemanuel966@gmail.com | emmanuel@emmanuel-mx.com
 * ADVERTENCIA LEGAL DE PROPIEDAD EXCLUSIVA: El uso de la denominación "CIG" o cualquier
 * mención a esta organización no figura en una cesión directa de derechos. Emmanuel
 * Caballero De La Rosa es el único y absoluto propietario de todos los derechos de autor,
 * propiedad intelectual y activos derivados de este sistema. Cualquier transferencia solo
 * es posible mediante procesos legales aplicables. El uso, copia, modificación o
 * distribución no autorizada está estrictamente prohibida.
 * @version 0.1.0
 * @creation date 2026-12-30
 * @latest edition 2026-12-30
-->

# Changelog

Formato basado en [Keep a Changelog](https://keepachangelog.com/es-DOC/1.1.0/).
Versión del sistema: única fuente de verdad `composer.json` de la raíz.

## [0.1.0-beta] - 2026-12-30

Primera versión del sistema en PHP nativo. Corresponde a las tareas
TASK-20261230-001 a TASK-20261230-011 de `docs/TASK-REGISTRY.md`.

### Added

- **Núcleo (TASK-001)**: andamiaje completo en PHP 8.1+ sin frameworks: motor
  monetario `Cig\Core\Money` (BCMath, escala 2, redondeo HALF_UP, prohibición de
  operadores nativos), Request/Response, Router con rutas dinámicas y pipeline de
  middlewares parametrizado (`roles:X,Y`), Container DI, Config con notación de
  punto + `.env` (Env), ConfigWriter con encabezado legal permanente, motor de
  vistas nativo, helpers (e, csrf, flash, ids) y excepciones HTTP tipificadas
  (401/403/404/405/409/422/429/500).
- **DBAL agnóstico (TASK-002)**: `DatabaseInterface` sobre PDO con drivers
  MySQL, PostgreSQL y SQLite (pruebas), ConnectionFactory, QueryBuilder con
  dialectos (LIMIT/OFFSET, ILIKE por motor, agrupación por zona horaria
  CONVERT_TZ / AT TIME ZONE / offset SQLite, candados asesores GET_LOCK /
  pg_advisory_xact_lock, traducción DECIMAL a VARCHAR solo para SQLite) y
  BaseRepository con folios `MAX+1` bajo candado. 84 pruebas propias.
- **Seguridad (TASK-004)**: PasswordHasher con cadena Argon2id -> argon2i ->
  bcrypt y política 8-72 bytes; Totp RFC 6238 (vector oficial 287082 verificado);
  Cipher AES-256-GCM; MfaService (política por rol en `mfa_config`, secreto
  cifrado en `user_mfa`); SessionManager (regeneración de ID, timeout por
  inactividad, cookies HttpOnly/Secure/SameSite=Strict); Csrf; Validator con
  reglas y mensajes en español; RateLimiter (ventana + bloqueo); AuditLogger con
  saneado recursivo de claves sensibles; middlewares Auth/Roles/Csrf/ReadOnly/
  Audit; AuthService con login completo (rate limit, mensajes genéricos,
  bloqueado/inactivo, MFA) y perfil (tema, MFA con QR).
- **Migraciones e instalador (TASK-005/011)**: 14 migraciones SQL portables con
  54 tablas (FKs diferidas con ALTER TABLE, DEFAULT ('{}') compatible con los
  tres motores, registro en `migrations_log` con recuperación de corridas
  interrumpidas); semilla idempotente de 15 filas (políticas MFA por rol,
  almacén ALM-001, puesto/departamento, 3 zonas de mesa, programa "Puntos CIG"
  con 2 recompensas); SqlRunner con splitter de máquina de estados; instalador
  web de 5 pasos con prueba `SELECT 1`, migraciones transaccionales, APP_KEY en
  `.env`, bloqueo `install.lock` y renombrado a `install_disabled`.
  `registro_auditoria.usuario_id` queda SIN FK a propósito (auditoría inmutable;
  acciones del literal 'SISTEMA').
- **Catálogo e Inventario (TASK-007)**: CRUD completo (categorías, productos,
  variantes, grupos/modificadores, recetas) con unicidad case-insensitive,
  soft-delete y precio congelado `precioUnitario`; inventario con contratos
  transaccionales `registrarSalida`/`registrarEntrada`/`restaurarPorReferencia`
  (idempotente), stock nunca negativo, ajustes/transferencias/mermas con costo
  estimado Money y almacenes.
- **Empleados, Usuarios, Turnos y Mesas (TASK-008)**: códigos `EMP-0001` con
  candado asesor; asociación obligatoria usuario-empleado (INVITADO_AUDITORIA
  exento), reglas del último administrador activo; turnos anti-medianoche con
  traslapes (contiguos permitidos) y asistencia en minutos; distribución de
  propinas IGUAL/POR_HORAS/POR_VENTAS con cuadre exacto y regla de cocina;
  zonas/mesas con estados, comensales y reservas N:M con conflictos y capacidad.
- **Compras, Proveedores, Promociones y Clientes (TASK-009)**: recepción
  transaccional solicitado-vs-recibido (única entrada de stock), cuenta por
  pagar automática (+30 días) y pago con/sin caja; motor de promociones
  PORCENTAJE/MONTO_FIJO/NXD con reglas AND y vista previa; consentimiento
  LFPDPPP, puntos con niveles y redención.
- **Ventas, Caja y Pedidos (TASK-010)**: venta transaccional maestra (folios con
  candado dentro de la transacción, precios congelados, IVA
  incluido/neto desde configuración, propina tras IVA, pagos multimoneda
  exactos con máximo 3, cambio solo en efectivo, salida de inventario con
  rollback real, puntos, liberación de mesa y pedido POS espejo); anulación solo
  ADMIN/GERENTE con restauración y bloqueo en caja cerrada; caja con apertura
  única, gastos y cierre con tolerancia por configuración y autorización de
  gerencia con no-repudio; pedidos con máquina de transiciones como única
  autoridad, folio con candado, filtro COCINA y reprogramación.
- **Frontend (TASK-005 SA-004)**: sistema de diseño CSS puro con 3 temas WCAG AA,
  `app.js` vanilla (fetch con X-CSRF-Token, toasts, modales, cambio de tema con
  persistencia), QR de MFA y páginas login/dashboard/perfil.

### Changed

- **Migración completa de stack**: de NestJS 10 + TypeScript + Prisma ORM +
  PostgreSQL + React 18 + Vite + Docker Compose (sistema anterior) a PHP 8.1
  nativo sin frameworks + HTML/CSS/JS puro, agnóstico MySQL 8.0+/PostgreSQL
  14+, sin Docker; la autenticación pasa de JWT Bearer a sesión PHP con CSRF.
- Rol `AUDITOR_EXTERNO` renombrado a `INVITADO_AUDITORIA` (solo lectura total).
- Comandas y estaciones de trabajo se consolidan en `pedidos` (el KDS consume
  pedidos por estado); las tablas `Comanda`/`ItemComanda`/`EstacionTrabajo` no
  se portan.
- El MFA migra de columnas en `usuarios` (`mfaSecret`/`mfaEnabled`) a la tabla
  propia `user_mfa` con secreto cifrado AES-256-GCM.
- Nombres de tablas y columnas de camelCase (Prisma) a snake_case (SQL), con 54
  tablas mapeadas (ver `docs/MIGRATION.md`).
- `ventas` agrega el desglose fiscal `monto_subtotal`, `monto_descuento` y
  `monto_iva`.
- `usuarios` agrega `tema` (preferencia visual); `movimientos_inventario` agrega
  `almacen_id`, `almacen_destino_id` y el par `referencia_tipo`/`referencia_id`.
- Nuevas tablas exigidas por la orden: `mfa_config`, `user_mfa`, `intentos_login`,
  `migrations_log` y `almacenes`.
- Los modelos Dashboard y Metrica del esquema anterior se eliminan: los KPIs se
  calculan en vivo.
- Instalación: del script `install.sh` con Docker/TLS a instalador web de 5
  pasos con bloqueo `install.lock`.

### Fixed

- Nada previo: primera versión publicada del sistema (no hay versiones
  anteriores de este stack que corregir). Las correcciones de integración
  tempranas (config/database.php bajo strict_types, docblock en bindings,
  carga de Exceptions.php) se resolvieron dentro del propio ciclo de desarrollo
  (TASK-003 y TASK-011) antes de publicar la versión.

[0.1.0-beta]: primera versión del sistema en PHP nativo.
