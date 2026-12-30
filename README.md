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

# CIG RESTAURANT — Sistema de Gestión Integral (v0.1.0-beta)

**Copyright (c) 2026-Emmanuel Caballero De La Rosa. Todos los derechos reservados.**
**Ubicación: Tijuana, Baja California, México.**

Sistema de gestión integral de restaurante en PHP nativo: punto de venta con
variantes y modificadores, ventas en MXN/USD, caja con conciliación y autorización
de gerencia, catálogo con recetas, inventario con mermas/ajustes/transferencias,
compras con recepción y cuentas por pagar, pedidos multicanal, KDS por estados de
pedido, mesas y reservas, clientes con lealtad, promociones, empleados/turnos y
propinas, usuarios con roles y MFA TOTP, auditoría de acciones e instalador web.

> Para instalar y desplegar, consulte la [Guía de Instalación](docs/INSTALLATION.md).
> Arquitectura y contratos internos: [docs/DEVELOPMENT.md](docs/DEVELOPMENT.md).
> Referencia de la API: [docs/api.md](docs/api.md).

## Stack

| Capa | Tecnologías |
| --- | --- |
| Backend | PHP 8.1+ nativo, SIN frameworks (prohibidos Laravel/Symfony/CodeIgniter) |
| Base de datos | MySQL 8.0+ o PostgreSQL 14+ vía PDO (agnosticismo total; SQLite solo para pruebas) |
| Frontend | HTML + CSS + JavaScript puro (sin React/Vue/Angular/jQuery; qrcode.js utilitario para el QR de MFA) |
| Cálculo monetario | BCMath exclusivo (`Cig\Core\Money`); PROHIBIDOS `+ - * /` en montos |

La versión del sistema (`0.1.0-beta`) se define ÚNICAMENTE en el `composer.json`
de la raíz.

## Características principales (verificadas en el código)

- **POS y ventas multimoneda**: venta transaccional completa con precios
  congelados (base + variante + modificadores), IVA incluido o agregado según
  configuración, propina tras el IVA, hasta 3 pagos por venta en MXN/USD con
  conversión por el tipo de cambio de la caja y cuadre exacto al centavo, cambio
  solo en efectivo, folio `numero_venta` con candado asesor y anulación con
  restauración de inventario y puntos.
- **Caja con conciliación**: apertura única por turno (fondo MXN/USD y tipo de
  cambio del día), gastos operativos y cierre con `efectivo_esperado = apertura +
  ventas efectivo - gastos`, diferencia por moneda, tolerancia configurable (1%
  por defecto) y autorización por contraseña de gerencia con sello de no repudio
  en notas.
- **Catálogo**: categorías, productos con variantes, grupos de modificadores
  (obligatorios y con máximo de selección) y recetas con costo porción calculado.
- **Inventario**: contratos transaccionales de entrada/salida/restauración por
  referencia (rollback real si no hay stock), mermas con costo estimado, ajustes
  por conteo físico, transferencias entre almacenes y existencias por almacén.
- **Compras**: órdenes a proveedores con folio, recepción solicitado-vs-recibido
  (único punto de entrada de stock), cuenta por pagar automática al completar
  (+30 días) y pago con o sin caja abierta.
- **Pedidos multicanal**: POS / WhatsApp / Teléfono / Otro en LOCAL / RECOGER /
  DOMICILIO, máquina de transiciones como única autoridad (COCINA solo marca
  preparación/listo), reprogramación, pedidos retrasados y pedido espejo POS para
  cocina (KDS consume pedidos por estado).
- **Mesas y reservas**: zonas, estados de mesa, conteo de comensales (fotografía
  por registro), reservas N:M con detección de conflictos por horario
  (`app.reserva_duracion_minutos`) y capacidad.
- **Clientes y lealtad**: consentimiento LFPDPPP con fecha/canal, puntos
  (`floor(monto x puntos_por_moneda)`), niveles BRONCE/PLATA/ORO, redención de
  recompensas y reversión con clamp a 0 al anular.
- **Promociones**: PORCENTAJE / MONTO_FIJO / NXD (N por N-1) con reglas en AND
  (producto, categoría, día ISO, horario con cruce de medianoche), etiquetas
  legibles, estado VENCIDA autocalculado y vista previa.
- **Empleados, turnos y propinas**: códigos `EMP-0001` con candado, turnos con
  cruce de medianoche y detección de traslapes, asistencias con minutos exactos y
  distribución de propinas IGUAL / POR_HORAS / POR_VENTAS con cuadre exacto y
  regla de cocina por departamento.
- **Seguridad**: contraseñas Argon2id (cadena de degradación argon2i/bcrypt,
  política 8-72 bytes), MFA TOTP RFC 6238 con secreto cifrado AES-256-GCM en
  tabla propia y política por rol, sesión endurecida con timeout, CSRF en toda
  escritura, limitador de fuerza bruta (5 intentos / 15 min) y auditoría con
  saneado de claves sensibles.
- **Roles**: ADMIN, GERENTE, CAJERO, COCINA e INVITADO_AUDITORIA (solo lectura).
- **Instalador web** de 5 pasos con prueba de conexión `SELECT 1`, migraciones
  transaccionales idempotentes y bloqueo final (`install.lock` + renombrado a
  `install_disabled`).
- **3 temas visuales** (claro, oscuro, corporativo) con persistencia por usuario.

Los módulos Dashboard, Reportes (PDF/XLSX/CSV con hash SHA-256), Configuración,
Pantallas y la página del POS se encuentran en construcción y se documentan en
sus propios `docs/modules/*.md` al completarse; la tabla `reportes` ya existe en
la migración 014 con `hash_integridad` SHA-256 verificado antes de servir
descargas.

## Requisitos

- PHP 8.1+ con extensiones: `pdo`, `pdo_mysql` o `pdo_pgsql` (según el motor),
  `bcmath`, `mbstring`, `openssl`, `json`, `ctype` (fuente: `composer.json`).
- MySQL 8.0+ o PostgreSQL 14+.
- Apache 2.4 con `mod_rewrite` (o Nginx, ver guía de instalación).
- Permisos de escritura en `config/` y `.env` durante la instalación (el
  instalador los deja en 0600).

## Instalación rápida (instalador web)

1. Despliegue el repositorio con el docroot apuntando a `public/`.
2. Abra `http://<su-host>/install/` (el sistema redirige ahí mientras no esté
   instalado).
3. Complete los 5 pasos: base de datos (prueba `SELECT 1`), migraciones y datos
   iniciales, configuración del sistema, usuario administrador y finalización
   (bloqueo automático del instalador).

Detalles, instalación manual sin instalador y solución de problemas:
[docs/INSTALLATION.md](docs/INSTALLATION.md).

## Uso básico (flujo real de los controllers)

1. **Primer login**: `/login` con el correo y contraseña del administrador creado
   por el instalador. Si su rol tiene MFA obligatorio (política en
   `mfa_config`), la vista pide el código TOTP tras validar credenciales.
2. **Apertura de caja**: `POST /api/caja/apertura` con fondo MXN/USD y tipo de
   cambio del día (una sola sesión activa por turno).
3. **Venta en POS**: `POST /api/ventas` con items (producto/variante/
   modificadores/cantidad), pagos (método, moneda, monto, recibido), propina
   opcional y `crear_pedido` para el espejo de cocina. La respuesta trae folio,
   desglose subtotal/descuento/IVA/total, cambio, puntos ganados y pedido
   vinculado. Requiere caja abierta; anular solo ADMIN/GERENTE.
4. **Cierre de caja**: `POST /api/caja/cierre` con el efectivo contado por
   moneda; si la diferencia excede la tolerancia exige
   `autorizacion_password` de un ADMIN/GERENTE activo.

## Estructura del repositorio

```
.
├── composer.json             # Versión 0.1.0-beta (única fuente de la versión)
├── .env.example              # Plantilla de variables de entorno
├── phpunit.xml               # Suite de pruebas
├── app/
│   ├── Core/                 # Money, Router, Container, Config/Env, Request/Response,
│   │                         # View, helpers, Exceptions
│   ├── Core/Database/        # DBAL: drivers MySQL/PostgreSQL/SQLite, ConnectionFactory,
│   │                         # QueryBuilder (dialectos), BaseRepository (folios con candado)
│   ├── Security/             # PasswordHasher, Totp, Cipher, MfaService, SessionManager,
│   │                         # Csrf, Validator, RateLimiter, AuditLogger
│   ├── Auth/                 # AuthService, AuthController, PerfilController
│   ├── Middleware/           # Auth, Roles, Csrf, ReadOnly, Audit
│   └── Modules/              # Caja, Catalogo, Clientes, Compras, Empleados, Identidad,
│                             # Instalador, Inventario, Mesas, Pedidos, Promociones,
│                             # Proveedores, Turnos, Usuarios, Ventas (Controller/Service/
│                             # Repository + routes.php + bindings.php cada uno)
├── bootstrap/autoload.php    # PSR-4 (Cig\ -> app/) sin Composer obligatorio
├── config/                   # app.php, database.php, security.php, themes.php
├── database/
│   ├── migrations/           # 14 archivos SQL portables, 54 tablas
│   └── seeds/                # 001_seed.sql (políticas MFA, almacén, zonas, lealtad)
├── docs/                     # DEVELOPMENT.md, TASK-REGISTRY.md, INSTALLATION.md,
│                             # MIGRATION.md, api.md, modules/*.md
├── public/
│   ├── index.php             # Front controller único
│   ├── install/              # Instalador web (se bloquea y renombra al finalizar)
│   └── assets/               # css (app + 3 temas) y js (app, qrcode)
├── tests/                    # Unit/ e Integration/ (PHPUnit)
└── views/                    # layouts/, components/, pages/ (login, dashboard, perfil)
```

## Licencia y copyright

CIG RESTAURANT - Sistema de Gestión Integral.
Copyright (c) 2026-Emmanuel Caballero De La Rosa. Todos los derechos reservados.
Ubicación: Tijuana, Baja California, México. Contacto:
caballeroemanuel966@gmail.com | emmanuel@emmanuel-mx.com

ADVERTENCIA LEGAL DE PROPIEDAD EXCLUSIVA: el uso de la denominación "CIG" o
cualquier mención a esta organización no figura en una cesión directa de derechos.
Emmanuel Caballero De La Rosa es el único y absoluto propietario de todos los
derechos de autor, propiedad intelectual y activos derivados de este sistema.
Cualquier transferencia solo es posible mediante procesos legales aplicables. El
uso, copia, modificación o distribución no autorizada está estrictamente prohibida.

---
*Para soporte o consultas legales, contactar a: caballeroemanuel966@gmail.com*
