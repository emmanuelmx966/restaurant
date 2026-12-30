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
use Cig\Modules\Empleados\EmpleadosController;
use Cig\Modules\Empleados\EmpleadosRepository;
use Cig\Modules\Empleados\EmpleadosService;
use Cig\Modules\Usuarios\UsuariosRepository;
use Cig\Security\AuditLogger;

/**
 * Bindings del módulo Empleados. DatabaseInterface, QueryBuilder y
 * AuditLogger los resuelve el binding central / Identidad.
 *
 * EmpleadosService depende del Repository público del módulo Usuarios para la
 * regla "BAJA exige cero usuarios activos asociados" (regla de §7: un módulo
 * no escribe SQL de tablas ajenas; usa el contrato público del otro módulo).
 *
 * @return array<string, Closure(Container): object>
 */
return [
    EmpleadosRepository::class => static fn (Container $c): EmpleadosRepository => new EmpleadosRepository(
        $c->make(DatabaseInterface::class),
        $c->make(QueryBuilder::class)
    ),
    EmpleadosService::class => static fn (Container $c): EmpleadosService => new EmpleadosService(
        $c->make(DatabaseInterface::class),
        $c->make(EmpleadosRepository::class),
        $c->make(UsuariosRepository::class),
        $c->make(AuditLogger::class)
    ),
    EmpleadosController::class => static fn (Container $c): EmpleadosController => new EmpleadosController(
        $c->make(EmpleadosService::class)
    ),
];
