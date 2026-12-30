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
 * @latest edition 2026-12-31
 */

declare(strict_types=1);

namespace Cig\Core;

/**
 * Respuesta HTTP saliente (inspirada en PSR-7, implementación nativa).
 */
final class Response
{
    /** @param array<string, string> $headers */
    public function __construct(
        private string $body = '',
        private int $status = 200,
        private array $headers = []
    ) {
    }

    public static function html(string $body, int $status = 200): self
    {
        return new self($body, $status, ['Content-Type' => 'text/html; charset=utf-8']);
    }

    public static function json(mixed $data, int $status = 200): self
    {
        $body = json_encode(
            $data,
            JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | (json_last_error() ? 0 : JSON_THROW_ON_ERROR)
        );
        return new self((string) $body, $status, ['Content-Type' => 'application/json; charset=utf-8']);
    }

    public static function text(string $body, int $status = 200): self
    {
        return new self($body, $status, ['Content-Type' => 'text/plain; charset=utf-8']);
    }

    public static function redirect(string $location, int $status = 302): self
    {
        return new self('', $status, ['Location' => $location]);
    }

    public static function noContent(): self
    {
        return new self('', 204);
    }

    /**
     * Archivo descargable con hash de integridad opcional en cabecera.
     *
     * El nombre de archivo se sanea (TASK-PENTEST-001-30-12-2026): se eliminan
     * comillas, barras invertidas y caracteres de control (CRLF incluido)
     * antes de interpolarse en Content-Disposition. PHP ya rechaza cabeceras
     * con saltos de linea; esta guarda es defensa en profundidad para
     * valores que lleguen de otros origenes.
     */
    public static function download(string $content, string $filename, string $mime, ?string $sha256 = null): self
    {
        $nombreSeguro = (string) preg_replace('~[\x00-\x1F\x7F"/\\\\]~', '', $filename);
        $headers = [
            'Content-Type' => $mime,
            'Content-Disposition' => 'attachment; filename="' . $nombreSeguro . '"',
            'Content-Length' => (string) strlen($content),
            'Cache-Control' => 'private, no-store',
            'X-Content-Type-Options' => 'nosniff',
        ];
        if ($sha256 !== null) {
            $headers['X-Integrity-SHA256'] = $sha256;
        }
        return new self($content, 200, $headers);
    }

    public function withHeader(string $name, string $value): self
    {
        $this->headers[$name] = $value;
        return $this;
    }

    public function status(): int
    {
        return $this->status;
    }

    public function body(): string
    {
        return $this->body;
    }

    /** @return array<string, string> */
    public function headers(): array
    {
        return $this->headers;
    }

    public function send(): void
    {
        if (!headers_sent()) {
            http_response_code($this->status);
            foreach ($this->headers as $name => $value) {
                header($name . ': ' . $value);
            }
        }
        echo $this->body;
    }
}
