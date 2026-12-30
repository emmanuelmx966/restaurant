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

namespace Cig\Modules\Caja;

use Cig\Core\Config;
use Cig\Core\ConflictException;
use Cig\Core\Database\DatabaseInterface;
use Cig\Core\ForbiddenException;
use Cig\Core\Money;
use Cig\Core\ValidationException;
use Cig\Security\AuditLogger;
use Cig\Security\PasswordHasher;
use function Cig\Core\now_utc;

/**
 * Ciclo de vida de la caja: apertura -> gastos -> cierre.
 *
 * Formulas de cierre por moneda (sistema anterior, vinculantes):
 *   efectivo_esperado = apertura + ventas_efectivo - gastos
 *   diferencia        = efectivo_real - efectivo_esperado
 * El calculo se mantiene PURO (se permite negativo teorico; el sistema
 * anterior lo permitia y cortar a 0 esconderia faltantes).
 *
 * TOLERANCIA: si ABS(diferencia) > ABS(esperado) * tolerancia/100 en
 * CUALQUIER moneda (config app.caja.tolerancia_porcentaje), el cierre exige
 * la contrasena de un ADMIN/GERENTE ACTIVO. Sin contrato publico de lectura
 * de usuarios en la seccion 7, la consulta de autorizadores (SELECT minimo
 * de rol/email/hash sobre usuarios) vive aqui de forma explicita y
 * documentada; la verificacion usa PasswordHasher (password_verify, tiempo
 * constante). El numero de candidatos es pequeno (los administradores y
 * gerentes activos del sistema) y se recorren en orden hasta el primer match.
 *
 * NO REPUDIO: el esquema no tiene columna autorizado_por en cierres_caja; el
 * sello 'Autorizado por {email} ({rol})' se antepone a notas_cierre y la
 * identidad queda ademas en registro_auditoria (accion CAJA_CIERRE).
 */
final class CajaService
{
    public function __construct(
        private readonly DatabaseInterface $db,
        private readonly CajaRepository $caja,
        private readonly PasswordHasher $hasher,
        private readonly Config $config,
        private readonly AuditLogger $audit
    ) {
    }

    /**
     * Apertura de caja: rechaza si ya hay sesion activa (una sola caja por
     * turno), valida tipo de cambio > 0 y aperturas >= 0.
     *
     * @return array<string, mixed> fila del cierre creado
     */
    public function apertura(string $aperturaMxn, string $aperturaUsd, string $tipoCambioDia, string $usuarioId): array
    {
        if ($this->caja->sesionActiva() !== null) {
            throw new ConflictException('Ya existe una caja abierta.');
        }
        $aperturaMonedaMxn = Money::fromString($aperturaMxn);
        $aperturaMonedaUsd = Money::fromString($aperturaUsd);
        $tipoCambio = Money::fromString($tipoCambioDia);
        if (!$tipoCambio->isPositive()) {
            throw new ValidationException('El tipo de cambio del día debe ser mayor a cero.', [
                'tipo_cambio_dia' => ['El tipo de cambio del día debe ser mayor a cero.'],
            ]);
        }
        if ($aperturaMonedaMxn->isNegative() || $aperturaMonedaUsd->isNegative()) {
            throw new ValidationException('Las aperturas de caja no pueden ser negativas.', [
                'apertura_mxn' => ['Las aperturas de caja no pueden ser negativas.'],
            ]);
        }

        // Correccion TASK-PENTEST-001-30-12-2026: candado asesor + re-verificacion
        // dentro de la transaccion. La comprobacion de arriba es solo UX rapida;
        // la autoritativa (contra dos aperturas simultaneas) es la de adentro.
        $id = $this->caja->abrirConCandado([
            'usuario_id' => $usuarioId,
            'apertura_mxn' => $aperturaMonedaMxn->amount(),
            'apertura_usd' => $aperturaMonedaUsd->amount(),
            'tipo_cambio_dia' => $tipoCambio->amount(),
            'total_ventas_efectivo_mxn' => '0.00',
            'total_ventas_efectivo_usd' => '0.00',
            'total_gastos_mxn' => '0.00',
            // En apertura: esperado = real = apertura, diferencia 0 (coherente
            // con el esquema NOT NULL; se consolidan al cerrar).
            'efectivo_esperado_mxn' => $aperturaMonedaMxn->amount(),
            'efectivo_esperado_usd' => $aperturaMonedaUsd->amount(),
            'efectivo_real_mxn' => $aperturaMonedaMxn->amount(),
            'efectivo_real_usd' => $aperturaMonedaUsd->amount(),
            'diferencia_mxn' => '0.00',
            'diferencia_usd' => '0.00',
            'fecha_apertura' => now_utc(),
            'fecha_cierre' => null,
        ]);

        $this->audit->log(
            'CAJA_APERTURA',
            'CIERRE_CAJA',
            $id,
            null,
            ['estado' => 'ABIERTA'],
            [
                'apertura_mxn' => $aperturaMonedaMxn->amount(),
                'apertura_usd' => $aperturaMonedaUsd->amount(),
                'tipo_cambio_dia' => $tipoCambio->amount(),
                'usuario_id' => $usuarioId,
            ]
        );

        return $this->caja->findOrFail($id);
    }

    /**
     * Gasto operativo del turno activo (descuenta del efectivo esperado).
     */
    public function registrarGasto(string $descripcion, string $monto, string $moneda, string $usuarioId): void
    {
        $sesion = $this->caja->sesionActiva();
        if ($sesion === null) {
            throw new ConflictException('No hay una sesión de caja abierta.');
        }
        $montoGasto = Money::fromString($monto);
        if (!$montoGasto->isPositive()) {
            throw new ValidationException('El monto del gasto debe ser mayor a cero.', [
                'monto' => ['El monto del gasto debe ser mayor a cero.'],
            ]);
        }
        $moneda = strtoupper(trim($moneda));
        if (!in_array($moneda, ['MXN', 'USD'], true)) {
            throw new ValidationException('Moneda del gasto inválida.', [
                'moneda' => ['La moneda del gasto debe ser MXN o USD.'],
            ]);
        }
        $descripcion = trim($descripcion);
        if ($descripcion === '') {
            throw new ValidationException('La descripción del gasto es obligatoria.', [
                'descripcion' => ['La descripción del gasto es obligatoria.'],
            ]);
        }

        // Contrato del repositorio (compartido con Compras): alta del gasto
        // en la sesion activa.
        $this->caja->insertaGasto($descripcion, $montoGasto->amount(), $moneda, $usuarioId);

        $this->audit->log(
            'CAJA_GASTO',
            'GASTO_OPERATIVO',
            (string) $sesion['id'],
            null,
            ['monto' => $montoGasto->amount(), 'moneda' => $moneda, 'descripcion' => $descripcion],
            ['cierre_caja_id' => (string) $sesion['id'], 'usuario_id' => $usuarioId]
        );
    }

    /**
     * Cierre de caja: congela totales, valida tolerancia (config
     * app.caja.tolerancia_porcentaje) y exige autorizacion de gerencia si se
     * excede. Devuelve el cierre con su desglose.
     *
     * Correccion TASK-PENTEST-001-30-12-2026: resumen, calculo, tolerancia,
     * autorizacion y UPDATE corren TODOS dentro de una transaccion con el
     * candado asesor de caja (CajaRepository::conCandado). Antes el resumen
     * se leia fuera de la transaccion y sin candado, lo que permitia que una
     * venta o gasto simultaneo alterara el efectivo real sin quedar reflejado
     * en el cierre congelado (condicion de carrera TOCTOU), y que dos
     * peticiones de cierre sobrescribieran el resultado de la primera.
     *
     * @return array<string, mixed>
     */
    public function cierre(
        string $efectivoRealMxn,
        string $efectivoRealUsd,
        ?string $notas,
        ?string $passwordAutorizacion,
        string $usuarioId
    ): array {
        $sesion = $this->caja->sesionActiva();
        if ($sesion === null) {
            throw new ConflictException('No hay una sesión de caja abierta para cerrar.');
        }

        $resultado = $this->caja->conCandado(
            function () use ($efectivoRealMxn, $efectivoRealUsd, $notas, $passwordAutorizacion): array {
                // Re-verificacion AUTORITATIVA dentro del candado: otra peticion
                // pudo cerrar la sesion entre la comprobacion de arriba y aqui.
                $sesion = $this->caja->sesionActiva();
                if ($sesion === null) {
                    throw new ConflictException('La sesión de caja fue cerrada por otra petición.');
                }
                $cierreId = (string) $sesion['id'];

                // Resumen vivo: ventas efectivo (por pago, via VentasRepository) y gastos.
                $resumen = $this->caja->resumen($cierreId);
                $aperturaMxn = Money::fromString((string) $sesion['apertura_mxn']);
                $aperturaUsd = Money::fromString((string) $sesion['apertura_usd']);
                $ventasMxn = Money::fromString($resumen['ventas_efectivo_mxn']);
                $ventasUsd = Money::fromString($resumen['ventas_efectivo_usd']);
                $gastosMxn = Money::fromString($resumen['gastos_mxn']);
                $gastosUsd = Money::fromString($resumen['gastos_usd']);

                // Calculo puro por moneda (negativo teorico permitido, documentado).
                $esperadoMxn = $aperturaMxn->add($ventasMxn)->subtract($gastosMxn);
                $esperadoUsd = $aperturaUsd->add($ventasUsd)->subtract($gastosUsd);
                $realMxn = Money::fromString($efectivoRealMxn);
                $realUsd = Money::fromString($efectivoRealUsd);
                $diferenciaMxn = $realMxn->subtract($esperadoMxn);
                $diferenciaUsd = $realUsd->subtract($esperadoUsd);

                // Tolerancia: ABS(diferencia) > ABS(esperado) * tolerancia/100 en
                // cualquiera de las dos monedas exige autorizacion de gerencia.
                $tolerancia = (string) $this->config->get('app.caja.tolerancia_porcentaje', '1.00');
                $factorTolerancia = bcdiv($tolerancia, '100', 6);
                $excedeMxn = Money::compare($diferenciaMxn->absolute(), $esperadoMxn->absolute()->multiply($factorTolerancia)) === 1;
                $excedeUsd = Money::compare($diferenciaUsd->absolute(), $esperadoUsd->absolute()->multiply($factorTolerancia)) === 1;
                $excede = $excedeMxn || $excedeUsd;

                $autorizador = null;
                if ($excede) {
                    $autorizador = ($passwordAutorizacion !== null && $passwordAutorizacion !== '')
                        ? $this->autorizadorValido($passwordAutorizacion)
                        : null;
                    if ($autorizador === null) {
                        throw new ForbiddenException(
                            'La diferencia excede la tolerancia; se requiere autorización de gerencia (contraseña de un administrador o gerente activo).'
                        );
                    }
                }

                // Sello de no repudio en notas_cierre (el esquema no tiene columna
                // propia; la identidad queda tambien en registro_auditoria).
                $notasFinales = $notas !== null ? trim($notas) : '';
                if ($autorizador !== null) {
                    $sello = sprintf('Autorizado por %s (%s)', (string) $autorizador['email'], (string) $autorizador['rol']);
                    $notasFinales = $notasFinales !== '' ? $sello . ' | ' . $notasFinales : $sello;
                }

                $this->caja->cerrarCierre($cierreId, [
                    'total_ventas_efectivo_mxn' => $ventasMxn->amount(),
                    'total_ventas_efectivo_usd' => $ventasUsd->amount(),
                    'total_gastos_mxn' => $gastosMxn->amount(),
                    'efectivo_esperado_mxn' => $esperadoMxn->amount(),
                    'efectivo_esperado_usd' => $esperadoUsd->amount(),
                    'efectivo_real_mxn' => $realMxn->amount(),
                    'efectivo_real_usd' => $realUsd->amount(),
                    'diferencia_mxn' => $diferenciaMxn->amount(),
                    'diferencia_usd' => $diferenciaUsd->amount(),
                    'notas_cierre' => $notasFinales !== '' ? $notasFinales : null,
                ]);

                return [
                    'cierre_id' => $cierreId,
                    'excede' => $excede,
                    'autorizador' => $autorizador,
                    'montos' => [
                        'ventas_efectivo_mxn' => $ventasMxn->amount(),
                        'ventas_efectivo_usd' => $ventasUsd->amount(),
                        'gastos_mxn' => $gastosMxn->amount(),
                        'gastos_usd' => $gastosUsd->amount(),
                        'esperado_mxn' => $esperadoMxn->amount(),
                        'esperado_usd' => $esperadoUsd->amount(),
                        'diferencia_mxn' => $diferenciaMxn->amount(),
                        'diferencia_usd' => $diferenciaUsd->amount(),
                    ],
                ];
            }
        );

        $this->audit->log(
            'CAJA_CIERRE',
            'CIERRE_CAJA',
            (string) $resultado['cierre_id'],
            ['estado' => 'ABIERTA'],
            array_merge(['estado' => 'CERRADA'], $resultado['montos']),
            [
                'excede_tolerancia' => $resultado['excede'],
                'autorizado_por' => $resultado['autorizador'] !== null ? (string) $resultado['autorizador']['email'] : null,
                'cerrado_por' => $usuarioId,
            ]
        );

        $cierre = $this->caja->findOrFail((string) $resultado['cierre_id']);
        $cierre['desglose'] = $resultado['montos'];
        $cierre['desglose']['autorizado_por'] = $resultado['autorizador'] !== null
            ? (string) $resultado['autorizador']['email']
            : null;
        return $cierre;
    }

    /**
     * Pantalla de caja: sesion activa (o null) + totales parciales del turno.
     *
     * @return array<string, mixed>
     */
    public function resumenActual(): array
    {
        $sesion = $this->caja->sesionActiva();
        if ($sesion === null) {
            return [
                'sesion' => null,
                'ventas_efectivo_mxn' => '0.00',
                'ventas_efectivo_usd' => '0.00',
                'gastos_mxn' => '0.00',
                'gastos_usd' => '0.00',
                'esperado_mxn' => '0.00',
                'esperado_usd' => '0.00',
            ];
        }
        $resumen = $this->caja->resumen((string) $sesion['id']);
        $esperadoMxn = Money::fromString((string) $sesion['apertura_mxn'])
            ->add(Money::fromString($resumen['ventas_efectivo_mxn']))
            ->subtract(Money::fromString($resumen['gastos_mxn']));
        $esperadoUsd = Money::fromString((string) $sesion['apertura_usd'])
            ->add(Money::fromString($resumen['ventas_efectivo_usd']))
            ->subtract(Money::fromString($resumen['gastos_usd']));
        return [
            'sesion' => $sesion,
            'ventas_efectivo_mxn' => $resumen['ventas_efectivo_mxn'],
            'ventas_efectivo_usd' => $resumen['ventas_efectivo_usd'],
            'gastos_mxn' => $resumen['gastos_mxn'],
            'gastos_usd' => $resumen['gastos_usd'],
            'esperado_mxn' => $esperadoMxn->amount(),
            'esperado_usd' => $esperadoUsd->amount(),
        ];
    }

    /** Sesion activa (contrato para pantallas; null si la caja esta cerrada). */
    public function sesionActual(): ?array
    {
        return $this->caja->sesionActiva();
    }

    /**
     * Gastos del turno activo (paginados); lista vacia si no hay sesion.
     *
     * @return array{rows: array<int, array<string, mixed>>, total: int, pagina: int, por_pagina: int}
     */
    public function gastos(int $pagina = 1, ?int $porPagina = null): array
    {
        $sesion = $this->caja->sesionActiva();
        if ($sesion === null) {
            return ['rows' => [], 'total' => 0, 'pagina' => max(1, $pagina), 'por_pagina' => $porPagina ?? 20];
        }
        return $this->caja->gastos((string) $sesion['id'], $pagina, $porPagina ?? (int) $this->config->get('app.por_pagina', 20));
    }

    /**
     * Valida la contrasena de autorizacion contra los ADMIN/GERENTE activos
     * y no bloqueados. Recorrido de candidatos (pocos por diseno) con
     * verificacion en tiempo constante via PasswordHasher.
     *
     * @return array{id: string, email: string, nombre_completo: string, rol: string}|null
     */
    private function autorizadorValido(string $password): ?array
    {
        $filas = $this->db->query(
            'SELECT id, email, nombre_completo, rol, password_hash FROM usuarios'
            . ' WHERE rol IN (:rol_admin, :rol_gerente) AND activo = :activo AND bloqueado = :no_bloqueado',
            ['rol_admin' => 'ADMIN', 'rol_gerente' => 'GERENTE', 'activo' => 1, 'no_bloqueado' => 0]
        );
        foreach ($filas as $fila) {
            if ($this->hasher->verify($password, (string) $fila['password_hash'])) {
                return [
                    'id' => (string) $fila['id'],
                    'email' => (string) $fila['email'],
                    'nombre_completo' => (string) $fila['nombre_completo'],
                    'rol' => (string) $fila['rol'],
                ];
            }
        }
        return null;
    }
}
