<?php
/**
 * _shipping_helpers.php — Motor de cálculo de envíos por distancia (Google Maps Geocoding + Routes API v2)
 *                         y tabla de costos de cadetes administrable desde editor.php.
 *
 * Credencial en /home/c2652217/config.php (fuera del repo):
 *   'google_maps' => [
 *       'api_key' => 'AIza...',
 *   ],
 *
 * APIs requeridas en Google Cloud Console (ambas con 10.000 consultas gratis/mes en SKU Essentials):
 *   1. Geocoding API
 *   2. Routes API (Compute Routes con routingPreference = TRAFFIC_UNAWARE -> Essentials)
 */

declare(strict_types=1);

if (!function_exists('rrbbGetGoogleMapsApiKey')) {
    function rrbbGetGoogleMapsApiKey(?array $config = null): string {
        $cfg = is_array($config) ? $config : [];
        return trim((string)(
            $cfg['google_maps']['api_key']
            ?? $cfg['google_maps_api_key']
            ?? getenv('GOOGLE_MAPS_API_KEY')
            ?: ''
        ));
    }
}

if (!function_exists('ensureShippingSchema')) {
    function ensureShippingSchema(PDO $pdo): void {
        $pdo->exec("
            CREATE TABLE IF NOT EXISTS shipping_rates (
                id     INT AUTO_INCREMENT PRIMARY KEY,
                max_km DECIMAL(6,2) NOT NULL,
                price  DECIMAL(10,2) NOT NULL,
                label  VARCHAR(100) NULL,
                UNIQUE KEY uq_max_km (max_km)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
        ");

        $pdo->exec("
            CREATE TABLE IF NOT EXISTS shipping_quote_cache (
                addr_hash         CHAR(64) PRIMARY KEY,
                normalized_query  VARCHAR(255) NOT NULL,
                formatted_address VARCHAR(255) NOT NULL,
                lat               DECIMAL(10,7) NOT NULL,
                lng               DECIMAL(10,7) NOT NULL,
                distance_meters   INT NOT NULL,
                duration_seconds  INT NOT NULL,
                created_at        DATETIME NOT NULL,
                INDEX idx_created (created_at)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
        ");
    }
}

if (!function_exists('rrbbGetShippingSettings')) {
    function rrbbGetShippingSettings(PDO $pdo): array {
        $defaults = [
            'origin_address' => '27 de Abril 798, Alberdi, Córdoba, Argentina',
            'origin_lat'     => -31.413920,
            'origin_lng'     => -64.197666,
            'city_bias'      => 'Córdoba, Argentina',
            'travel_mode'    => 'DRIVE',
            'apply_tienda'   => true,
            'apply_carta'    => true,
            'fixed_store'    => 0.0,
        ];

        try {
            $keys = [
                'shipping_origin_address',
                'shipping_origin_lat',
                'shipping_origin_lng',
                'shipping_city_bias',
                'shipping_travel_mode',
                'shipping_apply_tienda',
                'shipping_apply_carta',
                'store_shipping_cost',
            ];
            $ph = implode(',', array_fill(0, count($keys), '?'));
            $st = $pdo->prepare("SELECT setting_key, setting_value FROM site_settings WHERE setting_key IN ($ph)");
            $st->execute($keys);
            foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $row) {
                $k = (string)$row['setting_key'];
                $v = trim((string)$row['setting_value']);
                if ($k === 'shipping_origin_address' && $v !== '') $defaults['origin_address'] = $v;
                elseif ($k === 'shipping_origin_lat' && is_numeric($v)) $defaults['origin_lat'] = (float)$v;
                elseif ($k === 'shipping_origin_lng' && is_numeric($v)) $defaults['origin_lng'] = (float)$v;
                elseif ($k === 'shipping_city_bias' && $v !== '') $defaults['city_bias'] = $v;
                elseif ($k === 'shipping_travel_mode' && in_array($v, ['DRIVE', 'TWO_WHEELER'], true)) $defaults['travel_mode'] = $v;
                elseif ($k === 'shipping_apply_tienda') $defaults['apply_tienda'] = ($v === '1');
                elseif ($k === 'shipping_apply_carta')  $defaults['apply_carta']  = ($v === '1');
                elseif ($k === 'store_shipping_cost' && is_numeric($v)) $defaults['fixed_store'] = max(0.0, round((float)$v, 2));
            }
        } catch (Throwable $e) {
            // Usa defaults si site_settings no existe todavía
        }

        return $defaults;
    }
}

if (!function_exists('rrbbGetShippingRates')) {
    function rrbbGetShippingRates(PDO $pdo): array {
        try {
            ensureShippingSchema($pdo);
            $rows = $pdo->query("SELECT id, max_km, price, label FROM shipping_rates ORDER BY max_km ASC")->fetchAll(PDO::FETCH_ASSOC);
            return array_map(static function (array $r): array {
                return [
                    'id'     => (int)$r['id'],
                    'max_km' => round((float)$r['max_km'], 2),
                    'price'  => round((float)$r['price'], 2),
                    'label'  => (string)($r['label'] ?? ''),
                ];
            }, $rows);
        } catch (Throwable $e) {
            return [];
        }
    }
}

if (!function_exists('rrbbIsDynamicShippingEnabled')) {
    function rrbbIsDynamicShippingEnabled(PDO $pdo, ?array $config, string $channel = 'tienda'): bool {
        $apiKey = rrbbGetGoogleMapsApiKey($config);
        if ($apiKey === '') return false;
        $rates = rrbbGetShippingRates($pdo);
        if (empty($rates)) return false;
        $settings = rrbbGetShippingSettings($pdo);
        if ($channel === 'carta')  return !empty($settings['apply_carta']);
        if ($channel === 'tienda') return !empty($settings['apply_tienda']);
        return true;
    }
}

if (!function_exists('rrbbCallGoogleGeocode')) {
    function rrbbCallGoogleGeocode(string $apiKey, string $query): array {
        // Acotar búsqueda a Córdoba, Argentina (viewport alrededor de Córdoba Capital + alrededores)
        $params = http_build_query([
            'address'    => $query,
            'components' => 'country:AR|administrative_area:Córdoba',
            'bounds'     => '-31.58,-64.38|-31.22,-64.02',
            'language'   => 'es',
            'region'     => 'ar',
            'key'        => $apiKey,
        ]);
        $url = 'https://maps.googleapis.com/maps/api/geocode/json?' . $params;

        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT        => 12,
            CURLOPT_CONNECTTIMEOUT => 6,
            CURLOPT_SSL_VERIFYPEER => true,
        ]);
        $body = curl_exec($ch);
        $err  = curl_error($ch);
        $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);

        if ($body === false || $code < 200 || $code >= 300) {
            error_log("Google Geocode error (HTTP {$code}): {$err}");
            return ['ok' => false, 'error' => 'No se pudo consultar Google Maps en este momento. Intentá nuevamente.'];
        }

        $json = json_decode((string)$body, true);
        if (!is_array($json)) {
            return ['ok' => false, 'error' => 'Respuesta inválida de Google Maps.'];
        }

        $status = (string)($json['status'] ?? 'UNKNOWN');
        if ($status === 'ZERO_RESULTS') {
            return ['ok' => false, 'error' => 'No encontramos esa dirección en Córdoba. Probá indicando calle y altura (ej. Av. Colón 2500).'];
        }
        if ($status !== 'OK' || empty($json['results'][0])) {
            error_log("Google Geocode status={$status}: " . ($json['error_message'] ?? ''));
            return ['ok' => false, 'error' => 'No se pudo validar la dirección con Google Maps (' . $status . ').'];
        }

        $first = $json['results'][0];
        $types = is_array($first['types'] ?? null) ? $first['types'] : [];
        // Rechazar resultados demasiado genéricos (solo ciudad o provincia sin calle/altura)
        $tooBroad = ['locality', 'administrative_area_level_1', 'administrative_area_level_2', 'country', 'postal_code'];
        if (!empty($types) && count(array_diff($types, $tooBroad)) === 0) {
            return ['ok' => false, 'error' => 'Ingresá una dirección más precisa con calle y altura (ej. 27 de Abril 1450).'];
        }

        $loc = $first['geometry']['location'] ?? null;
        if (!is_array($loc) || !isset($loc['lat'], $loc['lng'])) {
            return ['ok' => false, 'error' => 'No pudimos obtener las coordenadas de esa dirección.'];
        }

        return [
            'ok'                => true,
            'lat'               => (float)$loc['lat'],
            'lng'               => (float)$loc['lng'],
            'formatted_address' => (string)($first['formatted_address'] ?? $query),
        ];
    }
}

if (!function_exists('rrbbCallGoogleRoutes')) {
    function rrbbCallGoogleRoutes(
        string $apiKey,
        float $origLat,
        float $origLng,
        float $destLat,
        float $destLng,
        string $travelMode = 'DRIVE'
    ): array {
        $payload = [
            'origin' => [
                'location' => [
                    'latLng' => ['latitude' => $origLat, 'longitude' => $origLng],
                ],
            ],
            'destination' => [
                'location' => [
                    'latLng' => ['latitude' => $destLat, 'longitude' => $destLng],
                ],
            ],
            'travelMode'        => in_array($travelMode, ['DRIVE', 'TWO_WHEELER'], true) ? $travelMode : 'DRIVE',
            // TRAFFIC_UNAWARE mantiene la consulta en SKU Essentials (10.000 consultas gratis/mes)
            'routingPreference' => 'TRAFFIC_UNAWARE',
            'units'             => 'METRIC',
            'languageCode'      => 'es-AR',
        ];

        $ch = curl_init('https://routes.googleapis.com/directions/v2:computeRoutes');
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_POST           => true,
            CURLOPT_HTTPHEADER     => [
                'Content-Type: application/json',
                'X-Goog-Api-Key: ' . $apiKey,
                'X-Goog-FieldMask: routes.distanceMeters,routes.duration',
            ],
            CURLOPT_POSTFIELDS     => json_encode($payload),
            CURLOPT_TIMEOUT        => 12,
            CURLOPT_CONNECTTIMEOUT => 6,
            CURLOPT_SSL_VERIFYPEER => true,
        ]);
        $body = curl_exec($ch);
        $err  = curl_error($ch);
        $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);

        if ($body === false || $code < 200 || $code >= 300) {
            error_log("Google Routes API error (HTTP {$code}): {$err} | body=" . substr((string)$body, 0, 300));
            return ['ok' => false, 'error' => 'No se pudo calcular la distancia con Google Maps. Verificá que Routes API esté habilitada.'];
        }

        $json = json_decode((string)$body, true);
        if (!is_array($json) || empty($json['routes'][0])) {
            // Si TWO_WHEELER no devolvió ruta en la zona, reintentar con DRIVE automáticamente
            if ($travelMode === 'TWO_WHEELER') {
                return rrbbCallGoogleRoutes($apiKey, $origLat, $origLng, $destLat, $destLng, 'DRIVE');
            }
            return ['ok' => false, 'error' => 'No encontramos una ruta válida hasta esa dirección.'];
        }

        $route  = $json['routes'][0];
        $meters = (int)($route['distanceMeters'] ?? 0);
        $durStr = (string)($route['duration'] ?? '0s');
        $secs   = (int)preg_replace('/\D+/', '', $durStr);

        return [
            'ok'               => true,
            'distance_meters'  => max(0, $meters),
            'duration_seconds' => max(0, $secs),
        ];
    }
}

if (!function_exists('rrbbQuoteShipping')) {
    /**
     * Calcula el costo de envío para una dirección usando Google Maps + tabla `shipping_rates`.
     * Si Google Maps o la tabla no están configurados (o el canal no tiene habilitado el cálculo),
     * devuelve el comportamiento de respaldo (costo fijo en tienda o a coordinar por WhatsApp).
     */
    function rrbbQuoteShipping(PDO $pdo, ?array $config, string $rawAddress, string $channel = 'tienda'): array {
        $address = trim(preg_replace('/\s+/', ' ', $rawAddress));
        $settings = rrbbGetShippingSettings($pdo);
        $apiKey   = rrbbGetGoogleMapsApiKey($config);
        $rates    = rrbbGetShippingRates($pdo);

        $channelEnabled = ($channel === 'carta')
            ? !empty($settings['apply_carta'])
            : ($channel === 'tienda' ? !empty($settings['apply_tienda']) : true);

        if ($channel === 'test') {
            if ($apiKey === '') {
                return ['ok' => false, 'error' => "Falta configurar 'google_maps' => ['api_key' => 'AIza...'] en /home/c2652217/config.php."];
            }
            if (empty($rates)) {
                return ['ok' => false, 'error' => 'Todavía no cargaste ningún tramo en la tabla de costos de cadetes. Guardá al menos un tramo para probar.'];
            }
        }

        if ($apiKey === '' || empty($rates) || !$channelEnabled) {
            $fixed = ($channel === 'tienda') ? (float)$settings['fixed_store'] : 0.0;
            return [
                'ok'      => true,
                'mode'    => $fixed > 0 ? 'fixed' : 'coordinate',
                'cost'    => round($fixed, 2),
                'message' => $fixed > 0
                    ? 'Costo fijo de envío a domicilio.'
                    : 'El costo del envío se coordina por WhatsApp.',
            ];
        }

        if (mb_strlen($address, 'UTF-8') < 4) {
            return ['ok' => false, 'error' => 'Ingresá calle y altura para calcular el envío.'];
        }

        // Agregar sesgo de ciudad si el cliente no escribió Córdoba
        $query = $address;
        if (stripos($query, 'cordoba') === false && stripos($query, 'córdoba') === false) {
            $query .= ', ' . $settings['city_bias'];
        }

        $cacheKey = hash('sha256', mb_strtolower(
            $query . '|' . $settings['origin_lat'] . '|' . $settings['origin_lng'] . '|' . $settings['travel_mode'],
            'UTF-8'
        ));

        $distanceMeters  = null;
        $durationSeconds = 0;
        $formattedAddr   = '';
        $cached          = false;

        try {
            ensureShippingSchema($pdo);
            $stCache = $pdo->prepare("
                SELECT formatted_address, distance_meters, duration_seconds
                FROM shipping_quote_cache
                WHERE addr_hash = ?
                  AND created_at >= DATE_SUB(NOW(), INTERVAL 30 DAY)
                LIMIT 1
            ");
            $stCache->execute([$cacheKey]);
            $cRow = $stCache->fetch(PDO::FETCH_ASSOC);
            if ($cRow) {
                $formattedAddr   = (string)$cRow['formatted_address'];
                $distanceMeters  = (int)$cRow['distance_meters'];
                $durationSeconds = (int)$cRow['duration_seconds'];
                $cached          = true;
            }
        } catch (Throwable $e) {
            // Continuar sin caché si falla lectura
        }

        if ($distanceMeters === null) {
            $geo = rrbbCallGoogleGeocode($apiKey, $query);
            if (empty($geo['ok'])) {
                return ['ok' => false, 'error' => $geo['error'] ?? 'No pudimos ubicar esa dirección.'];
            }

            $route = rrbbCallGoogleRoutes(
                $apiKey,
                (float)$settings['origin_lat'],
                (float)$settings['origin_lng'],
                (float)$geo['lat'],
                (float)$geo['lng'],
                (string)$settings['travel_mode']
            );
            if (empty($route['ok'])) {
                return ['ok' => false, 'error' => $route['error'] ?? 'No pudimos calcular la ruta hasta esa dirección.'];
            }

            $formattedAddr   = (string)$geo['formatted_address'];
            $distanceMeters  = (int)$route['distance_meters'];
            $durationSeconds = (int)$route['duration_seconds'];

            try {
                $insCache = $pdo->prepare("
                    INSERT INTO shipping_quote_cache
                        (addr_hash, normalized_query, formatted_address, lat, lng, distance_meters, duration_seconds, created_at)
                    VALUES (?, ?, ?, ?, ?, ?, ?, ?)
                    ON DUPLICATE KEY UPDATE
                        formatted_address = VALUES(formatted_address),
                        lat               = VALUES(lat),
                        lng               = VALUES(lng),
                        distance_meters   = VALUES(distance_meters),
                        duration_seconds  = VALUES(duration_seconds),
                        created_at        = VALUES(created_at)
                ");
                $insCache->execute([
                    $cacheKey,
                    substr($query, 0, 255),
                    substr($formattedAddr, 0, 255),
                    round((float)$geo['lat'], 7),
                    round((float)$geo['lng'], 7),
                    $distanceMeters,
                    $durationSeconds,
                    date('Y-m-d H:i:s'),
                ]);
            } catch (Throwable $e) {
                error_log('shipping_quote_cache save error: ' . $e->getMessage());
            }
        }

        $distanceKm  = round($distanceMeters / 1000, 2);
        $durationMin = max(1, (int)round($durationSeconds / 60));

        // Buscar el tramo correspondiente en la tabla de cadetes (ordenada por max_km ASC)
        $matched = null;
        $maxAllowedKm = 0.0;
        foreach ($rates as $tier) {
            if ($tier['max_km'] > $maxAllowedKm) $maxAllowedKm = $tier['max_km'];
            if ($matched === null && $distanceKm <= $tier['max_km']) {
                $matched = $tier;
            }
        }

        if ($matched === null) {
            $kmTxt  = number_format($distanceKm, 1, ',', '.');
            $maxTxt = number_format($maxAllowedKm, 1, ',', '.');
            return [
                'ok'                => false,
                'out_of_range'      => true,
                'distance_km'       => $distanceKm,
                'max_km'            => $maxAllowedKm,
                'formatted_address' => $formattedAddr,
                'error'             => "Esa dirección está a {$kmTxt} km y supera nuestro radio máximo de envío ({$maxTxt} km). Podés elegir Retiro en local o consultarnos por WhatsApp.",
            ];
        }

        return [
            'ok'                => true,
            'mode'              => 'distance',
            'cost'              => round((float)$matched['price'], 2),
            'distance_km'       => $distanceKm,
            'distance_meters'   => $distanceMeters,
            'duration_min'      => $durationMin,
            'formatted_address' => $formattedAddr,
            'tier_max_km'       => (float)$matched['max_km'],
            'tier_label'        => (string)$matched['label'],
            'cached'            => $cached,
        ];
    }
}
