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

namespace Cig\Tests\Unit\Modules\Promociones;

use Cig\Core\ConflictException;
use Cig\Core\Database\DatabaseInterface;
use Cig\Core\ValidationException;
use Cig\Modules\Promociones\PromocionesService;
use Cig\Tests\Support\CatalogoRepositoryDoble;
use Cig\Tests\Support\NegocioEsquema;
use DateTimeImmutable;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use function Cig\Core\now_utc;

/**
 * Pruebas del modulo Promociones: contratos de la seccion 7 (aplicables,
 * calcularDescuento, etiqueta), reglas AND, vigencias y CRUD.
 *
 * El 2026-12-30 es miercoles (ISO-8601 N = 3) y el 2026-12-31 jueves (N = 4):
 * fechas fijas para las reglas DIA_SEMANA.
 */
final class PromocionesServiceTest extends TestCase
{
    private DatabaseInterface $db;
    private CatalogoRepositoryDoble $catalogo;
    private PromocionesService $promociones;
    private DateTimeImmutable $miercoles;
    private string $hamburguesaId;
    private string $postreId;

    protected function setUp(): void
    {
        $this->db = NegocioEsquema::crear();
        $this->catalogo = new CatalogoRepositoryDoble();
        $this->hamburguesaId = $this->catalogo->agregar(['nombre' => 'Hamburguesa', 'categoria_id' => 'cat-comidas']);
        $this->postreId = $this->catalogo->agregar(['nombre' => 'Flan', 'categoria_id' => 'cat-postres']);
        $this->promociones = NegocioEsquema::promociones($this->db, $this->catalogo);
        $this->miercoles = new DateTimeImmutable('2026-12-30 15:00:00');
    }

    // ------------------------------------------------------------------
    // Calculo por tipo
    // ------------------------------------------------------------------

    public function testPorcentajeCalculaDiezPorCientoExacto(): void
    {
        $promocionId = NegocioEsquema::promocion($this->db, [
            'nombre' => '10 por ciento',
            'tipo' => 'PORCENTAJE',
            'valor' => '10.00',
        ]);
        $promocion = $this->promociones->detalle($promocionId);

        $items = [
            ['producto_id' => $this->hamburguesaId, 'cantidad' => 2, 'precio_unitario' => '100.00'],
        ];

        $descuento = $this->promociones->calcularDescuento($items, $promocion, $this->miercoles);
        self::assertNotNull($descuento);
        self::assertSame('20.00', $descuento['monto']);
        self::assertSame('10% de descuento', $descuento['etiqueta']);

        $aplicables = $this->promociones->aplicables($items, $this->miercoles);
        self::assertCount(1, $aplicables);
        self::assertSame($promocionId, (string) $aplicables[0]['id']);
    }

    public function testMontoFijoNuncaExcedeLaBase(): void
    {
        $promocionId = NegocioEsquema::promocion($this->db, [
            'nombre' => '50 pesos',
            'tipo' => 'MONTO_FIJO',
            'valor' => '50.00',
        ]);
        $promocion = $this->promociones->detalle($promocionId);

        // Base 30.00: el descuento se topea a 30 (nunca negativo).
        $itemsChicos = [
            ['producto_id' => $this->postreId, 'cantidad' => 1, 'precio_unitario' => '30.00'],
        ];
        $descuento = $this->promociones->calcularDescuento($itemsChicos, $promocion, $this->miercoles);
        self::assertNotNull($descuento);
        self::assertSame('30.00', $descuento['monto']);
        self::assertSame('$50.00 de descuento', $descuento['etiqueta']);

        // Base 200.00: descuento completo de 50.
        $itemsGrandes = [
            ['producto_id' => $this->hamburguesaId, 'cantidad' => 2, 'precio_unitario' => '100.00'],
        ];
        $descuento = $this->promociones->calcularDescuento($itemsGrandes, $promocion, $this->miercoles);
        self::assertSame('50.00', $descuento['monto']);
    }

    public function testNxd2x1DescuentaUnaUnidadPorCadaPar(): void
    {
        $promocionId = NegocioEsquema::promocion($this->db, [
            'nombre' => '2x1 hamburguesas',
            'tipo' => 'NXD',
            'valor' => '2.00',
        ]);
        $promocion = $this->promociones->detalle($promocionId);

        // 4 unidades de 100.00: dos gratis -> 200.00.
        $items = [
            ['producto_id' => $this->hamburguesaId, 'cantidad' => 4, 'precio_unitario' => '100.00'],
        ];
        $descuento = $this->promociones->calcularDescuento($items, $promocion, $this->miercoles);
        self::assertNotNull($descuento);
        self::assertSame('200.00', $descuento['monto']);
        self::assertSame('2x1 en productos elegibles', $descuento['etiqueta']);

        // 5 unidades: dos pares completos -> 200.00 (la unidad suelta no cuenta).
        $items = [
            ['producto_id' => $this->hamburguesaId, 'cantidad' => 5, 'precio_unitario' => '100.00'],
        ];
        $descuento = $this->promociones->calcularDescuento($items, $promocion, $this->miercoles);
        self::assertSame('200.00', $descuento['monto']);

        // 3 unidades: un par -> 100.00.
        $items = [
            ['producto_id' => $this->hamburguesaId, 'cantidad' => 3, 'precio_unitario' => '100.00'],
        ];
        $descuento = $this->promociones->calcularDescuento($items, $promocion, $this->miercoles);
        self::assertSame('100.00', $descuento['monto']);
    }

    public function testNxdAgrupaPorProductoYVariante(): void
    {
        $promocionId = NegocioEsquema::promocion($this->db, [
            'nombre' => '2x1 global',
            'tipo' => 'NXD',
            'valor' => '2.00',
        ]);
        $promocion = $this->promociones->detalle($promocionId);

        // Dos lineas del MISMO producto+variante suman cantidad: 1 par -> 100.00.
        $mismoProducto = [
            ['producto_id' => $this->hamburguesaId, 'variante_id' => 'var-doble', 'cantidad' => 1, 'precio_unitario' => '100.00'],
            ['producto_id' => $this->hamburguesaId, 'variante_id' => 'var-doble', 'cantidad' => 1, 'precio_unitario' => '100.00'],
        ];
        $descuento = $this->promociones->calcularDescuento($mismoProducto, $promocion, $this->miercoles);
        self::assertSame('100.00', $descuento['monto']);

        // Variantes distintas NO se acumulan: ningun grupo alcanza el par.
        $distintasVariantes = [
            ['producto_id' => $this->hamburguesaId, 'variante_id' => 'var-sencilla', 'cantidad' => 1, 'precio_unitario' => '100.00'],
            ['producto_id' => $this->hamburguesaId, 'variante_id' => 'var-doble', 'cantidad' => 1, 'precio_unitario' => '100.00'],
        ];
        $descuento = $this->promociones->calcularDescuento($distintasVariantes, $promocion, $this->miercoles);
        self::assertNull($descuento);
    }

    // ------------------------------------------------------------------
    // Reglas de elegibilidad y vigencia
    // ------------------------------------------------------------------

    public function testReglaProductoFiltraLaBaseElegible(): void
    {
        $promocionId = NegocioEsquema::promocion(
            $this->db,
            ['nombre' => 'Comida 10', 'tipo' => 'PORCENTAJE', 'valor' => '10.00'],
            [['tipo' => 'PRODUCTO', 'valor_id' => $this->hamburguesaId, 'valor' => $this->hamburguesaId]]
        );
        $promocion = $this->promociones->detalle($promocionId);

        // Solo hay postre: la promocion no aplica.
        $sinHamburguesa = [
            ['producto_id' => $this->postreId, 'cantidad' => 2, 'precio_unitario' => '50.00'],
        ];
        self::assertSame([], $this->promociones->aplicables($sinHamburguesa, $this->miercoles));
        self::assertNull($this->promociones->calcularDescuento($sinHamburguesa, $promocion, $this->miercoles));

        // Con ambos productos, la base es SOLO el subtotal de la hamburguesa.
        $conAmbos = [
            ['producto_id' => $this->postreId, 'cantidad' => 2, 'precio_unitario' => '50.00'],
            ['producto_id' => $this->hamburguesaId, 'cantidad' => 1, 'precio_unitario' => '200.00'],
        ];
        $descuento = $this->promociones->calcularDescuento($conAmbos, $promocion, $this->miercoles);
        self::assertSame('20.00', $descuento['monto']);
    }

    public function testReglaCategoriaFiltraYSeResuelveConElCatalogo(): void
    {
        $promocionId = NegocioEsquema::promocion(
            $this->db,
            ['nombre' => 'Postres 10', 'tipo' => 'PORCENTAJE', 'valor' => '10.00'],
            [['tipo' => 'CATEGORIA', 'valor_id' => 'cat-postres', 'valor' => 'cat-postres']]
        );
        $promocion = $this->promociones->detalle($promocionId);

        // El item trae categoria_id explicita: flan aplica, hamburguesa no.
        $conCategoria = [
            ['producto_id' => $this->postreId, 'cantidad' => 1, 'precio_unitario' => '30.00', 'categoria_id' => 'cat-postres'],
            ['producto_id' => $this->hamburguesaId, 'cantidad' => 1, 'precio_unitario' => '100.00', 'categoria_id' => 'cat-comidas'],
        ];
        $descuento = $this->promociones->calcularDescuento($conCategoria, $promocion, $this->miercoles);
        self::assertSame('3.00', $descuento['monto']);

        // Sin categoria_id en el item: se resuelve con CatalogoRepository
        // (el flan pertenece a cat-postres en el catalogo double).
        $sinCategoria = [
            ['producto_id' => $this->postreId, 'cantidad' => 1, 'precio_unitario' => '40.00'],
        ];
        $descuento = $this->promociones->calcularDescuento($sinCategoria, $promocion, $this->miercoles);
        self::assertSame('4.00', $descuento['monto']);

        // Un item de otra categoria (resuelta por catalogo) no aplica.
        $soloComidas = [
            ['producto_id' => $this->hamburguesaId, 'cantidad' => 1, 'precio_unitario' => '100.00'],
        ];
        self::assertSame([], $this->promociones->aplicables($soloComidas, $this->miercoles));
    }

    public function testReglaDiaSemanaConInstanteFijo(): void
    {
        NegocioEsquema::promocion(
            $this->db,
            ['nombre' => 'Miercoles 10', 'tipo' => 'PORCENTAJE', 'valor' => '10.00'],
            [['tipo' => 'DIA_SEMANA', 'valor' => '3']]
        );

        $items = [['producto_id' => $this->hamburguesaId, 'cantidad' => 1, 'precio_unitario' => '100.00']];

        // Miercoles (ISO 3): aplica.
        self::assertCount(1, $this->promociones->aplicables($items, $this->miercoles));
        // Jueves (ISO 4): no aplica.
        $jueves = new DateTimeImmutable('2026-12-31 15:00:00');
        self::assertSame([], $this->promociones->aplicables($items, $jueves));
    }

    public function testReglaHorarioNormalYCruceDeMedianoche(): void
    {
        NegocioEsquema::promocion(
            $this->db,
            ['nombre' => 'Comida 10', 'tipo' => 'PORCENTAJE', 'valor' => '10.00'],
            [['tipo' => 'HORARIO', 'valor' => '09:00-17:00']]
        );
        NegocioEsquema::promocion(
            $this->db,
            ['nombre' => 'Nocturna 10', 'tipo' => 'PORCENTAJE', 'valor' => '10.00'],
            [['tipo' => 'HORARIO', 'valor' => '22:00-02:00']]
        );

        $items = [['producto_id' => $this->hamburguesaId, 'cantidad' => 1, 'precio_unitario' => '100.00']];

        // 15:00: solo la de comida.
        $nombres = $this->nombresAplicables($items, new DateTimeImmutable('2026-12-30 15:00:00'));
        self::assertSame(['Comida 10'], $nombres);

        // 23:30: solo la nocturna (cruce de medianoche).
        $nombres = $this->nombresAplicables($items, new DateTimeImmutable('2026-12-30 23:30:00'));
        self::assertSame(['Nocturna 10'], $nombres);

        // 01:00: la nocturna sigue vigente (tras medianoche).
        $nombres = $this->nombresAplicables($items, new DateTimeImmutable('2026-12-30 01:00:00'));
        self::assertSame(['Nocturna 10'], $nombres);

        // 18:00: ninguna.
        $nombres = $this->nombresAplicables($items, new DateTimeImmutable('2026-12-30 18:00:00'));
        self::assertSame([], $nombres);
    }

    public function testTodasLasReglasSeExigenConAND(): void
    {
        NegocioEsquema::promocion(
            $this->db,
            ['nombre' => 'Hamburguesa miercoles', 'tipo' => 'PORCENTAJE', 'valor' => '10.00'],
            [
                ['tipo' => 'PRODUCTO', 'valor_id' => $this->hamburguesaId, 'valor' => $this->hamburguesaId],
                ['tipo' => 'DIA_SEMANA', 'valor' => '3'],
                ['tipo' => 'HORARIO', 'valor' => '12:00-23:00'],
            ]
        );

        $items = [['producto_id' => $this->hamburguesaId, 'cantidad' => 1, 'precio_unitario' => '100.00']];

        // Miercoles 15:00 con hamburguesa: todas cumplen.
        self::assertCount(1, $this->promociones->aplicables($items, $this->miercoles));

        // Fuera de horario: falla una sola regla y la promocion no aplica.
        $temprano = new DateTimeImmutable('2026-12-30 08:00:00');
        self::assertSame([], $this->promociones->aplicables($items, $temprano));

        // Otro dia: falla el DIA_SEMANA.
        $jueves = new DateTimeImmutable('2026-12-31 15:00:00');
        self::assertSame([], $this->promociones->aplicables($items, $jueves));

        // Sin el producto: falla el PRODUCTO.
        $sinProducto = [['producto_id' => $this->postreId, 'cantidad' => 1, 'precio_unitario' => '50.00']];
        self::assertSame([], $this->promociones->aplicables($sinProducto, $this->miercoles));
    }

    public function testReglasInactivasSeIgnoran(): void
    {
        NegocioEsquema::promocion(
            $this->db,
            ['nombre' => 'Regla apagada', 'tipo' => 'PORCENTAJE', 'valor' => '10.00'],
            [['tipo' => 'DIA_SEMANA', 'valor' => '1', 'activo' => 0]]
        );

        $items = [['producto_id' => $this->hamburguesaId, 'cantidad' => 1, 'precio_unitario' => '100.00']];
        // La unica regla (lunes) esta inactiva: la promocion aplica cualquier dia.
        self::assertCount(1, $this->promociones->aplicables($items, $this->miercoles));
    }

    public function testVigenciaCaducadaNoAplica(): void
    {
        NegocioEsquema::promocion($this->db, [
            'nombre' => 'Ya caduco',
            'tipo' => 'PORCENTAJE',
            'valor' => '10.00',
            'fecha_inicio' => '2019-01-01 00:00:00',
            'fecha_fin' => '2020-12-31 23:59:59',
        ]);

        $items = [['producto_id' => $this->hamburguesaId, 'cantidad' => 1, 'precio_unitario' => '100.00']];
        self::assertSame([], $this->promociones->aplicables($items, $this->miercoles));
    }

    public function testListadoMarcaVencidasYQuedanDeSoloLectura(): void
    {
        $vencidaId = NegocioEsquema::promocion($this->db, [
            'nombre' => 'Caduco ayer',
            'tipo' => 'PORCENTAJE',
            'valor' => '10.00',
            'fecha_fin' => gmdate('Y-m-d H:i:s', strtotime('-1 day')),
        ]);
        NegocioEsquema::promocion($this->db, ['nombre' => 'Vigente', 'tipo' => 'PORCENTAJE', 'valor' => '5.00']);

        $listado = $this->promociones->listar();
        $porNombre = [];
        foreach ($listado as $promocion) {
            $porNombre[(string) $promocion['nombre']] = (string) $promocion['estado'];
        }
        self::assertSame('VENCIDA', $porNombre['Caduco ayer']);
        self::assertSame('ACTIVA', $porNombre['Vigente']);

        // El UPDATE automatico persistio en la base.
        $estado = $this->db->queryOne(
            'SELECT estado FROM promociones WHERE id = :id',
            ['id' => $vencidaId]
        );
        self::assertSame('VENCIDA', (string) ($estado['estado'] ?? ''));

        // VENCIDA es de solo lectura.
        $this->expectException(ConflictException::class);
        $this->expectExceptionMessage('La promoción está vencida y es de solo lectura.');
        $this->promociones->actualizar($vencidaId, ['valor' => '20.00']);
    }

    // ------------------------------------------------------------------
    // Vista previa y CRUD
    // ------------------------------------------------------------------

    public function testVistaPreviaAplicaYNoAplica(): void
    {
        $promocionId = NegocioEsquema::promocion($this->db, [
            'nombre' => 'Postres 50',
            'tipo' => 'MONTO_FIJO',
            'valor' => '50.00',
        ], [['tipo' => 'CATEGORIA', 'valor_id' => 'cat-postres', 'valor' => 'cat-postres']]);

        $aplica = $this->promociones->vistaPrevia(
            [['producto_id' => $this->postreId, 'cantidad' => 2, 'precio_unitario' => '40.00']],
            $promocionId
        );
        self::assertTrue($aplica['aplica']);
        self::assertSame('50.00', $aplica['monto']);
        self::assertSame('$50.00 de descuento', $aplica['etiqueta']);

        $noAplica = $this->promociones->vistaPrevia(
            [['producto_id' => $this->hamburguesaId, 'cantidad' => 1, 'precio_unitario' => '100.00']],
            $promocionId
        );
        self::assertFalse($noAplica['aplica']);
        self::assertSame('0.00', $noAplica['monto']);
    }

    public function testCrearPromocionConReglasYEtiquetas(): void
    {
        $promocionId = $this->promociones->crear([
            'nombre' => '2x1 hamburguesas',
            'descripcion' => 'Martes y miercoles',
            'tipo' => 'NXD',
            'valor' => '2',
            'fecha_inicio' => '2026-12-01',
            'fecha_fin' => '2026-12-31',
            'reglas' => [
                ['tipo' => 'PRODUCTO', 'valor_id' => $this->hamburguesaId, 'valor' => $this->hamburguesaId],
                ['tipo' => 'DIA_SEMANA', 'valor' => '3'],
                ['tipo' => 'HORARIO', 'valor' => '12:00-23:00'],
            ],
        ]);

        $detalle = $this->promociones->detalle($promocionId);
        self::assertSame('ACTIVA', (string) $detalle['estado']);
        self::assertSame('2.00', (string) $detalle['valor']);
        // Fechas normalizadas a segundos (fin de dia para fecha corta).
        self::assertSame('2026-12-01 00:00:00', (string) $detalle['fecha_inicio']);
        self::assertSame('2026-12-31 23:59:59', (string) $detalle['fecha_fin']);
        self::assertCount(3, $detalle['reglas']);
        self::assertSame('2x1 en productos elegibles', $detalle['etiqueta']);

        // Se audita la creacion.
        $audit = $this->db->queryOne(
            'SELECT accion FROM registro_auditoria WHERE accion = :accion AND entidad_id = :id',
            ['accion' => 'PROMOCION_CREADA', 'id' => $promocionId]
        );
        self::assertNotNull($audit);
    }

    public function testCrearPromocionConNombreDuplicadoLanza409(): void
    {
        $this->promociones->crear([
            'nombre' => 'Unica',
            'tipo' => 'PORCENTAJE',
            'valor' => '10.00',
            'fecha_inicio' => '2026-01-01',
            'fecha_fin' => '2026-12-31',
        ]);

        $this->expectException(ConflictException::class);
        $this->expectExceptionMessage('Ya existe una promoción con ese nombre.');
        $this->promociones->crear([
            'nombre' => 'Unica',
            'tipo' => 'PORCENTAJE',
            'valor' => '10.00',
            'fecha_inicio' => '2026-01-01',
            'fecha_fin' => '2026-12-31',
        ]);
    }

    /** @return array<int, array<string, mixed>> */
    public static function casosInvalidos(): array
    {
        return [
            'porcentaje fuera de rango' => [
                ['nombre' => 'X', 'tipo' => 'PORCENTAJE', 'valor' => '150.00', 'fecha_inicio' => '2026-01-01', 'fecha_fin' => '2026-12-31'],
                'valor',
            ],
            'tipo desconocido' => [
                ['nombre' => 'X', 'tipo' => 'REGALO', 'valor' => '10.00', 'fecha_inicio' => '2026-01-01', 'fecha_fin' => '2026-12-31'],
                'tipo',
            ],
            'fechas invertidas' => [
                ['nombre' => 'X', 'tipo' => 'PORCENTAJE', 'valor' => '10.00', 'fecha_inicio' => '2026-12-31', 'fecha_fin' => '2026-01-01'],
                'fechas',
            ],
            'regla horario malformada' => [
                ['nombre' => 'X', 'tipo' => 'PORCENTAJE', 'valor' => '10.00', 'fecha_inicio' => '2026-01-01', 'fecha_fin' => '2026-12-31',
                 'reglas' => [['tipo' => 'HORARIO', 'valor' => '9-17']]],
                'reglas.0.valor',
            ],
            'regla dia fuera de rango' => [
                ['nombre' => 'X', 'tipo' => 'PORCENTAJE', 'valor' => '10.00', 'fecha_inicio' => '2026-01-01', 'fecha_fin' => '2026-12-31',
                 'reglas' => [['tipo' => 'DIA_SEMANA', 'valor' => '8']]],
                'reglas.0.valor',
            ],
            'regla producto sin valor_id' => [
                ['nombre' => 'X', 'tipo' => 'PORCENTAJE', 'valor' => '10.00', 'fecha_inicio' => '2026-01-01', 'fecha_fin' => '2026-12-31',
                 'reglas' => [['tipo' => 'PRODUCTO', 'valor' => 'loquesea']]],
                'reglas.0.valor_id',
            ],
        ];
    }

    /** @param array<string, mixed> $datos */
    #[DataProvider('casosInvalidos')]
    public function testCrearPromocionInvalidaLanza422(array $datos, string $campoConError): void
    {
        try {
            $this->promociones->crear($datos);
            self::fail('Se esperaba ValidationException.');
        } catch (ValidationException $e) {
            self::assertSame(422, $e->status());
            self::assertArrayHasKey($campoConError, $e->errors());
        }
    }

    public function testActualizarReemplazaReglasYSoftDelete(): void
    {
        $promocionId = $this->promociones->crear([
            'nombre' => 'Editable',
            'tipo' => 'PORCENTAJE',
            'valor' => '10.00',
            'fecha_inicio' => '2026-01-01',
            'fecha_fin' => '2026-12-31',
            'reglas' => [['tipo' => 'DIA_SEMANA', 'valor' => '3']],
        ]);

        $actualizada = $this->promociones->actualizar($promocionId, [
            'valor' => '15.00',
            'reglas' => [['tipo' => 'DIA_SEMANA', 'valor' => '4']],
        ]);
        self::assertSame('15.00', (string) $actualizada['valor']);
        self::assertCount(1, $actualizada['reglas']);
        self::assertSame('4', (string) $actualizada['reglas'][0]['valor']);

        $this->promociones->eliminar($promocionId);
        $listado = $this->promociones->listar();
        self::assertSame([], $listado);

        // Soft delete: la fila sigue con activo = 0 y no es aplicable.
        $fila = $this->db->queryOne('SELECT activo FROM promociones WHERE id = :id', ['id' => $promocionId]);
        self::assertSame(0, (int) $fila['activo']);
        $items = [['producto_id' => $this->hamburguesaId, 'cantidad' => 1, 'precio_unitario' => '100.00']];
        self::assertSame([], $this->promociones->aplicables($items, $this->miercoles));
    }

    public function testEtiquetasLegiblesPorTipo(): void
    {
        self::assertSame(
            '12.5% de descuento',
            $this->promociones->etiqueta(['tipo' => 'PORCENTAJE', 'valor' => '12.50', 'nombre' => 'X'])
        );
        self::assertSame(
            '$75.00 de descuento',
            $this->promociones->etiqueta(['tipo' => 'MONTO_FIJO', 'valor' => '75.00', 'nombre' => 'X'])
        );
        self::assertSame(
            '3x2 en productos elegibles',
            $this->promociones->etiqueta(['tipo' => 'NXD', 'valor' => '3.00', 'nombre' => 'X'])
        );
    }

    // ------------------------------------------------------------------
    // Helpers
    // ------------------------------------------------------------------

    /**
     * Nombres de las promociones aplicables a los items en un instante.
     *
     * @param array<int, array<string, mixed>> $items
     * @return array<int, string>
     */
    private function nombresAplicables(array $items, DateTimeImmutable $ahora): array
    {
        return array_map(
            static fn (array $p): string => (string) $p['nombre'],
            $this->promociones->aplicables($items, $ahora)
        );
    }
}
