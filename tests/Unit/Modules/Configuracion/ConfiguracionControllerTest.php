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

namespace Cig\Tests\Unit\Modules\Configuracion;

use Cig\Core\Config;
use Cig\Core\ConfigWriter;
use Cig\Core\Database\DatabaseInterface;
use Cig\Core\Request;
use Cig\Core\ValidationException;
use Cig\Modules\Configuracion\ConfiguracionController;
use Cig\Security\AuditLogger;
use Cig\Security\Cipher;
use Cig\Security\MfaService;
use Cig\Security\PasswordHasher;
use Cig\Security\SessionManager;
use Cig\Tests\Support\DbHelper;
use PHPUnit\Framework\TestCase;

/**
 * Controller de Configuracion con peticiones directas (roles los valida el
 * middleware, fuera del alcance aqui). La persistencia NO toca config/ real:
 * se escribe un config/app.php en un directorio temporal y la configuracion
 * en memoria viene de Config::fromArray (DbHelper::config).
 */
final class ConfiguracionControllerTest extends TestCase
{
    private DatabaseInterface $db;
    private Config $config;
    private ConfiguracionController $controller;
    private string $tmpDir;
    private string $usuarioId = 'aabbccddeeff001122334455';

    protected function setUp(): void
    {
        $this->db = DbHelper::crear();
        $this->config = DbHelper::config();
        $this->tmpDir = sys_get_temp_dir() . '/cigcfg-' . bin2hex(random_bytes(4));
        mkdir($this->tmpDir);
        $writer = new ConfigWriter($this->tmpDir);
        // app.php inicial en el directorio temporal (lo que merge() leerá).
        $writer->write('app', $this->config->section('app'));

        $this->controller = new ConfiguracionController(
            $this->config,
            $writer,
            new MfaService($this->db, $this->config, new Cipher($this->config)),
            new PasswordHasher($this->config),
            new AuditLogger($this->db, $this->config),
            new SessionManager($this->config)
        );

        // Sesion activa para SessionManager->usuario() (patron de CajaControllerTest).
        if (session_status() !== PHP_SESSION_ACTIVE) {
            @session_start();
        }
        $_SESSION = [
            'usuario' => ['id' => $this->usuarioId, 'email' => 'admin@cig.test', 'rol' => 'ADMIN'],
            '_last_activity' => time(),
        ];
    }

    protected function tearDown(): void
    {
        $_SESSION = [];
        @unlink($this->tmpDir . '/app.php');
        @rmdir($this->tmpDir);
    }

    /**
     * @param array<string, mixed> $cuerpo
     */
    private function put(array $cuerpo): Request
    {
        return Request::make('PUT', '/api/configuracion', [], $cuerpo);
    }

    /** @return array<string, mixed> */
    private function decodificar(mixed $response): array
    {
        return (array) json_decode($response->body(), true);
    }

    public function testGetDevuelveShapeCompleto(): void
    {
        $respuesta = $this->controller->index(Request::make('GET', '/api/configuracion'), []);
        self::assertSame(200, $respuesta->status());

        $data = $this->decodificar($respuesta)['data'];
        self::assertSame(
            ['url', 'timezone', 'moneda', 'iva', 'tema', 'por_pagina', 'propina_sugerida', 'reserva_duracion_minutos', 'caja'],
            array_keys($data['general'])
        );
        self::assertSame(['tasa', 'incluido_en_precio'], array_keys($data['general']['iva']));
        self::assertSame(['tolerancia_porcentaje'], array_keys($data['general']['caja']));
        self::assertSame('MXN', $data['general']['moneda']);
        self::assertSame('16.00', $data['general']['iva']['tasa']);
        self::assertTrue($data['general']['iva']['incluido_en_precio']);
        self::assertArrayHasKey('theme-light', $data['temas']);
        self::assertIsArray($data['mfa']);
        self::assertContains($data['algoritmo_password'], ['argon2id', 'argon2i', 'bcrypt'], 'algoritmo informativo');
    }

    public function testPutConClavesValidasPersisteEnArchivoTemporal(): void
    {
        // Correccion TASK-PENTEST-001: la URL del sistema debe ser completa
        // con esquema; el hostname suelto ya no es un valor aceptable.
        $respuesta = $this->controller->update($this->put([
            'url' => 'https://cig.midominio.com',
            'moneda' => 'USD',
            'iva.tasa' => '8.00',
            'por_pagina' => 50,
            'tema' => 'theme-dark',
        ]), []);
        self::assertSame(200, $respuesta->status());

        $general = $this->decodificar($respuesta)['data']['general'];
        self::assertSame('https://cig.midominio.com', $general['url']);
        self::assertSame('USD', $general['moneda']);
        self::assertSame('8.00', $general['iva']['tasa']);
        self::assertSame(50, $general['por_pagina']);
        self::assertSame('theme-dark', $general['tema']);

        // Persistencia real en el archivo temporal (merge con nesting intacto).
        $archivo = (string) file_get_contents($this->tmpDir . '/app.php');
        self::assertStringContainsString("'moneda' => 'USD'", $archivo);
        self::assertStringContainsString("'tasa' => '8.00'", $archivo);
        self::assertStringContainsString("'incluido_en_precio' => true", $archivo, 'merge conserva subclaves no tocadas');
        self::assertStringContainsString("'por_pagina' => 50", $archivo);
        // Y refleja en memoria (Config->set).
        self::assertSame('USD', $this->config->get('app.moneda'));

        // Auditoria de la actualizacion.
        $auditoria = $this->db->queryOne(
            "SELECT accion, estado_anterior, estado_nuevo FROM registro_auditoria"
            . " WHERE accion = 'CONFIGURACION_ACTUALIZADA'"
        );
        self::assertNotNull($auditoria);
        self::assertSame('MXN', json_decode((string) $auditoria['estado_anterior'], true)['moneda']);
        self::assertSame('USD', json_decode((string) $auditoria['estado_nuevo'], true)['moneda']);
    }

    public function testPutAceptaIvaAnidado(): void
    {
        $respuesta = $this->controller->update($this->put([
            'iva' => ['tasa' => '10.00', 'incluido_en_precio' => false],
        ]), []);
        $general = $this->decodificar($respuesta)['data']['general'];
        self::assertSame('10.00', $general['iva']['tasa']);
        self::assertFalse($general['iva']['incluido_en_precio']);
    }

    public function testPutClaveNoEditableRechazada(): void
    {
        try {
            $this->controller->update($this->put(['folio_inicial' => 5]), []);
            self::fail('Clave no editable debe dar 422.');
        } catch (ValidationException $e) {
            self::assertSame(['folio_inicial' => ['Clave no editable: folio_inicial']], $e->errors());
        }
    }

    public function testPutTimezoneInvalidaRechazada(): void
    {
        try {
            $this->controller->update($this->put(['timezone' => 'Marte/NuevaYork']), []);
            self::fail('Timezone invalida debe dar 422.');
        } catch (ValidationException $e) {
            self::assertArrayHasKey('timezone', $e->errors());
        }
    }

    public function testPutValidacionesDeRango(): void
    {
        // moneda invalida, por_pagina fuera de rango, iva.tasa > 100 y, desde
        // la correccion TASK-PENTEST-001, hostname suelto en la URL (antes el
        // valor con esquema era el rechazado: codificaba el bug de /localhost).
        try {
            $this->controller->update($this->put([
                'moneda' => 'EUR',
                'por_pagina' => 200,
                'iva.tasa' => '150.00',
                'url' => 'esquema.com',
            ]), []);
            self::fail('Valores invalidos deben dar 422.');
        } catch (ValidationException $e) {
            $errores = $e->errors();
            self::assertArrayHasKey('moneda', $errores);
            self::assertArrayHasKey('por_pagina', $errores);
            self::assertArrayHasKey('iva.tasa', $errores);
            self::assertArrayHasKey('url', $errores, 'la URL no admite hostname suelto');
        }
    }

    /**
     * Regresion de seguridad TASK-PENTEST-001-30-12-2026: la URL del sistema
     * solo acepta '' (vacia) o una URL COMPLETA con esquema http/https.
     * El hostname suelto ('localhost', 'cig.midominio.com') que producia las
     * rutas rotas '/localhost/...' debe rechazarse con 422.
     */
    public function testPutUrlSoloCompletaOVacia(): void
    {
        // Hostname suelto: rechazado.
        try {
            $this->controller->update($this->put(['url' => 'localhost']), []);
            self::fail('Hostname suelto debe rechazarse.');
        } catch (ValidationException $e) {
            self::assertArrayHasKey('url', $e->errors());
        }
        try {
            $this->controller->update($this->put(['url' => 'cig.midominio.com:8443']), []);
            self::fail('Hostname suelto con puerto debe rechazarse.');
        } catch (ValidationException $e) {
            self::assertArrayHasKey('url', $e->errors());
        }
        // Esquema no http/https: rechazado.
        try {
            $this->controller->update($this->put(['url' => 'ftp://cig.midominio.com']), []);
            self::fail('Esquema ftp debe rechazarse.');
        } catch (ValidationException $e) {
            self::assertArrayHasKey('url', $e->errors());
        }
        // URL completa: aceptada.
        $respuesta = $this->controller->update($this->put(['url' => 'https://cig.midominio.com']), []);
        self::assertSame(200, $respuesta->status());
        self::assertSame(
            'https://cig.midominio.com',
            $this->decodificar($respuesta)['data']['general']['url']
        );
        // Vacia: aceptada (la base_url nunca depende de app.url).
        $respuesta = $this->controller->update($this->put(['url' => '']), []);
        self::assertSame(200, $respuesta->status());
        self::assertSame('', $this->decodificar($respuesta)['data']['general']['url']);
    }

    public function testMfaGetYPut(): void
    {
        $get = $this->controller->mfaIndex(Request::make('GET', '/api/configuracion/mfa'), []);
        self::assertSame([], $this->decodificar($get)['data']['politicas'], 'sin politicas sembradas');

        $put = $this->controller->mfaUpdate(Request::make('PUT', '/api/configuracion/mfa', [], [
            'politicas' => [
                ['rol' => 'ADMIN', 'requerido' => true],
                ['rol' => 'CAJERO', 'requerido' => false],
            ],
        ]), []);
        $politicas = $this->decodificar($put)['data']['politicas'];
        self::assertCount(2, $politicas);
        $porRol = [];
        foreach ($politicas as $fila) {
            $porRol[(string) $fila['rol']] = (bool) filter_var($fila['requerido'], FILTER_VALIDATE_BOOL);
        }
        self::assertTrue($porRol['ADMIN']);
        self::assertFalse($porRol['CAJERO']);

        // Persistido en mfa_config y auditado.
        $fila = $this->db->queryOne("SELECT requerido FROM mfa_config WHERE rol = 'ADMIN'");
        self::assertSame('1', (string) $fila['requerido']);
        $audit = $this->db->queryOne("SELECT accion FROM registro_auditoria WHERE accion = 'MFA_POLITICA_ACTUALIZADA'");
        self::assertNotNull($audit);
    }

    public function testMfaPutRolInvalidoRechazado(): void
    {
        $this->expectException(ValidationException::class);
        $this->controller->mfaUpdate(Request::make('PUT', '/api/configuracion/mfa', [], [
            'politicas' => [['rol' => 'DUEÑO', 'requerido' => true]],
        ]), []);
    }
}
