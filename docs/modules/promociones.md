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

# Promociones (app/Modules/Promociones)

Motor de descuentos con tres tipos y reglas en AND. Fuente:
`app/Modules/Promociones/*`.

## Propósito

Definir promociones vigentes aplicables a los items de una venta, calcular el
descuento con fórmulas exactas (Money/BCMath) y proveerlo a Ventas/POS mediante los
contratos de la sección 7.

## Tablas (migración 012_promociones.sql)

- `promociones` (nombre UNIQUE, descripcion, tipo CHECK PORCENTAJE/MONTO_FIJO/NXD,
  valor DECIMAL(10,2), fecha_inicio, fecha_fin, estado CHECK
  ACTIVA/INACTIVA/VENCIDA, activo).
- `reglas_promocion` (promocion_id FK CASCADE, tipo CHECK
  PRODUCTO/CATEGORIA/DIA_SEMANA/HORARIO, valor_id, valor, activo).

## Endpoints

Lectura: ADMIN, GERENTE, CAJERO, INVITADO_AUDITORIA. Escritura: ADMIN, GERENTE
(+CSRF).

| Método | Ruta | Notas |
|---|---|---|
| GET | `/api/promociones` | Listado con reglas y etiqueta; marca VENCIDAS |
| POST | `/api/promociones` | `{nombre, tipo, valor, fecha_inicio, fecha_fin, descripcion?, reglas?}` |
| GET | `/api/promociones/{id}` | Con reglas y etiqueta |
| PUT | `/api/promociones/{id}` | Parcial |
| DELETE | `/api/promociones/{id}` | Baja lógica |
| POST | `/api/promociones/vista-previa` | `{promocion_id, items}`; lectura (admite CAJERO e INVITADO_AUDITORIA) + CSRF |

Validación: `nombre` obligatorio y único (409 `Ya existe una promoción con ese
nombre.`); `tipo` en PORCENTAJE/MONTO_FIJO/NXD; `valor` Money > 0 (con PORCENTAJE
entre 1 y 100); fechas `fecha_inicio < fecha_fin` (una fecha `YYYY-MM-DD` se
normaliza a 00:00:00 / 23:59:59 para cubrir el día completo).

## Reglas de promoción (todas deben cumplirse: AND; las inactivas se ignoran)

- PRODUCTO (`valor_id` = id de producto): aplica si ALGÚN item es ese producto.
- CATEGORIA (`valor_id` = id de categoría): aplica si algún item pertenece a esa
  categoría (si el item no trae `categoria_id` se resuelve con
  `CatalogoRepository::findActivo`).
- DIA_SEMANA (`valor` '1'..'7', ISO-8601: 1 = Lunes ... 7 = Domingo): aplica si el
  día del instante evaluado coincide.
- HORARIO (`valor` 'HH:MM-HH:MM', ambos extremos incluidos): aplica si la hora
  está en el rango; soporta cruce de medianoche ('22:00-02:00').

Una promoción es aplicable cuando: `activo = 1`, `estado = ACTIVA`,
`fecha_inicio <= ahora <= fecha_fin` y TODAS sus reglas activas se cumplen.

## Fórmulas EXACTAS de cálculo (descuentoPorTipo)

La base elegible son los items que cumplen las reglas PRODUCTO/CATEGORIA de la
promoción (sin reglas de producto/categoría, todos los items son elegibles).

- PORCENTAJE: `descuento = suma_subtotales_elegibles x (valor / 100)` con
  `Money::percentage` (100.00 con 10% -> 10.00).
- MONTO_FIJO: `descuento = min(valor, suma_subtotales_elegibles)` — el descuento
  JAMÁS excede la base (tope de seguridad).
- NXD (N unidades, pagas N-1; valor '2' = 2x1): por cada grupo de N unidades del
  MISMO producto+variante (la cantidad se acumula entre líneas), una unidad es
  gratis: `descuento = SUMA(floor(cantidad_grupo / N) x precio_unitario)`. N < 2
  produce descuento 0.

El subtotal de cada item se CALCULA con Money (`precio_unitario x cantidad`). Si el
descuento resulta 0 o negativo, `calcularDescuento` devuelve `null` (la promoción
no aplica).

## Etiquetas legibles (etiqueta())

- PORCENTAJE: `{valor}% de descuento`
- MONTO_FIJO: `${valor} de descuento` (formateado con Money)
- NXD: `{N}x{N-1} en productos elegibles` (valor '2' => `2x1`)

## Otras reglas

- Estado VENCIDA calculado por el sistema: al listar, toda ACTIVA con fecha_fin
  pasada se marca VENCIDA y queda de solo lectura.
- Vista previa (`POST /api/promociones/vista-previa`): calcula el descuento de
  `{promocion_id, items:[{producto_id, cantidad, precio_unitario, variante_id?,
  categoria_id?}]}` SIN registrar venta; devuelve `{aplica, monto, etiqueta,
  promocion}`.
- La política de Ventas es cerrada: si la promoción no aplica a los productos del
  ticket, la venta se rechaza (422) en vez de descontar en silencio.

## Contratos públicos (sección 7)

```php
// PromocionesService
aplicables(array $items, ?DateTimeImmutable $ahora = null): array
calcularDescuento(array $items, array $promocion, ?DateTimeImmutable $ahora = null): ?array
    // ['monto' => Money-string, 'etiqueta' => string] o null
etiqueta(array $promocion): string
```

## Eventos de auditoría

`PROMOCION_CREADA`, `PROMOCION_ACTUALIZADA`, `PROMOCION_ELIMINADA` (entidad
`PROMOCION`).

## Ejemplo de uso (service)

```php
// $service es Cig\Modules\Promociones\PromocionesService resuelto del contenedor.
$promocionId = $service->crear([
    'nombre' => '2x1 en hamburguesas',
    'tipo' => 'NXD',
    'valor' => '2',
    'fecha_inicio' => '2026-12-01',
    'fecha_fin' => '2026-12-31',
    'reglas' => [
        ['tipo' => 'PRODUCTO', 'valor_id' => $hamburguesaId, 'valor' => $hamburguesaId],
    ],
]);

$items = [
    ['producto_id' => $hamburguesaId, 'cantidad' => 3,
     'precio_unitario' => '95.00', 'variante_id' => null],
];
$calculo = $service->calcularDescuento($items, $service->detalle($promocionId));
// $calculo['monto'] === '95.00' (floor(3/2)=1 unidad gratis), etiqueta '2x1 en productos elegibles'
```
