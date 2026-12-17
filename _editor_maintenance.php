<?php
/**
 * _editor_maintenance.php — Diagnóstico y limpieza administrativa explícita de
 *                           registros huérfanos (variantes/subproductos) con auditoría.
 *
 * Nunca se ejecuta automáticamente al abrir el editor; requiere revisión previa,
 * confirmación explícita, verificación CSRF y registro en bitácora.
 */

declare(strict_types=1);

if (!function_exists('rrbbInspectMenuForeignKeys')) {
    function rrbbInspectMenuForeignKeys(PDO $pdo): array {
        $driver = strtolower((string)$pdo->getAttribute(PDO::ATTR_DRIVER_NAME));
        $fks = [
            'menu_item_variants'    => [],
            'menu_item_subproducts' => [],
        ];

        try {
            if ($driver === 'sqlite') {
                foreach (array_keys($fks) as $tbl) {
                    $exists = $pdo->query("SELECT name FROM sqlite_master WHERE type='table' AND name='{$tbl}'")->fetchColumn();
                    if (!$exists) continue;
                    foreach ($pdo->query("PRAGMA foreign_key_list({$tbl})")->fetchAll(PDO::FETCH_ASSOC) as $row) {
                        $fks[$tbl][] = [
                            'column'     => (string)($row['from'] ?? ''),
                            'ref_table'  => (string)($row['table'] ?? ''),
                            'ref_column' => (string)($row['to'] ?? ''),
                            'on_delete'  => (string)($row['on_delete'] ?? ''),
                        ];
                    }
                }
                return $fks;
            }

            $st = $pdo->prepare("
                SELECT k.TABLE_NAME, k.COLUMN_NAME, k.REFERENCED_TABLE_NAME, k.REFERENCED_COLUMN_NAME,
                       rc.DELETE_RULE
                FROM INFORMATION_SCHEMA.KEY_COLUMN_USAGE k
                LEFT JOIN INFORMATION_SCHEMA.REFERENTIAL_CONSTRAINTS rc
                  ON rc.CONSTRAINT_SCHEMA = k.CONSTRAINT_SCHEMA
                 AND rc.CONSTRAINT_NAME = k.CONSTRAINT_NAME
                 AND rc.TABLE_NAME = k.TABLE_NAME
                WHERE k.TABLE_SCHEMA = DATABASE()
                  AND k.TABLE_NAME IN ('menu_item_variants', 'menu_item_subproducts')
                  AND k.REFERENCED_TABLE_NAME IS NOT NULL
                ORDER BY k.TABLE_NAME, k.COLUMN_NAME
            ");
            $st->execute();
            foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $row) {
                $tbl = (string)$row['TABLE_NAME'];
                $fks[$tbl][] = [
                    'column'     => (string)$row['COLUMN_NAME'],
                    'ref_table'  => (string)$row['REFERENCED_TABLE_NAME'],
                    'ref_column' => (string)$row['REFERENCED_COLUMN_NAME'],
                    'on_delete'  => (string)($row['DELETE_RULE'] ?? ''),
                ];
            }
        } catch (Throwable $e) {
            error_log('rrbbInspectMenuForeignKeys: ' . $e->getMessage());
        }

        return $fks;
    }
}

if (!function_exists('rrbbDiagnoseOrphanMenuRecords')) {
    function rrbbDiagnoseOrphanMenuRecords(PDO $pdo): array {
        $variants    = [];
        $subproducts = [];
        $tablesFound = ['variants' => false, 'subproducts' => false];

        try {
            $st = $pdo->query("
                SELECT v.id, v.item_id, v.name, v.price
                FROM menu_item_variants v
                LEFT JOIN menu_items m ON v.item_id = m.id
                WHERE m.id IS NULL
                ORDER BY v.id ASC
            ");
            $tablesFound['variants'] = true;
            foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $r) {
                $variants[] = [
                    'id'      => (int)$r['id'],
                    'item_id' => (int)$r['item_id'],
                    'name'    => (string)($r['name'] ?? ''),
                    'price'   => (float)($r['price'] ?? 0),
                ];
            }
        } catch (Throwable $e) {
            $tablesFound['variants'] = false;
        }

        try {
            $st = $pdo->query("
                SELECT s.id, s.parent_item_id, s.sub_item_id,
                       (mp.id IS NULL) AS missing_parent,
                       (ms.id IS NULL) AS missing_sub
                FROM menu_item_subproducts s
                LEFT JOIN menu_items mp ON s.parent_item_id = mp.id
                LEFT JOIN menu_items ms ON s.sub_item_id = ms.id
                WHERE mp.id IS NULL OR ms.id IS NULL
                ORDER BY s.id ASC
            ");
            $tablesFound['subproducts'] = true;
            foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $r) {
                $subproducts[] = [
                    'id'             => (int)$r['id'],
                    'parent_item_id' => (int)$r['parent_item_id'],
                    'sub_item_id'    => (int)$r['sub_item_id'],
                    'missing_parent' => !empty($r['missing_parent']),
                    'missing_sub'    => !empty($r['missing_sub']),
                ];
            }
        } catch (Throwable $e) {
            $tablesFound['subproducts'] = false;
        }

        $vIds = array_map(static fn(array $r): int => $r['id'], $variants);
        $sIds = array_map(static fn(array $r): int => $r['id'], $subproducts);
        sort($vIds);
        sort($sIds);

        $previewToken = hash('sha256', json_encode(['v' => $vIds, 's' => $sIds]));
        $fks          = rrbbInspectMenuForeignKeys($pdo);

        return [
            'tables'        => $tablesFound,
            'variants'      => $variants,
            'subproducts'   => $subproducts,
            'variant_ids'   => $vIds,
            'subproduct_ids'=> $sIds,
            'total_orphans' => count($variants) + count($subproducts),
            'foreign_keys'  => $fks,
            'preview_token' => $previewToken,
        ];
    }
}

if (!function_exists('rrbbGetMaintenanceAuditLog')) {
    function rrbbGetMaintenanceAuditLog(PDO $pdo): array {
        try {
            $st = $pdo->prepare("SELECT setting_value FROM site_settings WHERE setting_key = 'maintenance_audit_log' LIMIT 1");
            $st->execute();
            $raw = $st->fetchColumn();
            if ($raw === false || trim((string)$raw) === '') return [];
            $arr = json_decode((string)$raw, true);
            return is_array($arr) ? $arr : [];
        } catch (Throwable $e) {
            return [];
        }
    }
}

if (!function_exists('rrbbResolveCurrentAdminIdentity')) {
    function rrbbResolveCurrentAdminIdentity(PDO $pdo, array $session): array {
        $adminId = (int)($session['admin_id'] ?? 0);
        if ($adminId <= 0) {
            throw new RuntimeException('Sesión de administrador requerida.');
        }
        $st = $pdo->prepare("SELECT id, username FROM admins WHERE id = ? LIMIT 1");
        $st->execute([$adminId]);
        $row = $st->fetch(PDO::FETCH_ASSOC);
        if (!$row) {
            throw new RuntimeException('Administrador no autorizado o inexistente.');
        }
        return [
            'admin_id'       => (int)$row['id'],
            'admin_username' => (string)$row['username'],
        ];
    }
}

if (!function_exists('rrbbExecuteOrphanCleanup')) {
    function rrbbExecuteOrphanCleanup(PDO $pdo, array $adminInfo, string $confirmPhrase, string $previewToken): array {
        if (trim($confirmPhrase) !== 'ELIMINAR HUERFANOS') {
            throw new InvalidArgumentException('Escribí exactamente ELIMINAR HUERFANOS para confirmar la limpieza.');
        }

        $diag = rrbbDiagnoseOrphanMenuRecords($pdo);
        if ($diag['total_orphans'] === 0) {
            return [
                'deleted_variants'    => 0,
                'deleted_subproducts' => 0,
                'total_deleted'       => 0,
                'audit_entry'         => null,
            ];
        }

        if ($previewToken === '' || !hash_equals($diag['preview_token'], $previewToken)) {
            throw new RuntimeException('La lista de registros huérfanos cambió desde la vista previa. Revisá el diagnóstico nuevamente antes de eliminar.');
        }

        $deletedVar = 0;
        $deletedSub = 0;
        $tz         = new DateTimeZone('America/Argentina/Cordoba');
        $nowStr     = (new DateTimeImmutable('now', $tz))->format('Y-m-d H:i:s');

        $pdo->beginTransaction();
        try {
            if (!empty($diag['variant_ids'])) {
                $ph  = implode(',', array_fill(0, count($diag['variant_ids']), '?'));
                $del = $pdo->prepare("
                    DELETE FROM menu_item_variants
                    WHERE id IN ($ph)
                      AND item_id NOT IN (SELECT id FROM menu_items)
                ");
                $del->execute($diag['variant_ids']);
                $deletedVar = $del->rowCount();
            }

            if (!empty($diag['subproduct_ids'])) {
                $ph  = implode(',', array_fill(0, count($diag['subproduct_ids']), '?'));
                $del = $pdo->prepare("
                    DELETE FROM menu_item_subproducts
                    WHERE id IN ($ph)
                      AND (parent_item_id NOT IN (SELECT id FROM menu_items)
                           OR sub_item_id NOT IN (SELECT id FROM menu_items))
                ");
                $del->execute($diag['subproduct_ids']);
                $deletedSub = $del->rowCount();
            }

            $entry = [
                'ts'                  => $nowStr,
                'admin_id'            => (int)($adminInfo['admin_id'] ?? 0),
                'admin_username'      => (string)($adminInfo['admin_username'] ?? 'admin'),
                'deleted_variants'    => $deletedVar,
                'deleted_subproducts' => $deletedSub,
                'total_deleted'       => $deletedVar + $deletedSub,
                'variant_ids'         => $diag['variant_ids'],
                'subproduct_ids'      => $diag['subproduct_ids'],
            ];

            $log = rrbbGetMaintenanceAuditLog($pdo);
            array_unshift($log, $entry);
            $log = array_slice($log, 0, 50);
            $logJson = json_encode($log, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

            $driver = strtolower((string)$pdo->getAttribute(PDO::ATTR_DRIVER_NAME));
            if ($driver === 'sqlite') {
                $stLog = $pdo->prepare("
                    INSERT INTO site_settings (setting_key, setting_value) VALUES ('maintenance_audit_log', ?)
                    ON CONFLICT(setting_key) DO UPDATE SET setting_value = excluded.setting_value
                ");
            } else {
                $stLog = $pdo->prepare("
                    INSERT INTO site_settings (setting_key, setting_value) VALUES ('maintenance_audit_log', ?)
                    ON DUPLICATE KEY UPDATE setting_value = VALUES(setting_value), updated_at = CURRENT_TIMESTAMP
                ");
            }
            $stLog->execute([$logJson]);

            $pdo->commit();
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $e;
        }

        error_log(sprintf(
            'editor orphan cleanup: ts=%s user=%s(#%d) variants=%d subproducts=%d',
            $nowStr,
            (string)($adminInfo['admin_username'] ?? 'admin'),
            (int)($adminInfo['admin_id'] ?? 0),
            $deletedVar,
            $deletedSub
        ));

        return [
            'deleted_variants'    => $deletedVar,
            'deleted_subproducts' => $deletedSub,
            'total_deleted'       => $deletedVar + $deletedSub,
            'audit_entry'         => $entry,
        ];
    }
}
