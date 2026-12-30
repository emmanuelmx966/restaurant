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

namespace Cig\Modules\Pantallas;

use Cig\Core\Config;
use Cig\Core\Request;
use Cig\Core\Response;
use Cig\Core\View\View;
use Cig\Security\SessionManager;

/**
 * Páginas operativas del sistema: POS (punto de venta), KDS (pantalla de
 * cocina) y Reportes. No contiene lógica de negocio: renderiza las vistas
 * con los datos de sesión y configuración; los datos vivos llegan por JSON
 * desde los módulos correspondientes (contratos de docs/DEVELOPMENT.md).
 */
final class PantallasController
{
    public function __construct(
        private readonly View $view,
        private readonly SessionManager $sesion,
        private readonly Config $config
    ) {
    }

    /** GET /pos: punto de venta (roles ADMIN, GERENTE, CAJERO). */
    public function pos(Request $req, array $params): Response
    {
        return $this->pagina('pages/pos.php', 'Punto de venta');
    }

    /** GET /kds: pantalla de cocina (roles ADMIN, GERENTE, CAJERO, COCINA). */
    public function kds(Request $req, array $params): Response
    {
        return $this->pagina('pages/kds.php', 'Pantalla de cocina');
    }

    /** GET /reportes: generación e historial (roles ADMIN, GERENTE, CAJERO, INVITADO_AUDITORIA). */
    public function reportes(Request $req, array $params): Response
    {
        return $this->pagina('pages/reportes.php', 'Reportes');
    }

    /**
     * Render común: usuario de sesión (el middleware auth garantiza que
     * exista; por defensa se redirige a /login) y tema activo (preferencia
     * del usuario o config app.tema).
     *
     * @param array<string, mixed> $data datos extra por página
     */
    private function pagina(string $plantilla, string $titulo, array $data = []): Response
    {
        $this->sesion->start();
        $usuario = $this->sesion->usuario();
        if ($usuario === null) {
            return Response::redirect('/login');
        }
        $tema = (string) ($usuario['tema'] ?? '');
        if ($tema === '') {
            $tema = (string) $this->config->get('app.tema', 'theme-light');
        }
        return Response::html($this->view->render($plantilla, array_merge($data, [
            'titulo' => $titulo,
            'usuario' => $usuario,
            'tema' => $tema,
        ])));
    }
}
