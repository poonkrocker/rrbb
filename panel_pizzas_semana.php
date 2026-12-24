<?php
/**
 * panel_pizzas_semana.php — Calendario y listado de «Pizzas de la semana» (Jue→Dom).
 *
 * Lee pizzas_semana_2026.json, lo cruza con menu_items (por db_id o por nombre),
 * marca las semanas sin pizza y permite importar a la BD las que no existen.
 * Las importadas quedan OCULTAS (is_visible=0, is_weekly_special=0) para no alterar la carta.
 */

session_set_cookie_params([
    'lifetime' => 0, 'path' => '/', 'secure' => true, 'httponly' => true, 'samesite' => 'Lax',
]);
session_start();
require_once __DIR__ . '/db_connect.php';
require_once __DIR__ . '/_weekly_pizza_helpers.php';
date_default_timezone_set('America/Argentina/Cordoba');

if (!isset($_SESSION['admin_id'])) { header('Location: login.php'); exit; }
if (empty($_SESSION['csrf_token'])) $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
$csrf = $_SESSION['csrf_token'];

$h = fn($s) => htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8');
$jsonFile = __DIR__ . '/pizzas_semana_2026.json';
$data = is_readable($jsonFile) ? json_decode((string)file_get_contents($jsonFile), true) : null;
$flash = []; $errors = [];
if (!is_array($data)) { $data = ['anio' => 2026, 'pizzas_de_la_semana' => [], 'semanas_faltantes' => []]; $errors[] = 'No se pudo leer pizzas_semana_2026.json'; }
$year = (int)($data['anio'] ?? 2026);
$pizzas = $data['pizzas_de_la_semana'] ?? [];

$norm = function (string $s): string {
    $s = mb_strtolower(trim($s), 'UTF-8');
    $s = preg_replace('/\s*\(v\d+\)\s*$/u', '', $s);
    $s = preg_replace('/^pizza\s+/u', '', $s);
    return preg_replace('/[^\p{L}\p{N}]+/u', '', $s);
};

// ── Categorías (para importar) ──
$cats = [];
try { $cats = $pdo->query("SELECT id, name FROM categories ORDER BY name")->fetchAll(PDO::FETCH_ASSOC); } catch (Throwable $e) {}
$defaultCat = 0;
foreach ($cats as $c) if (stripos($c['name'], 'pizza') !== false) { $defaultCat = (int)$c['id']; break; }

// ── Importación ──
function importPizza(PDO $pdo, array $p, int $catId): int {
    $st = $pdo->prepare("
        INSERT INTO menu_items
            (name, price, secondary_price, category_id, image_url, description, is_visible, has_vegan_option, requires_pizza, is_weekly_special, weekly_special_text, visible_start_time, visible_end_time, visible_days, display_order, required_selections, is_secret_menu)
        VALUES (?, ?, NULL, ?, ?, ?, 0, 0, 0, 0, '¡Pizza de la semana!', NULL, NULL, NULL, 0, NULL, 0)
    ");
    $img = !empty($p['image_url']) ? (string)$p['image_url'] : null;
    $st->execute([(string)$p['nombre'], (float)($p['precio'] ?? 0), $catId, $img, (string)($p['descripcion'] ?? '')]);
    $id = (int)$pdo->lastInsertId();
    rrbbRecordWeeklyPizzaWeek($pdo, $id, (string)$p['semana_inicio'], true);
    return $id;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!hash_equals($csrf, (string)($_POST['csrf_token'] ?? ''))) {
        $errors[] = 'Token inválido, recargá la página.';
    } else {
        $act = $_POST['action'] ?? '';
        $catId = (int)($_POST['category_id'] ?? 0);
        $dbNames = [];
        foreach ($pdo->query("SELECT id, name FROM menu_items")->fetchAll(PDO::FETCH_ASSOC) as $r) $dbNames[$norm($r['name'])] = (int)$r['id'];
        if ($catId <= 0) {
            $errors[] = 'Elegí una categoría para importar.';
        } else {
            $n = 0;
            foreach ($pizzas as $p) {
                $start = (string)$p['semana_inicio'];
                if ($act === 'import_one' && $start !== ($_POST['week'] ?? '')) continue;
                if (!in_array($act, ['import_one', 'import_all'], true)) break;
                if (!empty($p['db_id']) || isset($dbNames[$norm((string)$p['nombre'])])) continue;
                try { $dbNames[$norm((string)$p['nombre'])] = importPizza($pdo, $p, $catId); $n++; }
                catch (Throwable $e) { $errors[] = $p['nombre'] . ': ' . $e->getMessage(); }
            }
            $flash[] = "Importadas $n pizza(s) (quedan ocultas en la carta).";
        }
    }
}

// ── Cruce con BD ──
$dbItems = []; $byName = [];
try {
    foreach ($pdo->query("SELECT id, name, image_url, price FROM menu_items")->fetchAll(PDO::FETCH_ASSOC) as $r) {
        $dbItems[(int)$r['id']] = $r; $byName[$norm($r['name'])] = $r;
    }
} catch (Throwable $e) { $errors[] = 'BD: ' . $e->getMessage(); }
$meta = rrbbGetWeeklyPizzaMeta($pdo);
$weekToDb = [];
foreach ($meta as $iid => $m) if (!empty($m['week_start'])) $weekToDb[$m['week_start']] = (int)$iid;

$byWeek = [];
foreach ($pizzas as $p) $byWeek[$p['semana_inicio']][] = $p;
$known = [];
foreach (($data['semanas_faltantes'] ?? []) as $f) $known[$f['semana_inicio']] = $f['motivo_conocido'] ?? null;

$today = new DateTimeImmutable('today');
$thu = new DateTimeImmutable("$year-01-01");
while ((int)$thu->format('N') !== 4) $thu = $thu->modify('+1 day');
$weeks = []; $i = 1;
for (; (int)$thu->format('Y') === $year; $thu = $thu->modify('+7 days'), $i++) {
    $s = $thu->format('Y-m-d'); $e = $thu->modify('+3 days');
    $items = [];
    foreach ($byWeek[$s] ?? [] as $p) {
        $row = $p['db_id'] && isset($dbItems[(int)$p['db_id']]) ? $dbItems[(int)$p['db_id']] : ($byName[$norm((string)$p['nombre'])] ?? null);
        $img = $row['image_url'] ?? ($p['image_url'] ?? null);
        $items[] = [
            'nombre' => $p['nombre'], 'desc' => $p['descripcion'] ?? '', 'ing' => $p['ingredientes'] ?? [],
            'precio' => $row['price'] ?? $p['precio'], 'img' => $img ? ltrim((string)$img, '/') : null,
            'inDb' => (bool)$row, 'dbId' => $row['id'] ?? null, 'notas' => $p['notas'] ?? null,
            'fuentes' => $p['fuentes'] ?? [],
        ];
    }
    $status = $items ? 'ok' : ($e < $today ? 'missing' : ($thu <= $today ? 'current' : 'future'));
    if ($items && $thu <= $today && $e >= $today) $status = 'ok';
    $weeks[] = [
        'n' => $i, 'start' => $s, 'end' => $e->format('Y-m-d'), 'month' => (int)$thu->format('n'),
        'label' => $thu->format('d/m') . ' → ' . $e->format('d/m'),
        'status' => $status, 'items' => $items, 'reason' => $known[$s] ?? null,
        'now' => ($thu <= $today && $e >= $today),
    ];
}
$total = count($weeks);
$cnt = ['ok' => 0, 'missing' => 0, 'notdb' => 0];
foreach ($weeks as $w) {
    if ($w['status'] === 'ok') $cnt['ok']++;
    if ($w['status'] === 'missing') $cnt['missing']++;
    foreach ($w['items'] as $it) if (!$it['inDb']) $cnt['notdb']++;
}
$months = ['', 'Enero', 'Febrero', 'Marzo', 'Abril', 'Mayo', 'Junio', 'Julio', 'Agosto', 'Septiembre', 'Octubre', 'Noviembre', 'Diciembre'];
?>
<!DOCTYPE html>
<html lang="es"><head>
<meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<meta name="robots" content="noindex,nofollow">
<title>Pizzas de la semana <?= $year ?> · Panel</title>
<link rel="icon" type="image/png" href="favicon.png">
<link href="https://fonts.googleapis.com/css2?family=DM+Sans:wght@400;500;600;700&display=swap" rel="stylesheet">
<style>
:root{--rojo:#CC1414;--crema:#F0E6D0;--marron:#2b1a0a;--ocre:#D4B483;--verde:#2e9e55;--amar:#FDB740}
*{box-sizing:border-box;margin:0;padding:0}
body{background:var(--crema);color:var(--marron);font-family:'DM Sans',Arial,sans-serif;padding-bottom:60px;line-height:1.4}
.topbar{background:var(--marron);color:#fff;padding:14px 24px;display:flex;justify-content:space-between;align-items:center;flex-wrap:wrap;gap:12px;border-bottom:3px solid var(--rojo)}
.topbar a{color:#fff;text-decoration:none;font-size:.85rem;padding:6px 12px;border:1px solid #fff4;border-radius:6px;margin-left:6px}
.topbar a:hover{background:var(--rojo)}
main{max-width:1200px;margin:0 auto;padding:20px 16px}
.kpis{display:flex;gap:12px;flex-wrap:wrap;margin-bottom:16px}
.kpi{background:#fff;border-radius:10px;padding:12px 18px;min-width:140px;border-left:4px solid var(--ocre)}
.kpi b{font-size:1.6rem;display:block}.kpi.bad{border-color:var(--rojo)}.kpi.bad b{color:var(--rojo)}.kpi.good{border-color:var(--verde)}
.bar{display:flex;gap:8px;flex-wrap:wrap;align-items:center;margin-bottom:16px}
.bar button,.bar select{font:inherit;padding:7px 14px;border-radius:999px;border:1.5px solid var(--marron);background:#fff;cursor:pointer}
.bar button.on{background:var(--marron);color:#fff}.bar .sp{flex:1}
.msg{padding:10px 14px;border-radius:8px;margin-bottom:10px;background:#e7f6ec;border-left:4px solid var(--verde)}.msg.err{background:#fde8e8;border-color:var(--rojo)}
.month{margin:18px 0 8px;font-weight:700;color:var(--rojo);text-transform:uppercase;letter-spacing:.05em;font-size:.85rem}
.grid{display:grid;grid-template-columns:repeat(auto-fill,minmax(210px,1fr));gap:12px}
.cell{background:#fff;border-radius:10px;overflow:hidden;border:2px solid transparent;cursor:pointer;display:flex;flex-direction:column;min-height:150px}
.cell .ph{height:100px;background:#eadfc6 center/cover;display:flex;align-items:center;justify-content:center;font-size:2rem;color:#b9a77f}
.cell .tx{padding:8px 10px;font-size:.85rem}.cell .wk{font-size:.72rem;color:#7a6a52;font-weight:600}
.cell .nm{font-weight:700}
.cell.missing{background:repeating-linear-gradient(45deg,#fde8e8,#fde8e8 8px,#fff 8px,#fff 16px);border-color:var(--rojo)}
.cell.missing .nm{color:var(--rojo)}
.cell.future{opacity:.6;border-style:dashed;border-color:var(--ocre)}
.cell.now{border-color:var(--amar);box-shadow:0 0 0 3px #fdb74066}
.tag{display:inline-block;font-size:.68rem;font-weight:700;padding:2px 7px;border-radius:99px;margin-top:3px}
.t-db{background:#e7f6ec;color:#1d6b3a}.t-nodb{background:#fff1d6;color:#8a5a00}.t-miss{background:var(--rojo);color:#fff}
table{width:100%;border-collapse:collapse;background:#fff;border-radius:10px;overflow:hidden;font-size:.88rem}
th,td{padding:8px 10px;border-bottom:1px solid #eee0c8;text-align:left;vertical-align:middle}
th{background:#fcf9f2;color:var(--rojo);font-size:.72rem;text-transform:uppercase}
tr.missing td{background:#fde8e8}tr.future td{opacity:.55}
td img{width:46px;height:46px;object-fit:cover;border-radius:6px}
.btn{font:inherit;font-size:.78rem;padding:4px 10px;border-radius:6px;border:0;background:var(--rojo);color:#fff;cursor:pointer}
dialog{border:0;border-radius:12px;padding:20px;max-width:480px;width:92%;margin:auto}dialog::backdrop{background:#0008}
dialog img{width:100%;border-radius:8px;margin-bottom:10px}
.hide{display:none}
</style>
<link rel="stylesheet" href="admin.css?v=1">
</head>
<body class="rrbb-admin-body rrbb-admin-stats">
<?php
$admin_nav_section = 'stats';
$admin_nav_sub     = 'calendario';
$admin_nav_actions = [
    ['href' => 'editor.php?tab=semanales', 'label' => '✏️ Editor Semanales'],
];
include __DIR__ . '/_admin_header.php';
?>
<main>
<div class="rrbb-page-head">
    <div>
        <h1>Pizzas de la semana <?= (int)$year ?></h1>
        <p class="rrbb-page-head__sub">Calendario semanal, faltantes e importación rápida al catálogo.</p>
    </div>
</div>
<?php foreach ($flash as $m): ?><div class="msg"><?= $h($m) ?></div><?php endforeach; ?>
<?php foreach ($errors as $m): ?><div class="msg err"><?= $h($m) ?></div><?php endforeach; ?>

<div class="kpis">
  <div class="kpi good"><b><?= $cnt['ok'] ?></b>semanas con pizza</div>
  <div class="kpi bad"><b><?= $cnt['missing'] ?></b>semanas sin pizza</div>
  <div class="kpi"><b><?= $cnt['notdb'] ?></b>pizzas no cargadas en BD</div>
  <div class="kpi"><b><?= $total ?></b>semanas en <?= $year ?></div>
</div>

<div class="bar">
  <button class="on" data-v="cal">📅 Calendario</button>
  <button data-v="list">📋 Listado</button>
  <button id="onlyMiss">⚠ Solo faltantes</button>
  <span class="sp"></span>
  <?php if ($cnt['notdb'] > 0): ?>
  <form method="post" class="bar" style="margin:0" onsubmit="return confirm('¿Importar todas las pizzas pendientes a la BD (ocultas)?')">
    <input type="hidden" name="csrf_token" value="<?= $h($csrf) ?>"><input type="hidden" name="action" value="import_all">
    <select name="category_id"><option value="0">Categoría…</option>
      <?php foreach ($cats as $c): ?><option value="<?= (int)$c['id'] ?>" <?= (int)$c['id'] === $defaultCat ? 'selected' : '' ?>><?= $h($c['name']) ?></option><?php endforeach; ?>
    </select>
    <button type="submit">⬆ Importar las <?= $cnt['notdb'] ?> faltantes en BD</button>
  </form>
  <?php endif; ?>
</div>

<section id="cal">
<?php $cur = 0; foreach ($weeks as $w): if ($w['month'] !== $cur): if ($cur) echo '</div>'; $cur = $w['month']; ?>
  <div class="month"><?= $months[$cur] ?></div><div class="grid">
<?php endif;
  $it = $w['items'][0] ?? null; $cls = $w['status'] . ($w['now'] ? ' now' : ''); ?>
  <div class="cell <?= $cls ?>" data-i="<?= $w['n'] ?>" data-st="<?= $w['status'] ?>">
    <div class="ph" <?= $it && $it['img'] ? 'style="background-image:url(\'' . $h($it['img']) . '\')"' : '' ?>><?= $it && $it['img'] ? '' : ($it ? '🍕' : ($w['status'] === 'missing' ? '❌' : '·')) ?></div>
    <div class="tx"><div class="wk">S<?= $w['n'] ?> · <?= $h($w['label']) ?><?= $w['now'] ? ' · AHORA' : '' ?></div>
    <?php if ($it): ?>
      <div class="nm"><?= $h($it['nombre']) ?><?= count($w['items']) > 1 ? ' +' . (count($w['items']) - 1) : '' ?></div>
      <span class="tag <?= $it['inDb'] ? 't-db' : 't-nodb' ?>"><?= $it['inDb'] ? '✓ en BD' : 'no está en BD' ?></span>
    <?php elseif ($w['status'] === 'missing'): ?>
      <div class="nm">Falta pizza</div><span class="tag t-miss"><?= $h($w['reason'] ?: 'sin dato') ?></span>
    <?php else: ?><div class="nm">Próxima</div><?php endif; ?></div>
  </div>
<?php endforeach; echo '</div>'; ?>
</section>

<section id="list" class="hide">
<div class="table-scroll" tabindex="0" role="region" aria-label="Listado de pizzas de la semana">
<table><thead><tr><th>#</th><th>Semana</th><th></th><th>Pizza</th><th>Ingredientes</th><th class="num">Precio</th><th>Estado</th></tr></thead><tbody>
<?php foreach ($weeks as $w): $rows = $w['items'] ?: [null]; foreach ($rows as $it): ?>
<tr class="<?= $w['items'] ? '' : $w['status'] ?>" data-st="<?= $w['status'] ?>">
  <td><?= $w['n'] ?></td><td><?= $h($w['label']) ?></td>
  <td><?= $it && $it['img'] ? '<img src="' . $h($it['img']) . '" alt="" loading="lazy">' : '' ?></td>
  <?php if ($it): ?>
    <td><strong><?= $h($it['nombre']) ?></strong><?= $it['notas'] ? '<br><small>' . $h($it['notas']) . '</small>' : '' ?></td>
    <td><small><?= $h(implode(', ', $it['ing'])) ?></small></td>
    <td><?= $it['precio'] ? '$' . number_format((float)$it['precio'], 0, ',', '.') : '—' ?></td>
    <td><?php if ($it['inDb']): ?><span class="tag t-db">✓ en BD #<?= (int)$it['dbId'] ?></span>
      <?php else: ?><form method="post" style="display:flex;gap:4px;align-items:center">
        <input type="hidden" name="csrf_token" value="<?= $h($csrf) ?>"><input type="hidden" name="action" value="import_one">
        <input type="hidden" name="week" value="<?= $h($w['start']) ?>"><input type="hidden" name="category_id" value="<?= $defaultCat ?>">
        <span class="tag t-nodb">no está</span><button class="btn">Importar</button></form><?php endif; ?></td>
  <?php else: ?>
    <td colspan="3"><?php if ($w['status'] === 'missing'): ?><span class="tag t-miss">FALTA</span> <?= $h($w['reason'] ?: '') ?><?php else: ?>Pendiente (<?= $w['status'] === 'current' ? 'esta semana' : 'futura' ?>)<?php endif; ?></td>
  <?php endif; ?>
</tr>
<?php endforeach; endforeach; ?>
</tbody></table>
</div>
</section>
</main>

<dialog id="dlg"><div id="dbody"></div><p style="margin-top:12px;text-align:right"><button class="btn" onclick="dlg.close()">Cerrar</button></p></dialog>
<script>
const W = <?= json_encode($weeks, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP) ?>;
const $ = s => document.querySelectorAll(s), dlg = document.getElementById('dlg');
const esc = s => String(s ?? '').replace(/[&<>"]/g, c => ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;'}[c]));
$('.bar [data-v]').forEach(b => b.onclick = () => {
  $('.bar [data-v]').forEach(x => x.classList.toggle('on', x === b));
  document.getElementById('cal').classList.toggle('hide', b.dataset.v !== 'cal');
  document.getElementById('list').classList.toggle('hide', b.dataset.v !== 'list');
});
document.getElementById('onlyMiss').onclick = function () {
  this.classList.toggle('on'); const on = this.classList.contains('on');
  $('[data-st]').forEach(e => e.classList.toggle('hide', on && e.dataset.st !== 'missing'));
  $('.month').forEach(m => m.classList.toggle('hide', on));
};
$('.cell').forEach(c => c.onclick = () => {
  const w = W[c.dataset.i - 1];
  let html = `<h3>Semana ${w.n} · ${esc(w.label)}</h3>`;
  if (!w.items.length) html += `<p>${w.status === 'missing' ? '⚠ Falta cargar la pizza de esta semana.' : 'Aún sin pizza.'} ${esc(w.reason)}</p>`;
  w.items.forEach(i => html += `<hr style="margin:10px 0;border:0;border-top:1px solid #eee">` + (i.img ? `<img src="${esc(i.img)}" alt="">` : '') +
    `<h4>${esc(i.nombre)} ${i.precio ? '· $' + Number(i.precio).toLocaleString('es-AR') : ''}</h4><p>${esc(i.desc)}</p>` +
    (i.notas ? `<p><em>${esc(i.notas)}</em></p>` : '') + `<p><small>Fuentes: ${esc(i.fuentes.join(', '))} · ${i.inDb ? 'en BD #' + i.dbId : 'NO está en BD'}</small></p>`);
  document.getElementById('dbody').innerHTML = html; dlg.showModal();
});
</script>
</body></html>
