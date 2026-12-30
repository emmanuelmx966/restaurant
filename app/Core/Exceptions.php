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

use RuntimeException;

/**
 * Excepción raíz del sistema. Toda excepción de dominio hereda de aquí.
 */
abstract class CigException extends RuntimeException
{
}

/** Error HTTP con estado y detalles para la respuesta (JSON o HTML). */
class HttpException extends CigException
{
    /** @param array<string, mixed> $details */
    public function __construct(
        string $message,
        private readonly int $status,
        private readonly array $details = []
    ) {
        parent::__construct($message);
    }

    public function status(): int
    {
        return $this->status;
    }

    /** @return array<string, mixed> */
    public function details(): array
    {
        return $this->details;
    }
}

/** 401: credenciales ausentes o inválidas. */
final class UnauthorizedException extends HttpException
{
    public function __construct(string $message = 'No autenticado.')
    {
        parent::__construct($message, 401);
    }
}

/** 403: autenticado pero sin permiso (rol insuficiente o invitado de solo lectura). */
final class ForbiddenException extends HttpException
{
    public function __construct(string $message = 'No tiene permisos para realizar esta operación.')
    {
        parent::__construct($message, 403);
    }
}

/** 404: recurso no encontrado. */
final class NotFoundException extends HttpException
{
    public function __construct(string $message = 'Recurso no encontrado.')
    {
        parent::__construct($message, 404);
    }
}

/** 409: conflicto de negocio (stock insuficiente, traslape de turnos, folio duplicado). */
final class ConflictException extends HttpException
{
    public function __construct(string $message = 'La operación viola una regla de negocio.')
    {
        parent::__construct($message, 409);
    }
}

/** 422: datos de entrada inválidos. Lleva el mapa de errores por campo. */
final class ValidationException extends HttpException
{
    /** @param array<string, array<int, string>> $errors */
    public function __construct(
        string $message = 'Datos de entrada inválidos.',
        private readonly array $errors = []
    ) {
        parent::__construct($message, 422, ['errors' => $errors]);
    }

    /** @return array<string, array<int, string>> */
    public function errors(): array
    {
        return $this->errors;
    }
}

/** 429: límite de intentos excedido (fuerza bruta en login). */
final class RateLimitException extends HttpException
{
    public function __construct(string $message = 'Demasiados intentos. Espere antes de reintentar.')
    {
        parent::__construct($message, 429);
    }
}

/** 500 controlado: fallo interno que no debe exponer detalles técnicos. */
final class ServerException extends HttpException
{
    public function __construct(string $message = 'Error interno del servidor.')
    {
        parent::__construct($message, 500);
    }
}
