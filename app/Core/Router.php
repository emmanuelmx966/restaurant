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

use LogicException;

/**
 * Enrutador HTTP con rutas dinámicas (/ventas/{id}) y pipeline de middlewares.
 *
 * El handler es ['NombreDeClase', 'metodo'] (resuelto vía Container, lo que
 * permite inyección de dependencias) o cualquier callable. El método del
 * controlador recibe (Request $request, array $params) y devuelve Response.
 */
final class Router
{
    /** @var array<int, array{method: string, regex: string, params: array<int, string>, handler: mixed, middleware: array<int, class-string>}> */
    private array $routes = [];
    /** @var array<int, class-string> */
    private array $globalMiddleware = [];

    public function use(string $middlewareClass): void
    {
        $this->globalMiddleware[] = $middlewareClass;
    }

    public function get(string $pattern, mixed $handler, array $middleware = []): void
    {
        $this->add('GET', $pattern, $handler, $middleware);
    }

    public function post(string $pattern, mixed $handler, array $middleware = []): void
    {
        $this->add('POST', $pattern, $handler, $middleware);
    }

    public function put(string $pattern, mixed $handler, array $middleware = []): void
    {
        $this->add('PUT', $pattern, $handler, $middleware);
    }

    public function delete(string $pattern, mixed $handler, array $middleware = []): void
    {
        $this->add('DELETE', $pattern, $handler, $middleware);
    }

    public function add(string $method, string $pattern, mixed $handler, array $middleware = []): void
    {
        if (!is_callable($handler) && !is_array($handler)) {
            throw new LogicException('El handler de la ruta debe ser [Clase, metodo] o callable.');
        }
        $pattern = '/' . trim($pattern, '/');
        if ($pattern === '/') {
            $regex = '#^/$#';
            $paramNames = [];
        } else {
            $paramNames = [];
            $regex = preg_replace_callback(
                '/\{([a-zA-Z_][a-zA-Z0-9_]*)\}/',
                static function (array $m) use (&$paramNames): string {
                    $paramNames[] = $m[1];
                    return '([^/]+)';
                },
                $pattern
            );
            $regex = '#^' . $regex . '$#';
        }
        $this->routes[] = [
            'method' => strtoupper($method),
            'regex' => $regex,
            'params' => $paramNames,
            'handler' => $handler,
            'middleware' => array_values($middleware),
        ];
    }

    /**
     * Despacha la petición a través del pipeline global + de ruta.
     *
     * @throws NotFoundException 404 si ninguna ruta coincide.
     * @throws HttpException 405 si la ruta existe con otro método.
     */
    public function dispatch(Request $request, Container $container): Response
    {
        $allowed = [];
        $matched = null;
        foreach ($this->routes as $route) {
            if (preg_match($route['regex'], $request->path(), $matches) !== 1) {
                continue;
            }
            if ($route['method'] !== $request->method()) {
                $allowed[] = $route['method'];
                continue;
            }
            $matched = $route;
            array_shift($matches);
            $params = [];
            foreach ($route['params'] as $i => $name) {
                $params[$name] = rawurldecode($matches[$i]);
            }
            break;
        }
        if ($matched === null) {
            if ($allowed !== []) {
                throw new HttpException('Método no permitido para esta ruta.', 405, ['allow' => array_values(array_unique($allowed))]);
            }
            throw new NotFoundException(sprintf('Ruta no encontrada: %s', $request->path()));
        }

        $pipeline = array_values(array_unique(array_merge($this->globalMiddleware, $matched['middleware'])));
        $handler = $matched['handler'];
        $params = $params ?? [];

        $runner = function (Request $req) use ($handler, $params, $container): Response {
            if (is_array($handler)) {
                [$class, $method] = $handler;
                $controller = $container->make($class);
                return $controller->{$method}($req, $params);
            }
            return $handler($req, $params);
        };

        $next = $runner;
        for ($i = count($pipeline) - 1; $i >= 0; $i--) {
            $spec = $pipeline[$i];
            $inner = $next;
            $next = static function (Request $req) use ($spec, $inner, $container): Response {
                // Middleware parametrizado por roles: 'roles:ADMIN,GERENTE' instancia
                // RolesMiddleware con los roles exigidos (ver app/Middleware/).
                if (is_string($spec) && str_starts_with($spec, 'roles:')) {
                    $roles = array_values(array_filter(array_map('trim', explode(',', substr($spec, 6)))));
                    /** @var class-string<\Cig\Middleware\RolesMiddleware> $rolesMiddlewareClass */
                    static $rolesMiddlewareClass = \Cig\Middleware\RolesMiddleware::class;
                    $middleware = new $rolesMiddlewareClass($roles);
                } else {
                    $middleware = $container->make($spec);
                }
                return $middleware->process($req, $inner);
            };
        }
        /** @var callable(Request): Response $next */
        return $next($request);
    }

    /** @return array<int, array{method: string, regex: string, params: array<int, string>, handler: mixed, middleware: array<int, class-string>}> */
    public function routes(): array
    {
        return $this->routes;
    }
}
