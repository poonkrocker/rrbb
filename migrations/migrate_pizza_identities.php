<?php
/**
 * migrations/migrate_pizza_identities.php — Runner CLI idempotente para asignar `pizza_id`
 *                                           inmutable en data/pizzas_semana_*.json y migrar
 *                                           claves legadas en la base de datos.
 *
 * Uso:
 *   php migrations/migrate_pizza_identities.php --dry-run
 *   php migrations/migrate_pizza_identities.php --apply-json
 *   php migrations/migrate_pizza_identities.php --json-only --apply-json
 */

declare(strict_types=1);

require_once dirname(__DIR__) . '/db_connect.php';
require_once dirname(__DIR__) . '/_archivo_identity_migration.php';

$dryRun    = in_array('--dry-run', $argv, true);
$applyJson = in_array('--apply-json', $argv, true);
$jsonOnly  = in_array('--json-only', $argv, true);

$report = rrbbMigratePizzaIdentities($pdo, [
    'dry_run'      => $dryRun,
    'migrate_json' => $applyJson,
    'migrate_db'   => !$jsonOnly,
    'data_dir'     => dirname(__DIR__) . '/data',
]);

echo json_encode($report, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE) . "\n";
