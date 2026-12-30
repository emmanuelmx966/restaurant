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

# Guía de Migración desde el sistema anterior (NestJS/React/Prisma)

Guía para pasar del sistema anterior (NestJS 10 + Prisma ORM + PostgreSQL 16 +
React 18 + Docker) al esquema actual en PHP nativo. Fuente de verdad del esquema
nuevo: `database/migrations/*.sql` (14 archivos, 54 tablas).

## 1. Mapa de cambios de esquema (las 7 decisiones del TASK-REGISTRY)

1. **Rol renombrado**: `AUDITOR_EXTERNO` pasa a llamarse `INVITADO_AUDITORIA`
   (solo lectura total; sin empleado asociado).
2. **Comandas consolidadas en pedidos**: los modelos `Comanda`, `ItemComanda` y
   `EstacionTrabajo` NO se portan; el KDS consume `pedidos` por estado.
3. **Nuevas tablas**: `mfa_config`, `user_mfa`, `intentos_login`, `migrations_log`
   y `almacenes`.
4. **Desglose IVA en ventas**: `ventas` agrega `monto_subtotal`,
   `monto_descuento` y `monto_iva` (desglose fiscal por venta;
   `monto_subtotal` se persiste neto de descuento).
5. **Preferencias y trazabilidad de inventario**: `usuarios` agrega `tema`;
   `movimientos_inventario` agrega `almacen_id`, `almacen_destino_id` y el par
   `referencia_tipo`/`referencia_id` (sustituye la columna `referencia`).
6. **Dashboard/Metrica eliminados**: los KPIs se calculan en vivo; los modelos
   `Dashboard` y `Metrica` no se portan.
7. **MFA a tabla propia cifrada**: las columnas `mfaSecret`/`mfaEnabled` de
   `Usuario` migran a `user_mfa` con `secreto_cifrado` AES-256-GCM (clave
   `APP_KEY`) y `mfa_config` para la política por rol.

Ajustes adicionales documentados en las migraciones: `registro_auditoria` sin FK
de `usuario_id` (auditoría inmutable; acciones del literal 'SISTEMA'),
`recepciones_mercancia.items` pasa de binario a TEXT (JSON),
`cuentas_por_pagar.gasto_operativo_id` sin FK (referencia lógica, igual que en
el esquema anterior), y `productos.nombre` sin UNIQUE en BD (la unicidad la
valida el servicio).

## 2. Renombrado de tablas: modelo Prisma (camelCase) -> tabla SQL (snake_case)

Las 54 tablas del esquema nuevo, por migración:

| Migración | Modelo Prisma anterior | Tabla SQL actual |
| --- | --- | --- |
| 001_identidad | Puesto | puestos |
| 001_identidad | Departamento | departamentos |
| 001_identidad | Empleado | empleados |
| 001_identidad | Usuario | usuarios |
| 001_identidad | (nueva) | intentos_login |
| 001_identidad | (nueva) | mfa_config |
| 001_identidad | (nueva) | user_mfa |
| 002_sistema | Configuracion | configuracion |
| 002_sistema | (nueva) | migrations_log |
| 003_catalogo | Categoria | categorias |
| 003_catalogo | Producto | productos |
| 003_catalogo | Variante | variantes |
| 003_catalogo | GrupoModificador | grupos_modificador |
| 003_catalogo | Modificador | modificadores |
| 003_catalogo | Receta | recetas |
| 003_catalogo | IngredienteReceta | ingredientes_receta |
| 004_caja | CierreCaja | cierres_caja |
| 004_caja | GastoOperativo | gastos_operativos |
| 005_ventas | Venta | ventas |
| 005_ventas | ItemVenta | items_venta |
| 005_ventas | ModificadorAplicadoVenta | modificadores_aplicados_venta |
| 005_ventas | PagoVenta | pagos_venta |
| 005_ventas | DescuentoAplicado | descuentos_aplicados |
| 006_auditoria | RegistroAuditoria | registro_auditoria |
| 007_mesas | ZonaMesa | zonas_mesa |
| 007_mesas | Mesa | mesas |
| 007_mesas | Reserva | reservas |
| 007_mesas | ReservaMesa | reserva_mesa |
| 007_mesas | Comensal | comensales |
| 008_clientes | Cliente | clientes |
| 008_clientes | HistorialCliente | historial_clientes |
| 008_clientes | ProgramaLealtad | programas_lealtad |
| 008_clientes | Recompensa | recompensas |
| 008_clientes | RecompensaRedimida | recompensas_redimidas |
| 009_turnos | Turno | turnos |
| 009_turnos | Asistencia | asistencias |
| 009_turnos | Propina | propinas |
| 009_turnos | ConfiguracionPropinas | configuracion_propinas |
| 010_compras | Proveedor | proveedores |
| 010_compras | OrdenCompra | ordenes_compra |
| 010_compras | ItemOrdenCompra | items_orden_compra |
| 010_compras | RecepcionMercancia | recepciones_mercancia |
| 010_compras | CuentaPorPagar | cuentas_por_pagar |
| 011_inventario | (nueva) | almacenes |
| 011_inventario | MovimientoInventario | movimientos_inventario |
| 011_inventario | Merma | mermas |
| 011_inventario | TransferenciaInventario | transferencias_inventario |
| 011_inventario | AjusteInventario | ajustes_inventario |
| 012_promociones | Promocion | promociones |
| 012_promociones | ReglaPromocion | reglas_promocion |
| 013_pedidos | Pedido | pedidos |
| 013_pedidos | ItemPedido | items_pedido |
| 013_pedidos | IntegracionDelivery | integraciones_delivery |
| 014_reportes | Reporte | reportes |

Modelos del esquema anterior SIN tabla en el nuevo: `Comanda`, `ItemComanda`,
`EstacionTrabajo` (consolidados en pedidos) y `Dashboard`, `Metrica`
(eliminados). En columnas, el cambio general es camelCase -> snake_case (p. ej.
`numeroVenta` -> `numero_venta`, `precioUnitarioCongelado` ->
`precio_unitario_congelado`, `codigoAutorizacion` -> `codigo_autorizacion`).

## 3. Cambios de API

- **Autenticación**: de JWT Bearer (`POST /api/auth/login` devolvía token) a
  **sesión PHP con cookie** (`CIGSESSID`); el login actual (`POST /api/auth/login`)
  abre sesión y devuelve el usuario. Toda escritura exige token CSRF (campo
  `_token` o cabecera `X-CSRF-Token`; rechazo 419).
- **Referencia completa de los endpoints actuales**: `docs/api.md`.
- Montos SIEMPRE como strings decimales (Money/BCMath), igual que en el sistema
  anterior (Decimal), pero con validación de 1 a 4 decimales.
- Errores HTTP estandarizados: 401/403/404/405/409/422 (con
  `detalles.errors`)/429/500; el sistema anterior traducía errores Prisma a 400.

## 4. Migración de DATOS (PostgreSQL viejo -> esquema nuevo)

Aplique las 14 migraciones en orden alfabético (ver `docs/INSTALLATION.md`) y
cargue los datos respetando el orden de dependencias FK:

1. **Identidad**: `puestos`, `departamentos`, `empleados`, `usuarios` (mapear el
   rol `AUDITOR_EXTERNO` -> `INVITADO_AUDITORIA`; generar `id` VARCHAR(24) hex
   nuevo para cada fila o reutilizar los cuid de 24+ caracteres truncando NO —
   los ids del sistema nuevo son de 24 caracteres hexadecimales generados por la
   app: se recomienda id nuevo + tabla de mapeo). Los datos MFA NO se portan:
   los usuarios reactivan TOTP desde `/perfil`.
2. **Sistema**: `configuracion` (clave-valor).
3. **Catálogo**: `categorias`, `productos`, `variantes`, `grupos_modificador`,
   `modificadores`, `recetas`, `ingredientes_receta`.
4. **Caja**: `cierres_caja`, `gastos_operativos`.
5. **Ventas**: `ventas` (calcular `monto_subtotal` neto de descuento,
   `monto_descuento` y `monto_iva` si vienen sin desglose), `items_venta`,
   `modificadores_aplicados_venta`, `pagos_venta`, `descuentos_aplicados`.
6. **Auditoría**: `registro_auditoria`.
7. **Mesas**: `zonas_mesa`, `mesas`, `reservas`, `reserva_mesa`, `comensales`.
8. **Clientes**: `clientes`, `historial_clientes`, `programas_lealtad`,
   `recompensas`, `recompensas_redimidas`.
9. **Turnos**: `turnos`, `asistencias`, `propinas`, `configuracion_propinas`.
10. **Compras**: `proveedores`, `ordenes_compra`, `items_orden_compra`,
    `recepciones_mercancia`, `cuentas_por_pagar`.
11. **Inventario**: `almacenes` (crear el principal antes de los movimientos),
    `movimientos_inventario` (repartir la vieja columna `referencia` en
    `referencia_tipo`/`referencia_id`; asignar `almacen_id` al principal),
    `mermas`, `transferencias_inventario`, `ajustes_inventario`.
12. **Promociones**: `promociones`, `reglas_promocion`.
13. **Pedidos**: `pedidos` (las comandas viejas NO se portan), `items_pedido`,
    `integraciones_delivery`.
14. **Reportes**: `reportes`.

Script SQL de ejemplo para usuarios (nota CRÍTICA sobre contraseñas abajo):

```sql
-- PostgreSQL viejo (origen) -> MySQL/PostgreSQL nuevo (destino)
INSERT INTO puestos (id, nombre, descripcion, nivel, activo)
SELECT 'nuevo_id_puesto_' || p.id, p.nombre, p.descripcion, p.nivel, p.activo
FROM prisma."Puesto" p;

-- usuarios: rol AUDITOR_EXTERNO -> INVITADO_AUDITORIA
INSERT INTO usuarios (id, email, password_hash, nombre_completo, rol, activo,
                      empleado_id, bloqueado, motivo_bloqueo, tema)
SELECT 'nuevo_id_usuario_' || u.id, u.email, u.passwordHash, u.nombreCompleto,
       CASE u.rol WHEN 'AUDITOR_EXTERNO' THEN 'INVITADO_AUDITORIA' ELSE u.rol::text END,
       u.activo, 'nuevo_id_empleado_' || u."empleadoId", u.bloqueado,
       u."motivoBloqueo", 'theme-light'
FROM prisma."Usuario" u;
```

### CRÍTICA: hashes de contraseña bcrypt y re-hash progresivo

Los `passwordHash` del sistema anterior son **bcrypt**, y el `PasswordHasher` del
sistema nuevo verifica con `password_verify` nativo: **los hashes bcrypt viejos
siguen autenticando sin cambios**. Puede migrarlos tal cual.

El sistema nuevo hashea con **Argon2id** (`PASSWORD_ALGO`), así que aplique un
**re-hash progresivo**: al primer login exitoso, `PasswordHasher::needsRehash`
devuelve `true` para esos hashes; re-hashee la contraseña presentada con
`PasswordHasher::hash` y actualice `usuarios.password_hash`. (Verificación real
en `app/Security/PasswordHasher.php`: `verify()` es `password_verify` sin
política, y `needsRehash()` usa `password_needs_rehash` contra el algoritmo
activo.)

## 5. Breaking changes

- Autenticación por sesión + CSRF: los clientes API que usaban `Authorization:
  Bearer` dejan de funcionar; hay que mantener la cookie de sesión y el token
  CSRF en las escrituras.
- Rol renombrado `AUDITOR_EXTERNO` -> `INVITADO_AUDITORIA` (CHECK de la tabla y
  middleware).
- Endpoints de comandas eliminados; el flujo de cocina pasa por
  `POST /api/pedidos/{id}/transicion`.
- Tablas/respuestas en snake_case (antes camelCase en JSON de Prisma).
- `ventas` exige el desglose `monto_subtotal`/`monto_descuento`/`monto_iva`
  (NOT NULL en el esquema nuevo).
- `movimientos_inventario.referencia` desaparece: usar `referencia_tipo` +
  `referencia_id`, y `almacen_id`/`almacen_destino_id`.
- MFA: los secretos TOTP NO se migran (quedan cifrados con la `APP_KEY` nueva en
  `user_mfa`); cada usuario vuelve a activar MFA desde `/perfil`.
- Sin Docker ni TLS terminado en Nginx del contenedor: el despliegue es PHP-FPM
  + servidor web directo (ver `docs/INSTALLATION.md`).
- La anulación de ventas sigue prohibida en caja cerrada y ahora restaura
  inventario por referencia (`VENTA`) y puntos con clamp a 0.

---
*Para soporte o consultas legales, contactar a: caballeroemanuel966@gmail.com*
