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
 * es posible mediante procesos legales. El uso, copia, modificación o distribución no
 * autorizada está estrictamente prohibida.
 * @version 0.1.0
 * @creation date 2026-12-30
 * @latest edition 2026-12-31
 */

declare(strict_types=1);

/*
 * Instalador web de CIG RESTAURANT: front controller propio en un solo archivo.
 * El instalador se deshabilita solo al terminar: crea install.lock y renombra
 * public/install a public/install_disabled. Si el renombrado falla por permisos,
 * el lock impide cualquier reejecución y se muestra el aviso para hacerlo manual.
 * Requisitos verificados aquí: PHP 8.1+, PDO mysql o pgsql, permisos de escritura
 * en config/ y en la raíz del proyecto (.env, install.log).
 */

require_once dirname(__DIR__, 2) . '/bootstrap/autoload.php';

use Cig\Core\Config;
use Cig\Core\ConfigWriter;
use Cig\Core\Env;
use Cig\Modules\Instalador\SqlRunner;
use Cig\Security\Cipher;
use Cig\Security\PasswordHasher;

use function Cig\Core\e;
use function Cig\Core\new_id;

define('BASE_DIR', dirname(__DIR__, 2));
define('RUTA_LOCK', __DIR__ . '/install.lock');
define('RUTA_LOG', BASE_DIR . '/install.log');
define('DIR_MIGRACIONES', BASE_DIR . '/database/migrations');
define('DIR_SEMILLAS', BASE_DIR . '/database/seeds');

Env::load(BASE_DIR . '/.env');

/* --- Sesión propia del instalador (independiente de la del sistema) ---------- */
session_name('CIGINSTALL');
$https = (($_SERVER['HTTPS'] ?? 'off') !== '' && ($_SERVER['HTTPS'] ?? 'off') !== 'off')
    || ($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https';
session_set_cookie_params([
    'httponly' => true,
    'samesite' => 'Lax',
    'secure' => $https,
]);
session_start();

/*
 * CSRF del instalador (correccion TASK-PENTEST-001-30-12-2026): toda accion
 * POST exige el token de sesion en el campo _token, verificado con
 * hash_equals. Evita que un tercero complete la instalacion (crear el
 * usuario ADMIN, guardar configuracion) montando una peticion cruzada contra
 * la sesion de quien instala.
 */
if (!is_string($_SESSION['instalador_csrf'] ?? null) || $_SESSION['instalador_csrf'] === '') {
    $_SESSION['instalador_csrf'] = bin2hex(random_bytes(32));
}

/** Token CSRF de la sesion del instalador. */
function instalador_token(): string
{
    return (string) ($_SESSION['instalador_csrf'] ?? '');
}

/** Campo oculto con el token CSRF para los formularios del asistente. */
function instalador_campo_csrf(): string
{
    return '<input type="hidden" name="_token" value="' . h(instalador_token()) . '">';
}

/** true si la peticion POST trae el token CSRF valido de la sesion. */
function instalador_csrf_valido(): bool
{
    $presentado = (string) ($_POST['_token'] ?? '');
    return $presentado !== '' && hash_equals(instalador_token(), $presentado);
}

/**
 * Registro del instalador en la raíz del proyecto con marca de tiempo.
 * NUNCA se registran credenciales (contraseñas, APP_KEY) en este archivo.
 */
function instalar_log(string $mensaje): void
{
    @file_put_contents(
        RUTA_LOG,
        sprintf("[%s] %s\n", date('Y-m-d H:i:s'), $mensaje),
        FILE_APPEND | LOCK_EX
    );
}

/** Escapes HTML (alias corto del helper del proyecto, para legibilidad). */
function h(mixed $valor): string
{
    return e($valor);
}

/** Último paso alcanzable según las banderas de progreso en sesión. */
function paso_maximo(): int
{
    $paso = 1;
    if (!empty($_SESSION['db_ok'])) {
        $paso = 2;
    }
    if (!empty($_SESSION['migrations_ok'])) {
        $paso = 3;
    }
    if (!empty($_SESSION['app_ok'])) {
        $paso = 4;
    }
    if (!empty($_SESSION['admin_ok'])) {
        $paso = 5;
    }
    return $paso;
}

/** Paso solicitado por GET, acotado al último paso completado. */
function paso_solicitado(): int
{
    $paso = (int) ($_GET['paso'] ?? 1);
    $maximo = paso_maximo();
    if ($paso < 1 || $paso > $maximo) {
        $paso = $maximo;
    }
    return $paso;
}

function paso_completado(int $paso): bool
{
    return match ($paso) {
        1 => !empty($_SESSION['db_ok']),
        2 => !empty($_SESSION['migrations_ok']),
        3 => !empty($_SESSION['app_ok']),
        4 => !empty($_SESSION['admin_ok']),
        default => false,
    };
}

/** Títulos de los pasos del asistente. */
function titulo_paso(int $paso): string
{
    return match ($paso) {
        1 => 'Paso 1 de 5: Base de datos',
        2 => 'Paso 2 de 5: Migraciones y datos iniciales',
        3 => 'Paso 3 de 5: Configuración del sistema',
        4 => 'Paso 4 de 5: Usuario administrador',
        5 => 'Paso 5 de 5: Finalización',
        default => 'Instalación',
    };
}

/* --- Bloques de interfaz ---------------------------------------------------- */

function bloque_exito(string $mensaje): string
{
    return '<div class="mensaje mensaje-exito" role="status">' . h($mensaje) . '</div>';
}

function bloque_error(string $mensaje): string
{
    return '<div class="mensaje mensaje-error" role="alert">' . h($mensaje) . '</div>';
}

function bloque_aviso(string $mensaje): string
{
    return '<div class="mensaje mensaje-aviso" role="alert">' . h($mensaje) . '</div>';
}

/** @param array<int, string> $errores */
function bloque_errores(array $errores): string
{
    if ($errores === []) {
        return '';
    }
    $html = '<div class="mensaje mensaje-error" role="alert"><p>Revise lo siguiente:</p><ul>';
    foreach ($errores as $error) {
        $html .= '<li>' . h($error) . '</li>';
    }
    return $html . '</ul></div>';
}

function campo_texto(
    string $nombre,
    string $etiqueta,
    string $valor,
    string $tipo = 'text',
    string $ayuda = '',
    string $autocomplete = 'off'
): string {
    $html = '<div class="campo"><label for="campo-' . h($nombre) . '">' . h($etiqueta) . '</label>'
        . '<input type="' . h($tipo) . '" id="campo-' . h($nombre) . '" name="' . h($nombre)
        . '" value="' . h($valor) . '" autocomplete="' . h($autocomplete) . '">';
    if ($ayuda !== '') {
        $html .= '<p class="ayuda">' . h($ayuda) . '</p>';
    }
    return $html . '</div>';
}

function campo_password(string $nombre, string $etiqueta, string $ayuda = ''): string
{
    $html = '<div class="campo"><label for="campo-' . h($nombre) . '">' . h($etiqueta) . '</label>'
        . '<input type="password" id="campo-' . h($nombre) . '" name="' . h($nombre)
        . '" value="" autocomplete="new-password" required>';
    if ($ayuda !== '') {
        $html .= '<p class="ayuda">' . h($ayuda) . '</p>';
    }
    return $html . '</div>';
}

/** @param array<string, string> $opciones */
function campo_select(string $nombre, string $etiqueta, array $opciones, string $valor, string $ayuda = ''): string
{
    $html = '<div class="campo"><label for="campo-' . h($nombre) . '">' . h($etiqueta) . '</label>'
        . '<select id="campo-' . h($nombre) . '" name="' . h($nombre) . '">';
    foreach ($opciones as $clave => $texto) {
        $seleccion = (string) $clave === $valor ? ' selected' : '';
        $html .= '<option value="' . h((string) $clave) . '"' . $seleccion . '>' . h((string) $texto) . '</option>';
    }
    $html .= '</select>';
    if ($ayuda !== '') {
        $html .= '<p class="ayuda">' . h($ayuda) . '</p>';
    }
    return $html . '</div>';
}

/** Navegación entre pasos: 'Atrás' siempre (preserva lo hecho) y 'Continuar' si el paso está completo. */
function navegacion_paso(int $paso): string
{
    $html = '<p class="navegacion">';
    if ($paso > 1) {
        $html .= '<a href="index.php?paso=' . ($paso - 1) . '">Atrás</a>';
    }
    if ($paso < 5 && paso_completado($paso)) {
        $html .= '<a class="primario" href="index.php?paso=' . ($paso + 1) . '">Continuar</a>';
    }
    return $html . '</p>';
}

function render_indicadores(int $actual): string
{
    $nombres = [
        1 => 'Base de datos',
        2 => 'Migraciones',
        3 => 'Configuración',
        4 => 'Administrador',
        5 => 'Finalización',
    ];
    $html = '<ol class="pasos">';
    foreach ($nombres as $numero => $nombre) {
        if ($numero === $actual) {
            $html .= '<li class="activo" aria-current="step"><span class="numero">' . $numero . '</span>' . h($nombre) . '</li>';
        } elseif ($numero < $actual) {
            $html .= '<li class="hecho"><span class="numero">' . $numero . '</span>' . h($nombre) . '</li>';
        } else {
            $html .= '<li><span class="numero">' . $numero . '</span>' . h($nombre) . '</li>';
        }
    }
    return $html . '</ol>';
}

function render_documento(string $titulo, int $pasoActual, string $contenido): void
{
    $tituloHtml = h($titulo);
    $indicadores = render_indicadores($pasoActual);
    $estilo = <<<'CSS'
:root{--inst-primario:#0f4c5c;--inst-primario-oscuro:#0a3846;--inst-acento:#14707f;--inst-fondo:#edf2f4;--inst-superficie:#ffffff;--inst-texto:#1e293b;--inst-texto-suave:#52616b;--inst-borde:#d3dee2;--inst-exito:#166534;--inst-error:#b3261e;--inst-aviso:#8a5a09}
*{box-sizing:border-box}
body{margin:0;font-family:system-ui,-apple-system,"Segoe UI",Roboto,sans-serif;background:var(--inst-fondo);color:var(--inst-texto);line-height:1.55}
.contenedor{max-width:820px;margin:0 auto;padding:40px 16px 72px}
.marca h1{font-size:1.45rem;margin:0;color:var(--inst-primario);letter-spacing:.05em}
.marca p{margin:2px 0 0;color:var(--inst-texto-suave);font-size:.9rem}
.pasos{display:flex;flex-wrap:wrap;gap:6px;list-style:none;margin:28px 0 0;padding:0}
.pasos li{flex:1 1 108px;border-top:3px solid var(--inst-borde);padding:8px 4px 0;font-size:.76rem;color:var(--inst-texto-suave)}
.pasos li.activo{border-top-color:var(--inst-primario);color:var(--inst-primario);font-weight:700}
.pasos li.hecho{border-top-color:var(--inst-exito);color:var(--inst-exito)}
.pasos .numero{display:block;font-size:1.05rem;font-weight:700}
.tarjeta{background:var(--inst-superficie);border:1px solid var(--inst-borde);border-radius:12px;box-shadow:0 6px 20px rgba(15,76,92,.08);padding:28px;margin-top:22px}
.tarjeta h2{margin:0 0 18px;font-size:1.15rem;color:var(--inst-primario)}
.tarjeta h3{margin:20px 0 8px;font-size:.95rem}
.campo{margin-bottom:14px}
.campo label{display:block;font-weight:600;font-size:.88rem;margin-bottom:4px}
.campo input,.campo select{width:100%;padding:9px 11px;border:1px solid #b9c7cd;border-radius:8px;font:inherit;background:var(--inst-superficie);color:var(--inst-texto)}
.ayuda{margin:4px 0 0;font-size:.8rem;color:var(--inst-texto-suave)}
.fila{display:grid;grid-template-columns:1fr 1fr;gap:14px}
@media(max-width:560px){.fila{grid-template-columns:1fr}}
.mensaje{border-radius:8px;padding:12px 14px;margin:0 0 16px;font-size:.92rem}
.mensaje-exito{background:#f0f7f2;color:var(--inst-exito);border:1px solid #bcdcc4}
.mensaje-error{background:#fcefef;color:var(--inst-error);border:1px solid #e5c1be}
.mensaje-aviso{background:#fdf6e7;color:var(--inst-aviso);border:1px solid #ecd9ae}
.mensaje ul{margin:6px 0 0;padding-left:20px}
.acciones{display:flex;gap:10px;margin-top:24px;flex-wrap:wrap}
button{font:inherit;font-weight:600;padding:10px 20px;border-radius:8px;cursor:pointer}
.btn-primario{background:var(--inst-primario);color:#fff;border:1px solid var(--inst-primario)}
.btn-primario:hover{background:var(--inst-primario-oscuro)}
.btn-secundario{background:var(--inst-superficie);color:var(--inst-primario);border:1px solid var(--inst-primario)}
.btn-secundario:hover{background:#e7f0f2}
.navegacion{display:flex;gap:10px;margin:22px 0 0;flex-wrap:wrap}
.navegacion a{display:inline-block;padding:10px 20px;border-radius:8px;border:1px solid var(--inst-primario);color:var(--inst-primario);background:var(--inst-superficie);font-weight:600;text-decoration:none;font-size:.92rem}
.navegacion a:hover{background:#e7f0f2}
.navegacion a.primario{background:var(--inst-primario);color:#fff}
.navegacion a.primario:hover{background:var(--inst-primario-oscuro)}
table.lista{width:100%;border-collapse:collapse;font-size:.86rem;margin:12px 0}
table.lista th,table.lista td{text-align:left;padding:7px 8px;border-bottom:1px solid var(--inst-borde);vertical-align:top}
table.lista th{color:var(--inst-texto-suave);font-size:.75rem;text-transform:uppercase;letter-spacing:.04em}
.estado-aplicada{color:var(--inst-exito);font-weight:600}
.estado-omitida,.estado-pendiente-detalle{color:var(--inst-texto-suave)}
.estado-pendiente{color:var(--inst-aviso);font-weight:600}
.estado-error{color:var(--inst-error);font-weight:600}
.resumen dt{font-weight:600;color:var(--inst-texto-suave);font-size:.84rem;margin-top:12px}
.resumen dd{margin:2px 0 0}
a{color:var(--inst-primario)}
a:focus-visible,button:focus-visible,input:focus-visible,select:focus-visible{outline:3px solid var(--inst-acento);outline-offset:1px}
CSS;
    echo <<<HTML
<!DOCTYPE html>
<html lang="es">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>{$tituloHtml} - Instalador CIG RESTAURANT</title>
<style>{$estilo}</style>
</head>
<body>
<div class="contenedor">
<header class="marca">
<h1>CIG RESTAURANT</h1>
<p>Instalador del sistema</p>
</header>
{$indicadores}
<main class="tarjeta">
<h2>{$tituloHtml}</h2>
{$contenido}
</main>
</div>
</body>
</html>
HTML;
}

/* --- Utilidades de base de datos ------------------------------------------- */

/**
 * Lee y normaliza los datos del formulario del paso 1.
 *
 * @return array{driver:string,host:string,puerto:string,nombre_bd:string,usuario:string,password:string}
 */
function leer_datos_bd(): array
{
    return [
        'driver' => trim((string) ($_POST['driver'] ?? 'mysql')),
        'host' => trim((string) ($_POST['host'] ?? '')),
        'puerto' => trim((string) ($_POST['puerto'] ?? '')),
        'nombre_bd' => trim((string) ($_POST['nombre_bd'] ?? '')),
        'usuario' => trim((string) ($_POST['usuario'] ?? '')),
        'password' => (string) ($_POST['password'] ?? ''),
    ];
}

/**
 * Validación del paso 1: host obligatorio, puerto numérico 1-65535 y nombre
 * de base de datos restringido a letras, números y guion bajo.
 *
 * @param array{driver:string,host:string,puerto:string,nombre_bd:string,usuario:string,password:string} $datos
 * @return array<int, string>
 */
function validar_datos_bd(array $datos): array
{
    $errores = [];
    if (!in_array($datos['driver'], ['mysql', 'pgsql'], true)) {
        $errores[] = 'Seleccione un motor de base de datos válido (MySQL o PostgreSQL).';
    }
    if ($datos['host'] === '') {
        $errores[] = 'El host es obligatorio.';
    }
    if (!ctype_digit($datos['puerto']) || (int) $datos['puerto'] < 1 || (int) $datos['puerto'] > 65535) {
        $errores[] = 'El puerto debe ser un número entre 1 y 65535.';
    }
    if (preg_match('~^[A-Za-z0-9_]+$~', $datos['nombre_bd']) !== 1) {
        $errores[] = 'El nombre de la base de datos solo admite letras, números y guion bajo.';
    }
    if ($datos['usuario'] === '') {
        $errores[] = 'El usuario es obligatorio.';
    }
    return $errores;
}

function dsn_para(string $driver, string $host, int $puerto, string $baseDatos): string
{
    if ($driver === 'mysql') {
        return 'mysql:host=' . $host . ';port=' . $puerto . ';dbname=' . $baseDatos . ';charset=utf8mb4';
    }
    return 'pgsql:host=' . $host . ';port=' . $puerto . ';dbname=' . $baseDatos;
}

/**
 * Clasifica una PDOException de conexión en un mensaje claro para el usuario.
 * Nunca expone rutas del servidor ni credenciales.
 */
function clasificar_error_pdo(PDOException $e): string
{
    $codigo = (string) $e->getCode();
    $mensaje = $e->getMessage();
    if (str_contains($mensaje, 'Access denied')
        || str_contains($mensaje, 'password authentication failed')
        || str_contains($mensaje, 'authentication failed')
        || str_contains($mensaje, 'no pg_hba.conf entry')
        || $codigo === '28000' || $codigo === '1045' || $codigo === '28P01'
    ) {
        return 'Acceso denegado: usuario o contraseña incorrectos.';
    }
    if (str_contains($mensaje, 'Unknown database')
        || (str_contains($mensaje, 'database') && str_contains($mensaje, 'does not exist'))
        || $codigo === '1049' || $codigo === '3D000'
    ) {
        return 'La base de datos no existe.';
    }
    return 'Host inalcanzable. Verifique el host, el puerto y que el servidor de base de datos acepte conexiones.';
}

/**
 * Prueba la conexión con SELECT 1 y devuelve un mensaje específico.
 *
 * @param array{driver:string,host:string,puerto:string,nombre_bd:string,usuario:string,password:string} $datos
 * @return array{ok:bool,texto:string}
 */
function probar_conexion(array $datos): array
{
    $extension = $datos['driver'] === 'mysql' ? 'pdo_mysql' : 'pdo_pgsql';
    if (!extension_loaded($extension)) {
        return ['ok' => false, 'texto' => 'Extensión PDO del driver no instalada en el servidor (' . $extension . ').'];
    }
    try {
        $opciones = [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION];
        if ($datos['driver'] === 'mysql') {
            // Timeout de conexión corto para no colgar el formulario (MySQL).
            $opciones[PDO::ATTR_TIMEOUT] = 5;
        }
        $pdo = new PDO(
            dsn_para($datos['driver'], $datos['host'], (int) $datos['puerto'], $datos['nombre_bd']),
            $datos['usuario'],
            $datos['password'],
            $opciones
        );
        $pdo->query('SELECT 1');
        return ['ok' => true, 'texto' => 'Conexión exitosa.'];
    } catch (PDOException $e) {
        instalar_log('Prueba de conexión fallida (driver ' . $datos['driver'] . ', host ' . $datos['host'] . ', base de datos ' . $datos['nombre_bd'] . '): ' . $e->getMessage());
        return ['ok' => false, 'texto' => clasificar_error_pdo($e)];
    }
}

/** Conexión PDO con las credenciales guardadas en sesión (paso 1). */
function conexion_desde_sesion(): PDO
{
    $db = $_SESSION['db'] ?? null;
    if (!is_array($db)) {
        throw new RuntimeException('No hay credenciales de base de datos en la sesión. Complete el paso 1.');
    }
    return new PDO(
        dsn_para((string) $db['driver'], (string) $db['host'], (int) $db['puerto'], (string) $db['database']),
        (string) $db['usuario'],
        (string) $db['password'],
        [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]
    );
}

/** Lista ordenada (alfabético = orden de ejecución) de archivos .sql de un directorio. */
function listar_archivos_sql(string $directorio): array
{
    $archivos = [];
    foreach (scandir($directorio) ?: [] as $nombre) {
        if (str_ends_with($nombre, '.sql')) {
            $archivos[] = $directorio . '/' . $nombre;
        }
    }
    sort($archivos);
    return $archivos;
}

/** Versiones registradas en migrations_log; lista vacía si la tabla aún no existe. */
function versiones_registradas(PDO $pdo): array
{
    try {
        return $pdo->query('SELECT version FROM migrations_log')->fetchAll(PDO::FETCH_COLUMN);
    } catch (PDOException) {
        return [];
    }
}

/**
 * Comprueba si una tabla existe con una consulta portable (falla si no existe).
 * El nombre proviene de los archivos SQL del propio repositorio.
 */
function tabla_existe(PDO $pdo, string $tabla): bool
{
    try {
        $pdo->query('SELECT 1 FROM ' . $tabla . ' WHERE 1 = 0');
        return true;
    } catch (PDOException) {
        return false;
    }
}

/** Nombre de la primera tabla CREATE TABLE de un archivo SQL (null si no tiene). */
function primera_tabla_del_archivo(string $ruta): ?string
{
    $contenido = (string) file_get_contents($ruta);
    if (preg_match('~\bCREATE\s+TABLE\s+([a-z_][a-z0-9_]*)\s*\(~i', $contenido, $coincidencia) !== 1) {
        return null;
    }
    return strtolower($coincidencia[1]);
}

/**
 * Registra versiones aplicadas en migrations_log. Las fallas solo se registran
 * en install.log: el archivo ya quedó aplicado y la columna UNIQUE de versión
 * protege contra duplicados en reintentos.
 *
 * @param array<int, string> $versiones
 */
function registrar_versiones(PDO $pdo, array $versiones): void
{
    if ($versiones === []) {
        return;
    }
    $insercion = $pdo->prepare('INSERT INTO migrations_log (id, version, aplicada_en) VALUES (:id, :version, CURRENT_TIMESTAMP)');
    foreach ($versiones as $version) {
        try {
            $insercion->execute([':id' => new_id(), ':version' => $version]);
        } catch (PDOException $e) {
            instalar_log('No se pudo registrar la versión ' . $version . ' en migrations_log: ' . $e->getMessage());
        }
    }
}

/* --- Render de pasos -------------------------------------------------------- */

/**
 * @param array<int, string> $errores
 * @param array{ok:bool,texto:string}|null $mensaje
 * @param array<string,string>|null $datos
 */
function render_paso_1(array $errores = [], ?array $mensaje = null, ?array $datos = null): string
{
    $db = is_array($_SESSION['db'] ?? null) ? $_SESSION['db'] : [];
    $datos = $datos ?? [];
    $valores = [
        'driver' => (string) ($datos['driver'] ?? ($db['driver'] ?? 'mysql')),
        'host' => (string) ($datos['host'] ?? ($db['host'] ?? '127.0.0.1')),
        'puerto' => (string) ($datos['puerto'] ?? ($db['puerto'] ?? '3306')),
        'nombre_bd' => (string) ($datos['nombre_bd'] ?? ($db['database'] ?? '')),
        'usuario' => (string) ($datos['usuario'] ?? ($db['usuario'] ?? '')),
    ];
    $contenido = bloque_errores($errores);
    if ($mensaje !== null) {
        $contenido .= $mensaje['ok'] ? bloque_exito($mensaje['texto']) : bloque_error($mensaje['texto']);
    }
    if (!empty($_SESSION['db_ok'])) {
        $contenido .= bloque_exito('La conexión quedó guardada. Puede reenviar el formulario para cambiarla.');
    }
    $contenido .= '<form method="post" action="index.php">' . instalador_campo_csrf();
    $contenido .= '<div class="fila">'
        . campo_select('driver', 'Motor de base de datos', ['mysql' => 'MySQL 8.0 o superior', 'pgsql' => 'PostgreSQL 14 o superior'], $valores['driver'])
        . campo_texto('puerto', 'Puerto', $valores['puerto'], 'text', 'MySQL suele usar 3306 y PostgreSQL 5432.')
        . '</div>';
    $contenido .= campo_texto('host', 'Host', $valores['host'], 'text', 'Servidor de base de datos (por ejemplo 127.0.0.1).');
    $contenido .= campo_texto('nombre_bd', 'Nombre de la base de datos', $valores['nombre_bd'], 'text', 'Solo letras, números y guion bajo. Debe existir previamente.');
    $contenido .= campo_texto('usuario', 'Usuario', $valores['usuario'], 'text', 'Usuario con permisos sobre la base de datos.');
    $contenido .= campo_password('password', 'Contraseña', 'Si ya guardó una contraseña y deja este campo vacío, se conserva la anterior.');
    $contenido .= '<div class="acciones">'
        . '<button type="submit" name="accion" value="test_db" class="btn-secundario">Probar conexión</button>'
        . '<button type="submit" name="accion" value="save_db" class="btn-primario">Guardar y continuar</button>'
        . '</div></form>';
    return $contenido . navegacion_paso(1);
}

/**
 * @param array<int, string> $errores
 * @param array<int, array{archivo:string,estado:string,detalle:string}>|null $resultados
 */
function render_paso_2(array $errores = [], ?array $resultados = null): string
{
    $contenido = bloque_errores($errores);
    if (!empty($_SESSION['migrations_ok'])) {
        $contenido .= bloque_exito('Migraciones y datos iniciales aplicados correctamente.');
    }
    $contenido .= '<p>Se aplicarán en orden los archivos SQL de <code>database/migrations</code> y, después, los de <code>database/seeds</code> (datos mínimos). Todo archivo ya registrado en <code>migrations_log</code> se omite, y las semillas son idempotentes.</p>';
    if ($resultados !== null) {
        $contenido .= '<table class="lista"><thead><tr><th scope="col">Archivo</th><th scope="col">Estado</th><th scope="col">Detalle</th></tr></thead><tbody>';
        foreach ($resultados as $resultado) {
            $contenido .= '<tr><td>' . h($resultado['archivo']) . '</td>'
                . '<td class="estado-' . h($resultado['estado']) . '">' . h(ucfirst($resultado['estado'])) . '</td>'
                . '<td>' . h($resultado['detalle']) . '</td></tr>';
        }
        $contenido .= '</tbody></table>';
    } else {
        try {
            $pdo = conexion_desde_sesion();
            $runner = new SqlRunner();
            $registradas = versiones_registradas($pdo);
            $filas = '';
            foreach (listar_archivos_sql(DIR_MIGRACIONES) as $ruta) {
                $nombre = basename($ruta);
                $aplicada = in_array($nombre, $registradas, true);
                $filas .= '<tr><td>' . h($nombre) . '</td>'
                    . '<td class="estado-' . ($aplicada ? 'aplicada' : 'pendiente') . '">' . ($aplicada ? 'Aplicada' : 'Pendiente') . '</td>'
                    . '<td>Migración</td></tr>';
            }
            foreach (listar_archivos_sql(DIR_SEMILLAS) as $ruta) {
                $nombre = basename($ruta);
                $aplicada = $runner->semillaYaAplicada($pdo, $ruta);
                $filas .= '<tr><td>' . h($nombre) . '</td>'
                    . '<td class="estado-' . ($aplicada ? 'aplicada' : 'pendiente') . '">' . ($aplicada ? 'Aplicada' : 'Pendiente') . '</td>'
                    . '<td>Datos iniciales</td></tr>';
            }
            $contenido .= '<table class="lista"><thead><tr><th scope="col">Archivo</th><th scope="col">Estado</th><th scope="col">Tipo</th></tr></thead><tbody>' . $filas . '</tbody></table>';
        } catch (Throwable $e) {
            instalar_log('No se pudo consultar el estado de las migraciones: ' . $e->getMessage());
            $contenido .= bloque_error('No se pudo consultar el estado actual de las migraciones. Verifique que la base de datos siga disponible.');
        }
    }
    $contenido .= '<form method="post" action="index.php">' . instalador_campo_csrf() . '<div class="acciones">'
        . '<button type="submit" name="accion" value="run_migrations" class="btn-primario">Ejecutar migraciones y datos iniciales</button>'
        . '</div></form>';
    return $contenido . navegacion_paso(2);
}

/** @param array<string,string>|null $datos */
function render_paso_3(array $errores = [], ?array $datos = null): string
{
    $app = is_array($_SESSION['app'] ?? null) ? $_SESSION['app'] : [];
    $datos = $datos ?? [];
    $url = (string) ($datos['url_sistema'] ?? ($app['url'] ?? ''));
    $tz = (string) ($datos['zona_horaria'] ?? ($app['timezone'] ?? 'America/Tijuana'));
    $moneda = (string) ($datos['moneda'] ?? ($app['moneda'] ?? 'MXN'));
    $contenido = bloque_errores($errores);
    if (!empty($_SESSION['app_ok'])) {
        $contenido .= bloque_exito('La configuración del sistema quedó guardada.');
    }
    $contenido .= '<form method="post" action="index.php">' . instalador_campo_csrf();
    $contenido .= campo_texto(
        'url_sistema',
        'URL del sistema',
        $url,
        'text',
        'URL completa con esquema http o https y puerto opcional. Ejemplos: http://localhost, http://192.168.1.10:8080, https://cig.ejemplo.com. No incluya rutas.',
        'url'
    );
    $opcionesTz = [];
    foreach (timezone_identifiers_list() as $zona) {
        $opcionesTz[$zona] = $zona;
    }
    $contenido .= campo_select('zona_horaria', 'Zona horaria', $opcionesTz, $tz, 'Zona horaria del negocio; se usa para agrupar reportes diarios.');
    $contenido .= campo_select('moneda', 'Moneda base', ['MXN' => 'MXN (peso mexicano)', 'USD' => 'USD (dólar)'], $moneda);
    $contenido .= '<p class="ayuda">En este paso también se genera la clave maestra de cifrado (APP_KEY) y se guarda en el archivo .env de la raíz del proyecto con permisos restringidos.</p>';
    $contenido .= '<div class="acciones">'
        . '<button type="submit" name="accion" value="save_app" class="btn-primario">Guardar y continuar</button>'
        . '</div></form>';
    return $contenido . navegacion_paso(3);
}

/** @param array<string,string>|null $datos */
function render_paso_4(array $errores = [], ?array $datos = null, bool $completado = false): string
{
    $datos = $datos ?? [];
    $contenido = bloque_errores($errores);
    if ($completado) {
        $contenido .= bloque_exito('El usuario administrador quedó creado: ' . (string) ($_SESSION['admin_email'] ?? ''));
    }
    $contenido .= '<p>Se creará el empleado administrador (código EMP-0001) y su cuenta de usuario con rol ADMIN. La cuenta queda activa y vinculada al puesto y departamento sembrados.</p>';
    $contenido .= '<form method="post" action="index.php">' . instalador_campo_csrf();
    $contenido .= '<div class="fila">'
        . campo_texto('nombre', 'Nombre (nombres)', (string) ($datos['nombre'] ?? ''), 'text', '', 'given-name')
        . campo_texto('apellido_paterno', 'Apellido paterno', (string) ($datos['apellido_paterno'] ?? ''), 'text', '', 'family-name')
        . '</div>';
    $contenido .= campo_texto('correo', 'Correo electrónico', (string) ($datos['correo'] ?? ''), 'email', 'Se usará para iniciar sesión.', 'email');
    $contenido .= campo_password('password', 'Contraseña', 'Mínimo 8 y máximo 72 bytes, con al menos una letra y un número.');
    $contenido .= campo_password('confirmar_password', 'Confirmar contraseña', 'Escriba de nuevo la contraseña.');
    $contenido .= '<div class="acciones">'
        . '<button type="submit" name="accion" value="create_admin" class="btn-primario">Crear administrador</button>'
        . '</div></form>';
    return $contenido . navegacion_paso(4);
}

function render_paso_5(): string
{
    $db = is_array($_SESSION['db'] ?? null) ? $_SESSION['db'] : [];
    $app = is_array($_SESSION['app'] ?? null) ? $_SESSION['app'] : [];
    $contenido = '<p>Revise el resumen de la instalación antes de finalizar. La contraseña del administrador no se muestra ni se almacena en claro.</p>';
    $contenido .= '<dl class="resumen">'
        . '<dt>Motor de base de datos</dt><dd>' . h((string) ($db['driver'] ?? '')) . '</dd>'
        . '<dt>Host y puerto</dt><dd>' . h((string) ($db['host'] ?? '')) . ':' . h((string) ($db['puerto'] ?? '')) . '</dd>'
        . '<dt>Base de datos</dt><dd>' . h((string) ($db['database'] ?? '')) . '</dd>'
        . '<dt>URL del sistema</dt><dd>' . h((string) ($app['url'] ?? '')) . '</dd>'
        . '<dt>Zona horaria</dt><dd>' . h((string) ($app['timezone'] ?? '')) . '</dd>'
        . '<dt>Moneda base</dt><dd>' . h((string) ($app['moneda'] ?? '')) . '</dd>'
        . '<dt>Administrador</dt><dd>' . h((string) ($_SESSION['admin_email'] ?? '')) . '</dd>'
        . '</dl>';
    $contenido .= '<p>Al finalizar se marca el sistema como instalado, se crea el archivo <code>install.lock</code> y la carpeta del instalador se renombra a <code>install_disabled</code> para deshabilitarla.</p>';
    $contenido .= '<form method="post" action="index.php">' . instalador_campo_csrf() . '<div class="acciones">'
        . '<button type="submit" name="accion" value="finish" class="btn-primario">Finalizar instalación</button>'
        . '</div></form>';
    return $contenido . navegacion_paso(5);
}

function render_paso(int $paso): string
{
    return match ($paso) {
        2 => render_paso_2(),
        3 => render_paso_3(),
        4 => render_paso_4(),
        5 => render_paso_5(),
        default => render_paso_1(),
    };
}

/* --- Acciones ---------------------------------------------------------------- */

/** Prueba la conexión y vuelve a mostrar el paso 1 con el resultado. */
function accion_test_db(): string
{
    $datos = leer_datos_bd();
    $errores = validar_datos_bd($datos);
    if ($errores !== []) {
        return render_paso_1($errores, null, $datos);
    }
    $resultado = probar_conexion($datos);
    return render_paso_1([], $resultado, $datos);
}

/** Guarda las credenciales en sesión y escribe config/database.php (sin Env::get). */
function accion_save_db(): string
{
    $datos = leer_datos_bd();
    $errores = validar_datos_bd($datos);
    if ($errores !== []) {
        return render_paso_1($errores, null, $datos);
    }
    // Contraseña vacía con una previa guardada: conservar la anterior.
    if ($datos['password'] === '' && is_array($_SESSION['db'] ?? null) && (string) ($_SESSION['db']['password'] ?? '') !== '') {
        $datos['password'] = (string) $_SESSION['db']['password'];
    }
    $resultado = probar_conexion($datos);
    if (!$resultado['ok']) {
        return render_paso_1([], $resultado, $datos);
    }
    try {
        $writer = new ConfigWriter(BASE_DIR . '/config');
        $writer->write('database', [
            'driver' => $datos['driver'],
            'host' => $datos['host'],
            'port' => (int) $datos['puerto'],
            'database' => $datos['nombre_bd'],
            'username' => $datos['usuario'],
            'password' => $datos['password'],
            'charset' => $datos['driver'] === 'mysql' ? 'utf8mb4' : 'UTF8',
            'errmode' => PDO::ERRMODE_EXCEPTION,
        ]);
        @chmod(BASE_DIR . '/config/database.php', 0600);
    } catch (Throwable $e) {
        instalar_log('No se pudo escribir config/database.php: ' . $e->getMessage());
        return render_paso_1(['No se pudo escribir el archivo de configuración de la base de datos. Verifique permisos de escritura en el directorio config.'], null, $datos);
    }
    $_SESSION['db'] = [
        'driver' => $datos['driver'],
        'host' => $datos['host'],
        'puerto' => $datos['puerto'],
        'database' => $datos['nombre_bd'],
        'usuario' => $datos['usuario'],
        'password' => $datos['password'],
    ];
    $_SESSION['db_ok'] = true;
    instalar_log('Configuración de base de datos guardada (driver ' . $datos['driver'] . ', host ' . $datos['host'] . ', base de datos ' . $datos['nombre_bd'] . ').');
    header('Location: index.php?paso=2');
    exit;
}

/**
 * Ejecuta migraciones y semillas con SqlRunner (traducción de DDL vía
 * QueryBuilder cuando existe, splitter que respeta cadenas y comentarios, y
 * una transacción por archivo) y registra cada migración en migrations_log.
 *
 * Nota de registro: migrations_log la crea la propia migración 002, por lo que
 * la versión 001 no se puede registrar en el momento (la tabla aún no existe):
 * el registro es diferido y se completa en cuanto 002 se aplica. Como red de
 * seguridad ante corridas interrumpidas, si la primera tabla de un archivo ya
 * existe se considera aplicada y se registra sin reejecutarla (el DDL de MySQL
 * hace commit implícito, así que una corrida interrumpida puede dejar tablas
 * sin registrar).
 *
 * @return string Contenido del paso 2 con el resultado por archivo.
 */
function accion_run_migrations(): string
{
    if (empty($_SESSION['db_ok'])) {
        return render_paso_2(['Primero complete el paso 1 (base de datos).']);
    }
    try {
        $pdo = conexion_desde_sesion();
    } catch (PDOException $e) {
        instalar_log('Sin conexión para migrar: ' . $e->getMessage());
        return render_paso_2(['No se pudo conectar con la base de datos: ' . clasificar_error_pdo($e)]);
    }
    $runner = new SqlRunner();
    $registradas = versiones_registradas($pdo);
    /** @var array<int, array{archivo:string,estado:string,detalle:string}> $resultados */
    $resultados = [];
    /** @var array<int, string> $pendientes versiones aplicadas pendientes de registro. */
    $pendientes = [];
    $fallo = false;
    foreach (listar_archivos_sql(DIR_MIGRACIONES) as $ruta) {
        $nombre = basename($ruta);
        if (in_array($nombre, $registradas, true)) {
            $resultados[] = ['archivo' => $nombre, 'estado' => 'omitida', 'detalle' => 'Ya registrada en migrations_log.'];
            continue;
        }
        $primeraTabla = primera_tabla_del_archivo($ruta);
        if ($primeraTabla !== null && tabla_existe($pdo, $primeraTabla)) {
            $registradas[] = $nombre;
            $pendientes[] = $nombre;
            $resultados[] = ['archivo' => $nombre, 'estado' => 'omitida', 'detalle' => 'Tablas ya presentes de una ejecución previa; se registra como aplicada.'];
            continue;
        }
        try {
            $runner->ejecutarArchivo($pdo, $ruta);
        } catch (Throwable $e) {
            $fallo = true;
            $resultados[] = ['archivo' => $nombre, 'estado' => 'error', 'detalle' => $e->getMessage()];
            instalar_log('Migración fallida ' . $nombre . ': ' . $e->getMessage());
            break;
        }
        $registradas[] = $nombre;
        $pendientes[] = $nombre;
        $resultados[] = ['archivo' => $nombre, 'estado' => 'aplicada', 'detalle' => 'Tablas creadas correctamente.'];
        if (tabla_existe($pdo, 'migrations_log')) {
            registrar_versiones($pdo, $pendientes);
            $pendientes = [];
        }
    }
    // Registro diferido: cubre la versión 001, aplicada antes de que la
    // migración 002 creara migrations_log (y cualquier otra pendiente).
    if (tabla_existe($pdo, 'migrations_log')) {
        registrar_versiones($pdo, $pendientes);
        $pendientes = [];
    } elseif ($pendientes !== []) {
        instalar_log('No se pudo registrar en migrations_log: ' . implode(', ', $pendientes));
    }
    if (!$fallo) {
        foreach (listar_archivos_sql(DIR_SEMILLAS) as $ruta) {
            $nombre = basename($ruta);
            try {
                if ($runner->semillaYaAplicada($pdo, $ruta)) {
                    $resultados[] = ['archivo' => $nombre, 'estado' => 'omitida', 'detalle' => 'Datos iniciales ya presentes (ids existentes).'];
                    continue;
                }
                $runner->ejecutarArchivo($pdo, $ruta);
                $resultados[] = ['archivo' => $nombre, 'estado' => 'aplicada', 'detalle' => 'Datos iniciales insertados.'];
            } catch (Throwable $e) {
                $fallo = true;
                $resultados[] = ['archivo' => $nombre, 'estado' => 'error', 'detalle' => $e->getMessage()];
                instalar_log('Semilla fallida ' . $nombre . ': ' . $e->getMessage());
                break;
            }
        }
    }
    if ($fallo) {
        return render_paso_2(['La ejecución se detuvo por un error. Corrija el problema y vuelva a ejecutar: los archivos ya aplicados se omitirán.'], $resultados);
    }
    $_SESSION['migrations_ok'] = true;
    instalar_log('Migraciones y datos iniciales aplicados correctamente.');
    return render_paso_2([], $resultados);
}

/**
 * Normaliza la URL escrita por el usuario: recorta espacios y la barra final.
 * CONSERVA el esquema (http:// o https://): desde la correccion
 * TASK-PENTEST-001 la URL del sistema se guarda COMPLETA (o vacia), nunca
 * como hostname suelto.
 */
function normalizar_url(string $url): string
{
    $url = trim($url);
    if ($url === '') {
        return '';
    }
    return rtrim($url, '/');
}

/**
 * Valida la URL del sistema (correccion TASK-PENTEST-001-30-12-2026):
 * DEBE ser una URL completa con esquema http o https, host valido y puerto
 * opcional, SIN ruta, consulta ni credenciales. Un hostname suelto
 * ('localhost', 'cig.midominio.com') se RECHAZA: era el valor que producia
 * rutas internas rotas ('/localhost/...') al concatenarse con las rutas del
 * sistema.
 */
function url_valida(string $url): bool
{
    if ($url === '') {
        return false;
    }
    if (preg_match('~^https?://[A-Za-z0-9](?:[A-Za-z0-9\-]{0,61}[A-Za-z0-9])?(?:\.[A-Za-z0-9](?:[A-Za-z0-9\-]{0,61}[A-Za-z0-9])?)*(?::\d{1,5})?$~i', $url) !== 1) {
        return false;
    }
    $partes = parse_url($url);
    $host = (string) ($partes['host'] ?? '');
    if (preg_match('~^\d{1,3}(\.\d{1,3}){3}$~', $host) === 1 && filter_var($host, FILTER_VALIDATE_IP) === false) {
        return false;
    }
    if (isset($partes['port']) && ((int) $partes['port'] < 1 || (int) $partes['port'] > 65535)) {
        return false;
    }
    if (isset($partes['user']) || isset($partes['query']) || isset($partes['fragment'])) {
        return false;
    }
    return true;
}

/** Genera la APP_KEY: con Cig\Security\Cipher si existe, si no bin2hex(random_bytes(32)). */
function generar_app_key(): string
{
    if (class_exists(Cipher::class)) {
        try {
            $reflexion = new ReflectionMethod(Cipher::class, 'generateKey');
            if ($reflexion->isStatic()) {
                $llave = Cipher::generateKey();
            } else {
                $llave = $reflexion->invoke($reflexion->getDeclaringClass()->newInstanceWithoutConstructor());
            }
            if (is_string($llave) && $llave !== '') {
                return $llave;
            }
        } catch (Throwable $e) {
            instalar_log('Cipher::generateKey no disponible, se usa random_bytes: ' . $e->getMessage());
        }
    }
    return bin2hex(random_bytes(32));
}

/**
 * Escribe o actualiza la línea APP_KEY del .env de la raíz del proyecto.
 * Si el archivo no existe se crea solo con esa línea; si existe, se reemplaza
 * o se agrega la línea. Permisos 0600.
 */
function escribir_env_app_key(string $appKey): void
{
    $ruta = BASE_DIR . '/.env';
    if (is_file($ruta)) {
        $contenido = (string) file_get_contents($ruta);
        if (preg_match('~^APP_KEY=.*$~m', $contenido) === 1) {
            $nuevo = (string) preg_replace('~^APP_KEY=.*$~m', 'APP_KEY=' . $appKey, $contenido, 1);
        } else {
            $nuevo = rtrim($contenido) . "\nAPP_KEY=" . $appKey . "\n";
        }
    } else {
        $nuevo = 'APP_KEY=' . $appKey . "\n";
    }
    if (@file_put_contents($ruta, $nuevo, LOCK_EX) === false) {
        throw new RuntimeException('No se pudo escribir el archivo .env de la raíz del proyecto.');
    }
    @chmod($ruta, 0600);
}

/** Guarda URL, zona horaria y moneda en config/app.php (merge: installed sigue false) y la APP_KEY en .env. */
function accion_save_app(): string
{
    $url = normalizar_url((string) ($_POST['url_sistema'] ?? ''));
    $zona = (string) ($_POST['zona_horaria'] ?? 'America/Tijuana');
    $moneda = strtoupper(trim((string) ($_POST['moneda'] ?? 'MXN')));
    $errores = [];
    if ($url === '' || !url_valida($url)) {
        $errores[] = 'La URL del sistema no es válida. Debe ser una URL completa con http:// o https://, por ejemplo http://localhost o https://cig.ejemplo.com.';
    }
    if (!in_array($zona, timezone_identifiers_list(), true)) {
        $errores[] = 'Seleccione una zona horaria válida.';
    }
    if (!in_array($moneda, ['MXN', 'USD'], true)) {
        $errores[] = 'La moneda base debe ser MXN o USD.';
    }
    if ($errores !== []) {
        return render_paso_3($errores, ['url_sistema' => $url, 'zona_horaria' => $zona, 'moneda' => $moneda]);
    }
    try {
        $writer = new ConfigWriter(BASE_DIR . '/config');
        // merge conserva el resto de claves y mantiene installed = false.
        $writer->merge('app', [
            'url' => $url,
            'timezone' => $zona,
            'moneda' => $moneda,
        ]);
        @chmod(BASE_DIR . '/config/app.php', 0600);
    } catch (Throwable $e) {
        instalar_log('No se pudo escribir config/app.php: ' . $e->getMessage());
        return render_paso_3(['No se pudo escribir la configuración del sistema. Verifique permisos de escritura en el directorio config.']);
    }
    try {
        escribir_env_app_key(generar_app_key());
    } catch (Throwable $e) {
        instalar_log('No se pudo escribir .env: ' . $e->getMessage());
        return render_paso_3(['No se pudo guardar la clave de cifrado en el archivo .env. Verifique permisos de escritura en la raíz del proyecto.']);
    }
    Env::load(BASE_DIR . '/.env');
    $_SESSION['app'] = ['url' => $url, 'timezone' => $zona, 'moneda' => $moneda];
    $_SESSION['app_ok'] = true;
    instalar_log('Configuración del sistema guardada (URL, zona horaria y moneda) y APP_KEY generada.');
    header('Location: index.php?paso=4');
    exit;
}

/** Hash de contraseña con Cig\Security\PasswordHasher (componente de seguridad del proyecto). */
function hash_password(string $password): string
{
    if (!class_exists(PasswordHasher::class)) {
        throw new RuntimeException('El componente de seguridad PasswordHasher no está disponible.');
    }
    $reflexion = new ReflectionClass(PasswordHasher::class);
    $constructor = $reflexion->getConstructor();
    $argumentos = [];
    if ($constructor !== null) {
        foreach ($constructor->getParameters() as $parametro) {
            if ($parametro->isOptional()) {
                break;
            }
            $tipo = $parametro->getType();
            $nombreTipo = $tipo instanceof ReflectionNamedType ? $tipo->getName() : '';
            if ($nombreTipo !== '' && is_a($nombreTipo, Config::class, true)) {
                $argumentos[] = new Config(BASE_DIR . '/config');
            } elseif ($nombreTipo === 'array') {
                $seguridad = (new Config(BASE_DIR . '/config'))->section('security');
                $argumentos[] = is_array($seguridad['password'] ?? null) ? $seguridad['password'] : [];
            } else {
                throw new RuntimeException('No se pudo inicializar el componente de contraseñas.');
            }
        }
    }
    $hasher = $reflexion->newInstanceArgs($argumentos);
    return $hasher->hash($password);
}

/** Devuelve el id del registro con ese nombre en puestos/departamentos, creándolo si no existe. */
function asegurar_registro(PDO $pdo, string $tabla, string $nombre, string $descripcion): string
{
    $consulta = $pdo->prepare('SELECT id FROM ' . $tabla . ' WHERE nombre = :nombre');
    $consulta->execute([':nombre' => $nombre]);
    $id = $consulta->fetchColumn();
    if (is_string($id) && $id !== '') {
        return $id;
    }
    $id = new_id();
    if ($tabla === 'puestos') {
        $consulta = $pdo->prepare('INSERT INTO puestos (id, nombre, descripcion, nivel, activo) VALUES (:id, :nombre, :descripcion, NULL, TRUE)');
    } else {
        $consulta = $pdo->prepare('INSERT INTO departamentos (id, nombre, descripcion, activo) VALUES (:id, :nombre, :descripcion, TRUE)');
    }
    $consulta->execute([':id' => $id, ':nombre' => $nombre, ':descripcion' => $descripcion]);
    return $id;
}

/** Siguiente código de empleado libre con formato EMP-0001, EMP-0002, ... */
function siguiente_codigo_empleado(PDO $pdo): string
{
    $maximo = 0;
    foreach ($pdo->query('SELECT codigo_empleado FROM empleados')->fetchAll(PDO::FETCH_COLUMN) as $codigo) {
        if (is_string($codigo) && preg_match('~^EMP-(\d+)$~', $codigo, $coincidencia) === 1) {
            $maximo = max($maximo, (int) $coincidencia[1]);
        }
    }
    return sprintf('EMP-%04d', $maximo + 1);
}

/** Crea puesto, departamento, empleado y usuario ADMIN en una sola transacción. */
function accion_create_admin(): string
{
    if (empty($_SESSION['app_ok'])) {
        return render_paso_4(['Complete los pasos previos antes de crear el administrador.']);
    }
    $nombre = trim((string) ($_POST['nombre'] ?? ''));
    $apellido = trim((string) ($_POST['apellido_paterno'] ?? ''));
    $correo = strtolower(trim((string) ($_POST['correo'] ?? '')));
    $password = (string) ($_POST['password'] ?? '');
    $confirmar = (string) ($_POST['confirmar_password'] ?? '');
    $errores = [];
    if (mb_strlen($nombre) < 3) {
        $errores[] = 'El nombre debe tener al menos 3 caracteres.';
    }
    if ($apellido === '') {
        $errores[] = 'El apellido paterno es obligatorio.';
    }
    if (!filter_var($correo, FILTER_VALIDATE_EMAIL)) {
        $errores[] = 'El correo electrónico no es válido.';
    }
    $bytes = strlen($password);
    if ($bytes < 8) {
        $errores[] = 'La contraseña debe tener al menos 8 caracteres.';
    }
    if ($bytes > 72) {
        $errores[] = 'La contraseña no debe exceder 72 bytes.';
    }
    if (!preg_match('/[A-Za-z]/', $password) || !preg_match('/[0-9]/', $password)) {
        $errores[] = 'La contraseña debe incluir al menos una letra y un número.';
    }
    if ($password !== $confirmar) {
        $errores[] = 'Las contraseñas no coinciden.';
    }
    if ($errores === []) {
        try {
            $pdo = conexion_desde_sesion();
            $consulta = $pdo->prepare('SELECT COUNT(*) FROM usuarios WHERE email = :email');
            $consulta->execute([':email' => $correo]);
            if ((int) $consulta->fetchColumn() > 0) {
                $errores[] = 'Ya existe un usuario con ese correo electrónico.';
            }
        } catch (PDOException $e) {
            instalar_log('Sin conexión al validar el administrador: ' . $e->getMessage());
            $errores[] = 'No se pudo conectar con la base de datos: ' . clasificar_error_pdo($e);
        }
    }
    if ($errores !== []) {
        return render_paso_4($errores, $_POST);
    }
    try {
        $hash = hash_password($password);
    } catch (Throwable $e) {
        instalar_log('No se pudo hashear la contraseña: ' . $e->getMessage());
        return render_paso_4(['No se pudo procesar la contraseña de forma segura. Verifique que el componente PasswordHasher esté presente.'], $_POST);
    }
    try {
        $pdo = conexion_desde_sesion();
        $pdo->beginTransaction();
        try {
            $puestoId = asegurar_registro($pdo, 'puestos', 'Administrador', 'Puesto del usuario administrador del sistema');
            $departamentoId = asegurar_registro($pdo, 'departamentos', 'Administración', 'Administración general del establecimiento');
            $empleadoId = new_id();
            $empleado = $pdo->prepare(
                'INSERT INTO empleados (id, codigo_empleado, nombre, apellido_paterno, puesto_id, departamento_id, estado)
                 VALUES (:id, :codigo, :nombre, :apellido, :puesto, :departamento, \'ACTIVO\')'
            );
            $empleado->execute([
                ':id' => $empleadoId,
                ':codigo' => siguiente_codigo_empleado($pdo),
                ':nombre' => $nombre,
                ':apellido' => $apellido,
                ':puesto' => $puestoId,
                ':departamento' => $departamentoId,
            ]);
            $usuario = $pdo->prepare(
                'INSERT INTO usuarios (id, email, password_hash, nombre_completo, rol, activo, empleado_id, bloqueado, tema)
                 VALUES (:id, :email, :hash, :nombre_completo, \'ADMIN\', TRUE, :empleado, FALSE, :tema)'
            );
            $usuario->execute([
                ':id' => new_id(),
                ':email' => $correo,
                ':hash' => $hash,
                ':nombre_completo' => trim($nombre . ' ' . $apellido),
                ':empleado' => $empleadoId,
                ':tema' => 'theme-light',
            ]);
            $marca = gmdate('Y-m-d H:i:s');
            $clave = $pdo->prepare('SELECT id FROM configuracion WHERE clave = :clave');
            $clave->execute([':clave' => 'sistema_instalado_en']);
            if (is_string($clave->fetchColumn())) {
                $actualizacion = $pdo->prepare('UPDATE configuracion SET valor = :valor, actualizado_en = CURRENT_TIMESTAMP WHERE clave = :clave');
                $actualizacion->execute([':valor' => $marca, ':clave' => 'sistema_instalado_en']);
            } else {
                $insercion = $pdo->prepare('INSERT INTO configuracion (id, clave, valor, descripcion) VALUES (:id, :clave, :valor, :descripcion)');
                $insercion->execute([
                    ':id' => new_id(),
                    ':clave' => 'sistema_instalado_en',
                    ':valor' => $marca,
                    ':descripcion' => 'Fecha y hora en que el instalador completó la instalación del sistema',
                ]);
            }
            $pdo->commit();
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $e;
        }
    } catch (PDOException $e) {
        // Correccion TASK-PENTEST-001: el detalle del PDOException (esquema,
        // SQL, nombre del host) nunca se muestra en pantalla; queda en install.log.
        instalar_log('Error al crear el administrador: ' . $e->getMessage());
        return render_paso_4(['No se pudo crear el usuario administrador. Consulte el registro install.log en la raíz del proyecto.'], $_POST);
    } catch (Throwable $e) {
        instalar_log('Error al crear el administrador: ' . $e->getMessage());
        return render_paso_4(['No se pudo crear el usuario administrador. Consulte el registro install.log.'], $_POST);
    }
    $_SESSION['admin_ok'] = true;
    $_SESSION['admin_email'] = $correo;
    instalar_log('Usuario administrador creado (' . $correo . ').');
    header('Location: index.php?paso=5');
    exit;
}

/**
 * Finaliza la instalación: marca installed = TRUE, crea install.lock
 * (SIEMPRE, antes de cualquier otra cosa), redirige a /login y renombra la
 * carpeta del instalador a install_disabled. Si el renombrado falla por
 * permisos, el lock queda y se muestra el aviso con la instrucción manual.
 */
function accion_finish(): void
{
    if (empty($_SESSION['admin_ok'])) {
        render_documento(titulo_paso(5), 5, bloque_error('Complete los pasos previos antes de finalizar.') . render_paso_5());
        exit;
    }
    $aviso = '';
    $error = '';
    try {
        try {
            $writer = new ConfigWriter(BASE_DIR . '/config');
            $writer->merge('app', ['installed' => true]);
        } catch (Throwable $e) {
            throw new RuntimeException('No se pudo marcar el sistema como instalado (config/app.php). Verifique permisos de escritura en el directorio config.', 0, $e);
        }
        if (@file_put_contents(RUTA_LOCK, 'Instalado: ' . date('Y-m-d H:i:s') . "\n", LOCK_EX) === false) {
            throw new RuntimeException('No se pudo crear el archivo install.lock. Verifique permisos de escritura en public/install.');
        }
        @chmod(RUTA_LOCK, 0600);
        instalar_log('Instalación finalizada: config/app.php con installed=true y install.lock creado.');
        $renombrado = false;
        try {
            // El redirect se envía ANTES de salir; tras el rename este archivo
            // ya no existe en disco, pero la petición en curso sigue ejecutándose.
            $renombrado = @rename(__DIR__, dirname(__DIR__) . '/install_disabled') === true;
            if ($renombrado) {
                $_SESSION = [];
                session_destroy();
                header('Location: /login');
            }
        } finally {
            instalar_log($renombrado
                ? 'Carpeta del instalador renombrada a install_disabled.'
                : 'AVISO: no se pudo renombrar public/install. Renómbrela manualmente a public/install_disabled.');
        }
        if ($renombrado) {
            exit;
        }
        $aviso = 'La instalación terminó correctamente, pero no se pudo desactivar la carpeta del instalador de forma automática. Por seguridad, renombre manualmente el directorio public/install a public/install_disabled. El archivo install.lock ya impide nuevas ejecuciones.';
    } catch (Throwable $e) {
        instalar_log('Error al finalizar la instalación: ' . $e->getMessage());
        $error = $e->getMessage();
    }
    $contenido = ($error !== '' ? bloque_error($error) : '') . ($aviso !== '' ? bloque_aviso($aviso) : '');
    $contenido .= bloque_exito('El sistema quedó instalado. El instalador quedó bloqueado por install.lock.')
        . '<p><a href="/login">Ir al inicio de sesión</a></p>';
    render_documento('Instalación finalizada', 5, $contenido);
    exit;
}

/* --- Despacho principal ------------------------------------------------------ */

/*
 * El lock se verifica en CADA petición (incluidas todas las acciones POST):
 * si existe, el instalador se niega a ejecutarse. Si la carpeta fue renombrada
 * a install_disabled, este archivo ni siquiera se alcanza a ejecutar.
 */
if (is_file(RUTA_LOCK)) {
    render_documento(
        'Sistema ya instalado',
        5,
        bloque_aviso('El sistema ya está instalado.') . '<p><a href="/">Ir al inicio</a></p>'
    );
    exit;
}

$accion = (string) ($_POST['accion'] ?? '');
$paso = paso_solicitado();
$pasoRender = $paso;

// Toda accion POST del asistente exige el token CSRF de la sesion.
if ($accion !== '' && !instalador_csrf_valido()) {
    instalar_log('Acción POST rechazada por token CSRF inválido.');
    render_documento(
        titulo_paso($pasoRender),
        $pasoRender,
        bloque_error('Token CSRF inválido. Vuelva a cargar la página e inténtelo de nuevo.') . render_paso($paso)
    );
    exit;
}

try {
    switch ($accion) {
        case 'test_db':
            $pasoRender = 1;
            $contenido = accion_test_db();
            break;
        case 'save_db':
            $pasoRender = 1;
            $contenido = accion_save_db();
            break;
        case 'run_migrations':
            $pasoRender = 2;
            $contenido = accion_run_migrations();
            break;
        case 'save_app':
            $pasoRender = 3;
            $contenido = accion_save_app();
            break;
        case 'create_admin':
            $pasoRender = 4;
            $contenido = accion_create_admin();
            break;
        case 'finish':
            accion_finish();
            exit;
        default:
            $contenido = render_paso($paso);
            break;
    }
} catch (Throwable $e) {
    instalar_log('Error inesperado: ' . $e->getMessage() . ' en ' . $e->getFile() . ':' . $e->getLine());
    $contenido = bloque_error('Error inesperado del instalador. Consulte el registro install.log en la raíz del proyecto.') . render_paso($paso);
}

render_documento(titulo_paso($pasoRender), $pasoRender, $contenido);

/*
 * Resumen del asistente (5 pasos):
 *  1. Base de datos: captura host, puerto, nombre, usuario, contraseña y motor
 *     (mysql/pgsql). 'Probar conexión' valida con PDO SELECT 1 y responde con
 *     mensajes específicos (conexión exitosa, host inalcanzable, acceso
 *     denegado, base de datos inexistente, extensión PDO ausente). 'Guardar y
 *     continuar' persiste la sesión y escribe config/database.php con valores
 *     concretos (sin Env::get) y permisos 0600.
 *  2. Migraciones y semillas: ejecuta database/migrations/*.sql en orden
 *     alfabético (omitiendo los registrados en migrations_log), traduciendo el
 *     DDL con QueryBuilder::translateDdl vía SqlRunner cuando el núcleo lo
 *     provee, dividiendo por ';' con el splitter que respeta cadenas y
 *     comentarios, con UNA transacción por archivo y rollback con archivo,
 *     sentencia y línea del fallo. Después aplica database/seeds/*.sql de
 *     forma idempotente (si algún id fijo ya existe, se omite el archivo).
 *  3. Configuración del sistema: URL completa con esquema http/https (patrón
 *     validado; desde TASK-PENTEST-001 se rechaza el hostname suelto), zona
 *     horaria (preseleccionada America/Tijuana) y moneda
 *     (MXN/USD). Escribe config/app.php con merge (installed sigue false) y
 *     genera la APP_KEY (Cipher::generateKey o bin2hex(random_bytes(32))),
 *     guardándola en el .env de la raíz con permisos 0600.
 *     Toda accion POST exige el token CSRF de la sesion del instalador.
 *  4. Usuario administrador: valida nombre (min 3), apellido, correo, y
 *     contraseña (min 8, max 72 bytes, letra y número). En una transacción
 *     asegura puesto 'Administrador' y departamento 'Administración' (del
 *     seed o creándolos), inserta el empleado EMP-0001 y el usuario ADMIN
 *     activo con hash de PasswordHasher, tema theme-light y empleado
 *     vinculado; marca configuracion.sistema_instalado_en.
 *  5. Finalización: resumen (motor, host, base de datos, URL, zona horaria,
 *     moneda y correo del admin; nunca la contraseña). Al finalizar escribe
 *     installed=true en config/app.php, crea install.lock SIEMPRE, renombra
 *     public/install a public/install_disabled (try/finally; si falla, aviso
 *     con instrucción manual) y redirige a /login antes de salir.
 */
