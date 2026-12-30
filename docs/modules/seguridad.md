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

# Seguridad (app/Security)

Subsistema de seguridad del sistema. Fuente: `app/Security/*.php` y
`app/Middleware/*`. Toda la política vive en `config/security.php` (nada hardcodeado).

## Propósito

Hash de contraseñas con cadena de degradación Argon2, MFA TOTP con secreto cifrado,
gestión de sesión endurecida, protección CSRF, limitador de fuerza bruta, validación
de entrada, auditoría con saneado de datos sensibles y el middleware de solo lectura
para INVITADO_AUDITORIA.

## Tablas

- `usuarios` (columnas `password_hash`, `bloqueado`, `motivo_bloqueo`, `tema`).
- `intentos_login` (`email`, `ip`, `exito`, `intentado_en`) para el limitador.
- `mfa_config` (`rol` UNIQUE, `requerido`, `actualizado_en`): política MFA por rol.
- `user_mfa` (`usuario_id` UNIQUE, `secreto_cifrado`, `activo`, `creado_en`): secreto
  TOTP cifrado por usuario.
- `registro_auditoria` (escrituras de `AuditLogger`).

## Componentes

### PasswordHasher

- `hash(password)`: valida la política ANTES de hashear y usa `password_hash` con el
  algoritmo objetivo `security.password.algo` (`argon2id` por defecto).
- Cadena de degradación según runtime: objetivo `argon2id` -> `argon2i` -> `bcrypt`;
  si el objetivo es `argon2i` -> `argon2i` -> `bcrypt`; cualquier otro valor -> bcrypt.
  `algoritmo()` reporta el algoritmo REAL elegido (constante de PHP disponible).
- Opciones: Argon2 `memory_cost 65536`, `time_cost 4`, `threads 2`; bcrypt `cost 12`
  (todas de `config/security.php`).
- `verify(password, hash)`: `password_verify` nativo, sin política de por medio. Por
  tanto VERIFICA hashes bcrypt del sistema anterior (los hashes legacy autentican
  igual; ver `docs/MIGRATION.md` para el re-hash progresivo).
- `needsRehash(hash)`: `password_needs_rehash` contra el algoritmo/opciones activos:
  un hash bcrypt antiguo devuelve `true` cuando el runtime tiene Argon2 disponible.
- Política (`validaPassword`): mínimo `security.password.min_length` (8) caracteres
  (mb_strlen) y máximo `security.password.max_bytes` (72) bytes (strlen). El
  incumplimiento lanza `ValidationException` con `errors['password']`.

### Totp (RFC 6238)

- Implementación pura con HMAC-SHA1: paso de 30 segundos (T0 = época Unix) y códigos
  de 6 dígitos como constantes de clase.
- `generateSecret()`: 20 bytes aleatorios (160 bits) codificados en base32 RFC 4648
  (32 caracteres A-Z2-7 sin padding).
- `verify(secreto, codigo, ventanaPasos)`: compara con `hash_equals` (tiempo
  constante) contra el paso actual y la ventana `security.mfa.ventana_pasos` (+/-1),
  tolera espacios en el código.
- `uri(secreto, email)`: `otpauth://totp/{emisor}:{email}?secret=...&issuer=...`
  con `algorithm=SHA1&digits=6&period=30`; emisor `security.mfa.emisor`
  (`CIG RESTAURANT`). Verificado contra el vector oficial RFC (secreto
  `12345678901234567890`, t=59 -> `287082`).
- El contador se empaqueta en 8 bytes big-endian (RFC 4226 seccion 5.3).

### Cipher (AES-256-GCM)

- Cifrado autenticado con clave maestra `security.app_key` (64 caracteres
  hexadecimales = 32 bytes; el instalador la genera con `Cipher::generateKey()`).
- Formato del payload: `base64(nonce(12 bytes) . cifrado . tag(16 bytes))`; nonce
  aleatorio nuevo por cifrado.
- `decrypt` lanza `RuntimeException` si la clave falta/es inválida o si el payload
  está corrupto o adulterado.

### MfaService

- `rolRequiereMfa(rol)`: lee `mfa_config` (cacheado por instancia).
- `usuarioConMfa(usuarioId)`: existe fila en `user_mfa` con `activo` verdadero.
- `generarSecretPendiente(usuarioId)`: upsert portable (UPDATE + INSERT condicional)
  del secreto CIFRADO con `activo=false`; devuelve `{secreto (en claro), uri}`.
- `activar(usuarioId, codigoTotp)`: descifra el secreto pendiente y verifica el
  código; 422 si el código no verifica o no hay secreto pendiente.
- `desactivar(usuarioId)`: borra la fila de `user_mfa`.
- `verificarLogin(usuarioId, codigo)`: solo aplica con MFA activo; devuelve `false`
  en cualquier otro caso (nunca lanza; un fallo de descifrado cuenta como fallo).
- `setPolitica(rol, requerido)`: upsert de `mfa_config`. La semilla crea las 5 filas
  con `requerido=FALSE`.

### SessionManager

- Cookie endurecida: nombre `CIGSESSID` (`security.session.name`), `httponly` siempre,
  `samesite=Strict`, `secure` según `security.session.secure_cookie` (falso por
  defecto; activar cuando se sirva por HTTPS), lifetime 0 (sesión de navegador).
- Timeout por inactividad `security.session.timeout_minutes` (30): `usuario()` cierra
  la sesión si `_last_activity` + timeout < ahora; si no, refresca la marca.
- `iniciarSesionUsuario()`: regenera el ID de sesión ANTES de escribir (mitiga
  fijación) y guarda solo los campos permitidos (`id`, `email`, `nombre_completo`,
  `rol`, `empleado_id`, `tema`). Genera el token CSRF si no existe.
- `csrfToken()`: genera (32 bytes hex) o devuelve el token de la sesión.

### Csrf y CsrfMiddleware

- `Csrf::verify(token)` compara en tiempo constante (`hash_equals`).
- `CsrfMiddleware` (alias `csrf` en rutas): GET/HEAD/OPTIONS pasan; el resto exige el
  token vía campo `_token` del cuerpo o cabecera `X-CSRF-Token`. Token inválido:
  419 con `{"error": "Token CSRF inválido."}` para `/api`, o página HTML
  "Sesión expirada" para páginas.

### RateLimiter

- Protege el login por pareja email + IP contra la tabla `intentos_login`.
- `demasiadoIntentos`: cuenta los fallos dentro de
  `security.rate_limit.ventana_minutos` (15) y compara con `max_intentos` (5).
- `registrar(email, ip, exito)` persiste cada intento con marca UTC;
  `limpiar(email, ip)` borra los fallos tras un login exitoso.
- Al agotar los intentos, `AuthService` lanza `RateLimitException` (429) con el
  mensaje `Demasiados intentos fallidos. Intente de nuevo en {bloqueo_minutos} minutos.`
  (bloqueo 15 minutos).

### Validator

- `Validator::make(datos, reglas)->fails()/errors()/validated()`. Reglas separadas
  por `|`: `required`, `email`, `min:n` (longitud en strings, valor en numéricos),
  `max:n`, `numeric`, `integer`, `date` (YYYY-MM-DD o YYYY-MM-DD HH:MM:SS),
  `date_format:formato`, `in:a,b,c`, `boolean`, `money` (decimal de 1 a 4 decimales,
  sin comas), `max_bytes:n`, `regex:/patron/`.
- Mensajes de error en español, específicos por campo. `validated()` devuelve SOLO
  los campos declarados, con strings saneados (trim + strip_tags).

### AuditLogger

- `log(accion, entidad, entidadId, estadoAnterior?, estadoNuevo?, metadatos?)` escribe
  en `registro_auditoria` con `usuario_id` de la sesión o el literal `'SISTEMA'`
  cuando no hay sesión.
- Sanea recursivamente las claves listadas en `security.audit.claves_sensibles`
  (comparación insensible a mayúsculas): `password`,
  `password_confirmacion`, `secret`, `token`, `_token`, `codigo_totp`,
  `authorization`, `api_key` se sustituyen por `***`.
- Un estado `null` o vacío se guarda como `'{}'` (objeto JSON vacío, nunca cadena
  vacía ni `[]`).
- NUNCA rompe la operación auditada: cualquier fallo se registra en `error_log` y se
  traga (best-effort).

### ReadOnlyMiddleware

- Rechaza con 403 toda petición de escritura (POST/PUT/DELETE/PATCH) del rol
  INVITADO_AUDITORIA antes de llegar al controlador; mensaje:
  `El Invitado de Auditoría es de solo lectura.`
- Estado actual del cableado: el middleware existe y está probado, pero
  `public/index.php` NO lo registra como global. En la práctica el rol queda
  bloqueado de las escrituras porque las rutas de escritura no lo declaran en
  `roles:`; la excepción actual es `POST /api/promociones/vista-previa`, que sí lo
  admite (operación de solo cálculo, no persiste).

## Eventos de auditoría emitidos

- `LOGIN` y `LOGOUT` (entidad `usuarios`) desde `AuthService`.
- `ACCESO_ESCRITURA` (entidad `ruta`, id `METODO /ruta`) desde `AuditMiddleware`
  cuando se adjunta.
- Cada módulo emite sus propias acciones (ver `docs/modules/*.md` de cada uno).
