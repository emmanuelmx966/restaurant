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

use Cig\Auth\AuthController;
use Cig\Auth\AuthService;
use Cig\Auth\PerfilController;
use Cig\Core\Config;
use Cig\Core\Container;
use Cig\Core\Database\DatabaseInterface;
use Cig\Core\View\View;
use Cig\Middleware\AuditMiddleware;
use Cig\Middleware\AuthMiddleware;
use Cig\Middleware\CsrfMiddleware;
use Cig\Middleware\ReadOnlyMiddleware;
use Cig\Security\AuditLogger;
use Cig\Security\Cipher;
use Cig\Security\Csrf;
use Cig\Security\MfaService;
use Cig\Security\PasswordHasher;
use Cig\Security\RateLimiter;
use Cig\Security\SessionManager;
use Cig\Security\Totp;

/**
 * Bindings del módulo Identidad (seguridad y autenticación). DatabaseInterface
 * y View los resuelve el binding central app/bindings.php.
 *
 * @return array<string, Closure(Container): object>
 */
return [
    SessionManager::class => static fn (Container $c): SessionManager => new SessionManager($c->make(Config::class)),
    Csrf::class => static fn (Container $c): Csrf => new Csrf($c->make(SessionManager::class)),
    PasswordHasher::class => static fn (Container $c): PasswordHasher => new PasswordHasher($c->make(Config::class)),
    Totp::class => static fn (Container $c): Totp => new Totp($c->make(Config::class)),
    Cipher::class => static fn (Container $c): Cipher => new Cipher($c->make(Config::class)),
    MfaService::class => static fn (Container $c): MfaService => new MfaService(
        $c->make(DatabaseInterface::class),
        $c->make(Config::class),
        $c->make(Cipher::class)
    ),
    RateLimiter::class => static fn (Container $c): RateLimiter => new RateLimiter(
        $c->make(DatabaseInterface::class),
        $c->make(Config::class)
    ),
    AuditLogger::class => static fn (Container $c): AuditLogger => new AuditLogger(
        $c->make(DatabaseInterface::class),
        $c->make(Config::class),
        $c->make(SessionManager::class)
    ),
    AuthService::class => static fn (Container $c): AuthService => new AuthService(
        $c->make(DatabaseInterface::class),
        $c->make(PasswordHasher::class),
        $c->make(MfaService::class),
        $c->make(RateLimiter::class),
        $c->make(SessionManager::class),
        $c->make(Config::class),
        $c->make(AuditLogger::class)
    ),
    AuthMiddleware::class => static fn (Container $c): AuthMiddleware => new AuthMiddleware($c->make(Config::class)),
    CsrfMiddleware::class => static fn (Container $c): CsrfMiddleware => new CsrfMiddleware($c->make(SessionManager::class)),
    ReadOnlyMiddleware::class => static fn (Container $c): ReadOnlyMiddleware => new ReadOnlyMiddleware($c->make(Config::class)),
    AuditMiddleware::class => static fn (Container $c): AuditMiddleware => new AuditMiddleware($c->make(AuditLogger::class)),
    AuthController::class => static fn (Container $c): AuthController => new AuthController(
        $c->make(View::class),
        $c->make(AuthService::class),
        $c->make(SessionManager::class),
        $c->make(Config::class)
    ),
    PerfilController::class => static fn (Container $c): PerfilController => new PerfilController(
        $c->make(View::class),
        $c->make(AuthService::class),
        $c->make(MfaService::class),
        $c->make(PasswordHasher::class),
        $c->make(DatabaseInterface::class)
    ),
];
