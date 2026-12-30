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

namespace Cig\Core\View;

use Cig\Core\Config;
use RuntimeException;

/**
 * Motor de plantillas PHP nativo.
 *
 * Las plantillas viven en views/ (layouts/, components/, pages/). Toda la
 * salida dinámica debe escaparse con e(). El layout recibe $content con el
 * resultado de la plantilla hija.
 */
final class View
{
    public function __construct(
        private readonly string $viewsDir,
        private readonly ?Config $config = null
    ) {
        if (!is_dir($viewsDir)) {
            throw new RuntimeException(sprintf('El directorio de vistas no existe: %s', $viewsDir));
        }
    }

    /**
     * Renderiza una plantilla. Si $layout es string, la plantilla hija se
     * renderiza primero y su resultado queda en $content dentro del layout.
     *
     * @param array<string, mixed> $data
     */
    public function render(string $template, array $data = [], string|false $layout = 'layouts/base.php'): string
    {
        $content = $this->partial($template, $data);
        if ($layout === false) {
            return $content;
        }
        return $this->partial($layout, array_merge($data, ['content' => $content]));
    }

    /** @param array<string, mixed> $data */
    public function partial(string $template, array $data = []): string
    {
        $file = $this->viewsDir . '/' . ltrim($template, '/');
        if (!is_file($file)) {
            throw new RuntimeException(sprintf('Plantilla no encontrada: %s', $template));
        }
        $__view = $this;
        extract($data, EXTR_SKIP);
        ob_start();
        include $file;
        return (string) ob_get_clean();
    }

    public function exists(string $template): bool
    {
        return is_file($this->viewsDir . '/' . ltrim($template, '/'));
    }

    public function viewsDir(): string
    {
        return $this->viewsDir;
    }

    public function config(): ?Config
    {
        return $this->config;
    }
}
