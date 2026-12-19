<?php
/**
 * _archivo_identity_migration.php — Migración idempotente de claves legadas (YYYY-MM-DD_slug)
 *                                   hacia identidad histórica inmutable (`pizza_id`: pz_YYYY_<10hex>).
 *
 * Migra de forma segura e idempotente:
 *   1. Archivos data/pizzas_semana_*.json (opcional con migrate_json => true)
 *   2. site_settings['weekly_pizza_meta']
 *   3. weekly_pizza_votes.pizza_key (con deduplicación segura de restricciones únicas)
 *   4. weekly_pizza_creatives.entry_key
 *   5. site_settings['home_config'].semanales.pizza_keys
 *   6. site_settings['archivo_slug_redirects']
 */

declare(strict_types=1);

require_once __DIR__ . '/_seo_helpers.php';
require_once __DIR__ . '/_weekly_pizza_helpers.php';
require_once __DIR__ . '/_archivo_data.php';

if (!function_exists('rrbbMigratePizzaIdentities')) {
    function rrbbMigratePizzaIdentities(PDO $pdo, array $opts = []): array {
        $dryRun      = !empty($opts['dry_run']);
        $migrateJson = !empty($opts['migrate_json']);
        $migrateDb   = array_key_exists('migrate_db', $opts) ? !empty($opts['migrate_db']) : true;
        $dataDir     = rtrim((string)($opts['data_dir'] ?? (__DIR__ . '/data')), '/\\');
        $driver      = strtolower((string)$pdo->getAttribute(PDO::ATTR_DRIVER_NAME));

        $report = [
            'ok'                   => true,
            'dry_run'              => $dryRun,
            'json_files_updated'   => 0,
            'json_entries_updated' => 0,
            'meta_updated'         => 0,
            'votes_migrated'       => 0,
            'votes_deduped'        => 0,
            'creatives_migrated'   => 0,
            'home_keys_migrated'   => 0,
            'redirects_migrated'   => 0,
        ];

        $tableExists = static function (string $table) use ($pdo, $driver): bool {
            if ($driver === 'sqlite') {
                $st = $pdo->prepare("SELECT name FROM sqlite_master WHERE type='table' AND name = ?");
                $st->execute([$table]);
                return (bool)$st->fetchColumn();
            }
            $st = $pdo->prepare("
                SELECT COUNT(*)
                FROM INFORMATION_SCHEMA.TABLES
                WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ?
            ");
            $st->execute([$table]);
            return (int)$st->fetchColumn() > 0;
        };

        $getSetting = static function (string $key) use ($pdo, $tableExists): ?string {
            if (!$tableExists('site_settings')) return null;
            $st = $pdo->prepare("SELECT setting_value FROM site_settings WHERE setting_key = ? LIMIT 1");
            $st->execute([$key]);
            $val = $st->fetchColumn();
            return ($val === false) ? null : (string)$val;
        };

        $saveSetting = static function (string $key, string $value) use ($pdo, $driver, $dryRun): void {
            if ($dryRun) return;
            if ($driver === 'sqlite') {
                $st = $pdo->prepare("
                    INSERT INTO site_settings (setting_key, setting_value)
                    VALUES (?, ?)
                    ON CONFLICT(setting_key) DO UPDATE SET setting_value = excluded.setting_value
                ");
            } else {
                $st = $pdo->prepare("
                    INSERT INTO site_settings (setting_key, setting_value)
                    VALUES (?, ?)
                    ON DUPLICATE KEY UPDATE setting_value = VALUES(setting_value)
                ");
            }
            $st->execute([$key, $value]);
        };

        // Cargar nombres e IDs de menu_items si existe
        $dbNamesById = [];
        $dbIdByNorm  = [];
        if ($tableExists('menu_items')) {
            try {
                foreach ($pdo->query("SELECT id, name FROM menu_items")->fetchAll(PDO::FETCH_ASSOC) as $row) {
                    $id = (int)($row['id'] ?? 0);
                    $nm = trim((string)($row['name'] ?? ''));
                    if ($id > 0 && $nm !== '') {
                        $dbNamesById[$id] = $nm;
                        $nk = rrbbArchivoNormName($nm);
                        if ($nk !== '' && !isset($dbIdByNorm[$nk])) {
                            $dbIdByNorm[$nk] = $id;
                        }
                    }
                }
            } catch (Throwable $e) {}
        }

        $usedIds            = [];
        $legacyToCanonical  = [];
        $jsonByDbIdWeek     = [];
        $jsonByNormNameWeek = [];

        $jsonFiles = [];
        if (is_dir($dataDir)) {
            foreach (glob($dataDir . '/pizzas_semana_*.json') ?: [] as $fp) {
                if (preg_match('/^pizzas_semana_(\d{4})\.json$/', basename($fp), $m)) {
                    $yr = (int)$m[1];
                    if ($yr >= 2022 && $yr <= 2100) {
                        $jsonFiles[$yr] = $fp;
                    }
                }
            }
        }
        ksort($jsonFiles, SORT_NUMERIC);

        // Pre-registrar pizza_ids ya asignados para evitar colisiones
        foreach ($jsonFiles as $yr => $fp) {
            $dec  = json_decode((string)@file_get_contents($fp), true);
            $list = is_array($dec['pizzas_de_la_semana'] ?? null) ? $dec['pizzas_de_la_semana'] : [];
            foreach ($list as $entry) {
                if (!is_array($entry)) continue;
                $pid = strtolower(trim((string)($entry['pizza_id'] ?? '')));
                if ($pid !== '' && rrbbArchivoIsImmutablePizzaId($pid)) {
                    $usedIds[$pid] = true;
                }
            }
        }

        // 1. Procesar JSONs históricos
        foreach ($jsonFiles as $yr => $fp) {
            $raw     = (string)@file_get_contents($fp);
            $decoded = json_decode($raw, true);
            if (!is_array($decoded) || !is_array($decoded['pizzas_de_la_semana'] ?? null)) {
                continue;
            }
            $fileChanged = false;
            $newList     = [];

            foreach ($decoded['pizzas_de_la_semana'] as $entry) {
                if (!is_array($entry)) {
                    $newList[] = $entry;
                    continue;
                }
                $name      = trim((string)($entry['nombre'] ?? ''));
                $weekStart = trim((string)($entry['semana_inicio'] ?? ''));
                if ($name === '' || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $weekStart)) {
                    $newList[] = $entry;
                    continue;
                }

                $entryChanged = false;
                $curPid = strtolower(trim((string)($entry['pizza_id'] ?? '')));
                if ($curPid === '' || !rrbbArchivoIsImmutablePizzaId($curPid)) {
                    $curPid       = rrbbArchivoGeneratePizzaId($weekStart, $weekStart . '|' . rrbbArchivoNormName($name), $usedIds);
                    $entryChanged = true;
                }
                $usedIds[$curPid] = true;

                $legacyKeys = [];
                $rawLks     = is_array($entry['legacy_keys'] ?? null) ? $entry['legacy_keys'] : [];
                foreach ($rawLks as $rk) {
                    if (!is_string($rk) && !is_numeric($rk)) continue;
                    $lk = strtolower(trim((string)$rk));
                    if ($lk !== '' && $lk !== $curPid && !in_array($lk, $legacyKeys, true)) {
                        $legacyKeys[] = $lk;
                    }
                }
                $derivedLegacy = strtolower(rrbbArchivoBuildPizzaKey($weekStart, $name));
                if ($derivedLegacy !== '' && $derivedLegacy !== $curPid && !in_array($derivedLegacy, $legacyKeys, true)) {
                    $legacyKeys[] = $derivedLegacy;
                    $entryChanged = true;
                }
                if (!array_key_exists('legacy_keys', $entry) || $entry['legacy_keys'] !== $legacyKeys || ($entry['pizza_id'] ?? '') !== $curPid) {
                    $entryChanged = true;
                }

                $dbId = (int)($entry['db_id'] ?? 0);
                if ($dbId <= 0) {
                    $norm = rrbbArchivoNormName($name);
                    if ($norm !== '' && isset($dbIdByNorm[$norm])) {
                        $dbId = $dbIdByNorm[$norm];
                    }
                }
                if ($dbId > 0) {
                    $jsonByDbIdWeek[$dbId . '|' . $weekStart] = $curPid;
                    if (!empty($dbNamesById[$dbId])) {
                        $dbLegacy = strtolower(rrbbArchivoBuildPizzaKey($weekStart, $dbNamesById[$dbId]));
                        if ($dbLegacy !== '' && $dbLegacy !== $curPid) {
                            $legacyToCanonical[$dbLegacy] = $curPid;
                        }
                    }
                }
                $normName = rrbbArchivoNormName($name);
                if ($normName !== '') {
                    $jsonByNormNameWeek[$normName . '|' . $weekStart] = $curPid;
                }

                foreach ($legacyKeys as $lk) {
                    $legacyToCanonical[$lk] = $curPid;
                }

                if ($entryChanged) {
                    // Colocar pizza_id primero manteniendo intactos los campos históricos
                    $updatedEntry = ['pizza_id' => $curPid];
                    foreach ($entry as $ek => $ev) {
                        if ($ek === 'pizza_id' || $ek === 'legacy_keys') continue;
                        $updatedEntry[$ek] = $ev;
                    }
                    $updatedEntry['legacy_keys'] = $legacyKeys;
                    $entry                       = $updatedEntry;
                    $fileChanged                 = true;
                    $report['json_entries_updated']++;
                }

                $newList[] = $entry;
            }

            if ($fileChanged && $migrateJson) {
                $decoded['pizzas_de_la_semana'] = $newList;
                $encoded = json_encode($decoded, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) . "\n";
                if (!$dryRun) {
                    $tmpPath = $fp . '.tmp.' . bin2hex(random_bytes(4));
                    if (@file_put_contents($tmpPath, $encoded, LOCK_EX) === false) {
                        throw new RuntimeException("No se pudo escribir archivo temporal de migración para {$fp}");
                    }
                    if (!@rename($tmpPath, $fp)) {
                        @unlink($tmpPath);
                        throw new RuntimeException("No se pudo reemplazar {$fp}");
                    }
                }
                $report['json_files_updated']++;
            }
        }

        if (!$migrateDb) {
            return $report;
        }

        // 2. Migrar site_settings['weekly_pizza_meta']
        $rawMeta = $getSetting('weekly_pizza_meta');
        if ($rawMeta !== null) {
            $meta = json_decode($rawMeta, true);
            if (is_array($meta)) {
                $metaChanged = false;
                foreach ($meta as $idStr => &$mRow) {
                    if (!is_array($mRow)) continue;
                    $iid = (int)$idStr;
                    $thu = trim((string)($mRow['week_start'] ?? ''));
                    if ($iid <= 0 || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $thu)) continue;

                    $curPid = strtolower(trim((string)($mRow['pizza_id'] ?? '')));
                    $dbName = $dbNamesById[$iid] ?? '';
                    $normDb = $dbName !== '' ? rrbbArchivoNormName($dbName) : '';

                    if ($curPid === '' || !rrbbArchivoIsImmutablePizzaId($curPid)) {
                        if (isset($jsonByDbIdWeek[$iid . '|' . $thu])) {
                            $curPid = $jsonByDbIdWeek[$iid . '|' . $thu];
                        } elseif ($normDb !== '' && isset($jsonByNormNameWeek[$normDb . '|' . $thu])) {
                            $curPid = $jsonByNormNameWeek[$normDb . '|' . $thu];
                        } else {
                            $curPid = rrbbArchivoGeneratePizzaId($thu, 'db|' . $iid . '|' . $thu, $usedIds);
                        }
                        $mRow['pizza_id'] = $curPid;
                        $metaChanged      = true;
                        $report['meta_updated']++;
                    }
                    $usedIds[$curPid] = true;

                    $mLeg = is_array($mRow['legacy_keys'] ?? null) ? $mRow['legacy_keys'] : [];
                    if ($dbName !== '') {
                        $dlk = strtolower(rrbbArchivoBuildPizzaKey($thu, $dbName));
                        if ($dlk !== '' && $dlk !== $curPid) {
                            $legacyToCanonical[$dlk] = $curPid;
                            if (!in_array($dlk, $mLeg, true)) {
                                $mLeg[]           = $dlk;
                                $mRow['legacy_keys'] = $mLeg;
                                $metaChanged      = true;
                            }
                        }
                    }
                    foreach ($mLeg as $rk) {
                        $lk = strtolower(trim((string)$rk));
                        if ($lk !== '' && $lk !== $curPid) {
                            $legacyToCanonical[$lk] = $curPid;
                        }
                    }
                }
                unset($mRow);
                if ($metaChanged) {
                    $saveSetting('weekly_pizza_meta', (string)json_encode($meta, JSON_UNESCAPED_UNICODE));
                }
            }
        }

        // 3. Migrar weekly_pizza_votes.pizza_key (preservando votos y evitando violación UNIQUE)
        if ($tableExists('weekly_pizza_votes') && !empty($legacyToCanonical)) {
            $rows = $pdo->query("SELECT id, pizza_key, voter_hash, ip_ua_hash FROM weekly_pizza_votes ORDER BY id ASC")->fetchAll(PDO::FETCH_ASSOC);
            $toProcess = [];
            foreach ($rows as $vr) {
                $curKey = strtolower(trim((string)($vr['pizza_key'] ?? '')));
                if ($curKey !== '' && isset($legacyToCanonical[$curKey]) && $legacyToCanonical[$curKey] !== $curKey) {
                    $toProcess[] = [
                        'id'         => (int)$vr['id'],
                        'target_key' => $legacyToCanonical[$curKey],
                        'voter_hash' => (string)$vr['voter_hash'],
                        'ip_ua_hash' => (string)$vr['ip_ua_hash'],
                    ];
                }
            }
            if (!empty($toProcess)) {
                if (!$dryRun) {
                    $pdo->beginTransaction();
                    try {
                        $chkDup = $pdo->prepare("
                            SELECT id
                            FROM weekly_pizza_votes
                            WHERE pizza_key = ? AND (voter_hash = ? OR ip_ua_hash = ?)
                            LIMIT 1
                        ");
                        $updVote = $pdo->prepare("UPDATE weekly_pizza_votes SET pizza_key = ? WHERE id = ?");
                        $delVote = $pdo->prepare("DELETE FROM weekly_pizza_votes WHERE id = ?");
                        foreach ($toProcess as $item) {
                            $chkDup->execute([$item['target_key'], $item['voter_hash'], $item['ip_ua_hash']]);
                            $existingTargetId = $chkDup->fetchColumn();
                            if ($existingTargetId !== false) {
                                $delVote->execute([$item['id']]);
                                $report['votes_deduped']++;
                            } else {
                                $updVote->execute([$item['target_key'], $item['id']]);
                                $report['votes_migrated']++;
                            }
                        }
                        $pdo->commit();
                    } catch (Throwable $e) {
                        if ($pdo->inTransaction()) $pdo->rollBack();
                        throw $e;
                    }
                } else {
                    $report['votes_migrated'] = count($toProcess);
                }
            }
        }

        // 4. Migrar weekly_pizza_creatives.entry_key
        if ($tableExists('weekly_pizza_creatives') && !empty($legacyToCanonical)) {
            $cRows = $pdo->query("SELECT id, entry_key FROM weekly_pizza_creatives ORDER BY id ASC")->fetchAll(PDO::FETCH_ASSOC);
            $cUpdate = [];
            foreach ($cRows as $cr) {
                $curKey = strtolower(trim((string)($cr['entry_key'] ?? '')));
                if ($curKey !== '' && isset($legacyToCanonical[$curKey]) && $legacyToCanonical[$curKey] !== $curKey) {
                    $cUpdate[] = ['id' => (int)$cr['id'], 'target_key' => $legacyToCanonical[$curKey]];
                }
            }
            if (!empty($cUpdate)) {
                if (!$dryRun) {
                    $pdo->beginTransaction();
                    try {
                        $updC = $pdo->prepare("UPDATE weekly_pizza_creatives SET entry_key = ? WHERE id = ?");
                        foreach ($cUpdate as $cu) {
                            $updC->execute([$cu['target_key'], $cu['id']]);
                            $report['creatives_migrated']++;
                        }
                        $pdo->commit();
                    } catch (Throwable $e) {
                        if ($pdo->inTransaction()) $pdo->rollBack();
                        throw $e;
                    }
                } else {
                    $report['creatives_migrated'] = count($cUpdate);
                }
            }
        }

        // 5. Migrar site_settings['home_config'].semanales.pizza_keys
        $rawHome = $getSetting('home_config');
        if ($rawHome !== null && !empty($legacyToCanonical)) {
            $homeCfg = json_decode($rawHome, true);
            if (is_array($homeCfg) && isset($homeCfg['semanales']['pizza_keys']) && is_array($homeCfg['semanales']['pizza_keys'])) {
                $oldKeys     = $homeCfg['semanales']['pizza_keys'];
                $newKeys     = [];
                $homeChanged = false;
                foreach ($oldKeys as $ok) {
                    $okStr = strtolower(trim((string)$ok));
                    if ($okStr === '') continue;
                    $mapped = $legacyToCanonical[$okStr] ?? $okStr;
                    if ($mapped !== $okStr || $mapped !== (string)$ok) {
                        $homeChanged = true;
                        $report['home_keys_migrated']++;
                    }
                    if (!in_array($mapped, $newKeys, true)) {
                        $newKeys[] = $mapped;
                    } else {
                        $homeChanged = true;
                    }
                }
                if ($homeChanged || $newKeys !== $oldKeys) {
                    $homeCfg['semanales']['pizza_keys'] = $newKeys;
                    $saveSetting('home_config', (string)json_encode($homeCfg, JSON_UNESCAPED_UNICODE));
                }
            }
        }

        // 6. Migrar site_settings['archivo_slug_redirects']
        $rawRedir = $getSetting('archivo_slug_redirects');
        if ($rawRedir !== null && !empty($legacyToCanonical)) {
            $redirs = json_decode($rawRedir, true);
            if (is_array($redirs)) {
                $redirChanged = false;
                foreach ($redirs as $src => $dst) {
                    if (!is_string($dst)) continue;
                    $dstLow = strtolower(trim($dst));
                    if (isset($legacyToCanonical[$dstLow]) && $legacyToCanonical[$dstLow] !== $dstLow) {
                        $redirs[$src] = $legacyToCanonical[$dstLow];
                        $redirChanged = true;
                        $report['redirects_migrated']++;
                    }
                }
                if ($redirChanged) {
                    $saveSetting('archivo_slug_redirects', (string)json_encode($redirs, JSON_UNESCAPED_UNICODE));
                }
            }
        }

        return $report;
    }
}
