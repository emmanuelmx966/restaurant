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

namespace Cig\Auth;

use Cig\Core\Config;
use Cig\Core\HttpException;
use Cig\Core\Request;
use Cig\Core\Response;
use Cig\Core\UnauthorizedException;
use Cig\Core\ValidationException;
use Cig\Core\View\View;
use Cig\Security\SessionManager;
use Cig\Security\Validator;
use function Cig\Core\flash;

/**
 * Páginas y API de autenticación: /login (GET/POST), /logout (POST),
 * /api/auth/login, /api/auth/logout y /api/auth/me.
 */
final class AuthController
{
    public function __construct(
        private readonly View $view,
        private readonly AuthService $auth,
        private readonly SessionManager $sesion,
        private readonly Config $config
    ) {
    }

    /** GET /login: formulario (inicia la sesión para el token CSRF y el flash). */
    public function showLogin(Request $req, array $params): Response
    {
        $this->sesion->start();
        if ($this->auth->usuarioActual() !== null) {
            return Response::redirect('/');
        }
        return Response::html($this->view->render('pages/login.php', [
            'error' => flash(),
            'email' => '',
        ]));
    }

    /** POST /login (formulario HTML). */
    public function login(Request $req, array $params): Response
    {
        $this->sesion->start();
        $validador = Validator::make($req->body(), self::reglasLogin());
        if ($validador->fails()) {
            flash(['tipo' => 'error', 'mensaje' => self::primerError($validador->errors())]);
            return Response::redirect('/login');
        }
        $datos = $validador->validated();

        try {
            $usuario = $this->auth->attempt(
                (string) $datos['email'],
                (string) $datos['password'],
                isset($datos['codigo_totp']) ? (string) $datos['codigo_totp'] : null
            );
        } catch (HttpException $e) {
            if ($e->status() === 401 && ($e->details()['mfa_requerido'] ?? false) === true) {
                // Re-render con el campo TOTP visible para que la UI pida el código.
                return Response::html($this->view->render('pages/login.php', [
                    'error' => ['tipo' => 'aviso', 'mensaje' => 'Ingrese el código de su aplicación autenticadora.'],
                    'email' => (string) $datos['email'],
                    'mfaRequerido' => true,
                ]));
            }
            flash(['tipo' => 'error', 'mensaje' => $e->getMessage()]);
            return Response::redirect('/login');
        }

        flash(['tipo' => 'exito', 'mensaje' => 'Bienvenido, ' . (string) ($usuario['nombre_completo'] ?? '') . '.']);
        return Response::redirect('/');
    }

    /** POST /api/auth/login (JSON). Las excepciones HttpException propagan al front controller con su estado. */
    public function apiLogin(Request $req, array $params): Response
    {
        $validador = Validator::make($req->body(), self::reglasLogin());
        if ($validador->fails()) {
            throw new ValidationException('Datos de entrada inválidos.', $validador->errors());
        }
        $datos = $validador->validated();
        $usuario = $this->auth->attempt(
            (string) $datos['email'],
            (string) $datos['password'],
            isset($datos['codigo_totp']) ? (string) $datos['codigo_totp'] : null
        );
        return Response::json(['data' => $usuario]);
    }

    /** POST /logout (página). */
    public function logout(Request $req, array $params): Response
    {
        $this->auth->logout();
        $this->sesion->start();
        flash(['tipo' => 'exito', 'mensaje' => 'Sesión cerrada correctamente.']);
        return Response::redirect('/login');
    }

    /** POST /api/auth/logout (JSON). */
    public function apiLogout(Request $req, array $params): Response
    {
        $this->auth->logout();
        return Response::json(['data' => ['sesion_cerrada' => true]]);
    }

    /** GET /api/auth/me: usuario de la sesión o 401. */
    public function me(Request $req, array $params): Response
    {
        $usuario = $this->auth->usuarioActual();
        if ($usuario === null) {
            throw new UnauthorizedException();
        }
        return Response::json(['data' => $usuario]);
    }

    /** @return array<string, string> */
    private static function reglasLogin(): array
    {
        return [
            'email' => 'required|email',
            'password' => 'required|min:8|max_bytes:72',
            'codigo_totp' => 'max:12',
        ];
    }

    /** Primer mensaje de error del validador para el flash. @param array<string, array<int, string>> $errores */
    private static function primerError(array $errores): string
    {
        foreach ($errores as $mensajes) {
            if ($mensajes !== []) {
                return $mensajes[0];
            }
        }
        return 'Datos de entrada inválidos.';
    }
}
