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
use Cig\Security\AuditLogger;
use Cig\Security\SessionManager;
use Cig\Tests\Support\DbHelper;
use PHPUnit\Framework\TestCase;

final class AuditLoggerTest extends TestCase
{
    private DatabaseInterface $db;
    private AuditLogger $audit;

    protected function setUp(): void
    {
        $config = DbHelper::config();
        $this->db = DbHelper::crear();
        $this->audit = new AuditLogger($this->db, $config);
        $_SESSION = [];
        $_SERVER['REMOTE_ADDR'] = '192.168.1.77';
        $_SERVER['HTTP_USER_AGENT'] = 'PHPUnit-Agent';
    }

    protected function tearDown(): void
    {
        $_SESSION = [];
    }

    public function testInsertaFilaConUsuarioSistema(): void
    {
        $this->audit->log('CREAR', 'productos', 'abc123', null, ['nombre' => 'Hamburguesa'], ['origen' => 'prueba']);
        $fila = $this->db->queryOne("SELECT * FROM registro_auditoria WHERE accion = 'CREAR'");
        self::assertNotNull($fila);
        self::assertSame('SISTEMA', $fila['usuario_id']);
        self::assertSame('productos', $fila['tipo_entidad']);
        self::assertSame('abc123', $fila['entidad_id']);
        self::assertSame('192.168.1.77', $fila['ip_address']);
        self::assertSame('PHPUnit-Agent', $fila['user_agent']);
        // Estado null se guarda como '{}' EXACTO, nunca cadena vacia.
        self::assertSame('{}', $fila['estado_anterior']);
        $nuevo = json_decode((string) $fila['estado_nuevo'], true);
        self::assertSame('Hamburguesa', $nuevo['nombre']);
        $metadatos = json_decode((string) $fila['metadatos'], true);
        self::assertSame('prueba', $metadatos['origen']);
    }

    public function testSaneaClavesSensiblesDeFormaRecursiva(): void
    {
        $this->audit->log('ACTUALIZAR', 'usuarios', 'u1', [
            'password' => 'secreta123',
            'datos' => ['Token' => 'abc', 'API_KEY' => 'zzz', 'nombre' => 'Ana'],
        ], [
            'codigo_totp' => '287082',
            'nota' => 'visible',
        ]);
        $fila = $this->db->queryOne("SELECT * FROM registro_auditoria WHERE accion = 'ACTUALIZAR'");
        $anterior = json_decode((string) $fila['estado_anterior'], true);
        self::assertSame('***', $anterior['password']);
        self::assertSame('***', $anterior['datos']['Token'], 'case-insensitive');
        self::assertSame('***', $anterior['datos']['API_KEY']);
        self::assertSame('Ana', $anterior['datos']['nombre'], 'claves normales intactas');
        $nuevo = json_decode((string) $fila['estado_nuevo'], true);
        self::assertSame('***', $nuevo['codigo_totp']);
        self::assertSame('visible', $nuevo['nota']);
    }

    public function testSanearEsPublicoYDeterminista(): void
    {
        $sano = $this->audit->sanear(['password' => 'x', 'a' => ['secret' => 'y', 'ok' => 1]]);
        self::assertSame(['password' => '***', 'a' => ['secret' => '***', 'ok' => 1]], $sano);
    }

    public function testConSesionRegistraElUsuario(): void
    {
        $config = DbHelper::config();
        $sesion = new SessionManager($config);
        $sesion->start();
        $sesion->iniciarSesionUsuario(['id' => 'usuario123', 'rol' => 'ADMIN']);
        $audit = new AuditLogger($this->db, $config, $sesion);
        $audit->log('BORRAR', 'productos', 'p9');
        $fila = $this->db->queryOne("SELECT * FROM registro_auditoria WHERE accion = 'BORRAR'");
        self::assertSame('usuario123', $fila['usuario_id']);
    }

    public function testNuncaLanzaHaciaArriba(): void
    {
        // Sin tabla de auditoria: el INSERT falla pero log() se traga el error.
        $this->db->execute('DROP TABLE registro_auditoria');
        $this->audit->log('CREAR', 'productos', 'abc');
        self::assertTrue(true, 'la auditoria no rompe la operacion auditada');
    }

    public function testJsonNuncaVacio(): void
    {
        $this->audit->log('ACCESO_ESCRITURA', 'ruta', 'POST /api/ventas', null, null, []);
        $fila = $this->db->queryOne("SELECT * FROM registro_auditoria WHERE accion = 'ACCESO_ESCRITURA'");
        foreach (['estado_anterior', 'estado_nuevo', 'metadatos'] as $columna) {
            self::assertSame('{}', $fila[$columna], $columna . ' nunca es cadena vacia');
        }
    }
}

// La sesión debe iniciarse al CARGAR este archivo: PHPUnit imprime su
// encabezado después de cargar las clases de prueba y, una vez enviada la
// salida, PHP ya no puede fijar la cookie de sesión.
if (session_status() !== PHP_SESSION_ACTIVE) {
    @session_start();
}
