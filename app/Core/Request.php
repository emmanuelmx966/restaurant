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

namespace Cig\Core;

/**
 * Representación de la petición HTTP entrante (inspirada en PSR-7, implementación
 * nativa sin dependencias). Inmutable desde el punto de vista del consumidor.
 */
final class Request
{
    /** @param array<string, mixed> $query @param array<string, mixed> $body @param array<string, string> $headers */
    private function __construct(
        private readonly string $method,
        private readonly string $path,
        private readonly array $query,
        private readonly array $body,
        private readonly array $headers,
        private readonly string $ip,
        private readonly string $userAgent,
        private readonly array $cookies
    ) {
    }

    public static function fromGlobals(): self
    {
        $uri = (string) ($_SERVER['REQUEST_URI'] ?? '/');
        $path = parse_url($uri, PHP_URL_PATH);
        if (!is_string($path) || $path === '') {
            $path = '/';
        }
        $path = '/' . trim($path, '/');
        if ($path !== '/' && str_ends_with($path, '/')) {
            $path = rtrim($path, '/');
        }

        $method = strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? 'GET'));
        $headers = [];
        foreach ($_SERVER as $key => $value) {
            if (str_starts_with($key, 'HTTP_')) {
                $name = strtolower(str_replace('_', '-', substr($key, 5)));
                $headers[$name] = (string) $value;
            }
        }
        foreach (['CONTENT_TYPE' => 'content-type', 'CONTENT_LENGTH' => 'content-length'] as $key => $name) {
            if (isset($_SERVER[$key])) {
                $headers[$name] = (string) $_SERVER[$key];
            }
        }
        // Los formularios HTML no soportan PUT/DELETE: se acepta el header de sobrescritura.
        if ($method === 'POST') {
            $override = strtoupper((string) ($_POST['_method'] ?? ($headers['x-http-method-override'] ?? '')));
            if (in_array($override, ['PUT', 'DELETE', 'PATCH'], true)) {
                $method = $override;
            }
        }

        return new self(
            $method,
            $path,
            $_GET,
            self::parseBody($method, $headers),
            $headers,
            (string) ($_SERVER['REMOTE_ADDR'] ?? '0.0.0.0'),
            (string) ($_SERVER['HTTP_USER_AGENT'] ?? ''),
            $_COOKIE
        );
    }

    /** @param array<string, mixed> $query @param array<string, mixed> $body */
    public static function make(string $method, string $path, array $query = [], array $body = [], array $headers = [], string $ip = '127.0.0.1', string $userAgent = 'test'): self
    {
        return new self(strtoupper($method), $path, $query, $body, array_change_key_case($headers, CASE_LOWER), $ip, $userAgent, []);
    }

    /** @return array<string, mixed> */
    private static function parseBody(string $method, array $headers): array
    {
        if (!in_array($method, ['POST', 'PUT', 'PATCH', 'DELETE'], true)) {
            return [];
        }
        $contentType = (string) ($headers['content-type'] ?? '');
        if (str_contains($contentType, 'application/json')) {
            $raw = file_get_contents('php://input') ?: '';
            if (trim($raw) === '') {
                return [];
            }
            $decoded = json_decode($raw, true);
            return is_array($decoded) ? $decoded : [];
        }
        if ($method === 'POST') {
            return $_POST;
        }
        $raw = file_get_contents('php://input') ?: '';
        parse_str($raw, $parsed);
        return is_array($parsed) ? $parsed : [];
    }

    public function method(): string
    {
        return $this->method;
    }

    public function path(): string
    {
        return $this->path;
    }

    public function isGet(): bool
    {
        return $this->method === 'GET';
    }

    /** @return array<string, mixed> */
    public function query(): array
    {
        return $this->query;
    }

    public function queryParam(string $key, mixed $default = null): mixed
    {
        return $this->query[$key] ?? $default;
    }

    /** @return array<string, mixed> */
    public function body(): array
    {
        return $this->body;
    }

    public function input(string $key, mixed $default = null): mixed
    {
        return $this->body[$key] ?? $this->query[$key] ?? $default;
    }

    public function has(string $key): bool
    {
        return array_key_exists($key, $this->body) || array_key_exists($key, $this->query);
    }

    public function header(string $name, ?string $default = null): ?string
    {
        return $this->headers[strtolower($name)] ?? $default;
    }

    /** @return array<string, string> */
    public function headers(): array
    {
        return $this->headers;
    }

    public function ip(): string
    {
        return $this->ip;
    }

    public function userAgent(): string
    {
        return $this->userAgent;
    }

    /** @return array<string, mixed> */
    public function cookies(): array
    {
        return $this->cookies;
    }

    public function expectsJson(): bool
    {
        if (str_starts_with($this->path, '/api/') || str_starts_with($this->path, '/install/api')) {
            return true;
        }
        $accept = (string) ($this->headers['accept'] ?? '');
        return str_contains($accept, 'application/json');
    }

    /** @return array<string, mixed> */
    public function session(): array
    {
        return $_SESSION ?? [];
    }
}
