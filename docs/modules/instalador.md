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

# Instalador web (public/install + app/Modules/Instalador)

Asistente de instalación de 5 pasos. Fuente: `public/install/index.php`,
`app/Modules/Instalador/SqlRunner.php`.

## Propósito

Instalar el sistema desde el navegador: probar la base de datos, aplicar las 14
migraciones y la semilla de forma idempotente, escribir la configuración (URL, zona
horaria, moneda, APP_KEY), crear el usuario administrador y bloquearse al terminar.

## Tablas

`migrations_log` (version UNIQUE, aplicada_en) registra qué archivos ya se
aplicaron; `configuracion.clave = 'sistema_instalado_en'` guarda la marca de
finalización. El resto lo crean las migraciones.

## Los 5 pasos (reales del código)

1. **Base de datos**: formulario driver (mysql|pgsql), host, puerto (1-65535),
   nombre de BD (solo letras/números/guion bajo), usuario y contraseña. Botón de
   prueba con consulta real `SELECT 1` (timeout 5 s en MySQL) que clasifica los
   errores: acceso denegado / base de datos no existe / host inalcanzable. Las
   credenciales se guardan en la sesión propia del instalador (`CIGINSTALL`).
2. **Migraciones y datos iniciales**: ejecuta los `.sql` de
   `database/migrations/` en orden alfabético dentro de UNA transacción por
   archivo (SqlRunner), con resultados por archivo (aplicada/omitida/error) y
   alta de progreso. Luego aplica `database/seeds/001_seed.sql` si sus ids no
   existen.
3. **Configuración del sistema**: URL del sistema (sin esquema ni ruta;
   localhost, IP, dominio o dominio:puerto), zona horaria IANA y moneda base
   (MXN/USD). Escribe `config/app.php` con `ConfigWriter::merge` (conserva
   `installed = false`) con permisos 0600 y genera la `APP_KEY` (32 bytes hex)
   escribiéndola en `.env` (0600).
4. **Usuario administrador**: nombre (>= 3 caracteres), apellido paterno,
   correo válido, contraseña (8-72 bytes, al menos una letra y un número,
   confirmación). Crea en una transacción: puesto "Administrador" y departamento
   "Administración" (idempotentes), empleado con código `EMP-XXXX` secuencial,
   usuario ADMIN vinculado al empleado con hash de `PasswordHasher` (Argon2id) y
   tema `theme-light`, y estampa `sistema_instalado_en`.
5. **Finalización**: marca `installed = true` en `config/app.php`, crea
   `public/install/install.lock` (0600) SIEMPRE antes que nada más, redirige a
   `/login` y renombra la carpeta a `public/install_disabled`. Si el renombrado
   falla por permisos, muestra el aviso de renombrado manual (el lock ya impide
   nuevas ejecuciones).

## Seguridad

- Sesión propia del instalador (`CIGSESSID` no se usa): cookie `CIGINSTALL`
  HttpOnly, SameSite=Lax, Secure si hay HTTPS.
- `install.lock` se verifica en CADA petición (incluidos los POST); si existe, el
  instalador se niega a ejecutar ("El sistema ya está instalado").
- Guardia de pasos: `paso_solicitado()` acota al último paso completado según
  banderas de sesión (`db_ok`, `migrations_ok`, `app_ok`, `admin_ok`); cada
  acción POST exige los pasos previos.
- Log `install.log` en la raíz con marca de tiempo; NUNCA registra credenciales
  ni APP_KEY.
- Contraseña administrador validada y hasheada con el componente del proyecto
  (PasswordHasher); nunca se guarda en claro.
- `clasificar_error_pdo` nunca expone rutas del servidor ni credenciales.

## Idempotencia

- Migraciones: cada archivo omitido si ya está en `migrations_log` o si su
  primera tabla ya existe (se registra como aplicada); el registro de versiones
  es diferido para cubrir la 001 (aplicada antes de que la 002 creara
  `migrations_log`) y recuperable tras corridas interrumpidas. Un fallo detiene
  la ejecución: al reintentar, los archivos ya aplicados se omiten.
- Semilla: si ALGUNO de sus ids literales ya existe, se omite el archivo
  completo.
- SqlRunner: splitter SQL de máquina de estados (respeta comillas simples/dobles
  y comentarios `--`); traducción DDL solo para SQLite (DECIMAL -> VARCHAR y
  omisión de ALTER TABLE ADD CONSTRAINT); en MySQL el DDL provoca commits
  implícitos, por lo que la transacción es de mejor esfuerzo.
