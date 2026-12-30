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
 * es posible mediante procesos legales aplicados. El uso, copia, modificación o
 * distribución no autorizada está estrictamente prohibida.
 * @version 0.1.0
 * @creation date 2026-12-30
 * @latest edition 2026-12-30
 */

declare(strict_types=1);

namespace Cig\Modules\Paginas;

use Cig\Core\Config;
use Cig\Core\Request;
use Cig\Core\Response;
use Cig\Core\View\View;
use Cig\Security\SessionManager;

/**
 * Controlador de páginas HTML de los módulos de gestión (matriz de la
 * sección 4 de docs/DEVELOPMENT.md). Un método por página; los datos los
 * consume el JS de cada vista contra las rutas /api de cada módulo.
 */
final class PaginasController
{
    public function __construct(
        private readonly View $view,
        private readonly SessionManager $sesion,
        private readonly Config $config
    ) {
    }

    /** GET /: panel de control (vista existente, KPIs por JS). */
    public function dashboard(Request $req, array $params): Response
    {
        return $this->pagina('dashboard', 'Panel de control', []);
    }

    /** GET /catalogo: productos, categorías, variantes, grupos y recetas. */
    public function catalogo(Request $req, array $params): Response
    {
        return $this->pagina('catalogo', 'Catálogo', ['ADMIN', 'GERENTE']);
    }

    /** GET /empleados: CRUD de empleados, puestos y departamentos. */
    public function empleados(Request $req, array $params): Response
    {
        return $this->pagina('empleados', 'Empleados', ['ADMIN', 'GERENTE']);
    }

    /** GET /usuarios: CRUD de usuarios del sistema. */
    public function usuarios(Request $req, array $params): Response
    {
        return $this->pagina('usuarios', 'Usuarios', ['ADMIN']);
    }

    /** GET /turnos: turnos, asistencias y propinas. */
    public function turnos(Request $req, array $params): Response
    {
        return $this->pagina('turnos', 'Turnos y propinas', ['ADMIN', 'GERENTE']);
    }

    /** GET /clientes: clientes y lealtad. */
    public function clientes(Request $req, array $params): Response
    {
        return $this->pagina('clientes', 'Clientes', ['ADMIN', 'GERENTE', 'CAJERO']);
    }

    /** GET /mesas: mapa de mesas por zona. */
    public function mesas(Request $req, array $params): Response
    {
        return $this->pagina('mesas', 'Mesas', ['ADMIN', 'GERENTE', 'CAJERO']);
    }

    /** GET /reservaciones: reservas de mesas. */
    public function reservaciones(Request $req, array $params): Response
    {
        return $this->pagina('reservaciones', 'Reservaciones', ['ADMIN', 'GERENTE', 'CAJERO']);
    }

    /** GET /pedidos: pedidos multicanal y su máquina de estados. */
    public function pedidos(Request $req, array $params): Response
    {
        return $this->pagina('pedidos', 'Pedidos', ['ADMIN', 'GERENTE', 'CAJERO']);
    }

    /** GET /proveedores: proveedores y sus órdenes. */
    public function proveedores(Request $req, array $params): Response
    {
        return $this->pagina('proveedores', 'Proveedores', ['ADMIN', 'GERENTE']);
    }

    /** GET /compras: órdenes de compra y cuentas por pagar. */
    public function compras(Request $req, array $params): Response
    {
        return $this->pagina('compras', 'Compras', ['ADMIN', 'GERENTE']);
    }

    /** GET /inventario: existencias, movimientos, almacenes, ajustes. */
    public function inventario(Request $req, array $params): Response
    {
        return $this->pagina('inventario', 'Inventario', ['ADMIN', 'GERENTE']);
    }

    /** GET /promociones: promociones, reglas y vista previa. */
    public function promociones(Request $req, array $params): Response
    {
        return $this->pagina('promociones', 'Promociones', ['ADMIN', 'GERENTE']);
    }

    /** GET /ventas: listado y detalle de ventas. */
    public function ventas(Request $req, array $params): Response
    {
        return $this->pagina('ventas', 'Ventas', []);
    }

    /** GET /caja: apertura, gastos, resumen y cierre de caja. */
    public function caja(Request $req, array $params): Response
    {
        return $this->pagina('caja', 'Caja', ['ADMIN', 'GERENTE', 'CAJERO']);
    }

    /** GET /configuracion: parámetros del sistema (escritura solo ADMIN). */
    public function configuracion(Request $req, array $params): Response
    {
        return $this->pagina('configuracion', 'Configuración', ['ADMIN']);
    }

    // ==========================================================================
    // Privados
    // ==========================================================================

    /**
     * Renderiza una página dentro del layout base con las variables comunes.
     *
     * @param array<int, string> $escritores Roles con permiso de escritura en la página.
     */
    private function pagina(string $vista, string $titulo, array $escritores): Response
    {
        $usuario = $this->sesion->usuario();
        if ($usuario === null) {
            // El middleware 'auth' de la ruta ya lo garantiza; defensa extra.
            return Response::redirect('/login');
        }

        $temasDisponibles = [];
        $rutaTemas = dirname(__DIR__, 3) . '/config/themes.php';
        if (is_file($rutaTemas)) {
            $temas = (array) require $rutaTemas;
            if (isset($temas['disponibles']) && is_array($temas['disponibles'])) {
                $temasDisponibles = $temas['disponibles'];
            }
        }

        return Response::html($this->view->render('pages/' . $vista . '.php', [
            'titulo' => $titulo,
            'usuario' => $usuario,
            'tema' => (string) ($usuario['tema'] ?? $this->config->get('app.tema', 'theme-light')),
            'temasDisponibles' => $temasDisponibles,
            'puedeEscribir' => $this->puedeEscribir($usuario, $escritores),
            'esInvitado' => ($usuario['rol'] ?? '') === 'INVITADO_AUDITORIA',
        ], 'layouts/base.php'));
    }

    /**
     * ¿El usuario puede escribir en la página? Requiere rol de escritor y
     * NO ser INVITADO_AUDITORIA (solo lectura total, sección 4).
     *
     * @param array<string, mixed> $usuario
     * @param array<int, string>   $escritores
     */
    private function puedeEscribir(array $usuario, array $escritores): bool
    {
        $rol = (string) ($usuario['rol'] ?? '');
        return $rol !== 'INVITADO_AUDITORIA' && in_array($rol, $escritores, true);
    }
}
