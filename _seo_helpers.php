<?php
/**
 * _seo_helpers.php — Helpers centralizados de SEO Técnico, Slugs, Imágenes (alt + srcset)
 *                    y Datos Estructurados Schema.org (JSON-LD) para Home, Carta y Tienda.
 */

declare(strict_types=1);

if (!function_exists('rrbbSlugify')) {
    function rrbbSlugify(string $text, string $fallback = 'item'): string {
        $s = mb_strtolower(trim($text), 'UTF-8');
        $map = [
            'á' => 'a', 'à' => 'a', 'ä' => 'a', 'â' => 'a', 'ã' => 'a',
            'é' => 'e', 'è' => 'e', 'ë' => 'e', 'ê' => 'e',
            'í' => 'i', 'ì' => 'i', 'ï' => 'i', 'î' => 'i',
            'ó' => 'o', 'ò' => 'o', 'ö' => 'o', 'ô' => 'o', 'õ' => 'o',
            'ú' => 'u', 'ù' => 'u', 'ü' => 'u', 'û' => 'u',
            'ñ' => 'n', 'ç' => 'c',
        ];
        $s = strtr($s, $map);
        $s = preg_replace('/[^a-z0-9]+/', '-', $s) ?? '';
        $s = trim($s, '-');
        if ($s === '') return $fallback;
        return substr($s, 0, 72);
    }
}

if (!function_exists('rrbbNormalizeAbsUrl')) {
    function rrbbNormalizeAbsUrl(string $url, string $base = 'https://arrabbiata.com.ar'): string {
        $u = trim($url);
        if ($u === '') return '';
        if (preg_match('/^https?:\/\//i', $u)) return $u;
        return rtrim($base, '/') . '/' . ltrim($u, '/');
    }
}

if (!function_exists('rrbbBuildImageSrcset')) {
    /**
     * Devuelve ['src' => string, 'srcset' => string, 'sizes' => string].
     * Soporta tanto URLs https://arrabbiata.com.ar/Uploads/*.webp como rutas locales /Uploads/*.webp.
     */
    function rrbbBuildImageSrcset(string $rawImageUrl): array {
        $raw = trim($rawImageUrl);
        $abs = rrbbNormalizeAbsUrl($raw);
        if ($abs === '') {
            return ['src' => '', 'srcset' => '', 'sizes' => ''];
        }

        $srcset = '';
        $sizes  = '';

        if (preg_match('/^(https:\/\/arrabbiata\.com\.ar)(\/Uploads\/[a-zA-Z0-9_\-\.]+)\.webp$/i', $abs, $m)) {
            $relThumb   = $m[2] . '-400.webp';
            $docRoot    = rtrim((string)($_SERVER['DOCUMENT_ROOT'] ?? ''), '/');
            $candidates = [];
            if ($docRoot !== '') {
                $candidates[] = $docRoot . $relThumb;
                $candidates[] = dirname($docRoot) . $relThumb;
            }
            $candidates[] = __DIR__ . $relThumb;
            $candidates[] = dirname(__DIR__) . $relThumb;

            foreach ($candidates as $diskPath) {
                if (@is_file($diskPath)) {
                    $isLocalRel = (strpos($raw, '/') === 0 || preg_match('#^Uploads/#i', $raw));
                    $prefix     = $isLocalRel ? '' : $m[1];
                    $thumbUrl   = $prefix . $relThumb;
                    $fullUrl    = $prefix . $m[2] . '.webp';
                    $srcset     = $thumbUrl . ' 400w, ' . $fullUrl . ' 800w';
                    $sizes      = '(max-width: 600px) 170px, (max-width: 900px) 220px, 260px';
                    break;
                }
            }
        }

        return [
            'src'    => $abs,
            'srcset' => $srcset,
            'sizes'  => $sizes,
        ];
    }
}

if (!function_exists('rrbbGetLocalImageDimensions')) {
    /**
     * Obtiene [width, height] reales de una imagen local (sin llamadas de red), con caché estático.
     */
    function rrbbGetLocalImageDimensions(string $url, ?string $docRoot = null): ?array {
        static $cache = [];
        $u = trim($url);
        if ($u === '') return null;

        if (preg_match('#^https?://(?:www\.)?arrabbiata\.com\.ar(/.*)$#i', $u, $m)) {
            $rel = $m[1];
        } elseif ($u[0] === '/') {
            $rel = (string)(parse_url($u, PHP_URL_PATH) ?: $u);
        } elseif (preg_match('#^[a-zA-Z0-9._/-]+\.(?:webp|png|jpe?g|gif)$#i', $u) && strpos($u, '..') === false) {
            $rel = '/' . ltrim($u, '/');
        } else {
            return null;
        }

        if (strpos($rel, '..') !== false) return null;
        $root = rtrim($docRoot ?? ((string)($_SERVER['DOCUMENT_ROOT'] ?? '') ?: __DIR__), '/\\');
        $cacheKey = $root . '|' . $rel;
        if (array_key_exists($cacheKey, $cache)) {
            return $cache[$cacheKey];
        }

        $candidates = [$root . $rel, __DIR__ . $rel];
        foreach ($candidates as $diskPath) {
            if (@is_file($diskPath)) {
                $info = @getimagesize($diskPath);
                if (is_array($info) && !empty($info[0]) && !empty($info[1])) {
                    return $cache[$cacheKey] = ['width' => (int)$info[0], 'height' => (int)$info[1]];
                }
            }
        }
        return $cache[$cacheKey] = null;
    }
}

if (!function_exists('rrbbBuildItemAlt')) {
    /**
     * Construye un texto alternativo descriptivo para SEO e imágenes accesibles.
     * Respeta `image_alt` personalizado si fue cargado en editor.php.
     */
    function rrbbBuildItemAlt(array $item, string $categoryName = ''): string {
        $custom = trim((string)($item['image_alt'] ?? ''));
        if ($custom !== '') {
            return $custom;
        }

        $name = trim((string)($item['name'] ?? 'Producto'));
        $cat  = trim($categoryName);
        $desc = trim((string)preg_replace('/\s+/', ' ', strip_tags((string)($item['description'] ?? ''))));

        $parts = [];
        if ($cat !== '' && stripos($name, rtrim($cat, 'sS')) === false && stripos($cat, 'tienda') === false) {
            $parts[] = $name . ' (' . $cat . ')';
        } else {
            $parts[] = $name;
        }

        if ($desc !== '') {
            $shortDesc = (mb_strlen($desc, 'UTF-8') > 75)
                ? (rtrim(mb_substr($desc, 0, 72, 'UTF-8'), ' ,.;') . '...')
                : $desc;
            $parts[] = $shortDesc;
        }

        $parts[] = 'Pizzería Arrabbiata Córdoba';
        return implode(' — ', $parts);
    }
}

if (!function_exists('rrbbGetAggregateRating')) {
    function rrbbGetAggregateRating(?string $cacheFile = null): ?array {
        $path = $cacheFile ?? (__DIR__ . '/cache_google_reviews.json');
        if (!@is_readable($path)) return null;
        $raw = @file_get_contents($path);
        if (!is_string($raw) || $raw === '') return null;
        $data = json_decode($raw, true);
        if (!is_array($data)) return null;

        // Validar coincidencia de lugar oficial cuando place_id está presente
        if (isset($data['place_id']) && (string)$data['place_id'] !== '' && (string)$data['place_id'] !== 'ChIJL1mOXwKZMpQRnHgmkrj6BKI') {
            return null;
        }

        $rating = isset($data['rating']) ? round((float)$data['rating'], 1) : 0.0;
        $count  = isset($data['count'])  ? (int)$data['count'] : 0;
        if ($rating < 1.0 || $rating > 5.0 || $count <= 0) return null;

        return [
            '@type'       => 'AggregateRating',
            'ratingValue' => number_format($rating, 1, '.', ''),
            'ratingCount' => $count,
            'bestRating'  => '5',
            'worstRating' => '1',
        ];
    }
}

if (!function_exists('rrbbBuildItemOffersSchema')) {
    /**
     * Genera `Offer` simple o `AggregateOffer` cuando el producto tiene variantes.
     */
    function rrbbBuildItemOffersSchema(array $item, array $variants, string $availability = 'https://schema.org/InStock', string $url = ''): ?array {
        if (!empty($variants)) {
            $prices = [];
            $subOffers = [];
            foreach ($variants as $v) {
                $vp = round((float)($v['price'] ?? 0), 2);
                if ($vp <= 0) continue;
                $prices[] = $vp;
                $o = [
                    '@type'         => 'Offer',
                    'name'          => (string)($v['name'] ?? ''),
                    'price'         => number_format($vp, 2, '.', ''),
                    'priceCurrency' => 'ARS',
                    'availability'  => $availability,
                ];
                if ($url !== '') $o['url'] = $url;
                $subOffers[] = $o;
            }
            if (!empty($prices)) {
                $agg = [
                    '@type'         => 'AggregateOffer',
                    'lowPrice'      => number_format(min($prices), 2, '.', ''),
                    'highPrice'     => number_format(max($prices), 2, '.', ''),
                    'offerCount'    => count($subOffers),
                    'priceCurrency' => 'ARS',
                    'offers'        => $subOffers,
                ];
                return $agg;
            }
        }

        if (isset($item['price']) && $item['price'] !== null && $item['price'] !== '' && (float)$item['price'] > 0) {
            $offer = [
                '@type'         => 'Offer',
                'price'         => number_format((float)$item['price'], 2, '.', ''),
                'priceCurrency' => 'ARS',
                'availability'  => $availability,
            ];
            if ($url !== '') $offer['url'] = $url;
            return $offer;
        }

        return null;
    }
}

if (!function_exists('rrbbBuildMenuSchemaSections')) {
    /**
     * Construye las secciones `MenuSection` para JSON-LD incluyendo todos los productos
     * activos (`is_visible = 1` y no secretos), independientemente de la hora en que rastree Googlebot.
     */
    function rrbbBuildMenuSchemaSections(PDO $pdo, array $categories, array $secret_category_ids = [], array $variants_by_item = []): array {
        $sections = [];
        try {
            $stmt = $pdo->prepare("
                SELECT mi.*
                FROM menu_items mi
                WHERE mi.category_id = ?
                  AND mi.is_visible = 1
                  AND (mi.is_secret_menu IS NULL OR mi.is_secret_menu = 0)
                ORDER BY mi.display_order
            ");

            foreach ($categories as $category) {
                $cid = (int)$category['id'];
                if (!empty($secret_category_ids[$cid])) continue;

                $stmt->execute([$cid]);
                $cat_items = $stmt->fetchAll(PDO::FETCH_ASSOC);
                if (empty($cat_items)) continue;

                $menu_items_schema = [];
                foreach ($cat_items as $mi) {
                    $iid = (int)$mi['id'];
                    $item_schema = [
                        '@type' => 'MenuItem',
                        'name'  => (string)$mi['name'],
                    ];
                    if (!empty($mi['description'])) {
                        $desc = trim((string)preg_replace('/\s+/', ' ', strip_tags((string)$mi['description'])));
                        if ($desc !== '') {
                            $item_schema['description'] = $desc;
                        }
                    }
                    $absImg = rrbbNormalizeAbsUrl((string)($mi['image_url'] ?? ''));
                    if ($absImg !== '') {
                        $item_schema['image'] = $absImg;
                    }
                    $offers = rrbbBuildItemOffersSchema($mi, $variants_by_item[$iid] ?? []);
                    if ($offers !== null) {
                        $item_schema['offers'] = $offers;
                    }
                    if (!empty($mi['has_vegan_option'])) {
                        $item_schema['suitableForDiet'] = 'https://schema.org/VeganDiet';
                    }
                    $menu_items_schema[] = $item_schema;
                }

                if (!empty($menu_items_schema)) {
                    $sections[] = [
                        '@type'       => 'MenuSection',
                        'name'        => (string)$category['name'],
                        'hasMenuItem' => $menu_items_schema,
                    ];
                }
            }
        } catch (Throwable $e) {
            error_log('Error armando schema MenuSection: ' . $e->getMessage());
            return [];
        }
        return $sections;
    }
}

if (!function_exists('rrbbBuildRestaurantSchema')) {
    function rrbbBuildRestaurantSchema(array $opening_hours_schema, array $menu_sections = [], bool $menuRefOnly = false, bool $includeAggregateRating = false): array {
        $schema = [
            '@context'            => 'https://schema.org',
            '@type'               => 'Restaurant',
            '@id'                 => 'https://arrabbiata.com.ar/#restaurant',
            'name'                => 'Arrabbiata',
            'alternateName'       => 'Pizzería Arrabbiata',
            'description'         => 'Pizzería Arrabbiata, la mejor pizza de Alberdi. Auténticas pizzas estilo napolitano con ingredientes locales de Córdoba, en 27 de Abril 798, barrio Alberdi, Córdoba Capital.',
            'url'                 => 'https://arrabbiata.com.ar/',
            'logo'                => 'https://arrabbiata.com.ar/Uploads/logolindo.png',
            'image'               => [
                'https://arrabbiata.com.ar/Uploads/Img005.webp',
                'https://arrabbiata.com.ar/Uploads/Img003.webp',
                'https://arrabbiata.com.ar/Uploads/Img002.webp',
                'https://arrabbiata.com.ar/Uploads/Img001.webp',
                'https://arrabbiata.com.ar/Uploads/Img004.webp',
            ],
            'telephone'           => '+5493517548030',
            'email'               => 'prontoarrabbiata@gmail.com',
            'priceRange'          => '$$',
            'servesCuisine'       => ['Italiana', 'Pizza Napolitana', 'Pizzería'],
            'acceptsReservations' => false,
            'paymentAccepted'     => 'Efectivo, Transferencia, Tarjeta de Débito, Tarjeta de Crédito, Mercado Pago',
            'currenciesAccepted'  => 'ARS',
            'address'             => [
                '@type'           => 'PostalAddress',
                'streetAddress'   => '27 de Abril 798',
                'addressLocality' => 'Córdoba',
                'addressRegion'   => 'Córdoba',
                'postalCode'      => 'X5000',
                'addressCountry'  => 'AR',
            ],
            'geo'                 => [
                '@type'     => 'GeoCoordinates',
                'latitude'  => -31.413920,
                'longitude' => -64.197666,
            ],
            'areaServed'          => [
                ['@type' => 'City', 'name' => 'Córdoba'],
                ['@type' => 'Place', 'name' => 'Barrio Alberdi, Córdoba'],
            ],
            'hasMap'              => 'https://maps.app.goo.gl/8QyHubKUr5CT2bC68',
            'sameAs'              => [
                'https://www.instagram.com/arrabbiata.pizza',
                'https://maps.app.goo.gl/8QyHubKUr5CT2bC68',
            ],
        ];

        if (!empty($opening_hours_schema)) {
            $schema['openingHoursSpecification'] = $opening_hours_schema;
        }

        if ($includeAggregateRating) {
            $rating = rrbbGetAggregateRating();
            if ($rating !== null) {
                $schema['aggregateRating'] = $rating;
            }
        }

        if ($menuRefOnly) {
            $schema['hasMenu'] = [
                '@type' => 'Menu',
                '@id'   => 'https://carta.arrabbiata.com.ar/#menu',
                'url'   => 'https://carta.arrabbiata.com.ar/',
            ];
        } elseif (!empty($menu_sections)) {
            $schema['hasMenu'] = [
                '@type'          => 'Menu',
                '@id'            => 'https://carta.arrabbiata.com.ar/#menu',
                'name'           => 'Carta Pizzería Arrabbiata',
                'url'            => 'https://carta.arrabbiata.com.ar/',
                'inLanguage'     => 'es-AR',
                'hasMenuSection' => $menu_sections,
            ];
        } else {
            $schema['menu'] = 'https://carta.arrabbiata.com.ar/';
        }

        return $schema;
    }
}

if (!function_exists('rrbbBuildStoreSchema')) {
    /**
     * Construye JSON-LD `ItemList` de `Product` para tienda.arrabbiata.com.ar.
     */
    function rrbbBuildStoreSchema(array $store_categories, array $store_items_by_cat, array $variants_by_item = [], string $storeUrl = 'https://tienda.arrabbiata.com.ar/'): array {
        $elements = [];
        $pos = 1;

        foreach ($store_categories as $cat) {
            $items = $store_items_by_cat[$cat['id']] ?? [];
            foreach ($items as $it) {
                $iid      = (int)$it['id'];
                $vars     = $variants_by_item[$iid] ?? [];
                $soldout  = empty($vars) && ($it['secondary_price'] !== null && (float)$it['secondary_price'] <= 0);
                $avail    = $soldout ? 'https://schema.org/OutOfStock' : 'https://schema.org/InStock';
                $itemSlug = 'producto-' . rrbbSlugify((string)$it['name'], 'item') . '-' . $iid;
                $itemUrl  = rtrim($storeUrl, '/') . '/#' . $itemSlug;

                $prod = [
                    '@type' => 'Product',
                    'name'  => (string)$it['name'],
                    'url'   => $itemUrl,
                    'brand' => [
                        '@type' => 'Brand',
                        'name'  => 'Arrabbiata',
                    ],
                ];

                $desc = trim((string)preg_replace('/\s+/', ' ', strip_tags((string)($it['description'] ?? ''))));
                if ($desc !== '') {
                    $prod['description'] = $desc;
                }

                $absImg = rrbbNormalizeAbsUrl((string)($it['image_url'] ?? ''));
                if ($absImg !== '') {
                    $prod['image'] = $absImg;
                }

                $offers = rrbbBuildItemOffersSchema($it, $vars, $avail, $itemUrl);
                if ($offers !== null) {
                    $prod['offers'] = $offers;
                }

                $elements[] = [
                    '@type'    => 'ListItem',
                    'position' => $pos++,
                    'item'     => $prod,
                ];
            }
        }

        return [
            '@context'        => 'https://schema.org',
            '@type'           => 'ItemList',
            'name'            => 'Tienda Online — Pizzería Arrabbiata',
            'url'             => $storeUrl,
            'numberOfItems'   => count($elements),
            'itemListElement' => $elements,
        ];
    }
}

if (!function_exists('rrbbBuildSitemapUrls')) {
    /**
     * Genera las entradas únicas e indexables para sitemap.xml con fechas reales independientes.
     */
    function rrbbBuildSitemapUrls(PDO $pdo, ?string $baseDir = null): array {
        $root  = rtrim($baseDir ?? __DIR__, '/\\');
        $tz    = new DateTimeZone('America/Argentina/Cordoba');
        $today = (new DateTimeImmutable('today', $tz))->format('Y-m-d');

        $clampDate = static function (?string $raw) use ($today): ?string {
            if ($raw === null) return null;
            $d = substr(trim($raw), 0, 10);
            if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $d)) return null;
            return ($d > $today) ? $today : $d;
        };

        $fileMaxDate = static function (array $paths) use ($tz, $today): ?string {
            $maxTs = 0;
            foreach ($paths as $p) {
                if (is_file($p)) {
                    $mt = (int)@filemtime($p);
                    if ($mt > $maxTs) $maxTs = $mt;
                }
            }
            if ($maxTs <= 0) return null;
            $d = (new DateTimeImmutable('@' . $maxTs))->setTimezone($tz)->format('Y-m-d');
            return ($d > $today) ? $today : $d;
        };

        $settingsMeta = [];
        try {
            $st = $pdo->query("
                SELECT setting_key, setting_value, updated_at
                FROM site_settings
                WHERE setting_key IN (
                    'home_last_modified',
                    'carta_last_modified',
                    'tienda_last_modified',
                    'archivo_last_modified',
                    'home_config'
                )
            ");
            foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $row) {
                $settingsMeta[(string)$row['setting_key']] = [
                    'val' => (string)$row['setting_value'],
                    'upd' => (string)($row['updated_at'] ?? ''),
                ];
            }
        } catch (Throwable $e) {}

        // Home: prioridad setting explícito home_last_modified -> updated_at de home_config -> mtime archivos Home
        $homeLastmod = $clampDate($settingsMeta['home_last_modified']['val'] ?? null)
            ?? $clampDate($settingsMeta['home_config']['upd'] ?? null)
            ?? $fileMaxDate([$root . '/index.php', $root . '/home.css', $root . '/_home_carta_resumen.php']);

        // Carta: prioridad carta_last_modified -> mtime de carta/index.php y _carta_data.php
        $cartaLastmod = $clampDate($settingsMeta['carta_last_modified']['val'] ?? null)
            ?? $fileMaxDate([$root . '/carta/index.php', $root . '/_carta_data.php']);

        // Tienda: incluir solo si tiene productos visibles activos (no secretos)
        $hasVisibleStore = false;
        try {
            $cnt = (int)$pdo->query("
                SELECT COUNT(*)
                FROM menu_items mi
                JOIN categories c ON mi.category_id = c.id
                WHERE mi.is_visible = 1
                  AND (mi.is_secret_menu IS NULL OR mi.is_secret_menu = 0)
                  AND LOWER(c.name) LIKE '%tienda%'
            ")->fetchColumn();
            $hasVisibleStore = ($cnt > 0);
        } catch (Throwable $e) {
            $hasVisibleStore = false;
        }
        $tiendaLastmod = $clampDate($settingsMeta['tienda_last_modified']['val'] ?? null)
            ?? $fileMaxDate([$root . '/tienda/index.php', $root . '/_store_data.php']);

        // Archivo y pizzas históricas
        if (!function_exists('rrbbArchivoLoadCatalog') && is_file($root . '/_archivo_data.php')) {
            require_once $root . '/_archivo_data.php';
        }
        $catalog = function_exists('rrbbArchivoLoadCatalog')
            ? rrbbArchivoLoadCatalog($pdo, $root . '/data', $root)
            : ['pizzas' => []];

        $latestPizzaDate = null;
        foreach ($catalog['pizzas'] as $pz) {
            $pl = $clampDate((string)($pz['lastmod'] ?? ''));
            if ($pl !== null && ($latestPizzaDate === null || $pl > $latestPizzaDate)) {
                $latestPizzaDate = $pl;
            }
        }
        $jsonFiles       = glob($root . '/data/pizzas_semana_*.json') ?: [];
        $archivoFallback = $latestPizzaDate ?? $fileMaxDate(array_merge([$root . '/archivo.php'], $jsonFiles));
        $archivoLastmod  = $clampDate($settingsMeta['archivo_last_modified']['val'] ?? null) ?? $archivoFallback;
        if ($latestPizzaDate !== null && ($archivoLastmod === null || $latestPizzaDate > $archivoLastmod)) {
            $archivoLastmod = $latestPizzaDate;
        }

        $urls = [];
        $seen = [];
        $addUrl = static function (string $loc, ?string $lastmod, string $changefreq, string $priority) use (&$urls, &$seen): void {
            if (!preg_match('#^https://#i', $loc) || strpos($loc, '?') !== false) return;
            if (isset($seen[$loc])) return;
            $seen[$loc] = true;
            $entry = [
                'loc'        => $loc,
                'changefreq' => $changefreq,
                'priority'   => $priority,
            ];
            if ($lastmod !== null) {
                $entry['lastmod'] = $lastmod;
            }
            $urls[] = $entry;
        };

        $addUrl('https://arrabbiata.com.ar/', $homeLastmod, 'weekly', '1.0');
        $addUrl('https://carta.arrabbiata.com.ar/', $cartaLastmod, 'weekly', '0.9');
        if ($hasVisibleStore) {
            $addUrl('https://tienda.arrabbiata.com.ar/', $tiendaLastmod, 'weekly', '0.8');
        }
        $addUrl('https://arrabbiata.com.ar/archivo', $archivoLastmod, 'weekly', '0.8');

        foreach ($catalog['pizzas'] as $pz) {
            if (!function_exists('rrbbArchivoIsIndexablePizza') || !rrbbArchivoIsIndexablePizza($pz)) {
                continue;
            }
            $canonical = (string)($pz['canonical_url'] ?? ('https://arrabbiata.com.ar' . (string)($pz['url_path'] ?? '')));
            $pzLastmod = $clampDate((string)($pz['lastmod'] ?? '')) ?? $archivoLastmod;
            $addUrl(
                $canonical,
                $pzLastmod,
                !empty($pz['is_current']) ? 'weekly' : 'yearly',
                '0.7'
            );
        }

        return $urls;
    }
}

if (!function_exists('rrbbBuildArchivoCollectionSchemas')) {
    /**
     * Genera JSON-LD para la galería /archivo: CollectionPage, BreadcrumbList e ItemList de fichas indexables.
     */
    function rrbbBuildArchivoCollectionSchemas(array $pizzas, string $baseUrl = 'https://arrabbiata.com.ar'): array {
        $base       = rtrim($baseUrl, '/');
        $archivoUrl = $base . '/archivo';

        $collection = [
            '@context'    => 'https://schema.org',
            '@type'       => 'CollectionPage',
            'name'        => 'Archivo de Pizzas de la Semana — Pizzería Arrabbiata',
            'description' => 'Galería histórica de las pizzas especiales de cada semana en Pizzería Arrabbiata (Alberdi, Córdoba). Filtrá por ingredientes y puntuá tus favoritas.',
            'url'         => $archivoUrl,
            'inLanguage'  => 'es-AR',
            'isPartOf'    => [
                '@type' => 'WebSite',
                'name'  => 'Pizzería Arrabbiata',
                'url'   => $base . '/',
            ],
        ];

        $breadcrumb = [
            '@context'        => 'https://schema.org',
            '@type'           => 'BreadcrumbList',
            'itemListElement' => [
                [
                    '@type'    => 'ListItem',
                    'position' => 1,
                    'name'     => 'Pizzería Arrabbiata',
                    'item'     => $base . '/',
                ],
                [
                    '@type'    => 'ListItem',
                    'position' => 2,
                    'name'     => 'Archivo de Pizzas',
                    'item'     => $archivoUrl,
                ],
            ],
        ];

        $elements = [];
        $pos      = 1;
        foreach ($pizzas as $pz) {
            if (!is_array($pz)) continue;
            if (function_exists('rrbbArchivoIsIndexablePizza') && !rrbbArchivoIsIndexablePizza($pz)) {
                continue;
            }
            $uPath = trim((string)($pz['url_path'] ?? ''));
            if ($uPath === '') continue;
            $elements[] = [
                '@type'    => 'ListItem',
                'position' => $pos++,
                'name'     => (string)$pz['name'],
                'url'      => $base . $uPath,
            ];
            if (count($elements) >= 24) break;
        }

        $schemas = [$collection, $breadcrumb];
        if (!empty($elements)) {
            $schemas[] = [
                '@context'        => 'https://schema.org',
                '@type'           => 'ItemList',
                'name'            => 'Ediciones destacadas del Archivo de Pizzas de la Semana',
                'url'             => $archivoUrl,
                'numberOfItems'   => count($elements),
                'itemListElement' => $elements,
            ];
        }

        return $schemas;
    }
}

if (!function_exists('rrbbBuildArchivoPizzaSchemas')) {
    /**
     * Genera JSON-LD para una ficha individual /archivo/{año}/{slug}:
     * WebPage (con mainEntity MenuItem real, sin ofertas ni ratings inventados) y BreadcrumbList.
     */
    function rrbbBuildArchivoPizzaSchemas(array $pizza, string $baseUrl = 'https://arrabbiata.com.ar'): array {
        $base       = rtrim($baseUrl, '/');
        $archivoUrl = $base . '/archivo';
        $uPath      = trim((string)($pizza['url_path'] ?? ''));
        $pageUrl    = ($uPath !== '') ? ($base . $uPath) : $archivoUrl;
        $name       = trim((string)($pizza['name'] ?? 'Pizza de la semana'));
        $desc       = trim((string)($pizza['description'] ?? ''));

        $menuItem = [
            '@type' => 'MenuItem',
            'name'  => $name,
            'url'   => $pageUrl,
        ];
        if ($desc !== '') {
            $menuItem['description'] = $desc;
        }
        if (!empty($pizza['has_photo']) && !empty($pizza['img'])) {
            $absImg = rrbbNormalizeAbsUrl((string)$pizza['img']);
            if ($absImg !== '') {
                $menuItem['image'] = $absImg;
            }
        }
        if (!empty($pizza['has_vegan'])) {
            $menuItem['suitableForDiet'] = 'https://schema.org/VeganDiet';
        } elseif (!empty($pizza['is_vegetarian'])) {
            $menuItem['suitableForDiet'] = 'https://schema.org/VegetarianDiet';
        }

        $webPage = [
            '@context'      => 'https://schema.org',
            '@type'         => 'WebPage',
            'name'          => $name . ' (' . (int)($pizza['year'] ?? 0) . ') — Archivo Pizzería Arrabbiata',
            'url'           => $pageUrl,
            'inLanguage'    => 'es-AR',
            'isPartOf'      => [
                '@type' => 'WebSite',
                'name'  => 'Pizzería Arrabbiata',
                'url'   => $base . '/',
            ],
            'mainEntity'    => $menuItem,
        ];
        if ($desc !== '') {
            $webPage['description'] = $desc;
        }
        if (!empty($pizza['lastmod']) && preg_match('/^\d{4}-\d{2}-\d{2}$/', (string)$pizza['lastmod'])) {
            $webPage['dateModified'] = (string)$pizza['lastmod'];
        }
        if (!empty($pizza['week_start']) && preg_match('/^\d{4}-\d{2}-\d{2}$/', (string)$pizza['week_start'])) {
            $webPage['datePublished'] = (string)$pizza['week_start'];
        }

        $breadcrumb = [
            '@context'        => 'https://schema.org',
            '@type'           => 'BreadcrumbList',
            'itemListElement' => [
                [
                    '@type'    => 'ListItem',
                    'position' => 1,
                    'name'     => 'Pizzería Arrabbiata',
                    'item'     => $base . '/',
                ],
                [
                    '@type'    => 'ListItem',
                    'position' => 2,
                    'name'     => 'Archivo de Pizzas',
                    'item'     => $archivoUrl,
                ],
                [
                    '@type'    => 'ListItem',
                    'position' => 3,
                    'name'     => $name,
                    'item'     => $pageUrl,
                ],
            ],
        ];

        return [$webPage, $breadcrumb];
    }
}


