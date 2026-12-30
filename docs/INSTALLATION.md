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
 * @latest edition 2026-12-31
-->

# Guía de Instalación - CIG RESTAURANT v0.1.0-beta

**Copyright (c) 2026-Emmanuel Caballero De La Rosa. Todos los derechos reservados.**

## 1. Requisitos del servidor

| Componente | Requisito |
| --- | --- |
| PHP | 8.1+ |
| Extensiones PHP | `pdo`, `pdo_mysql` **o** `pdo_pgsql` (según el motor), `bcmath`, `mbstring`, `openssl`, `json`, `ctype` (fuente: `composer.json`) |
| Base de datos | MySQL 8.0+ o PostgreSQL 14+ |
| Servidor web | Apache 2.4 con `mod_rewrite` (recomendado) o Nginx |
| Permiso de escritura | `config/` y `.env` durante la instalación (el instalador los deja en `0600`) |

`ext-zip` NO es requisito (no figura en `composer.json`); los reportes XLSX del
módulo Reportes la evaluarán cuando ese módulo se entregue.

### Apache 2.4

El repositorio incluye `.htaccess` en la raíz (redirige todo a `public/` y niega
`app/`, `config/`, `database/`, `views/`, `tests/`, `docs/`, `bootstrap/`,
`.env`, `composer.json/lock`, `phpunit.xml`) y en `public/` (enruta todo al front
controller salvo archivos estáticos y `/install/`). Basta con `AllowOverride All`
y `mod_rewrite` habilitado, con el docroot apuntando a la raíz del proyecto. Si
el docroot apunta directamente a `public/`, las reglas de `public/.htaccess`
aplican igual.

### Nginx (ejemplo)

```nginx
server {
    listen 80;
    server_name cig.ejemplo.com;
    root /var/www/cig-restaurant/public;
    index index.php;

    location /install/ {
        try_files $uri $uri/ /install/index.php?$query_string;
    }

    location / {
        try_files $uri $uri/ /index.php?$query_string;
    }

    location ~ \.php$ {
        include fastcgi_params;
        fastcgi_pass unix:/run/php/php8.1-fpm.sock;
        fastcgi_param SCRIPT_FILENAME $realpath_root$fastcgi_script_name;
    }

    location ~ /\. { deny all; }
}
```

Con HTTPS, ponga `secure_cookie = true` en `config/security.php` (sección
`session`) para que la cookie de sesión se marque `Secure`.

## 2. Instalación CON el instalador web (recomendado)

Abra `http://<su-host>/install/`. Mientras `app.installed` sea falso, el sistema
redirige ahí automáticamente. Los 5 pasos (implementados en
`public/install/index.php`):

1. **Base de datos** (paso 1 de 5): driver (MySQL o PostgreSQL), host, puerto
   (1-65535), nombre de la base (letras/números/guion bajo), usuario y
   contraseña. Botón de prueba con una consulta real `SELECT 1` (timeout 5 s en
   MySQL) que clasifica el error: acceso denegado / base de datos no existe /
   host inalcanzable.
2. **Migraciones y datos iniciales** (paso 2 de 5): ejecuta los 14 archivos de
   `database/migrations/` en orden alfabético, cada uno en UNA transacción, con
   resultado por archivo (aplicada/omitida/error) y luego aplica
   `database/seeds/001_seed.sql` si sus ids no existen. Idempotente: al reintentar
   tras un fallo, los archivos ya aplicados se omiten (registro en
   `migrations_log` y verificación de tablas existentes).
3. **Configuración del sistema** (paso 3 de 5): URL del sistema (COMPLETA con
   esquema: `http://localhost`, `http://192.168.1.10:8080`,
   `https://cig.midominio.com`; desde TASK-PENTEST-001 se rechaza el hostname
   suelto), zona horaria IANA y moneda base (MXN/USD). Escribe
   `config/app.php` (permisos 0600) y genera la `APP_KEY` en `.env` (0600).
4. **Usuario administrador** (paso 4 de 5): nombre (>= 3 caracteres), apellido
   paterno, correo, contraseña (8-72 bytes, al menos una letra y un número,
   confirmación). Crea puesto "Administrador", departamento "Administración",
   empleado con código `EMP-0001` y el usuario ADMIN vinculado, con hash
   Argon2id (o la degradación disponible) del `PasswordHasher` del propio
   proyecto.
5. **Finalización** (paso 5 de 5): marca `installed = true`, crea
   `public/install/install.lock` (0600), redirige a `/login` y renombra la
   carpeta a `public/install_disabled`. Si el renombrado falla por permisos,
   muestra la instrucción manual (el lock ya impide nuevas ejecuciones).

## 3. Instalación MANUAL (sin instalador)

1. Cree la base de datos vacía en su motor (MySQL o PostgreSQL).

2. Aplique las migraciones en ORDEN ALFABÉTICO (es el orden de dependencias FK;
   cada archivo es transaccional):

   ```
   001_identidad.sql        (puestos, departamentos, empleados, usuarios,
                             intentos_login, mfa_config, user_mfa)
   002_sistema.sql          (configuracion, migrations_log)
   003_catalogo.sql         (categorias, productos, variantes, grupos_modificador,
                             modificadores, recetas, ingredientes_receta)
   004_caja.sql             (cierres_caja, gastos_operativos)
   005_ventas.sql           (ventas, items_venta, modificadores_aplicados_venta,
                             pagos_venta, descuentos_aplicados)
   006_auditoria.sql        (registro_auditoria)
   007_mesas.sql            (zonas_mesa, mesas, reservas, reserva_mesa, comensales
                             + FK diferida ventas.mesa_id)
   008_clientes.sql         (clientes, historial_clientes, programas_lealtad,
                             recompensas, recompensas_redimidas + FK ventas.cliente_id)
   009_turnos.sql           (turnos, asistencias, propinas, configuracion_propinas)
   010_compras.sql          (proveedores, ordenes_compra, items_orden_compra,
                             recepciones_mercancia, cuentas_por_pagar)
   011_inventario.sql       (almacenes, movimientos_inventario, mermas,
                             transferencias_inventario, ajustes_inventario)
   012_promociones.sql      (promociones, reglas_promocion + FK diferida
                             descuentos_aplicados.promocion_id)
   013_pedidos.sql          (pedidos, items_pedido, integraciones_delivery)
   014_reportes.sql         (reportes)
   ```

   Ejemplo: `mysql -u cig_app -p cig_restaurant < database/migrations/001_identidad.sql`
   (o `psql -U cig_app -d cig_restaurant -f ...`), en orden.

3. Aplique la semilla: `database/seeds/001_seed.sql` (idempotente: omítala si
   alguno de sus ids literales ya existe).

4. Copie `.env.example` a `.env` y complete (ver tabla de variables). Genere la
   APP_KEY con:

   ```bash
   php -r "echo bin2hex(random_bytes(32));"
   ```

5. Cree `config/database.php` con sus credenciales (puede copiar el del
   repositorio y ajustar, o dejar que `.env` lo alimente — el archivo lee
   `DB_*` con `Env::get`).

6. Cree el usuario administrador con un script PHP que use el PasswordHasher del
   proyecto (construcción real: recibe `Config`; ver `app/Security/PasswordHasher.php`):

   ```php
   <?php
   declare(strict_types=1);
   require __DIR__ . '/bootstrap/autoload.php';
   use Cig\Core\Config;
   use Cig\Core\Database\ConnectionFactory;
   use Cig\Core\Database\DatabaseInterface;
   use Cig\Security\PasswordHasher;
   use function Cig\Core\new_id;
   use function Cig\Core\now_utc;

   $config = new Config(__DIR__ . '/config');
   $db = (new ConnectionFactory())->create($config);   // DatabaseInterface (PDO)
   $hasher = new PasswordHasher($config);              // Argon2id -> argon2i -> bcrypt

   // 1) puesto y departamento (idempotente)
   $puesto = $db->queryOne("SELECT id FROM puestos WHERE nombre = 'Administrador'");
   $puestoId = $puesto['id'] ?? null;
   if ($puestoId === null) {
       $puestoId = new_id();
       $db->execute("INSERT INTO puestos (id, nombre, activo) VALUES (:id, 'Administrador', '1')", ['id' => $puestoId]);
   }
   $depto = $db->queryOne("SELECT id FROM departamentos WHERE nombre = 'Administración'");
   $deptoId = $depto['id'] ?? null;
   if ($deptoId === null) {
       $deptoId = new_id();
       $db->execute("INSERT INTO departamentos (id, nombre, activo) VALUES (:id, 'Administración', '1')", ['id' => $deptoId]);
   }

   // 2) empleado y usuario ADMIN (asociacion obligatoria)
   $empleadoId = new_id();
   $db->execute(
       "INSERT INTO empleados (id, codigo_empleado, nombre, apellido_paterno, puesto_id, departamento_id, estado, fecha_ingreso)"
       . " VALUES (:id, :codigo, 'Admin', 'Sistema', :puesto, :depto, 'ACTIVO', :ahora)",
       ['id' => $empleadoId, 'codigo' => 'EMP-0001', 'puesto' => $puestoId, 'depto' => $deptoId, 'ahora' => now_utc()]
   );
   $db->execute(
       "INSERT INTO usuarios (id, email, password_hash, nombre_completo, rol, activo, empleado_id, bloqueado, tema)"
       . " VALUES (:id, :email, :hash, 'Admin Sistema', 'ADMIN', '1', :empleado, '0', 'theme-light')",
       [
           'id' => new_id(),
           'email' => 'admin@ejemplo.com',
           'hash' => $hasher->hash('contrasena-segura-1a'),  // politica 8-72 bytes
           'empleado' => $empleadoId,
       ]
   );
   echo "Administrador creado.\n";
   ```

   Guárdelo fuera del docroot (p. ej. `/tmp/crear-admin.php` apuntando al
   proyecto) y ejecútelo una sola vez; luego bórrelo.

7. Marque el sistema como instalado editando `config/app.php`:
   `'installed' => true,` (los demás valores: `url`, `timezone`, `moneda`).

## 4. Variables de entorno (`.env.example`)

| Variable | Por defecto | Descripción |
| --- | --- | --- |
| `APP_NAME` | `CIG RESTAURANT` | Nombre visible del sistema |
| `APP_URL` | (no usada) | La URL del sistema vive en `config/app.php` (clave `url`): '' o URL completa con esquema, nunca un hostname suelto |
| `APP_TIMEZONE` | `America/Tijuana` | Zona horaria IANA de la instalación |
| `APP_MONEDA` | `MXN` | Moneda base del negocio (MXN/USD) |
| `APP_TEMA` | `theme-light` | Tema visual por defecto |
| `APP_DEBUG` | (no está en .env.example) | `1` activa `display_errors`; por defecto `0` |
| `DB_DRIVER` | `mysql` | `mysql` o `pgsql` |
| `DB_HOST` | `127.0.0.1` | Host de la base de datos |
| `DB_PORT` | `3306` | Puerto (5432 para PostgreSQL) |
| `DB_NAME` | `cig_restaurant` | Nombre de la base |
| `DB_USER` | `cig_app` | Usuario |
| `DB_PASSWORD` | (vacío) | Contraseña |
| `APP_KEY` | (vacío) | Clave maestra AES-256-GCM de los secretos MFA (64 hex = 32 bytes). Obligatoria para MFA |
| `PASSWORD_ALGO` | `argon2id` | Algoritmo objetivo de hash (degrada a argon2i/bcrypt) |
| `SESSION_TIMEOUT_MINUTES` | `30` | Timeout de sesión por inactividad (también en `config/security.php`) |

Nota: el instalador web escribe la configuración real en `config/database.php` y
`config/app.php`; el `.env` es la alternativa para despliegues manuales y la
fuente de `APP_KEY` y `APP_DEBUG`.

## 5. Solución de problemas comunes

| Síntoma | Causa / solución |
| --- | --- |
| Pantalla blanca | `display_errors` está apagado por diseño. Ponga `APP_DEBUG=1` en `.env` (o temporalmente en el entorno) para ver el error; revise el `error_log` del servidor. |
| "El sistema ya está instalado" al abrir `/install/` | Existe `public/install/install.lock`. Es el bloqueo normal tras instalar. |
| Error 500 / fallo de conexión a BD | Revise `DB_*` en `.env` o `config/database.php`; pruebe credenciales con `SELECT 1`. El instalador clasifica: acceso denegado (credenciales), base no existe (cree la BD primero), host inalcanzable (red/puerto). |
| "No se pudo escribir la configuración del sistema" / "el archivo .env" | Permisos: el usuario de PHP necesita escritura en `config/` y en la raíz del proyecto durante la instalación (después quedan 0600). |
| Instalador bloqueado tras renombrar | Tras finalizar, la carpeta se renombró a `public/install_disabled` y `install.lock` la protege: es el estado correcto. Para reinstalar desde cero, restaure el nombre de la carpeta Y borre `install.lock` (además de `installed=true` en `config/app.php`) solo si realmente desea reinstalar. |
| Las rutas devuelven 404 | `mod_rewrite` deshabilitado o `AllowOverride None` en Apache; en Nginx revise `try_files ... /index.php`. |
| Cookie de sesión no llega con HTTPS | Active `secure_cookie = true` en `config/security.php`. |

## 6. Post-instalación: primeros pasos

1. Inicie sesión en `/login` con el administrador creado.
2. Configure la política MFA por rol: la política vive en la tabla `mfa_config`
   (sembrada con `requerido = FALSE` para los cinco roles); el módulo
   Configuración la expone en `/configuracion` con
   `GET|PUT /api/configuracion/mfa`. Cada usuario activa su propio MFA desde
   `/perfil` (QR + código).
3. Dé de alta al menos una categoría y productos en `/api/catalogo/...`.
4. Abra caja (`POST /api/caja/apertura`) y registre su primera venta
   (`POST /api/ventas`); el flujo detallado está en `docs/modules/ventas.md`.

---
*Para soporte o consultas legales, contactar a: caballeroemanuel966@gmail.com*
