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

namespace Cig\Modules\Proveedores;

use Cig\Modules\Compras\ComprasRepository;
use Cig\Core\Config;
use Cig\Core\ConflictException;
use Cig\Core\NotFoundException;
use Cig\Core\ValidationException;
use Cig\Security\AuditLogger;

/**
 * Servicio del catalogo de proveedores (CRUD + detalle con compras).
 *
 * La logica de ordenes de compra, recepciones y cuentas por pagar vive en
 * Cig\Modules\Compras\ComprasService; este servicio solo administra proveedores
 * y expone el detalle de un proveedor con el resumen de SUS compras (ordenes
 * con monto total y cuentas por pagar), consultado a traves del repositorio
 * publico del modulo Compras (nunca con SQL directo de tablas ajenas).
 *
 * Reglas de negocio:
 * - razon_social es UNIQUE: duplicar lanza ConflictException (409).
 * - contacto/email/telefono/direccion son opcionales.
 * - El borrado es suave: activo = 0 (el historial de compras se conserva).
 */
final class ProveedoresService
{
    public function __construct(
        private readonly ProveedoresRepository $proveedores,
        private readonly ComprasRepository $compras,
        private readonly AuditLogger $auditor,
        private readonly Config $config
    ) {
    }

    /**
     * Listado paginado con filtros (buscar por razon social, estado activo).
     *
     * @param array{buscar?: string, activo?: bool} $filtros
     * @return array{data: array<int, array<string, mixed>>, total: int, pagina: int, por_pagina: int}
     */
    public function listar(int $pagina = 1, array $filtros = []): array
    {
        $porPagina = (int) $this->config->get('app.por_pagina', 20);
        $resultado = $this->proveedores->buscar(
            $pagina,
            $porPagina,
            trim((string) ($filtros['buscar'] ?? '')),
            array_key_exists('activo', $filtros) ? (bool) $filtros['activo'] : null
        );

        return [
            'data' => $resultado['rows'],
            'total' => $resultado['total'],
            'pagina' => $resultado['pagina'],
            'por_pagina' => $resultado['por_pagina'],
        ];
    }

    /**
     * Detalle de un proveedor: datos + resumen de sus ordenes de compra
     * (numero, estado, fecha y monto total calculado con Money como suma de
     * subtotales de items) + sus cuentas por pagar con estado.
     *
     * @return array<string, mixed>
     */
    public function detalle(string $id): array
    {
        $proveedor = $this->findOrFail($id);

        $ordenes = [];
        foreach ($this->compras->resumenOrdenesPorProveedor($id) as $resumen) {
            $ordenes[] = [
                'id' => $resumen['id'],
                'numero_orden' => (int) $resumen['numero_orden'],
                'estado' => (string) $resumen['estado'],
                'fecha_emision' => $resumen['fecha_emision'],
                'monto_total' => $resumen['monto_total'],
            ];
        }

        $cuentas = [];
        foreach ($this->compras->cuentasPorProveedor($id) as $cuenta) {
            $cuentas[] = [
                'id' => $cuenta['id'],
                'orden_compra_id' => $cuenta['orden_compra_id'],
                'monto' => $cuenta['monto'],
                'monto_pagado' => $cuenta['monto_pagado'],
                'estado' => (string) $cuenta['estado'],
                'fecha_vencimiento' => $cuenta['fecha_vencimiento'],
            ];
        }

        $proveedor['ordenes_compra'] = $ordenes;
        $proveedor['cuentas_por_pagar'] = $cuentas;
        return $proveedor;
    }

    /**
     * Crea un proveedor y devuelve su id.
     *
     * @param array<string, mixed> $datos razon_social, contacto?, email?, telefono?, direccion?
     */
    public function crear(array $datos): string
    {
        $datos = $this->validar($datos, null);

        $id = $this->proveedores->insert([
            'razon_social' => $datos['razon_social'],
            'contacto' => $datos['contacto'] ?? null,
            'email' => $datos['email'] ?? null,
            'telefono' => $datos['telefono'] ?? null,
            'direccion' => $datos['direccion'] ?? null,
            'activo' => 1,
        ]);

        $this->auditor->log('PROVEEDOR_CREADO', 'PROVEEDOR', $id, null, $this->proveedores->find($id));
        return $id;
    }

    /**
     * Actualiza un proveedor: SOLO los campos presentes en $datos cambian.
     *
     * @param array<string, mixed> $datos
     * @return array<string, mixed> Proveedor actualizado.
     */
    public function actualizar(string $id, array $datos): array
    {
        $actual = $this->findOrFail($id);
        $sano = $this->validar($datos, $actual);

        $cambios = [];
        foreach (['razon_social', 'contacto', 'email', 'telefono', 'direccion', 'activo'] as $campo) {
            if (array_key_exists($campo, $sano)) {
                $cambios[$campo] = $campo === 'activo' ? ($sano[$campo] ? 1 : 0) : $sano[$campo];
            }
        }
        if ($cambios !== []) {
            $this->proveedores->update($id, $cambios);
        }

        $nuevo = $this->proveedores->find($id);
        $this->auditor->log('PROVEEDOR_ACTUALIZADO', 'PROVEEDOR', $id, $actual, $nuevo);
        return $nuevo;
    }

    /**
     * Soft delete: activo = 0. El borrado fisico no existe en el modulo para
     * no perder la trazabilidad de ordenes y cuentas historicas.
     */
    public function eliminar(string $id): void
    {
        $actual = $this->findOrFail($id);
        $this->proveedores->update($id, ['activo' => 0]);
        $this->auditor->log('PROVEEDOR_ELIMINADO', 'PROVEEDOR', $id, $actual, $this->proveedores->find($id));
    }

    /** @return array<string, mixed> */
    public function findOrFail(string $id): array
    {
        $proveedor = $this->proveedores->find($id);
        if ($proveedor === null) {
            throw new NotFoundException('El proveedor indicado no existe.');
        }
        return $proveedor;
    }

    /**
     * Validacion comun de crear/actualizar.
     *
     * En creacion el resultado trae todas las columnas (las opcionales como
     * null); en actualizacion SOLO trae las claves presentes en $datos, de
     * modo que un PUT parcial no borra datos existentes. La unicidad de
     * razon_social se verifica contra la tabla (excepto el propio registro
     * cuando se actualiza).
     *
     * @param array<string, mixed> $datos
     * @param array<string, mixed>|null $actual
     * @return array<string, mixed> Datos saneados.
     */
    private function validar(array $datos, ?array $actual): array
    {
        $esCreacion = $actual === null;
        $errores = [];
        $sano = [];

        // razon_social: obligatoria en creacion y cuando viene vacia en
        // actualizacion; UNIQUE contra la tabla.
        $razonSocial = trim((string) ($datos['razon_social'] ?? ''));
        if ($razonSocial === '' && ($esCreacion || array_key_exists('razon_social', $datos))) {
            $errores['razon_social'][] = 'El campo razon_social es obligatorio.';
        } elseif ($razonSocial !== '') {
            if (mb_strlen($razonSocial) > 255) {
                $errores['razon_social'][] = 'El campo razon_social no debe exceder 255 caracteres.';
            } else {
                $duplicado = $this->proveedores->porRazonSocial($razonSocial);
                if ($duplicado !== null && ($esCreacion || $duplicado['id'] !== $actual['id'])) {
                    throw new ConflictException('Ya existe un proveedor con esa razón social.');
                }
                $sano['razon_social'] = $razonSocial;
            }
        }

        foreach (['contacto', 'telefono', 'email', 'direccion'] as $campo) {
            if (!array_key_exists($campo, $datos)) {
                if ($esCreacion) {
                    $sano[$campo] = null;
                }
                continue;
            }
            $valor = $datos[$campo];
            if ($campo === 'email' && $valor !== null && trim((string) $valor) !== '') {
                $valor = trim((string) $valor);
                if (filter_var($valor, FILTER_VALIDATE_EMAIL) === false) {
                    $errores['email'][] = 'El campo email debe ser un correo electrónico válido.';
                    continue;
                }
                $sano['email'] = $valor;
                continue;
            }
            if ($valor !== null && mb_strlen((string) $valor) > 255) {
                $errores[$campo][] = sprintf('El campo %s no debe exceder 255 caracteres.', $campo);
                continue;
            }
            $valor = $valor === null ? null : trim((string) $valor);
            $sano[$campo] = $valor === '' ? null : $valor;
        }

        if (!$esCreacion && array_key_exists('activo', $datos)) {
            $sano['activo'] = in_array($datos['activo'], [true, 1, '1', 'true'], true);
        }

        if ($errores !== []) {
            throw new ValidationException('Datos de entrada inválidos.', $errores);
        }

        return $sano;
    }
}
