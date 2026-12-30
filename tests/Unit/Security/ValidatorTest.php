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

namespace Cig\Tests\Unit\Security;

use Cig\Security\Validator;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;

final class ValidatorTest extends TestCase
{
    public function testRequired(): void
    {
        $v = Validator::make(['nombre' => ''], ['nombre' => 'required']);
        self::assertTrue($v->fails());
        self::assertSame('El campo nombre es obligatorio.', $v->errors()['nombre'][0]);
        self::assertFalse(Validator::make(['nombre' => 'x'], ['nombre' => 'required'])->fails());
        // Ausente tambien es obligatorio-fallido.
        self::assertTrue(Validator::make([], ['nombre' => 'required'])->fails());
        // '0' es un valor, no un vacio.
        self::assertFalse(Validator::make(['nombre' => '0'], ['nombre' => 'required'])->fails());
    }

    public function testNullPasaSinRequired(): void
    {
        $v = Validator::make(['nota' => null], ['nota' => 'max:5']);
        self::assertFalse($v->fails());
    }

    public function testEmail(): void
    {
        self::assertFalse(Validator::make(['correo' => 'a@b.mx'], ['correo' => 'email'])->fails());
        $v = Validator::make(['correo' => 'no-es-correo'], ['correo' => 'email']);
        self::assertTrue($v->fails());
        self::assertSame('El campo correo debe ser un correo electrónico válido.', $v->errors()['correo'][0]);
    }

    public function testMinParaStringsEsLongitud(): void
    {
        $v = Validator::make(['password' => 'abc'], ['password' => 'min:8']);
        self::assertTrue($v->fails());
        self::assertSame('El campo password debe tener al menos 8 caracteres.', $v->errors()['password'][0]);
        self::assertFalse(Validator::make(['password' => 'abcdefgh'], ['password' => 'min:8'])->fails());
    }

    public function testMinParaNumericosEsValor(): void
    {
        self::assertFalse(Validator::make(['cantidad' => 3], ['cantidad' => 'numeric|min:1'])->fails());
        $v = Validator::make(['cantidad' => 0], ['cantidad' => 'numeric|min:1']);
        self::assertTrue($v->fails());
        self::assertSame('El campo cantidad debe ser mayor o igual que 1.', $v->errors()['cantidad'][0]);
    }

    public function testMaxParaStringsYNumericos(): void
    {
        $v = Validator::make(['nombre' => 'abcdef'], ['nombre' => 'max:5']);
        self::assertTrue($v->fails());
        self::assertSame('El campo nombre no debe exceder 5 caracteres.', $v->errors()['nombre'][0]);
        $v2 = Validator::make(['porcentaje' => 150], ['porcentaje' => 'numeric|max:100']);
        self::assertTrue($v2->fails());
        self::assertSame('El campo porcentaje debe ser menor o igual que 100.', $v2->errors()['porcentaje'][0]);
    }

    public function testNumericAceptaNegativosDecimales(): void
    {
        self::assertFalse(Validator::make(['monto' => '-12.50'], ['monto' => 'numeric'])->fails());
        self::assertFalse(Validator::make(['monto' => 3.5], ['monto' => 'numeric'])->fails());
        self::assertFalse(Validator::make(['monto' => '10'], ['monto' => 'numeric'])->fails());
        $v = Validator::make(['monto' => 'abc'], ['monto' => 'numeric']);
        self::assertTrue($v->fails());
        self::assertSame('El campo monto debe ser numérico.', $v->errors()['monto'][0]);
    }

    public function testInteger(): void
    {
        self::assertFalse(Validator::make(['pagina' => '3'], ['pagina' => 'integer'])->fails());
        self::assertFalse(Validator::make(['pagina' => 3], ['pagina' => 'integer'])->fails());
        self::assertFalse(Validator::make(['pagina' => -3], ['pagina' => 'integer'])->fails());
        $v = Validator::make(['pagina' => '3.5'], ['pagina' => 'integer']);
        self::assertTrue($v->fails());
        self::assertSame('El campo pagina debe ser un número entero.', $v->errors()['pagina'][0]);
        self::assertTrue(Validator::make(['pagina' => 'x'], ['pagina' => 'integer'])->fails());
    }

    public function testDate(): void
    {
        self::assertFalse(Validator::make(['fecha' => '2026-12-30'], ['fecha' => 'date'])->fails());
        self::assertFalse(Validator::make(['fecha' => '2026-12-30 23:59:59'], ['fecha' => 'date'])->fails());
        // 31 de febrero no existe (el round-trip del formato lo detecta).
        $v = Validator::make(['fecha' => '2026-02-31'], ['fecha' => 'date']);
        self::assertTrue($v->fails());
        self::assertSame(
            'El campo fecha debe ser una fecha válida (YYYY-MM-DD o YYYY-MM-DD HH:MM:SS).',
            $v->errors()['fecha'][0]
        );
        self::assertTrue(Validator::make(['fecha' => '30/12/2026'], ['fecha' => 'date'])->fails());
    }

    public function testDateFormat(): void
    {
        $reglas = ['momento' => 'date_format:Y-m-d H:i:s'];
        self::assertFalse(Validator::make(['momento' => '2026-12-30 08:30:00'], $reglas)->fails());
        $v = Validator::make(['momento' => '2026-12-30'], $reglas);
        self::assertTrue($v->fails());
        self::assertSame('El campo momento no coincide con el formato Y-m-d H:i:s.', $v->errors()['momento'][0]);
    }

    public function testIn(): void
    {
        self::assertFalse(Validator::make(['rol' => 'ADMIN'], ['rol' => 'in:ADMIN,GERENTE,CAJERO'])->fails());
        $v = Validator::make(['rol' => 'HACKER'], ['rol' => 'in:ADMIN,GERENTE,CAJERO']);
        self::assertTrue($v->fails());
        self::assertSame('El campo rol debe ser uno de: ADMIN, GERENTE, CAJERO.', $v->errors()['rol'][0]);
    }

    public function testBoolean(): void
    {
        $reglas = ['activo' => 'boolean'];
        foreach ([true, false, 1, 0, '1', '0', 'true', 'false'] as $valor) {
            self::assertFalse(Validator::make(['activo' => $valor], $reglas)->fails(), 'acepta ' . var_export($valor, true));
        }
        $v = Validator::make(['activo' => 'si'], $reglas);
        self::assertTrue($v->fails());
        self::assertSame('El campo activo debe ser verdadero o falso.', $v->errors()['activo'][0]);
    }

    public function testMoney(): void
    {
        $reglas = ['monto' => 'money'];
        foreach (['1234.50', '10', '0', '-0.5', '99.9999', '12.3'] as $valor) {
            self::assertFalse(Validator::make(['monto' => $valor], $reglas)->fails(), 'acepta ' . $valor);
        }
        foreach (['1,234.50', '1.23456', 'abc', '1e5', '.50', '12.'] as $valor) {
            self::assertTrue(Validator::make(['monto' => $valor], $reglas)->fails(), 'rechaza ' . $valor);
        }
        $v = Validator::make(['monto' => '1,234.50'], $reglas);
        self::assertSame(
            'El campo monto debe ser un monto decimal válido (hasta 4 decimales, sin comas).',
            $v->errors()['monto'][0]
        );
        // Numericos nativos tambien valen.
        self::assertFalse(Validator::make(['monto' => 12.5], $reglas)->fails());
    }

    public function testMaxBytes(): void
    {
        // La e con tilde ocupa 2 bytes.
        self::assertFalse(Validator::make(['nota' => 'código'], ['nota' => 'max_bytes:7'])->fails());
        $v = Validator::make(['nota' => 'código'], ['nota' => 'max_bytes:6']);
        self::assertTrue($v->fails());
        self::assertSame('El campo nota no debe exceder 6 bytes.', $v->errors()['nota'][0]);
    }

    public function testRegex(): void
    {
        self::assertFalse(Validator::make(['codigo' => '287082'], ['codigo' => 'regex:/^[0-9]{6}$/'])->fails());
        $v = Validator::make(['codigo' => '28-70'], ['codigo' => 'regex:/^[0-9]{6}$/']);
        self::assertTrue($v->fails());
        self::assertSame('El formato del campo codigo es inválido.', $v->errors()['codigo'][0]);
    }

    public function testReglaDesconocidaLanza(): void
    {
        $this->expectException(InvalidArgumentException::class);
        Validator::make(['x' => '1'], ['x' => 'regla_inventada']);
    }

    public function testVariosErroresPorCampo(): void
    {
        $v = Validator::make(['email' => 'no-email'], ['email' => 'required|email']);
        self::assertSame(1, count($v->errors()['email']), 'email valido de formato no suma required');
        $v2 = Validator::make(['password' => 'a'], ['password' => 'required|min:8']);
        self::assertSame(1, count($v2->errors()['password']));
        $v3 = Validator::make(['codigo' => 'xy'], ['codigo' => 'required|regex:/^[0-9]{6}$/|max:1']);
        self::assertSame(2, count($v3->errors()['codigo']), 'acumula mensajes de varias reglas');
    }

    public function testValidatedFiltraCamposNoDeclarados(): void
    {
        $v = Validator::make(
            ['nombre' => 'Ana', 'campo_inyectado' => 'DROP TABLE', 'edad' => 30],
            ['nombre' => 'required', 'edad' => 'integer']
        );
        self::assertFalse($v->fails());
        $datos = $v->validated();
        self::assertSame(['nombre', 'edad'], array_keys($datos));
        self::assertArrayNotHasKey('campo_inyectado', $datos);
    }

    public function testValidatedSaneaStrings(): void
    {
        $v = Validator::make(
            ['nombre' => '  Ana <b>Bold</b> <script>alert(1)</script> '],
            ['nombre' => 'required']
        );
        $datos = $v->validated();
        // trim + strip_tags: las etiquetas desaparecen; el texto (incluso el de
        // dentro del script) se conserva, por eso las vistas SIEMPRE escapan con e().
        self::assertSame('Ana Bold alert(1)', $datos['nombre']);
    }

    public function testValidatedNoIncluyeCamposFallidos(): void
    {
        $v = Validator::make(['bueno' => 'ok', 'malo' => 'xx'], ['bueno' => 'required', 'malo' => 'min:5']);
        self::assertTrue($v->fails());
        self::assertSame(['bueno' => 'ok'], $v->validated());
    }

    public function testValidatedConservaTiposNoString(): void
    {
        $v = Validator::make(['cantidad' => 3, 'activo' => true, 'items' => ['a', 'b']], [
            'cantidad' => 'integer',
            'activo' => 'boolean',
            'items' => 'required',
        ]);
        $datos = $v->validated();
        self::assertSame(3, $datos['cantidad']);
        self::assertTrue($datos['activo']);
        self::assertSame(['a', 'b'], $datos['items']);
    }
}
