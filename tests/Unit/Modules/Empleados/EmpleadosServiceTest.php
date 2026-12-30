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

namespace Cig\Tests\Unit\Modules\Empleados;

use Cig\Core\ConflictException;
use Cig\Core\Database\DatabaseInterface;
use Cig\Core\NotFoundException;
use Cig\Core\ValidationException;
use Cig\Modules\Empleados\EmpleadosService;
use Cig\Tests\Support\ModulosDbHelper;
use PHPUnit\Framework\TestCase;

/**
 * Pruebas del servicio de Empleados: CRUD, secuencia EMP-####, reglas de
 * cambio de estado (BAJA exige motivo y cero usuarios activos), unicidad de
 * puestos/departamentos e historial por auditoría.
 */
final class EmpleadosServiceTest extends TestCase
{
    private DatabaseInterface $db;

    private EmpleadosService $service;

    protected function setUp(): void
    {
        $this->db = ModulosDbHelper::db();
        $this->service = ModulosDbHelper::empleadosService($this->db);
    }

    public function testCrearGeneraCodigoSecuencialEmp0001YEmp0002(): void
    {
        $primero = $this->service->crear([
            'nombre' => 'Maria',
            'apellido_paterno' => 'Lopez',
        ], 'u-test');
        self::assertSame('EMP-0001', (string) $primero['codigo_empleado']);
        self::assertSame('ACTIVO', (string) $primero['estado']);

        $segundo = $this->service->crear([
            'nombre' => 'Juan',
            'apellido_paterno' => 'Perez',
        ], 'u-test');
        self::assertSame('EMP-0002', (string) $segundo['codigo_empleado']);
    }

    public function testCrearCompletaNombresDePuestoYDepartamento(): void
    {
        $departamento = ModulosDbHelper::seedDepartamento($this->db, ['nombre' => 'Cocina']);
        $puesto = ModulosDbHelper::seedPuesto($this->db, ['nombre' => 'Chef']);

        $empleado = $this->service->crear([
            'nombre' => 'Maria',
            'apellido_paterno' => 'Lopez',
            'departamento_id' => $departamento['id'],
            'puesto_id' => $puesto['id'],
        ], 'u-test');

        self::assertSame('Cocina', (string) $empleado['departamento_nombre']);
        self::assertSame('Chef', (string) $empleado['puesto_nombre']);
    }

    public function testCrearConPuestoInexistenteTraduceFkAValidacion(): void
    {
        $this->expectException(ValidationException::class);
        $this->expectExceptionMessage('El puesto o departamento indicado no existe.');
        $this->service->crear([
            'nombre' => 'Maria',
            'apellido_paterno' => 'Lopez',
            'puesto_id' => 'puesto-inexistente-0000000000',
        ], 'u-test');
    }

    public function testCrearExigeNombreYApellido(): void
    {
        $this->expectException(ValidationException::class);
        $this->service->crear(['nombre' => 'Solo nombre'], 'u-test');
    }

    public function testListarFiltraPorEstadoYBusqueda(): void
    {
        $this->service->crear(['nombre' => 'Maria', 'apellido_paterno' => 'Lopez'], 'u');
        $this->service->crear(['nombre' => 'Juan', 'apellido_paterno' => 'Perez'], 'u');
        $this->service->cambiarEstado(
            (string) $this->db->queryOne("SELECT id FROM empleados WHERE nombre = 'Juan'")['id'],
            'INACTIVO',
            null,
            'u'
        );

        $todos = $this->service->listar([]);
        self::assertSame(2, $todos['total']);

        $activos = $this->service->listar(['estado' => 'ACTIVO']);
        self::assertSame(1, $activos['total']);
        self::assertSame('Maria', (string) $activos['data'][0]['nombre']);

        $busqueda = $this->service->listar(['buscar' => 'jua']);
        self::assertSame(1, $busqueda['total']);
        self::assertSame('Juan', (string) $busqueda['data'][0]['nombre']);

        $porCodigo = $this->service->listar(['buscar' => 'EMP-0002']);
        self::assertSame(1, $porCodigo['total']);
    }

    public function testListarEstadoInvalidoLanza422(): void
    {
        $this->expectException(ValidationException::class);
        $this->service->listar(['estado' => 'INEXISTENTE']);
    }

    public function testActualizarModificaCamposParcialmente(): void
    {
        $empleado = $this->service->crear(['nombre' => 'Maria', 'apellido_paterno' => 'Lopez'], 'u');

        $actualizado = $this->service->actualizar((string) $empleado['id'], ['telefono' => '6641234567'], 'u');
        self::assertSame('6641234567', (string) $actualizado['telefono']);
        self::assertSame('Maria', (string) $actualizado['nombre']);
    }

    public function testVerEmpleadoInexistenteLanza404(): void
    {
        $this->expectException(NotFoundException::class);
        $this->service->ver('empleado-inexistente-000000000');
    }

    public function testCambiarEstadoABajaSinMotivoFalla(): void
    {
        $empleado = $this->service->crear(['nombre' => 'Maria', 'apellido_paterno' => 'Lopez'], 'u');

        $this->expectException(ValidationException::class);
        $this->expectExceptionMessage('El motivo de baja es obligatorio');
        $this->service->cambiarEstado((string) $empleado['id'], 'BAJA', null, 'u');
    }

    public function testCambiarEstadoABajaConUsuarioActivoFalla(): void
    {
        $empleado = $this->service->crear(['nombre' => 'Maria', 'apellido_paterno' => 'Lopez'], 'u');
        ModulosDbHelper::seedUsuario($this->db, [
            'email' => 'operativo@cig.test',
            'rol' => 'CAJERO',
            'empleado_id' => $empleado['id'],
            'activo' => 1,
        ]);

        try {
            $this->service->cambiarEstado((string) $empleado['id'], 'BAJA', 'Renuncia', 'u');
            self::fail('Debio lanzar ConflictException.');
        } catch (ConflictException $e) {
            self::assertSame('El empleado tiene usuarios asociados; desactívelos primero.', $e->getMessage());
        }
        // El empleado sigue ACTIVO: la baja no se aplicó.
        self::assertSame('ACTIVO', (string) $this->service->ver((string) $empleado['id'])['estado']);
    }

    public function testCambiarEstadoABajaConUsuarioInactivoYMotivoOkYAudita(): void
    {
        $empleado = $this->service->crear(['nombre' => 'Maria', 'apellido_paterno' => 'Lopez'], 'u');
        ModulosDbHelper::seedUsuario($this->db, [
            'email' => 'operativo@cig.test',
            'rol' => 'CAJERO',
            'empleado_id' => $empleado['id'],
            'activo' => 0, // desactivado primero, como exige la regla
        ]);

        $this->service->cambiarEstado((string) $empleado['id'], 'BAJA', 'Renuncia voluntaria', 'u');

        $fila = $this->service->ver((string) $empleado['id']);
        self::assertSame('BAJA', (string) $fila['estado']);
        self::assertSame('Renuncia voluntaria', (string) $fila['motivo_baja']);

        // HISTORIAL POR AUDITORÍA: el cambio quedó registrado con estados.
        $auditoria = $this->db->queryOne(
            "SELECT estado_anterior, estado_nuevo FROM registro_auditoria"
            . " WHERE accion = 'CAMBIO_ESTADO' AND tipo_entidad = 'empleados' AND entidad_id = :id",
            ['id' => (string) $empleado['id']]
        );
        self::assertNotNull($auditoria, 'El cambio de estado debe quedar en registro_auditoria.');
        self::assertSame('{"estado":"ACTIVO"}', (string) $auditoria['estado_anterior']);
        self::assertStringContainsString('"BAJA"', (string) $auditoria['estado_nuevo']);
    }

    public function testEmpleadoEnBajaNoSeReactiva(): void
    {
        $empleado = $this->service->crear(['nombre' => 'Maria', 'apellido_paterno' => 'Lopez'], 'u');
        $this->service->cambiarEstado((string) $empleado['id'], 'BAJA', 'Renuncia', 'u');

        $this->expectException(ConflictException::class);
        $this->expectExceptionMessage('no puede reactivarse');
        $this->service->cambiarEstado((string) $empleado['id'], 'ACTIVO', null, 'u');
    }

    public function testCambiarEstadoInvalidoLanza422(): void
    {
        $empleado = $this->service->crear(['nombre' => 'Maria', 'apellido_paterno' => 'Lopez'], 'u');
        $this->expectException(ValidationException::class);
        $this->service->cambiarEstado((string) $empleado['id'], 'VACACIONES', null, 'u');
    }

    // ==========================================================================
    // Puestos y departamentos
    // ==========================================================================

    public function testPuestoNombreDuplicadoLanza409(): void
    {
        $this->service->crearPuesto(['nombre' => 'Mesero'], 'u');
        $this->expectException(ConflictException::class);
        $this->expectExceptionMessage('Ya existe un puesto con ese nombre.');
        $this->service->crearPuesto(['nombre' => 'Mesero'], 'u');
    }

    public function testPuestoSeActualizaYSuNombrePuedeMantenerse(): void
    {
        $puesto = $this->service->crearPuesto(['nombre' => 'Mesero'], 'u');
        $actualizado = $this->service->actualizarPuesto((string) $puesto['id'], [
            'descripcion' => 'Atencion a comensales',
            'nombre' => 'Mesero', // mismo nombre: no es conflicto consigo mismo
        ], 'u');
        self::assertSame('Atencion a comensales', (string) $actualizado['descripcion']);
    }

    public function testEliminarPuestoConEmpleadosFalla(): void
    {
        $puesto = $this->service->crearPuesto(['nombre' => 'Mesero'], 'u');
        ModulosDbHelper::seedEmpleado($this->db, ['puesto_id' => $puesto['id']]);

        $this->expectException(ConflictException::class);
        $this->expectExceptionMessage('reasigne');
        $this->service->eliminarPuesto((string) $puesto['id'], 'u');
    }

    public function testEliminarPuestoLibreEsBajaLogica(): void
    {
        $puesto = $this->service->crearPuesto(['nombre' => 'Mesero'], 'u');
        $this->service->eliminarPuesto((string) $puesto['id'], 'u');

        // Desaparece del listado (solo activos) pero la fila sigue.
        self::assertSame([], $this->service->listarPuestos());
        $fila = $this->db->queryOne('SELECT activo FROM puestos WHERE id = :id', ['id' => $puesto['id']]);
        self::assertSame(0, (int) $fila['activo']);
    }

    public function testDepartamentoNombreDuplicadoLanza409(): void
    {
        $this->service->crearDepartamento(['nombre' => 'Cocina'], 'u');
        $this->expectException(ConflictException::class);
        $this->service->crearDepartamento(['nombre' => 'Cocina'], 'u');
    }

    public function testListarPuestosYDepartamentosIncluyenConteo(): void
    {
        $departamento = $this->service->crearDepartamento(['nombre' => 'Cocina'], 'u');
        ModulosDbHelper::seedEmpleado($this->db, ['departamento_id' => $departamento['id']]);

        $departamentos = $this->service->listarDepartamentos();
        self::assertSame(1, $departamentos[0]['empleados_total']);
    }
}
