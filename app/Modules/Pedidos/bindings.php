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

use Cig\Core\Container;
use Cig\Core\Database\DatabaseInterface;
use Cig\Core\Database\QueryBuilder;
use Cig\Modules\Catalogo\CatalogoRepository;
use Cig\Modules\Pedidos\PedidosController;
use Cig\Modules\Pedidos\PedidosRepository;
use Cig\Modules\Pedidos\PedidosService;
use Cig\Security\AuditLogger;
use Cig\Security\SessionManager;

/**
 * Bindings del modulo Pedidos. DatabaseInterface, QueryBuilder, AuditLogger
 * y SessionManager los registran el binding central / Identidad;
 * CatalogoRepository lo registra el modulo Catalogo (contrato de precios).
 *
 * @return array<string, Closure(Container): object>
 */
return [
    PedidosRepository::class => static fn (Container $c): PedidosRepository => new PedidosRepository(
        $c->make(DatabaseInterface::class),
        $c->make(QueryBuilder::class)
    ),
    PedidosService::class => static fn (Container $c): PedidosService => new PedidosService(
        $c->make(DatabaseInterface::class),
        $c->make(PedidosRepository::class),
        $c->make(CatalogoRepository::class),
        $c->make(AuditLogger::class)
    ),
    PedidosController::class => static fn (Container $c): PedidosController => new PedidosController(
        $c->make(PedidosService::class),
        $c->make(SessionManager::class)
    ),
];
