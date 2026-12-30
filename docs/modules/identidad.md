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

# Identidad y Autenticación (app/Auth + app/Modules/Identidad)

Login/logout de sesión, API de autenticación, perfil propio (tema y MFA). Fuente:
`app/Auth/{AuthService,AuthController,PerfilController}.php` y
`app/Modules/Identidad/routes.php`.

## Propósito

Autenticar usuarios por sesión PHP (no hay tokens bearer), exponer la sesión a la API
JSON y permitir a cada usuario gestionar su tema visual y su MFA TOTP.

## Tablas

`usuarios` (lectura/escritura de sesión, `ultimo_acceso`, `tema`), `user_mfa`,
`mfa_config`, `intentos_login` (vía RateLimiter), `registro_auditoria`.

## Endpoints

| Método | Ruta | Autenticación | Roles |
|---|---|---|---|
| GET | `/login` | Pública | - |
| POST | `/login` | Pública + CSRF | - |
| POST | `/logout` | Sesión | Todos |
| POST | `/api/auth/login` | Pública + CSRF | - |
| POST | `/api/auth/logout` | Sesión | Todos |
| GET | `/api/auth/me` | Sesión | Todos |
| GET | `/perfil` | Sesión | Todos |
| POST | `/perfil/tema` | Sesión + CSRF | ADMIN, GERENTE, CAJERO, COCINA |
| GET | `/perfil/mfa/setup` | Sesión | ADMIN, GERENTE, CAJERO, COCINA |
| POST | `/perfil/mfa/activar` | Sesión + CSRF | ADMIN, GERENTE, CAJERO, COCINA |
| POST | `/perfil/mfa/desactivar` | Sesión + CSRF | ADMIN, GERENTE, CAJERO, COCINA |

Nota: las rutas de perfil excluyen a INVITADO_AUDITORIA del parámetro `roles:`; ese
rol es de solo lectura total y no puede cambiar su propio perfil.

## Reglas de negocio

### Login (`AuthService::attempt`)

Orden exacto de validaciones:

1. Rate limit por email + IP: si hay 5 o más fallos en la ventana de 15 minutos,
   lanza 429 con `Demasiados intentos fallidos. Intente de nuevo en 15 minutos.`
2. Credenciales: busca el usuario por email y verifica el hash con
   `PasswordHasher::verify`. Si el email no existe o la contraseña no verifica,
   registra el intento fallido y lanza 401 `Credenciales inválidas.` (mensaje
   genérico: no revela si el email existe).
3. Cuenta bloqueada: 403 `La cuenta está bloqueada. Contacte al administrador.`
4. Cuenta inactiva: 403 `La cuenta está inactiva.`
5. MFA: si el usuario tiene MFA activo:
   - Sin `codigo_totp` en la petición: 401 con `detalles.mfa_requerido = true`
     (NO cuenta como intento fallido; la UI vuelve a pedir el código).
   - Código presente pero inválido: registra intento fallido y lanza 401
     `Código MFA inválido.`
6. Éxito: limpia los intentos fallidos, abre sesión (regeneración de ID), marca
   `ultimo_acceso` en UTC y audita `LOGIN` con ip y user_agent.

El usuario devuelto/almacenado en sesión NUNCA incluye `password_hash`.

### Cuerpo de login (idéntico en HTML y API)

`email` (required|email), `password` (required|min:8|max_bytes:72),
`codigo_totp` (opcional, max:12).

### Perfil propio

- `POST /perfil/tema {tema}`: valida contra `themes.disponibles`
  (`theme-light`, `theme-dark`, `theme-corporate`) y persiste en `usuarios.tema`
  y en la sesión. Respuesta JSON `{"data": {"tema": "..."}}` o flash+redirect si
  es formulario.
- `GET /perfil/mfa/setup`: genera secreto pendiente (cifrado en `user_mfa` con
  `activo=false`) y devuelve `{"data": {"secreto": "BASE32...", "uri": "otpauth://..."}}`.
  La página `/perfil` muestra el QR de la URI.
- `POST /perfil/mfa/activar {codigo_totp}`: verifica el código de 6 dígitos contra
  el secreto pendiente; 200 `{"data": {"activado": true}}` o 422.
- `POST /perfil/mfa/desactivar {codigo_totp, password}`: rechaza con 403
  (`El rol de este usuario exige MFA obligatorio; no puede desactivarlo.`) si la
  política `mfa_config` exige MFA para el rol; exige el TOTP activo Y la contraseña
  actual verificada contra BD; borra la fila `user_mfa`.

## Eventos de auditoría

- `LOGIN` (entidad `usuarios`, metadatos ip/user_agent).
- `LOGOUT` (entidad `usuarios`).
