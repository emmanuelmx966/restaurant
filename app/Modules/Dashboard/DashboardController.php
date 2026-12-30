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

namespace Cig\Modules\Dashboard;

use Cig\Core\Request;
use Cig\Core\Response;

/**
 * Endpoint HTTP del modulo Dashboard: GET /api/dashboard/kpis (auth, todos
 * los roles). El controlador es deliberadamente fino: todo el calculo vive
 * en DashboardService.
 */
final class DashboardController
{
    public function __construct(private readonly DashboardService $dashboard)
    {
    }

    /** GET /api/dashboard/kpis: indicadores en tiempo real (contrato seccion 12). */
    public function kpis(Request $req, array $params): Response
    {
        return Response::json(['data' => $this->dashboard->kpis()]);
    }
}
