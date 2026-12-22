<?php
/**
 * _editor_semanales_tab.php — Panel "Pizzas de la semana": calendario + listado (Jue-Dom).
 * Fuente: data/pizzas_semana_2026.json (reemplazable desde el propio panel).
 * Requiere en scope: $pdo, $weekly_pizza_meta, $archived_item_ids (opcional), $csrf.
 */
require_once __DIR__ . '/_archivo_data.php';
$__tzNow  = new DateTimeZone('America/Argentina/Cordoba');
$__curYear = (int)(new DateTimeImmutable('now', $__tzNow))->format('Y');
$__lastYear = max($__curYear, 2026);
$__wkYear = (int)($_GET['year'] ?? $_POST['year'] ?? $__curYear);
if ($__wkYear < 2022 || $__wkYear > $__lastYear) $__wkYear = min(max($__curYear, 2022), $__lastYear);
$__wkFile = __DIR__ . '/data/pizzas_semana_' . $__wkYear . '.json';
$__wk     = is_file($__wkFile) ? json_decode((string)file_get_contents($__wkFile), true) : null;
$__wkList = is_array($__wk['pizzas_de_la_semana'] ?? null) ? $__wk['pizzas_de_la_semana'] : [];
$__wkNotes = [];
foreach (($__wk['semanas_faltantes'] ?? []) as $__f) {
    if (!empty($__f['motivo_conocido'])) $__wkNotes[$__f['semana_inicio']] = $__f['motivo_conocido'];
}

$__norm = function (string $s): string {
    $s = mb_strtolower($s, 'UTF-8');
    $s = preg_replace('/\([^)]*\)/u', '', $s);                 // quita "(v1)"
    $s = strtr($s, ['á'=>'a','é'=>'e','í'=>'i','ó'=>'o','ú'=>'u','ü'=>'u','ñ'=>'n']);
    return trim(preg_replace('/[^a-z0-9]+/', ' ', $s));
};

// Items de la BD
$__dbItems = $pdo->query("SELECT id, name, price, image_url, category_id, description FROM menu_items")->fetchAll(PDO::FETCH_ASSOC);
$__byId = []; $__byName = [];
foreach ($__dbItems as $__r) {
    $__byId[(int)$__r['id']] = $__r;
    $__byName[$__norm((string)$__r['name'])][] = $__r;
}
$__cats = $pdo->query("SELECT id, name FROM categories ORDER BY name")->fetchAll(PDO::FETCH_ASSOC);
$__defaultCat = 0;
foreach ($__cats as $__c) {
    if (stripos($__c['name'], 'pizza') !== false) { $__defaultCat = (int)$__c['id']; break; }
}

// Semanas (jueves) del año
$__weeks = [];
$__tz = new DateTimeZone('America/Argentina/Cordoba');
$__d = new DateTimeImmutable($__wkYear . ($__wkYear === 2022 ? '-09-01' : '-01-01'), $__tz); // apertura: sept 2022
while ((int)$__d->format('N') !== 4) $__d = $__d->modify('+1 day');
for ($__n = 1; (int)$__d->format('Y') === $__wkYear; $__n++, $__d = $__d->modify('+7 days')) {
    $thu = $__d->format('Y-m-d');
    $__weeks[$thu] = ['n' => $__n, 'thu' => $thu, 'sun' => $__d->modify('+3 days')->format('Y-m-d'), 'entries' => []];
}

// Cruce JSON ↔ BD
foreach ($__wkList as $__i => $__p) {
    $thu = (string)($__p['semana_inicio'] ?? '');
    $__db = null;
    if (!empty($__p['db_id']) && isset($__byId[(int)$__p['db_id']])) {
        $__db = $__byId[(int)$__p['db_id']];
    } else {
        $m = $__byName[$__norm((string)$__p['nombre'])] ?? [];
        if ($m) $__db = $m[0];
    }
    $__p['_idx'] = $__i;
    $__p['_key'] = 'j' . $__i;
    $__p['_db']  = $__db;
    $__p['_img'] = ($__db['image_url'] ?? '') ?: ($__p['image_url'] ?? '');
    $__jImg = (string)($__p['image_url'] ?? '');
    $__p['_img_remote'] = preg_match('#^https?://#i', $__jImg) && (!$__db || !preg_match('#^/#', (string)$__db['image_url']));
    $__loc = (string)($__p['_db']['image_url'] ?? $__jImg);
    $__p['_img_missing'] = $__loc !== '' && $__loc[0] === '/' && !is_file(rtrim((string)$_SERVER['DOCUMENT_ROOT'], '/') . strtok($__loc, '?'));
    $__p['_db_noimg'] = $__db && trim((string)$__db['image_url']) === '' && $__jImg !== '';
    $__p['_meta_ok'] = $__db && (($weekly_pizza_meta[(string)$__db['id']]['week_start'] ?? '') === $thu);
    if (!isset($__weeks[$thu])) $__weeks[$thu] = ['n' => (int)($__p['numero_semana_jue_dom_2026'] ?? 0), 'thu' => $thu, 'sun' => $__p['semana_fin'] ?? $thu, 'entries' => []];
    $__weeks[$thu]['entries'][] = $__p;
}
// Pizzas ya asignadas por meta de la BD (aunque no estén en el JSON)
$__inJsonIds = [];
foreach ($__wkList as $__p) { /* ids ya cubiertos se detectan abajo */ }
foreach ($weekly_pizza_meta as $__id => $__m) {
    $thu = (string)($__m['week_start'] ?? '');
    if (!isset($__weeks[$thu], $__byId[(int)$__id])) continue;
    $dup = false;
    foreach ($__weeks[$thu]['entries'] as $__e) if ($__e['_db'] && (int)$__e['_db']['id'] === (int)$__id) $dup = true;
    if ($dup) continue;
    $__r = $__byId[(int)$__id];
    $__weeks[$thu]['entries'][] = ['nombre' => $__r['name'], 'ingredientes' => [], 'precio' => $__r['price'], '_idx' => -1,
        '_db' => $__r, '_img' => $__r['image_url'], '_meta_ok' => true, '_img_remote' => false, '_db_noimg' => false, '_key' => 'd' . (int)$__id, 'notas' => 'Solo en BD (no está en el JSON)'];
}
ksort($__weeks);

$__today = (new DateTimeImmutable('now', $__tz))->format('Y-m-d');
$__stat = ['ok' => 0, 'falta' => 0, 'pend' => 0, 'futuro' => 0, 'noimg' => 0, 'nodb' => 0, 'remote' => 0, 'veg' => 0, 'total_pz' => 0];
foreach ($__weeks as $thu => &$__w) {
    if ($__w['entries']) {
        $__w['status'] = 'ok'; $__stat['ok']++;
        foreach ($__w['entries'] as &$__e) {
            if ((!empty($__e['_img_remote']) || !empty($__e['_db_noimg']))) $__stat['remote']++;
            if (!$__e['_db']) $__stat['nodb']++;
            elseif (trim((string)$__e['_db']['image_url']) === '') $__stat['noimg']++;
            $__manVeg = (array_key_exists('vegetariana', $__e) && is_bool($__e['vegetariana'])) ? $__e['vegetariana'] : null;
            $__descForVeg = (string)(($__e['descripcion'] ?? '') ?: ($__e['_db']['description'] ?? ''));
            $__e['_veg'] = rrbbClassifyPizzaVegetarian(
                is_array($__e['ingredientes'] ?? null) ? $__e['ingredientes'] : [],
                is_array($__e['ingredientes_filtro'] ?? null) ? $__e['ingredientes_filtro'] : [],
                $__descForVeg,
                (string)($__e['nombre'] ?? ''),
                $__manVeg
            );
            $__stat['total_pz']++;
            if (!empty($__e['_veg']['is_vegetarian'])) $__stat['veg']++;
        }
        unset($__e);
    } elseif ($thu > $__today) { $__w['status'] = 'futuro'; $__stat['futuro']++; }
    else { $__w['status'] = 'falta'; $__stat['falta']++; }
}
unset($__w);
$__pzData = [];
$__filtCounts = [];
foreach (glob(__DIR__ . '/data/pizzas_semana_*.json') ?: [] as $__jf) {
    $__jd = json_decode((string)@file_get_contents($__jf), true);
    foreach (($__jd['pizzas_de_la_semana'] ?? []) as $__jp) {
        if (!is_array($__jp) || !is_array($__jp['ingredientes_filtro'] ?? null)) continue;
        foreach ($__jp['ingredientes_filtro'] as $__ft) {
            if (!is_scalar($__ft)) continue;
            $__ft = trim((string)$__ft);
            if ($__ft === '') continue;
            $__fk = mb_strtolower($__ft, 'UTF-8');
            if (!isset($__filtCounts[$__fk])) $__filtCounts[$__fk] = ['label' => $__ft, 'count' => 0];
            $__filtCounts[$__fk]['count']++;
        }
    }
}
usort($__filtCounts, fn($a, $b) => ($b['count'] <=> $a['count']) ?: strcasecmp($a['label'], $b['label']));
$__allFilterTags = array_values(array_column($__filtCounts, 'label'));
if (function_exists('rrbbCollectArchiveFilterVocabulary')) {
    $__seenAllTags = array_fill_keys(array_map(static fn($x) => mb_strtolower((string)$x, 'UTF-8'), $__allFilterTags), true);
    foreach (rrbbCollectArchiveFilterVocabulary($pdo) as $__vTag) {
        $__vk = mb_strtolower($__vTag, 'UTF-8');
        if (!isset($__seenAllTags[$__vk])) {
            $__seenAllTags[$__vk] = true;
            $__allFilterTags[] = $__vTag;
        }
    }
}
$__homeCarouselKeys = array_fill_keys(
    array_map(static fn($v) => strtolower(trim((string)$v)), is_array($home_cfg['semanales']['pizza_keys'] ?? null) ? $home_cfg['semanales']['pizza_keys'] : []),
    true
);
foreach ($__weeks as $__w) foreach ($__w['entries'] as $__e) {
    $__dbId      = !empty($__e['_db']['id']) ? (int)$__e['_db']['id'] : 0;
    $__metaEntry = ($__dbId > 0 && isset($weekly_pizza_meta[(string)$__dbId]) && is_array($weekly_pizza_meta[(string)$__dbId]))
        ? $weekly_pizza_meta[(string)$__dbId]
        : [];
    $__rawPid = strtolower(trim((string)($__e['pizza_id'] ?? ($__metaEntry['pizza_id'] ?? ''))));
    if ($__rawPid !== '' && rrbbArchivoIsImmutablePizzaId($__rawPid)) {
        $__entryKey = $__rawPid;
    } elseif ((int)($__e['_idx'] ?? -1) < 0 && $__dbId > 0) {
        $__entryKey = rrbbArchivoGeneratePizzaId((string)$__w['thu'], 'db|' . $__dbId . '|' . (string)$__w['thu']);
    } else {
        $__entryKey = rrbbArchivoGeneratePizzaId((string)$__w['thu'], (string)$__w['thu'] . '|' . rrbbArchivoNormName((string)$__e['nombre']));
    }
    $__legacyAliases = array_merge(
        is_array($__e['legacy_keys'] ?? null) ? $__e['legacy_keys'] : [],
        is_array($__metaEntry['legacy_keys'] ?? null) ? $__metaEntry['legacy_keys'] : [],
        [rrbbArchivoBuildPizzaKey((string)$__w['thu'], (string)$__e['nombre'])]
    );
    $__inHome = !empty($__homeCarouselKeys[$__entryKey]);
    if (!$__inHome) {
        foreach ($__legacyAliases as $__la) {
            $__lal = strtolower(trim((string)$__la));
            if ($__lal !== '' && !empty($__homeCarouselKeys[$__lal])) {
                $__inHome = true;
                break;
            }
        }
    }
    $__cartaDesc = trim((string)($__e['_db']['description'] ?? ''));
    $__jsonDesc  = trim((string)($__e['descripcion'] ?? ''));
    $__descVal   = ($__cartaDesc !== '') ? $__cartaDesc : $__jsonDesc;
    $__descSrc   = ($__cartaDesc !== '') ? 'carta' : (($__jsonDesc !== '') ? 'json' : '');
    $__filtArr   = !empty($__e['ingredientes_filtro']) && is_array($__e['ingredientes_filtro'])
        ? array_values($__e['ingredientes_filtro'])
        : (is_array($__metaEntry['ingredientes_filtro'] ?? null) ? array_values($__metaEntry['ingredientes_filtro']) : []);
    $__pzData[$__e['_key']] = [
        'idx'         => (int)($__e['_idx'] ?? -1),
        'entry_key'   => $__entryKey,
        'year'        => (int)substr((string)$__w['thu'], 0, 4),
        'week_start'  => (string)$__w['thu'],
        'week_end'    => (string)$__w['sun'],
        'week_num'    => (int)($__w['n'] ?? 0),
        'name'        => (string)$__e['nombre'],
        'img'         => (string)$__e['_img'],
        'img_db'      => trim((string)($__e['_db']['image_url'] ?? '')),
        'img_json'    => trim((string)($__e['image_url'] ?? '')),
        'ing'         => array_values($__e['ingredientes'] ?? []),
        'filt'        => $__filtArr,
        'desc'        => $__descVal,
        'desc_source' => $__descSrc,
        'price'       => ($__e['precio'] ?? ($__e['_db']['price'] ?? null)),
        'week'       => 'Jue ' . date('d/m/Y', strtotime($__w['thu'])) . ' – Dom ' . date('d/m/Y', strtotime($__w['sun'])),
        'notes'      => (string)($__e['notas'] ?? ''),
        'src'        => array_values($__e['fuentes'] ?? []),
        'dbid'       => $__e['_db']['id'] ?? null,
        'veg'        => !empty($__e['_veg']['is_vegetarian']),
        'veg_source' => (string)($__e['_veg']['source'] ?? 'auto'),
        'veg_manual' => $__e['_veg']['manual'] ?? null,
        'veg_auto'   => !empty($__e['_veg']['auto_value']),
        'veg_meat'   => array_values($__e['_veg']['matched_meat'] ?? []),
        'in_home'    => $__inHome,
    ];
}
$__months = ['', 'Enero','Febrero','Marzo','Abril','Mayo','Junio','Julio','Agosto','Septiembre','Octubre','Noviembre','Diciembre'];
$__h = fn($s) => htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8');
$__fmt = fn($ymd) => date('d/m', strtotime($ymd));
?>
<style>
.wkb{font-family:inherit}
.wkb-stats{display:flex;flex-wrap:wrap;gap:8px;margin:12px 0}
.wkb-chip{padding:6px 12px;border-radius:999px;font-size:.85rem;font-weight:700;border:1px solid #ccc;background:#fff}
.wkb-chip.ok{background:#e6f6ea;border-color:#7cc58d}.wkb-chip.falta{background:#fde8e8;border-color:#e57373;color:#b71c1c}
.wkb-chip.warn{background:#fff4dc;border-color:#e6b84d}.wkb-chip.futuro{background:#eef1f6;color:#555}
.wkb-chip.veg{background:#dcfce7;border-color:#86efac;color:#166534}
.wkb-toolbar{display:flex;flex-wrap:wrap;gap:8px;align-items:center;margin:10px 0}
.wkb-toolbar button,.wkb-btn{cursor:pointer;border:1px solid #888;background:#fff;border-radius:8px;padding:6px 12px;font-size:.85rem}
.wkb-toolbar button.on{background:#222;color:#fff;border-color:#222}
.wkb-month{margin:18px 0 6px;font-weight:800;font-size:1.05rem}
.wkb-grid{display:grid;grid-template-columns:repeat(auto-fill,minmax(190px,1fr));gap:10px}
.wkb-cell{border:2px solid #ddd;border-radius:10px;background:#fff;overflow:hidden;display:flex;flex-direction:column}
.wkb-cell.ok{border-color:#7cc58d}.wkb-cell.falta{border-color:#e53935;background:#fff5f5}.wkb-cell.futuro{border-style:dashed;opacity:.75}
.wkb-head{font-size:.75rem;padding:4px 8px;background:#f3f3f3;display:flex;justify-content:space-between;font-weight:700}
.wkb-cell.falta .wkb-head{background:#e53935;color:#fff}
.wkb-pz{display:flex;gap:8px;padding:8px;align-items:center;border-top:1px solid #eee}
.wkb-pz:first-of-type{border-top:0}
.wkb-pz img,.wkb-ph{width:48px;height:48px;border-radius:8px;object-fit:cover;flex:none;background:#eee;display:flex;align-items:center;justify-content:center;font-size:.6rem;color:#888;text-align:center}
.wkb-pz b{font-size:.85rem;line-height:1.1}
.wkb-tag{display:inline-block;font-size:.65rem;padding:1px 6px;border-radius:6px;margin-top:2px;background:#eee}
.wkb-tag.red{background:#fde8e8;color:#b71c1c}.wkb-tag.yel{background:#fff4dc;color:#8a6100}.wkb-tag.grn{background:#e6f6ea;color:#1b6b2f}
.wkb-tag.veg{background:#dcfce7;color:#166534;border:1px solid #86efac}
.wkb-tag.home{background:#dbeafe;color:#1e40af;border:1px solid #93c5fd;font-weight:700}
.wkb-home-btn{cursor:pointer;border:1px solid #93c5fd;background:#eff6ff;color:#1e40af;border-radius:8px;padding:7px 12px;font-size:.82rem;font-weight:700;width:100%;transition:background .15s,color .15s,border-color .15s}
.wkb-home-btn:hover{background:#dbeafe}
.wkb-home-btn.on{background:#1A5FBF;border-color:#1A5FBF;color:#fff}
.wkb-home-btn.on:hover{background:#154da0;border-color:#154da0}
.wkb-veg-toggle{display:flex;flex-wrap:wrap;gap:6px;align-items:center;margin-top:6px}
.wkb-veg-btn{cursor:pointer;border:1px solid #bbb;background:#f7f7f7;color:#333;border-radius:999px;padding:4px 11px;font-size:.78rem;font-weight:700}
.wkb-veg-btn.on[data-veg-val="auto"]{background:#222;color:#fff;border-color:#222}
.wkb-veg-btn.on[data-veg-val="1"]{background:#166534;color:#fff;border-color:#166534}
.wkb-veg-btn.on[data-veg-val="0"]{background:#b71c1c;color:#fff;border-color:#b71c1c}
.wkb-empty{padding:10px;font-size:.8rem;color:#b71c1c;font-weight:700}
.wkb-note{font-weight:400;color:#777;font-size:.72rem;display:block}
.wkb table{width:100%;border-collapse:collapse;font-size:.85rem;background:#fff}
.wkb th,.wkb td{padding:6px 8px;border-bottom:1px solid #e4e4e4;text-align:left;vertical-align:middle}
.wkb tr.falta td{background:#fde8e8;color:#b71c1c;font-weight:700}
.wkb-view{display:none}.wkb-view.on{display:block}
.wkb-filt-chips{display:flex;flex-wrap:wrap;gap:4px;margin-top:6px;max-height:140px;overflow:auto}
.wkb-filt-chip{cursor:pointer;border:1px solid #bbb;background:#f7f7f7;color:#333;border-radius:999px;padding:2px 9px;font-size:.75rem;line-height:1.4}
.wkb-filt-chip.on{background:#222;color:#fff;border-color:#222}
.wkb-filt-status{font-size:.8rem;margin-left:8px}
.wkb-filt-status.ok{color:#1b6b2f;font-weight:700}
.wkb-filt-status.err{color:#b71c1c;font-weight:700}
</style>
<div class="wkb">
<h2>📅 Pizzas de la semana <small style="font-weight:400">(Jueves a Domingo)</small></h2>
<div class="wkb-toolbar" style="gap:4px">
<?php for ($__y = 2022; $__y <= $__lastYear; $__y++): ?>
    <a href="editor.php?tab=semanales&amp;year=<?php echo $__y; ?>" class="wkb-btn" style="text-decoration:none;<?php echo $__y === $__wkYear ? 'background:#222;color:#fff' : ''; ?>"><?php echo $__y; ?></a>
<?php endfor; ?>
<?php if ($__wkYear === 2022): ?><span style="font-size:.8rem;color:#777">Apertura: septiembre 2022</span><?php endif; ?>
<?php if ($__wkList): ?><a href="editor.php?weekly_export=<?php echo $__wkYear; ?>" class="wkb-btn" style="text-decoration:none;margin-left:auto">⬇️ Exportar JSON <?php echo $__wkYear; ?></a><?php endif; ?>
    <a href="archivo" target="_blank" rel="noopener" class="wkb-btn" style="text-decoration:none;<?php echo $__wkList ? '' : 'margin-left:auto'; ?>">👁️ Ver galería pública</a>
    <a href="panel_archivo.php" target="_blank" rel="noopener" class="wkb-btn" style="text-decoration:none">📊 Estadísticas</a>
</div>

<?php if (!$__wkList): ?>
    <p class="error">No hay datos para <?php echo $__wkYear; ?> (<code>data/pizzas_semana_<?php echo $__wkYear; ?>.json</code>): todas las semanas figuran como faltantes. Podés subir el JSON abajo.</p>
<?php endif; ?>

<div class="wkb-stats">
    <span class="wkb-chip ok">✅ Semanas con pizza: <?php echo $__stat['ok']; ?></span>
    <span class="wkb-chip falta">⚠️ Semanas SIN pizza: <?php echo $__stat['falta']; ?></span>
    <span class="wkb-chip futuro">⏳ Por venir: <?php echo $__stat['futuro']; ?></span>
    <span class="wkb-chip veg" id="wkb-stat-veg">🥬 Vegetarianas: <?php echo $__stat['veg']; ?> / <?php echo $__stat['total_pz']; ?></span>
    <span class="wkb-chip warn">🖼️ En BD sin foto: <?php echo $__stat['noimg']; ?></span>
    <span class="wkb-chip warn">🌐 Fotos por copiar a hosting: <?php echo $__stat['remote']; ?></span>
    <span class="wkb-chip warn">📥 Por cargar a la BD: <?php echo $__stat['nodb']; ?></span>
</div>

<div class="wkb-toolbar">
    <button type="button" class="on" data-v="cal">📆 Calendario</button>
    <button type="button" data-v="list">📋 Listado</button>
    <label style="font-size:.85rem;cursor:pointer"><input type="checkbox" id="wkb-only-missing"> Mostrar solo semanas faltantes / por cargar</label>
    <label style="font-size:.85rem;cursor:pointer"><input type="checkbox" id="wkb-only-veg"> 🥬 Solo vegetarianas (sin carnes)</label>
    <span id="wkb-filter-count" style="font-size:.8rem;color:#555;font-weight:600"></span>
    <form method="post" style="margin-left:auto;display:flex;gap:6px;align-items:center;flex-wrap:wrap">
        <input type="hidden" name="csrf_token" value="<?php echo $__h($_SESSION['csrf_token']); ?>">
        <input type="hidden" name="active_tab" value="semanales">
        <input type="hidden" name="action" value="weekly_board_load">
        <input type="hidden" name="idx" value="all">
        <input type="hidden" name="year" value="<?php echo $__wkYear; ?>">
        <select name="category_id" title="Categoría para las pizzas nuevas">
            <?php foreach ($__cats as $__c): ?>
                <option value="<?php echo (int)$__c['id']; ?>" <?php echo (int)$__c['id'] === $__defaultCat ? 'selected' : ''; ?>><?php echo $__h($__c['name']); ?></option>
            <?php endforeach; ?>
        </select>
        <button type="submit" class="wkb-btn" onclick="return confirm('Se crearán en la BD (archivadas) y se copiarán las fotos remotas a tu hosting para todas las pizzas que faltan y se asignará la semana a todas. ¿Continuar?')">📥 Cargar / sincronizar todas</button>
    </form>
</div>

<?php
// Render de una pizza (card/fila)
$__pzAction = function (array $e, int $catDefault) use ($__h): string {
    if ($e['_idx'] < 0) return '';
    $needs = !$e['_db'] || !$e['_meta_ok'] || !empty($e['_img_remote']) || !empty($e['_db_noimg']);
    if (!$needs) return '';
    ob_start(); ?>
    <form method="post" style="display:inline">
        <input type="hidden" name="csrf_token" value="<?php echo $__h($_SESSION['csrf_token']); ?>">
        <input type="hidden" name="active_tab" value="semanales">
        <input type="hidden" name="action" value="weekly_board_load">
        <input type="hidden" name="idx" value="<?php echo (int)$e['_idx']; ?>">
        <input type="hidden" name="year" value="<?php echo (int)$GLOBALS['__wkYear']; ?>">
        <input type="hidden" name="category_id" value="<?php echo $catDefault; ?>">
        <button class="wkb-btn" style="padding:2px 8px;font-size:.7rem"><?php echo !$e['_db'] ? '📥 Cargar' : ($e['_meta_ok'] ? '🖼️ Vincular foto' : '🔗 Sincronizar'); ?></button>
    </form>
    <?php return (string)ob_get_clean();
};
$__tags = function (array $e) {
    if (!$e['_db']) return '<span class="wkb-tag red">No está en BD</span>';
    $dbHas = trim((string)$e['_db']['image_url']) !== '';
    $t = $dbHas ? '<span class="wkb-tag grn">En BD · con foto</span>'
        : (!empty($e['_db_noimg']) ? '<span class="wkb-tag yel">Foto sin vincular a la BD</span>' : '<span class="wkb-tag yel">En BD · sin foto</span>');
    if (!$e['_meta_ok']) $t .= ' <span class="wkb-tag yel">Semana sin asignar</span>';
    if (!empty($e['_img_missing'])) $t .= ' <span class="wkb-tag red">Foto local no encontrada</span>';
    if (!empty($e['_img_remote'])) $t .= ' <span class="wkb-tag yel">Foto remota</span>';
    return $t;
};
$__thumb = fn($e) => $e['_img'] ? '<img src="' . $__h($e['_img']) . '" alt="" loading="lazy">' : '<div class="wkb-ph">sin foto</div>';
?>

<div class="wkb-view on" id="wkb-cal">
<?php $__curM = 0; foreach ($__weeks as $thu => $__w):
    $m = (int)date('n', strtotime($thu));
    if ($m !== $__curM) { if ($__curM) echo '</div></div>'; $__curM = $m; echo '<div class="wkb-month-block"><div class="wkb-month">' . $__months[$m] . '</div><div class="wkb-grid">'; }
    $__pend = ($__w['status'] === 'falta');
    foreach ($__w['entries'] as $__e) if (!$__e['_db'] || !$__e['_meta_ok'] || (!empty($__e['_img_remote']) || !empty($__e['_db_noimg']))) $__pend = true;
?>
    <div class="wkb-cell <?php echo $__w['status']; ?>" data-missing="<?php echo $__pend ? 1 : 0; ?>">
        <div class="wkb-head"><span>Sem <?php echo (int)$__w['n']; ?></span><span>Jue <?php echo $__fmt($__w['thu']); ?> – Dom <?php echo $__fmt($__w['sun']); ?></span></div>
        <?php if (!$__w['entries']): ?>
            <div class="wkb-empty"><?php echo $__w['status'] === 'falta' ? '❌ FALTA la pizza de esta semana' : '⏳ Aún no ocurre'; ?>
                <?php if (!empty($__wkNotes[$thu])): ?><span class="wkb-note"><?php echo $__h($__wkNotes[$thu]); ?></span><?php endif; ?></div>
        <?php endif; ?>
        <?php foreach ($__w['entries'] as $__e):
            $__ePend = !$__e['_db'] || !$__e['_meta_ok'] || !empty($__e['_img_remote']) || !empty($__e['_db_noimg']);
            $__eVeg  = !empty($__e['_veg']['is_vegetarian']);
            $__eHome = !empty($__pzData[$__e['_key']]['in_home']);
        ?>
            <div class="wkb-pz wkb-open" data-pz="<?php echo $__h($__e['_key']); ?>" data-pz-key="<?php echo $__h($__e['_key']); ?>" data-veg="<?php echo $__eVeg ? 1 : 0; ?>" data-pz-missing="<?php echo $__ePend ? 1 : 0; ?>" role="button" tabindex="0" style="cursor:pointer"><?php echo $__thumb($__e); ?>
                <div><b><?php echo $__h($__e['nombre']); ?></b><br><?php echo $__tags($__e); ?> <span class="wkb-tag veg" data-veg-badge="<?php echo $__h($__e['_key']); ?>"<?php echo $__eVeg ? '' : ' style="display:none"'; ?>>🥬 Vegetariana</span> <span class="wkb-tag home" data-home-badge="<?php echo $__h($__e['_key']); ?>"<?php echo $__eHome ? '' : ' style="display:none"'; ?>>🏠 Home</span><br><?php echo $__pzAction($__e, $__defaultCat); ?></div></div>
        <?php endforeach; ?>
    </div>
<?php endforeach; if ($__curM) echo '</div></div>'; ?>
</div>

<div class="wkb-view" id="wkb-list">
<table>
    <thead><tr><th>Sem</th><th>Fechas</th><th>Foto</th><th>Pizza</th><th>Ingredientes</th><th>Precio</th><th>Estado</th><th></th></tr></thead>
    <tbody>
    <?php foreach ($__weeks as $thu => $__w):
        $range = $__fmt($__w['thu']) . ' – ' . $__fmt($__w['sun']);
        if (!$__w['entries']): $pend = $__w['status'] === 'falta'; ?>
        <tr class="<?php echo $pend ? 'falta' : ''; ?>" data-missing="<?php echo $pend ? 1 : 0; ?>" data-veg="0"><td><?php echo (int)$__w['n']; ?></td><td><?php echo $range; ?></td>
            <td colspan="6"><?php echo $pend ? '❌ FALTA pizza' : '⏳ Por venir'; ?><?php if (!empty($__wkNotes[$thu])) echo ' — <i style="font-weight:400">' . $__h($__wkNotes[$thu]) . '</i>'; ?></td></tr>
        <?php else: foreach ($__w['entries'] as $__e):
            $pend = !$__e['_db'] || !$__e['_meta_ok'] || (!empty($__e['_img_remote']) || !empty($__e['_db_noimg']));
            $__eVeg  = !empty($__e['_veg']['is_vegetarian']);
            $__eHome = !empty($__pzData[$__e['_key']]['in_home']); ?>
        <tr data-missing="<?php echo $pend ? 1 : 0; ?>" data-veg="<?php echo $__eVeg ? 1 : 0; ?>" data-pz-row="<?php echo $__h($__e['_key']); ?>"><td><?php echo (int)$__w['n']; ?></td><td><?php echo $range; ?></td>
            <td class="wkb-open" data-pz="<?php echo $__h($__e['_key']); ?>" style="cursor:pointer"><?php echo $__thumb($__e); ?></td>
            <td class="wkb-open" data-pz="<?php echo $__h($__e['_key']); ?>" style="cursor:pointer"><b style="text-decoration:underline dotted"><?php echo $__h($__e['nombre']); ?></b><?php if (!empty($__e['notas'])): ?><span class="wkb-note"><?php echo $__h($__e['notas']); ?></span><?php endif; ?></td>
            <td><?php echo $__h(implode(', ', $__e['ingredientes'] ?? [])); ?><?php if ($__e['_idx'] >= 0): ?><br><span data-filt-cell="<?php echo $__h($__e['_key']); ?>"><?php if (!empty($__e['ingredientes_filtro'])): ?><small style="color:#555">🏷️ Filtro: <?php echo $__h(implode(', ', $__e['ingredientes_filtro'])); ?></small><?php else: ?><small style="color:#a60">sin ingredientes_filtro</small><?php endif; ?></span><?php endif; ?></td>
            <td><?php $pr = $__e['precio'] ?? ($__e['_db']['price'] ?? null); echo $pr ? '$' . number_format((float)$pr, 0, ',', '.') : '—'; ?></td>
            <td><?php echo $__tags($__e); ?> <span class="wkb-tag veg" data-veg-badge="<?php echo $__h($__e['_key']); ?>"<?php echo $__eVeg ? '' : ' style="display:none"'; ?>>🥬 Vegetariana</span> <span class="wkb-tag home" data-home-badge="<?php echo $__h($__e['_key']); ?>"<?php echo $__eHome ? '' : ' style="display:none"'; ?>>🏠 Home</span></td>
            <td><button type="button" class="wkb-btn wkb-open-ig" data-pz="<?php echo $__h($__e['_key']); ?>" style="font-size:.7rem;padding:2px 8px;background:#CC1414;color:#F8F6F2;border-color:#CC1414" title="Abrir generador de Instagram">📸 IG</button> <?php echo $__pzAction($__e, $__defaultCat); ?>
                <?php if ($__e['_db']): ?><a class="wkb-btn" style="text-decoration:none;font-size:.7rem" href="editor.php?tab=carta#item-<?php echo (int)$__e['_db']['id']; ?>">✏️ Editar</a><?php endif; ?></td></tr>
        <?php endforeach; endif; endforeach; ?>
    </tbody>
</table>
</div>
<p id="wkb-filter-empty" style="display:none;padding:16px;text-align:center;color:#666;background:#fff;border-radius:10px;border:1px dashed #ccc;margin-top:10px">No hay pizzas que coincidan con los filtros activos en <?php echo $__wkYear; ?>.</p>

<details style="margin-top:20px" <?php echo !$__wkList ? 'open' : ''; ?>>
    <summary><b>⬆️ Importar JSON de <?php echo $__wkYear; ?></b></summary>
    <form method="post" enctype="multipart/form-data" style="margin-top:8px;display:grid;gap:8px;max-width:560px">
        <input type="hidden" name="csrf_token" value="<?php echo $__h($_SESSION['csrf_token']); ?>">
        <input type="hidden" name="active_tab" value="semanales">
        <input type="hidden" name="action" value="weekly_board_upload_json">
        <input type="hidden" name="year" value="<?php echo $__wkYear; ?>">
        <label>JSON del año <input type="file" name="json_file" accept=".json,application/json" required></label>
        <label>ZIP de fotos (opcional; los nombres deben coincidir con <code>/Uploads/…</code> del JSON) <input type="file" name="zip_file" accept=".zip"></label>
        <label><input type="radio" name="mode" value="merge" checked> Combinar (agrega/actualiza por semana + nombre, conserva el resto)</label>
        <label><input type="radio" name="mode" value="replace"> Reemplazar todo el año</label>
        <label style="font-size:.8rem"><input type="checkbox" name="force" value="1"> Forzar importación (si hay semanas con más de 4 pizzas)</label>
        <div><button class="wkb-btn">Importar</button>
        <a class="wkb-btn" style="text-decoration:none" href="editor.php?weekly_template=<?php echo $__wkYear; ?>">📄 Descargar plantilla <?php echo $__wkYear; ?></a></div>
        <small>Se validan fechas (jueves del año <?php echo $__wkYear; ?>). Las filas con <code>nombre</code> vacío se ignoran. Después usá «Cargar / sincronizar todas» para pasarlas a la BD.</small>
    </form>
</details>
</div>
<?php
$__bks = array_reverse(glob(__DIR__ . '/data/backups/pizzas_semana_' . $__wkYear . '_*.json') ?: []);
$__metaSnap = json_decode((string)getSetting($pdo, 'weekly_pizza_meta_backup', ''), true);
$__postForm = function (string $action, string $label, string $confirm, string $extra = '') use ($__h, $__wkYear) { ?>
    <form method="post" style="display:inline" onsubmit="return confirm('<?php echo $__h($confirm); ?>')">
        <input type="hidden" name="csrf_token" value="<?php echo $__h($_SESSION['csrf_token']); ?>">
        <input type="hidden" name="active_tab" value="semanales">
        <input type="hidden" name="year" value="<?php echo $__wkYear; ?>">
        <input type="hidden" name="action" value="<?php echo $__h($action); ?>">
        <?php echo $extra; ?>
        <button class="wkb-btn"><?php echo $label; ?></button>
    </form>
<?php }; ?>
<details style="margin-top:12px">
    <summary><b>🛟 Recuperación (<?php echo $__wkYear; ?>)</b></summary>
    <div style="display:grid;gap:10px;margin-top:8px;max-width:640px;font-size:.85rem">
        <div>
            <b>1. JSON del año:</b> vaciar todas las pizzas cargadas (se guarda un respaldo antes).<br>
            <?php $__postForm('weekly_board_clear_year', '🗑️ Vaciar JSON de ' . $__wkYear, '¿Vaciar todas las pizzas del JSON ' . $__wkYear . '? Se guarda un respaldo.'); ?>
        </div>
        <div>
            <b>2. Restaurar una versión anterior del JSON</b> (cada importación guarda una):<br>
            <?php if ($__bks): ?>
            <form method="post" style="display:inline-flex;gap:6px" onsubmit="return confirm('¿Restaurar esta versión? El estado actual también se respalda.')">
                <input type="hidden" name="csrf_token" value="<?php echo $__h($_SESSION['csrf_token']); ?>">
                <input type="hidden" name="active_tab" value="semanales"><input type="hidden" name="year" value="<?php echo $__wkYear; ?>">
                <input type="hidden" name="action" value="weekly_board_restore">
                <select name="backup"><?php foreach ($__bks as $__b): ?><option value="<?php echo $__h(basename($__b)); ?>"><?php echo $__h(basename($__b)); ?></option><?php endforeach; ?></select>
                <button class="wkb-btn">↩️ Restaurar</button>
            </form>
            <?php else: ?><i>No hay respaldos para este año todavía.</i><?php endif; ?>
        </div>
        <div>
            <b>3. Base de datos:</b> si ya pulsaste «Cargar / sincronizar», las pizzas quedaron con semana asignada. Esto quita solo la semana asignada de las pizzas que caen en <?php echo $__wkYear; ?> (no borra productos).<br>
            <?php $__postForm('weekly_board_clear_meta_year', '🧹 Quitar semanas asignadas de ' . $__wkYear, '¿Quitar la semana asignada a las pizzas de ' . $__wkYear . '? No se borran productos.'); ?>
        </div>
        <div>
            <b>4. Restaurar asignaciones</b> al estado previo a la última carga/limpieza<?php echo !empty($__metaSnap['ts']) ? ' (' . $__h($__metaSnap['ts']) . ': ' . $__h($__metaSnap['why'] ?? '') . ')' : ' — aún no hay respaldo'; ?>.<br>
            <?php if (!empty($__metaSnap['meta'])) $__postForm('weekly_board_meta_restore', '↩️ Restaurar asignaciones', '¿Restaurar las asignaciones de semana previas?'); ?>
        </div>
    </div>
</details>
<div id="wkb-modal" style="display:none;position:fixed;inset:0;background:rgba(0,0,0,.6);z-index:3000;align-items:center;justify-content:center;padding:12px">
  <div style="position:relative;background:#fff;border-radius:14px;max-width:460px;width:100%;max-height:92vh;overflow:auto;padding:18px">
    <a id="wkb-m-edit" class="wkb-btn" title="Editar pizza" aria-label="Editar pizza" style="position:absolute;top:10px;right:52px;text-decoration:none;display:none">✏️</a>
    <button type="button" id="wkb-m-close" class="wkb-btn" aria-label="Cerrar" style="position:absolute;top:10px;right:10px">✕</button>
    <img id="wkb-m-img" alt="" style="width:100%;max-height:260px;object-fit:cover;border-radius:10px;display:none;margin-top:30px">
    <h3 id="wkb-m-name" style="margin:12px 0 2px"></h3>
    <div id="wkb-m-week" style="font-size:.8rem;color:#666"></div>
    <div id="wkb-m-price" style="font-weight:700;margin-top:4px"></div>
    <div style="margin-top:10px;display:grid;gap:6px">
      <button type="button" id="wkb-m-home-toggle" class="wkb-home-btn">🏠 Mostrar en el carrusel del Home</button>
      <div id="wkb-m-home-status" class="wkb-filt-status" style="min-height:0"></div>
      <button type="button" id="wkb-m-ig-open" class="wkb-btn" style="background:#CC1414;color:#F8F6F2;border-color:#CC1414;font-weight:700;width:100%">📸 Publicaciones para Instagram</button>
    </div>
    <h4 style="margin:12px 0 4px">Dieta (sin carnes)</h4>
    <div id="wkb-m-veg-summary" style="font-size:.85rem;margin:2px 0 4px"></div>
    <div id="wkb-m-veg-controls" class="wkb-veg-toggle" style="display:none">
      <button type="button" class="wkb-veg-btn" data-veg-val="auto">Auto</button>
      <button type="button" class="wkb-veg-btn" data-veg-val="1">🥬 Vegetariana</button>
      <button type="button" class="wkb-veg-btn" data-veg-val="0">🥩 Con carne</button>
      <span id="wkb-m-veg-status" class="wkb-filt-status"></span>
    </div>
    <p id="wkb-m-veg-readonly" style="display:none;font-size:.78rem;color:#888;margin:4px 0 0">Clasificación automática (esta pizza solo está en la BD).</p>
    <h4 style="margin:12px 0 4px">Ingredientes</h4><ul id="wkb-m-ing" style="margin:0;padding-left:18px"></ul>
    <h4 style="margin:12px 0 4px">Ingredientes para filtro (archivo público)</h4><ul id="wkb-m-filt" style="margin:0;padding-left:18px"></ul>
    <form id="wkb-m-filt-form" method="post" style="margin-top:8px;display:none">
      <input type="hidden" name="csrf_token" value="<?php echo $__h($_SESSION['csrf_token']); ?>">
      <input type="hidden" name="active_tab" value="semanales">
      <input type="hidden" name="action" value="weekly_board_save_filter">
      <input type="hidden" name="year" value="<?php echo $__wkYear; ?>">
      <input type="hidden" name="idx" id="wkb-m-filt-idx" value="-1">
      <input type="hidden" name="db_id" id="wkb-m-filt-dbid" value="0">
      <label style="display:block;font-size:.8rem;color:#444;margin-bottom:4px">Editar filtros (separados por coma):</label>
      <input type="text" name="ingredientes_filtro" id="wkb-m-filt-input" placeholder="Ej: Salsa de tomate, Queso azul, Rúcula" style="width:100%;box-sizing:border-box;padding:6px 8px;border:1px solid #aaa;border-radius:8px;font-size:.85rem">
      <div id="wkb-m-filt-sugg" class="wkb-filt-chips"></div>
      <div style="margin-top:8px;display:flex;align-items:center;flex-wrap:wrap;gap:6px">
        <button type="submit" id="wkb-m-filt-save" class="wkb-btn">💾 Guardar filtros</button>
        <button type="button" id="wkb-m-filt-ai" class="wkb-btn">🤖 Reconocer con DeepSeek</button>
        <span id="wkb-m-filt-status" class="wkb-filt-status"></span>
      </div>
    </form>
    <p id="wkb-m-filt-readonly" style="display:none;font-size:.78rem;color:#888;margin:6px 0 0">Esta pizza solo está en la BD (no figura en el JSON de <?php echo $__wkYear; ?>).</p>
    <h4 style="margin:12px 0 4px">Descripción</h4><p id="wkb-m-desc" style="margin:0"></p>
    <p id="wkb-m-notes" style="font-size:.8rem;color:#777;margin-top:10px"></p>
  </div>
</div>
<script>
(function(){
    var PZ=<?php echo json_encode($__pzData, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP); ?>;
    var ALL_FILT=<?php echo json_encode($__allFilterTags, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP); ?>;
    var WKB_YEAR=<?php echo (int)$__wkYear; ?>;
    var WKB_CSRF=<?php echo json_encode((string)$_SESSION['csrf_token'], JSON_HEX_TAG | JSON_HEX_AMP); ?>;
    var curKey=null;
    function parseFilt(str){
        var out=[], seen={};
        String(str||'').split(/[,;\r\n]+/).forEach(function(s){
            var v=s.replace(/\s+/g,' ').trim();
            if(!v) return;
            var k=v.toLowerCase();
            if(seen[k]) return;
            seen[k]=true;
            out.push(v);
        });
        return out;
    }
    function renderFiltList(list){
        var fl=$('wkb-m-filt'); fl.innerHTML='';
        (list||[]).forEach(function(x){var li=document.createElement('li');li.textContent=x;fl.appendChild(li)});
        if(!(list||[]).length){fl.innerHTML='<li style="list-style:none;color:#888">sin filtro: el archivo usa los ingredientes completos</li>'}
    }
    function renderFiltSugg(){
        var box=$('wkb-m-filt-sugg'); if(!box) return;
        box.innerHTML='';
        var cur=parseFilt($('wkb-m-filt-input').value);
        var curSet={}; cur.forEach(function(x){curSet[x.toLowerCase()]=true});
        ALL_FILT.forEach(function(tag){
            var b=document.createElement('button');
            b.type='button';
            b.className='wkb-filt-chip'+(curSet[tag.toLowerCase()]?' on':'');
            b.textContent=tag;
            b.addEventListener('click',function(){
                var list=parseFilt($('wkb-m-filt-input').value);
                var tl=tag.toLowerCase();
                var idx=-1;
                for(var i=0;i<list.length;i++){if(list[i].toLowerCase()===tl){idx=i;break;}}
                if(idx>=0) list.splice(idx,1); else list.push(tag);
                $('wkb-m-filt-input').value=list.join(', ');
                renderFiltSugg();
            });
            box.appendChild(b);
        });
    }
    function updateTableFiltCell(key, list){
        var cell=document.querySelector('[data-filt-cell="'+key+'"]');
        if(!cell) return;
        if(list&&list.length){
            cell.innerHTML='';
            var sm=document.createElement('small');
            sm.style.color='#555';
            sm.textContent='🏷️ Filtro: '+list.join(', ');
            cell.appendChild(sm);
        }else{
            cell.innerHTML='<small style="color:#a60">sin ingredientes_filtro</small>';
        }
    }
    function renderModalVeg(p){
        var sum=$('wkb-m-veg-summary');
        var ctrls=$('wkb-m-veg-controls');
        var ro=$('wkb-m-veg-readonly');
        if(!sum||!ctrls||!ro) return;
        var isVeg=!!p.veg;
        var src=p.veg_source||'auto';
        var meat=Array.isArray(p.veg_meat)?p.veg_meat:[];
        var detail='';
        if(src==='manual'){
            detail='Manual';
        }else if(p.veg_auto===false&&meat.length){
            detail='Auto · detectó: '+meat.join(', ');
        }else if(p.veg_auto===false){
            detail='Auto · detectó carne';
        }else{
            detail='Auto · sin carnes detectadas';
        }
        sum.innerHTML='';
        var badge=document.createElement('span');
        badge.className='wkb-tag '+(isVeg?'veg':'red');
        badge.textContent=isVeg?'🥬 Vegetariana (sin carnes)':'🥩 Con carne';
        sum.appendChild(badge);
        var info=document.createElement('span');
        info.style.cssText='color:#666;font-size:.78rem;margin-left:8px';
        info.textContent=detail;
        sum.appendChild(info);

        if(typeof p.idx==='number'&&p.idx>=0){
            ctrls.style.display='flex';
            ro.style.display='none';
            var activeVal=(p.veg_manual===true)?'1':((p.veg_manual===false)?'0':'auto');
            ctrls.querySelectorAll('.wkb-veg-btn').forEach(function(b){
                b.classList.toggle('on',b.dataset.vegVal===activeVal);
            });
        }else{
            ctrls.style.display='none';
            ro.style.display='block';
        }
    }
    function syncVegDom(key, p){
        var v=p&&p.veg?'1':'0';
        document.querySelectorAll('[data-pz-key="'+key+'"]').forEach(function(el){
            el.dataset.veg=v;
        });
        document.querySelectorAll('[data-pz-row="'+key+'"]').forEach(function(el){
            el.dataset.veg=v;
        });
        document.querySelectorAll('[data-veg-badge="'+key+'"]').forEach(function(el){
            el.style.display=(p&&p.veg)?'':'none';
        });
    }
    function renderModalHome(p){
        var btn=$('wkb-m-home-toggle');
        if(!btn) return;
        var active=!!(p&&p.in_home);
        btn.classList.toggle('on',active);
        btn.textContent=active?'✓ En el carrusel del Home (quitar)':'🏠 Mostrar en el carrusel del Home';
        btn.disabled=!(p&&p.entry_key);
    }
    function syncHomeByEntryKey(entryKey, inHome){
        Object.keys(PZ).forEach(function(k){
            if(PZ[k]&&PZ[k].entry_key===entryKey){
                PZ[k].in_home=!!inHome;
                document.querySelectorAll('[data-home-badge]').forEach(function(el){
                    if(el.getAttribute('data-home-badge')===k){
                        el.style.display=inHome?'':'none';
                    }
                });
            }
        });
    }
    function refreshStatVeg(){
        var el=$('wkb-stat-veg');
        if(!el) return;
        var keys=Object.keys(PZ);
        var vegCount=0;
        keys.forEach(function(k){if(PZ[k]&&PZ[k].veg) vegCount++;});
        el.textContent='🥬 Vegetarianas: '+vegCount+' / '+keys.length;
    }
    function applyWkbFilters(){
        var onlyMissingEl=$('wkb-only-missing');
        var onlyVegEl=$('wkb-only-veg');
        var countEl=$('wkb-filter-count');
        var emptyEl=$('wkb-filter-empty');
        var onlyMissing=!!(onlyMissingEl&&onlyMissingEl.checked);
        var onlyVeg=!!(onlyVegEl&&onlyVegEl.checked);

        var visiblePizzas=0;
        var visibleCells=0;

        document.querySelectorAll('#wkb-cal .wkb-month-block').forEach(function(mb){
            var monthVisible=0;
            mb.querySelectorAll('.wkb-cell').forEach(function(cell){
                var pzs=cell.querySelectorAll('.wkb-pz');
                if(!pzs.length){
                    var showEmptyCell=!onlyVeg&&(!onlyMissing||cell.dataset.missing==='1');
                    cell.style.display=showEmptyCell?'':'none';
                    if(showEmptyCell){
                        monthVisible++;
                        visibleCells++;
                    }
                    return;
                }
                var cellPzVisible=0;
                pzs.forEach(function(pzEl){
                    var showPz=(!onlyVeg||pzEl.dataset.veg==='1')
                        &&(!onlyMissing||pzEl.dataset.pzMissing==='1');
                    pzEl.style.display=showPz?'':'none';
                    if(showPz){
                        cellPzVisible++;
                        visiblePizzas++;
                    }
                });
                cell.style.display=cellPzVisible>0?'':'none';
                if(cellPzVisible>0){
                    monthVisible++;
                    visibleCells++;
                }
            });
            mb.style.display=monthVisible>0?'':'none';
        });

        var visibleRows=0;
        document.querySelectorAll('#wkb-list tbody tr').forEach(function(tr){
            var showTr=(!onlyVeg||tr.dataset.veg==='1')
                &&(!onlyMissing||tr.dataset.missing==='1');
            tr.style.display=showTr?'':'none';
            if(showTr) visibleRows++;
        });

        var calEl=$('wkb-cal');
        var isCal=!!(calEl&&calEl.classList.contains('on'));
        var hasVisible=isCal?(visibleCells>0):(visibleRows>0);
        if(emptyEl){
            emptyEl.style.display=((onlyVeg||onlyMissing)&&!hasVisible)?'':'none';
        }
        if(countEl){
            if(onlyVeg||onlyMissing){
                countEl.textContent=onlyVeg
                    ?('Mostrando '+visiblePizzas+' '+(visiblePizzas===1?'pizza':'pizzas'))
                    :('Mostrando '+(isCal?visibleCells:visibleRows)+' '+((isCal?visibleCells:visibleRows)===1?'resultado':'resultados'));
            }else{
                countEl.textContent='';
            }
        }
    }
    var modal=document.getElementById('wkb-modal');
    function $(id){return document.getElementById(id)}
    function open(k){
        var p=PZ[k]; if(!p) return;
        curKey=k;
        $('wkb-m-name').textContent=p.name;
        $('wkb-m-week').textContent=p.week;
        $('wkb-m-price').textContent=p.price?'$'+Number(p.price).toLocaleString('es-AR'):'';
        var im=$('wkb-m-img'); if(p.img){im.src=p.img;im.style.display='block'}else{im.style.display='none'}
        var vs=$('wkb-m-veg-status'); if(vs){vs.textContent='';vs.className='wkb-filt-status';}
        renderModalVeg(p);
        var hs=$('wkb-m-home-status'); if(hs){hs.textContent='';hs.className='wkb-filt-status';}
        renderModalHome(p);
        var ul=$('wkb-m-ing'); ul.innerHTML=''; (p.ing||[]).forEach(function(x){var li=document.createElement('li');li.textContent=x;ul.appendChild(li)});
        renderFiltList(p.filt||[]);
        var ff=$('wkb-m-filt-form'), fr=$('wkb-m-filt-readonly'), fs=$('wkb-m-filt-status');
        if(fs){fs.textContent='';fs.className='wkb-filt-status';}
        $('wkb-m-filt-dbid').value=String(p.dbid?p.dbid:0);
        if((typeof p.idx==='number'&&p.idx>=0)||(p.dbid&&Number(p.dbid)>0)){
            ff.style.display='block';
            fr.style.display='none';
            $('wkb-m-filt-idx').value=String(typeof p.idx==='number'?p.idx:-1);
            $('wkb-m-filt-input').value=(p.filt||[]).join(', ');
            renderFiltSugg();
        }else{
            ff.style.display='none';
            fr.style.display='block';
        }

        if(!(p.ing||[]).length){ul.innerHTML='<li style="list-style:none;color:#888">—</li>'}
        $('wkb-m-desc').textContent=p.desc||'—';
        $('wkb-m-notes').textContent=p.notes||'';
        var ed=$('wkb-m-edit'); if(p.dbid){ed.href='editor.php?tab=carta&edit='+p.dbid;ed.style.display=''}else{ed.style.display='none'}
        modal.style.display='flex';
    }
    function close(){modal.style.display='none'}
    document.addEventListener('click',function(e){
        var igQuick=e.target.closest('.wkb-open-ig');
        if(igQuick&&window.RRBBMarketing&&PZ[igQuick.dataset.pz]){window.RRBBMarketing.open(PZ[igQuick.dataset.pz]);return;}
        if(e.target.closest('.wkb form, .wkb a, .wkb button, .wkb-btn')&&!e.target.closest('#wkb-modal')) return;
        var el=e.target.closest('.wkb-open'); if(el){open(el.dataset.pz)}
    });
    document.addEventListener('keydown',function(e){
        if(e.key==='Escape') close();
        if((e.key==='Enter'||e.key===' ')&&e.target.classList&&e.target.classList.contains('wkb-open')){e.preventDefault();open(e.target.dataset.pz)}
    });
    $('wkb-m-close').addEventListener('click',close);
    var igBtn=$('wkb-m-ig-open');
    if(igBtn){
        igBtn.addEventListener('click',function(){
            if(curKey&&PZ[curKey]&&window.RRBBMarketing&&typeof window.RRBBMarketing.open==='function'){
                close();
                window.RRBBMarketing.open(PZ[curKey]);
            }
        });
    }
    var homeBtn=$('wkb-m-home-toggle');
    if(homeBtn){
        homeBtn.addEventListener('click',function(){
            if(!curKey||!PZ[curKey]||!PZ[curKey].entry_key) return;
            var p=PZ[curKey];
            var reqEntryKey=p.entry_key;
            var nextVal=!p.in_home;
            var hs=$('wkb-m-home-status');
            homeBtn.disabled=true;
            if(hs){hs.textContent='Guardando…';hs.className='wkb-filt-status';}
            var fd=new FormData();
            fd.append('csrf_token',WKB_CSRF);
            fd.append('active_tab','semanales');
            fd.append('action','weekly_board_toggle_home_carousel');
            fd.append('pizza_key',reqEntryKey);
            fd.append('in_home',nextVal?'1':'0');
            fd.append('ajax','1');
            fetch('editor.php',{method:'POST',body:fd,credentials:'same-origin'})
                .then(function(r){return r.json().then(function(d){return {ok:r.ok,data:d}})})
                .then(function(res){
                    if(!res.ok||!res.data||!res.data.ok){
                        throw new Error((res.data&&res.data.error)||'Error al guardar.');
                    }
                    syncHomeByEntryKey(res.data.pizza_key||reqEntryKey,!!res.data.in_home);
                    if(curKey&&PZ[curKey]) renderModalHome(PZ[curKey]);
                    if(hs){
                        var c=typeof res.data.count==='number'?(' ('+res.data.count+' en el Home)'):'';
                        hs.textContent=(res.data.in_home?'Agregada al Home ✓':'Quitada del Home ✓')+c;
                        hs.className='wkb-filt-status ok';
                    }
                })
                .catch(function(err){
                    if(hs){hs.textContent=err&&err.message?err.message:'Error al guardar.';hs.className='wkb-filt-status err';}
                })
                .finally(function(){
                    if(curKey&&PZ[curKey]) renderModalHome(PZ[curKey]);
                    else homeBtn.disabled=false;
                });
        });
    }
    var vegCtrls=$('wkb-m-veg-controls');
    if(vegCtrls){
        vegCtrls.querySelectorAll('.wkb-veg-btn').forEach(function(btn){
            btn.addEventListener('click',function(){
                if(!curKey||!PZ[curKey]||PZ[curKey].idx<0) return;
                var val=btn.dataset.vegVal||'auto';
                var vs=$('wkb-m-veg-status');
                var allBtns=vegCtrls.querySelectorAll('.wkb-veg-btn');
                allBtns.forEach(function(b){b.disabled=true;});
                if(vs){vs.textContent='Guardando…';vs.className='wkb-filt-status';}
                var fd=new FormData();
                fd.append('csrf_token',WKB_CSRF);
                fd.append('active_tab','semanales');
                fd.append('action','weekly_board_save_vegetarian');
                fd.append('year',String(WKB_YEAR));
                fd.append('idx',String(PZ[curKey].idx));
                fd.append('vegetariana',val);
                fd.append('ajax','1');
                fetch('editor.php',{method:'POST',body:fd,credentials:'same-origin'})
                    .then(function(r){return r.json().then(function(d){return {ok:r.ok,data:d}})})
                    .then(function(res){
                        if(!res.ok||!res.data||!res.data.ok){
                            throw new Error((res.data&&res.data.error)||'Error al guardar.');
                        }
                        var p=PZ[curKey];
                        p.veg=!!res.data.veg;
                        p.veg_source=res.data.veg_source||'auto';
                        p.veg_manual=(typeof res.data.veg_manual==='boolean')?res.data.veg_manual:null;
                        p.veg_auto=!!res.data.veg_auto;
                        p.veg_meat=Array.isArray(res.data.veg_meat)?res.data.veg_meat:[];
                        renderModalVeg(p);
                        syncVegDom(curKey,p);
                        refreshStatVeg();
                        applyWkbFilters();
                        if(vs){vs.textContent='Guardado ✓';vs.className='wkb-filt-status ok';}
                    })
                    .catch(function(err){
                        if(vs){vs.textContent=err&&err.message?err.message:'Error al guardar.';vs.className='wkb-filt-status err';}
                    })
                    .finally(function(){allBtns.forEach(function(b){b.disabled=false;});});
            });
        });
    }
    $('wkb-m-filt-input').addEventListener('input',renderFiltSugg);
    var filtAiBtn=$('wkb-m-filt-ai');
    if(filtAiBtn){
        filtAiBtn.addEventListener('click',function(){
            if(!curKey||!PZ[curKey]) return;
            var p=PZ[curKey];
            var st=$('wkb-m-filt-status');
            var descText=(p.desc||'').trim();
            if(!descText&&Array.isArray(p.ing)&&p.ing.length){
                descText=p.ing.join(', ');
            }
            if(!descText&&!(p.name||'').trim()){
                st.textContent='Falta descripción o nombre para analizar.';
                st.className='wkb-filt-status err';
                return;
            }
            filtAiBtn.disabled=true;
            st.textContent='Analizando con DeepSeek…';
            st.className='wkb-filt-status';
            var fd=new FormData();
            fd.append('csrf_token',WKB_CSRF);
            fd.append('active_tab','semanales');
            fd.append('action','extract_filter_ingredients_ai');
            fd.append('name',p.name||'');
            fd.append('description',descText);
            fd.append('force','1');
            fetch('editor.php',{method:'POST',body:fd,credentials:'same-origin'})
                .then(function(r){return r.json().then(function(d){return {ok:r.ok,data:d}})})
                .then(function(res){
                    if(!res.ok||!res.data||!res.data.ok){
                        throw new Error((res.data&&res.data.error)||'Error al reconocer ingredientes.');
                    }
                    var ings=Array.isArray(res.data.ingredients)?res.data.ingredients:[];
                    $('wkb-m-filt-input').value=ings.join(', ');
                    ings.forEach(function(tag){
                        var exists=ALL_FILT.some(function(x){return x.toLowerCase()===tag.toLowerCase()});
                        if(!exists) ALL_FILT.push(tag);
                    });
                    renderFiltSugg();
                    if(res.data.warning){
                        st.textContent=res.data.warning;
                        st.className='wkb-filt-status';
                    }else{
                        st.textContent='Reconocidos ('+ings.length+'). Guardá para confirmar.';
                        st.className='wkb-filt-status ok';
                    }
                })
                .catch(function(err){
                    st.textContent=err&&err.message?err.message:'Error al reconocer ingredientes.';
                    st.className='wkb-filt-status err';
                })
                .finally(function(){filtAiBtn.disabled=false;});
        });
    }
    $('wkb-m-filt-form').addEventListener('submit',function(e){
        e.preventDefault();
        if(!curKey||!PZ[curKey]||(PZ[curKey].idx<0&&!(PZ[curKey].dbid&&Number(PZ[curKey].dbid)>0))) return;
        var form=this, btn=$('wkb-m-filt-save'), st=$('wkb-m-filt-status');
        var fd=new FormData(form);
        fd.append('ajax','1');
        btn.disabled=true;
        st.textContent='Guardando…';
        st.className='wkb-filt-status';
        fetch('editor.php',{method:'POST',body:fd,credentials:'same-origin'})
            .then(function(r){return r.json().then(function(d){return {ok:r.ok,data:d}})})
            .then(function(res){
                if(!res.ok||!res.data||!res.data.ok){
                    throw new Error((res.data&&res.data.error)||'Error al guardar.');
                }
                var list=Array.isArray(res.data.filtros)?res.data.filtros:[];
                PZ[curKey].filt=list;
                $('wkb-m-filt-input').value=list.join(', ');
                list.forEach(function(tag){
                    var exists=ALL_FILT.some(function(x){return x.toLowerCase()===tag.toLowerCase()});
                    if(!exists) ALL_FILT.push(tag);
                });
                renderFiltList(list);
                renderFiltSugg();
                updateTableFiltCell(curKey,list);
                if(typeof res.data.veg==='boolean'){
                    PZ[curKey].veg=res.data.veg;
                    PZ[curKey].veg_source=res.data.veg_source||'auto';
                    PZ[curKey].veg_manual=(typeof res.data.veg_manual==='boolean')?res.data.veg_manual:null;
                    PZ[curKey].veg_auto=!!res.data.veg_auto;
                    PZ[curKey].veg_meat=Array.isArray(res.data.veg_meat)?res.data.veg_meat:[];
                    renderModalVeg(PZ[curKey]);
                    syncVegDom(curKey,PZ[curKey]);
                    refreshStatVeg();
                    applyWkbFilters();
                }
                st.textContent='Guardado ✓';
                st.className='wkb-filt-status ok';
            })
            .catch(function(err){
                st.textContent=err&&err.message?err.message:'Error al guardar.';
                st.className='wkb-filt-status err';
            })
            .finally(function(){btn.disabled=false});
    });
    modal.addEventListener('click',function(e){if(e.target===modal)close()});

    var btns=document.querySelectorAll('.wkb-toolbar button[data-v]');
    btns.forEach(function(b){b.addEventListener('click',function(){
        btns.forEach(function(x){x.classList.toggle('on',x===b)});
        $('wkb-cal').classList.toggle('on',b.dataset.v==='cal');
        $('wkb-list').classList.toggle('on',b.dataset.v==='list');
        applyWkbFilters();
    })});
    var missCb=$('wkb-only-missing');
    if(missCb) missCb.addEventListener('change',applyWkbFilters);
    var vegCb=$('wkb-only-veg');
    if(vegCb) vegCb.addEventListener('change',applyWkbFilters);
})();
</script>
<?php include __DIR__ . '/_marketing_generator.php'; ?>
