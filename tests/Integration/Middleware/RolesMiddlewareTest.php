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

namespace Cig\Tests\Integration\Middleware;

use Cig\Core\Request;
use Cig\Core\Response;
use Cig\Middleware\RolesMiddleware;
use Cig\Tests\Support\DbHelper;
use PHPUnit\Framework\TestCase;

final class RolesMiddlewareTest extends TestCase
{
    protected function setUp(): void
    {
        // RolesMiddleware sin SessionManager inyectada usa la configuración
        // global (como lo instancia el Router con 'roles:...').
        $GLOBALS['__cig_config'] = DbHelper::config();
        $_SESSION = [];
    }

    protected function tearDown(): void
    {
        $_SESSION = [];
        unset($GLOBALS['__cig_config']);
    }

    public function testRolFueraDeListaDa403Json(): void
    {
        $_SESSION['usuario'] = ['id' => 'u1', 'rol' => 'COCINA'];
        $_SESSION['_last_activity'] = time();
        $middleware = new RolesMiddleware(['ADMIN', 'GERENTE']);
        $req = Request::make('POST', '/api/usuarios');
        $resp = $middleware->process($req, static fn (): Response => Response::json(['data' => 'nunca']));
        self::assertSame(403, $resp->status());
        self::assertSame('No tiene permisos para realizar esta operación.', json_decode($resp->body(), true)['error']);
    }

    public function testRolFueraDeListaDa403Html(): void
    {
        $_SESSION['usuario'] = ['id' => 'u1', 'rol' => 'COCINA'];
        $_SESSION['_last_activity'] = time();
        $middleware = new RolesMiddleware(['ADMIN', 'GERENTE']);
        $req = Request::make('POST', '/usuarios');
        $resp = $middleware->process($req, static fn (): Response => Response::html('nunca'));
        self::assertSame(403, $resp->status());
        self::assertStringContainsString('Acceso denegado', $resp->body());
        self::assertStringContainsString('CIG RESTAURANT', $resp->body());
    }

    public function testRolEnListaPasa(): void
    {
        $_SESSION['usuario'] = ['id' => 'u1', 'rol' => 'GERENTE'];
        $_SESSION['_last_activity'] = time();
        $middleware = new RolesMiddleware(['ADMIN', 'GERENTE']);
        $req = Request::make('POST', '/api/usuarios');
        $resp = $middleware->process($req, static fn (): Response => Response::json(['data' => 'ok']));
        self::assertSame(200, $resp->status());
        self::assertSame('ok', json_decode($resp->body(), true)['data']);
    }

    public function testInvitadoAuditoriaSoloSiEstaEnLaLista(): void
    {
        $middleware = new RolesMiddleware(['ADMIN', 'GERENTE']);
        $_SESSION['usuario'] = ['id' => 'u1', 'rol' => 'INVITADO_AUDITORIA'];
        $_SESSION['_last_activity'] = time();
        $req = Request::make('GET', '/api/reportes');
        $resp = $middleware->process($req, static fn (): Response => Response::json(['data' => 'nunca']));
        self::assertSame(403, $resp->status(), 'fuera de la lista aunque sea lectura');

        $conInvitado = new RolesMiddleware(['ADMIN', 'INVITADO_AUDITORIA']);
        $resp2 = $conInvitado->process($req, static fn (): Response => Response::json(['data' => 'ok']));
        self::assertSame(200, $resp2->status(), 'pasa cuando la ruta lo declara explicitamente');
    }

    public function testSinSesionDa401(): void
    {
        $middleware = new RolesMiddleware(['ADMIN']);
        $req = Request::make('GET', '/api/usuarios');
        $resp = $middleware->process($req, static fn (): Response => Response::json(['data' => 'nunca']));
        self::assertSame(401, $resp->status());
    }

    public function testSinSesionPaginaRedirige(): void
    {
        $middleware = new RolesMiddleware(['ADMIN']);
        $req = Request::make('GET', '/usuarios');
        $resp = $middleware->process($req, static fn (): Response => Response::html('nunca'));
        self::assertSame(302, $resp->status());
        self::assertSame('/login', $resp->headers()['Location'] ?? null);
    }
}

// La sesión debe iniciarse al CARGAR este archivo: PHPUnit imprime su
// encabezado después de cargar las clases de prueba y, una vez enviada la
// salida, PHP ya no puede fijar la cookie de sesión.
if (session_status() !== PHP_SESSION_ACTIVE) {
    @session_start();
}
