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

# Caja (app/Modules/Caja)

Ciclo de vida de la caja: apertura -> gastos -> cierre con conciliación. Fuente:
`app/Modules/Caja/*`.

## Propósito

Controlar la sesión de caja del turno: fondo de apertura en MXN y USD, tipo de
cambio del día, gastos operativos y cierre con efectivo esperado/real por moneda,
tolerancia configurable y autorización de gerencia cuando se excede.

## Tablas (migración 004_caja.sql)

- `cierres_caja` (usuario_id, apertura_mxn, apertura_usd, tipo_cambio_dia,
  total_ventas_efectivo_mxn/usd, total_gastos_mxn, efectivo_esperado_mxn/usd,
  efectivo_real_mxn/usd, diferencia_mxn/usd, notas_cierre, fecha_apertura,
  fecha_cierre NULL mientras la sesión está abierta).
- `gastos_operativos` (cierre_caja_id, usuario_id, descripcion, monto,
  moneda CHECK MXN/USD, fecha_hora).

La sesión activa es la fila de `cierres_caja` con `fecha_cierre IS NULL`
(`CajaRepository::sesionActiva()`), contrato consumido por Ventas y Compras.

## Endpoints

Lectura: ADMIN, GERENTE, CAJERO, INVITADO_AUDITORIA. Escritura: ADMIN, GERENTE,
CAJERO (+CSRF). La tolerancia del cierre exige internamente contraseña de
GERENTE/ADMIN.

| Método | Ruta | Cuerpo |
|---|---|---|
| POST | `/api/caja/apertura` | `{apertura_mxn, apertura_usd, tipo_cambio_dia}` (money) -> 201 |
| GET | `/api/caja/actual` | Sesión activa o `null` |
| GET | `/api/caja/gastos` | Paginado del turno activo |
| POST | `/api/caja/gastos` | `{descripcion, monto, moneda}` -> 201 |
| GET | `/api/caja/resumen` | Totales parciales del turno |
| POST | `/api/caja/cierre` | `{efectivo_real_mxn, efectivo_real_usd, notas?, autorizacion_password?}` |

Validaciones del controller: aperturas y reales `required|money`;
`tipo_cambio_dia` required|money; gasto `descripcion` required|max_bytes:500,
`monto` required|money, `moneda` required|in:MXN,USD; cierre `notas`
max_bytes:2000, `autorizacion_password` max_bytes:200.

## Reglas de negocio

### Apertura

- Solo UNA sesión activa a la vez (409 `Ya existe una caja abierta.`).
- `tipo_cambio_dia` > 0 (422); aperturas >= 0 (422 si negativas).
- En apertura se escriben esperado = real = apertura y diferencia 0 (coherente con
  las columnas NOT NULL; se consolidan al cerrar).
- Auditoría `CAJA_APERTURA` (entidad `CIERRE_CAJA`).

### Gastos

- Exigen sesión abierta (409 `No hay una sesión de caja abierta.`), monto > 0,
  moneda MXN/USD y descripción obligatoria.
- Descuentan del efectivo esperado del turno (en la moneda del gasto).
- Auditoría `CAJA_GASTO` (entidad `GASTO_OPERATIVO`).
- `CajaRepository::insertaGasto` es el contrato que también usa Compras al pagar
  cuentas por pagar.

### Cierre (fórmulas exactas por moneda)

```
efectivo_esperado = apertura + ventas_efectivo - gastos
diferencia        = efectivo_real - efectivo_esperado
```

- `ventas_efectivo` se acumula POR PAGO en su propia moneda (pagos EFECTIVO de
  ventas vinculadas al cierre); `gastos` por moneda.
- El cálculo es PURO: la diferencia negativa (faltante) se permite; cortar a 0
  escondería faltantes.
- Tolerancia: si `ABS(diferencia) > ABS(esperado) x tolerancia/100` en CUALQUIERA
  de las dos monedas (`app.caja.tolerancia_porcentaje`, 1.00 por defecto), el
  cierre exige `autorizacion_password`: la contraseña de un ADMIN o GERENTE
  ACTIVO y no bloqueado (verificación con PasswordHasher en tiempo constante
  recorriendo los candidatos). Sin contraseña válida lanza 403
  (`La diferencia excede la tolerancia; se requiere autorización de gerencia
  (contraseña de un administrador o gerente activo).`).
- No repudio: el sello `Autorizado por {email} ({rol})` se antepone a
  `notas_cierre` y la identidad queda además en `registro_auditoria`.
- El cierre congela los totales (ventas efectivo, gastos, esperados, reales y
  diferencias por moneda) y pone `fecha_cierre`; la respuesta incluye el desglose
  (`desglose.ventas_efectivo_mxn`, `..._usd`, `gastos_mxn`, `gastos_usd`,
  `esperado_mxn`, `esperado_usd`, `diferencia_mxn`, `diferencia_usd`,
  `autorizado_por`).
- Auditoría `CAJA_CIERRE` con estado anterior ABIERTA -> CERRADA, diferencias y
  quién cerró/autorizó.
- Cerrar sin sesión abierta lanza 409 `No hay una sesión de caja abierta para
  cerrar.`

## Eventos de auditoría

`CAJA_APERTURA`, `CAJA_GASTO`, `CAJA_CIERRE` (entidades `CIERRE_CAJA` /
`GASTO_OPERATIVO`).

## Ejemplo de uso (service)

```php
// $service es Cig\Modules\Caja\CajaService resuelto del contenedor.
$service->apertura('5000.00', '100.00', '17.2500', $usuarioCajeroId);
$service->registrarGasto('Compra de hielo', '250.00', 'MXN', $usuarioCajeroId);

$cierre = $service->cierre(
    '5400.00',   // efectivo_real_mxn
    '100.00',    // efectivo_real_usd
    'Turno normal',
    null,        // autorizacion_password (solo si excede tolerancia)
    $usuarioCajeroId
);
// $cierre['desglose']['diferencia_mxn'] === '150.00' (p.ej.)
```
