<?php
/**
 * _admin_header.php — Cabecera y sub-navegación unificadas para Editor y Estadísticas.
 *
 * Variables opcionales en scope:
 *   - $admin_nav_section    ('editor' | 'stats')
 *   - $admin_nav_sub        (sub-pestaña activa según sección)
 *   - $admin_nav_actions    (array de ['href','label','class'?, 'target'?])
 *   - $admin_deploy_pending (int, cambios pendientes en GitHub/RDI para badge en Ajustes)
 */

$__ah_section = ($admin_nav_section ?? 'editor') === 'stats' ? 'stats' : 'editor';
$__ah_sub     = (string)($admin_nav_sub ?? ($__ah_section === 'stats' ? 'comercial' : 'carta'));
$__ah_actions = is_array($admin_nav_actions ?? null) ? $admin_nav_actions : [];
$__ah_pending = isset($admin_deploy_pending) ? max(0, (int)$admin_deploy_pending) : 0;
$__ah_is_rdi  = (strtolower(basename(__DIR__)) === 'rdi');

$__ah_sub_items = ($__ah_section === 'stats')
    ? [
        'comercial'  => ['href' => 'panel.php',               'label' => '📊 Comercial'],
        'archivo'    => ['href' => 'panel_archivo.php',       'label' => '📚 Archivo'],
        'concurso'   => ['href' => 'panel_concurso.php',      'label' => '🏆 Armá tu pizza'],
        'calendario' => ['href' => 'panel_pizzas_semana.php', 'label' => '📅 Calendario semanal'],
    ]
    : [
        'carta'     => ['href' => 'editor.php?tab=carta',     'label' => '🍕 Carta'],
        'combos'    => ['href' => 'editor.php?tab=combos',    'label' => '🎁 Combos'],
        'home'      => ['href' => 'editor.php?tab=home',      'label' => '🏠 Home'],
        'semanales' => ['href' => 'editor.php?tab=semanales', 'label' => '📅 Pizzas semana'],
        'ajustes'   => ['href' => 'editor.php?tab=ajustes',   'label' => '⚙️ Ajustes y Datos'],
    ];

$__ah_sub_aria = ($__ah_section === 'stats') ? 'Vistas de estadísticas' : 'Secciones del editor';
$__ah_esc = static fn(string $s): string => htmlspecialchars($s, ENT_QUOTES, 'UTF-8');
?>
<header class="rrbb-admin-header">
    <div class="rrbb-admin-header__inner">
        <a href="<?php echo $__ah_section === 'stats' ? 'panel.php' : 'editor.php'; ?>" class="rrbb-admin-brand">
            <img src="favicon.png" alt="" width="30" height="30">
            <span class="rrbb-admin-brand__name">Arrabbiata</span>
            <?php if ($__ah_is_rdi): ?>
                <span class="rrbb-env-pill" title="Entorno de pruebas /rdi">RDI</span>
            <?php endif; ?>
        </a>

        <nav class="rrbb-workspace-nav" aria-label="Espacio de trabajo">
            <a href="editor.php"
               class="rrbb-workspace-link"
               <?php echo $__ah_section === 'editor' ? 'aria-current="page"' : ''; ?>>✏️ Editor</a>
            <a href="panel.php"
               class="rrbb-workspace-link"
               <?php echo $__ah_section === 'stats' ? 'aria-current="page"' : ''; ?>>📊 Estadísticas</a>
        </nav>

        <div class="rrbb-admin-utils">
            <a href="index.php#home" target="_blank" rel="noopener" class="rrbb-util-link rrbb-util-link--public">Home ↗</a>
            <a href="carta/" target="_blank" rel="noopener" class="rrbb-util-link rrbb-util-link--public">Carta ↗</a>
            <a href="tienda/" target="_blank" rel="noopener" class="rrbb-util-link rrbb-util-link--public">Tienda ↗</a>
            <a href="logout.php" class="rrbb-util-link rrbb-util-link--logout">Salir</a>
        </div>
    </div>
</header>

<nav class="rrbb-admin-subnav" aria-label="<?php echo $__ah_esc($__ah_sub_aria); ?>">
    <div class="rrbb-admin-subnav__inner">
        <ul class="rrbb-subnav-list">
            <?php foreach ($__ah_sub_items as $__key => $__item):
                $__is_cur = ($__key === $__ah_sub);
            ?>
                <li>
                    <a href="<?php echo $__ah_esc($__item['href']); ?>"
                       class="rrbb-subnav-link"
                       <?php echo $__is_cur ? 'aria-current="page"' : ''; ?>>
                        <span><?php echo $__ah_esc($__item['label']); ?></span>
                        <?php if ($__ah_section === 'editor' && $__key === 'ajustes' && $__ah_pending > 0): ?>
                            <span class="rrbb-nav-badge" title="<?php echo $__ah_pending; ?> cambio(s) listos para publicar a producción"><?php echo $__ah_pending; ?></span>
                        <?php endif; ?>
                    </a>
                </li>
            <?php endforeach; ?>
        </ul>

        <?php if (!empty($__ah_actions)): ?>
            <div class="rrbb-subnav-actions">
                <?php foreach ($__ah_actions as $__act):
                    $__aHref  = (string)($__act['href'] ?? '#');
                    $__aLabel = (string)($__act['label'] ?? '');
                    $__aClass = trim('rrbb-sub-btn ' . (string)($__act['class'] ?? ''));
                    $__aTgt   = (string)($__act['target'] ?? '');
                ?>
                    <a href="<?php echo $__ah_esc($__aHref); ?>"
                       class="<?php echo $__ah_esc($__aClass); ?>"
                       <?php if ($__aTgt === '_blank'): ?>target="_blank" rel="noopener"<?php endif; ?>><?php echo $__ah_esc($__aLabel); ?></a>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </div>
</nav>
