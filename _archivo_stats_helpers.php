<?php
/**
 * _archivo_stats_helpers.php — Helpers puros y portables para estadísticas del Archivo (/archivo).
 *
 * Compatible con MariaDB/MySQL y SQLite (sin funciones SQL propietarias).
 * Calcula:
 *   - Clasificación de visitas de site_visits (source='archivo'): galería, ficha de pizza u otra.
 *   - Resolución de aperturas de «Vista rápida» (funnel_events step='archivo_quick_view').
 *   - Ranking unificado por pizza con deduplicación de sesiones/visitantes únicos.
 *   - Desglose por año de edición, evolución diaria, día de la semana, orígenes/UTM y dispositivos.
 */

declare(strict_types=1);

if (!function_exists('rrbbArchivoBotSql')) {
    function rrbbArchivoBotSql(bool $hideBots): string {
        if (!$hideBots) {
            return '';
        }
        return " AND (ua IS NULL OR (
            LOWER(ua) NOT LIKE '%bot%' AND
            LOWER(ua) NOT LIKE '%crawl%' AND
            LOWER(ua) NOT LIKE '%spider%' AND
            LOWER(ua) NOT LIKE '%slurp%' AND
            LOWER(ua) NOT LIKE '%facebookexternalhit%' AND
            LOWER(ua) NOT LIKE '%whatsapp%' AND
            LOWER(ua) NOT LIKE '%lighthouse%' AND
            LOWER(ua) NOT LIKE '%headless%' AND
            LOWER(ua) NOT LIKE '%curl%' AND
            LOWER(ua) NOT LIKE '%wget%' AND
            LOWER(ua) NOT LIKE '%python-requests%' AND
            LOWER(ua) NOT LIKE '%scrapy%' AND
            LOWER(ua) NOT LIKE '%go-http-client%'
        )) ";
    }
}

if (!function_exists('rrbbArchivoBuildLookupIndex')) {
    function rrbbArchivoBuildLookupIndex(array $catalog, ?PDO $pdo = null): array {
        $pizzas   = is_array($catalog['pizzas'] ?? null) ? $catalog['pizzas'] : [];
        $byKey    = [];
        $byRoute  = [];
        $redirects = [];

        foreach ($pizzas as $pz) {
            if (!is_array($pz)) {
                continue;
            }
            $pk = strtolower(trim((string)($pz['key'] ?? '')));
            if ($pk !== '') {
                $byKey[$pk] = $pz;
            }
            foreach ($pz['legacy_keys'] ?? [] as $lkAlias) {
                $lka = strtolower(trim((string)$lkAlias));
                if ($lka !== '' && !isset($byKey[$lka])) {
                    $byKey[$lka] = $pz;
                }
            }
            $yr = (int)($pz['year'] ?? 0);
            $sl = strtolower(trim((string)($pz['slug'] ?? '')));
            if ($yr > 0 && $sl !== '') {
                $byRoute[$yr . '/' . $sl] = $pz;
            }
            foreach ($pz['previous_slugs'] ?? [] as $ps) {
                $psl = strtolower(trim((string)$ps));
                if ($yr > 0 && $psl !== '' && !isset($byRoute[$yr . '/' . $psl])) {
                    $byRoute[$yr . '/' . $psl] = $pz;
                }
            }
        }

        if ($pdo instanceof PDO) {
            try {
                $raw = $pdo->query("SELECT setting_value FROM site_settings WHERE setting_key = 'archivo_slug_redirects' LIMIT 1")->fetchColumn();
                $dec = is_string($raw) ? json_decode($raw, true) : null;
                if (is_array($dec)) {
                    $redirects = $dec;
                }
            } catch (Throwable $e) {
                // site_settings puede no existir en entornos aislados o pruebas unitarias
            }
        }

        return [
            'by_key'    => $byKey,
            'by_route'  => $byRoute,
            'redirects' => $redirects,
        ];
    }
}

if (!function_exists('rrbbArchivoResolveRedirectTarget')) {
    function rrbbArchivoResolveRedirectTarget(string $dstRaw, ?int $fallbackYear, array $index): ?array {
        $dst = trim($dstRaw);
        if ($dst === '') {
            return null;
        }
        $byKey   = $index['by_key'] ?? [];
        $byRoute = $index['by_route'] ?? [];

        $dstLower = strtolower($dst);
        if (isset($byKey[$dstLower])) {
            return $byKey[$dstLower];
        }

        $dstRoute = strtolower(ltrim((string)preg_replace('#^/?(?:[a-zA-Z0-9_-]+/)?archivo/#i', '', $dst), '/'));
        $dstRoute = rtrim($dstRoute, '/');
        if ($dstRoute !== '' && isset($byRoute[$dstRoute])) {
            return $byRoute[$dstRoute];
        }

        if ($fallbackYear !== null && $fallbackYear > 0 && strpos($dstRoute, '/') === false && $dstRoute !== '') {
            if (isset($byRoute[$fallbackYear . '/' . $dstRoute])) {
                return $byRoute[$fallbackYear . '/' . $dstRoute];
            }
        }

        return null;
    }
}

if (!function_exists('rrbbArchivoClassifyVisitPath')) {
    function rrbbArchivoClassifyVisitPath(string $rawPath, array $index): array {
        $parsedPath = (string)(parse_url($rawPath, PHP_URL_PATH) ?: '');
        $parsedQs   = (string)(parse_url($rawPath, PHP_URL_QUERY) ?: '');
        $cleanPath  = $parsedPath !== '' ? $parsedPath : trim($rawPath);

        $byKey     = $index['by_key'] ?? [];
        $byRoute   = $index['by_route'] ?? [];
        $redirects = $index['redirects'] ?? [];

        // 1. Ruta amigable /archivo/{año}/{slug} (con o sin prefijo como /rdi o /github)
        if (preg_match('#(?:^|/)archivo/(\d{4})/([a-zA-Z0-9_-]+)/?$#i', $cleanPath, $m)) {
            $yr        = (int)$m[1];
            $slugLower = strtolower($m[2]);
            $routeKey  = $yr . '/' . $slugLower;

            if (isset($byRoute[$routeKey])) {
                $pz = $byRoute[$routeKey];
                return [
                    'kind'      => 'pizza_detail',
                    'pizza_key' => (string)$pz['key'],
                    'pizza'     => $pz,
                    'raw_ref'   => $routeKey,
                ];
            }

            foreach (['/archivo/' . $routeKey, 'archivo/' . $routeKey, $routeKey] as $candKey) {
                if (isset($redirects[$candKey])) {
                    $pz = rrbbArchivoResolveRedirectTarget((string)$redirects[$candKey], $yr, $index);
                    if ($pz !== null) {
                        return [
                            'kind'      => 'pizza_detail',
                            'pizza_key' => (string)$pz['key'],
                            'pizza'     => $pz,
                            'raw_ref'   => $routeKey,
                        ];
                    }
                }
            }

            return [
                'kind'      => 'other',
                'pizza_key' => null,
                'pizza'     => null,
                'raw_ref'   => $cleanPath,
            ];
        }

        // 2. Parámetro legado ?pizza=<key> sobre /archivo o /archivo.php
        if ($parsedQs !== '' && preg_match('#(?:^|/)archivo(?:\.php)?/?$#i', $cleanPath)) {
            $qp = [];
            parse_str($parsedQs, $qp);
            $legacyKey = trim((string)($qp['pizza'] ?? ''));
            if ($legacyKey !== '') {
                $lkLower = strtolower($legacyKey);
                if (isset($byKey[$lkLower])) {
                    $pz = $byKey[$lkLower];
                    return [
                        'kind'      => 'pizza_detail',
                        'pizza_key' => (string)$pz['key'],
                        'pizza'     => $pz,
                        'raw_ref'   => $legacyKey,
                    ];
                }
                $redirDst = $redirects[$legacyKey] ?? ($redirects[$lkLower] ?? null);
                if ($redirDst !== null) {
                    $pz = rrbbArchivoResolveRedirectTarget((string)$redirDst, null, $index);
                    if ($pz !== null) {
                        return [
                            'kind'      => 'pizza_detail',
                            'pizza_key' => (string)$pz['key'],
                            'pizza'     => $pz,
                            'raw_ref'   => $legacyKey,
                        ];
                    }
                }
            }
        }

        // 3. Galería principal /archivo o /archivo.php (con o sin filtros ?anio=, ?ing=, ?q=)
        if ($cleanPath === '' || preg_match('#(?:^|/)archivo(?:\.php)?/?$#i', $cleanPath)) {
            return [
                'kind'      => 'gallery',
                'pizza_key' => null,
                'pizza'     => null,
                'raw_ref'   => '/archivo',
            ];
        }

        return [
            'kind'      => 'other',
            'pizza_key' => null,
            'pizza'     => null,
            'raw_ref'   => $cleanPath,
        ];
    }
}

if (!function_exists('rrbbArchivoResolveQuickViewKey')) {
    function rrbbArchivoResolveQuickViewKey(string $itemName, array $index): ?array {
        $raw = trim($itemName);
        if ($raw === '') {
            return null;
        }
        $lower     = strtolower($raw);
        $byKey     = $index['by_key'] ?? [];
        $redirects = $index['redirects'] ?? [];

        if (isset($byKey[$lower])) {
            return $byKey[$lower];
        }

        $redirDst = $redirects[$raw] ?? ($redirects[$lower] ?? null);
        if ($redirDst !== null) {
            $pz = rrbbArchivoResolveRedirectTarget((string)$redirDst, null, $index);
            if ($pz !== null) {
                return $pz;
            }
        }

        if (preg_match('#^(?:.*/)?(?:archivo/)?(\d{4})/([a-zA-Z0-9_-]+)/?$#i', $raw, $m)) {
            $cls = rrbbArchivoClassifyVisitPath('/archivo/' . $m[1] . '/' . $m[2], $index);
            if ($cls['kind'] === 'pizza_detail' && is_array($cls['pizza'])) {
                return $cls['pizza'];
            }
        }

        return null;
    }
}

if (!function_exists('rrbbArchivoClassifyTrafficSource')) {
    function rrbbArchivoClassifyTrafficSource(?string $utmSrc, ?string $ref): string {
        $uRaw = trim((string)$utmSrc);
        $u    = strtolower($uRaw);
        $r    = strtolower(trim((string)$ref));

        if ($u !== '') {
            if (strpos($u, 'link') !== false || strpos($u, 'bio') !== false) return 'Link en Bio (/links)';
            if (strpos($u, 'ig') !== false || strpos($u, 'insta') !== false) return 'Instagram (UTM/Ads)';
            if (strpos($u, 'fb') !== false || strpos($u, 'face') !== false || strpos($u, 'meta') !== false) return 'Facebook / Meta Ads';
            if (strpos($u, 'google') !== false) return 'Google Ads / UTM';
            if (strpos($u, 'qr') !== false) return 'Código QR';
            return 'UTM: ' . $uRaw;
        }

        if ($r === '') {
            return 'Directo / Sin referrer';
        }
        if (strpos($r, 'links.arrabbiata') !== false || strpos($r, '/links') !== false) {
            return 'Link en Bio (/links)';
        }
        if (strpos($r, 'carta.arrabbiata') !== false || strpos($r, '/carta') !== false) {
            return 'Carta online';
        }
        if (strpos($r, 'arrabbiata.com.ar') !== false || strpos($r, 'lafamosa.com.ar') !== false) {
            if (strpos($r, '/archivo') !== false) {
                return 'Navegación interna (/archivo)';
            }
            return 'Home (arrabbiata.com.ar)';
        }
        if (strpos($r, 'instagram') !== false || strpos($r, 'ig.me') !== false) return 'Instagram';
        if (strpos($r, 'google') !== false || strpos($r, 'maps') !== false) return 'Google / Maps';
        if (strpos($r, 'whatsapp') !== false || strpos($r, 'wa.me') !== false) return 'WhatsApp';
        if (strpos($r, 'facebook') !== false || strpos($r, 'fb.') !== false) return 'Facebook';
        return 'Otros sitios';
    }
}

if (!function_exists('rrbbArchivoClassifyDevice')) {
    function rrbbArchivoClassifyDevice(?string $ua): string {
        $u = strtolower((string)$ua);
        if (strpos($u, 'iphone') !== false || strpos($u, 'ipad') !== false) {
            return 'Celular (iPhone)';
        }
        if (strpos($u, 'android') !== false) {
            return 'Celular (Android)';
        }
        if (strpos($u, 'windows') !== false || strpos($u, 'macintosh') !== false || strpos($u, 'linux x86') !== false) {
            return 'Computadora (PC/Mac)';
        }
        return 'Otros';
    }
}

if (!function_exists('rrbbArchivoEarliestActivityDate')) {
    function rrbbArchivoEarliestActivityDate(PDO $pdo): ?string {
        $dates = [];
        try {
            $minVis = $pdo->query("SELECT MIN(created_at) FROM site_visits WHERE source = 'archivo'")->fetchColumn();
            if (is_string($minVis) && $minVis !== '') {
                $dates[] = substr($minVis, 0, 10);
            }
        } catch (Throwable $e) {
            // tabla puede no existir aún
        }
        try {
            $minFun = $pdo->query("SELECT MIN(created_at) FROM funnel_events WHERE source = 'archivo' AND step = 'archivo_quick_view'")->fetchColumn();
            if (is_string($minFun) && $minFun !== '') {
                $dates[] = substr($minFun, 0, 10);
            }
        } catch (Throwable $e) {
            // tabla puede no existir aún
        }
        $valid = array_values(array_filter($dates, static fn(string $d): bool => (bool)preg_match('/^\d{4}-\d{2}-\d{2}$/', $d)));
        if (!$valid) {
            return null;
        }
        sort($valid);
        return $valid[0];
    }
}

if (!function_exists('rrbbArchivoComputeStats')) {
    function rrbbArchivoComputeStats(PDO $pdo, array $catalog, string $since, string $until, bool $hideBots = true): array {
        $sinceDt = new DateTime(substr($since, 0, 10));
        $untilDt = new DateTime(substr($until, 0, 10));
        if ($sinceDt > $untilDt) {
            [$sinceDt, $untilDt] = [$untilDt, $sinceDt];
        }

        $labels       = [];
        $dates        = [];
        $dailyGallery = [];
        $dailyDetail  = [];
        $dailyQuick   = [];
        $idxByDate    = [];

        $cursor = clone $sinceDt;
        $i      = 0;
        while ($cursor <= $untilDt) {
            $d = $cursor->format('Y-m-d');
            $dates[]        = $d;
            $labels[]       = $cursor->format('d/m');
            $dailyGallery[] = 0;
            $dailyDetail[]  = 0;
            $dailyQuick[]   = 0;
            $idxByDate[$d]  = $i++;
            $cursor->modify('+1 day');
        }

        $dowVisits = array_fill(0, 7, 0);
        $origins   = [];
        $devices   = [
            'Celular (Android)'    => 0,
            'Celular (iPhone)'     => 0,
            'Computadora (PC/Mac)' => 0,
            'Otros'                => 0,
        ];

        $pizzas = is_array($catalog['pizzas'] ?? null) ? $catalog['pizzas'] : [];
        $index  = rrbbArchivoBuildLookupIndex($catalog, $pdo);

        $yearTotals = [];
        foreach ($pizzas as $pz) {
            $yr = (int)($pz['year'] ?? 0);
            if ($yr > 0) {
                if (!isset($yearTotals[$yr])) {
                    $yearTotals[$yr] = [
                        'year'          => $yr,
                        'detail_views'  => 0,
                        'quick_views'   => 0,
                        'total_views'   => 0,
                        'pizzas_viewed' => 0,
                        'pizzas_total'  => 0,
                    ];
                }
                $yearTotals[$yr]['pizzas_total']++;
            }
        }

        $totalVisits     = 0;
        $galleryVisits   = 0;
        $detailVisits    = 0;
        $otherVisits     = 0;
        $botsFiltered    = 0;
        $quickViewsTotal = 0;

        $uniqueIpsSet    = [];
        $sessionsSet     = [];
        $pizzaStats      = [];
        $pizzaViewersSet = [];

        $botSql = rrbbArchivoBotSql($hideBots);

        // 1. Visitas registradas en site_visits (source = 'archivo')
        try {
            $stVis = $pdo->prepare("
                SELECT created_at, path, referrer, ua, ip_hash, session_id, utm_source
                FROM site_visits
                WHERE source = 'archivo' AND created_at BETWEEN ? AND ? $botSql
            ");
            $stVis->execute([$since, $until]);
            while ($v = $stVis->fetch(PDO::FETCH_ASSOC)) {
                $totalVisits++;
                $createdAt = (string)($v['created_at'] ?? '');
                $ts        = strtotime($createdAt);
                $dateKey   = $ts ? date('Y-m-d', $ts) : '';

                if ($ts) {
                    $w = ((int)date('N', $ts)) - 1;
                    if ($w >= 0 && $w <= 6) {
                        $dowVisits[$w]++;
                    }
                }

                $ipHash = trim((string)($v['ip_hash'] ?? ''));
                $sessId = trim((string)($v['session_id'] ?? ''));
                if ($ipHash !== '') {
                    $uniqueIpsSet[$ipHash] = true;
                }
                $viewerId = $sessId !== '' ? $sessId : $ipHash;
                if ($viewerId !== '') {
                    $sessionsSet[$viewerId] = true;
                }

                $originLbl = rrbbArchivoClassifyTrafficSource($v['utm_source'] ?? null, $v['referrer'] ?? null);
                $origins[$originLbl] = ($origins[$originLbl] ?? 0) + 1;

                $devLbl = rrbbArchivoClassifyDevice($v['ua'] ?? null);
                $devices[$devLbl] = ($devices[$devLbl] ?? 0) + 1;

                $cls = rrbbArchivoClassifyVisitPath((string)($v['path'] ?? ''), $index);
                if ($cls['kind'] === 'gallery') {
                    $galleryVisits++;
                    if (isset($idxByDate[$dateKey])) {
                        $dailyGallery[$idxByDate[$dateKey]]++;
                    }
                } elseif ($cls['kind'] === 'pizza_detail' && is_array($cls['pizza'])) {
                    $detailVisits++;
                    if (isset($idxByDate[$dateKey])) {
                        $dailyDetail[$idxByDate[$dateKey]]++;
                    }
                    $pz = $cls['pizza'];
                    $pk = (string)$pz['key'];
                    if (!isset($pizzaStats[$pk])) {
                        $pizzaStats[$pk] = [
                            'pizza'          => $pz,
                            'detail_views'   => 0,
                            'quick_views'    => 0,
                            'last_viewed_at' => '',
                        ];
                        $pizzaViewersSet[$pk] = [];
                    }
                    $pizzaStats[$pk]['detail_views']++;
                    if ($viewerId !== '') {
                        $pizzaViewersSet[$pk][$viewerId] = true;
                    }
                    if ($createdAt !== '' && ($pizzaStats[$pk]['last_viewed_at'] === '' || $createdAt > $pizzaStats[$pk]['last_viewed_at'])) {
                        $pizzaStats[$pk]['last_viewed_at'] = $createdAt;
                    }
                } else {
                    $otherVisits++;
                }
            }

            if ($hideBots) {
                $stAll = $pdo->prepare("SELECT COUNT(*) FROM site_visits WHERE source = 'archivo' AND created_at BETWEEN ? AND ?");
                $stAll->execute([$since, $until]);
                $botsFiltered = max(0, (int)$stAll->fetchColumn() - $totalVisits);
            }
        } catch (Throwable $e) {
            error_log('rrbbArchivoComputeStats site_visits: ' . $e->getMessage());
        }

        // 2. Aperturas de «Vista rápida» en funnel_events (step = 'archivo_quick_view')
        try {
            $stQv = $pdo->prepare("
                SELECT created_at, session_id, ip_hash, item_name
                FROM funnel_events
                WHERE source = 'archivo'
                  AND step = 'archivo_quick_view'
                  AND created_at BETWEEN ? AND ?
            ");
            $stQv->execute([$since, $until]);
            while ($ev = $stQv->fetch(PDO::FETCH_ASSOC)) {
                $quickViewsTotal++;
                $createdAt = (string)($ev['created_at'] ?? '');
                $ts        = strtotime($createdAt);
                $dateKey   = $ts ? date('Y-m-d', $ts) : '';
                if (isset($idxByDate[$dateKey])) {
                    $dailyQuick[$idxByDate[$dateKey]]++;
                }

                $ipHash   = trim((string)($ev['ip_hash'] ?? ''));
                $sessId   = trim((string)($ev['session_id'] ?? ''));
                $viewerId = $sessId !== '' ? $sessId : $ipHash;
                if ($viewerId !== '') {
                    $sessionsSet[$viewerId] = true;
                }

                $pz = rrbbArchivoResolveQuickViewKey((string)($ev['item_name'] ?? ''), $index);
                if ($pz !== null) {
                    $pk = (string)$pz['key'];
                    if (!isset($pizzaStats[$pk])) {
                        $pizzaStats[$pk] = [
                            'pizza'          => $pz,
                            'detail_views'   => 0,
                            'quick_views'    => 0,
                            'last_viewed_at' => '',
                        ];
                        $pizzaViewersSet[$pk] = [];
                    }
                    $pizzaStats[$pk]['quick_views']++;
                    if ($viewerId !== '') {
                        $pizzaViewersSet[$pk][$viewerId] = true;
                    }
                    if ($createdAt !== '' && ($pizzaStats[$pk]['last_viewed_at'] === '' || $createdAt > $pizzaStats[$pk]['last_viewed_at'])) {
                        $pizzaStats[$pk]['last_viewed_at'] = $createdAt;
                    }
                }
            }
        } catch (Throwable $e) {
            error_log('rrbbArchivoComputeStats funnel_events: ' . $e->getMessage());
        }

        // 3. Construir ranking unificado de pizzas y desglose por año
        $pizzasRanking = [];
        foreach ($pizzaStats as $pk => $row) {
            $totalPzViews = (int)$row['detail_views'] + (int)$row['quick_views'];
            if ($totalPzViews <= 0) {
                continue;
            }
            $pz = $row['pizza'];
            $yr = (int)($pz['year'] ?? 0);
            $pizzasRanking[] = [
                'key'             => $pk,
                'name'            => (string)($pz['name'] ?? $pk),
                'year'            => $yr,
                'week_label'      => (string)($pz['week_label'] ?? ''),
                'week_start'      => (string)($pz['week_start'] ?? ''),
                'url_path'        => (string)($pz['url_path'] ?? ''),
                'img'             => (string)($pz['img'] ?? ''),
                'has_photo'       => !empty($pz['has_photo']),
                'is_current'      => !empty($pz['is_current']),
                'detail_views'    => (int)$row['detail_views'],
                'quick_views'     => (int)$row['quick_views'],
                'total_views'     => $totalPzViews,
                'unique_visitors' => isset($pizzaViewersSet[$pk]) ? count($pizzaViewersSet[$pk]) : 0,
                'last_viewed_at'  => (string)$row['last_viewed_at'],
            ];

            if ($yr > 0) {
                if (!isset($yearTotals[$yr])) {
                    $yearTotals[$yr] = [
                        'year'          => $yr,
                        'detail_views'  => 0,
                        'quick_views'   => 0,
                        'total_views'   => 0,
                        'pizzas_viewed' => 0,
                        'pizzas_total'  => 0,
                    ];
                }
                $yearTotals[$yr]['detail_views'] += (int)$row['detail_views'];
                $yearTotals[$yr]['quick_views']  += (int)$row['quick_views'];
                $yearTotals[$yr]['total_views']  += $totalPzViews;
                $yearTotals[$yr]['pizzas_viewed']++;
            }
        }

        usort($pizzasRanking, static function (array $a, array $b): int {
            return ($b['total_views'] <=> $a['total_views'])
                ?: ($b['detail_views'] <=> $a['detail_views'])
                ?: ($b['unique_visitors'] <=> $a['unique_visitors'])
                ?: strcasecmp($a['name'], $b['name']);
        });

        krsort($yearTotals, SORT_NUMERIC);
        arsort($origins);
        $devices = array_filter($devices, static fn(int $cnt): bool => $cnt > 0);

        $sessionsCount = count($sessionsSet);
        $avgActions    = $sessionsCount > 0 ? (($totalVisits + $quickViewsTotal) / $sessionsCount) : 0.0;

        return [
            'kpis' => [
                'total_visits'            => $totalVisits,
                'gallery_visits'          => $galleryVisits,
                'detail_visits'           => $detailVisits,
                'other_visits'            => $otherVisits,
                'quick_views_total'       => $quickViewsTotal,
                'pizza_consultations'     => $detailVisits + $quickViewsTotal,
                'unique_visitors'         => count($uniqueIpsSet),
                'sessions'                => $sessionsCount,
                'bots_filtered'           => $botsFiltered,
                'distinct_pizzas_viewed'  => count($pizzasRanking),
                'catalog_total_pizzas'    => count($pizzas),
                'avg_actions_per_session' => $avgActions,
            ],
            'series' => [
                'labels'        => $labels,
                'dates'         => $dates,
                'daily_gallery' => $dailyGallery,
                'daily_detail'  => $dailyDetail,
                'daily_quick'   => $dailyQuick,
                'dow_visits'    => $dowVisits,
            ],
            'pizzas_ranking' => $pizzasRanking,
            'by_year'        => array_values($yearTotals),
            'origins'        => $origins,
            'devices'        => $devices,
        ];
    }
}
