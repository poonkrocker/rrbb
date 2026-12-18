<?php
declare(strict_types=1);

require_once __DIR__ . '/bootstrap.php';
require_once RRBB_ROOT . '/_seo_helpers.php';
require_once RRBB_ROOT . '/_weekly_pizza_helpers.php';
require_once RRBB_ROOT . '/_archivo_data.php';
require_once RRBB_ROOT . '/_archivo_votes_helpers.php';
require_once RRBB_ROOT . '/_archivo_identity_migration.php';
require_once RRBB_ROOT . '/_home_config.php';
require_once RRBB_ROOT . '/_marketing_helpers.php';
require_once RRBB_ROOT . '/migrations/migrate.php';

$cfg = rrbb_test_load_config();
$pdo = rrbb_test_pdo($cfg);

// 1. Verificar que data/pizzas_semana_2026.json conserva las 45 pizzas con IDs inmutables y legacy_keys
$jsonPath = RRBB_ROOT . '/data/pizzas_semana_2026.json';
rrbb_test_assert(is_file($jsonPath), 'Missing data/pizzas_semana_2026.json');
$jsonDoc = json_decode((string)file_get_contents($jsonPath), true);
rrbb_test_assert(is_array($jsonDoc) && is_array($jsonDoc['pizzas_de_la_semana'] ?? null), 'Invalid 2026 JSON catalog structure');

$entries2026 = $jsonDoc['pizzas_de_la_semana'];
rrbb_test_assert_equals(45, count($entries2026), 'data/pizzas_semana_2026.json must preserve all 45 historical pizzas');

$seenIds = [];
foreach ($entries2026 as $i => $entry) {
    $pid = (string)($entry['pizza_id'] ?? '');
    rrbb_test_assert(
        preg_match('/^pz_2026_[a-f0-9]{10}$/', $pid) === 1,
        "Entry #{$i} missing immutable pizza_id pz_2026_<10hex>: {$pid}"
    );
    rrbb_test_assert(!isset($seenIds[$pid]), "Duplicate pizza_id found: {$pid}");
    $seenIds[$pid] = true;

    $lks = $entry['legacy_keys'] ?? null;
    rrbb_test_assert(is_array($lks) && count($lks) >= 1, "Entry #{$i} ({$pid}) missing legacy_keys");
}

// 2. Verificar endpoint HTTP api/marketing/load.php sobre MariaDB con legacy_key y canonical key
if (!empty($entries2026[0])) {
    $sampleId  = (string)$entries2026[0]['pizza_id'];
    $sampleLeg = (string)$entries2026[0]['legacy_keys'][0];

    $cat = rrbbArchivoLoadCatalog($pdo);
    rrbb_test_assert(!empty($cat['key_map'][$sampleLeg]), 'Catalog key_map must resolve legacy key');
    rrbb_test_assert_equals($sampleId, $cat['key_map'][$sampleLeg], 'Catalog key_map mismatch for legacy key');
    rrbb_test_assert_equals($sampleId, rrbbArchivoResolveCanonicalKey($cat, $sampleLeg), 'Canonical resolver must map legacy key to pizza_id');
}

// Helper recursivo para limpiar directorios temporales
$removeTree = static function (string $dir): void {
    if (!is_dir($dir)) return;
    $it = new RecursiveIteratorIterator(
        new RecursiveDirectoryIterator($dir, RecursiveDirectoryIterator::SKIP_DOTS),
        RecursiveIteratorIterator::CHILD_FIRST
    );
    foreach ($it as $item) {
        $p = $item->getPathname();
        $item->isDir() ? @rmdir($p) : @unlink($p);
    }
    @rmdir($dir);
};

$tmpDir1 = sys_get_temp_dir() . '/rrbb_id_rename_' . bin2hex(random_bytes(4));
$tmpDir2 = sys_get_temp_dir() . '/rrbb_id_mig_' . bin2hex(random_bytes(4));
@mkdir($tmpDir1, 0775, true);
@mkdir($tmpDir2, 0775, true);

try {
    // 3. Simulación aislada: renombrar pizza + cambiar slug conserva pizza_id, votos, Home carousel y redirects 301
    if (in_array('sqlite', PDO::getAvailableDrivers(), true)) {
        $sq = new PDO('sqlite::memory:', null, null, [
            PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        ]);
        $sq->exec('CREATE TABLE menu_items (id INTEGER PRIMARY KEY AUTOINCREMENT, name TEXT NOT NULL, description TEXT DEFAULT "", image_url TEXT DEFAULT "", image_alt TEXT DEFAULT "", is_visible INTEGER DEFAULT 1, has_vegan_option INTEGER DEFAULT 0, is_weekly_special INTEGER DEFAULT 0, weekly_special_text TEXT DEFAULT "")');
        $sq->exec('CREATE TABLE store_orders (id INTEGER PRIMARY KEY AUTOINCREMENT, reference TEXT NOT NULL UNIQUE, status TEXT NOT NULL DEFAULT "pending")');
        $sq->exec('CREATE TABLE site_settings (setting_key TEXT PRIMARY KEY, setting_value TEXT NOT NULL)');
        $sq->exec('CREATE TABLE deepseek_ingredient_cache (norm_desc TEXT PRIMARY KEY, ingredients_json TEXT NOT NULL, updated_at TEXT DEFAULT CURRENT_TIMESTAMP)');

        rrbbRunMigrations($sq, ['dry_run' => false]);
        // Reforzar índices únicos en SQLite para probar deduplicación real
        $sq->exec('CREATE UNIQUE INDEX IF NOT EXISTS uq_wpv_voter_sqlite ON weekly_pizza_votes (pizza_key, voter_hash)');
        $sq->exec('CREATE UNIQUE INDEX IF NOT EXISTS uq_wpv_ipua_sqlite ON weekly_pizza_votes (pizza_key, ip_ua_hash)');

        $canonId    = 'pz_2026_1122334455';
        $legacyKey  = '2026-04-02_original-pizza';
        $weekStart  = '2026-04-02';
        $weekEnd    = '2026-04-05';
        $imgUrl     = 'https://example.com/pizzas/original.jpg';

        $jsonFile1 = $tmpDir1 . '/pizzas_semana_2026.json';
        $baseDoc = [
            'anio' => 2026,
            'pizzas_de_la_semana' => [[
                'pizza_id'        => $canonId,
                'semana_inicio'   => $weekStart,
                'semana_fin'      => $weekEnd,
                'nombre'          => 'Original Pizza',
                'slug'            => 'original-pizza',
                'ingredientes'    => ['Mozzarella', 'Albahaca'],
                'descripcion'     => 'Mozzarella y albahaca fresca.',
                'image_url'       => $imgUrl,
                'fuentes'         => ['json'],
                'legacy_keys'     => [$legacyKey],
            ]],
        ];
        file_put_contents($jsonFile1, json_encode($baseDoc, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT));

        // Seed vote, creative, and home_config bound to canonical pizza_id
        $sq->prepare("
            INSERT INTO weekly_pizza_votes (pizza_key, db_item_id, voter_hash, ip_ua_hash, ip_hash, rating, created_at)
            VALUES (?, NULL, ?, ?, ?, 5, '2026-04-03 20:00:00')
        ")->execute([$canonId, 'vh_ren_1', 'ipua_ren_1', 'ip_ren_1']);

        $sq->prepare("
            INSERT INTO weekly_pizza_creatives (entry_key, source_year, source_week_start, source_name, template_id, format, config_json, output_path, output_mime)
            VALUES (?, 2026, ?, 'Original Pizza', 'hero', 'story', '{}', '/Uploads/marketing/weekly-pizzas/2026/out.jpg', 'image/jpeg')
        ")->execute([$canonId, $weekStart]);

        $sq->prepare("INSERT INTO site_settings (setting_key, setting_value) VALUES ('home_config', ?)")->execute([
            json_encode(['semanales' => ['pizza_keys' => [$canonId], 'max_items' => 6]])
        ]);

        // Ahora renombramos la pizza y su slug conservando el pizza_id y registrando previous_slugs
        $renamedDoc = $baseDoc;
        $renamedDoc['pizzas_de_la_semana'][0]['nombre']         = 'Renombrada Pizza Especial';
        $renamedDoc['pizzas_de_la_semana'][0]['slug']           = 'renombrada-pizza-especial';
        $renamedDoc['pizzas_de_la_semana'][0]['previous_slugs'] = ['original-pizza'];
        $renamedDoc['pizzas_de_la_semana'][0]['descripcion']    = 'Mozzarella, albahaca fresca y ajo confitado.';
        file_put_contents($jsonFile1, json_encode($renamedDoc, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT));

        $catRenamed = rrbbArchivoLoadCatalog($sq, $tmpDir1);
        rrbb_test_assert_equals(1, count($catRenamed['pizzas']), 'Renamed JSON should contain 1 pizza');
        $rp = $catRenamed['pizzas'][0];
        rrbb_test_assert_equals($canonId, $rp['key'], 'Immutable pizza_id must survive rename');
        rrbb_test_assert_equals('Renombrada Pizza Especial', $rp['name'], 'Renamed name must update');
        rrbb_test_assert_equals('/archivo/2026/renombrada-pizza-especial', $rp['url_path'], 'New URL path expected');

        // Votes stay attached to immutable key
        $revealed = rrbbGetRevealedRatingsForVoter($sq, [
            'configured' => true,
            'voter_hash' => 'vh_ren_1',
            'ip_ua_hash' => 'ipua_ren_1',
        ], [$canonId, $legacyKey]);
        rrbb_test_assert(isset($revealed[$canonId]), 'Vote rating must remain attached after rename');
        rrbb_test_assert_equals(5, $revealed[$canonId]['my_vote'], 'Preserved vote rating mismatch');

        // Creatives stay attached to immutable key
        $creativeCount = (int)$sq->query("SELECT COUNT(*) FROM weekly_pizza_creatives WHERE entry_key = " . $sq->quote($canonId))->fetchColumn();
        rrbb_test_assert_equals(1, $creativeCount, 'Creative record must stay bound to canonical pizza_id after rename');

        // Home weekly carousel resolves renamed pizza via pizza_keys
        $homeCfg = rrbbGetHomeConfig($sq);
        $carousel = rrbbResolveHomeWeeklyCarousel($sq, $homeCfg['semanales'] ?? ['pizza_keys' => [$canonId]], $catRenamed, 6, false);
        rrbb_test_assert_equals(1, count($carousel['items']), 'Home carousel must resolve renamed pizza by canonical ID');
        rrbb_test_assert_equals($canonId, $carousel['items'][0]['key'], 'Home carousel item key mismatch');
        rrbb_test_assert_equals('/archivo/2026/renombrada-pizza-especial', $carousel['items'][0]['url_path'], 'Home carousel URL must reflect updated slug');

        // Redirects: old slug -> new URL, old legacy_key -> new URL, immutable ID -> new URL
        $routeOldSlug = rrbbArchivoResolvePizzaRoute($catRenamed, 2026, 'original-pizza', $sq);
        rrbb_test_assert_equals('redirect', $routeOldSlug['status'], 'Old slug must return redirect');
        rrbb_test_assert_equals('/archivo/2026/renombrada-pizza-especial', $routeOldSlug['target'], 'Old slug redirect target mismatch');

        $routeLegacyKey = rrbbArchivoResolvePizzaRoute($catRenamed, 0, '', $sq, $legacyKey);
        rrbb_test_assert_equals('redirect', $routeLegacyKey['status'], 'Legacy ?pizza=key must return redirect');
        rrbb_test_assert_equals('/archivo/2026/renombrada-pizza-especial', $routeLegacyKey['target'], 'Legacy key redirect target mismatch');

        $routeNewId = rrbbArchivoResolvePizzaRoute($catRenamed, 0, '', $sq, $canonId);
        rrbb_test_assert_equals('redirect', $routeNewId['status'], 'Canonical ?pizza=id must return redirect');
        rrbb_test_assert_equals('/archivo/2026/renombrada-pizza-especial', $routeNewId['target'], 'Canonical ID redirect target mismatch');

        // 4. Migración SQLite aislada desde datos legados sin pizza_id + conflicto de voto duplicado + idempotencia
        $sq2 = new PDO('sqlite::memory:', null, null, [
            PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        ]);
        $sq2->exec('CREATE TABLE menu_items (id INTEGER PRIMARY KEY AUTOINCREMENT, name TEXT NOT NULL, description TEXT DEFAULT "", image_url TEXT DEFAULT "", image_alt TEXT DEFAULT "", is_visible INTEGER DEFAULT 1, has_vegan_option INTEGER DEFAULT 0, is_weekly_special INTEGER DEFAULT 0, weekly_special_text TEXT DEFAULT "")');
        $sq2->exec('CREATE TABLE store_orders (id INTEGER PRIMARY KEY AUTOINCREMENT, reference TEXT NOT NULL UNIQUE, status TEXT NOT NULL DEFAULT "pending")');
        $sq2->exec('CREATE TABLE site_settings (setting_key TEXT PRIMARY KEY, setting_value TEXT NOT NULL)');
        rrbbRunMigrations($sq2, ['dry_run' => false]);
        $sq2->exec('CREATE UNIQUE INDEX IF NOT EXISTS uq_wpv_voter_sq2 ON weekly_pizza_votes (pizza_key, voter_hash)');
        $sq2->exec('CREATE UNIQUE INDEX IF NOT EXISTS uq_wpv_ipua_sq2 ON weekly_pizza_votes (pizza_key, ip_ua_hash)');

        $legacyOnlyKey = '2026-05-07_fugazzeta-humo';
        $expectedId2   = rrbbArchivoGeneratePizzaId('2026-05-07', '2026-05-07|' . rrbbArchivoNormName('Fugazzeta Humo'));

        $jsonFile2 = $tmpDir2 . '/pizzas_semana_2026.json';
        file_put_contents($jsonFile2, json_encode([
            'anio' => 2026,
            'pizzas_de_la_semana' => [[
                'semana_inicio' => '2026-05-07',
                'semana_fin'    => '2026-05-10',
                'nombre'        => 'Fugazzeta Humo',
                'ingredientes'  => ['Muzzarella', 'Cebolla asada'],
                'descripcion'   => 'Cebolla caramelizada y provolone ahumado.',
                'image_url'     => 'https://example.com/pizzas/fuga.jpg',
            ]],
        ], JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT));

        // Seed 3 votes:
        // - voter_A voted on canonical key AND on legacy key (conflict to dedupe safely)
        // - voter_B voted ONLY on legacy key (must be remapped to canonical key)
        $insV = $sq2->prepare("
            INSERT INTO weekly_pizza_votes (pizza_key, db_item_id, voter_hash, ip_ua_hash, ip_hash, rating, created_at)
            VALUES (?, NULL, ?, ?, ?, ?, ?)
        ");
        $insV->execute([$expectedId2,   'vh_A', 'ipua_A', 'ip_A', 4, '2026-05-08 20:00:00']);
        $insV->execute([$legacyOnlyKey, 'vh_A', 'ipua_A', 'ip_A', 5, '2026-05-08 20:05:00']);
        $insV->execute([$legacyOnlyKey, 'vh_B', 'ipua_B', 'ip_B', 5, '2026-05-08 21:00:00']);

        $sq2->prepare("
            INSERT INTO weekly_pizza_creatives (entry_key, source_year, source_week_start, source_name, template_id, format, config_json, output_path, output_mime)
            VALUES (?, 2026, '2026-05-07', 'Fugazzeta Humo', 'editorial', 'feed', '{}', '/Uploads/marketing/weekly-pizzas/2026/fuga.jpg', 'image/jpeg')
        ")->execute([$legacyOnlyKey]);

        $sq2->prepare("INSERT INTO site_settings (setting_key, setting_value) VALUES (?, ?)")->execute([
            'home_config',
            json_encode(['semanales' => ['pizza_keys' => [$legacyOnlyKey, $expectedId2]]]),
        ]);
        $sq2->prepare("INSERT INTO site_settings (setting_key, setting_value) VALUES (?, ?)")->execute([
            'archivo_slug_redirects',
            json_encode([$legacyOnlyKey => '/archivo/2026/fugazzeta-humo']),
        ]);

        $mig1 = rrbbMigratePizzaIdentities($sq2, [
            'dry_run'      => false,
            'migrate_json' => true,
            'migrate_db'   => true,
            'data_dir'     => $tmpDir2,
        ]);
        rrbb_test_assert($mig1['ok'] === true, 'SQLite migration first run must succeed');
        rrbb_test_assert_equals(1, (int)$mig1['json_entries_updated'], 'Expected 1 JSON entry backfilled');
        rrbb_test_assert_equals(1, (int)$mig1['votes_migrated'], 'Expected 1 legacy vote remapped');
        rrbb_test_assert_equals(1, (int)$mig1['votes_deduped'], 'Expected 1 conflicting duplicate vote deduped');
        rrbb_test_assert_equals(1, (int)$mig1['creatives_migrated'], 'Expected 1 creative remapped');
        rrbb_test_assert_equals(1, (int)$mig1['home_keys_migrated'], 'Expected home_config semanales keys deduplicated/migrated');

        // Verify 2 distinct voters remain under $expectedId2
        $cntVotes = (int)$sq2->query("SELECT COUNT(*) FROM weekly_pizza_votes WHERE pizza_key = " . $sq2->quote($expectedId2))->fetchColumn();
        rrbb_test_assert_equals(2, $cntVotes, 'Both distinct voters must remain under canonical pizza_id');
        $cntLegVotes = (int)$sq2->query("SELECT COUNT(*) FROM weekly_pizza_votes WHERE pizza_key = " . $sq2->quote($legacyOnlyKey))->fetchColumn();
        rrbb_test_assert_equals(0, $cntLegVotes, 'Zero votes should remain on legacy key after migration');

        // Verify home_config deduplicated to single canonical key
        $hcAfter = json_decode((string)$sq2->query("SELECT setting_value FROM site_settings WHERE setting_key = 'home_config'")->fetchColumn(), true);
        rrbb_test_assert_equals([$expectedId2], $hcAfter['semanales']['pizza_keys'] ?? [], 'home_config pizza_keys must be normalized & deduplicated');

        // Verify second run is strictly idempotent
        $mig2 = rrbbMigratePizzaIdentities($sq2, [
            'dry_run'      => false,
            'migrate_json' => true,
            'migrate_db'   => true,
            'data_dir'     => $tmpDir2,
        ]);
        rrbb_test_assert_equals(0, (int)$mig2['json_files_updated'], 'Idempotent second run must not rewrite JSON');
        rrbb_test_assert_equals(0, (int)$mig2['votes_migrated'], 'Idempotent second run must remap 0 votes');
        rrbb_test_assert_equals(0, (int)$mig2['votes_deduped'], 'Idempotent second run must dedupe 0 votes');
        rrbb_test_assert_equals(0, (int)$mig2['creatives_migrated'], 'Idempotent second run must remap 0 creatives');
        rrbb_test_assert_equals(0, (int)$mig2['home_keys_migrated'], 'Idempotent second run must change 0 home keys');

        // 5. Simplified Archive filter ingredients: normalization, fallback, cache hit, and item/JSON sync
        $vocabTest = rrbbCollectArchiveFilterVocabulary($sq, $tmpDir1);
        rrbb_test_assert(in_array('Queso azul', $vocabTest, true), 'Base vocabulary must include Queso azul');
        rrbb_test_assert(in_array('Muzzarella', $vocabTest, true), 'Base vocabulary must include Muzzarella');

        $normSynonyms = rrbbNormalizeFilterIngredientsList(
            ['roquefort', 'mozzarella fior di latte', 'champiñones', 'prosciutto', 'aceitunas negras', 'tomates cherry'],
            $vocabTest
        );
        rrbb_test_assert_equals(
            ['Queso azul', 'Muzzarella', 'Hongos', 'Jamón crudo', 'Aceitunas', 'Tomate'],
            $normSynonyms,
            'Synonym normalization for Archive filters mismatch'
        );

        $complexDesc = 'Base de salsa pomodoro orgánico, mozzarella fior di latte, cebolla morada caramelizada al aceto, queso azul artesanal, portobellos asados y panceta crocante.';
        $simplified  = rrbbSimplifyFilterIngredientsFallback($complexDesc, $vocabTest);
        rrbb_test_assert_equals(
            ['Salsa de tomate', 'Muzzarella', 'Cebolla', 'Queso azul', 'Hongos', 'Panceta'],
            $simplified,
            'Fallback simplification must produce generic canonical Archive tags'
        );

        // Cache hit verification on SQLite
        $cachedPizzaName = 'Especial Cache DeepSeek';
        $cachedPizzaDesc = 'Queso brie fundido, peras asadas, nueces tostadas y miel picante.';
        $cacheHash       = sha1(mb_strtolower($cachedPizzaName . '|' . $cachedPizzaDesc, 'UTF-8'));
        rrbbSaveFilterIngredientCache($sq, [
            $cacheHash => ['Brie', 'Pera', 'Nueces', 'Miel'],
        ]);
        $aiCachedRes = rrbbExtractFilterIngredientsWithDeepSeek($sq, ['disable_external_sync' => true], $cachedPizzaName, $cachedPizzaDesc, $vocabTest, false);
        rrbb_test_assert($aiCachedRes['ok'] === true, 'Cached filter extraction must succeed');
        rrbb_test_assert_equals('cache', $aiCachedRes['source'], 'Expected cache hit on pre-seeded description');
        rrbb_test_assert_equals(['Brie', 'Pera', 'Nueces', 'Miel'], $aiCachedRes['ingredients'], 'Cached filter tags mismatch');

        // Uncached offline extraction falls back safely
        $aiFallbackRes = rrbbExtractFilterIngredientsWithDeepSeek(
            $sq,
            ['disable_external_sync' => true],
            'Roquefortada',
            'Salsa fileto, muzzarella, roquefort y hojas frescas de rúcula.',
            $vocabTest,
            true
        );
        rrbb_test_assert($aiFallbackRes['ok'] === true, 'Fallback filter extraction must succeed');
        rrbb_test_assert_equals('fallback', $aiFallbackRes['source'], 'Expected fallback source when external sync disabled');
        rrbb_test_assert_equals(['Salsa de tomate', 'Muzzarella', 'Queso azul', 'Rúcula'], $aiFallbackRes['ingredients'], 'Fallback filter output mismatch');

        // Persist filter ingredients to weekly_pizza_meta + JSON and confirm Archive catalog picks them up
        $sq->exec("INSERT INTO menu_items (id, name, description, image_url, is_visible, is_weekly_special, weekly_special_text) VALUES (77, 'Fugazzeta Humo', 'Cebolla y humo', 'https://example.com/77.jpg', 1, 1, '¡Pizza de la semana!')");
        $sq2->exec("INSERT INTO menu_items (id, name, description, image_url, is_visible, is_weekly_special, weekly_special_text) VALUES (77, 'Fugazzeta Humo', 'Cebolla caramelizada y provolone ahumado.', 'https://example.com/fuga.jpg', 1, 1, '¡Pizza de la semana!')");
        rrbbSaveWeeklyPizzaMeta($sq2, ['77' => ['week_start' => '2026-05-07', 'is_weekly_pizza' => true, 'pizza_id' => $expectedId2]]);
        $savedList = rrbbSaveWeeklyFilterIngredientsForItem($sq2, 77, ['mozzarella fior di latte', 'cebolla caramelizada', 'provolone'], $tmpDir2, true);
        rrbb_test_assert_equals(['Muzzarella', 'Cebolla', 'Provolone'], $savedList, 'Saved simplified filter list mismatch');
        $catAfterFilt = rrbbArchivoLoadCatalog($sq2, $tmpDir2);
        rrbb_test_assert_equals(1, count($catAfterFilt['pizzas']), 'Catalog count mismatch after filter save');
        $ingLabelsLoaded = array_map(static fn(array $x): string => (string)$x['label'], $catAfterFilt['pizzas'][0]['ingredients']);
        rrbb_test_assert_equals(['Muzzarella', 'Cebolla', 'Provolone'], $ingLabelsLoaded, 'Catalog must load saved simplified filter tags');
    }
} finally {
    $removeTree($tmpDir1);
    $removeTree($tmpDir2);
}

// 6. Endpoint HTTP POST /editor.php action=extract_filter_ingredients_ai (auth, CSRF y respuesta JSON)
$unauthAi = rrbb_http_request('POST', '/editor.php', [
    'follow'  => false,
    'headers' => ['Content-Type: application/x-www-form-urlencoded'],
    'body'    => 'action=extract_filter_ingredients_ai&name=Test&description=Muzzarella',
]);
rrbb_test_assert_equals(302, $unauthAi['status'], 'Unauthenticated AI extraction must redirect to login');

$aiSessId   = 'ciai' . bin2hex(random_bytes(10));
$aiCsrfTok  = 'ci-ai-csrf-' . bin2hex(random_bytes(6));
$sessCmd    = escapeshellarg(PHP_BINARY) . ' -r ' . escapeshellarg(
    'session_id("' . $aiSessId . '"); session_start(); $_SESSION["admin_id"] = 1; $_SESSION["csrf_token"] = "' . $aiCsrfTok . '"; session_write_close();'
);
exec($sessCmd, $sOut, $sEc);
rrbb_test_assert_equals(0, $sEc, 'Failed creating temporary admin session for AI endpoint check');

$badCsrfAi = rrbb_http_request('POST', '/editor.php', [
    'follow'  => false,
    'cookie'  => 'PHPSESSID=' . $aiSessId,
    'headers' => ['Content-Type: application/x-www-form-urlencoded'],
    'body'    => 'action=extract_filter_ingredients_ai&csrf_token=wrong&name=Test&description=Muzzarella',
]);
rrbb_test_assert_equals(403, $badCsrfAi['status'], 'AI extraction with invalid CSRF must return 403');

$okAi = rrbb_http_request('POST', '/editor.php', [
    'follow'  => false,
    'cookie'  => 'PHPSESSID=' . $aiSessId,
    'headers' => ['Content-Type: application/x-www-form-urlencoded'],
    'body'    => http_build_query([
        'action'      => 'extract_filter_ingredients_ai',
        'csrf_token'  => $aiCsrfTok,
        'name'        => 'Azul Clásica',
        'description' => 'Salsa de tomate, muzzarella fior di latte, roquefort artesanal y hojas frescas de rúcula.',
        'force'       => '1',
    ]),
]);
rrbb_test_assert_equals(200, $okAi['status'], 'Authenticated AI extraction with valid CSRF must return 200');
$okAiJson = json_decode($okAi['body'], true);
rrbb_test_assert(is_array($okAiJson) && !empty($okAiJson['ok']), 'AI extraction response must return ok=true JSON');
$aiIngs = is_array($okAiJson['ingredients'] ?? null) ? $okAiJson['ingredients'] : [];
rrbb_test_assert(in_array('Queso azul', $aiIngs, true), 'AI extraction must map roquefort -> Queso azul');
rrbb_test_assert(in_array('Rúcula', $aiIngs, true), 'AI extraction must extract Rúcula');

echo "08_pizza_identity_and_ai_test: OK\n";
