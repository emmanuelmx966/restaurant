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

namespace Cig\Modules\Ventas;

use Cig\Core\Config;
use Cig\Core\Database\DatabaseInterface;
use Cig\Core\Request;
use Cig\Core\Response;
use Cig\Modules\Caja\CajaRepository;
use Cig\Modules\Promociones\PromocionesService;
use DateTimeImmutable;

/**
 * GET /api/pos/catalogo (contrato JSON de la seccion 12 de DEVELOPMENT.md,
 * EXACTO): catalogo completo para la pantalla POS.
 *
 * DECISIONES DOCUMENTADAS:
 *
 * 1. UBICACION: vive en el modulo Ventas (consumidor maestro del catalogo en
 *    el POS); la ruta se agrega al final de app/Modules/Ventas/routes.php.
 *
 * 2. PRODUCTOS/CATEGORIAS/VARIANTES/GRUPOS: listado masivo de productos
 *    activos + categorias activas con DatabaseInterface directo (lectura
 *    transversal documentada; CatalogoRepository expone contratos de fila
 *    unica, no un listado masivo armado). Por producto se agregan sus
 *    variantes y grupos con modificadores (misma fuente que el contrato
 *    gruposConModificadores de la seccion 7).
 *
 * 3. PROMOCIONES: se necesitan TODAS las vigentes sin filtro de items
 *    (aplicables([]) filtra por reglas de producto/categoria y no sirve
 *    aqui). PromocionesService no expone un listado vigente publico y NO se
 *    puede tocar ese modulo: SELECT directo de promociones activo=1,
 *    estado='ACTIVA' y dentro de vigencia (lectura transversal documentada).
 *    La ETIQUETA legible SI sale del contrato publico
 *    PromocionesService->etiqueta() (inyectado SOLO para eso).
 *
 * 4. caja_abierta usa el contrato publico CajaRepository::sesionActiva() y
 *    tipo_cambio_dia es el del cierre activo ('0.0000' sin sesion).
 */
final class PosController
{
    public function __construct(
        private readonly DatabaseInterface $db,
        private readonly Config $config,
        private readonly CajaRepository $caja,
        private readonly PromocionesService $promociones
    ) {
    }

    /** GET /api/pos/catalogo: catalogo POS completo (seccion 12). */
    public function catalogo(Request $req, array $params): Response
    {
        return Response::json(['data' => $this->armarCatalogo()]);
    }

    /**
     * @return array<string, mixed>
     */
    private function armarCatalogo(): array
    {
        $sesion = $this->caja->sesionActiva();

        return [
            'categorias' => $this->categorias(),
            'productos' => $this->productos(),
            'promociones' => $this->promociones(),
            'moneda' => (string) $this->config->get('app.moneda', 'MXN'),
            'iva' => [
                'tasa' => (string) $this->config->get('app.iva.tasa', '16.00'),
                'incluido_en_precio' => (bool) $this->config->get('app.iva.incluido_en_precio', true),
            ],
            'caja_abierta' => $sesion !== null,
            'tipo_cambio_dia' => $sesion !== null ? (string) $sesion['tipo_cambio_dia'] : '0.0000',
        ];
    }

    /** @return array<int, array<string, mixed>> categorias activas */
    private function categorias(): array
    {
        $salida = [];
        foreach ($this->db->query('SELECT id, nombre FROM categorias WHERE activo = 1 ORDER BY nombre ASC') as $fila) {
            $salida[] = ['id' => (string) $fila['id'], 'nombre' => (string) $fila['nombre']];
        }
        return $salida;
    }

    /** @return array<int, array<string, mixed>> productos activos con variantes y grupos */
    private function productos(): array
    {
        $productos = $this->db->query(
            'SELECT id, categoria_id, nombre, precio_base_mxn, tiene_variantes, stock_general'
            . ' FROM productos WHERE activo = 1 ORDER BY nombre ASC'
        );

        $variantesPorProducto = [];
        foreach ($this->db->query('SELECT id, producto_id, nombre, ajuste_precio, stock_especifico FROM variantes ORDER BY nombre ASC') as $variante) {
            $variantesPorProducto[(string) $variante['producto_id']][] = [
                'id' => (string) $variante['id'],
                'nombre' => (string) $variante['nombre'],
                'ajuste_precio' => (string) $variante['ajuste_precio'],
                'stock_especifico' => (int) $variante['stock_especifico'],
            ];
        }

        $gruposPorProducto = [];
        foreach ($this->db->query('SELECT id, producto_id, nombre, es_obligatorio, max_seleccion FROM grupos_modificador ORDER BY nombre ASC') as $grupo) {
            $gruposPorProducto[(string) $grupo['producto_id']][] = $grupo;
        }
        $modificadoresPorGrupo = [];
        foreach ($this->db->query('SELECT id, grupo_id, nombre, precio_adicional FROM modificadores ORDER BY nombre ASC') as $modificador) {
            $modificadoresPorGrupo[(string) $modificador['grupo_id']][] = [
                'id' => (string) $modificador['id'],
                'nombre' => (string) $modificador['nombre'],
                'precio_adicional' => (string) $modificador['precio_adicional'],
            ];
        }

        $salida = [];
        foreach ($productos as $producto) {
            $productoId = (string) $producto['id'];
            $grupos = [];
            foreach ($gruposPorProducto[$productoId] ?? [] as $grupo) {
                $grupos[] = [
                    'id' => (string) $grupo['id'],
                    'nombre' => (string) $grupo['nombre'],
                    'es_obligatorio' => (bool) $grupo['es_obligatorio'],
                    'max_seleccion' => (int) $grupo['max_seleccion'],
                    'modificadores' => $modificadoresPorGrupo[(string) $grupo['id']] ?? [],
                ];
            }
            $salida[] = [
                'id' => $productoId,
                'nombre' => (string) $producto['nombre'],
                'categoria_id' => (string) $producto['categoria_id'],
                'precio_base' => (string) $producto['precio_base_mxn'],
                'tiene_variantes' => (bool) $producto['tiene_variantes'],
                'stock_general' => (int) $producto['stock_general'],
                'variantes' => $variantesPorProducto[$productoId] ?? [],
                'grupos' => $grupos,
            ];
        }
        return $salida;
    }

    /**
     * Promociones vigentes sin filtro de items (decision 3): la etiqueta sale
     * del contrato publico PromocionesService->etiqueta().
     *
     * @return array<int, array<string, mixed>>
     */
    private function promociones(): array
    {
        $ahora = new DateTimeImmutable('now');
        $momento = $ahora->format('Y-m-d H:i:s');
        $filas = $this->db->query(
            'SELECT id, nombre, tipo, valor FROM promociones'
            . " WHERE activo = 1 AND estado = 'ACTIVA' AND fecha_inicio <= :ahora AND fecha_fin >= :ahora"
            . ' ORDER BY nombre ASC',
            ['ahora' => $momento]
        );
        $salida = [];
        foreach ($filas as $fila) {
            $salida[] = [
                'id' => (string) $fila['id'],
                'nombre' => (string) $fila['nombre'],
                'etiqueta' => $this->promociones->etiqueta($fila),
                'tipo' => (string) $fila['tipo'],
            ];
        }
        return $salida;
    }
}
