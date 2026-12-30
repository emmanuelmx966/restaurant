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

# Módulo Pantallas (POS, KDS y Reportes)

## Propósito

Páginas operativas del sistema renderizadas por servidor (PHP + vistas nativas) con
datos vivos por JSON desde los módulos de negocio. `PantallasController` no contiene
lógica de negocio: arma el contexto de render (`titulo`, `usuario` de sesión, `tema`
activo según preferencia del usuario o `config app.tema`) y devuelve el HTML por el
layout `views/layouts/base.php`. Toda la interacción vive en un archivo JS por página
(vanilla, sin frameworks) contra los contratos de `docs/DEVELOPMENT.md`.

## Rutas

| Ruta | Método | Roles | Vista |
|---|---|---|---|
| `/pos` | GET | ADMIN, GERENTE, CAJERO | `views/pages/pos.php` |
| `/kds` | GET | ADMIN, GERENTE, CAJERO, COCINA | `views/pages/kds.php` |
| `/reportes` | GET | ADMIN, GERENTE, CAJERO, INVITADO_AUDITORIA | `views/pages/reportes.php` |

Middleware: `auth` + `roles:...` (idéntico al resto del sistema). El módulo solo
expone páginas HTML; no define endpoints `/api`.

## APIs que consume cada pantalla

### POS (`public/assets/js/pos.js`)

| Endpoint | Uso |
|---|---|
| `GET /api/pos/catalogo` | Catálogo (productos, variantes, grupos/modificadores, promociones, moneda base, IVA, caja abierta, tipo de cambio) — contrato §12 |
| `POST /api/promociones/vista-previa` | Descuento real del backend al elegir promoción; si no aplica se deselecciona |
| `GET /api/clientes?buscar=&pagina=1` | Buscador de cliente (chips de resultados) |
| `GET /api/mesas` | Selector de mesa agrupado por zonas |
| `POST /api/ventas` | Registro de la venta (cuerpo §12; respuesta 201 alimenta el recibo) |

### KDS (`public/assets/js/kds.js`)

| Endpoint | Uso |
|---|---|
| `GET /api/pedidos?por_pagina=100` | Pedidos activos; la UI reparte por estado en columnas |
| `POST /api/pedidos/{id}/transicion` | Transiciones `EN_PREPARACION`, `LISTO_PARA_RECOGER`, `EN_CAMINO` (solo DOMICILIO), `ENTREGADO` |

### Reportes (`public/assets/js/reportes.js`)

| Endpoint | Uso |
|---|---|
| `GET /api/reportes/tipos` | Catálogo de tipos (parámetros dinámicos y formatos por tipo) |
| `POST /api/reportes` | Generación `{tipo, formato, parametros}` (solo ADMIN/GERENTE) |
| `GET /api/reportes?pagina=&por_pagina=&tipo=` | Historial paginado |
| `GET /api/reportes/{id}` | Detalle (modal con parámetros y hash completo) |
| `GET /api/reportes/{id}/descargar` | Descarga blob; hash de integridad de la cabecera `X-Integrity-SHA256` |

## Reglas de UI

### POS

- Dos paneles (catálogo 2fr / orden 1fr); en pantallas menores a 900px se apilan con
  pestañas Catálogo / Orden.
- **Aritmética preliminar en centavos enteros** (int en JS, sin flotantes): subtotal =
  Σ precio_unitario × cantidad; descuento = el que devuelve la vista previa del
  backend; IVA = incluido ? base × tasa/(100+tasa) : base × tasa/100; total (con
  propina) siempre visible con el texto "Cálculo preliminar; el importe final lo
  valida el servidor." El servidor recalcula todo al registrar la venta.
- Producto con variantes o grupos abre modal de configuración: variante (radio, primera
  preseleccionada), grupo con `max_seleccion` 1 → radio, si no checkboxes con tope
  (los no marcados se deshabilitan al llegar al máximo), grupos obligatorios marcados
  y validados al agregar, cantidad y notas. Producto simple se agrega directo.
- Promoción: el descuento mostrado siempre es el del backend (vista previa); si
  responde `aplica: false` se muestra "No aplica a estos productos" y se deselecciona.
- Cobro: hasta 3 pagos (EFECTIVO/TARJETA/TRANSFERENCIA, MXN/USD). La suma convertida
  con el `tipo_cambio_dia` del catálogo (unidades enteras de 4 decimales) debe cuadrar
  exactamente con el total con propina; se muestra faltante/sobrante en vivo y el
  botón Confirmar se habilita solo cuando cuadra. Código de autorización obligatorio
  en TARJETA y folio en TRANSFERENCIA (misma regla del backend).
- Recibo: modal grande con desglose (subtotal, descuento con etiqueta de promoción,
  IVA, propina, total), pagos con cambios, cambio total, puntos ganados (si hay
  cliente) y `pedido_id`. "Imprimir" agrega `body.imprimiendo-recibo` y lanza
  `window.print()`: el CSS de la página oculta el resto y deja solo el recibo
  (envuelto en `.solo-impresion`). "Nueva venta" limpia todo el estado.
- Errores: 422 muestra el detalle del backend dentro del modal de cobro; 409 de caja
  muestra el banner "Caja cerrada" con enlace a `/caja` y deshabilita Cobrar (también
  al cargar si `caja_abierta` es false).
- Teclado: Enter en el buscador agrega el primer resultado; Escape cierra modales
  (lo gestiona `app.js`). Totales con `aria-live`.

### KDS

- Columnas por estado: Por preparar, Preparando, Listo y En camino (esta última solo
  se muestra si hay pedidos a DOMICILIO activos; `EN_CAMINO` solo procede de
  DOMICILIO por regla del service).
- Tarjeta: `#numero_pedido`, insignia de canal (POS/WHATSAPP/TELEFONO/OTRO),
  modalidad, hora programada con insignia RETRASADO (roja) cuando ya venció, hora de
  creado, items (cantidad × nombre con notas en rojo), instrucciones especiales y
  minutos transcurridos.
- Botones según estado y rol: COCINA solo ve "Comenzar" y "Marcar listo" (regla del
  `PedidosService`); ADMIN/GERENTE/CAJERO además ven "En camino" (solo DOMICILIO) y
  "Entregado".
- Auto-refresco cada 15 s (constante `INTERVALO_REFRESCO_MS`, intervalo de UI) con
  indicador discreto "Actualizado HH:MM:SS", botón "Actualizar ahora" y refresco
  inmediato al volver a la pestaña (`visibilitychange`). Contador de minutos cada
  30 s sin consulta HTTP. Sin sonidos ni animaciones; `prefers-reduced-motion` lo
  cubre `app.css`.
- Filtro por canal (chips, client-side).

### Reportes

- Tarjeta "Generar reporte" visible solo para ADMIN/GERENTE (matriz §4: CAJERO e
  INVITADO_AUDITORIA son solo lectura). Los parámetros del tipo se renderizan
  dinámicamente según su `tipo` (`date` → input date, `integer` → number con
  defecto, `string` → texto) y los formatos se limitan a los que admite el tipo.
- Historial: tabla con fecha, tipo, formato, estado (insignia COMPLETADO verde /
  FALLIDO rojo / otros gris), hash recortado a 16 caracteres (title con el hash
  completo) y acciones. Descarga solo para COMPLETADOS (blob + nombre desde
  `Content-Disposition`; el hash de `X-Integrity-SHA256` se muestra en un toast
  informativo). Detalle en modal con parámetros y hash completo. Filtro por tipo y
  paginación simple (Anterior/Siguiente con ventana de 5 páginas).

## Archivos

| Archivo | Contenido |
|---|---|
| `app/Modules/Pantallas/PantallasController.php` | Controlador de páginas (`pos`, `kds`, `reportes`) |
| `app/Modules/Pantallas/routes.php` | GET `/pos`, `/kds`, `/reportes` con roles |
| `app/Modules/Pantallas/bindings.php` | Registro en el contenedor (View, SessionManager, Config) |
| `views/pages/pos.php` | Página del POS (paneles, modales de configuración/cobro/recibo, CSS de página e impresión) |
| `views/pages/kds.php` | Página del KDS (columnas por estado, filtros de canal) |
| `views/pages/reportes.php` | Página de reportes (generación + historial + modal de detalle) |
| `public/assets/js/pos.js` | Lógica del POS (carrito, totales en centavos, promociones, cobro, recibo) |
| `public/assets/js/kds.js` | Lógica del KDS (carga por estado, transiciones, temporizadores) |
| `public/assets/js/reportes.js` | Lógica de reportes (tipos dinámicos, generación, historial, descarga) |
