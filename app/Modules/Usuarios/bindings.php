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
use Cig\Modules\Empleados\EmpleadosRepository;
use Cig\Modules\Usuarios\UsuariosController;
use Cig\Modules\Usuarios\UsuariosRepository;
use Cig\Modules\Usuarios\UsuariosService;
use Cig\Security\AuditLogger;
use Cig\Security\PasswordHasher;

/**
 * Bindings del módulo Usuarios. UsuariosService usa el Repository público
 * del módulo Empleados para la regla de asociación obligatoria (empleado
 * ACTIVO); el hash de contraseñas SIEMPRE es PasswordHasher de Security.
 *
 * @return array<string, Closure(Container): object>
 */
return [
    UsuariosRepository::class => static fn (Container $c): UsuariosRepository => new UsuariosRepository(
        $c->make(DatabaseInterface::class),
        $c->make(QueryBuilder::class)
    ),
    UsuariosService::class => static fn (Container $c): UsuariosService => new UsuariosService(
        $c->make(UsuariosRepository::class),
        $c->make(EmpleadosRepository::class),
        $c->make(PasswordHasher::class),
        $c->make(AuditLogger::class)
    ),
    UsuariosController::class => static fn (Container $c): UsuariosController => new UsuariosController(
        $c->make(UsuariosService::class)
    ),
];
