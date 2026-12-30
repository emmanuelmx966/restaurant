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

namespace Cig\Tests\Integration\Security;

use Cig\Core\Database\DatabaseInterface;
use Cig\Core\ValidationException;
use Cig\Security\Cipher;
use Cig\Security\MfaService;
use Cig\Security\Totp;
use Cig\Tests\Support\DbHelper;
use PHPUnit\Framework\TestCase;

final class MfaServiceTest extends TestCase
{
    private DatabaseInterface $db;
    private MfaService $mfa;
    private Totp $totp;
    private string $usuarioId;

    protected function setUp(): void
    {
        $config = DbHelper::config();
        $this->db = DbHelper::crear();
        $this->mfa = new MfaService($this->db, $config, new Cipher($config));
        $this->totp = new Totp($config);
        $usuario = DbHelper::seedUsuario($this->db, $config);
        $this->usuarioId = (string) $usuario['id'];
    }

    public function testGenerarSecretPendienteGuardaCifrado(): void
    {
        $pendiente = $this->mfa->generarSecretPendiente($this->usuarioId);
        self::assertMatchesRegularExpression('/^[A-Z2-7]{32}$/', $pendiente['secreto']);
        self::assertStringStartsWith('otpauth://totp/', $pendiente['uri']);
        self::assertStringContainsString('secret=' . $pendiente['secreto'], $pendiente['uri']);

        $fila = $this->db->queryOne(
            'SELECT secreto_cifrado, activo FROM user_mfa WHERE usuario_id = :id',
            ['id' => $this->usuarioId]
        );
        self::assertNotNull($fila);
        self::assertSame(0, (int) $fila['activo'], 'el secreto pendiente nace inactivo');
        // El secreto en claro NO aparece en la base de datos.
        self::assertStringNotContainsString($pendiente['secreto'], (string) $fila['secreto_cifrado']);
        // Y el blob guardado descifra exactamente al secreto entregado.
        $cipher = new Cipher(DbHelper::config());
        self::assertSame($pendiente['secreto'], $cipher->decrypt((string) $fila['secreto_cifrado']));
    }

    public function testGenerarSecretPendienteReemplazaElAnterior(): void
    {
        $a = $this->mfa->generarSecretPendiente($this->usuarioId);
        $b = $this->mfa->generarSecretPendiente($this->usuarioId);
        self::assertNotSame($a['secreto'], $b['secreto']);
        $total = $this->db->scalar(
            'SELECT COUNT(*) FROM user_mfa WHERE usuario_id = :id',
            ['id' => $this->usuarioId]
        );
        self::assertSame(1, (int) $total, 'upsert: una sola fila por usuario');
    }

    public function testActivarConCodigoCorrecto(): void
    {
        $pendiente = $this->mfa->generarSecretPendiente($this->usuarioId);
        $this->mfa->activar($this->usuarioId, $this->totp->code($pendiente['secreto']));
        self::assertTrue($this->mfa->usuarioConMfa($this->usuarioId));
        $fila = $this->db->queryOne(
            'SELECT activo FROM user_mfa WHERE usuario_id = :id',
            ['id' => $this->usuarioId]
        );
        self::assertSame(1, (int) $fila['activo']);
    }

    public function testActivarConCodigoIncorrectoLanza(): void
    {
        $pendiente = $this->mfa->generarSecretPendiente($this->usuarioId);
        $correcto = $this->totp->code($pendiente['secreto']);
        $incorrecto = sprintf('%06d', ((int) $correcto + 1) % 1000000);
        try {
            $this->mfa->activar($this->usuarioId, $incorrecto);
            self::fail('Se esperaba ValidationException con codigo incorrecto.');
        } catch (ValidationException $e) {
            self::assertArrayHasKey('codigo_totp', $e->errors());
        }
        self::assertFalse($this->mfa->usuarioConMfa($this->usuarioId), 'sigue inactivo tras el fallo');
    }

    public function testActivarSinPendienteLanza(): void
    {
        $this->expectException(ValidationException::class);
        $this->mfa->activar($this->usuarioId, '287082');
    }

    public function testVerificarLogin(): void
    {
        self::assertFalse($this->mfa->verificarLogin($this->usuarioId, '287082'), 'sin MFA devuelve false');
        $pendiente = $this->mfa->generarSecretPendiente($this->usuarioId);
        // Pendiente (activo=false) todavia no exige codigo en el login.
        self::assertFalse($this->mfa->usuarioConMfa($this->usuarioId));
        $this->mfa->activar($this->usuarioId, $this->totp->code($pendiente['secreto']));
        $correcto = $this->totp->code($pendiente['secreto']);
        $incorrecto = sprintf('%06d', ((int) $correcto + 1) % 1000000);
        self::assertTrue($this->mfa->verificarLogin($this->usuarioId, $correcto));
        self::assertFalse($this->mfa->verificarLogin($this->usuarioId, $incorrecto));
    }

    public function testDesactivarBorraLaFila(): void
    {
        $pendiente = $this->mfa->generarSecretPendiente($this->usuarioId);
        $this->mfa->activar($this->usuarioId, $this->totp->code($pendiente['secreto']));
        $this->mfa->desactivar($this->usuarioId);
        self::assertFalse($this->mfa->usuarioConMfa($this->usuarioId));
        $total = $this->db->scalar(
            'SELECT COUNT(*) FROM user_mfa WHERE usuario_id = :id',
            ['id' => $this->usuarioId]
        );
        self::assertSame(0, (int) $total);
    }

    public function testPoliticaPorRol(): void
    {
        self::assertFalse($this->mfa->rolRequiereMfa('ADMIN'), 'sin fila de politica no exige');
        $this->mfa->setPolitica('ADMIN', true);
        self::assertTrue($this->mfa->rolRequiereMfa('ADMIN'));
        // Upsert: cambiar a false en la misma fila.
        $this->mfa->setPolitica('ADMIN', false);
        self::assertFalse($this->mfa->rolRequiereMfa('ADMIN'));
        $this->mfa->setPolitica('GERENTE', true);
        $filas = $this->mfa->politicas();
        self::assertCount(2, $filas);
        $roles = array_column($filas, 'rol');
        self::assertContains('ADMIN', $roles);
        self::assertContains('GERENTE', $roles);
        $total = $this->db->scalar("SELECT COUNT(*) FROM mfa_config WHERE rol = 'GERENTE'");
        self::assertSame(1, (int) $total, 'una fila por rol (unique)');
    }
}
