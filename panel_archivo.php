<?php
/**
 * panel_archivo.php — Estadísticas del Archivo de «Pizzas de la Semana» (/archivo).
 *
 * Muestra vistas generales (galería, fichas de pizza, vistas rápidas en modal),
 * evolución diaria, orígenes/UTM, dispositivos, distribución por día de la semana,
 * interés por año de edición y ranking completo de pizzas más visitadas.
 */

session_set_cookie_params([
    'lifetime' => 0,
    'path'     => '/',
    'secure'   => true,
    'httponly' => true,
    'samesite' => 'Lax',
]);
session_start();
require_once __DIR__ . '/db_connect.php';
require_once __DIR__ . '/_archivo_data.php';
require_once __DIR__ . '/_archivo_stats_helpers.php';
date_default_timezone_set('America/Argentina/Cordoba');

if (!isset($_SESSION['admin_id'])) {
    header('Location: login.php');
    exit;
}

$h = static fn($s): string => htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8');

// Normalizar basePrefix para funcionar tanto en raíz (/) como en staging (/rdi/)
$scriptName = (string)($_SERVER['SCRIPT_NAME'] ?? '/panel_archivo.php');
$scriptDir  = rtrim(str_replace('\\', '/', dirname($scriptName)), '/');
$basePath   = ($scriptDir === '' || $scriptDir === '.') ? '' : $scriptDir;
$basePrefix = $basePath . '/';

// ── Parámetros de filtro ──
$rangePreset = isset($_GET['range']) ? (string)$_GET['range'] : '30';
$hideBots    = !isset($_GET['bots']) || $_GET['bots'] !== '1';
$customFrom  = isset($_GET['from']) ? trim((string)$_GET['from']) : '';
$customTo    = isset($_GET['to'])   ? trim((string)$_GET['to'])   : '';

if ($customFrom !== '' && $customTo !== '' && preg_match('/^\d{4}-\d{2}-\d{2}$/', $customFrom) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $customTo)) {
    $rangePreset = 'custom';
    $sinceDt = new DateTime($customFrom . ' 00:00:00');
    $untilDt = new DateTime($customTo . ' 23:59:59');
    if ($sinceDt > $untilDt) {
        [$sinceDt, $untilDt] = [$untilDt, $sinceDt];
    }
} else {
    switch ($rangePreset) {
        case 'today':
            $sinceDt = new DateTime('today 00:00:00');
            $untilDt = new DateTime('today 23:59:59');
            break;
        case 'yesterday':
            $sinceDt = new DateTime('yesterday 00:00:00');
            $untilDt = new DateTime('yesterday 23:59:59');
            break;
        case '7':
            $sinceDt = new DateTime('today -6 days 00:00:00');
            $untilDt = new DateTime('today 23:59:59');
            break;
        case '90':
            $sinceDt = new DateTime('today -89 days 00:00:00');
            $untilDt = new DateTime('today 23:59:59');
            break;
        case '365':
            $sinceDt = new DateTime('today -364 days 00:00:00');
            $untilDt = new DateTime('today 23:59:59');
            break;
        case 'all':
            $earliest = rrbbArchivoEarliestActivityDate($pdo);
            $sinceDt  = $earliest !== null ? new DateTime($earliest . ' 00:00:00') : new DateTime('today -29 days 00:00:00');
            $untilDt  = new DateTime('today 23:59:59');
            break;
        case '30':
        default:
            $rangePreset = '30';
            $sinceDt = new DateTime('today -29 days 00:00:00');
            $untilDt = new DateTime('today 23:59:59');
            break;
    }
}

$since = $sinceDt->format('Y-m-d H:i:s');
$until = $untilDt->format('Y-m-d H:i:s');

$periodSeconds = max(86400, $untilDt->getTimestamp() - $sinceDt->getTimestamp() + 1);
$prevSinceDt   = null;
$prevUntilDt   = null;

$catalog   = rrbbArchivoLoadCatalog($pdo);
$stats     = rrbbArchivoComputeStats($pdo, $catalog, $since, $until, $hideBots);
$prevStats = null;

if ($rangePreset !== 'all') {
    $prevUntilDt = (clone $sinceDt)->modify('-1 second');
    $prevSinceDt = (clone $prevUntilDt)->modify('-' . ($periodSeconds - 1) . ' seconds');
    $prevStats   = rrbbArchivoComputeStats($pdo, $catalog, $prevSinceDt->format('Y-m-d H:i:s'), $prevUntilDt->format('Y-m-d H:i:s'), $hideBots);
}

$kpi     = $stats['kpis'];
$prevKpi = $prevStats ? $prevStats['kpis'] : null;

function fmtDeltaArchivo(float $curr, ?float $prev): string {
    if ($prev === null) {
        return '';
    }
    if ($prev <= 0 && $curr <= 0) {
        return '<span class="delta neutral">= s/c</span>';
    }
    if ($prev <= 0) {
        return '<span class="delta up">▲ Nuevo</span>';
    }
    $pct = (($curr - $prev) / $prev) * 100.0;
    if (abs($pct) < 0.5) {
        return '<span class="delta neutral">= 0%</span>';
    }
    $cls  = $pct > 0 ? 'up' : 'down';
    $sign = $pct > 0 ? '▲ +' : '▼ ';
    return '<span class="delta ' . $cls . '" title="Período anterior: ' . number_format($prev, 1, ',', '.') . '">' . $sign . number_format($pct, 1, ',', '.') . '%</span>';
}

function filterUrlArchivo(array $overrides = []): string {
    $q = array_merge($_GET, $overrides);
    if (isset($overrides['range']) && $overrides['range'] !== 'custom') {
        unset($q['from'], $q['to']);
    }
    return '?' . http_build_query($q);
}

$resolveThumb = static function (string $img) use ($basePrefix): string {
    $t = trim($img);
    if ($t === '') {
        return '';
    }
    if (preg_match('#^(?:https?:)?//#i', $t) || strpos($t, 'data:') === 0) {
        return $t;
    }
    return $basePrefix . ltrim($t, '/');
};

$ranking     = $stats['pizzas_ranking'];
$top12       = array_slice($ranking, 0, 12);
$maxTotal    = !empty($ranking) ? max(1, (int)$ranking[0]['total_views']) : 1;
$byYear      = $stats['by_year'];
$origins     = $stats['origins'];
$devices     = $stats['devices'];
$dowLabels   = ['Lunes', 'Martes', 'Miércoles', 'Jueves', 'Viernes', 'Sábado', 'Domingo'];
$galleryPct  = $kpi['total_visits'] > 0 ? ($kpi['gallery_visits'] / $kpi['total_visits']) * 100.0 : 0.0;
$availableYears = array_map(static fn(array $r): int => (int)$r['year'], $byYear);
rsort($availableYears, SORT_NUMERIC);
$jsonFlags   = JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP;
?>
<!DOCTYPE html>
<html lang="es">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<meta name="robots" content="noindex, nofollow">
<title>Estadísticas del Archivo — Arrabbiata</title>
<link rel="icon" type="image/png" href="favicon.png"/>
<link href="https://fonts.googleapis.com/css2?family=DM+Sans:wght@400;500;600;700&display=swap" rel="stylesheet">
<script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.1/dist/chart.umd.min.js"></script>
<style>
    :root{
        --rojo:#CC1414; --rojo-d:#A50E0E; --azul:#1A5FBF; --crema:#F0E6D0;
        --blanco:#F8F6F2; --marron:#2b1a0a; --verde:#15803d; --ocre:#D4B483; --ocre-d:#b8955a;
        --dorado:#FDB740;
    }
    *{margin:0;padding:0;box-sizing:border-box}
    body{background:var(--crema);color:var(--marron);font-family:'DM Sans',Arial,sans-serif;padding:0 0 60px;line-height:1.4}
    .topbar{background:var(--rojo);color:#fff;padding:14px 24px;display:flex;justify-content:space-between;align-items:center;flex-wrap:wrap;gap:12px;border-bottom:3px solid var(--rojo-d);position:sticky;top:0;z-index:100}
    .topbar h1{font-size:1.22rem;letter-spacing:.02em;display:flex;align-items:center;gap:10px}
    .topbar nav{display:flex;align-items:center;flex-wrap:wrap;gap:10px}
    .topbar nav a{color:#fff;text-decoration:none;font-size:.86rem;padding:6px 12px;border-radius:6px;background:rgba(255,255,255,.12);border:1px solid rgba(255,255,255,.25);transition:all .15s;font-weight:600}
    .topbar nav a:hover{background:#fff;color:var(--rojo)}

    .wrap{max-width:1240px;margin:0 auto;padding:20px 16px 0}
    .disclaimer{background:#fff;border-left:4px solid var(--azul);padding:10px 14px;font-size:.84rem;margin-bottom:16px;border-radius:4px;display:flex;justify-content:space-between;align-items:center;flex-wrap:wrap;gap:10px}

    .filter-bar{background:#fff;border:2px solid var(--ocre);border-radius:8px;padding:12px 14px;margin-bottom:20px;display:flex;flex-wrap:wrap;gap:14px;align-items:center;justify-content:space-between}
    .filter-group{display:flex;flex-wrap:wrap;gap:6px;align-items:center}
    .filter-group .lbl{font-size:.76rem;text-transform:uppercase;font-weight:700;letter-spacing:.04em;color:#7a6a54;margin-right:4px}
    .pill-btn{padding:6px 12px;border:2px solid var(--azul);border-radius:5px;text-decoration:none;color:var(--azul);font-size:.84rem;font-weight:600;background:#fff;cursor:pointer;transition:all .12s}
    .pill-btn:hover{background:#eef4ff}
    .pill-btn.active{background:var(--azul);color:#fff}
    .custom-dates{display:inline-flex;align-items:center;gap:5px;flex-wrap:wrap}
    .custom-dates input[type="date"]{padding:5px 8px;border:1.5px solid var(--ocre-d);border-radius:5px;font-family:inherit;font-size:.82rem;color:var(--marron)}
    .custom-dates button{padding:6px 10px;background:var(--azul);color:#fff;border:none;border-radius:5px;font-weight:600;font-size:.82rem;cursor:pointer}

    .kpis{display:grid;grid-template-columns:repeat(auto-fit,minmax(175px,1fr));gap:12px;margin-bottom:22px}
    .kpi{background:#fff;border:2.5px solid var(--rojo);border-radius:8px;padding:13px 15px;box-shadow:4px 4px 0 var(--rojo-d);display:flex;flex-direction:column;justify-content:space-between}
    .kpi-top{display:flex;justify-content:space-between;align-items:flex-start;gap:6px}
    .kpi .num{font-size:1.58rem;font-weight:700;color:var(--rojo);line-height:1.1}
    .kpi .lbl{font-size:.74rem;text-transform:uppercase;letter-spacing:.05em;opacity:.82;margin-top:4px;font-weight:700}
    .kpi .sub{font-size:.75rem;color:#6b5b47;margin-top:4px}
    .delta{font-size:.72rem;font-weight:700;padding:2px 6px;border-radius:99px;white-space:nowrap}
    .delta.up{background:#dcfce7;color:#15803d}
    .delta.down{background:#fee2e2;color:#b91c1c}
    .delta.neutral{background:#f3f4f6;color:#6b7280}

    .grid{display:grid;grid-template-columns:repeat(12,1fr);gap:18px;margin-bottom:18px}
    .card{background:#fff;border:2px solid var(--ocre);border-radius:8px;padding:16px;grid-column:span 6;display:flex;flex-direction:column}
    .card.full{grid-column:1 / -1}
    @media (max-width:860px){ .card{grid-column:1 / -1} }
    .card-head{display:flex;justify-content:space-between;align-items:center;gap:10px;margin-bottom:12px;flex-wrap:wrap}
    .card h2{font-size:1rem;color:var(--marron);font-weight:700}
    .card .hint{font-size:.78rem;color:#7a6a54}
    .empty{color:#8a7a64;font-size:.9rem;padding:24px 0;text-align:center}
    canvas{max-height:320px}

    .controls-row{display:flex;flex-wrap:wrap;gap:8px;align-items:center}
    .search-input,.select-input{padding:6px 10px;border:1.5px solid var(--ocre-d);border-radius:6px;font-size:.84rem;font-family:inherit;color:var(--marron);background:#fff}
    .search-input{min-width:200px}

    .data-table{width:100%;border-collapse:collapse;font-size:.85rem}
    .data-table th,.data-table td{padding:8px 10px;text-align:left;border-bottom:1px solid #eee0c8;vertical-align:middle}
    .data-table th{color:var(--rojo);text-transform:uppercase;font-size:.72rem;letter-spacing:.04em;background:#fcf9f2;font-weight:700}
    .data-table tr:hover td{background:#fdfaf4}
    .data-table td.num,.data-table th.num{text-align:right;font-variant-numeric:tabular-nums}
    .data-table tr.is-zero td{opacity:.58}

    .pz-cell{display:flex;align-items:center;gap:10px;min-width:220px}
    .pz-thumb{width:40px;height:40px;border-radius:6px;object-fit:cover;flex-shrink:0;background:#eadfc6;display:flex;align-items:center;justify-content:center;font-size:1.15rem}
    .pz-meta a{color:var(--marron);text-decoration:none;font-weight:700}
    .pz-meta a:hover{color:var(--rojo);text-decoration:underline}
    .pz-week{font-size:.74rem;color:#7a6a54}
    .badge-now{display:inline-block;margin-left:5px;padding:1px 6px;border-radius:99px;font-size:.66rem;font-weight:700;background:#fef08a;color:#713f12;vertical-align:middle}

    .bar-wrap{display:flex;align-items:center;justify-content:flex-end;gap:8px;min-width:120px}
    .bar-bg{width:64px;height:8px;border-radius:99px;background:#f2e8d5;overflow:hidden;flex-shrink:0}
    .bar-fill{height:100%;background:linear-gradient(90deg,var(--rojo),#e84a3a);border-radius:99px}

    .footnote{margin-top:10px;font-size:.78rem;color:#7a6a54;line-height:1.45}
    .table-scroll{overflow-x:auto}
</style>
<link rel="stylesheet" href="admin.css?v=1">
</head>
<body class="rrbb-admin-body rrbb-admin-stats">
    <?php
    $admin_nav_section = 'stats';
    $admin_nav_sub     = 'archivo';
    $admin_nav_actions = [
        ['href' => $basePrefix . 'archivo', 'label' => '👁️ Ver /archivo', 'target' => '_blank'],
        ['href' => 'editor.php?tab=semanales', 'label' => '✏️ Editar Semanales'],
    ];
    include __DIR__ . '/_admin_header.php';
    ?>

    <div class="wrap">
        <div class="rrbb-page-head">
            <div>
                <h1>Estadísticas del Archivo</h1>
                <p class="rrbb-page-head__sub">Rendimiento histórico de Pizzas de la Semana, vistas rápidas y filtros más usados.</p>
            </div>
        </div>
        <div class="disclaimer">
            <div>
                <?php if ($rangePreset === 'all'): ?>
                    Mostrando el <b>historial completo disponible</b> desde <?php echo $h($sinceDt->format('d/m/Y')); ?> hasta <?php echo $h($untilDt->format('d/m/Y')); ?>.
                <?php else: ?>
                    Comparativa automática contra los <b><?php echo (int)round($periodSeconds / 86400); ?> días previos</b>
                    (<?php echo $h($prevSinceDt->format('d/m')); ?> al <?php echo $h($prevUntilDt->format('d/m')); ?>).
                <?php endif; ?>
            </div>
            <div>
                <?php if ($hideBots): ?>
                    🤖 Bots ocultos (<?php echo number_format($kpi['bots_filtered'], 0, ',', '.'); ?> filtrados) ·
                    <a href="<?php echo $h(filterUrlArchivo(['bots' => '1'])); ?>" style="color:var(--azul)">Incluir bots</a>
                <?php else: ?>
                    🤖 Bots incluidos ·
                    <a href="<?php echo $h(filterUrlArchivo(['bots' => '0'])); ?>" style="color:var(--azul)">Ocultar bots</a>
                <?php endif; ?>
            </div>
        </div>

        <!-- Filtros -->
        <div class="filter-bar">
            <div class="filter-group">
                <span class="lbl">Período:</span>
                <?php
                $presets = [
                    'today'     => 'Hoy',
                    'yesterday' => 'Ayer',
                    '7'         => '7 días',
                    '30'        => '30 días',
                    '90'        => '90 días',
                    '365'       => '1 año',
                    'all'       => 'Todo',
                ];
                foreach ($presets as $k => $lbl):
                ?>
                    <a href="<?php echo $h(filterUrlArchivo(['range' => $k])); ?>"
                       class="pill-btn <?php echo $rangePreset === $k ? 'active' : ''; ?>"><?php echo $h($lbl); ?></a>
                <?php endforeach; ?>

                <form method="GET" class="custom-dates">
                    <input type="hidden" name="bots" value="<?php echo $hideBots ? '0' : '1'; ?>">
                    <input type="date" name="from" value="<?php echo $h($sinceDt->format('Y-m-d')); ?>" required>
                    <span>a</span>
                    <input type="date" name="to" value="<?php echo $h($untilDt->format('Y-m-d')); ?>" required>
                    <button type="submit">Filtrar</button>
                </form>
            </div>
        </div>

        <!-- KPIs -->
        <div class="kpis">
            <div class="kpi">
                <div class="kpi-top">
                    <div class="num"><?php echo number_format($kpi['total_visits'], 0, ',', '.'); ?></div>
                    <?php echo fmtDeltaArchivo((float)$kpi['total_visits'], $prevKpi ? (float)$prevKpi['total_visits'] : null); ?>
                </div>
                <div class="lbl">Vistas totales del Archivo</div>
                <div class="sub">👤 <?php echo number_format($kpi['unique_visitors'], 0, ',', '.'); ?> únicos · <?php echo number_format($kpi['sessions'], 0, ',', '.'); ?> sesiones</div>
            </div>

            <div class="kpi">
                <div class="kpi-top">
                    <div class="num"><?php echo number_format($kpi['gallery_visits'], 0, ',', '.'); ?></div>
                    <?php echo fmtDeltaArchivo((float)$kpi['gallery_visits'], $prevKpi ? (float)$prevKpi['gallery_visits'] : null); ?>
                </div>
                <div class="lbl">Vistas de Galería</div>
                <div class="sub">📚 <?php echo number_format($galleryPct, 1, ',', '.'); ?>% del total de vistas</div>
            </div>

            <div class="kpi">
                <div class="kpi-top">
                    <div class="num"><?php echo number_format($kpi['detail_visits'], 0, ',', '.'); ?></div>
                    <?php echo fmtDeltaArchivo((float)$kpi['detail_visits'], $prevKpi ? (float)$prevKpi['detail_visits'] : null); ?>
                </div>
                <div class="lbl">Fichas de Pizza (URL)</div>
                <div class="sub">🔗 Visitas a /archivo/año/slug</div>
            </div>

            <div class="kpi">
                <div class="kpi-top">
                    <div class="num"><?php echo number_format($kpi['quick_views_total'], 0, ',', '.'); ?></div>
                    <?php echo fmtDeltaArchivo((float)$kpi['quick_views_total'], $prevKpi ? (float)$prevKpi['quick_views_total'] : null); ?>
                </div>
                <div class="lbl">Vistas Rápidas (Modal)</div>
                <div class="sub">🔍 Aperturas desde la galería</div>
            </div>

            <div class="kpi">
                <div class="kpi-top">
                    <div class="num"><?php echo number_format($kpi['pizza_consultations'], 0, ',', '.'); ?></div>
                    <?php echo fmtDeltaArchivo((float)$kpi['pizza_consultations'], $prevKpi ? (float)$prevKpi['pizza_consultations'] : null); ?>
                </div>
                <div class="lbl">Consultas a Pizzas</div>
                <div class="sub">🍕 <?php echo number_format($kpi['distinct_pizzas_viewed'], 0, ',', '.'); ?> pizzas vistas de <?php echo number_format($kpi['catalog_total_pizzas'], 0, ',', '.'); ?></div>
            </div>

            <div class="kpi">
                <div class="kpi-top">
                    <div class="num"><?php echo number_format($kpi['avg_actions_per_session'], 1, ',', '.'); ?></div>
                    <?php echo fmtDeltaArchivo((float)$kpi['avg_actions_per_session'], $prevKpi ? (float)$prevKpi['avg_actions_per_session'] : null); ?>
                </div>
                <div class="lbl">Actividad / Sesión</div>
                <div class="sub">⚡ Vistas + vistas rápidas por sesión</div>
            </div>
        </div>

        <div class="grid">
            <!-- Evolución diaria -->
            <div class="card full">
                <div class="card-head">
                    <h2>📈 Evolución Diaria del Archivo</h2>
                    <span class="hint">Galería vs. Fichas de pizza vs. Vistas rápidas (modal)</span>
                </div>
                <canvas id="chartDaily"></canvas>
            </div>

            <!-- Top 12 Pizzas -->
            <div class="card">
                <div class="card-head">
                    <h2>🏆 Top 12 Pizzas Más Visitadas</h2>
                    <span class="hint">Fichas (URL) + Vistas rápidas</span>
                </div>
                <?php if ($top12): ?>
                    <canvas id="chartTop12"></canvas>
                <?php else: ?>
                    <div class="empty">Todavía no hay consultas registradas a pizzas en este período.</div>
                <?php endif; ?>
            </div>

            <!-- Interés por Año de Edición -->
            <div class="card">
                <div class="card-head">
                    <h2>🗓️ Interés por Año de Edición</h2>
                    <span class="hint">Consultas acumuladas según el año de cada pizza</span>
                </div>
                <?php if ($byYear): ?>
                <div class="table-scroll">
                    <table class="data-table">
                        <thead>
                            <tr>
                                <th>Año</th>
                                <th class="num">Pizzas vistas</th>
                                <th class="num">Fichas (URL)</th>
                                <th class="num">Vistas rápidas</th>
                                <th class="num">Total</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($byYear as $yrRow): ?>
                            <tr class="<?php echo $yrRow['total_views'] === 0 ? 'is-zero' : ''; ?>">
                                <td><b><?php echo (int)$yrRow['year']; ?></b></td>
                                <td class="num"><?php echo (int)$yrRow['pizzas_viewed']; ?> / <?php echo (int)$yrRow['pizzas_total']; ?></td>
                                <td class="num"><?php echo number_format((int)$yrRow['detail_views'], 0, ',', '.'); ?></td>
                                <td class="num"><?php echo number_format((int)$yrRow['quick_views'], 0, ',', '.'); ?></td>
                                <td class="num"><b><?php echo number_format((int)$yrRow['total_views'], 0, ',', '.'); ?></b></td>
                            </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
                <?php else: ?>
                    <div class="empty">Sin años disponibles en el catálogo.</div>
                <?php endif; ?>
            </div>

            <!-- Ranking completo de pizzas más visitadas -->
            <div class="card full">
                <div class="card-head">
                    <h2>🍕 Ranking de Pizzas Más Visitadas (<?php echo count($ranking); ?>)</h2>
                    <div class="controls-row">
                        <input type="search" id="pzSearch" class="search-input" placeholder="🔍 Buscar pizza...">
                        <select id="pzYearFilter" class="select-input" aria-label="Filtrar por año">
                            <option value="all">Todos los años</option>
                            <?php foreach ($availableYears as $ay): ?>
                                <option value="<?php echo $ay; ?>"><?php echo $ay; ?></option>
                            <?php endforeach; ?>
                        </select>
                        <select id="pzSort" class="select-input" aria-label="Ordenar ranking">
                            <option value="total">Más vistas (total)</option>
                            <option value="detail">Más fichas (URL)</option>
                            <option value="quick">Más vistas rápidas</option>
                            <option value="unique">Más únicos</option>
                        </select>
                    </div>
                </div>
                <?php if ($ranking): ?>
                <div class="table-scroll">
                    <table class="data-table" id="rankingTable">
                        <thead>
                            <tr>
                                <th>#</th>
                                <th>Pizza</th>
                                <th class="num">Año</th>
                                <th class="num">Fichas (URL)</th>
                                <th class="num">Vistas rápidas</th>
                                <th class="num">Total vistas</th>
                                <th class="num">Únicos</th>
                                <th class="num">Última visita</th>
                            </tr>
                        </thead>
                        <tbody id="rankingBody">
                            <?php foreach ($ranking as $idx => $row):
                                $thumb = !empty($row['has_photo']) ? $resolveThumb((string)$row['img']) : '';
                                $href  = $basePrefix . ltrim((string)$row['url_path'], '/');
                                $pct   = min(100, round(((int)$row['total_views'] / $maxTotal) * 100, 1));
                                $lastTs = $row['last_viewed_at'] !== '' ? strtotime((string)$row['last_viewed_at']) : false;
                                $lastFmt = $lastTs ? date('d/m H:i', $lastTs) : '—';
                            ?>
                            <tr data-name="<?php echo $h(mb_strtolower((string)$row['name'], 'UTF-8')); ?>"
                                data-year="<?php echo (int)$row['year']; ?>"
                                data-total="<?php echo (int)$row['total_views']; ?>"
                                data-detail="<?php echo (int)$row['detail_views']; ?>"
                                data-quick="<?php echo (int)$row['quick_views']; ?>"
                                data-unique="<?php echo (int)$row['unique_visitors']; ?>">
                                <td class="rank-num"><?php echo $idx + 1; ?></td>
                                <td>
                                    <div class="pz-cell">
                                        <?php if ($thumb !== ''): ?>
                                            <img class="pz-thumb" src="<?php echo $h($thumb); ?>" alt="" loading="lazy">
                                        <?php else: ?>
                                            <span class="pz-thumb" aria-hidden="true">🍕</span>
                                        <?php endif; ?>
                                        <div class="pz-meta">
                                            <a href="<?php echo $h($href); ?>" target="_blank" rel="noopener"><?php echo $h($row['name']); ?></a>
                                            <?php if (!empty($row['is_current'])): ?>
                                                <span class="badge-now">Esta semana</span>
                                            <?php endif; ?>
                                            <div class="pz-week"><?php echo $h($row['week_label']); ?></div>
                                        </div>
                                    </div>
                                </td>
                                <td class="num"><?php echo (int)$row['year']; ?></td>
                                <td class="num"><?php echo number_format((int)$row['detail_views'], 0, ',', '.'); ?></td>
                                <td class="num"><?php echo number_format((int)$row['quick_views'], 0, ',', '.'); ?></td>
                                <td class="num">
                                    <div class="bar-wrap">
                                        <div class="bar-bg"><div class="bar-fill" style="width:<?php echo $pct; ?>%"></div></div>
                                        <b><?php echo number_format((int)$row['total_views'], 0, ',', '.'); ?></b>
                                    </div>
                                </td>
                                <td class="num"><?php echo number_format((int)$row['unique_visitors'], 0, ',', '.'); ?></td>
                                <td class="num" style="white-space:nowrap"><?php echo $h($lastFmt); ?></td>
                            </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
                <div class="empty" id="rankingEmptyFilter" style="display:none">Ninguna pizza coincide con los filtros elegidos.</div>
                <?php else: ?>
                    <div class="empty">Todavía no hay pizzas consultadas en el período seleccionado.</div>
                <?php endif; ?>
                <p class="footnote">
                    Las visitas a fichas (<code>/archivo/año/slug</code>) incluyen el historial ya registrado; las «Vistas rápidas» (modal) se contabilizan a partir de la activación de este seguimiento.
                </p>
            </div>

            <!-- Orígenes / UTM -->
            <div class="card">
                <div class="card-head">
                    <h2>📣 Orígenes / UTM</h2>
                    <span class="hint">De dónde llegan las visitas al Archivo</span>
                </div>
                <?php if ($origins): ?>
                <div class="table-scroll">
                    <table class="data-table">
                        <thead>
                            <tr><th>Origen</th><th class="num">Visitas</th><th class="num">%</th></tr>
                        </thead>
                        <tbody>
                            <?php foreach ($origins as $oLbl => $oCnt):
                                $pct = $kpi['total_visits'] > 0 ? ($oCnt / $kpi['total_visits']) * 100.0 : 0.0;
                            ?>
                            <tr>
                                <td><b><?php echo $h($oLbl); ?></b></td>
                                <td class="num"><?php echo number_format((int)$oCnt, 0, ',', '.'); ?></td>
                                <td class="num"><?php echo number_format($pct, 1, ',', '.'); ?>%</td>
                            </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
                <?php else: ?>
                    <div class="empty">Sin visitas registradas en este período.</div>
                <?php endif; ?>
            </div>

            <!-- Dispositivos -->
            <div class="card">
                <div class="card-head">
                    <h2>📱 Dispositivos</h2>
                    <span class="hint">Según User-Agent</span>
                </div>
                <?php if ($devices): ?>
                <div class="table-scroll">
                    <table class="data-table">
                        <thead>
                            <tr><th>Dispositivo</th><th class="num">Visitas</th><th class="num">%</th></tr>
                        </thead>
                        <tbody>
                            <?php foreach ($devices as $dLbl => $dCnt):
                                $pct = $kpi['total_visits'] > 0 ? ($dCnt / $kpi['total_visits']) * 100.0 : 0.0;
                            ?>
                            <tr>
                                <td><b><?php echo $h($dLbl); ?></b></td>
                                <td class="num"><?php echo number_format((int)$dCnt, 0, ',', '.'); ?></td>
                                <td class="num"><?php echo number_format($pct, 1, ',', '.'); ?>%</td>
                            </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
                <?php else: ?>
                    <div class="empty">Sin visitas registradas en este período.</div>
                <?php endif; ?>
            </div>

            <!-- Vistas por día de la semana -->
            <div class="card full">
                <div class="card-head">
                    <h2>📅 Vistas por Día de la Semana</h2>
                    <span class="hint">Distribución de visitas al Archivo (Lunes a Domingo)</span>
                </div>
                <canvas id="chartDow"></canvas>
            </div>
        </div>
    </div>

<script>
    const RED = '#CC1414', BLUE = '#1A5FBF', GOLD = '#FDB740';

    const dailyLabels  = <?php echo json_encode($stats['series']['labels'], $jsonFlags); ?>;
    const dailyGallery = <?php echo json_encode($stats['series']['daily_gallery'], $jsonFlags); ?>;
    const dailyDetail  = <?php echo json_encode($stats['series']['daily_detail'], $jsonFlags); ?>;
    const dailyQuick   = <?php echo json_encode($stats['series']['daily_quick'], $jsonFlags); ?>;
    const dowLabels    = <?php echo json_encode($dowLabels, $jsonFlags); ?>;
    const dowVisits    = <?php echo json_encode($stats['series']['dow_visits'], $jsonFlags); ?>;

    new Chart(document.getElementById('chartDaily'), {
        type: 'line',
        data: {
            labels: dailyLabels,
            datasets: [
                { label: 'Galería (/archivo)', data: dailyGallery, borderColor: BLUE, backgroundColor: 'rgba(26,95,191,.10)', fill: true, tension: .25 },
                { label: 'Fichas de pizza', data: dailyDetail, borderColor: RED, backgroundColor: 'rgba(204,20,20,.14)', fill: true, tension: .25 },
                { label: 'Vistas rápidas (modal)', data: dailyQuick, borderColor: '#d97706', backgroundColor: 'rgba(253,183,64,.16)', fill: true, tension: .25 }
            ]
        },
        options: {
            responsive: true,
            interaction: { mode: 'index', intersect: false },
            scales: {
                y: { beginAtZero: true, ticks: { precision: 0 } }
            }
        }
    });

    const elTop12 = document.getElementById('chartTop12');
    if (elTop12) {
        const topLabels = <?php echo json_encode(array_map(static fn(array $r): string => (string)$r['name'] . ' (' . (int)$r['year'] . ')', $top12), $jsonFlags); ?>;
        const topDetail = <?php echo json_encode(array_map(static fn(array $r): int => (int)$r['detail_views'], $top12), $jsonFlags); ?>;
        const topQuick  = <?php echo json_encode(array_map(static fn(array $r): int => (int)$r['quick_views'], $top12), $jsonFlags); ?>;

        new Chart(elTop12, {
            type: 'bar',
            data: {
                labels: topLabels,
                datasets: [
                    { label: 'Fichas (URL)', data: topDetail, backgroundColor: RED },
                    { label: 'Vistas rápidas', data: topQuick, backgroundColor: GOLD }
                ]
            },
            options: {
                indexAxis: 'y',
                responsive: true,
                scales: {
                    x: { stacked: true, beginAtZero: true, ticks: { precision: 0 } },
                    y: { stacked: true }
                }
            }
        });
    }

    new Chart(document.getElementById('chartDow'), {
        type: 'bar',
        data: {
            labels: dowLabels,
            datasets: [{ label: 'Visitas', data: dowVisits, backgroundColor: BLUE }]
        },
        options: {
            responsive: true,
            plugins: { legend: { display: false } },
            scales: { y: { beginAtZero: true, ticks: { precision: 0 } } }
        }
    });

    // Filtros y ordenamiento en vivo del ranking
    (function () {
        const tbody   = document.getElementById('rankingBody');
        const search  = document.getElementById('pzSearch');
        const yearSel = document.getElementById('pzYearFilter');
        const sortSel = document.getElementById('pzSort');
        const emptyEl = document.getElementById('rankingEmptyFilter');
        if (!tbody) return;

        function applyTableFilters() {
            const q    = (search ? search.value : '').toLowerCase().trim();
            const yr   = yearSel ? yearSel.value : 'all';
            const sort = sortSel ? sortSel.value : 'total';
            const rows = Array.from(tbody.querySelectorAll('tr'));

            rows.sort((a, b) => {
                const av = Number(a.dataset[sort] || 0);
                const bv = Number(b.dataset[sort] || 0);
                if (bv !== av) return bv - av;
                const at = Number(a.dataset.total || 0);
                const bt = Number(b.dataset.total || 0);
                if (bt !== at) return bt - at;
                return String(a.dataset.name || '').localeCompare(String(b.dataset.name || ''), 'es');
            });

            let shown = 0;
            rows.forEach(tr => {
                const nameMatch = q === '' || String(tr.dataset.name || '').includes(q);
                const yearMatch = yr === 'all' || String(tr.dataset.year || '') === yr;
                const visible   = nameMatch && yearMatch;
                tr.style.display = visible ? '' : 'none';
                if (visible) {
                    shown++;
                    const numCell = tr.querySelector('.rank-num');
                    if (numCell) numCell.textContent = String(shown);
                }
                tbody.appendChild(tr);
            });

            if (emptyEl) {
                emptyEl.style.display = shown === 0 ? 'block' : 'none';
            }
        }

        if (search)  search.addEventListener('input', applyTableFilters);
        if (yearSel) yearSel.addEventListener('change', applyTableFilters);
        if (sortSel) sortSel.addEventListener('change', applyTableFilters);
    })();
</script>
</body>
</html>
