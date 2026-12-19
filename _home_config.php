<?php
/**
 * _home_config.php — Configuración editable del Home (index.php) persistida
 *                    como JSON en site_settings (setting_key = 'home_config').
 *
 * No requiere cambios de esquema en la base de datos. Si todavía no existe
 * configuración guardada, devuelve los valores exactos por defecto del rediseño.
 */

if (!function_exists('rrbbHomeSectionDefinitions')) {
function rrbbHomeSectionDefinitions(): array {
    return [
        'nosotros'  => [
            'label' => '¿Qué hacemos? y Galería',
            'desc'  => 'Historia del local, 2 fotos destacadas y galería de fotos.',
            'nav'   => 'Nosotros',
            'href'  => '#nosotros',
        ],
        'semanales' => [
            'label' => 'Carrusel de Pizzas de la semana',
            'desc'  => 'Carrusel con ficha sobreimpresa: muestra una cantidad configurable al azar en cada visita de las pizzas semanales que elijas.',
            'nav'   => 'Semanales',
            'href'  => '#semanales',
        ],
        'carta'     => [
            'label' => 'Carta resumida',
            'desc'  => 'Pizza de la semana, clásicas de la casa, novedades y chips hacia la carta.',
            'nav'   => 'Carta',
            'href'  => '#carta',
        ],
        'resenas'   => [
            'label' => 'Reseñas de Google',
            'desc'  => 'Franja discreta con calificación y enlace a reseñas (se oculta si no hay caché).',
            'nav'   => '',
            'href'  => '',
        ],
        'tienda'    => [
            'label' => 'Tienda (si hay productos)',
            'desc'  => 'Solo se muestra automáticamente cuando hay productos visibles en la categoría Tienda.',
            'nav'   => 'Tienda',
            'href'  => '#tienda',
        ],
        'ubicacion' => [
            'label' => 'Ubicación y horarios',
            'desc'  => 'Mapa de Google Maps, dirección, horarios, WhatsApp y contacto.',
            'nav'   => 'Ubicación',
            'href'  => '#ubicacion',
        ],
    ];
}}

if (!function_exists('rrbbDefaultHomeConfig')) {
function rrbbDefaultHomeConfig(): array {
    return [
        'hero' => [
            'video_url'          => 'https://arrabbiata.com.ar/Uploads/pizzitaloop.mp4',
            'poster_url'         => 'https://arrabbiata.com.ar/Uploads/Img005.webp',
            'logo_url'           => 'https://arrabbiata.com.ar/Uploads/logolindo.png',
            'h1'                 => 'LA MEJOR PIZZA DE ALBERDI',
            'subtitle'           => 'Pizzas estilo napolitano con ingredientes de Córdoba · 27 de Abril 798, Alberdi',
            'cta_primary_text'   => 'Pedir ahora',
            'cta_secondary_text' => 'Cómo llegar',
            'show_video'         => true,
            'show_status_chip'   => true,
        ],
        'nosotros' => [
            'title'      => '¿Qué hacemos?',
            'paragraphs' => [
                'Hacemos pizzas estilo napolitano en un sentido muy amplio del término. Nuestros castigadísimos hornitos eléctricos tuneados nos permiten hacer un estilo propio de inspiración napolitana pero de pizzas auténticas y originales.',
                'Somos obsesivos en la búsqueda de los mejores ingredientes y tratamos siempre de usar materias primas locales de la provincia de Córdoba, porque realmente creemos que es importante darle valor a las maravillas que crecen en nuestra tierra.',
                'Cada semana proponemos una nueva pizza y estamos constantemente en la búsqueda de mejorar nuestra propuesta con una profunda atención al detalle.',
            ],
            'featured_photos' => [
                [
                    'url' => 'https://arrabbiata.com.ar/Uploads/Img005.webp',
                    'alt' => 'Pizza artesanal estilo napolitano recién horneada en Pizzería Arrabbiata, Alberdi, Córdoba',
                ],
                [
                    'url' => 'https://arrabbiata.com.ar/Uploads/Img002.webp',
                    'alt' => 'Interior y mostrador de Pizzería Arrabbiata en 27 de Abril 798, barrio Alberdi',
                ],
            ],
            'gallery_title'  => 'Nuestro local y nuestras pizzas',
            'gallery_photos' => [
                [
                    'url' => 'https://arrabbiata.com.ar/Uploads/Img003.webp',
                    'alt' => 'Pizzas con ingredientes locales de la provincia de Córdoba en Arrabbiata',
                ],
                [
                    'url' => 'https://arrabbiata.com.ar/Uploads/Img001.webp',
                    'alt' => 'Masa de fermentación lenta y borde aireado estilo napolitano en Arrabbiata Córdoba',
                ],
                [
                    'url' => 'https://arrabbiata.com.ar/Uploads/Img004.webp',
                    'alt' => 'Especialidad semanal de pizza en Pizzería Arrabbiata, Córdoba Capital',
                ],
            ],
        ],
        'semanales' => [
            'title'            => 'Pizzas de la semana',
            'subtitle'         => 'Cada jueves a domingo encendemos el horno con una edición limitada fuera de carta. Estas son algunas de las que pasaron por Arrabbiata.',
            'cta_text'         => 'Explorar el archivo completo',
            'show_cta'         => true,
            'show_ingredients' => true,
            'autoplay'         => true,
            'max_items'        => 6,
            'pizza_keys'       => [],
        ],
        'carta' => [
            'title'               => 'Nuestra Carta',
            'subtitle'            => 'Un adelanto de lo que sale del horno. Armá tu pedido en la carta completa.',
            'weekly_title'        => 'Pizza de la semana',
            'featured_title'      => 'Clásicas de la casa',
            'new_title'           => 'Novedades',
            'cta_text'            => 'Ver la carta completa y pedir',
            'featured_ids'        => [4, 6, 10, 12, 11],
            'new_limit'           => 3,
            'show_category_chips' => true,
        ],
        'resenas' => [
            'cta_text' => 'Ver reseñas en Google',
        ],
        'ubicacion' => [
            'title'         => 'Ubicación y horarios',
            'cta_maps_text' => 'Cómo llegar',
            'cta_wa_text'   => 'Escribir por WhatsApp',
        ],
        'sticky_cta' => [
            'enabled'     => true,
            'label'       => 'Pizzería Arrabbiata',
            'button_text' => 'Pedir ahora',
        ],
        'section_order'   => ['nosotros', 'semanales', 'carta', 'resenas', 'tienda', 'ubicacion'],
        'hidden_sections' => [],
    ];
}}

if (!function_exists('rrbbHomeAllowedMediaHosts')) {
function rrbbHomeAllowedMediaHosts(): array {
    $hosts = [
        'arrabbiata.com.ar',
        'www.arrabbiata.com.ar',
        'carta.arrabbiata.com.ar',
        'tienda.arrabbiata.com.ar',
        'lafamosa.com.ar',
        'www.lafamosa.com.ar',
        'lh3.googleusercontent.com',
    ];
    if (isset($GLOBALS['config']['home']['allowed_media_hosts']) && is_array($GLOBALS['config']['home']['allowed_media_hosts'])) {
        foreach ($GLOBALS['config']['home']['allowed_media_hosts'] as $h) {
            $h = strtolower(trim((string)$h));
            if ($h !== '' && !in_array($h, $hosts, true)) {
                $hosts[] = $h;
            }
        }
    }
    return $hosts;
}}

if (!function_exists('rrbbSanitizeHomeUrl')) {
function rrbbSanitizeHomeUrl(string $url, string $fallback = '', string $kind = 'any'): string {
    $u = trim($url);
    if ($u === '') return $fallback;
    if (preg_match('/[\x00-\x1f\x7f\\\\]/', $u)) return $fallback;
    if (strpos($u, '..') !== false) return $fallback;
    if (strpos($u, '//') === 0) return $fallback;
    if (preg_match('/^(javascript|data|vbscript|file|blob|ftp):/i', $u)) return $fallback;

    $imgExts = ['webp', 'png', 'jpg', 'jpeg', 'gif', 'ico'];
    $vidExts = ['mp4', 'webm'];

    // Rutas locales seguras
    if ($u[0] === '/' || preg_match('#^(Uploads|Images|images)/#', $u)) {
        $norm = '/' . ltrim($u, '/');
        if ($kind === 'link') {
            if (preg_match('#^/(carta/?|tienda/?|archivo(/[0-9]{4}/[A-Za-z0-9_-]+)?|index\.php)?$#', $norm)) {
                return $norm;
            }
            return $fallback;
        }
        if (!preg_match('#^/(Uploads|Images|images)/[a-zA-Z0-9._/-]+$#', $norm)) {
            return $fallback;
        }
        if (strpos($norm, '//') !== false) {
            return $fallback;
        }
        $ext = strtolower(pathinfo($norm, PATHINFO_EXTENSION));
        if ($kind === 'image' && !in_array($ext, $imgExts, true)) return $fallback;
        if ($kind === 'video' && !in_array($ext, $vidExts, true)) return $fallback;
        if ($kind === 'any' && !in_array($ext, array_merge($imgExts, $vidExts), true)) return $fallback;
        return $norm;
    }

    if ($kind === 'link' && preg_match('/^#[a-zA-Z0-9_-]+$/', $u)) {
        return $u;
    }

    // Solo URLs HTTPS externas autorizadas (sin credenciales ni puertos no estándar)
    if (!preg_match('#^https://#i', $u)) {
        return $fallback;
    }
    $parts = @parse_url($u);
    if (!is_array($parts)) return $fallback;
    $scheme = strtolower((string)($parts['scheme'] ?? ''));
    $host   = strtolower(trim((string)($parts['host'] ?? ''), '.'));
    if ($scheme !== 'https' || $host === '') return $fallback;
    if (isset($parts['user']) || isset($parts['pass']) || isset($parts['port'])) return $fallback;

    if ($kind === 'link') {
        $linkHosts = array_merge(rrbbHomeAllowedMediaHosts(), [
            'maps.app.goo.gl', 'goo.gl', 'maps.google.com', 'www.google.com',
            'wa.me', 'api.whatsapp.com', 'instagram.com', 'www.instagram.com',
        ]);
        return in_array($host, $linkHosts, true) ? $u : $fallback;
    }

    if (!in_array($host, rrbbHomeAllowedMediaHosts(), true)) {
        return $fallback;
    }

    $path = (string)($parts['path'] ?? '');
    if ($host !== 'lh3.googleusercontent.com') {
        $ext = strtolower(pathinfo($path, PATHINFO_EXTENSION));
        if ($kind === 'image' && !in_array($ext, $imgExts, true)) return $fallback;
        if ($kind === 'video' && !in_array($ext, $vidExts, true)) return $fallback;
        if ($kind === 'any' && !in_array($ext, array_merge($imgExts, $vidExts), true)) return $fallback;
    }

    return $u;
}}

if (!function_exists('rrbbCleanHomeText')) {
function rrbbCleanHomeText($val, string $fallback = '', int $maxLen = 300): string {
    if (!is_string($val) && !is_numeric($val)) return $fallback;
    $t = trim(preg_replace('/\s+/u', ' ', (string)$val) ?? '');
    if ($t === '') return $fallback;
    if (mb_strlen($t, 'UTF-8') > $maxLen) {
        $t = mb_substr($t, 0, $maxLen, 'UTF-8');
    }
    return $t;
}}

if (!function_exists('rrbbNormalizeHomeConfig')) {
function rrbbNormalizeHomeConfig(array $raw): array {
    $def = rrbbDefaultHomeConfig();
    $validSections = array_keys(rrbbHomeSectionDefinitions());

    $hRaw = is_array($raw['hero'] ?? null) ? $raw['hero'] : [];
    $hero = [
        'video_url'          => rrbbSanitizeHomeUrl((string)($hRaw['video_url'] ?? ''), $def['hero']['video_url'], 'video'),
        'poster_url'         => rrbbSanitizeHomeUrl((string)($hRaw['poster_url'] ?? ''), $def['hero']['poster_url'], 'image'),
        'logo_url'           => rrbbSanitizeHomeUrl((string)($hRaw['logo_url'] ?? ''), $def['hero']['logo_url'], 'image'),
        'h1'                 => rrbbCleanHomeText($hRaw['h1'] ?? null, $def['hero']['h1'], 120),
        'subtitle'           => rrbbCleanHomeText($hRaw['subtitle'] ?? null, $def['hero']['subtitle'], 220),
        'cta_primary_text'   => rrbbCleanHomeText($hRaw['cta_primary_text'] ?? null, $def['hero']['cta_primary_text'], 50),
        'cta_secondary_text' => rrbbCleanHomeText($hRaw['cta_secondary_text'] ?? null, $def['hero']['cta_secondary_text'], 50),
        'show_video'         => array_key_exists('show_video', $hRaw) ? (bool)$hRaw['show_video'] : $def['hero']['show_video'],
        'show_status_chip'   => array_key_exists('show_status_chip', $hRaw) ? (bool)$hRaw['show_status_chip'] : $def['hero']['show_status_chip'],
    ];

    $nRaw = is_array($raw['nosotros'] ?? null) ? $raw['nosotros'] : [];
    $paragraphs = [];
    if (isset($nRaw['paragraphs']) && is_array($nRaw['paragraphs'])) {
        foreach ($nRaw['paragraphs'] as $p) {
            $cleanP = trim((string)$p);
            if ($cleanP !== '') {
                $paragraphs[] = mb_substr($cleanP, 0, 1200, 'UTF-8');
            }
        }
    }
    if (empty($paragraphs)) {
        $paragraphs = $def['nosotros']['paragraphs'];
    }

    $featPhotos = [];
    if (isset($nRaw['featured_photos']) && is_array($nRaw['featured_photos'])) {
        foreach (array_slice($nRaw['featured_photos'], 0, 2) as $idx => $ph) {
            if (!is_array($ph)) continue;
            $defPh = $def['nosotros']['featured_photos'][$idx] ?? ['url' => '', 'alt' => 'Pizzería Arrabbiata'];
            $u = rrbbSanitizeHomeUrl((string)($ph['url'] ?? ''), '', 'image');
            if ($u !== '') {
                $featPhotos[] = [
                    'url' => $u,
                    'alt' => rrbbCleanHomeText($ph['alt'] ?? null, $defPh['alt'], 220),
                ];
            }
        }
    }
    if (empty($featPhotos) && !array_key_exists('featured_photos', $nRaw)) {
        $featPhotos = $def['nosotros']['featured_photos'];
    }

    $galleryPhotos = [];
    if (isset($nRaw['gallery_photos']) && is_array($nRaw['gallery_photos'])) {
        foreach (array_slice($nRaw['gallery_photos'], 0, 12) as $ph) {
            if (!is_array($ph)) continue;
            $u = rrbbSanitizeHomeUrl((string)($ph['url'] ?? ''), '', 'image');
            if ($u !== '') {
                $galleryPhotos[] = [
                    'url' => $u,
                    'alt' => rrbbCleanHomeText($ph['alt'] ?? null, 'Pizzería Arrabbiata, Alberdi, Córdoba', 220),
                ];
            }
        }
    } elseif (!array_key_exists('gallery_photos', $nRaw)) {
        $galleryPhotos = $def['nosotros']['gallery_photos'];
    }

    $nosotros = [
        'title'           => rrbbCleanHomeText($nRaw['title'] ?? null, $def['nosotros']['title'], 100),
        'paragraphs'      => $paragraphs,
        'featured_photos' => $featPhotos,
        'gallery_title'   => rrbbCleanHomeText($nRaw['gallery_title'] ?? null, $def['nosotros']['gallery_title'], 100),
        'gallery_photos'  => $galleryPhotos,
    ];

    $semRaw = is_array($raw['semanales'] ?? null) ? $raw['semanales'] : [];
    $pizzaKeys = [];
    if (isset($semRaw['pizza_keys']) && is_array($semRaw['pizza_keys'])) {
        foreach ($semRaw['pizza_keys'] as $pk) {
            if (!is_scalar($pk)) continue;
            $cleanKey = preg_replace('/[^a-z0-9_-]/', '', strtolower(trim((string)$pk))) ?? '';
            if ($cleanKey === '' || strlen($cleanKey) > 96) continue;
            if (!in_array($cleanKey, $pizzaKeys, true)) {
                $pizzaKeys[] = $cleanKey;
            }
        }
    }
    $semMaxRaw   = $semRaw['max_items'] ?? null;
    $semMaxItems = (is_numeric($semMaxRaw) && (int)$semMaxRaw > 0)
        ? max(1, min(30, (int)$semMaxRaw))
        : (int)$def['semanales']['max_items'];
    $semanales = [
        'title'            => rrbbCleanHomeText($semRaw['title'] ?? null, $def['semanales']['title'], 100),
        'subtitle'         => rrbbCleanHomeText($semRaw['subtitle'] ?? null, $def['semanales']['subtitle'], 240),
        'cta_text'         => rrbbCleanHomeText($semRaw['cta_text'] ?? null, $def['semanales']['cta_text'], 80),
        'show_cta'         => array_key_exists('show_cta', $semRaw) ? (bool)$semRaw['show_cta'] : $def['semanales']['show_cta'],
        'show_ingredients' => array_key_exists('show_ingredients', $semRaw) ? (bool)$semRaw['show_ingredients'] : $def['semanales']['show_ingredients'],
        'autoplay'         => array_key_exists('autoplay', $semRaw) ? (bool)$semRaw['autoplay'] : $def['semanales']['autoplay'],
        'max_items'        => $semMaxItems,
        'pizza_keys'       => $pizzaKeys,
    ];

    $cRaw = is_array($raw['carta'] ?? null) ? $raw['carta'] : [];
    $featuredIds = [];
    if (isset($cRaw['featured_ids']) && is_array($cRaw['featured_ids'])) {
        foreach ($cRaw['featured_ids'] as $fid) {
            $idInt = (int)$fid;
            if ($idInt > 0 && !in_array($idInt, $featuredIds, true)) {
                $featuredIds[] = $idInt;
            }
        }
    } elseif (!array_key_exists('featured_ids', $cRaw)) {
        $featuredIds = $def['carta']['featured_ids'];
    }

    $newLimit = isset($cRaw['new_limit']) ? (int)$cRaw['new_limit'] : $def['carta']['new_limit'];
    $newLimit = max(0, min(6, $newLimit));

    $carta = [
        'title'               => rrbbCleanHomeText($cRaw['title'] ?? null, $def['carta']['title'], 100),
        'subtitle'            => rrbbCleanHomeText($cRaw['subtitle'] ?? null, $def['carta']['subtitle'], 220),
        'weekly_title'        => rrbbCleanHomeText($cRaw['weekly_title'] ?? null, $def['carta']['weekly_title'], 80),
        'featured_title'      => rrbbCleanHomeText($cRaw['featured_title'] ?? null, $def['carta']['featured_title'], 80),
        'new_title'           => rrbbCleanHomeText($cRaw['new_title'] ?? null, $def['carta']['new_title'], 80),
        'cta_text'            => rrbbCleanHomeText($cRaw['cta_text'] ?? null, $def['carta']['cta_text'], 80),
        'featured_ids'        => $featuredIds,
        'new_limit'           => $newLimit,
        'show_category_chips' => array_key_exists('show_category_chips', $cRaw) ? (bool)$cRaw['show_category_chips'] : $def['carta']['show_category_chips'],
    ];

    $rRaw = is_array($raw['resenas'] ?? null) ? $raw['resenas'] : [];
    $resenas = [
        'cta_text' => rrbbCleanHomeText($rRaw['cta_text'] ?? null, $def['resenas']['cta_text'], 80),
    ];

    $uRaw = is_array($raw['ubicacion'] ?? null) ? $raw['ubicacion'] : [];
    $ubicacion = [
        'title'         => rrbbCleanHomeText($uRaw['title'] ?? null, $def['ubicacion']['title'], 100),
        'cta_maps_text' => rrbbCleanHomeText($uRaw['cta_maps_text'] ?? null, $def['ubicacion']['cta_maps_text'], 60),
        'cta_wa_text'   => rrbbCleanHomeText($uRaw['cta_wa_text'] ?? null, $def['ubicacion']['cta_wa_text'], 60),
    ];

    $sRaw = is_array($raw['sticky_cta'] ?? null) ? $raw['sticky_cta'] : [];
    $stickyCta = [
        'enabled'     => array_key_exists('enabled', $sRaw) ? (bool)$sRaw['enabled'] : $def['sticky_cta']['enabled'],
        'label'       => rrbbCleanHomeText($sRaw['label'] ?? null, $def['sticky_cta']['label'], 60),
        'button_text' => rrbbCleanHomeText($sRaw['button_text'] ?? null, $def['sticky_cta']['button_text'], 40),
    ];

    // Orden de secciones: garantizar que contenga exactamente las claves válidas sin duplicados
    $order = [];
    if (isset($raw['section_order']) && is_array($raw['section_order'])) {
        foreach ($raw['section_order'] as $sec) {
            $k = (string)$sec;
            if (in_array($k, $validSections, true) && !in_array($k, $order, true)) {
                $order[] = $k;
            }
        }
    }
    foreach ($validSections as $sec) {
        if (!in_array($sec, $order, true)) {
            if ($sec === 'semanales') {
                $nosIdx = array_search('nosotros', $order, true);
                if ($nosIdx !== false) {
                    array_splice($order, (int)$nosIdx + 1, 0, ['semanales']);
                    continue;
                }
            }
            $order[] = $sec;
        }
    }

    $hidden = [];
    if (isset($raw['hidden_sections']) && is_array($raw['hidden_sections'])) {
        foreach ($raw['hidden_sections'] as $sec) {
            $k = (string)$sec;
            if (in_array($k, $validSections, true) && !in_array($k, $hidden, true)) {
                $hidden[] = $k;
            }
        }
    }

    return [
        'hero'            => $hero,
        'nosotros'        => $nosotros,
        'semanales'       => $semanales,
        'carta'           => $carta,
        'resenas'         => $resenas,
        'ubicacion'       => $ubicacion,
        'sticky_cta'      => $stickyCta,
        'section_order'   => $order,
        'hidden_sections' => $hidden,
    ];
}}

if (!function_exists('rrbbMergeHomeConfigFromPost')) {
/**
 * Combina cambios del editor Home preservando secciones omitidas en envíos parciales
 * y validando IDs de productos y claves históricas del Archivo contra datos reales.
 */
function rrbbMergeHomeConfigFromPost(array $existing, array $post, ?PDO $pdo = null): array {
    $cfg           = rrbbNormalizeHomeConfig($existing);
    $validSections = array_keys(rrbbHomeSectionDefinitions());

    $allowedGroups = ['layout', 'hero', 'nosotros', 'semanales', 'carta', 'resenas', 'ubicacion', 'sticky_cta'];
    $hasMarkers    = isset($post['home_form_sections']) && is_array($post['home_form_sections']) && !empty($post['home_form_sections']);
    $activeGroups  = [];

    if ($hasMarkers) {
        foreach ($post['home_form_sections'] as $g) {
            $g = (string)$g;
            if (in_array($g, $allowedGroups, true) && !in_array($g, $activeGroups, true)) {
                $activeGroups[] = $g;
            }
        }
        // resenas_cta_text vive dentro de card 6 junto con ubicacion
        if (in_array('ubicacion', $activeGroups, true) && !in_array('resenas', $activeGroups, true)) {
            $activeGroups[] = 'resenas';
        }
    } else {
        $groupKeys = [
            'layout'     => ['section_order', 'visible_sections'],
            'hero'       => ['hero_video_url', 'hero_poster_url', 'hero_logo_url', 'hero_h1', 'hero_subtitle', 'hero_cta_primary_text', 'hero_cta_secondary_text', 'hero_show_video', 'hero_show_status_chip'],
            'nosotros'   => ['nosotros_title', 'nosotros_paragraphs', 'nosotros_gallery_title', 'nos_feat_url', 'nos_gal_url'],
            'semanales'  => ['semanales_title', 'semanales_subtitle', 'semanales_cta_text', 'semanales_max_items', 'semanales_pizza_keys', 'semanales_show_cta', 'semanales_show_ingredients', 'semanales_autoplay'],
            'carta'      => ['carta_title', 'carta_subtitle', 'carta_weekly_title', 'carta_featured_title', 'carta_new_title', 'carta_cta_text', 'carta_new_limit', 'carta_featured_ids', 'carta_show_category_chips'],
            'resenas'    => ['resenas_cta_text'],
            'ubicacion'  => ['ubicacion_title', 'ubicacion_cta_maps_text', 'ubicacion_cta_wa_text'],
            'sticky_cta' => ['sticky_cta_enabled', 'sticky_cta_label', 'sticky_cta_button_text'],
        ];
        foreach ($groupKeys as $grp => $keys) {
            foreach ($keys as $k) {
                if (array_key_exists($k, $post)) {
                    $activeGroups[] = $grp;
                    break;
                }
            }
        }
    }

    if (in_array('layout', $activeGroups, true)) {
        if (isset($post['section_order']) && is_array($post['section_order'])) {
            $cfg['section_order'] = $post['section_order'];
        }
        if ($hasMarkers || isset($post['visible_sections'])) {
            $rawVisible = isset($post['visible_sections']) && is_array($post['visible_sections']) ? $post['visible_sections'] : [];
            $cleanVis   = array_values(array_intersect($validSections, array_map('strval', $rawVisible)));
            $cfg['hidden_sections'] = array_values(array_diff($validSections, $cleanVis));
        }
    }

    if (in_array('hero', $activeGroups, true)) {
        foreach (['video_url' => 'hero_video_url', 'poster_url' => 'hero_poster_url', 'logo_url' => 'hero_logo_url',
                  'h1' => 'hero_h1', 'subtitle' => 'hero_subtitle',
                  'cta_primary_text' => 'hero_cta_primary_text', 'cta_secondary_text' => 'hero_cta_secondary_text'] as $f => $pk) {
            if (array_key_exists($pk, $post)) {
                $cfg['hero'][$f] = (string)$post[$pk];
            }
        }
        if ($hasMarkers) {
            $cfg['hero']['show_video']       = !empty($post['hero_show_video']);
            $cfg['hero']['show_status_chip'] = !empty($post['hero_show_status_chip']);
        } else {
            if (array_key_exists('hero_show_video', $post)) $cfg['hero']['show_video'] = !empty($post['hero_show_video']);
            if (array_key_exists('hero_show_status_chip', $post)) $cfg['hero']['show_status_chip'] = !empty($post['hero_show_status_chip']);
        }
    }

    if (in_array('nosotros', $activeGroups, true)) {
        if (array_key_exists('nosotros_title', $post)) {
            $cfg['nosotros']['title'] = (string)$post['nosotros_title'];
        }
        if (array_key_exists('nosotros_gallery_title', $post)) {
            $cfg['nosotros']['gallery_title'] = (string)$post['nosotros_gallery_title'];
        }
        if (array_key_exists('nosotros_paragraphs', $post)) {
            $rawParaTxt = str_replace(["\r\n", "\r"], "\n", (string)$post['nosotros_paragraphs']);
            $paragraphs = array_values(array_filter(
                array_map('trim', preg_split("/\n\s*\n/", $rawParaTxt) ?: []),
                static fn(string $p): bool => $p !== ''
            ));
            if (!empty($paragraphs)) {
                $cfg['nosotros']['paragraphs'] = $paragraphs;
            }
        }
        if (isset($post['nos_feat_url']) && is_array($post['nos_feat_url'])) {
            $featAlts   = isset($post['nos_feat_alt']) && is_array($post['nos_feat_alt']) ? $post['nos_feat_alt'] : [];
            $featPhotos = [];
            foreach ($post['nos_feat_url'] as $idx => $u) {
                $u = trim((string)$u);
                if ($u !== '') {
                    $featPhotos[] = ['url' => $u, 'alt' => trim((string)($featAlts[$idx] ?? ''))];
                }
            }
            if (!empty($featPhotos)) {
                $cfg['nosotros']['featured_photos'] = $featPhotos;
            }
        }
        if (isset($post['nos_gal_url']) && is_array($post['nos_gal_url'])) {
            $galAlts   = isset($post['nos_gal_alt']) && is_array($post['nos_gal_alt']) ? $post['nos_gal_alt'] : [];
            $galPhotos = [];
            foreach ($post['nos_gal_url'] as $idx => $u) {
                $u = trim((string)$u);
                if ($u !== '') {
                    $galPhotos[] = ['url' => $u, 'alt' => trim((string)($galAlts[$idx] ?? ''))];
                }
            }
            $cfg['nosotros']['gallery_photos'] = $galPhotos;
        }
    }

    if (in_array('semanales', $activeGroups, true)) {
        foreach (['title' => 'semanales_title', 'subtitle' => 'semanales_subtitle', 'cta_text' => 'semanales_cta_text'] as $f => $pk) {
            if (array_key_exists($pk, $post)) {
                $cfg['semanales'][$f] = (string)$post[$pk];
            }
        }
        if (array_key_exists('semanales_max_items', $post)) {
            $cfg['semanales']['max_items'] = (int)$post['semanales_max_items'];
        }
        if ($hasMarkers) {
            $cfg['semanales']['show_cta']         = !empty($post['semanales_show_cta']);
            $cfg['semanales']['show_ingredients'] = !empty($post['semanales_show_ingredients']);
            $cfg['semanales']['autoplay']         = !empty($post['semanales_autoplay']);
        } else {
            if (array_key_exists('semanales_show_cta', $post)) $cfg['semanales']['show_cta'] = !empty($post['semanales_show_cta']);
            if (array_key_exists('semanales_show_ingredients', $post)) $cfg['semanales']['show_ingredients'] = !empty($post['semanales_show_ingredients']);
            if (array_key_exists('semanales_autoplay', $post)) $cfg['semanales']['autoplay'] = !empty($post['semanales_autoplay']);
        }
        if ($hasMarkers || isset($post['semanales_pizza_keys'])) {
            $rawKeys = isset($post['semanales_pizza_keys']) && is_array($post['semanales_pizza_keys'])
                ? array_values(array_map('strval', $post['semanales_pizza_keys']))
                : [];
            if (!function_exists('rrbbArchivoLoadCatalog') && is_file(__DIR__ . '/_archivo_data.php')) {
                require_once __DIR__ . '/_archivo_data.php';
            }
            if (function_exists('rrbbArchivoLoadCatalog')) {
                $cat       = rrbbArchivoLoadCatalog($pdo);
                $validKeys = [];
                foreach ($cat['pizzas'] ?? [] as $pz) {
                    if (!empty($pz['key'])) {
                        $pk = (string)$pz['key'];
                        $validKeys[strtolower($pk)] = $pk;
                        foreach ($pz['legacy_keys'] ?? [] as $lk) {
                            $lks = strtolower(trim((string)$lk));
                            if ($lks !== '' && !isset($validKeys[$lks])) {
                                $validKeys[$lks] = $pk;
                            }
                        }
                    }
                }
                $normalizedKeys = [];
                foreach ($rawKeys as $rk) {
                    $lk = strtolower(trim($rk));
                    if ($lk !== '' && isset($validKeys[$lk])) {
                        $canon = $validKeys[$lk];
                        if (!in_array($canon, $normalizedKeys, true)) {
                            $normalizedKeys[] = $canon;
                        }
                    }
                }
                $rawKeys = $normalizedKeys;
            }
            $cfg['semanales']['pizza_keys'] = $rawKeys;
        }
    }

    if (in_array('carta', $activeGroups, true)) {
        foreach (['title' => 'carta_title', 'subtitle' => 'carta_subtitle', 'weekly_title' => 'carta_weekly_title',
                  'featured_title' => 'carta_featured_title', 'new_title' => 'carta_new_title', 'cta_text' => 'carta_cta_text'] as $f => $pk) {
            if (array_key_exists($pk, $post)) {
                $cfg['carta'][$f] = (string)$post[$pk];
            }
        }
        if (array_key_exists('carta_new_limit', $post)) {
            $cfg['carta']['new_limit'] = (int)$post['carta_new_limit'];
        }
        if ($hasMarkers) {
            $cfg['carta']['show_category_chips'] = !empty($post['carta_show_category_chips']);
        } elseif (array_key_exists('carta_show_category_chips', $post)) {
            $cfg['carta']['show_category_chips'] = !empty($post['carta_show_category_chips']);
        }
        if ($hasMarkers || isset($post['carta_featured_ids'])) {
            $rawIds = isset($post['carta_featured_ids']) && is_array($post['carta_featured_ids'])
                ? array_values(array_unique(array_filter(array_map('intval', $post['carta_featured_ids']), static fn(int $id): bool => $id > 0)))
                : [];
            if ($pdo !== null && !empty($rawIds)) {
                try {
                    $validIdsMap = array_flip(array_map('intval', $pdo->query("SELECT id FROM menu_items")->fetchAll(PDO::FETCH_COLUMN)));
                    $rawIds      = array_values(array_filter($rawIds, static fn(int $id): bool => isset($validIdsMap[$id])));
                } catch (Throwable $e) {}
            }
            $cfg['carta']['featured_ids'] = $rawIds;
        }
    }

    if (in_array('resenas', $activeGroups, true) && array_key_exists('resenas_cta_text', $post)) {
        $cfg['resenas']['cta_text'] = (string)$post['resenas_cta_text'];
    }

    if (in_array('ubicacion', $activeGroups, true)) {
        foreach (['title' => 'ubicacion_title', 'cta_maps_text' => 'ubicacion_cta_maps_text', 'cta_wa_text' => 'ubicacion_cta_wa_text'] as $f => $pk) {
            if (array_key_exists($pk, $post)) {
                $cfg['ubicacion'][$f] = (string)$post[$pk];
            }
        }
    }

    if (in_array('sticky_cta', $activeGroups, true)) {
        foreach (['label' => 'sticky_cta_label', 'button_text' => 'sticky_cta_button_text'] as $f => $pk) {
            if (array_key_exists($pk, $post)) {
                $cfg['sticky_cta'][$f] = (string)$post[$pk];
            }
        }
        if ($hasMarkers) {
            $cfg['sticky_cta']['enabled'] = !empty($post['sticky_cta_enabled']);
        } elseif (array_key_exists('sticky_cta_enabled', $post)) {
            $cfg['sticky_cta']['enabled'] = !empty($post['sticky_cta_enabled']);
        }
    }

    return rrbbNormalizeHomeConfig($cfg);
}}

if (!function_exists('rrbbGetHomeConfig')) {
function rrbbGetHomeConfig(?PDO $pdo): array {
    $def = rrbbDefaultHomeConfig();
    if (!$pdo) return $def;
    try {
        $st = $pdo->prepare("SELECT setting_value FROM site_settings WHERE setting_key = 'home_config' LIMIT 1");
        $st->execute();
        $json = $st->fetchColumn();
        if ($json === false || trim((string)$json) === '') {
            return $def;
        }
        $decoded = json_decode((string)$json, true);
        if (!is_array($decoded)) {
            return $def;
        }
        return rrbbNormalizeHomeConfig($decoded);
    } catch (Throwable $e) {
        return $def;
    }
}}

if (!function_exists('rrbbSaveHomeConfig')) {
function rrbbSaveHomeConfig(PDO $pdo, array $cfg): array {
    $normalized = rrbbNormalizeHomeConfig($cfg);
    $json = json_encode($normalized, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    if ($json === false) {
        throw new Exception('No se pudo serializar la configuración del Home.');
    }
    $st = $pdo->prepare("
        INSERT INTO site_settings (setting_key, setting_value) VALUES ('home_config', ?)
        ON DUPLICATE KEY UPDATE setting_value = VALUES(setting_value), updated_at = CURRENT_TIMESTAMP
    ");
    $st->execute([$json]);
    return $normalized;
}}

if (!function_exists('rrbbResetHomeConfig')) {
function rrbbResetHomeConfig(PDO $pdo): void {
    $st = $pdo->prepare("DELETE FROM site_settings WHERE setting_key = 'home_config'");
    $st->execute();
}}

if (!function_exists('rrbbResolveHomeWeeklyCarousel')) {
function rrbbResolveHomeWeeklyCarousel(PDO $pdo, array $semanalesCfg, ?array $preloadedCatalog = null, ?int $maxItems = null, bool $randomize = true): array {
    require_once __DIR__ . '/_archivo_data.php';
    $catalog = is_array($preloadedCatalog) ? $preloadedCatalog : rrbbArchivoLoadCatalog($pdo);
    $all     = is_array($catalog['pizzas'] ?? null) ? $catalog['pizzas'] : [];
    $byKey   = [];
    foreach ($all as $pz) {
        if (!empty($pz['key'])) {
            $pk = strtolower((string)$pz['key']);
            $byKey[$pk] = $pz;
            foreach ($pz['legacy_keys'] ?? [] as $lk) {
                $lks = strtolower(trim((string)$lk));
                if ($lks !== '' && !isset($byKey[$lks])) {
                    $byKey[$lks] = $pz;
                }
            }
        }
    }

    $shuffleItems = static function (array $list): array {
        $n = count($list);
        for ($i = $n - 1; $i > 0; $i--) {
            $j = random_int(0, $i);
            if ($j !== $i) {
                $tmp      = $list[$i];
                $list[$i] = $list[$j];
                $list[$j] = $tmp;
            }
        }
        return $list;
    };

    $pool       = [];
    $seenKeys   = [];
    $wantedKeys = is_array($semanalesCfg['pizza_keys'] ?? null) ? $semanalesCfg['pizza_keys'] : [];
    foreach ($wantedKeys as $wk) {
        $wkStr = strtolower(trim((string)$wk));
        if ($wkStr !== '' && isset($byKey[$wkStr])) {
            $pz     = $byKey[$wkStr];
            $canonK = strtolower((string)($pz['key'] ?? $wkStr));
            if (!isset($seenKeys[$canonK])) {
                $seenKeys[$canonK] = true;
                $pool[] = $pz;
            }
        }
    }

    if ($maxItems !== null && $maxItems > 0) {
        $limit = $maxItems;
    } elseif (isset($semanalesCfg['max_items']) && is_numeric($semanalesCfg['max_items']) && (int)$semanalesCfg['max_items'] > 0) {
        $limit = max(1, min(30, (int)$semanalesCfg['max_items']));
    } else {
        $limit = 6;
    }

    $items      = [];
    $poolCount  = 0;
    $isFallback = false;

    if (!empty($pool)) {
        $poolCount = count($pool);
        $items     = ($randomize && $poolCount > 1) ? $shuffleItems($pool) : $pool;
        if (count($items) > $limit) {
            $items = array_slice($items, 0, $limit);
        }
    } elseif (!empty($all)) {
        $isFallback = true;
        $poolCount  = count($all);
        $withPhoto  = [];
        $noPhoto    = [];
        foreach ($all as $pz) {
            if (!empty($pz['has_photo']) && !empty($pz['img'])) {
                $withPhoto[] = $pz;
            } else {
                $noPhoto[] = $pz;
            }
        }
        if ($randomize) {
            if (count($withPhoto) > 1) $withPhoto = $shuffleItems($withPhoto);
            if (count($noPhoto) > 1) $noPhoto = $shuffleItems($noPhoto);
        }
        $items = array_slice($withPhoto, 0, $limit);
        if (count($items) < $limit && !empty($noPhoto)) {
            $items = array_merge($items, array_slice($noPhoto, 0, $limit - count($items)));
        }
    }

    return [
        'items'            => $items,
        'pool_count'       => $poolCount,
        'max_items'        => $limit,
        'is_auto_fallback' => $isFallback,
        'total_catalog'    => count($all),
    ];
}}

if (!function_exists('rrbbListHomeMediaLibrary')) {
function rrbbListHomeMediaLibrary(): array {
    $images = [];
    $videos = [];
    $docRoot = rtrim(str_replace('\\', '/', (string)($_SERVER['DOCUMENT_ROOT'] ?? __DIR__)), '/');
    $dirs = [
        ['dir' => $docRoot . '/Uploads', 'url' => '/Uploads/'],
        ['dir' => $docRoot . '/Images',  'url' => '/Images/'],
        ['dir' => $docRoot . '/images',  'url' => '/images/'],
    ];
    $seenDirs = [];
    $imgExts = ['webp', 'jpg', 'jpeg', 'png', 'gif'];
    $vidExts = ['mp4', 'webm'];

    foreach ($dirs as $entry) {
        $real = @realpath($entry['dir']);
        if (!$real || !is_dir($real) || isset($seenDirs[$real])) continue;
        $seenDirs[$real] = true;
        foreach (@scandir($real) ?: [] as $f) {
            if ($f === '.' || $f === '..' || $f[0] === '.') continue;
            // Omitir miniaturas -400.webp automáticas para no ensuciar la galería
            if (preg_match('/-400\.webp$/i', $f)) continue;
            $full = $real . '/' . $f;
            if (!is_file($full)) continue;
            $ext = strtolower(pathinfo($f, PATHINFO_EXTENSION));
            $size = (int)(@filesize($full) ?: 0);
            $mtime = (int)(@filemtime($full) ?: 0);
            $sizeLabel = $size >= 1048576
                ? number_format($size / 1048576, 1, ',', '.') . ' MB'
                : max(1, (int)round($size / 1024)) . ' KB';
            $item = [
                'name'  => $f,
                'url'   => $entry['url'] . rawurlencode($f),
                'size'  => $sizeLabel,
                'bytes' => $size,
                'mtime' => $mtime,
            ];
            if (in_array($ext, $imgExts, true)) {
                $images[] = $item;
            } elseif (in_array($ext, $vidExts, true)) {
                $videos[] = $item;
            }
        }
    }

    usort($images, static fn($a, $b) => $b['mtime'] <=> $a['mtime']);
    usort($videos, static fn($a, $b) => $b['mtime'] <=> $a['mtime']);

    return [
        'images' => array_slice($images, 0, 120),
        'videos' => array_slice($videos, 0, 30),
    ];
}}
