<?php
/**
 * PoC-01 (TASK-PENTEST-001-30-12-2026): rutas generadas por base_url() cuando
 * app.url contiene el hostname suelto que el instalador original escribia
 * (ej. 'localhost'). Uso: php poc-01-base-url.php <ruta-del-arbol>
 */
$tree = (string) ($argv[1] ?? '');
if ($tree === '' || !is_dir($tree)) {
    fwrite(STDERR, "Uso: php poc-01-base-url.php <ruta-del-arbol>\n");
    exit(1);
}
require $tree . '/bootstrap/autoload.php';
$config = Cig\Core\Config::fromArray(['app' => ['url' => 'localhost']]);
$GLOBALS['__cig_config'] = $config;
echo "app.url configurado (salida del instalador original) = 'localhost'\n";
echo "base_url('/ventas')          = '", Cig\Core\base_url('/ventas'), "'\n";
echo "base_url('/api/caja/actual') = '", Cig\Core\base_url('/api/caja/actual'), "'\n";
echo "base_url('/')                = '", Cig\Core\base_url('/'), "'\n";
echo "asset_url('js/app.js')       = '", Cig\Core\asset_url('js/app.js'), "'\n";
