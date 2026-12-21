<?php
declare(strict_types=1);

require_once __DIR__ . '/bootstrap.php';
require_once RRBB_ROOT . '/migrations/migrate.php';

$cfg = rrbb_test_load_config();
$pdo = rrbb_test_pdo($cfg);

$expectedVersions = [
    '001_create_weekly_pizza_votes',
    '002_create_weekly_pizza_creatives',
    '003_ensure_editor_seo_and_settings',
    '004_add_store_orders_attribution',
    '005_add_menu_item_no_delivery',
    '006_migrate_pizza_identities',
    '007_create_carta_combos',
    '008_add_menu_item_visible_dates',
    '009_add_menu_item_compare_price',
];

// 1. Verify active MariaDB schema + migration idempotency
$idempotentReport = rrbbRunMigrations($pdo, ['dry_run' => false]);
rrbb_test_assert_equals([], $idempotentReport['applied'], 'Active MariaDB must already have all migrations applied (idempotent second run)');
rrbb_test_assert(
    count($idempotentReport['skipped']) >= count($expectedVersions),
    'Expected skipped list to cover all 9 versioned migrations'
);

foreach ($expectedVersions as $ver) {
    $st = $pdo->prepare('SELECT COUNT(*) FROM schema_migrations WHERE version = ?');
    $st->execute([$ver]);
    rrbb_test_assert((int)$st->fetchColumn() === 1, "Missing schema_migrations row for {$ver}");
}

rrbb_test_assert(rrbbMysqlTableExists($pdo, 'weekly_pizza_votes'), 'weekly_pizza_votes missing');
rrbb_test_assert(rrbbMysqlTableExists($pdo, 'weekly_pizza_creatives'), 'weekly_pizza_creatives missing');
rrbb_test_assert(rrbbMysqlTableExists($pdo, 'carta_combos'), 'carta_combos missing');
rrbb_test_assert(rrbbMysqlIndexExists($pdo, 'weekly_pizza_votes', 'uq_pizza_voter', ['pizza_key', 'voter_hash']), 'uq_pizza_voter missing');
rrbb_test_assert(rrbbMysqlIndexExists($pdo, 'weekly_pizza_votes', 'uq_pizza_ipua', ['pizza_key', 'ip_ua_hash']), 'uq_pizza_ipua missing');
rrbb_test_assert(rrbbMysqlIndexExists($pdo, 'weekly_pizza_creatives', 'idx_wpc_entry_key', ['entry_key']), 'idx_wpc_entry_key missing');
rrbb_test_assert(rrbbMysqlColumnExists($pdo, 'menu_items', 'image_alt'), 'menu_items.image_alt missing');
rrbb_test_assert(rrbbMysqlColumnExists($pdo, 'menu_items', 'no_delivery'), 'menu_items.no_delivery missing');
rrbb_test_assert(rrbbMysqlColumnExists($pdo, 'menu_items', 'visible_from'), 'menu_items.visible_from missing');
rrbb_test_assert(rrbbMysqlColumnExists($pdo, 'menu_items', 'visible_until'), 'menu_items.visible_until missing');
rrbb_test_assert(rrbbMysqlColumnExists($pdo, 'menu_items', 'compare_at_price'), 'menu_items.compare_at_price missing');
rrbb_test_assert(rrbbMysqlColumnExists($pdo, 'menu_item_variants', 'compare_at_price'), 'menu_item_variants.compare_at_price missing');
foreach (['mp_status_detail', 'session_id', 'utm_source', 'utm_medium', 'utm_campaign', 'click_id'] as $col) {
    rrbb_test_assert(rrbbMysqlColumnExists($pdo, 'store_orders', $col), "store_orders.{$col} missing");
}

// 2. Fresh isolated MariaDB database test when DB user holds CREATE DATABASE privilege (e.g. CI root)
$freshMariaTested = false;
$tmpDbName = 'rrbb_ci_mig_' . bin2hex(random_bytes(4));
try {
    $dbCfg = $cfg['db'];
    $serverPdo = new PDO(
        "mysql:host={$dbCfg['host']};charset=utf8mb4",
        $dbCfg['user'],
        $dbCfg['password'],
        [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]
    );
    $serverPdo->exec("CREATE DATABASE `{$tmpDbName}` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
    $freshMariaTested = true;
    try {
        $freshPdo = new PDO(
            "mysql:host={$dbCfg['host']};dbname={$tmpDbName};charset=utf8mb4",
            $dbCfg['user'],
            $dbCfg['password'],
            [
                PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            ]
        );
        $baseSql = (string)file_get_contents(__DIR__ . '/fixtures/ci_base_schema.sql');
        foreach (rrbbSplitSqlStatements($baseSql) as $stmt) {
            $freshPdo->exec($stmt);
        }

        $firstRun = rrbbRunMigrations($freshPdo, ['dry_run' => false]);
        rrbb_test_assert_equals($expectedVersions, $firstRun['applied'], 'Fresh MariaDB first run must apply 001..009');
        $secondRun = rrbbRunMigrations($freshPdo, ['dry_run' => false]);
        rrbb_test_assert_equals([], $secondRun['applied'], 'Fresh MariaDB second run must be idempotent');

        rrbb_test_assert(rrbbMysqlTableExists($freshPdo, 'weekly_pizza_votes'), 'Fresh MariaDB missing weekly_pizza_votes');
        rrbb_test_assert(rrbbMysqlTableExists($freshPdo, 'weekly_pizza_creatives'), 'Fresh MariaDB missing weekly_pizza_creatives');
        rrbb_test_assert(rrbbMysqlTableExists($freshPdo, 'carta_combos'), 'Fresh MariaDB missing carta_combos');
        rrbb_test_assert(rrbbMysqlColumnExists($freshPdo, 'menu_items', 'no_delivery'), 'Fresh MariaDB missing menu_items.no_delivery');
        rrbb_test_assert(rrbbMysqlColumnExists($freshPdo, 'menu_items', 'visible_from'), 'Fresh MariaDB missing menu_items.visible_from');
        rrbb_test_assert(rrbbMysqlColumnExists($freshPdo, 'menu_items', 'visible_until'), 'Fresh MariaDB missing menu_items.visible_until');
        rrbb_test_assert(rrbbMysqlColumnExists($freshPdo, 'menu_items', 'compare_at_price'), 'Fresh MariaDB missing menu_items.compare_at_price');
        rrbb_test_assert(rrbbMysqlColumnExists($freshPdo, 'menu_item_variants', 'compare_at_price'), 'Fresh MariaDB missing menu_item_variants.compare_at_price');
        rrbb_test_assert(rrbbMysqlColumnExists($freshPdo, 'store_orders', 'click_id'), 'Fresh MariaDB missing store_orders.click_id');
    } finally {
        $serverPdo->exec("DROP DATABASE IF EXISTS `{$tmpDbName}`");
    }
} catch (PDOException $e) {
    if (stripos($e->getMessage(), 'Access denied') === false && $e->getCode() !== '42000') {
        throw $e;
    }
}

// 3. Fresh isolated SQLite base-schema migration run (executes 001..009 cleanly regardless of MySQL grants)
if (in_array('sqlite', PDO::getAvailableDrivers(), true)) {
    $sq = new PDO('sqlite::memory:', null, null, [
        PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
    ]);
    $sq->exec('CREATE TABLE menu_items (id INTEGER PRIMARY KEY AUTOINCREMENT, name TEXT NOT NULL, image_url TEXT DEFAULT "")');
    $sq->exec('CREATE TABLE store_orders (id INTEGER PRIMARY KEY AUTOINCREMENT, reference TEXT NOT NULL UNIQUE, status TEXT NOT NULL DEFAULT "pending")');
    $sq->exec('CREATE TABLE site_settings (setting_key TEXT PRIMARY KEY, setting_value TEXT NOT NULL)');

    $sqRun1 = rrbbRunMigrations($sq, ['dry_run' => false]);
    rrbb_test_assert_equals($expectedVersions, $sqRun1['applied'], 'Fresh SQLite run must apply all 9 migrations');
    $sqRun2 = rrbbRunMigrations($sq, ['dry_run' => false]);
    rrbb_test_assert_equals([], $sqRun2['applied'], 'Fresh SQLite second run must be idempotent');
}

echo '02_migrations_test: OK (mariadb_idempotent=1' . ($freshMariaTested ? ', mariadb_fresh=1' : '') . ")\n";
