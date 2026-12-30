<?php
/**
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
 */

declare(strict_types=1);

namespace Cig\Modules\Promociones;

use Cig\Core\Config;
use Cig\Core\ConflictException;
use Cig\Core\Database\DatabaseInterface;
use Cig\Core\Money;
use Cig\Core\NotFoundException;
use Cig\Core\ValidationException;
use Cig\Security\AuditLogger;
use DateTimeImmutable;
use InvalidArgumentException;
use Throwable;
use function Cig\Core\now_utc;

/**
 * Servicio del modulo Promociones. PRODUCTOR de los contratos de la seccion
 * 7 de DEVELOPMENT.md consumidos por Ventas/POS:
 *
 * - aplicables(array $items, ?DateTimeImmutable $ahora = null): array
 * - calcularDescuento(array $items, array $promocion, ?DateTimeImmutable $ahora = null): ?array
 *   con la forma ['monto' => Money-string, 'etiqueta' => string]
 * - etiqueta(array $promocion): string
 *
 * CONTRATO DE ITEMS (ambos metodos): cada item es
 * ['producto_id' => string, 'cantidad' => int > 0,
 *  'precio_unitario' => Money-string, 'categoria_id' => ?string,
 *  'variante_id' => ?string].
 * El subtotal se CALCULA con Money (precio x cantidad); si el item no trae
 * categoria_id se resuelve con CatalogoRepository::findActivo (si el
 * producto no existe, la categoria queda null y el item solo aplica a reglas
 * PRODUCTO, nunca CATEGORIA).
 *
 * Reglas de promocion (todas deben cumplirse, AND; las inactivas se ignoran):
 * - PRODUCTO (valor_id = id de producto): aplica si ALGUN item es ese producto.
 * - CATEGORIA (valor_id = id de categoria): aplica si algun item pertenece a
 *   esa categoria.
 * - DIA_SEMANA (valor '1'..'7', ISO-8601: 1 = Lunes ... 7 = Domingo): aplica
 *   si el dia de $ahora coincide.
 * - HORARIO (valor 'HH:MM-HH:MM', ambas incluidas): aplica si la hora de
 *   $ahora esta en el rango; soporta cruce de medianoche ('22:00-02:00').
 *
 * Tipos de descuento:
 * - PORCENTAJE: base elegible x (valor / 100) con Money::percentage.
 * - MONTO_FIJO: Money::fromString(valor) topeado a la base (nunca la excede).
 * - NXD (N por X: 'N unidades, pagas N-1'; valor '2' = 2x1): por cada grupo
 *   de N unidades del MISMO producto+variante, una unidad es gratis por cada
 *   N; el descuento es la suma (floor(cantidad / N) x precio unitario).
 *
 * El estado VENCIDA lo calcula el sistema: al listar, toda ACTIVA con
 * fecha_fin pasada se marca VENCIDA (y queda de solo lectura).
 */
final class PromocionesService
{
    /** Tipos de promocion admitidos (CHECK de la migracion 012). */
    private const TIPOS_PROMOCION = ['PORCENTAJE', 'MONTO_FIJO', 'NXD'];

    /** Tipos de regla admitidos (CHECK de la migracion 012). */
    private const TIPOS_REGLA = ['PRODUCTO', 'CATEGORIA', 'DIA_SEMANA', 'HORARIO'];

    public function __construct(
        private readonly DatabaseInterface $db,
        private readonly PromocionesRepository $promociones,
        private $catalogo,
        private readonly AuditLogger $auditor
    ) {
    }

    // ------------------------------------------------------------------
    // Contratos de la seccion 7 (consumidos por Ventas/POS)
    // ------------------------------------------------------------------

    /**
     * Promociones activas y vigentes para los items en el instante $ahora:
     * activo = 1, estado = ACTIVA, fecha_inicio <= ahora <= fecha_fin y
     * TODAS sus reglas activas cumplidas (AND). Cada promocion devuelta
     * incluye sus reglas activas y su etiqueta legible.
     *
     * @param array<int, array<string, mixed>> $items
     * @return array<int, array<string, mixed>>
     */
    public function aplicables(array $items, ?DateTimeImmutable $ahora = null): array
    {
        $ahora ??= new DateTimeImmutable('now');
        $items = $this->normalizarItems($items);
        $categorias = $this->resolverCategorias($items);
        $momento = $ahora->format('Y-m-d H:i:s');

        $aplicables = [];
        foreach ($this->promociones->activas() as $promocion) {
            if ((string) $promocion['fecha_inicio'] > $momento || (string) $promocion['fecha_fin'] < $momento) {
                continue;
            }
            $reglas = array_values(array_filter(
                $this->promociones->reglasDe((string) $promocion['id']),
                static fn (array $r): bool => self::esActivo($r['activo'] ?? 0)
            ));

            if (!$this->reglasCumplen($reglas, $items, $categorias, $ahora)) {
                continue;
            }

            $promocion['reglas'] = $reglas;
            $promocion['etiqueta'] = $this->etiqueta($promocion);
            $aplicables[] = $promocion;
        }

        return $aplicables;
    }

    /**
     * Descuento de UNA promocion sobre los items.
     *
     * Las reglas PRODUCTO/CATEGORIA se reevaluan por ITEM para determinar la
     * base elegible; DIA_SEMANA/HORARIO ya fueron validadas por aplicables()
     * y NO se reevaluan aqui (contrato de la seccion 7), por lo que este
     * metodo es util tambien para vista previa en cualquier horario.
     *
     * Devuelve null si el descuento calculado es 0.00 (la promocion no aplica
     * a estos items); si aplica: ['monto' => Money-string, 'etiqueta' => string].
     *
     * @param array<int, array<string, mixed>> $items
     * @param array<string, mixed> $promocion
     * @return array{monto: string, etiqueta: string}|null
     */
    public function calcularDescuento(array $items, array $promocion, ?DateTimeImmutable $ahora = null): ?array
    {
        $items = $this->normalizarItems($items);
        $reglas = $promocion['reglas'] ?? $this->promociones->reglasDe((string) $promocion['id']);
        $reglas = array_values(array_filter(
            is_array($reglas) ? $reglas : [],
            static fn (array $r): bool => self::esActivo($r['activo'] ?? 0)
        ));

        $categorias = $this->resolverCategorias($items);
        $elegibles = [];
        foreach ($items as $item) {
            if ($this->itemCumpleReglasDeProducto($item, $categorias, $reglas)) {
                $elegibles[] = $item;
            }
        }
        if ($elegibles === []) {
            return null;
        }

        $descuento = $this->descuentoPorTipo($elegibles, $promocion);
        if ($descuento->isZero() || $descuento->isNegative()) {
            return null;
        }

        return ['monto' => $descuento->amount(), 'etiqueta' => $this->etiqueta($promocion)];
    }

    /**
     * Etiqueta legible de la promocion (sin fechas, KISS):
     * - PORCENTAJE: '{valor}% de descuento'
     * - MONTO_FIJO: '${valor} de descuento'
     * - NXD: '{N}x{N-1} en productos elegibles' (valor '2' => '2x1')
     *
     * @param array<string, mixed> $promocion
     */
    public function etiqueta(array $promocion): string
    {
        $valor = trim((string) ($promocion['valor'] ?? '0'));
        return match ((string) ($promocion['tipo'] ?? '')) {
            'PORCENTAJE' => self::numeroLegible($valor) . '% de descuento',
            'MONTO_FIJO' => Money::fromString($valor)->format('MXN') . ' de descuento',
            'NXD' => sprintf('%dx%d en productos elegibles', (int) $valor, max(1, (int) $valor) - 1),
            default => (string) ($promocion['nombre'] ?? 'Promoción'),
        };
    }

    // ------------------------------------------------------------------
    // CRUD de promociones
    // ------------------------------------------------------------------

    /**
     * Listado de promociones con reglas y etiqueta. Efecto lateral
     * documentado: toda promocion ACTIVA con fecha_fin pasada pasa a VENCIDA
     * (estado calculado por el sistema; a partir de ahi es de solo lectura).
     *
     * @return array<int, array<string, mixed>>
     */
    public function listar(): array
    {
        $this->promociones->marcarVencidas(now_utc());

        $listado = [];
        foreach ($this->promociones->findBy(['activo' => 1], ['fecha_inicio' => 'DESC']) as $promocion) {
            $promocion['reglas'] = $this->promociones->reglasDe((string) $promocion['id']);
            $promocion['etiqueta'] = $this->etiqueta($promocion);
            $listado[] = $promocion;
        }
        return $listado;
    }

    /**
     * Detalle de una promocion con reglas y etiqueta.
     *
     * @return array<string, mixed>
     */
    public function detalle(string $promocionId): array
    {
        $promocion = $this->promociones->findOrFail($promocionId);
        $promocion['reglas'] = $this->promociones->reglasDe($promocionId);
        $promocion['etiqueta'] = $this->etiqueta($promocion);
        return $promocion;
    }

    /**
     * Crea una promocion (estado ACTIVA) con sus reglas y devuelve su id.
     *
     * @param array<string, mixed> $datos nombre, descripcion?, tipo, valor, fecha_inicio, fecha_fin, reglas?
     */
    public function crear(array $datos): string
    {
        $datos = $this->validar($datos, null);

        $promocionId = $this->db->transactional(function () use ($datos): string {
            $promocionId = $this->promociones->insert([
                'nombre' => $datos['nombre'],
                'descripcion' => $datos['descripcion'],
                'tipo' => $datos['tipo'],
                'valor' => $datos['valor'],
                'fecha_inicio' => $datos['fecha_inicio'],
                'fecha_fin' => $datos['fecha_fin'],
                'estado' => 'ACTIVA',
                'activo' => 1,
            ]);
            $this->promociones->reemplazarReglas($promocionId, $datos['reglas']);
            return $promocionId;
        });

        $this->auditor->log('PROMOCION_CREADA', 'PROMOCION', $promocionId, null, $this->promociones->find($promocionId));
        return $promocionId;
    }

    /**
     * Actualiza una promocion (solo campos presentes). Solo permitido en
     * estado ACTIVA o INACTIVA: VENCIDA es de solo lectura (el estado la
     * calcula el sistema).
     *
     * @param array<string, mixed> $datos
     * @return array<string, mixed> Promocion actualizada con reglas y etiqueta.
     */
    public function actualizar(string $promocionId, array $datos): array
    {
        $actual = $this->promociones->findOrFail($promocionId);
        if ((string) $actual['estado'] === 'VENCIDA') {
            throw new ConflictException('La promoción está vencida y es de solo lectura.');
        }

        $datos = $this->validar($datos, $actual);

        $this->db->transactional(function () use ($promocionId, $datos): void {
            $cambios = [];
            foreach (['nombre', 'descripcion', 'tipo', 'valor', 'fecha_inicio', 'fecha_fin', 'estado', 'activo'] as $campo) {
                if (array_key_exists($campo, $datos)) {
                    $cambios[$campo] = $campo === 'activo' ? ($datos[$campo] ? 1 : 0) : $datos[$campo];
                }
            }
            if ($cambios !== []) {
                $this->promociones->update($promocionId, $cambios);
            }
            if (array_key_exists('reglas', $datos)) {
                $this->promociones->reemplazarReglas($promocionId, $datos['reglas']);
            }
        });

        $this->auditor->log(
            'PROMOCION_ACTUALIZADA',
            'PROMOCION',
            $promocionId,
            $actual,
            $this->promociones->find($promocionId)
        );

        return $this->detalle($promocionId);
    }

    /** Soft delete de una promocion: activo = 0. */
    public function eliminar(string $promocionId): void
    {
        $actual = $this->promociones->findOrFail($promocionId);
        $this->promociones->update($promocionId, ['activo' => 0]);
        $this->auditor->log(
            'PROMOCION_ELIMINADA',
            'PROMOCION',
            $promocionId,
            $actual,
            $this->promociones->find($promocionId)
        );
    }

    /**
     * Vista previa de una promocion contra items hipoteticos (editor):
     * ['monto' => Money-string, 'etiqueta' => string, 'aplica' => bool].
     *
     * @param array<int, array<string, mixed>> $items
     * @return array{monto: string, etiqueta: string, aplica: bool}
     */
    public function vistaPrevia(array $items, string $promocionId): array
    {
        $promocion = $this->detalle($promocionId);
        $resultado = $this->calcularDescuento($items, $promocion);

        return [
            'monto' => $resultado['monto'] ?? '0.00',
            'etiqueta' => $this->etiqueta($promocion),
            'aplica' => $resultado !== null,
        ];
    }

    // ------------------------------------------------------------------
    // Privados: evaluacion de reglas y calculo
    // ------------------------------------------------------------------

    /**
     * ¿TODAS las reglas activas de la promocion se cumplen sobre los items?
     *
     * @param array<int, array<string, mixed>> $reglas
     * @param array<int, array<string, mixed>> $items
     * @param array<string, string|null> $categorias producto_id => categoria_id
     */
    private function reglasCumplen(array $reglas, array $items, array $categorias, DateTimeImmutable $ahora): bool
    {
        foreach ($reglas as $regla) {
            $tipo = (string) $regla['tipo'];
            $valor = (string) $regla['valor'];
            $valorId = $regla['valor_id'] !== null ? (string) $regla['valor_id'] : '';

            $cumple = match ($tipo) {
                'PRODUCTO' => $this->algunItemEsProducto($items, $valorId),
                'CATEGORIA' => $this->algunItemEnCategoria($items, $categorias, $valorId),
                'DIA_SEMANA' => (int) $ahora->format('N') === (int) $valor,
                'HORARIO' => self::horaEnRango($ahora->format('H:i'), $valor),
                default => true, // Tipo desconocido (imposible por CHECK): se ignora.
            };
            if (!$cumple) {
                return false;
            }
        }
        return true;
    }

    /** @param array<int, array<string, mixed>> $items */
    private function algunItemEsProducto(array $items, string $productoId): bool
    {
        foreach ($items as $item) {
            if ($item['producto_id'] === $productoId) {
                return true;
            }
        }
        return false;
    }

    /**
     * @param array<int, array<string, mixed>> $items
     * @param array<string, string|null> $categorias
     */
    private function algunItemEnCategoria(array $items, array $categorias, string $categoriaId): bool
    {
        foreach ($items as $item) {
            if (($categorias[$item['producto_id']] ?? null) === $categoriaId) {
                return true;
            }
        }
        return false;
    }

    /**
     * ¿El item cumple TODAS las reglas PRODUCTO/CATEGORIA de la promocion?
     * (Reglas DIA_SEMANA/HORARIO no filtran items: son de la venta completa.)
     *
     * @param array<string, mixed> $item
     * @param array<string, string|null> $categorias
     * @param array<int, array<string, mixed>> $reglas
     */
    private function itemCumpleReglasDeProducto(array $item, array $categorias, array $reglas): bool
    {
        foreach ($reglas as $regla) {
            $tipo = (string) $regla['tipo'];
            if ($tipo === 'PRODUCTO') {
                if ($item['producto_id'] !== (string) $regla['valor_id']) {
                    return false;
                }
            } elseif ($tipo === 'CATEGORIA') {
                if (($categorias[$item['producto_id']] ?? null) !== (string) $regla['valor_id']) {
                    return false;
                }
            }
        }
        return true;
    }

    /**
     * Descuento por tipo de promocion sobre los items elegibles.
     *
     * @param array<int, array<string, mixed>> $elegibles
     * @param array<string, mixed> $promocion
     */
    private function descuentoPorTipo(array $elegibles, array $promocion): Money
    {
        $tipo = (string) $promocion['tipo'];
        $valor = (string) $promocion['valor'];

        if ($tipo === 'PORCENTAJE') {
            $base = $this->sumaSubtotales($elegibles);
            return $base->percentage($valor);
        }

        if ($tipo === 'MONTO_FIJO') {
            $base = $this->sumaSubtotales($elegibles);
            $descuento = Money::fromString($valor);
            // Tope de seguridad: el descuento jamas excede la base elegible.
            return Money::compare($descuento, $base) > 0 ? $base : $descuento;
        }

        if ($tipo === 'NXD') {
            $n = (int) $valor;
            if ($n < 2) {
                return Money::zero();
            }

            // Agrupa por producto + variante (la cantidad se acumula entre
            // lineas del mismo producto; el precio es el del primer item del
            // grupo, identico entre lineas del mismo producto+variante).
            // Cada N unidades del grupo generan una unidad gratis.
            $grupos = [];
            foreach ($elegibles as $item) {
                $clave = $item['producto_id'] . '|' . ($item['variante_id'] ?? '');
                if (!isset($grupos[$clave])) {
                    $grupos[$clave] = ['cantidad' => 0, 'precio' => $item['precio_unitario']];
                }
                $grupos[$clave]['cantidad'] += $item['cantidad'];
            }

            $descuento = Money::zero();
            foreach ($grupos as $grupo) {
                $gratis = intdiv($grupo['cantidad'], $n); // floor para positivos.
                if ($gratis > 0) {
                    $descuento = $descuento->add($grupo['precio']->multiply((string) $gratis));
                }
            }
            return $descuento;
        }

        return Money::zero();
    }

    /**
     * Suma de subtotales de los items con Money.
     *
     * @param array<int, array<string, mixed>> $items
     */
    private function sumaSubtotales(array $items): Money
    {
        $total = Money::zero();
        foreach ($items as $item) {
            $total = $total->add($item['precio_unitario']->multiply((string) $item['cantidad']));
        }
        return $total;
    }

    // ------------------------------------------------------------------
    // Privados: normalizacion de items y fechas
    // ------------------------------------------------------------------

    /**
     * Valida y normaliza los items al contrato del modulo.
     *
     * @param array<int, array<string, mixed>> $items
     * @return array<int, array{producto_id: string, cantidad: int, precio_unitario: Money, categoria_id: string|null, variante_id: string|null}>
     */
    private function normalizarItems(array $items): array
    {
        $errores = [];
        $normalizados = [];
        foreach (array_values($items) as $indice => $item) {
            if (!is_array($item)) {
                $errores[sprintf('items.%d', $indice)][] = 'Cada item debe ser un objeto.';
                continue;
            }

            $productoId = trim((string) ($item['producto_id'] ?? ''));
            if ($productoId === '') {
                $errores[sprintf('items.%d.producto_id', $indice)][] = 'El campo producto_id es obligatorio.';
            }

            $cantidad = $item['cantidad'] ?? null;
            $cantidadValida = $cantidad !== null
                && (is_int($cantidad) || (is_string($cantidad) && filter_var($cantidad, FILTER_VALIDATE_INT) !== false))
                && (int) $cantidad > 0;
            if (!$cantidadValida) {
                $errores[sprintf('items.%d.cantidad', $indice)][] = 'El campo cantidad debe ser un entero mayor a cero.';
            }

            $precioRaw = $item['precio_unitario'] ?? null;
            $precio = null;
            if (!is_string($precioRaw) || trim($precioRaw) === '') {
                $errores[sprintf('items.%d.precio_unitario', $indice)][] = 'El campo precio_unitario es obligatorio (monto decimal).';
            } else {
                try {
                    $precio = Money::fromString($precioRaw);
                } catch (InvalidArgumentException) {
                    $errores[sprintf('items.%d.precio_unitario', $indice)][] = 'El campo precio_unitario debe ser un monto decimal válido.';
                }
            }

            if ($productoId !== '' && $cantidadValida && $precio !== null) {
                $normalizados[] = [
                    'producto_id' => $productoId,
                    'cantidad' => (int) $cantidad,
                    'precio_unitario' => $precio,
                    'categoria_id' => isset($item['categoria_id']) && is_string($item['categoria_id']) && $item['categoria_id'] !== ''
                        ? $item['categoria_id'] : null,
                    'variante_id' => isset($item['variante_id']) && is_string($item['variante_id']) && $item['variante_id'] !== ''
                        ? $item['variante_id'] : null,
                ];
            }
        }

        if ($errores !== []) {
            throw new ValidationException('Datos de entrada inválidos.', $errores);
        }

        return $normalizados;
    }

    /**
     * Mapa producto_id => categoria_id de los items. Si el item no trae
     * categoria_id se resuelve con CatalogoRepository::findActivo; si el
     * producto no existe o el catalogo no responde, queda null (el item no
     * aplica a reglas CATEGORIA).
     *
     * @param array<int, array<string, mixed>> $items
     * @return array<string, string|null>
     */
    private function resolverCategorias(array $items): array
    {
        $categorias = [];
        foreach ($items as $item) {
            if ($item['categoria_id'] !== null) {
                $categorias[$item['producto_id']] = $item['categoria_id'];
                continue;
            }
            try {
                $producto = $this->catalogo->findActivo($item['producto_id']);
                $categorias[$item['producto_id']] =
                    isset($producto['categoria_id']) && is_string($producto['categoria_id']) && $producto['categoria_id'] !== ''
                        ? $producto['categoria_id'] : null;
            } catch (Throwable) {
                $categorias[$item['producto_id']] = null;
            }
        }
        return $categorias;
    }

    // ------------------------------------------------------------------
    // Privados: validacion del CRUD
    // ------------------------------------------------------------------

    /**
     * Validacion comun de crear/actualizar. En actualizacion solo se validan
     * (y devuelven) los campos presentes; fecha_inicio/fecha_fin se validan
     * comparadas contra el estado final (actual + cambios).
     *
     * @param array<string, mixed> $datos
     * @param array<string, mixed>|null $actual
     * @return array<string, mixed>
     */
    private function validar(array $datos, ?array $actual): array
    {
        $esCreacion = $actual === null;
        $errores = [];
        $sano = [];

        // nombre: obligatorio en creacion, UNIQUE contra la tabla.
        $nombre = trim((string) ($datos['nombre'] ?? ''));
        if ($nombre === '' && ($esCreacion || array_key_exists('nombre', $datos))) {
            $errores['nombre'][] = 'El campo nombre es obligatorio.';
        } elseif ($nombre !== '') {
            if (mb_strlen($nombre) > 255) {
                $errores['nombre'][] = 'El campo nombre no debe exceder 255 caracteres.';
            } else {
                $duplicado = $this->promociones->porNombre($nombre);
                if ($duplicado !== null && ($esCreacion || $duplicado['id'] !== $actual['id'])) {
                    throw new ConflictException('Ya existe una promoción con ese nombre.');
                }
                $sano['nombre'] = $nombre;
            }
        }

        // tipo.
        if (array_key_exists('tipo', $datos) || $esCreacion) {
            $tipo = strtoupper(trim((string) ($datos['tipo'] ?? '')));
            if (!in_array($tipo, self::TIPOS_PROMOCION, true)) {
                $errores['tipo'][] = 'El campo tipo debe ser uno de: ' . implode(', ', self::TIPOS_PROMOCION) . '.';
            } else {
                $sano['tipo'] = $tipo;
            }
        }

        // valor: monto decimal > 0; PORCENTAJE entre 1 y 100.
        if (array_key_exists('valor', $datos) || $esCreacion) {
            $valorRaw = (string) ($datos['valor'] ?? '');
            try {
                $valor = Money::fromString($valorRaw);
                if (!$valor->isPositive()) {
                    $errores['valor'][] = 'El campo valor debe ser mayor a cero.';
                } elseif (($sano['tipo'] ?? $actual['tipo'] ?? '') === 'PORCENTAJE'
                    && (Money::compare($valor, Money::fromString('100')) > 0 || !$valor->isGreaterThanOrEqual(Money::fromString('1')))) {
                    $errores['valor'][] = 'El porcentaje de la promoción debe estar entre 1 y 100.';
                } else {
                    $sano['valor'] = $valor->amount();
                }
            } catch (InvalidArgumentException) {
                $errores['valor'][] = 'El campo valor debe ser un monto decimal válido.';
            }
        }

        // Fechas: inicio < fin comparadas contra el estado FINAL (actual +
        // cambios). Una fecha 'YYYY-MM-DD' se normaliza a inicio 00:00:00 y
        // fin 23:59:59 para que la promocion cubra el dia completo.
        $inicioProvisto = array_key_exists('fecha_inicio', $datos);
        $finProvisto = array_key_exists('fecha_fin', $datos);
        $fechaInicio = $this->normalizarFecha($datos['fecha_inicio'] ?? null, false);
        $fechaFin = $this->normalizarFecha($datos['fecha_fin'] ?? null, true);

        if (($esCreacion || $inicioProvisto) && $fechaInicio === null) {
            $errores['fecha_inicio'][] = 'El campo fecha_inicio debe ser una fecha válida (YYYY-MM-DD o YYYY-MM-DD HH:MM:SS).';
        }
        if (($esCreacion || $finProvisto) && $fechaFin === null) {
            $errores['fecha_fin'][] = 'El campo fecha_fin debe ser una fecha válida (YYYY-MM-DD o YYYY-MM-DD HH:MM:SS).';
        }
        if (!$esCreacion) {
            $fechaInicio ??= $this->normalizarFecha($actual['fecha_inicio'] ?? null, false);
            $fechaFin ??= $this->normalizarFecha($actual['fecha_fin'] ?? null, true);
        }
        if ($fechaInicio !== null && $inicioProvisto) {
            $sano['fecha_inicio'] = $fechaInicio;
        }
        if ($fechaFin !== null && $finProvisto) {
            $sano['fecha_fin'] = $fechaFin;
        }
        if ($fechaInicio !== null && $fechaFin !== null && $fechaInicio >= $fechaFin) {
            $errores['fechas'][] = 'La fecha de fin debe ser posterior a la de inicio.';
        }

        // descripcion opcional.
        if (array_key_exists('descripcion', $datos)) {
            $sano['descripcion'] = trim((string) ($datos['descripcion'] ?? ''));
        }

        // estado: ACTIVA/INACTIVA gestionable; VENCIDA la calcula el sistema.
        if (array_key_exists('estado', $datos)) {
            $estado = strtoupper(trim((string) $datos['estado']));
            if (!in_array($estado, ['ACTIVA', 'INACTIVA'], true)) {
                $errores['estado'][] = 'El campo estado debe ser ACTIVA o INACTIVA (VENCIDA lo calcula el sistema).';
            } else {
                $sano['estado'] = $estado;
            }
        }

        // activo (soft delete).
        if (array_key_exists('activo', $datos)) {
            $sano['activo'] = in_array($datos['activo'], [true, 1, '1', 'true'], true);
        }

        // reglas.
        if (array_key_exists('reglas', $datos) || $esCreacion) {
            $reglasRaw = $datos['reglas'] ?? [];
            if (!is_array($reglasRaw)) {
                $errores['reglas'][] = 'El campo reglas debe ser una lista de reglas.';
            } else {
                $reglasValidadas = $this->validarReglas($reglasRaw, $errores);
                if ($reglasValidadas !== null) {
                    $sano['reglas'] = $reglasValidadas;
                }
            }
        }

        if ($errores !== []) {
            throw new ValidationException('Datos de entrada inválidos.', $errores);
        }

        // En creacion, valores por defecto de los opcionales ausentes.
        if ($esCreacion) {
            $sano['descripcion'] = $sano['descripcion'] ?? '';
            $sano['reglas'] = $sano['reglas'] ?? [];
        }

        return $sano;
    }

    /**
     * Valida las reglas de una promocion.
     *
     * @param array<int, mixed> $reglasRaw
     * @param array<string, array<int, string>> $errores Se llena por referencia.
     * @return array<int, array<string, mixed>>|null
     */
    private function validarReglas(array $reglasRaw, array &$errores): ?array
    {
        $validadas = [];
        foreach (array_values($reglasRaw) as $indice => $regla) {
            if (!is_array($regla)) {
                $errores[sprintf('reglas.%d', $indice)][] = 'Cada regla debe ser un objeto.';
                continue;
            }

            $tipo = strtoupper(trim((string) ($regla['tipo'] ?? '')));
            if (!in_array($tipo, self::TIPOS_REGLA, true)) {
                $errores[sprintf('reglas.%d.tipo', $indice)][] =
                    'El tipo de regla debe ser uno de: ' . implode(', ', self::TIPOS_REGLA) . '.';
                continue;
            }

            $valor = trim((string) ($regla['valor'] ?? ''));
            $valorId = isset($regla['valor_id']) && is_string($regla['valor_id']) && trim($regla['valor_id']) !== ''
                ? trim($regla['valor_id']) : null;

            if ($tipo === 'PRODUCTO' || $tipo === 'CATEGORIA') {
                if ($valorId === null) {
                    $errores[sprintf('reglas.%d.valor_id', $indice)][] =
                        sprintf('La regla %s exige valor_id (id del %s).', $tipo, $tipo === 'PRODUCTO' ? 'producto' : 'categoría');
                    continue;
                }
            } elseif ($tipo === 'DIA_SEMANA') {
                if (filter_var($valor, FILTER_VALIDATE_INT) === false || (int) $valor < 1 || (int) $valor > 7) {
                    $errores[sprintf('reglas.%d.valor', $indice)][] =
                        'La regla DIA_SEMANA exige un valor entre 1 (lunes) y 7 (domingo), ISO-8601.';
                    continue;
                }
            } elseif ($tipo === 'HORARIO') {
                if (preg_match('/^\d{2}:\d{2}-\d{2}:\d{2}$/', $valor) !== 1 || !self::rangoHorarioValido($valor)) {
                    $errores[sprintf('reglas.%d.valor', $indice)][] =
                        'La regla HORARIO exige el formato HH:MM-HH:MM con horas válidas (p.ej. 09:00-17:00).';
                    continue;
                }
            }

            $validadas[] = [
                'tipo' => $tipo,
                'valor_id' => $valorId,
                'valor' => $valor,
                'activo' => true,
            ];
        }

        return $errores === [] ? $validadas : null;
    }

    /**
     * Fecha 'Y-m-d' o 'Y-m-d H:i:s' normalizada a 'Y-m-d H:i:s'; null si es
     * invalida. Una fecha corta se interpreta como inicio del dia
     * (00:00:00) para fecha_inicio y fin del dia (23:59:59) para fecha_fin,
     * de modo que la promocion cubra el dia completo.
     */
    private function normalizarFecha(mixed $valor, bool $esFin): ?string
    {
        if (!is_string($valor) || trim($valor) === '') {
            return null;
        }
        $valor = trim($valor);
        $formatos = strlen($valor) === 10 ? ['Y-m-d'] : ['Y-m-d H:i:s', 'Y-m-d H:i'];
        foreach ($formatos as $formato) {
            $fecha = DateTimeImmutable::createFromFormat($formato, $valor);
            if ($fecha instanceof DateTimeImmutable && $fecha->format($formato) === $valor) {
                if ($formato === 'Y-m-d') {
                    return $valor . ($esFin ? ' 23:59:59' : ' 00:00:00');
                }
                return $fecha->format('Y-m-d H:i:s');
            }
        }
        return null;
    }

    /**
     * 'HH:MM' dentro del rango 'HH:MM-HH:MM' (ambos extremos incluidos).
     * Soporta cruce de medianoche: '22:00-02:00' cubre 22:00-23:59 y 00:00-02:00.
     * La comparacion lexicografica es segura con el formato fijo HH:MM.
     */
    private static function horaEnRango(string $hora, string $rango): bool
    {
        [$inicio, $fin] = array_pad(explode('-', $rango, 2), 2, '');
        if ($inicio === '' || $fin === '') {
            return false;
        }
        if ($inicio === $fin) {
            return true;
        }
        if ($inicio < $fin) {
            return $hora >= $inicio && $hora <= $fin;
        }
        // Cruce de medianoche.
        return $hora >= $inicio || $hora <= $fin;
    }

    /** Ambos extremos del rango 'HH:MM-HH:MM' son horas validas (00-23 / 00-59). */
    private static function rangoHorarioValido(string $rango): bool
    {
        [$inicio, $fin] = array_pad(explode('-', $rango, 2), 2, '');
        foreach ([$inicio, $fin] as $extremo) {
            if (preg_match('/^(\d{2}):(\d{2})$/', $extremo, $m) !== 1) {
                return false;
            }
            if ((int) $m[1] > 23 || (int) $m[2] > 59) {
                return false;
            }
        }
        return true;
    }

    /** '10.00' => '10', '12.50' => '12.5' (para etiquetas legibles). */
    private static function numeroLegible(string $valor): string
    {
        $valor = rtrim(rtrim($valor, '0'), '.');
        return $valor === '' ? '0' : $valor;
    }

    /**
     * Normaliza el booleano activo tal como lo devuelven los tres drivers.
     */
    private static function esActivo(mixed $valor): bool
    {
        return $valor === true || $valor === 1 || $valor === '1';
    }
}
