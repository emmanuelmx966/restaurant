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

use Cig\Core\Database\DatabaseInterface;
use Cig\Core\Request;
use Cig\Core\Response;
use Cig\Core\ValidationException;
use Cig\Core\View\View;
use Cig\Security\MfaService;
use Cig\Security\PasswordHasher;
use Cig\Security\Validator;
use function Cig\Core\flash;

/**
 * Perfil propio: página /perfil, cambio de tema (POST /perfil/tema) y ciclo
 * MFA (setup/activar/desactivar). Los endpoints MFA son JSON (fetch asíncrono
 * desde la página). Si el rol del usuario tiene MFA obligatorio por política,
 * desactivar se rechaza con 403.
 */
final class PerfilController
{
    public function __construct(
        private readonly View $view,
        private readonly AuthService $auth,
        private readonly MfaService $mfa,
        private readonly PasswordHasher $hasher,
        private readonly DatabaseInterface $db
    ) {
    }

    /** GET /perfil: página con datos de sesión, estado MFA y política por rol. */
    public function index(Request $req, array $params): Response
    {
        $usuario = $this->auth->usuarioActual();
        if ($usuario === null) {
            return Response::redirect('/login');
        }
        return Response::html($this->view->render('pages/perfil.php', [
            'usuario' => $usuario,
            'mfa_activo' => $this->mfa->usuarioConMfa((string) $usuario['id']),
            'requiere_politica' => $this->mfa->rolRequiereMfa((string) ($usuario['rol'] ?? '')),
            'politicas' => $this->mfa->politicas(),
            'tema' => (string) ($usuario['tema'] ?? ''),
            'secreto' => null,
        ]));
    }

    /** POST /perfil/tema {tema}: JSON si espera JSON, flash+redirect si es formulario. */
    public function cambiarTema(Request $req, array $params): Response
    {
        $usuario = $this->auth->usuarioActual();
        if ($usuario === null) {
            return Response::redirect('/login');
        }
        $tema = $req->input('tema');
        $tema = is_string($tema) ? trim($tema) : '';
        if ($tema === '') {
            return $this->errorTema($req, ['tema' => ['El campo tema es obligatorio.']]);
        }
        try {
            $this->auth->cambiarTema($tema);
        } catch (ValidationException $e) {
            return $this->errorTema($req, $e->errors());
        }
        if ($req->expectsJson()) {
            return Response::json(['data' => ['tema' => $tema]]);
        }
        flash(['tipo' => 'exito', 'mensaje' => 'Tema actualizado correctamente.']);
        return Response::redirect('/perfil');
    }

    /** GET /perfil/mfa/setup: genera secreto pendiente y devuelve secreto + URI otpauth. */
    public function mfaSetup(Request $req, array $params): Response
    {
        $usuario = $this->auth->usuarioActual();
        if ($usuario === null) {
            return Response::json(['error' => 'No autenticado.'], 401);
        }
        $pendiente = $this->mfa->generarSecretPendiente((string) $usuario['id']);
        return Response::json(['data' => ['secreto' => $pendiente['secreto'], 'uri' => $pendiente['uri']]]);
    }

    /** POST /perfil/mfa/activar {codigo_totp}: 200 activado o 422. */
    public function mfaActivar(Request $req, array $params): Response
    {
        $usuario = $this->auth->usuarioActual();
        if ($usuario === null) {
            return Response::json(['error' => 'No autenticado.'], 401);
        }
        $codigo = trim((string) $req->input('codigo_totp', ''));
        $validador = Validator::make(['codigo_totp' => $codigo], ['codigo_totp' => 'required|regex:/^[0-9]{6}$/']);
        if ($validador->fails()) {
            return Response::json(['error' => 'Datos de entrada inválidos.', 'detalles' => ['errors' => $validador->errors()]], 422);
        }
        try {
            $this->mfa->activar((string) $usuario['id'], $codigo);
        } catch (ValidationException $e) {
            return Response::json(['error' => $e->getMessage(), 'detalles' => ['errors' => $e->errors()]], 422);
        }
        return Response::json(['data' => ['activado' => true]]);
    }

    /**
     * POST /perfil/mfa/desactivar {codigo_totp, password}: verifica el TOTP
     * activo Y la contraseña actual contra BD. Rechazado con 403 si la
     * política del rol exige MFA obligatorio.
     */
    public function mfaDesactivar(Request $req, array $params): Response
    {
        $usuario = $this->auth->usuarioActual();
        if ($usuario === null) {
            return Response::json(['error' => 'No autenticado.'], 401);
        }
        $usuarioId = (string) $usuario['id'];
        if ($this->mfa->rolRequiereMfa((string) ($usuario['rol'] ?? ''))) {
            return Response::json(['error' => 'El rol de este usuario exige MFA obligatorio; no puede desactivarlo.'], 403);
        }
        $validador = Validator::make($req->body(), [
            'codigo_totp' => 'required|regex:/^[0-9]{6}$/',
            'password' => 'required|min:8|max_bytes:72',
        ]);
        if ($validador->fails()) {
            return Response::json(['error' => 'Datos de entrada inválidos.', 'detalles' => ['errors' => $validador->errors()]], 422);
        }
        if (!$this->mfa->usuarioConMfa($usuarioId)) {
            return Response::json(['error' => 'No tiene MFA activo que desactivar.'], 422);
        }
        $codigo = trim((string) $req->input('codigo_totp', ''));
        if (!$this->mfa->verificarLogin($usuarioId, $codigo)) {
            return Response::json(['error' => 'El código TOTP no es válido.'], 422);
        }
        $fila = $this->db->queryOne('SELECT password_hash FROM usuarios WHERE id = :id', ['id' => $usuarioId]);
        $password = (string) $req->input('password', '');
        if ($fila === null || !$this->hasher->verify($password, (string) ($fila['password_hash'] ?? ''))) {
            return Response::json(['error' => 'La contraseña es incorrecta.'], 401);
        }
        $this->mfa->desactivar($usuarioId);
        return Response::json(['data' => ['desactivado' => true]]);
    }

    /** @param array<string, array<int, string>> $errores */
    private function errorTema(Request $req, array $errores): Response
    {
        $mensaje = $errores['tema'][0] ?? 'Tema inválido.';
        if ($req->expectsJson()) {
            return Response::json(['error' => $mensaje, 'detalles' => ['errors' => $errores]], 422);
        }
        flash(['tipo' => 'error', 'mensaje' => $mensaje]);
        return Response::redirect('/perfil');
    }
}
