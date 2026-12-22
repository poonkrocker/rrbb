<?php
/**
 * _pricing_helpers.php — Helpers compartidos de precio tachado (compare_at_price)
 *                        y cálculo automático de descuento / ribbon (-X% OFF).
 *
 * El precio efectivo cobrado siempre sigue siendo `menu_items.price` y
 * `menu_item_variants.price`. Nunca se modifica `menu_items.secondary_price`
 * (que almacena el stock en Tienda).
 */

if (!function_exists('rrbbHasCompareAtPriceColumns')) {
function rrbbHasCompareAtPriceColumns(PDO $pdo): bool {
    try {
        $driver = strtolower((string)$pdo->getAttribute(PDO::ATTR_DRIVER_NAME));
        if ($driver === 'sqlite') {
            $miCols = array_map(
                static fn(array $c): string => strtolower((string)($c['name'] ?? '')),
                $pdo->query('PRAGMA table_info(menu_items)')->fetchAll(PDO::FETCH_ASSOC)
            );
            $hasItems = in_array('compare_at_price', $miCols, true);

            $hasVarTbl = (bool)$pdo->query("SELECT name FROM sqlite_master WHERE type='table' AND name='menu_item_variants'")->fetchColumn();
            if (!$hasVarTbl) {
                return $hasItems;
            }
            $mvCols = array_map(
                static fn(array $c): string => strtolower((string)($c['name'] ?? '')),
                $pdo->query('PRAGMA table_info(menu_item_variants)')->fetchAll(PDO::FETCH_ASSOC)
            );
            return $hasItems && in_array('compare_at_price', $mvCols, true);
        }

        $hasItems = (bool)$pdo->query("SHOW COLUMNS FROM menu_items LIKE 'compare_at_price'")->fetch(PDO::FETCH_ASSOC);
        $hasVarTbl = (bool)$pdo->query("SHOW TABLES LIKE 'menu_item_variants'")->fetch(PDO::FETCH_NUM);
        if (!$hasVarTbl) {
            return $hasItems;
        }
        $hasVars = (bool)$pdo->query("SHOW COLUMNS FROM menu_item_variants LIKE 'compare_at_price'")->fetch(PDO::FETCH_ASSOC);
        return $hasItems && $hasVars;
    } catch (Throwable $e) {
        error_log('compare_at_price check: ' . $e->getMessage());
        return false;
    }
}}

if (!function_exists('rrbbEnsureCompareAtPriceColumns')) {
function rrbbEnsureCompareAtPriceColumns(PDO $pdo): bool {
    if (rrbbHasCompareAtPriceColumns($pdo)) {
        return true;
    }
    try {
        $driver = strtolower((string)$pdo->getAttribute(PDO::ATTR_DRIVER_NAME));
        if ($driver === 'sqlite') {
            $hasItemsTbl = (bool)$pdo->query("SELECT name FROM sqlite_master WHERE type='table' AND name='menu_items'")->fetchColumn();
            if ($hasItemsTbl) {
                $miCols = array_map(
                    static fn(array $c): string => strtolower((string)($c['name'] ?? '')),
                    $pdo->query('PRAGMA table_info(menu_items)')->fetchAll(PDO::FETCH_ASSOC)
                );
                if (!in_array('compare_at_price', $miCols, true)) {
                    $pdo->exec('ALTER TABLE menu_items ADD COLUMN compare_at_price REAL NULL DEFAULT NULL');
                }
            }
            $hasVarTbl = (bool)$pdo->query("SELECT name FROM sqlite_master WHERE type='table' AND name='menu_item_variants'")->fetchColumn();
            if ($hasVarTbl) {
                $mvCols = array_map(
                    static fn(array $c): string => strtolower((string)($c['name'] ?? '')),
                    $pdo->query('PRAGMA table_info(menu_item_variants)')->fetchAll(PDO::FETCH_ASSOC)
                );
                if (!in_array('compare_at_price', $mvCols, true)) {
                    $pdo->exec('ALTER TABLE menu_item_variants ADD COLUMN compare_at_price REAL NULL DEFAULT NULL');
                }
            }
        } else {
            if (!$pdo->query("SHOW COLUMNS FROM menu_items LIKE 'compare_at_price'")->fetch(PDO::FETCH_ASSOC)) {
                $pdo->exec('ALTER TABLE menu_items ADD COLUMN compare_at_price DECIMAL(10,2) NULL DEFAULT NULL AFTER price');
            }
            $hasVarTbl = (bool)$pdo->query("SHOW TABLES LIKE 'menu_item_variants'")->fetch(PDO::FETCH_NUM);
            if ($hasVarTbl && !$pdo->query("SHOW COLUMNS FROM menu_item_variants LIKE 'compare_at_price'")->fetch(PDO::FETCH_ASSOC)) {
                $pdo->exec('ALTER TABLE menu_item_variants ADD COLUMN compare_at_price DECIMAL(10,2) NULL DEFAULT NULL AFTER price');
            }
        }
    } catch (Throwable $e) {
        error_log('compare_at_price ensure: ' . $e->getMessage());
    }
    return rrbbHasCompareAtPriceColumns($pdo);
}}

if (!function_exists('rrbbParseOptionalComparePrice')) {
function rrbbParseOptionalComparePrice($raw): array {
    if ($raw === null) {
        return ['valid' => true, 'value' => null];
    }
    $s = trim((string)$raw);
    if ($s === '') {
        return ['valid' => true, 'value' => null];
    }
    if (strpos($s, ',') !== false && strpos($s, '.') === false) {
        $s = str_replace(',', '.', $s);
    }
    if (!is_numeric($s)) {
        return ['valid' => false, 'value' => null];
    }
    $val = round((float)$s, 2);
    if ($val <= 0.0) {
        return ['valid' => false, 'value' => null];
    }
    return ['valid' => true, 'value' => $val];
}}

if (!function_exists('rrbbComputeDiscountMeta')) {
function rrbbComputeDiscountMeta(float $salePrice, $compareAtPrice): array {
    $sale = round($salePrice, 2);
    $cmp  = null;
    if ($compareAtPrice !== null && $compareAtPrice !== '' && is_numeric($compareAtPrice)) {
        $parsed = round((float)$compareAtPrice, 2);
        if ($parsed > 0.0) {
            $cmp = $parsed;
        }
    }

    if ($sale <= 0.0 || $cmp === null || $cmp <= $sale) {
        return [
            'has_discount'     => false,
            'sale_price'       => $sale,
            'compare_at_price' => null,
            'savings'          => 0.0,
            'discount_percent' => 0,
            'ribbon_text'      => '',
        ];
    }

    $savings = max(0.0, round($cmp - $sale, 2));
    $pct     = ($cmp > 0.0 && $savings > 0.0) ? (int)round(($savings / $cmp) * 100.0) : 0;

    return [
        'has_discount'     => true,
        'sale_price'       => $sale,
        'compare_at_price' => $cmp,
        'savings'          => $savings,
        'discount_percent' => $pct,
        'ribbon_text'      => ($pct > 0) ? ('-' . $pct . '% OFF') : '',
    ];
}}

if (!function_exists('rrbbResolveVariantComparePrice')) {
function rrbbResolveVariantComparePrice(array $variant, array $item, array $allVariants = []): ?float {
    $vPrice = round((float)($variant['price'] ?? 0), 2);
    if ($vPrice <= 0.0) {
        return null;
    }

    $vRaw = $variant['compare_at_price'] ?? null;
    if ($vRaw !== null && $vRaw !== '' && is_numeric($vRaw)) {
        $vCmp = round((float)$vRaw, 2);
        if ($vCmp > $vPrice) {
            return $vCmp;
        }
        return null;
    }

    // Herencia desde el producto padre solo si ninguna variante define su propio compare_at_price
    // y el precio de esta variante coincide con el precio base del producto.
    $anyVarHasCmp = false;
    foreach ($allVariants as $av) {
        $avRaw = $av['compare_at_price'] ?? null;
        if ($avRaw !== null && $avRaw !== '' && is_numeric($avRaw) && (float)$avRaw > 0.0) {
            $anyVarHasCmp = true;
            break;
        }
    }
    if ($anyVarHasCmp) {
        return null;
    }

    $iRaw = $item['compare_at_price'] ?? null;
    if ($iRaw === null || $iRaw === '' || !is_numeric($iRaw)) {
        return null;
    }
    $iCmp   = round((float)$iRaw, 2);
    $iPrice = round((float)($item['price'] ?? 0), 2);
    if ($iCmp > $vPrice && abs($vPrice - $iPrice) < 0.01) {
        return $iCmp;
    }
    return null;
}}

if (!function_exists('rrbbGetItemDiscountSummary')) {
function rrbbGetItemDiscountSummary(array $item, array $variants = []): array {
    $count = count($variants);

    // Producto simple sin variantes
    if ($count === 0) {
        $meta = rrbbComputeDiscountMeta((float)($item['price'] ?? 0), $item['compare_at_price'] ?? null);
        return [
            'has_discount'         => $meta['has_discount'],
            'sale_price'           => $meta['sale_price'],
            'compare_at_price'     => $meta['compare_at_price'],
            'savings'              => $meta['savings'],
            'discount_percent'     => $meta['discount_percent'],
            'max_discount_percent' => $meta['discount_percent'],
            'min_discount_percent' => $meta['discount_percent'],
            'is_range'             => false,
            'ribbon_text'          => $meta['ribbon_text'],
        ];
    }

    // Variantes inline (1 a 3): la tarjeta muestra la variante por defecto (índice 0)
    if ($count <= 3) {
        $first    = $variants[0];
        $firstCmp = rrbbResolveVariantComparePrice($first, $item, $variants);
        $meta     = rrbbComputeDiscountMeta((float)($first['price'] ?? 0), $firstCmp);
        return [
            'has_discount'         => $meta['has_discount'],
            'sale_price'           => $meta['sale_price'],
            'compare_at_price'     => $meta['compare_at_price'],
            'savings'              => $meta['savings'],
            'discount_percent'     => $meta['discount_percent'],
            'max_discount_percent' => $meta['discount_percent'],
            'min_discount_percent' => $meta['discount_percent'],
            'is_range'             => false,
            'ribbon_text'          => $meta['ribbon_text'],
        ];
    }

    // Variantes en modal (>3): resumen basado en la opción más económica y rango de porcentajes
    $cheapestVar  = null;
    $cheapestMeta = null;
    $pcts         = [];
    $allDiscounted = true;

    foreach ($variants as $v) {
        $vp   = (float)($v['price'] ?? 0);
        $vcmp = rrbbResolveVariantComparePrice($v, $item, $variants);
        $vm   = rrbbComputeDiscountMeta($vp, $vcmp);

        if ($cheapestVar === null || $vp < (float)($cheapestVar['price'] ?? 0)) {
            $cheapestVar  = $v;
            $cheapestMeta = $vm;
        }
        if ($vm['has_discount'] && $vm['discount_percent'] > 0) {
            $pcts[] = $vm['discount_percent'];
        } else {
            $allDiscounted = false;
        }
    }

    $minPct = !empty($pcts) ? min($pcts) : 0;
    $maxPct = !empty($pcts) ? max($pcts) : 0;
    $isRange = (!empty($pcts) && (!$allDiscounted || $minPct !== $maxPct));

    $ribbon = '';
    if ($maxPct > 0) {
        $ribbon = $isRange ? ('Hasta -' . $maxPct . '% OFF') : ('-' . $maxPct . '% OFF');
    }

    $hasAnyDiscount = ($cheapestMeta && $cheapestMeta['has_discount']) || !empty($pcts);

    return [
        'has_discount'         => $hasAnyDiscount,
        'sale_price'           => $cheapestMeta ? $cheapestMeta['sale_price'] : round((float)($item['price'] ?? 0), 2),
        'compare_at_price'     => ($cheapestMeta && $cheapestMeta['has_discount']) ? $cheapestMeta['compare_at_price'] : null,
        'savings'              => ($cheapestMeta && $cheapestMeta['has_discount']) ? $cheapestMeta['savings'] : 0.0,
        'discount_percent'     => $cheapestMeta ? $cheapestMeta['discount_percent'] : 0,
        'max_discount_percent' => $maxPct,
        'min_discount_percent' => $minPct,
        'is_range'             => $isRange,
        'ribbon_text'          => $ribbon,
    ];
}}
