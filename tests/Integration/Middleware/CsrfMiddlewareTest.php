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
use Cig\Middleware\CsrfMiddleware;
use Cig\Security\SessionManager;
use Cig\Tests\Support\DbHelper;
use PHPUnit\Framework\TestCase;

final class CsrfMiddlewareTest extends TestCase
{
    private CsrfMiddleware $middleware;
    private SessionManager $sesion;

    protected function setUp(): void
    {
        $this->sesion = new SessionManager(DbHelper::config());
        $this->sesion->start();
        $_SESSION = [];
        $this->middleware = new CsrfMiddleware($this->sesion);
    }

    protected function tearDown(): void
    {
        $_SESSION = [];
    }

    public function testGetPasaSinToken(): void
    {
        $req = Request::make('GET', '/perfil');
        $resp = $this->middleware->process($req, static fn (): Response => Response::html('ok'));
        self::assertSame(200, $resp->status());
        foreach (['HEAD', 'OPTIONS'] as $metodo) {
            $req = Request::make($metodo, '/api/ventas');
            $resp = $this->middleware->process($req, static fn (): Response => Response::json(['data' => 'ok']));
            self::assertSame(200, $resp->status(), $metodo . ' pasa');
        }
    }

    public function testPostConCabeceraValidaPasa(): void
    {
        $token = $this->sesion->csrfToken();
        $req = Request::make('POST', '/api/ventas', [], [], ['X-CSRF-Token' => $token]);
        $resp = $this->middleware->process($req, static fn (): Response => Response::json(['data' => 'ok']));
        self::assertSame(200, $resp->status());
    }

    public function testPostConCampoTokenValidoPasa(): void
    {
        $token = $this->sesion->csrfToken();
        $req = Request::make('POST', '/perfil/tema', [], ['_token' => $token, 'tema' => 'theme-dark']);
        $resp = $this->middleware->process($req, static fn (): Response => Response::html('ok'));
        self::assertSame(200, $resp->status());
    }

    public function testPostSinTokenDa419Json(): void
    {
        $this->sesion->csrfToken();
        $req = Request::make('POST', '/api/ventas');
        $resp = $this->middleware->process($req, static fn (): Response => Response::json(['data' => 'nunca']));
        self::assertSame(419, $resp->status());
        self::assertSame('Token CSRF inválido.', json_decode($resp->body(), true)['error']);
    }

    public function testPostConTokenInvalidoDa419Json(): void
    {
        $this->sesion->csrfToken();
        $req = Request::make('POST', '/api/ventas', [], [], ['X-CSRF-Token' => 'token-falso']);
        $resp = $this->middleware->process($req, static fn (): Response => Response::json(['data' => 'nunca']));
        self::assertSame(419, $resp->status());
    }

    public function testPostConTokenInvalidoDa419Html(): void
    {
        $this->sesion->csrfToken();
        $req = Request::make('POST', '/perfil/tema', [], ['_token' => 'falso']);
        $resp = $this->middleware->process($req, static fn (): Response => Response::html('nunca'));
        self::assertSame(419, $resp->status());
        self::assertStringContainsString('Sesión expirada', $resp->body());
        self::assertStringContainsString('CIG RESTAURANT', $resp->body());
    }

    public function testPutYDeleteTambienExigenToken(): void
    {
        $this->sesion->csrfToken();
        foreach (['PUT', 'DELETE'] as $metodo) {
            $req = Request::make($metodo, '/api/ventas/abc');
            $resp = $this->middleware->process($req, static fn (): Response => Response::json(['data' => 'nunca']));
            self::assertSame(419, $resp->status(), $metodo . ' exige token');
        }
    }
}

// La sesión debe iniciarse al CARGAR este archivo: PHPUnit imprime su
// encabezado después de cargar las clases de prueba y, una vez enviada la
// salida, PHP ya no puede fijar la cookie de sesión.
if (session_status() !== PHP_SESSION_ACTIVE) {
    @session_start();
}
