<?php
/**
 * _archivo_data.php — Carga y unifica el catálogo histórico de «Pizzas de la semana»
 *                     combinando los archivos JSON por año (data/pizzas_semana_YYYY.json)
 *                     con menu_items y weekly_pizza_meta para el archivo público (/archivo).
 *
 * Nunca expone notas internas de curación ni realiza llamadas HTTP externas en tiempo de carga.
 */

declare(strict_types=1);

require_once __DIR__ . '/_weekly_pizza_helpers.php';
require_once __DIR__ . '/_seo_helpers.php';
require_once __DIR__ . '/_visibility.php';

if (!function_exists('rrbbArchivoNormName')) {
    function rrbbArchivoNormName(string $s): string {
        $s = mb_strtolower($s, 'UTF-8');
        $s = preg_replace('/\([^)]*\)/u', '', $s) ?? $s;
        $s = strtr($s, [
            'á' => 'a', 'à' => 'a', 'ä' => 'a', 'â' => 'a', 'ã' => 'a',
            'é' => 'e', 'è' => 'e', 'ë' => 'e', 'ê' => 'e',
            'í' => 'i', 'ì' => 'i', 'ï' => 'i', 'î' => 'i',
            'ó' => 'o', 'ò' => 'o', 'ö' => 'o', 'ô' => 'o', 'õ' => 'o',
            'ú' => 'u', 'ù' => 'u', 'ü' => 'u', 'û' => 'u',
            'ñ' => 'n', 'ç' => 'c',
        ]);
        $s = preg_replace('/[^a-z0-9]+/', ' ', $s) ?? '';
        return trim($s);
    }
}

if (!function_exists('rrbbArchivoCanonIngredient')) {
    function rrbbArchivoCanonIngredient(string $raw): array {
        $clean = trim($raw, " \t\n\r\0\x0B.,;•-*\"'¡!¿?()");
        $clean = preg_replace('/\s+/', ' ', $clean) ?? '';
        if ($clean === '' || mb_strlen($clean, 'UTF-8') < 2) {
            return ['slug' => '', 'label' => ''];
        }

        $low = mb_strtolower($clean, 'UTF-8');
        $norm = strtr($low, [
            'á' => 'a', 'à' => 'a', 'ä' => 'a', 'â' => 'a', 'ã' => 'a',
            'é' => 'e', 'è' => 'e', 'ë' => 'e', 'ê' => 'e',
            'í' => 'i', 'ì' => 'i', 'ï' => 'i', 'î' => 'i',
            'ó' => 'o', 'ò' => 'o', 'ö' => 'o', 'ô' => 'o', 'õ' => 'o',
            'ú' => 'u', 'ù' => 'u', 'ü' => 'u', 'û' => 'u',
            'ñ' => 'n', 'ç' => 'c',
        ]);
        $norm = preg_replace('/\bmozzarella\b/u', 'muzzarella', $norm) ?? $norm;
        $norm = preg_replace('/\byogurt\b/u', 'yogur', $norm) ?? $norm;
        $slug = rrbbSlugify($norm, '');
        if ($slug === '') {
            return ['slug' => '', 'label' => ''];
        }

        $first = mb_strtoupper(mb_substr($clean, 0, 1, 'UTF-8'), 'UTF-8');
        $rest  = mb_substr($clean, 1, null, 'UTF-8');
        $label = $first . $rest;

        return [
            'slug'  => $slug,
            'label' => $label,
        ];
    }
}

if (!function_exists('rrbbArchivoBuildPizzaKey')) {
    function rrbbArchivoBuildPizzaKey(string $weekStart, string $name): string {
        $slug = rrbbSlugify($name, 'pizza');
        return substr($weekStart . '_' . $slug, 0, 96);
    }
}

if (!function_exists('rrbbArchivoResolveCanonicalKey')) {
    function rrbbArchivoResolveCanonicalKey(array $catalog, string $rawKey): string {
        $k = strtolower(trim($rawKey));
        if ($k === '') return '';
        if (!empty($catalog['key_map'][$k])) {
            return (string)$catalog['key_map'][$k];
        }
        return '';
    }
}

if (!function_exists('rrbbNormalizeDietText')) {
    function rrbbNormalizeDietText(string $s): string {
        $s = mb_strtolower($s, 'UTF-8');
        $s = strtr($s, [
            'á' => 'a', 'à' => 'a', 'ä' => 'a', 'â' => 'a', 'ã' => 'a',
            'é' => 'e', 'è' => 'e', 'ë' => 'e', 'ê' => 'e',
            'í' => 'i', 'ì' => 'i', 'ï' => 'i', 'î' => 'i',
            'ó' => 'o', 'ò' => 'o', 'ö' => 'o', 'ô' => 'o', 'õ' => 'o',
            'ú' => 'u', 'ù' => 'u', 'ü' => 'u', 'û' => 'u',
            'ñ' => 'n', 'ç' => 'c',
        ]);
        $s = preg_replace('/[^a-z0-9]+/', ' ', $s) ?? '';
        return trim($s);
    }
}

if (!function_exists('rrbbIsPizzaCategoryName')) {
    function rrbbIsPizzaCategoryName(string $catName): bool {
        $norm = rrbbNormalizeDietText($catName);
        if ($norm === '') {
            return false;
        }
        if (preg_match('/\b(bebida|bebidas|cerveza|cervezas|trago|tragos|vino|vinos|vermut|postre|postres|extra|extras|topping|toppings|adicional|adicionales|tienda|merch|delivery|envio|envios)\b/', $norm)) {
            return false;
        }
        return (bool)preg_match('/\b(pizza|pizzas|secreta|especial|especiales|clasica|clasicas|semana|semanal|semanales)\b/', $norm);
    }
}

if (!function_exists('rrbbLoadWeeklyVegetarianOverrides')) {
    function rrbbLoadWeeklyVegetarianOverrides(?string $dataDir = null): array {
        $dirCandidates = [];
        if ($dataDir !== null && $dataDir !== '') {
            $dirCandidates[] = rtrim($dataDir, '/\\');
        } else {
            $dirCandidates[] = __DIR__ . '/data';
            $dirCandidates[] = dirname(__DIR__) . '/data';
        }

        $byId   = [];
        $byName = [];

        foreach ($dirCandidates as $candDir) {
            if (!is_dir($candDir)) continue;
            $files = glob($candDir . '/pizzas_semana_*.json') ?: [];
            if (empty($files)) continue;
            rsort($files);
            foreach ($files as $filePath) {
                if (!preg_match('/^pizzas_semana_(\d{4})\.json$/', basename($filePath))) continue;
                $decoded = json_decode((string)@file_get_contents($filePath), true);
                $list    = is_array($decoded['pizzas_de_la_semana'] ?? null) ? $decoded['pizzas_de_la_semana'] : [];
                foreach ($list as $entry) {
                    if (!is_array($entry)) continue;
                    if (!array_key_exists('vegetariana', $entry) || !is_bool($entry['vegetariana'])) continue;
                    $val = $entry['vegetariana'];
                    $dbId = (int)($entry['db_id'] ?? 0);
                    if ($dbId > 0 && !isset($byId[$dbId])) {
                        $byId[$dbId] = $val;
                    }
                    $nk = rrbbArchivoNormName((string)($entry['nombre'] ?? ''));
                    if ($nk !== '' && !isset($byName[$nk])) {
                        $byName[$nk] = $val;
                    }
                }
            }
            break;
        }

        return [
            'by_id'   => $byId,
            'by_name' => $byName,
        ];
    }
}

if (!function_exists('rrbbClassifyPizzaVegetarian')) {
    /**
     * Clasifica si una pizza es vegetariana (sin carnes, pescados, mariscos ni fiambres;
     * permite lácteos, huevos, miel, etc., independientemente de si tiene opción vegana).
     */
    function rrbbClassifyPizzaVegetarian(
        array $rawIngs = [],
        array $rawFilter = [],
        string $desc = '',
        string $name = '',
        ?bool $manualOverride = null
    ): array {
        $collectPhrases = static function (string $text): array {
            $parts = preg_split('/[,;•\|+]|\r?\n|\.\s+|\s+(?:y|e|con|sobre)\s+/iu', $text) ?: [];
            $out   = [];
            foreach ($parts as $part) {
                $norm = rrbbNormalizeDietText((string)$part);
                if ($norm !== '') {
                    $out[] = $norm;
                }
            }
            return $out;
        };

        $phrases = [];
        foreach ([$rawIngs, $rawFilter] as $arr) {
            foreach ($arr as $item) {
                if (!is_scalar($item)) continue;
                foreach ($collectPhrases((string)$item) as $ph) {
                    $phrases[] = $ph;
                }
            }
        }
        if (trim($desc) !== '') {
            foreach ($collectPhrases($desc) as $ph) {
                $phrases[] = $ph;
            }
        }
        if (empty($phrases) && trim($name) !== '') {
            foreach ($collectPhrases($name) as $ph) {
                $phrases[] = $ph;
            }
        }

        $meatPattern = '/\b('
            // Fiambres / chacinados / embutidos
            . 'jamon|jamones|prosciutto|speck|culatello|presunto|panceta|pancetas|bacon|tocino|tocineta|guanciale|lardo|'
            . 'bondiola|capocollo|coppa|bresaola|cecina|mortadela|mortadella|salame|salami|salames|salamin|salamines|'
            . 'pepperoni|peperoni|spianata|soppressata|sopressata|finocchiona|ventricina|nduja|longaniza|cantimpalo|'
            . 'fuet|chistorra|chorizo|chorizos|choricito|choricitos|morcilla|morcillas|butifarra|codeguin|cotechino|zampone|'
            . 'salchicha|salchichas|salchichon|frankfurt|bratwurst|krakauer|leberwurst|leber|pastrami|pastron|'
            . 'paleta|lomito|lomo|porchetta|porcheta|chicharron|chicharrones|calabresa|calabresas|'
            . 'fiambre|fiambres|embutido|embutidos|chacinado|chacinados|'
            // Carnes rojas / cerdo / achuras / formatos cárnicos / fondos
            . 'carne|carnes|carnitas|vaca|vacuno|vacuna|ternera|novillo|cerdo|chancho|cochinillo|lechon|pork|beef|steak|'
            . 'wagyu|angus|kobe|cordero|chivito|cabrito|conejo|liebre|jabali|ciervo|venado|'
            . 'vacio|entrana|matambre|costilla|costillas|costillita|costillitas|ribs|brisket|roast\s+beef|roastbeef|'
            . 'picanha|picana|cuadril|peceto|nalga|osobuco|ossobuco|bife|bifes|churrasco|entrecot|entrecote|solomillo|'
            . 'carrillera|carrillada|cachete|rabo|mondongo|molleja|mollejas|chinchulin|chinchulines|rinon|rinones|'
            . 'higado|foie|lengua|seso|tripa|achura|achuras|tuetano|caracu|'
            . 'milanesa|milanesas|milanecita|escalope|hamburguesa|hamburguesas|hamburguesita|hamburguesitas|'
            . 'burger|burgers|patty|albondiga|albondigas|polpetta|polpette|meatball|meatballs|'
            . 'bolognesa|bolonesa|bolognese|demi\s+glace|demiglace|fondo\s+oscuro|'
            // Expresiones compuestas
            . 'de\s+res|tira\s+de\s+asado|tapa\s+de\s+asado|tapa\s+de\s+nalga|asado\s+de\s+tira|asado\s+banderita|'
            . 'asado\s+braseado|asado\s+al\s+asador|pecho\s+(?:de\s+vaca|de\s+cerdo|vacuno|braseado|ahumado)|'
            . 'short\s+rib|prime\s+rib|rib\s+eye|'
            . 'pata\s+(?:muslo|de\s+(?:cerdo|jamon|cordero|pollo|pavo|vaca|ternera))|'
            . 'grasa\s+(?:vacuna|de\s+cerdo|de\s+pella|animal|de\s+pato|de\s+panceta|de\s+bacon)|manteca\s+de\s+cerdo|'
            . '(?:caldo|fondo)\s+de\s+(?:carne|pollo|ave|res|vaca|huesos?|cerdo|pescado|mariscos?|langostinos?|camarones?|jamon|bonito)|'
            . 'dashi\s+de\s+(?:bonito|pescado)|(?:escamas|copos)\s+de\s+bonito|bonito\s+del\s+norte|filet\s+de\s+dorado|medallon\s+de\s+carne|'
            // Aves
            . 'pollo|pollito|pechuga|pechugas|muslo|muslos|contramuslo|alitas|chicken|pavo|pavita|turkey|pato|magret|duck|codorniz|perdiz|gallina|ganso|faisan|'
            // Pescados y mariscos
            . 'pescado|pescados|marisco|mariscos|frutos\s+de\s+mar|anchoa|anchoas|boqueron|boquerones|sardina|sardinas|caballa|'
            . 'atun|katsuobushi|salmon|trucha|bacalao|merluza|abadejo|lenguado|surubi|pacu|pejerrey|corvina|lubina|robalo|pez\s+espada|'
            . 'arenque|anguila|caviar|huevas|bottarga|botarga|camaron|camarones|langostino|langostinos|gamba|gambas|'
            . 'calamar|calamares|rabas|chipiron|chipirones|pulpo|sepia|mejillon|mejillones|almeja|almejas|vieira|vieiras|'
            . 'berberecho|berberechos|ostra|ostras|cangrejo|centolla|langosta|bogavante|kanikama|surimi|fish\s+sauce|colatura|garum'
            . ')\b/';

        $matchedMeat = [];
        $seenMeat    = [];

        foreach ($phrases as $phrase) {
            if (preg_match('/\b(vegan[ao]s?|vegetarian[ao]s?|vegetal(?:es)?|veggie|plant\s+based|a\s+base\s+de\s+plantas|not\s+(?:chicken|burger|meat|bacon|ham|beef|pork|mila))\b/', $phrase)) {
                continue;
            }
            if (!preg_match_all($meatPattern, $phrase, $matches, PREG_OFFSET_CAPTURE)) {
                continue;
            }
            foreach ($matches[0] as $match) {
                $tok = (string)$match[0];
                $pos = (int)$match[1];
                $prefix = substr($phrase, 0, $pos);
                $suffix = substr($phrase, $pos + strlen($tok));

                // Negación ("sin jamon", "sin nada de carne", "sin pollo ni panceta")
                if (preg_match('/\bsin\s+(?:nada\s+de\s+)?(?:[a-z]+\s+){0,2}$/', $prefix)
                    || preg_match('/\bsin\s+.*\bni\s+$/', $prefix)) {
                    continue;
                }

                // Sustituto vegetal posterior ("milanesa de berenjena", "hamburguesa de lentejas", etc.)
                if (preg_match('/^\s+(?:[a-z]+\s+){0,2}de\s+(?:soja|seitan|tofu|lentejas?|garbanzos?|porotos?|hongos?|portobellos?|champignones?|champinones?|girgolas?|shiitake|berenjenas?|zucchinis?|calabacines?|coliflor|brocoli|espinacas?|acelga|remolachas?|zanahorias?|zapallo|calabaza|papas?|batatas?|quinoa|avena|arroz|arvejas?|ricota|ricotta|queso|nueces?|almendras?|coco|yaca|jackfruit|verduras?)\b/', $suffix)) {
                    continue;
                }

                // Exclusiones específicas por token
                if (($tok === 'calabresa' || $tok === 'calabresas')
                    && preg_match('/\b(?:salsa|aceite|aji|chile|peperoncino|crema|pasta|pesto|miel|pimenton|tomate)\s+(?:de\s+)?$/', $prefix)) {
                    continue;
                }
                if (($tok === 'ostra' || $tok === 'ostras')
                    && preg_match('/\b(?:hongo|hongos|seta|setas)\s+(?:de\s+)?$/', $prefix)) {
                    continue;
                }
                if ($tok === 'vacio' && preg_match('/\bal\s+$/', $prefix)) {
                    continue;
                }
                if ($tok === 'vaca'
                    && preg_match('/\b(?:leche|queso|manteca|crema|ricota|ricotta|yogur|yogurt|burrata|muzzarella|mozzarella)\s+(?:de\s+)?$/', $prefix)) {
                    continue;
                }
                if (($tok === 'rinon' || $tok === 'rinones') && preg_match('/\bporotos?\s+$/', $prefix)) {
                    continue;
                }

                if (!isset($seenMeat[$tok])) {
                    $seenMeat[$tok] = true;
                    $matchedMeat[]  = $tok;
                }
            }
        }

        $autoVal = empty($matchedMeat);
        $isVeg   = ($manualOverride !== null) ? $manualOverride : $autoVal;

        return [
            'is_vegetarian' => $isVeg,
            'source'        => ($manualOverride !== null) ? 'manual' : 'auto',
            'manual'        => $manualOverride,
            'auto_value'    => $autoVal,
            'matched_meat'  => array_values($matchedMeat),
        ];
    }
}

if (!function_exists('rrbbArchivoResolveImage')) {
    function rrbbArchivoResolveImage(string $rawUrl, string $docRoot = ''): array {
        $rawUrl = trim($rawUrl);
        if ($rawUrl === '') {
            return ['src' => '', 'srcset' => '', 'has_photo' => false];
        }

        if (preg_match('#^https?://#i', $rawUrl)) {
            return ['src' => $rawUrl, 'srcset' => '', 'has_photo' => true];
        }

        $cleanUrl = strtok($rawUrl, '?');
        $relPath  = '/' . ltrim((string)$cleanUrl, '/');
        if ($relPath === '/') {
            return ['src' => '', 'srcset' => '', 'has_photo' => false];
        }

        $dr = $docRoot !== ''
            ? rtrim(str_replace('\\', '/', $docRoot), '/')
            : rtrim(str_replace('\\', '/', (string)($_SERVER['DOCUMENT_ROOT'] ?? '')), '/');

        $candidates = [];
        foreach ([$dr, $dr !== '' ? dirname($dr) : '', str_replace('\\', '/', __DIR__), str_replace('\\', '/', dirname(__DIR__))] as $b) {
            if ($b !== '' && !in_array($b, $candidates, true)) {
                $candidates[] = $b;
            }
        }

        $hasUploadsDir = false;
        $foundFile     = false;
        foreach ($candidates as $base) {
            if (@is_dir($base . '/Uploads')) {
                $hasUploadsDir = true;
            }
            if (!$foundFile && @is_file($base . $relPath)) {
                $foundFile = true;
            }
        }

        if (stripos($relPath, '/Uploads/') === 0 && $hasUploadsDir && !$foundFile) {
            return ['src' => '', 'srcset' => '', 'has_photo' => false];
        }

        $srcset = '';
        if (preg_match('/^(\/Uploads\/[a-zA-Z0-9_\-\.]+)\.webp$/i', $relPath, $m)) {
            $relThumb = $m[1] . '-400.webp';
            foreach ($candidates as $base) {
                if (@is_file($base . $relThumb)) {
                    $srcset = $relThumb . ' 400w, ' . $relPath . ' 800w';
                    break;
                }
            }
        }

        return [
            'src'       => $relPath,
            'srcset'    => $srcset,
            'has_photo' => true,
        ];
    }
}

if (!function_exists('rrbbArchivoFormatDates')) {
    function rrbbArchivoFormatDates(string $weekStart, string $weekEnd = ''): array {
        $tz = new DateTimeZone('America/Argentina/Cordoba');
        $shortMonths = ['', 'Ene', 'Feb', 'Mar', 'Abr', 'May', 'Jun', 'Jul', 'Ago', 'Sep', 'Oct', 'Nov', 'Dic'];
        $longMonths  = ['', 'enero', 'febrero', 'marzo', 'abril', 'mayo', 'junio', 'julio', 'agosto', 'septiembre', 'octubre', 'noviembre', 'diciembre'];

        try {
            $dStart = new DateTimeImmutable($weekStart . ' 12:00:00', $tz);
        } catch (Throwable $e) {
            return ['week_end' => $weekStart, 'week_short' => $weekStart, 'week_label' => $weekStart];
        }

        $dEnd = null;
        if ($weekEnd !== '' && preg_match('/^\d{4}-\d{2}-\d{2}$/', $weekEnd)) {
            try {
                $dEnd = new DateTimeImmutable($weekEnd . ' 12:00:00', $tz);
            } catch (Throwable $e) {
                $dEnd = null;
            }
        }
        if ($dEnd === null) {
            $dEnd = $dStart->modify('+3 days');
        }

        $sDay   = (int)$dStart->format('j');
        $sMonth = (int)$dStart->format('n');
        $sYear  = (int)$dStart->format('Y');

        $eDay   = (int)$dEnd->format('j');
        $eMonth = (int)$dEnd->format('n');
        $eYear  = (int)$dEnd->format('Y');

        if ($sYear === $eYear && $sMonth === $eMonth) {
            $weekShort = $sDay . '–' . $eDay . ' ' . $shortMonths[$eMonth] . ' ' . $eYear;
            $weekLabel = 'Jue ' . $sDay . ' al Dom ' . $eDay . ' de ' . $longMonths[$eMonth] . ' de ' . $eYear;
        } elseif ($sYear === $eYear) {
            $weekShort = $sDay . ' ' . $shortMonths[$sMonth] . '–' . $eDay . ' ' . $shortMonths[$eMonth] . ' ' . $eYear;
            $weekLabel = 'Jue ' . $sDay . ' de ' . $longMonths[$sMonth] . ' al Dom ' . $eDay . ' de ' . $longMonths[$eMonth] . ' de ' . $eYear;
        } else {
            $weekShort = $sDay . ' ' . $shortMonths[$sMonth] . ' ' . $sYear . '–' . $eDay . ' ' . $shortMonths[$eMonth] . ' ' . $eYear;
            $weekLabel = 'Jue ' . $sDay . ' de ' . $longMonths[$sMonth] . ' de ' . $sYear
                . ' al Dom ' . $eDay . ' de ' . $longMonths[$eMonth] . ' de ' . $eYear;
        }

        return [
            'week_end'   => $dEnd->format('Y-m-d'),
            'week_short' => $weekShort,
            'week_label' => $weekLabel,
        ];
    }
}

if (!function_exists('rrbbArchivoLoadCatalog')) {
    function rrbbArchivoLoadCatalog(PDO $pdo, ?string $dataDir = null, string $docRoot = ''): array {
        $dirCandidates = [];
        if ($dataDir !== null && $dataDir !== '') {
            $dirCandidates[] = rtrim($dataDir, '/\\');
        } else {
            $dirCandidates[] = __DIR__ . '/data';
            $dirCandidates[] = dirname(__DIR__) . '/data';
        }

        $jsonFiles = [];
        foreach ($dirCandidates as $candDir) {
            if (!is_dir($candDir)) continue;
            $found = glob($candDir . '/pizzas_semana_*.json') ?: [];
            $matched = [];
            foreach ($found as $path) {
                $bn = basename($path);
                if (preg_match('/^pizzas_semana_(\d{4})\.json$/', $bn, $ym)) {
                    $yr = (int)$ym[1];
                    if ($yr >= 2022) {
                        $matched[$yr] = $path;
                    }
                }
            }
            if (!empty($matched)) {
                $jsonFiles = $matched;
                break;
            }
        }
        krsort($jsonFiles);

        // Consultar menu_items (compatible con o sin columna image_alt)
        $dbItems = [];
        try {
            $st = $pdo->query("
                SELECT id, name, description, image_url, image_alt, is_visible, has_vegan_option, is_weekly_special, weekly_special_text, visible_from, visible_until
                FROM menu_items
            ");
            $dbItems = $st ? $st->fetchAll(PDO::FETCH_ASSOC) : [];
        } catch (Throwable $e) {
            try {
                $st = $pdo->query("
                    SELECT id, name, description, image_url, is_visible, has_vegan_option, is_weekly_special, weekly_special_text
                    FROM menu_items
                ");
                $dbItems = $st ? $st->fetchAll(PDO::FETCH_ASSOC) : [];
            } catch (Throwable $e2) {
                $dbItems = [];
            }
        }

        $byId   = [];
        $byName = [];
        foreach ($dbItems as $row) {
            $id = (int)($row['id'] ?? 0);
            if ($id <= 0) continue;
            $byId[$id] = $row;
            $nk = rrbbArchivoNormName((string)($row['name'] ?? ''));
            if ($nk !== '') {
                $byName[$nk][] = $row;
            }
        }

        $weeklyMeta = rrbbGetWeeklyPizzaMeta($pdo);
        $ingCache   = rrbbLoadIngredientCache($pdo);

        $tz          = new DateTimeZone('America/Argentina/Cordoba');
        $todayDt     = new DateTimeImmutable('today', $tz);
        $todayYmd    = $todayDt->format('Y-m-d');
        $maxStartYmd = $todayDt->modify('+3 days')->format('Y-m-d');

        $pizzas         = [];
        $coveredKeys    = [];
        $coveredLegacy  = [];
        $keyMap         = [];
        $coveredDbWeeks = [];
        $ingStats       = []; // slug => ['count' => int, 'labels' => [label => count]]

        $registerEntry = static function (
            string $name,
            string $weekStart,
            string $weekEnd,
            string $desc,
            array $rawIngs,
            string $rawImg,
            ?array $dbRow,
            array $rawFilter = [],
            ?bool $manualVeg = null,
            string $explicitSlug = '',
            array $previousSlugsRaw = [],
            string $explicitPizzaId = '',
            array $legacyKeysRaw = [],
            string $fallbackSeed = ''
        ) use (
            $todayYmd,
            $docRoot,
            $weeklyMeta,
            &$ingCache,
            &$pizzas,
            &$coveredKeys,
            &$coveredLegacy,
            &$keyMap,
            &$coveredDbWeeks,
            &$ingStats
        ): void {
            $derivedLegacyKey = rrbbArchivoBuildPizzaKey($weekStart, $name);
            $dbId             = $dbRow ? (int)$dbRow['id'] : null;
            $dbMeta           = ($dbId !== null && isset($weeklyMeta[(string)$dbId]) && is_array($weeklyMeta[(string)$dbId]))
                ? $weeklyMeta[(string)$dbId]
                : [];

            $candId = strtolower(trim($explicitPizzaId));
            if ($candId === '' && !empty($dbMeta['pizza_id'])) {
                $candId = strtolower(trim((string)$dbMeta['pizza_id']));
            }
            if ($candId !== '' && rrbbArchivoIsImmutablePizzaId($candId) && !isset($coveredKeys[$candId])) {
                $pizzaId = $candId;
            } else {
                $seed    = ($fallbackSeed !== '') ? $fallbackSeed : ($weekStart . '|' . rrbbArchivoNormName($name));
                $pizzaId = rrbbArchivoGeneratePizzaId($weekStart, $seed, $coveredKeys);
            }

            if (isset($coveredKeys[$pizzaId]) || ($derivedLegacyKey !== '' && isset($coveredLegacy[$derivedLegacyKey]))) {
                return;
            }

            if ($dbId !== null) {
                $coveredDbWeeks[$dbId][$weekStart] = true;
            }

            $legacyKeys = [];
            $addLegacyKey = static function (string $rk) use (&$legacyKeys, $pizzaId): void {
                $lk = strtolower(trim($rk));
                if ($lk === '' || $lk === $pizzaId || strlen($lk) > 120) {
                    return;
                }
                if (!in_array($lk, $legacyKeys, true)) {
                    $legacyKeys[] = $lk;
                }
            };
            foreach ($legacyKeysRaw as $rk) {
                if (is_string($rk) || is_numeric($rk)) {
                    $addLegacyKey((string)$rk);
                }
            }
            if (!empty($dbMeta['legacy_keys']) && is_array($dbMeta['legacy_keys'])) {
                foreach ($dbMeta['legacy_keys'] as $rk) {
                    if (is_string($rk) || is_numeric($rk)) {
                        $addLegacyKey((string)$rk);
                    }
                }
            }
            $addLegacyKey($derivedLegacyKey);
            if ($dbRow && trim((string)($dbRow['name'] ?? '')) !== '') {
                $addLegacyKey(rrbbArchivoBuildPizzaKey($weekStart, (string)$dbRow['name']));
            }

            $dates = rrbbArchivoFormatDates($weekStart, $weekEnd);
            $imgInfo = rrbbArchivoResolveImage($rawImg, $docRoot);

            $cleanDesc = trim($desc);
            if ($cleanDesc === '' && $dbRow) {
                $cleanDesc = trim((string)($dbRow['description'] ?? ''));
            }

            // Resolver ingredientes (JSON/meta -> caché DeepSeek -> fallback local; sin llamadas de red)
            // Si el JSON o meta trae ingredientes_filtro (agrupacion generica), eso gobierna filtros y chips;
            // la lista completa (ingredientes) queda como detalle de la ficha.
            if (empty($rawFilter) && !empty($dbMeta['ingredientes_filtro']) && is_array($dbMeta['ingredientes_filtro'])) {
                $rawFilter = $dbMeta['ingredientes_filtro'];
            }
            $ingInput = !empty($rawFilter) ? $rawFilter : $rawIngs;
            if (empty($ingInput) && $cleanDesc !== '') {
                $hash = sha1(mb_strtolower($cleanDesc, 'UTF-8'));
                if (!empty($ingCache[$hash]) && is_array($ingCache[$hash])) {
                    $ingInput = $ingCache[$hash];
                } else {
                    $ingInput = rrbbExtractIngredientsFallback($cleanDesc);
                }
            }

            $ingList = [];
            $seenSlug = [];
            foreach ($ingInput as $rawIng) {
                if (!is_string($rawIng) && !is_numeric($rawIng)) continue;
                $canon = rrbbArchivoCanonIngredient((string)$rawIng);
                $slug  = $canon['slug'];
                $label = $canon['label'];
                if ($slug === '' || isset($seenSlug[$slug])) continue;
                $seenSlug[$slug] = true;
                $ingList[] = ['slug' => $slug, 'label' => $label];

                if (!isset($ingStats[$slug])) {
                    $ingStats[$slug] = ['count' => 0, 'labels' => []];
                }
                $ingStats[$slug]['count']++;
                $ingStats[$slug]['labels'][$label] = ($ingStats[$slug]['labels'][$label] ?? 0) + 1;
            }

            $isCurrent = ($todayYmd >= $weekStart && $todayYmd <= $dates['week_end']);
            if (!$isCurrent && $dbRow) {
                $wtxt = mb_strtolower(trim((string)($dbRow['weekly_special_text'] ?? '')), 'UTF-8');
                $dbWin = rrbbGetItemDateWindowStatus($dbRow, $todayYmd);
                $dbWinOk = (!$dbWin['has_window'] || $dbWin['state'] === 'active');
                if ($dbWinOk && !empty($dbRow['is_visible']) && !empty($dbRow['is_weekly_special']) && strpos($wtxt, 'semana') !== false) {
                    $isCurrent = true;
                }
            }

            $imgAlt = ($dbRow && trim((string)($dbRow['image_alt'] ?? '')) !== '')
                ? trim((string)$dbRow['image_alt'])
                : rrbbBuildItemAlt(['name' => $name, 'description' => $cleanDesc, 'image_alt' => ''], 'Pizzas de la semana');

            $vegInfo = rrbbClassifyPizzaVegetarian($rawIngs, $rawFilter, $cleanDesc, $name, $manualVeg);

            $prevSlugs = [];
            foreach ($previousSlugsRaw as $ps) {
                $cleanPs = rrbbSlugify((string)$ps, '');
                if ($cleanPs !== '' && !in_array($cleanPs, $prevSlugs, true)) {
                    $prevSlugs[] = $cleanPs;
                }
            }

            $pizzaLastmod = $dates['week_end'] !== '' ? $dates['week_end'] : $weekStart;
            if ($pizzaLastmod > $todayYmd) {
                $pizzaLastmod = $todayYmd;
            }
            if ($dbRow && !empty($dbRow['updated_at'])) {
                $dbUpd = substr((string)$dbRow['updated_at'], 0, 10);
                if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $dbUpd) && $dbUpd <= $todayYmd && $dbUpd > $pizzaLastmod) {
                    $pizzaLastmod = $dbUpd;
                }
            }

            $coveredKeys[$pizzaId] = true;
            $keyMap[$pizzaId]      = $pizzaId;
            if ($derivedLegacyKey !== '') {
                $coveredLegacy[$derivedLegacyKey] = true;
            }
            foreach ($legacyKeys as $lk) {
                if (!isset($keyMap[$lk])) {
                    $keyMap[$lk] = $pizzaId;
                }
            }

            $pizzas[] = [
                'pizza_id'       => $pizzaId,
                'key'            => $pizzaId,
                'legacy_keys'    => $legacyKeys,
                'db_id'          => $dbId,
                'name'           => $name,
                'requested_slug' => $explicitSlug !== '' ? rrbbSlugify($explicitSlug, '') : '',
                'previous_slugs' => $prevSlugs,
                'year'           => (int)substr($weekStart, 0, 4),
                'week_start'     => $weekStart,
                'week_end'       => $dates['week_end'],
                'week_short'     => $dates['week_short'],
                'week_label'     => $dates['week_label'],
                'lastmod'        => $pizzaLastmod,
                'description'    => $cleanDesc,
                'ingredients'    => $ingList,
                'ingredients_detail' => !empty($rawFilter)
                    ? array_values(array_filter(array_map(static fn($v) => is_scalar($v) ? trim((string)$v) : '', $rawIngs), static fn($v) => $v !== ''))
                    : [],
                'img'            => $imgInfo['src'],
                'img_srcset'     => $imgInfo['srcset'],
                'img_alt'        => $imgAlt,
                'has_photo'      => $imgInfo['has_photo'],
                'has_vegan'      => $dbRow ? !empty($dbRow['has_vegan_option']) : false,
                'is_vegetarian'  => $vegInfo['is_vegetarian'],
                'is_current'     => $isCurrent,
            ];
        };

        // 1. Procesar JSONs por año
        foreach ($jsonFiles as $fileYear => $filePath) {
            $decoded = json_decode((string)@file_get_contents($filePath), true);
            $list    = is_array($decoded['pizzas_de_la_semana'] ?? null) ? $decoded['pizzas_de_la_semana'] : [];
            foreach ($list as $entry) {
                if (!is_array($entry)) continue;
                $name      = trim((string)($entry['nombre'] ?? ''));
                $weekStart = trim((string)($entry['semana_inicio'] ?? ''));
                if ($name === '' || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $weekStart)) continue;
                $entryYear = (int)substr($weekStart, 0, 4);
                if ($entryYear < 2022 || $weekStart > $maxStartYmd) continue;

                $dbRow = null;
                $jsonDbId = (int)($entry['db_id'] ?? 0);
                if ($jsonDbId > 0 && isset($byId[$jsonDbId])) {
                    $dbRow = $byId[$jsonDbId];
                } else {
                    $matches = $byName[rrbbArchivoNormName($name)] ?? [];
                    if (!empty($matches)) {
                        $dbRow = $matches[0];
                    }
                }

                $dbImg   = $dbRow ? trim((string)($dbRow['image_url'] ?? '')) : '';
                $jsonImg = trim((string)($entry['image_url'] ?? ''));
                $rawImg  = $dbImg !== '' ? $dbImg : $jsonImg;

                $rawIngs   = is_array($entry['ingredientes'] ?? null) ? $entry['ingredientes'] : [];
                $rawFilter = is_array($entry['ingredientes_filtro'] ?? null) ? $entry['ingredientes_filtro'] : [];
                $desc      = trim((string)($entry['descripcion'] ?? ''));
                $weekEnd   = trim((string)($entry['semana_fin'] ?? ''));
                $manualVeg = (array_key_exists('vegetariana', $entry) && is_bool($entry['vegetariana']))
                    ? $entry['vegetariana']
                    : null;
                $explicitSlug    = is_string($entry['slug'] ?? null) ? trim((string)$entry['slug']) : '';
                $prevSlugsArr    = is_array($entry['previous_slugs'] ?? null) ? $entry['previous_slugs'] : [];
                $explicitPizzaId = is_string($entry['pizza_id'] ?? null) ? trim((string)$entry['pizza_id']) : '';
                $legacyKeysArr   = is_array($entry['legacy_keys'] ?? null) ? $entry['legacy_keys'] : [];

                $registerEntry(
                    $name,
                    $weekStart,
                    $weekEnd,
                    $desc,
                    $rawIngs,
                    $rawImg,
                    $dbRow,
                    $rawFilter,
                    $manualVeg,
                    $explicitSlug,
                    $prevSlugsArr,
                    $explicitPizzaId,
                    $legacyKeysArr,
                    $weekStart . '|' . rrbbArchivoNormName($name)
                );
            }
        }

        // 2. Completar con pizzas registradas en weekly_pizza_meta que no figuren en los JSONs
        foreach ($weeklyMeta as $idStr => $meta) {
            $id = (int)$idStr;
            if ($id <= 0 || !isset($byId[$id]) || !is_array($meta)) continue;
            $thu = trim((string)($meta['week_start'] ?? ''));
            if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $thu)) continue;
            if ((int)substr($thu, 0, 4) < 2022 || $thu > $maxStartYmd) continue;
            if (!empty($coveredDbWeeks[$id][$thu])) continue;

            $dbRow = $byId[$id];
            $name  = trim((string)($dbRow['name'] ?? ''));
            if ($name === '') continue;

            $registerEntry(
                $name,
                $thu,
                '',
                (string)($dbRow['description'] ?? ''),
                [],
                (string)($dbRow['image_url'] ?? ''),
                $dbRow,
                is_array($meta['ingredientes_filtro'] ?? null) ? $meta['ingredientes_filtro'] : [],
                null,
                is_string($meta['slug'] ?? null) ? trim((string)$meta['slug']) : '',
                is_array($meta['previous_slugs'] ?? null) ? $meta['previous_slugs'] : [],
                is_string($meta['pizza_id'] ?? null) ? trim((string)$meta['pizza_id']) : '',
                is_array($meta['legacy_keys'] ?? null) ? $meta['legacy_keys'] : [],
                'db|' . $id . '|' . $thu
            );
        }

        // Asignar slugs determinísticos por año en orden cronológico ascendente para estabilidad
        usort($pizzas, static function (array $a, array $b): int {
            $cmp = strcmp($a['week_start'], $b['week_start']);
            if ($cmp !== 0) return $cmp;
            return strcmp($a['key'], $b['key']);
        });
        $usedSlugsByYear = [];
        foreach ($pizzas as &$pz) {
            $yr = (int)$pz['year'];
            if (!isset($usedSlugsByYear[$yr])) {
                $usedSlugsByYear[$yr] = [];
            }
            $base = (string)($pz['requested_slug'] ?? '');
            if ($base === '') {
                $base = rrbbSlugify((string)$pz['name'], '');
            }
            if ($base === '') {
                $base = 'pizza-' . $pz['week_start'];
            }
            $base = substr($base, 0, 80);

            $candidate = $base;
            if (isset($usedSlugsByYear[$yr][$candidate])) {
                $candidate = substr($base, 0, 68) . '-' . substr((string)$pz['week_start'], 5, 5);
                $suffix = 2;
                $seedCandidate = $candidate;
                while (isset($usedSlugsByYear[$yr][$candidate])) {
                    $candidate = substr($seedCandidate, 0, 74) . '-' . $suffix;
                    $suffix++;
                }
            }
            $usedSlugsByYear[$yr][$candidate] = true;
            $pz['slug']          = $candidate;
            $pz['url_path']      = '/archivo/' . $yr . '/' . $candidate;
            $pz['canonical_url'] = 'https://arrabbiata.com.ar' . $pz['url_path'];
            $pz['previous_slugs'] = array_values(array_filter(
                $pz['previous_slugs'] ?? [],
                static fn(string $ps): bool => $ps !== '' && $ps !== $candidate
            ));
            unset($pz['requested_slug']);
        }
        unset($pz);

        // Ordenar cronológicamente más reciente primero; luego alfabético
        usort($pizzas, static function (array $a, array $b): int {
            $cmp = strcmp($b['week_start'], $a['week_start']);
            if ($cmp !== 0) return $cmp;
            return strcasecmp($a['name'], $b['name']);
        });

        // Elegir mejor etiqueta legible por ingrediente (prioriza grafía con tildes y mayor frecuencia)
        $bestLabelBySlug = [];
        $ingredients     = [];
        foreach ($ingStats as $slug => $st) {
            $labels = $st['labels'];
            uksort($labels, static function (string $la, string $lb) use ($labels): int {
                $accA = preg_match('/[áéíóúüñÁÉÍÓÚÜÑ]/u', $la) ? 1 : 0;
                $accB = preg_match('/[áéíóúüñÁÉÍÓÚÜÑ]/u', $lb) ? 1 : 0;
                if ($accA !== $accB) return $accB <=> $accA;
                $cntCmp = ($labels[$lb] ?? 0) <=> ($labels[$la] ?? 0);
                if ($cntCmp !== 0) return $cntCmp;
                return strcasecmp($la, $lb);
            });
            $bestLabel = (string)array_key_first($labels);
            $bestLabelBySlug[$slug] = $bestLabel;
            $ingredients[] = [
                'slug'  => $slug,
                'label' => $bestLabel,
                'count' => (int)$st['count'],
            ];
        }

        // Unificar las etiquetas de cada pizza al label canónico elegido
        foreach ($pizzas as &$pz) {
            foreach ($pz['ingredients'] as &$ing) {
                if (isset($bestLabelBySlug[$ing['slug']])) {
                    $ing['label'] = $bestLabelBySlug[$ing['slug']];
                }
            }
            unset($ing);
        }
        unset($pz);

        usort($ingredients, static function (array $a, array $b): int {
            $cmp = $b['count'] <=> $a['count'];
            if ($cmp !== 0) return $cmp;
            return strcasecmp($a['label'], $b['label']);
        });

        $yearsMap        = [];
        $withPhoto       = 0;
        $totalVegetarian = 0;
        foreach ($pizzas as $pz) {
            $yearsMap[(int)$pz['year']] = true;
            if (!empty($pz['has_photo'])) {
                $withPhoto++;
            }
            if (!empty($pz['is_vegetarian'])) {
                $totalVegetarian++;
            }
        }
        $years = array_keys($yearsMap);
        rsort($years, SORT_NUMERIC);

        return [
            'pizzas'      => $pizzas,
            'key_map'     => $keyMap,
            'ingredients' => $ingredients,
            'years'       => $years,
            'stats'       => [
                'total_pizzas'      => count($pizzas),
                'total_with_photo'  => $withPhoto,
                'total_vegetarian'  => $totalVegetarian,
                'total_ingredients' => count($ingredients),
                'year_min'          => !empty($years) ? min($years) : null,
                'year_max'          => !empty($years) ? max($years) : null,
            ],
        ];
    }
}

if (!function_exists('rrbbArchivoIsIndexablePizza')) {
    /**
     * Solo se consideran indexables (e incluidas en sitemap.xml) fichas con foto válida y contenido suficiente.
     */
    function rrbbArchivoIsIndexablePizza(array $pizza): bool {
        if (trim((string)($pizza['name'] ?? '')) === '') return false;
        if ((int)($pizza['year'] ?? 0) < 2022) return false;
        if (trim((string)($pizza['slug'] ?? '')) === '') return false;
        if (empty($pizza['has_photo']) || trim((string)($pizza['img'] ?? '')) === '') return false;

        $descLen  = mb_strlen(trim((string)($pizza['description'] ?? '')), 'UTF-8');
        $ingCount = is_array($pizza['ingredients'] ?? null) ? count($pizza['ingredients']) : 0;
        return ($descLen >= 20 || $ingCount >= 2);
    }
}

if (!function_exists('rrbbArchivoResolvePizzaRoute')) {
    /**
     * Resuelve ruta permanente /archivo/{año}/{slug} o parámetro legado ?pizza=<key>,
     * detectando redirecciones 301 de slugs históricos y 404 reales para fichas inexistentes.
     */
    function rrbbArchivoResolvePizzaRoute(array $catalog, int $year, string $slug, ?PDO $pdo = null, ?string $legacyKey = null): array {
        $pizzas  = is_array($catalog['pizzas'] ?? null) ? $catalog['pizzas'] : [];
        $byKey   = [];
        $byRoute = [];
        foreach ($pizzas as $pz) {
            $pk = strtolower((string)$pz['key']);
            $byKey[$pk] = $pz;
            foreach ($pz['legacy_keys'] ?? [] as $lkAlias) {
                $lka = strtolower(trim((string)$lkAlias));
                if ($lka !== '' && !isset($byKey[$lka])) {
                    $byKey[$lka] = $pz;
                }
            }
            $byRoute[(int)$pz['year'] . '/' . strtolower((string)$pz['slug'])] = $pz;
        }

        // Mapa opcional de redirects en site_settings (archivo_slug_redirects)
        $redirectsMap = [];
        if ($pdo instanceof PDO) {
            try {
                $raw = $pdo->query("SELECT setting_value FROM site_settings WHERE setting_key = 'archivo_slug_redirects' LIMIT 1")->fetchColumn();
                $dec = is_string($raw) ? json_decode($raw, true) : null;
                if (is_array($dec)) {
                    $redirectsMap = $dec;
                }
            } catch (Throwable $e) {}
        }

        if ($legacyKey !== null && trim($legacyKey) !== '') {
            $lk      = trim($legacyKey);
            $lkLower = strtolower($lk);
            if (isset($byKey[$lkLower])) {
                return ['status' => 'redirect', 'pizza' => $byKey[$lkLower], 'target' => $byKey[$lkLower]['url_path']];
            }
            $redirDst = $redirectsMap[$lk] ?? ($redirectsMap[$lkLower] ?? null);
            if ($redirDst !== null) {
                $dstRaw      = (string)$redirDst;
                $dstLower    = strtolower(trim($dstRaw));
                $mapped      = ltrim($dstRaw, '/');
                $mappedRoute = preg_replace('#^archivo/#', '', $mapped);
                if (isset($byKey[$dstLower])) {
                    $tp = $byKey[$dstLower];
                    return ['status' => 'redirect', 'pizza' => $tp, 'target' => $tp['url_path']];
                }
                if (isset($byRoute[strtolower((string)$mappedRoute)])) {
                    $tp = $byRoute[strtolower((string)$mappedRoute)];
                    return ['status' => 'redirect', 'pizza' => $tp, 'target' => $tp['url_path']];
                }
            }
            return ['status' => 'not_found', 'pizza' => null, 'target' => null];
        }

        $normSlug = strtolower(trim($slug));
        if ($year < 2022 || $normSlug === '') {
            return ['status' => 'not_found', 'pizza' => null, 'target' => null];
        }

        $exactKey = $year . '/' . $normSlug;
        if (isset($byRoute[$exactKey])) {
            return ['status' => 'found', 'pizza' => $byRoute[$exactKey], 'target' => $byRoute[$exactKey]['url_path']];
        }

        // Slugs históricos declarados en el registro
        foreach ($pizzas as $pz) {
            if ((int)$pz['year'] === $year && in_array($normSlug, $pz['previous_slugs'] ?? [], true)) {
                return ['status' => 'redirect', 'pizza' => $pz, 'target' => $pz['url_path']];
            }
        }

        // Redirects administrados en site_settings (clave "/archivo/YYYY/old" o "YYYY/old")
        $candidateKeys = ['/archivo/' . $exactKey, 'archivo/' . $exactKey, $exactKey];
        foreach ($candidateKeys as $ck) {
            if (isset($redirectsMap[$ck])) {
                $dst = (string)$redirectsMap[$ck];
                if (isset($byKey[$dst])) {
                    return ['status' => 'redirect', 'pizza' => $byKey[$dst], 'target' => $byKey[$dst]['url_path']];
                }
                $dstRoute = strtolower(ltrim(preg_replace('#^/?archivo/#', '', $dst) ?? '', '/'));
                if (isset($byRoute[$dstRoute])) {
                    return ['status' => 'redirect', 'pizza' => $byRoute[$dstRoute], 'target' => $byRoute[$dstRoute]['url_path']];
                }
                if (strpos($dst, '/') === false && isset($byRoute[$year . '/' . strtolower($dst)])) {
                    $tp = $byRoute[$year . '/' . strtolower($dst)];
                    return ['status' => 'redirect', 'pizza' => $tp, 'target' => $tp['url_path']];
                }
            }
        }

        return ['status' => 'not_found', 'pizza' => null, 'target' => null];
    }
}

if (!function_exists('rrbbArchivoRelatedPizzas')) {
    /**
     * Devuelve pizza anterior/siguiente en orden cronológico y pizzas relacionadas por ingredientes.
     */
    function rrbbArchivoRelatedPizzas(array $catalog, array $current, int $limit = 4): array {
        $pizzas   = is_array($catalog['pizzas'] ?? null) ? $catalog['pizzas'] : [];
        $curKey   = (string)($current['key'] ?? '');
        $curIdx   = null;
        foreach ($pizzas as $idx => $pz) {
            if ((string)($pz['key'] ?? '') === $curKey) {
                $curIdx = $idx;
                break;
            }
        }

        // Lista está ordenada más reciente primero: idx+1 es edición anterior, idx-1 es más reciente
        $prevPizza = ($curIdx !== null && isset($pizzas[$curIdx + 1])) ? $pizzas[$curIdx + 1] : null;
        $nextPizza = ($curIdx !== null && $curIdx > 0 && isset($pizzas[$curIdx - 1])) ? $pizzas[$curIdx - 1] : null;

        $curIngSlugs = [];
        foreach ($current['ingredients'] ?? [] as $ing) {
            if (!empty($ing['slug'])) $curIngSlugs[(string)$ing['slug']] = true;
        }

        $scored = [];
        foreach ($pizzas as $pz) {
            $pk = (string)($pz['key'] ?? '');
            if ($pk === '' || $pk === $curKey) continue;
            $score = 0;
            foreach ($pz['ingredients'] ?? [] as $ing) {
                if (isset($curIngSlugs[(string)($ing['slug'] ?? '')])) {
                    $score += 3;
                }
            }
            if ((int)$pz['year'] === (int)($current['year'] ?? 0)) {
                $score += 1;
            }
            if (!empty($pz['has_photo'])) {
                $score += 2;
            }
            $scored[] = ['score' => $score, 'week_start' => (string)$pz['week_start'], 'pizza' => $pz];
        }

        usort($scored, static function (array $a, array $b): int {
            if ($a['score'] !== $b['score']) return $b['score'] <=> $a['score'];
            return strcmp($b['week_start'], $a['week_start']);
        });

        $related = array_map(static fn(array $row): array => $row['pizza'], array_slice($scored, 0, max(1, $limit)));
        return [
            'prev'    => $prevPizza,
            'next'    => $nextPizza,
            'related' => $related,
        ];
    }
}
