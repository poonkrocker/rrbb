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
     * Si existe la miniatura `-400.webp` generada por editor.php en el servidor, arma `srcset` 400w / 800w.
     */
    function rrbbBuildImageSrcset(string $rawImageUrl): array {
        $abs = rrbbNormalizeAbsUrl($rawImageUrl);
        if ($abs === '') {
            return ['src' => '', 'srcset' => '', 'sizes' => ''];
        }

        $srcset = '';
        $sizes  = '';

        if (preg_match('/^(https:\/\/arrabbiata\.com\.ar)(\/Uploads\/[a-zA-Z0-9_\-\.]+)\.webp$/i', $abs, $m)) {
            $relThumb = $m[2] . '-400.webp';
            $docRoot  = rtrim((string)($_SERVER['DOCUMENT_ROOT'] ?? ''), '/');
            $candidates = [];
            if ($docRoot !== '') {
                $candidates[] = $docRoot . $relThumb;
                $candidates[] = dirname($docRoot) . $relThumb;
            }
            $candidates[] = __DIR__ . $relThumb;
            $candidates[] = dirname(__DIR__) . $relThumb;

            foreach ($candidates as $diskPath) {
                if (@is_file($diskPath)) {
                    $absThumb = $m[1] . $relThumb;
                    $srcset   = $absThumb . ' 400w, ' . $abs . ' 800w';
                    $sizes    = '(max-width: 600px) 170px, (max-width: 900px) 220px, 260px';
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

        $rating = isset($data['rating']) ? round((float)$data['rating'], 1) : 0.0;
        $count  = isset($data['count'])  ? (int)$data['count'] : 0;
        if ($rating <= 0 || $rating > 5 || $count <= 0) return null;

        return [
            '@type'       => 'AggregateRating',
            'ratingValue' => (string)$rating,
            'reviewCount' => $count,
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
    function rrbbBuildRestaurantSchema(array $opening_hours_schema, array $menu_sections = [], bool $menuRefOnly = false): array {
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
            'openingHoursSpecification' => $opening_hours_schema,
            'sameAs'              => [
                'https://www.instagram.com/arrabbiata.pizza',
                'https://maps.app.goo.gl/8QyHubKUr5CT2bC68',
            ],
        ];

        $rating = rrbbGetAggregateRating();
        if ($rating !== null) {
            $schema['aggregateRating'] = $rating;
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
