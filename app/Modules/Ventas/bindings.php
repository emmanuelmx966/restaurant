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

use Cig\Core\Config;
use Cig\Core\Container;
use Cig\Core\Database\DatabaseInterface;
use Cig\Core\Database\QueryBuilder;
use Cig\Modules\Caja\CajaRepository;
use Cig\Modules\Catalogo\CatalogoRepository;
use Cig\Modules\Clientes\ClientesService;
use Cig\Modules\Inventario\InventarioService;
use Cig\Modules\Mesas\MesasRepository;
use Cig\Modules\Pedidos\PedidosService;
use Cig\Modules\Promociones\PromocionesService;
use Cig\Modules\Ventas\PosController;
use Cig\Modules\Ventas\VentasController;
use Cig\Modules\Ventas\VentasRepository;
use Cig\Modules\Ventas\VentasService;
use Cig\Security\AuditLogger;
use Cig\Security\SessionManager;

/**
 * Bindings del modulo Ventas. DatabaseInterface, QueryBuilder, Config y
 * AuditLogger los resuelve el binding central / Identidad; los contratos
 * ajenos (Catalogo, Inventario, Promociones, Clientes, Mesas, Pedidos, Caja)
 * los registran sus propios modulos en el bootstrap.
 *
 * @return array<string, Closure(Container): object>
 */
return [
    VentasRepository::class => static fn (Container $c): VentasRepository => new VentasRepository(
        $c->make(DatabaseInterface::class),
        $c->make(QueryBuilder::class)
    ),
    VentasService::class => static fn (Container $c): VentasService => new VentasService(
        $c->make(DatabaseInterface::class),
        $c->make(VentasRepository::class),
        $c->make(CajaRepository::class),
        $c->make(CatalogoRepository::class),
        $c->make(InventarioService::class),
        $c->make(PromocionesService::class),
        $c->make(ClientesService::class),
        $c->make(MesasRepository::class),
        $c->make(PedidosService::class),
        $c->make(Config::class),
        $c->make(AuditLogger::class)
    ),
    VentasController::class => static fn (Container $c): VentasController => new VentasController(
        $c->make(VentasService::class),
        $c->make(SessionManager::class)
    ),
    // SA-006: POS consume el catalogo (listado masivo propio + contratos de
    // CatalogoRepository), la sesion de caja (CajaRepository) y las etiquetas
    // de promociones (PromocionesService->etiqueta, contrato seccion 7).
    PosController::class => static fn (Container $c): PosController => new PosController(
        $c->make(DatabaseInterface::class),
        $c->make(Config::class),
        $c->make(CajaRepository::class),
        $c->make(PromocionesService::class)
    ),
];
