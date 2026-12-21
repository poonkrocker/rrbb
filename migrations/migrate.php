<?php
/**
 * migrations/migrate.php — Ejecutor versionado e idempotente de migraciones SQL.
 *
 * Uso CLI:
 *   php migrations/migrate.php status
 *   php migrations/migrate.php up
 *   php migrations/migrate.php up --dry-run
 *
 * Uso programático:
 *   require_once __DIR__ . '/migrations/migrate.php';
 *   $report = rrbbRunMigrations($pdo);
 */

declare(strict_types=1);

if (!function_exists('rrbbSplitSqlStatements')) {
    function rrbbSplitSqlStatements(string $sql): array {
        $lines = preg_split('/\R/', $sql) ?: [];
        $clean = [];
        foreach ($lines as $line) {
            if (preg_match('/^\s*--/', $line)) {
                continue;
            }
            $clean[] = $line;
        }
        $joined = implode("\n", $clean);
        $parts  = array_filter(array_map('trim', explode(';', $joined)), static fn(string $s): bool => $s !== '');
        return array_values($parts);
    }
}

if (!function_exists('rrbbMysqlTableExists')) {
    function rrbbMysqlTableExists(PDO $pdo, string $table): bool {
        $st = $pdo->prepare("
            SELECT COUNT(*)
            FROM INFORMATION_SCHEMA.TABLES
            WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ?
        ");
        $st->execute([$table]);
        return (int)$st->fetchColumn() > 0;
    }
}

if (!function_exists('rrbbMysqlColumnExists')) {
    function rrbbMysqlColumnExists(PDO $pdo, string $table, string $column): bool {
        $st = $pdo->prepare("
            SELECT COUNT(*)
            FROM INFORMATION_SCHEMA.COLUMNS
            WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND COLUMN_NAME = ?
        ");
        $st->execute([$table, $column]);
        return (int)$st->fetchColumn() > 0;
    }
}

if (!function_exists('rrbbMysqlIndexExists')) {
    function rrbbMysqlIndexExists(PDO $pdo, string $table, string $indexName, array $expectedCols = []): bool {
        $st = $pdo->prepare("
            SELECT COUNT(*)
            FROM INFORMATION_SCHEMA.STATISTICS
            WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND INDEX_NAME = ?
        ");
        $st->execute([$table, $indexName]);
        if ((int)$st->fetchColumn() > 0) {
            return true;
        }
        if (!empty($expectedCols)) {
            $stCols = $pdo->prepare("
                SELECT INDEX_NAME, GROUP_CONCAT(COLUMN_NAME ORDER BY SEQ_IN_INDEX SEPARATOR ',') AS cols
                FROM INFORMATION_SCHEMA.STATISTICS
                WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ?
                GROUP BY INDEX_NAME
            ");
            $stCols->execute([$table]);
            $wanted = strtolower(implode(',', $expectedCols));
            foreach ($stCols->fetchAll(PDO::FETCH_ASSOC) as $row) {
                if (strtolower((string)$row['cols']) === $wanted) {
                    return true;
                }
            }
        }
        return false;
    }
}

if (!function_exists('rrbbEnsureMigrationsTable')) {
    function rrbbEnsureMigrationsTable(PDO $pdo): void {
        $driver = strtolower((string)$pdo->getAttribute(PDO::ATTR_DRIVER_NAME));
        if ($driver === 'sqlite') {
            $pdo->exec("
                CREATE TABLE IF NOT EXISTS schema_migrations (
                    version VARCHAR(120) PRIMARY KEY,
                    applied_at DATETIME NOT NULL,
                    checksum CHAR(64) NOT NULL
                )
            ");
            return;
        }

        $pdo->exec("
            CREATE TABLE IF NOT EXISTS schema_migrations (
                version VARCHAR(120) PRIMARY KEY,
                applied_at DATETIME NOT NULL,
                checksum CHAR(64) NOT NULL
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
        ");
    }
}

if (!function_exists('rrbbApplyPostMigrationChecks')) {
    function rrbbApplyPostMigrationChecks(PDO $pdo, string $version, bool $dryRun): array {
        $driver  = strtolower((string)$pdo->getAttribute(PDO::ATTR_DRIVER_NAME));
        $actions = [];

        if ($driver === 'sqlite') {
            if ($version === '003_ensure_editor_seo_and_settings') {
                $tbl = $pdo->query("SELECT name FROM sqlite_master WHERE type='table' AND name='menu_items'")->fetchColumn();
                if ($tbl) {
                    $cols = array_column($pdo->query("PRAGMA table_info(menu_items)")->fetchAll(PDO::FETCH_ASSOC), 'name');
                    if (!in_array('image_alt', $cols, true)) {
                        $actions[] = 'ALTER TABLE menu_items ADD COLUMN image_alt VARCHAR(220) NULL DEFAULT NULL';
                        if (!$dryRun) {
                            $pdo->exec("ALTER TABLE menu_items ADD COLUMN image_alt VARCHAR(220) NULL DEFAULT NULL");
                        }
                    }
                }
            } elseif ($version === '004_add_store_orders_attribution') {
                $tbl = $pdo->query("SELECT name FROM sqlite_master WHERE type='table' AND name='store_orders'")->fetchColumn();
                if ($tbl) {
                    $cols = array_column($pdo->query("PRAGMA table_info(store_orders)")->fetchAll(PDO::FETCH_ASSOC), 'name');
                    $addCols = [
                        'mp_status_detail' => 'VARCHAR(64) NULL',
                        'session_id'       => 'VARCHAR(40) NULL',
                        'utm_source'       => 'VARCHAR(64) NULL',
                        'utm_medium'       => 'VARCHAR(64) NULL',
                        'utm_campaign'     => 'VARCHAR(96) NULL',
                        'click_id'         => 'VARCHAR(120) NULL',
                    ];
                    foreach ($addCols as $col => $def) {
                        if (!in_array($col, $cols, true)) {
                            $sql = "ALTER TABLE store_orders ADD COLUMN {$col} {$def}";
                            $actions[] = $sql;
                            if (!$dryRun) {
                                $pdo->exec($sql);
                            }
                        }
                    }
                }
            } elseif ($version === '005_add_menu_item_no_delivery') {
                $tbl = $pdo->query("SELECT name FROM sqlite_master WHERE type='table' AND name='menu_items'")->fetchColumn();
                if ($tbl) {
                    $cols = array_column($pdo->query("PRAGMA table_info(menu_items)")->fetchAll(PDO::FETCH_ASSOC), 'name');
                    if (!in_array('no_delivery', $cols, true)) {
                        $actions[] = 'ALTER TABLE menu_items ADD COLUMN no_delivery INTEGER NOT NULL DEFAULT 0';
                        if (!$dryRun) {
                            $pdo->exec("ALTER TABLE menu_items ADD COLUMN no_delivery INTEGER NOT NULL DEFAULT 0");
                        }
                    }
                }
            } elseif ($version === '006_migrate_pizza_identities') {
                require_once dirname(__DIR__) . '/_archivo_identity_migration.php';
                $idRep = rrbbMigratePizzaIdentities($pdo, [
                    'dry_run'      => $dryRun,
                    'migrate_json' => false,
                    'migrate_db'   => true,
                    'data_dir'     => dirname(__DIR__) . '/data',
                ]);
                $actions[] = 'rrbbMigratePizzaIdentities(' . json_encode($idRep, JSON_UNESCAPED_UNICODE) . ')';
            } elseif ($version === '008_add_menu_item_visible_dates') {
                $tbl = $pdo->query("SELECT name FROM sqlite_master WHERE type='table' AND name='menu_items'")->fetchColumn();
                if ($tbl) {
                    $cols = array_column($pdo->query("PRAGMA table_info(menu_items)")->fetchAll(PDO::FETCH_ASSOC), 'name');
                    if (!in_array('visible_from', $cols, true)) {
                        $sql = 'ALTER TABLE menu_items ADD COLUMN visible_from TEXT NULL DEFAULT NULL';
                        $actions[] = $sql;
                        if (!$dryRun) {
                            $pdo->exec($sql);
                        }
                    }
                    if (!in_array('visible_until', $cols, true)) {
                        $sql = 'ALTER TABLE menu_items ADD COLUMN visible_until TEXT NULL DEFAULT NULL';
                        $actions[] = $sql;
                        if (!$dryRun) {
                            $pdo->exec($sql);
                        }
                    }
                }
            } elseif ($version === '009_add_menu_item_compare_price') {
                $tblItems = $pdo->query("SELECT name FROM sqlite_master WHERE type='table' AND name='menu_items'")->fetchColumn();
                if ($tblItems) {
                    $cols = array_column($pdo->query("PRAGMA table_info(menu_items)")->fetchAll(PDO::FETCH_ASSOC), 'name');
                    if (!in_array('compare_at_price', $cols, true)) {
                        $sql = 'ALTER TABLE menu_items ADD COLUMN compare_at_price REAL NULL DEFAULT NULL';
                        $actions[] = $sql;
                        if (!$dryRun) {
                            $pdo->exec($sql);
                        }
                    }
                }
                $tblVars = $pdo->query("SELECT name FROM sqlite_master WHERE type='table' AND name='menu_item_variants'")->fetchColumn();
                if ($tblVars) {
                    $cols = array_column($pdo->query("PRAGMA table_info(menu_item_variants)")->fetchAll(PDO::FETCH_ASSOC), 'name');
                    if (!in_array('compare_at_price', $cols, true)) {
                        $sql = 'ALTER TABLE menu_item_variants ADD COLUMN compare_at_price REAL NULL DEFAULT NULL';
                        $actions[] = $sql;
                        if (!$dryRun) {
                            $pdo->exec($sql);
                        }
                    }
                }
            }
            return $actions;
        }

        if ($version === '001_create_weekly_pizza_votes' && rrbbMysqlTableExists($pdo, 'weekly_pizza_votes')) {
            $indexes = [
                'idx_pizza_key'     => ['cols' => ['pizza_key'], 'sql' => 'ALTER TABLE weekly_pizza_votes ADD INDEX idx_pizza_key (pizza_key)'],
                'idx_pizza_ip'      => ['cols' => ['pizza_key', 'ip_hash'], 'sql' => 'ALTER TABLE weekly_pizza_votes ADD INDEX idx_pizza_ip (pizza_key, ip_hash)'],
                'idx_ip_created'    => ['cols' => ['ip_hash', 'created_at'], 'sql' => 'ALTER TABLE weekly_pizza_votes ADD INDEX idx_ip_created (ip_hash, created_at)'],
                'idx_voter_created' => ['cols' => ['voter_hash', 'created_at'], 'sql' => 'ALTER TABLE weekly_pizza_votes ADD INDEX idx_voter_created (voter_hash, created_at)'],
            ];
            foreach ($indexes as $idxName => $info) {
                if (!rrbbMysqlIndexExists($pdo, 'weekly_pizza_votes', $idxName, $info['cols'])) {
                    $actions[] = $info['sql'];
                    if (!$dryRun) {
                        $pdo->exec($info['sql']);
                    }
                }
            }
        } elseif ($version === '002_create_weekly_pizza_creatives' && rrbbMysqlTableExists($pdo, 'weekly_pizza_creatives')) {
            $indexes = [
                'idx_wpc_entry_key'    => ['cols' => ['entry_key'], 'sql' => 'ALTER TABLE weekly_pizza_creatives ADD INDEX idx_wpc_entry_key (entry_key)'],
                'idx_wpc_year_week'    => ['cols' => ['source_year', 'source_week_start'], 'sql' => 'ALTER TABLE weekly_pizza_creatives ADD INDEX idx_wpc_year_week (source_year, source_week_start)'],
                'idx_wpc_source_photo' => ['cols' => ['source_photo_path'], 'sql' => 'ALTER TABLE weekly_pizza_creatives ADD INDEX idx_wpc_source_photo (source_photo_path(191))'],
            ];
            foreach ($indexes as $idxName => $info) {
                if (!rrbbMysqlIndexExists($pdo, 'weekly_pizza_creatives', $idxName, $info['cols'])) {
                    $actions[] = $info['sql'];
                    if (!$dryRun) {
                        $pdo->exec($info['sql']);
                    }
                }
            }
        } elseif ($version === '003_ensure_editor_seo_and_settings') {
            if (rrbbMysqlTableExists($pdo, 'menu_items') && !rrbbMysqlColumnExists($pdo, 'menu_items', 'image_alt')) {
                $sql = "ALTER TABLE menu_items ADD COLUMN image_alt VARCHAR(220) NULL DEFAULT NULL AFTER image_url";
                $actions[] = $sql;
                if (!$dryRun) {
                    $pdo->exec($sql);
                }
            }
        } elseif ($version === '004_add_store_orders_attribution' && rrbbMysqlTableExists($pdo, 'store_orders')) {
            $addCols = [
                'mp_status_detail' => 'ALTER TABLE store_orders ADD COLUMN mp_status_detail VARCHAR(64) NULL AFTER mp_payment_id',
                'session_id'       => 'ALTER TABLE store_orders ADD COLUMN session_id VARCHAR(40) NULL AFTER stock_deducted',
                'utm_source'       => 'ALTER TABLE store_orders ADD COLUMN utm_source VARCHAR(64) NULL AFTER session_id',
                'utm_medium'       => 'ALTER TABLE store_orders ADD COLUMN utm_medium VARCHAR(64) NULL AFTER utm_source',
                'utm_campaign'     => 'ALTER TABLE store_orders ADD COLUMN utm_campaign VARCHAR(96) NULL AFTER utm_medium',
                'click_id'         => 'ALTER TABLE store_orders ADD COLUMN click_id VARCHAR(120) NULL AFTER utm_campaign',
            ];
            foreach ($addCols as $col => $sql) {
                if (!rrbbMysqlColumnExists($pdo, 'store_orders', $col)) {
                    $actions[] = $sql;
                    if (!$dryRun) {
                        $pdo->exec($sql);
                    }
                }
            }
            if (!rrbbMysqlIndexExists($pdo, 'store_orders', 'idx_session_id', ['session_id'])) {
                $sql = 'ALTER TABLE store_orders ADD INDEX idx_session_id (session_id)';
                $actions[] = $sql;
                if (!$dryRun) {
                    $pdo->exec($sql);
                }
            }
        } elseif ($version === '005_add_menu_item_no_delivery') {
            if (rrbbMysqlTableExists($pdo, 'menu_items') && !rrbbMysqlColumnExists($pdo, 'menu_items', 'no_delivery')) {
                $sql = "ALTER TABLE menu_items ADD COLUMN no_delivery TINYINT(1) NOT NULL DEFAULT 0 AFTER is_secret_menu";
                $actions[] = $sql;
                if (!$dryRun) {
                    $pdo->exec($sql);
                }
            }
        } elseif ($version === '006_migrate_pizza_identities') {
            require_once dirname(__DIR__) . '/_archivo_identity_migration.php';
            $idRep = rrbbMigratePizzaIdentities($pdo, [
                'dry_run'      => $dryRun,
                'migrate_json' => false,
                'migrate_db'   => true,
                'data_dir'     => dirname(__DIR__) . '/data',
            ]);
            $actions[] = 'rrbbMigratePizzaIdentities(' . json_encode($idRep, JSON_UNESCAPED_UNICODE) . ')';
        } elseif ($version === '008_add_menu_item_visible_dates') {
            if (rrbbMysqlTableExists($pdo, 'menu_items')) {
                if (!rrbbMysqlColumnExists($pdo, 'menu_items', 'visible_from')) {
                    $sql = 'ALTER TABLE menu_items ADD COLUMN visible_from DATE NULL DEFAULT NULL AFTER visible_days';
                    $actions[] = $sql;
                    if (!$dryRun) {
                        $pdo->exec($sql);
                    }
                }
                if (!rrbbMysqlColumnExists($pdo, 'menu_items', 'visible_until')) {
                    $sql = 'ALTER TABLE menu_items ADD COLUMN visible_until DATE NULL DEFAULT NULL AFTER visible_from';
                    $actions[] = $sql;
                    if (!$dryRun) {
                        $pdo->exec($sql);
                    }
                }
            }
        } elseif ($version === '009_add_menu_item_compare_price') {
            if (rrbbMysqlTableExists($pdo, 'menu_items') && !rrbbMysqlColumnExists($pdo, 'menu_items', 'compare_at_price')) {
                $sql = 'ALTER TABLE menu_items ADD COLUMN compare_at_price DECIMAL(10,2) NULL DEFAULT NULL AFTER price';
                $actions[] = $sql;
                if (!$dryRun) {
                    $pdo->exec($sql);
                }
            }
            if (rrbbMysqlTableExists($pdo, 'menu_item_variants') && !rrbbMysqlColumnExists($pdo, 'menu_item_variants', 'compare_at_price')) {
                $sql = 'ALTER TABLE menu_item_variants ADD COLUMN compare_at_price DECIMAL(10,2) NULL DEFAULT NULL AFTER price';
                $actions[] = $sql;
                if (!$dryRun) {
                    $pdo->exec($sql);
                }
            }
        }

        return $actions;
    }
}

if (!function_exists('rrbbTranslateSqlForSqlite')) {
    function rrbbTranslateSqlForSqlite(string $stmt): string {
        $s = $stmt;
        if (stripos($s, 'INSERT IGNORE INTO ') === 0) {
            $s = 'INSERT OR IGNORE INTO ' . substr($s, strlen('INSERT IGNORE INTO '));
        }
        $s = preg_replace('/\bBIGINT\s+AUTO_INCREMENT\s+PRIMARY\s+KEY\b/i', 'INTEGER PRIMARY KEY AUTOINCREMENT', $s) ?? $s;
        $s = preg_replace('/\bINT\s+AUTO_INCREMENT\s+PRIMARY\s+KEY\b/i', 'INTEGER PRIMARY KEY AUTOINCREMENT', $s) ?? $s;
        $s = preg_replace('/\bTINYINT\s+UNSIGNED\b/i', 'INTEGER', $s) ?? $s;
        $s = preg_replace('/\bTINYINT\(1\)\b/i', 'INTEGER', $s) ?? $s;
        $s = preg_replace('/\bLONGTEXT\b/i', 'TEXT', $s) ?? $s;
        $s = preg_replace('/\bON\s+UPDATE\s+CURRENT_TIMESTAMP\b/i', '', $s) ?? $s;
        $s = preg_replace('/\)\s*ENGINE\s*=\s*InnoDB[^;]*/i', ')', $s) ?? $s;
        $s = preg_replace('/,\s*(?:UNIQUE\s+)?(?:KEY|INDEX)\s+[a-zA-Z0-9_]+\s*\((?:[^()]|\([^)]*\))+\)/i', '', $s) ?? $s;
        return trim($s);
    }
}

if (!function_exists('rrbbListMigrationFiles')) {
    function rrbbListMigrationFiles(?string $dir = null): array {
        $base  = $dir ?? __DIR__;
        $files = glob($base . '/[0-9][0-9][0-9]_*.sql') ?: [];
        sort($files, SORT_STRING);
        $out = [];
        foreach ($files as $f) {
            $ver = basename($f, '.sql');
            $out[$ver] = $f;
        }
        return $out;
    }
}

if (!function_exists('rrbbGetAppliedMigrations')) {
    function rrbbGetAppliedMigrations(PDO $pdo): array {
        rrbbEnsureMigrationsTable($pdo);
        $rows = $pdo->query("SELECT version, applied_at, checksum FROM schema_migrations ORDER BY version ASC")->fetchAll(PDO::FETCH_ASSOC);
        $map  = [];
        foreach ($rows as $r) {
            $map[(string)$r['version']] = $r;
        }
        return $map;
    }
}

if (!function_exists('rrbbRunMigrations')) {
    function rrbbRunMigrations(PDO $pdo, array $opts = []): array {
        $dir     = (string)($opts['dir'] ?? __DIR__);
        $dryRun  = !empty($opts['dry_run']);
        $driver  = strtolower((string)$pdo->getAttribute(PDO::ATTR_DRIVER_NAME));
        $files   = rrbbListMigrationFiles($dir);
        $applied = $dryRun ? [] : rrbbGetAppliedMigrations($pdo);
        if ($dryRun) {
            try {
                $applied = rrbbGetAppliedMigrations($pdo);
            } catch (Throwable $e) {
                $applied = [];
            }
        }

        $executed = [];
        $skipped  = [];
        $extra    = [];

        foreach ($files as $version => $path) {
            $rawSql   = (string)file_get_contents($path);
            $checksum = hash('sha256', $rawSql);

            if (isset($applied[$version])) {
                $skipped[] = $version;
                continue;
            }

            $stmts = rrbbSplitSqlStatements($rawSql);
            foreach ($stmts as $stmt) {
                $sql = ($driver === 'sqlite') ? rrbbTranslateSqlForSqlite($stmt) : $stmt;
                if ($sql === '') continue;
                if (!$dryRun) {
                    if (preg_match('/^(?:SELECT|SHOW|PRAGMA)\b/i', ltrim($sql))) {
                        $pdo->query($sql)->fetchAll(PDO::FETCH_ASSOC);
                    } else {
                        $pdo->exec($sql);
                    }
                }
            }

            $postActions = rrbbApplyPostMigrationChecks($pdo, $version, $dryRun);
            if (!empty($postActions)) {
                $extra[$version] = $postActions;
            }

            if (!$dryRun) {
                $nowStr = (new DateTimeImmutable('now', new DateTimeZone('America/Argentina/Cordoba')))->format('Y-m-d H:i:s');
                $ins = $pdo->prepare("INSERT INTO schema_migrations (version, applied_at, checksum) VALUES (?, ?, ?)");
                $ins->execute([$version, $nowStr, $checksum]);
            }

            $executed[] = $version;
        }

        return [
            'ok'       => true,
            'dry_run'  => $dryRun,
            'applied'  => $executed,
            'skipped'  => $skipped,
            'extra'    => $extra,
            'total'    => count($files),
        ];
    }
}

if (PHP_SAPI === 'cli' && realpath((string)($_SERVER['SCRIPT_FILENAME'] ?? '')) === __FILE__) {
    require_once dirname(__DIR__) . '/db_connect.php';
    $cmd    = $argv[1] ?? 'status';
    $dryRun = in_array('--dry-run', $argv, true);

    if ($cmd === 'status') {
        $files   = rrbbListMigrationFiles(__DIR__);
        $applied = [];
        try {
            $applied = rrbbGetAppliedMigrations($pdo);
        } catch (Throwable $e) {
            $applied = [];
        }
        foreach ($files as $ver => $p) {
            $st = isset($applied[$ver]) ? ('APPLIED (' . $applied[$ver]['applied_at'] . ')') : 'PENDING';
            echo "{$ver}: {$st}\n";
        }
        exit(0);
    }

    if ($cmd === 'up') {
        $res = rrbbRunMigrations($pdo, ['dry_run' => $dryRun]);
        echo json_encode($res, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE) . "\n";
        exit(0);
    }

    fwrite(STDERR, "Uso: php migrations/migrate.php [status|up] [--dry-run]\n");
    exit(1);
}
