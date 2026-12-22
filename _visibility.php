<?php
/**
 * _visibility.php — Helper compartido de visibilidad por fechas y franjas horarias.
 *
 * Lo usan index.php, carta/index.php, tienda/index.php, editor.php, combos y checkouts
 * para decidir si un producto debe mostrarse en la fecha/día/hora actual, contemplando:
 *   - Ventana de calendario opcional (visible_from / visible_until, inclusive, zona Córdoba)
 *   - Franjas horarias por día con cruces de medianoche
 *     (ej. Viernes de 20:30 a 00:30 sigue visible el Sábado a las 00:15).
 */

if (!function_exists('rrbbCurrentDateYmdCordoba')) {
function rrbbCurrentDateYmdCordoba(): string {
    return (new DateTimeImmutable('now', new DateTimeZone('America/Argentina/Cordoba')))->format('Y-m-d');
}}

if (!function_exists('rrbbNormalizeVisibleDate')) {
function rrbbNormalizeVisibleDate($raw): ?string {
    if ($raw === null) return null;
    $s = trim((string)$raw);
    if ($s === '' || $s === '0000-00-00') return null;
    if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $s)) return null;
    $dt = DateTimeImmutable::createFromFormat('!Y-m-d', $s, new DateTimeZone('America/Argentina/Cordoba'));
    if (!$dt || $dt->format('Y-m-d') !== $s) return null;
    return $s;
}}

if (!function_exists('rrbbHasMenuVisibleDatesColumns')) {
function rrbbHasMenuVisibleDatesColumns(PDO $pdo): bool {
    try {
        $driver = strtolower((string)$pdo->getAttribute(PDO::ATTR_DRIVER_NAME));
        if ($driver === 'sqlite') {
            $cols = $pdo->query('PRAGMA table_info(menu_items)')->fetchAll(PDO::FETCH_ASSOC);
            $names = array_map(static fn(array $c): string => strtolower((string)($c['name'] ?? '')), $cols);
            return in_array('visible_from', $names, true) && in_array('visible_until', $names, true);
        }
        $hasFrom  = (bool)$pdo->query("SHOW COLUMNS FROM menu_items LIKE 'visible_from'")->fetch(PDO::FETCH_ASSOC);
        $hasUntil = (bool)$pdo->query("SHOW COLUMNS FROM menu_items LIKE 'visible_until'")->fetch(PDO::FETCH_ASSOC);
        return $hasFrom && $hasUntil;
    } catch (Throwable $e) {
        error_log('menu_items.visible_from/visible_until check: ' . $e->getMessage());
        return false;
    }
}}

if (!function_exists('rrbbEnsureMenuVisibleDatesColumns')) {
function rrbbEnsureMenuVisibleDatesColumns(PDO $pdo): bool {
    if (rrbbHasMenuVisibleDatesColumns($pdo)) {
        return true;
    }
    try {
        $driver = strtolower((string)$pdo->getAttribute(PDO::ATTR_DRIVER_NAME));
        if ($driver === 'sqlite') {
            $cols = $pdo->query('PRAGMA table_info(menu_items)')->fetchAll(PDO::FETCH_ASSOC);
            $names = array_map(static fn(array $c): string => strtolower((string)($c['name'] ?? '')), $cols);
            if (!in_array('visible_from', $names, true)) {
                $pdo->exec('ALTER TABLE menu_items ADD COLUMN visible_from TEXT NULL DEFAULT NULL');
            }
            if (!in_array('visible_until', $names, true)) {
                $pdo->exec('ALTER TABLE menu_items ADD COLUMN visible_until TEXT NULL DEFAULT NULL');
            }
        } else {
            if (!$pdo->query("SHOW COLUMNS FROM menu_items LIKE 'visible_from'")->fetch(PDO::FETCH_ASSOC)) {
                $pdo->exec('ALTER TABLE menu_items ADD COLUMN visible_from DATE NULL DEFAULT NULL AFTER visible_days');
            }
            if (!$pdo->query("SHOW COLUMNS FROM menu_items LIKE 'visible_until'")->fetch(PDO::FETCH_ASSOC)) {
                $pdo->exec('ALTER TABLE menu_items ADD COLUMN visible_until DATE NULL DEFAULT NULL AFTER visible_from');
            }
        }
    } catch (Throwable $e) {
        error_log('menu_items.visible_from/visible_until ensure: ' . $e->getMessage());
    }
    return rrbbHasMenuVisibleDatesColumns($pdo);
}}

if (!function_exists('rrbbFormatShortDateEs')) {
function rrbbFormatShortDateEs(string $ymd): string {
    $norm = rrbbNormalizeVisibleDate($ymd);
    if ($norm === null) return '';
    $dt = DateTimeImmutable::createFromFormat('!Y-m-d', $norm, new DateTimeZone('America/Argentina/Cordoba'));
    if (!$dt) return $norm;
    $dowNames = [1 => 'Lun', 2 => 'Mar', 3 => 'Mié', 4 => 'Jue', 5 => 'Vie', 6 => 'Sáb', 7 => 'Dom'];
    $dow = (int)$dt->format('N');
    return ($dowNames[$dow] ?? '') . ' ' . $dt->format('d/m');
}}

if (!function_exists('rrbbGetItemDateWindowStatus')) {
function rrbbGetItemDateWindowStatus(array $item, ?string $todayYmd = null): array {
    $from  = rrbbNormalizeVisibleDate($item['visible_from'] ?? null);
    $until = rrbbNormalizeVisibleDate($item['visible_until'] ?? null);
    $today = rrbbNormalizeVisibleDate($todayYmd) ?? rrbbCurrentDateYmdCordoba();

    if ($from === null && $until === null) {
        return [
            'has_window'  => false,
            'state'       => 'always',
            'from'        => null,
            'until'       => null,
            'short_range' => '',
            'badge_text'  => '',
        ];
    }

    if ($from !== null && $until !== null) {
        $shortRange = rrbbFormatShortDateEs($from) . ' – ' . rrbbFormatShortDateEs($until);
    } elseif ($from !== null) {
        $shortRange = 'Desde ' . rrbbFormatShortDateEs($from);
    } else {
        $shortRange = 'Hasta ' . rrbbFormatShortDateEs($until);
    }

    if ($from !== null && $until !== null && $from > $until) {
        $state = 'invalid';
        $badge = 'Rango inválido (' . $shortRange . ')';
    } elseif ($from !== null && $today < $from) {
        $state = 'scheduled';
        $badge = 'Programado: ' . $shortRange;
    } elseif ($until !== null && $today > $until) {
        $state = 'expired';
        $badge = 'Vencido (' . $shortRange . ')';
    } else {
        $state = 'active';
        $badge = $shortRange;
    }

    return [
        'has_window'  => true,
        'state'       => $state,
        'from'        => $from,
        'until'       => $until,
        'short_range' => $shortRange,
        'badge_text'  => $badge,
    ];
}}

if (!function_exists('prevDayEs')) {
function prevDayEs(string $dayEs): string {
    $days = ['Lunes','Martes','Miércoles','Jueves','Viernes','Sábado','Domingo'];
    $idx  = array_search($dayEs, $days, true);
    if ($idx === false) return $dayEs;
    return $days[($idx + 6) % 7];
}}

if (!function_exists('isItemVisibleNow')) {
function isItemVisibleNow(array $item, string $currentDayEs, string $currentTime, ?string $currentDateYmd = null): bool {
    $from  = rrbbNormalizeVisibleDate($item['visible_from'] ?? null);
    $until = rrbbNormalizeVisibleDate($item['visible_until'] ?? null);

    if ($from !== null && $until !== null && $from > $until) {
        return false;
    }

    $todayInWindow     = true;
    $yesterdayInWindow = true;
    if ($from !== null || $until !== null) {
        $todayYmd = rrbbNormalizeVisibleDate($currentDateYmd) ?? rrbbCurrentDateYmdCordoba();
        $todayDt  = DateTimeImmutable::createFromFormat('!Y-m-d', $todayYmd, new DateTimeZone('America/Argentina/Cordoba'));
        $yesterdayYmd = $todayDt ? $todayDt->modify('-1 day')->format('Y-m-d') : $todayYmd;

        $dateInWindow = static function (string $ymd) use ($from, $until): bool {
            if ($from !== null && $ymd < $from) return false;
            if ($until !== null && $ymd > $until) return false;
            return true;
        };

        $todayInWindow     = $dateInWindow($todayYmd);
        $yesterdayInWindow = $dateInWindow($yesterdayYmd);

        if (!$todayInWindow && !$yesterdayInWindow) {
            return false;
        }
    }

    $json = $item['visible_days'] ?? null;
    $yesterdayEs = prevDayEs($currentDayEs);

    // Sin restricción de días → siempre visible dentro de la ventana de fechas (revisa horario legado si existe)
    if (!$json || $json === '[]' || $json === 'null') {
        $start = trim((string)($item['visible_start_time'] ?? ''));
        $end   = trim((string)($item['visible_end_time']   ?? ''));
        if ($start === '' && $end === '') return $todayInWindow;
        if ($start !== '' && $end !== '') {
            $sCmp = (strlen($start) === 5) ? ($start . ':00') : $start;
            $eCmp = (strlen($end)   === 5) ? ($end   . ':59') : $end;
            if ($start <= $end) {
                return $todayInWindow && $currentTime >= $sCmp && $currentTime <= $eCmp;
            }
            return ($todayInWindow && $currentTime >= $sCmp)
                || ($yesterdayInWindow && $currentTime <= $eCmp);
        }
        return $todayInWindow;
    }

    $decoded = json_decode($json, true);
    if (!is_array($decoded) || empty($decoded)) return $todayInWindow;

    // Formato nuevo: array de objetos [{'days':['Viernes'],'start':'20:30','end':'00:30'}, ...]
    if (isset($decoded[0]) && is_array($decoded[0]) && array_key_exists('start', $decoded[0])) {
        foreach ($decoded as $franja) {
            $days  = isset($franja['days']) && is_array($franja['days']) ? $franja['days'] : [];
            $start = trim((string)($franja['start'] ?? ''));
            $end   = trim((string)($franja['end']   ?? ''));
            if (empty($days)) continue;

            // Normalizar HH:MM -> HH:MM:00 para comparar con $currentTime (HH:MM:SS)
            $sCmp = (strlen($start) === 5) ? ($start . ':00') : $start;
            $eCmp = (strlen($end)   === 5) ? ($end   . ':59') : $end;

            if ($start === '' || $end === '') {
                if ($todayInWindow && in_array($currentDayEs, $days, true)) return true;
                continue;
            }

            if ($start <= $end) {
                if ($todayInWindow && in_array($currentDayEs, $days, true) && $currentTime >= $sCmp && $currentTime <= $eCmp) {
                    return true;
                }
            } else {
                // Cruza medianoche (ej. Viernes 20:30 a 00:30):
                // Parte nocturna del mismo día (20:30..23:59:59) O madrugada del día siguiente (00:00..00:30)
                if ($todayInWindow && in_array($currentDayEs, $days, true) && $currentTime >= $sCmp) {
                    return true;
                }
                if ($yesterdayInWindow && in_array($yesterdayEs, $days, true) && $currentTime <= $eCmp) {
                    return true;
                }
            }
        }
        return false;
    }

    // Formato legado: array plano de días
    $start = trim((string)($item['visible_start_time'] ?? ''));
    $end   = trim((string)($item['visible_end_time']   ?? ''));
    if ($start === '' || $end === '') {
        return $todayInWindow && in_array($currentDayEs, $decoded, true);
    }
    $sCmp = (strlen($start) === 5) ? ($start . ':00') : $start;
    $eCmp = (strlen($end)   === 5) ? ($end   . ':59') : $end;
    if ($start <= $end) {
        return $todayInWindow && in_array($currentDayEs, $decoded, true) && $currentTime >= $sCmp && $currentTime <= $eCmp;
    }
    return ($todayInWindow && in_array($currentDayEs, $decoded, true) && $currentTime >= $sCmp)
        || ($yesterdayInWindow && in_array($yesterdayEs,  $decoded, true) && $currentTime <= $eCmp);
}}
