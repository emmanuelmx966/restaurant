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
use Cig\Middleware\ReadOnlyMiddleware;
use Cig\Tests\Support\DbHelper;
use PHPUnit\Framework\TestCase;

final class ReadOnlyMiddlewareTest extends TestCase
{
    private ReadOnlyMiddleware $middleware;

    protected function setUp(): void
    {
        $this->middleware = new ReadOnlyMiddleware(DbHelper::config());
        $_SESSION = [];
    }

    protected function tearDown(): void
    {
        $_SESSION = [];
    }

    public function testInvitadoAuditoriaBloqueadoEnEscrituraJson(): void
    {
        $_SESSION['usuario'] = ['id' => 'u1', 'rol' => 'INVITADO_AUDITORIA'];
        $_SESSION['_last_activity'] = time();
        $req = Request::make('POST', '/api/ventas');
        $resp = $this->middleware->process($req, static fn (): Response => Response::json(['data' => 'nunca']));
        self::assertSame(403, $resp->status());
        self::assertSame('El Invitado de Auditoría es de solo lectura.', json_decode($resp->body(), true)['error']);
    }

    public function testInvitadoAuditoriaBloqueadoEnEscrituraHtml(): void
    {
        $_SESSION['usuario'] = ['id' => 'u1', 'rol' => 'INVITADO_AUDITORIA'];
        $_SESSION['_last_activity'] = time();
        $req = Request::make('POST', '/ventas');
        $resp = $this->middleware->process($req, static fn (): Response => Response::html('nunca'));
        self::assertSame(403, $resp->status());
        self::assertStringContainsString('El Invitado de Auditoría es de solo lectura.', $resp->body());
    }

    public function testInvitadoAuditoriaPasaEnLectura(): void
    {
        $_SESSION['usuario'] = ['id' => 'u1', 'rol' => 'INVITADO_AUDITORIA'];
        $_SESSION['_last_activity'] = time();
        foreach (['GET', 'HEAD', 'OPTIONS'] as $metodo) {
            $req = Request::make($metodo, '/api/ventas');
            $resp = $this->middleware->process($req, static fn (): Response => Response::json(['data' => 'ok']));
            self::assertSame(200, $resp->status(), $metodo . ' pasa');
        }
    }

    public function testOtrosRolesPasanEnEscritura(): void
    {
        foreach (['POST', 'PUT', 'DELETE', 'PATCH'] as $metodo) {
            $_SESSION['usuario'] = ['id' => 'u1', 'rol' => 'ADMIN'];
            $_SESSION['_last_activity'] = time();
            $req = Request::make($metodo, '/api/ventas');
            $resp = $this->middleware->process($req, static fn (): Response => Response::json(['data' => 'ok']));
            self::assertSame(200, $resp->status(), $metodo . ' de ADMIN pasa');
        }
    }

    public function testSinSesionPasaEnEscritura(): void
    {
        // Sin usuario no hay rol que bloquear (AuthMiddleware se ocupa del 401).
        $req = Request::make('POST', '/api/ventas');
        $resp = $this->middleware->process($req, static fn (): Response => Response::json(['data' => 'ok']));
        self::assertSame(200, $resp->status());
    }
}

// La sesión debe iniciarse al CARGAR este archivo: PHPUnit imprime su
// encabezado después de cargar las clases de prueba y, una vez enviada la
// salida, PHP ya no puede fijar la cookie de sesión.
if (session_status() !== PHP_SESSION_ACTIVE) {
    @session_start();
}
