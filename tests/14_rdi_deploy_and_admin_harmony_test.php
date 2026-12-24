<?php
declare(strict_types=1);

require_once __DIR__ . '/bootstrap.php';
require_once RRBB_ROOT . '/_deploy_helpers.php';

$tmpRoot = sys_get_temp_dir() . '/rrbb_rdi_deploy_test_' . getmypid() . '_' . bin2hex(random_bytes(3));
$prodDir = $tmpRoot . '/public_html';
$rdiDir  = $prodDir . '/rdi';
$ghDir   = $prodDir . '/github';

$mkdirP = static function (string $dir): void {
    if (!is_dir($dir) && !mkdir($dir, 0755, true) && !is_dir($dir)) {
        throw new RuntimeException("No se pudo crear {$dir}");
    }
};

$rmrf = static function (string $dir) use (&$rmrf): void {
    if (!is_dir($dir) || is_link($dir)) return;
    foreach (scandir($dir) ?: [] as $entry) {
        if ($entry === '.' || $entry === '..') continue;
        $p = $dir . '/' . $entry;
        if (is_dir($p) && !is_link($p)) {
            $rmrf($p);
        } else {
            @unlink($p);
        }
    }
    @rmdir($dir);
};

try {
    // 1. Validar que los nuevos archivos del sistema visual son desplegables por la whitelist
    rrbb_test_assert_equals('admin.css', rrbbDeployValidateRelativePath('admin.css'), 'admin.css debe estar permitido en la whitelist de deploy');
    rrbb_test_assert_equals('_admin_header.php', rrbbDeployValidateRelativePath('_admin_header.php'), '_admin_header.php debe estar permitido en la whitelist de deploy');

    // 2. Armar árbol simulado: public_html + /rdi (home-rediseno) + /github (main)
    $mkdirP($rdiDir . '/.git');
    $mkdirP($ghDir . '/.git');

    file_put_contents($prodDir . '/index.php', "<?php echo 'prod v1';\n");
    file_put_contents($rdiDir . '/index.php', "<?php echo 'rdi v2';\n");
    file_put_contents($rdiDir . '/admin.css', "body {}\n");
    file_put_contents($rdiDir . '/.git/HEAD', "ref: refs/heads/home-rediseno\n");
    $mkdirP($rdiDir . '/.git/logs');
    file_put_contents(
        $rdiDir . '/.git/logs/HEAD',
        "0000000000000000000000000000000000000000 1111111111111111111111111111111111111111 Dev <d@e.com> 1766500000 +0000\tcommit: rdi update\n"
    );

    file_put_contents($ghDir . '/index.php', "<?php echo 'github v1';\n");
    file_put_contents($ghDir . '/.git/HEAD', "ref: refs/heads/main\n");
    $mkdirP($ghDir . '/.git/logs');
    file_put_contents(
        $ghDir . '/.git/logs/HEAD',
        "0000000000000000000000000000000000000000 2222222222222222222222222222222222222222 Dev <d@e.com> 1766500100 +0000\tcommit: main update\n"
    );

    // 3. Desde /public_html/rdi (por defecto usa /rdi y detecta ambas fuentes)
    $pRdi = rrbbResolveDeployPaths($rdiDir);
    rrbb_test_assert($pRdi['is_running_in_rdi'] === true, 'Debe detectar que corre dentro de /rdi');
    rrbb_test_assert($pRdi['is_running_in_github'] === false, 'No debe marcar is_running_in_github cuando corre en /rdi');
    rrbb_test_assert_equals('rdi', $pRdi['source_key'], 'El origen por defecto en /rdi debe ser rdi');
    rrbb_test_assert_equals(realpath($rdiDir) ?: $rdiDir, realpath($pRdi['src']) ?: $pRdi['src'], 'src debe apuntar a /rdi');
    rrbb_test_assert_equals(realpath($prodDir) ?: $prodDir, realpath($pRdi['dst']) ?: $pRdi['dst'], 'dst debe apuntar a public_html');
    rrbb_test_assert(isset($pRdi['available_sources']['rdi'], $pRdi['available_sources']['github']), 'Debe listar tanto rdi como github como orígenes disponibles');

    $stRdi = rrbbInspectDeployStatus($rdiDir);
    rrbb_test_assert($stRdi['available'] === true, 'rrbbInspectDeployStatus desde /rdi debe estar disponible');
    rrbb_test_assert_equals('home-rediseno', (string)($stRdi['git']['branch'] ?? ''), 'Debe detectar rama home-rediseno en /rdi');
    rrbb_test_assert_equals('1111111', (string)($stRdi['git']['hash'] ?? ''), 'Debe leer hash corto de /rdi');
    $pendingFiles = array_column($stRdi['pending'], 'file');
    rrbb_test_assert(in_array('index.php', $pendingFiles, true) && in_array('admin.css', $pendingFiles, true), 'Debe detectar index.php y admin.css pendientes desde /rdi');

    // 4. Desde /public_html/rdi eligiendo preferencia 'github'
    $stGhFromRdi = rrbbInspectDeployStatus($rdiDir, 'github');
    rrbb_test_assert($stGhFromRdi['available'] === true, 'Preferencia github desde /rdi debe estar disponible');
    rrbb_test_assert_equals('github', $stGhFromRdi['source_key'], 'source_key debe cambiar a github');
    rrbb_test_assert_equals('main', (string)($stGhFromRdi['git']['branch'] ?? ''), 'Debe leer rama main desde /github');
    rrbb_test_assert_equals('2222222', (string)($stGhFromRdi['git']['hash'] ?? ''), 'Debe leer hash corto de /github');

    // 5. Desde /public_html (producción) prefiere /github si existe
    $pProd = rrbbResolveDeployPaths($prodDir);
    rrbb_test_assert_equals('github', $pProd['source_key'], 'Desde public_html debe preferir /github si existe');
    rrbb_test_assert_equals('main', (string)(rrbbInspectDeployStatus($prodDir)['git']['branch'] ?? ''), 'Desde public_html debe leer rama de /github');

    // 6. Si en /public_html solo existe /rdi, hace fallback a /rdi
    $onlyRdiRoot = $tmpRoot . '/only_rdi_prod';
    $onlyRdiSrc  = $onlyRdiRoot . '/rdi';
    $mkdirP($onlyRdiSrc);
    file_put_contents($onlyRdiRoot . '/index.php', "<?php echo 'p';\n");
    file_put_contents($onlyRdiSrc . '/index.php', "<?php echo 'r';\n");
    $pOnlyRdi = rrbbResolveDeployPaths($onlyRdiRoot);
    rrbb_test_assert_equals('rdi', $pOnlyRdi['source_key'], 'Si solo existe /rdi en public_html debe hacer fallback a rdi');
    rrbb_test_assert(rrbbInspectDeployStatus($onlyRdiRoot)['available'] === true, 'Fallback a /rdi debe quedar available=true');

    // 7. Desde /public_html/github mantiene compatibilidad total
    $pGh = rrbbResolveDeployPaths($ghDir);
    rrbb_test_assert($pGh['is_running_in_github'] === true, 'Debe detectar que corre dentro de /github');
    rrbb_test_assert_equals('github', $pGh['source_key'], 'source_key en /github debe ser github');
    rrbb_test_assert_equals(realpath($prodDir) ?: $prodDir, realpath($pGh['dst']) ?: $pGh['dst'], 'dst desde /github debe apuntar a public_html');

    // 8. Preferencia inválida se ignora de forma segura
    $pBadPref = rrbbResolveDeployPaths($rdiDir, '../etc');
    rrbb_test_assert_equals('rdi', $pBadPref['source_key'], 'Preferencia inválida debe ignorarse y caer al origen válido');

    // 9. Verificar armonización estética estática en las 5 páginas admin + deploy_source en Ajustes
    $adminPages = [
        'editor.php',
        'panel.php',
        'panel_archivo.php',
        'panel_concurso.php',
        'panel_pizzas_semana.php',
    ];
    foreach ($adminPages as $pg) {
        $code = (string)file_get_contents(RRBB_ROOT . '/' . $pg);
        rrbb_test_assert(strpos($code, 'admin.css') !== false, "{$pg} debe enlazar admin.css");
        rrbb_test_assert(strpos($code, '_admin_header.php') !== false, "{$pg} debe incluir _admin_header.php");
        rrbb_test_assert(strpos($code, 'rrbb-admin-body') !== false, "{$pg} debe usar clase rrbb-admin-body");
    }

    $ajustesCode = (string)file_get_contents(RRBB_ROOT . '/_editor_ajustes_tab.php');
    rrbb_test_assert(strpos($ajustesCode, 'name="deploy_source"') !== false, '_editor_ajustes_tab.php debe enviar deploy_source');
    rrbb_test_assert(strpos($ajustesCode, 'No detectado') !== false, '_editor_ajustes_tab.php debe mostrar diagnóstico cuando deploy no está disponible');

    // 10. Renderizar _admin_header.php en modo editor y stats para asegurar cero errores PHP
    $renderHeader = static function (string $section, string $sub, int $pending = 0): string {
        $admin_nav_section    = $section;
        $admin_nav_sub        = $sub;
        $admin_nav_actions    = [['href' => '#x', 'label' => 'Acción']];
        $admin_deploy_pending = $pending;
        ob_start();
        include RRBB_ROOT . '/_admin_header.php';
        return (string)ob_get_clean();
    };
    $hEd = $renderHeader('editor', 'ajustes', 3);
    rrbb_test_assert(strpos($hEd, 'aria-current="page"') !== false, 'Header editor debe marcar elemento activo');
    rrbb_test_assert(strpos($hEd, 'rrbb-nav-badge') !== false && strpos($hEd, '>3<') !== false, 'Header editor debe mostrar badge de deploy pendiente');
    $hSt = $renderHeader('stats', 'archivo', 0);
    rrbb_test_assert(strpos($hSt, 'panel_archivo.php') !== false && strpos($hSt, 'aria-current="page"') !== false, 'Header stats debe marcar sub-pestaña Archivo');

    echo "14_rdi_deploy_and_admin_harmony_test: OK (10 verificaciones)\n";
} finally {
    $rmrf($tmpRoot);
}
