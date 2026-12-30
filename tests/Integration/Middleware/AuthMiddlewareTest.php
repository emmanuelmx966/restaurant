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

use Cig\Middleware\AuthMiddleware;
use Cig\Core\Request;
use Cig\Core\Response;
use Cig\Tests\Support\DbHelper;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunInSeparateProcess;
use PHPUnit\Framework\TestCase;

final class AuthMiddlewareTest extends TestCase
{
    private AuthMiddleware $middleware;

    protected function setUp(): void
    {
        $this->middleware = new AuthMiddleware(DbHelper::config());
        $_SESSION = [];
    }

    protected function tearDown(): void
    {
        $_SESSION = [];
    }

    public function testApiSinSesionResponde401Json(): void
    {
        $req = Request::make('GET', '/api/ventas');
        $resp = $this->middleware->process($req, static fn (): Response => Response::json(['data' => 'nunca']));
        self::assertSame(401, $resp->status());
        self::assertSame('No autenticado.', json_decode($resp->body(), true)['error']);
    }

    public function testPaginaSinSesionRedirigeALogin(): void
    {
        $req = Request::make('GET', '/ventas');
        $resp = $this->middleware->process($req, static fn (): Response => Response::html('nunca'));
        self::assertSame(302, $resp->status());
        self::assertSame('/login', $resp->headers()['Location'] ?? null);
    }

    public function testConSesionDejaPasar(): void
    {
        $_SESSION['usuario'] = ['id' => 'u1', 'rol' => 'ADMIN'];
        $_SESSION['_last_activity'] = time();
        $req = Request::make('GET', '/api/ventas');
        $resp = $this->middleware->process($req, static fn (Request $r): Response => Response::json(['data' => $r->path()]));
        self::assertSame(200, $resp->status());
        self::assertSame('/api/ventas', json_decode($resp->body(), true)['data']);
    }

    #[RunInSeparateProcess]
    #[PreserveGlobalState(false)]
    public function testSesionExpiradaRechaza(): void
    {
        $_SESSION['usuario'] = ['id' => 'u1', 'rol' => 'ADMIN'];
        $_SESSION['_last_activity'] = time() - (30 * 60) - 1; // timeout config: 30 min
        $req = Request::make('GET', '/api/ventas');
        $resp = $this->middleware->process($req, static fn (): Response => Response::json(['data' => 'nunca']));
        self::assertSame(401, $resp->status());
    }
}

// La sesión debe iniciarse al CARGAR este archivo: PHPUnit imprime su
// encabezado después de cargar las clases de prueba y, una vez enviada la
// salida, PHP ya no puede fijar la cookie de sesión.
if (session_status() !== PHP_SESSION_ACTIVE) {
    @session_start();
}
