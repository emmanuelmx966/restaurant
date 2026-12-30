<?php
/**
 * PoC-03 (TASK-PENTEST-001-30-12-2026): segundo cierre sobre una sesion de caja
 * ya cerrada (resultado observable de la carrera de cierre). Uso:
 * php poc-03-caja-doble-cierre.php <ruta-del-arbol>
 */
$tree = (string) ($argv[1] ?? '');
if ($tree === '' || !is_dir($tree)) {
    fwrite(STDERR, "Uso: php poc-03-caja-doble-cierre.php <ruta-del-arbol>\n");
    exit(1);
}
require $tree . '/tests/bootstrap.php';
$config = Cig\Tests\Support\DbHelper::config();
$db = Cig\Tests\Support\NegocioDb::crear();
$audit = new Cig\Security\AuditLogger($db, $config, new Cig\Security\SessionManager($config));
$hasher = new Cig\Security\PasswordHasher($config);
$qb = new Cig\Core\Database\QueryBuilder('sqlite');
$ventas = new Cig\Modules\Ventas\VentasRepository($db, $qb);
$cajaRepo = new Cig\Modules\Caja\CajaRepository($db, $qb, $ventas);
$service = new Cig\Modules\Caja\CajaService($db, $cajaRepo, $hasher, $config, $audit);

$cajero = Cig\Tests\Support\DbHelper::seedUsuario($db, $config, ['rol' => 'CAJERO', 'email' => 'cajero@cig.test']);
$usuarioId = (string) $cajero['id'];
$cierreRow = $service->apertura('100.00', '10.00', '17.00', $usuarioId);
$id = (string) $cierreRow['id'];
echo "Apertura creada: id=$id\n";
$service->cierre('100.00', '10.00', null, null, $usuarioId);
$cierre = $cajaRepo->find($id);
echo "Primer cierre congelado: fecha_cierre={$cierre['fecha_cierre']} efectivo_real_mxn={$cierre['efectivo_real_mxn']}\n";

// Segundo intento de cierre sobre la MISMA sesion (equivale a la segunda
// peticion concurrente que supero la comprobacion inicial de la carrera).
try {
    $cajaRepo->cerrarCierre($id, [
        'efectivo_real_mxn' => '999.99',
        'diferencia_mxn' => '0.00',
    ]);
    $fila = $cajaRepo->find($id);
    echo "RESULTADO: segundo cierre PERMITIDO -> registro congelado SOBRESCRITO\n";
    echo "fecha_cierre alterada={$fila['fecha_cierre']} efectivo_real_mxn alterado={$fila['efectivo_real_mxn']}\n";
    exit(0);
} catch (Throwable $e) {
    echo "RESULTADO: segundo cierre RECHAZADO -> " . get_class($e) . ': ' . $e->getMessage() . "\n";
    $fila = $cajaRepo->find($id);
    echo "El registro congelado permanece intacto: fecha_cierre={$fila['fecha_cierre']} efectivo_real_mxn={$fila['efectivo_real_mxn']}\n";
    exit(0);
}
