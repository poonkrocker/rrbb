<?php
/**
 * _archivo_votes_helpers.php — Sistema de puntuación 1–5 estrellas para /archivo.
 *
 * Regla principal: nadie puede ver el promedio ni la cantidad de votos de una pizza
 * hasta que haya emitido su propio voto para esa pizza.
 *
 * Seguridad y privacidad:
 *   - Identidad de votante mediante HMAC-SHA256 con clave secreta del servidor
 *     ($config['votes_secret'] / $config['track_salt'] / RRBB_VOTES_SECRET).
 *   - Sin clave secreta válida, el sistema falla cerrado (impide emitir votos).
 *   - Nunca almacena direcciones IP en texto plano.
 *   - Retención de hashes anti-abuso: ip_hash e ip_ua_hash se conservan como máximo
 *     90 días para control de ráfagas y luego pueden anonimizarse con
 *     rrbbPurgeExpiredVoteIpHashes() preservando los votos y promedios históricos.
 */

declare(strict_types=1);

if (!function_exists('rrbbVotesRetentionPolicy')) {
    function rrbbVotesRetentionPolicy(): array {
        return [
            'raw_ip_stored'    => false,
            'ip_hash_days'     => 90,
            'ip_ua_hash_days'  => 90,
            'voter_hash_keeps' => 'indefinite_pseudonymous',
            'algorithm'        => 'HMAC-SHA256',
        ];
    }
}

if (!function_exists('rrbbVotesSecretKey')) {
    function rrbbVotesSecretKey(?array $config = null): ?string {
        $candidates = [
            $config['votes_secret'] ?? null,
            $config['votes']['secret'] ?? null,
            $config['track_salt'] ?? null,
        ];
        $envSecret = getenv('RRBB_VOTES_SECRET');
        if (is_string($envSecret) && $envSecret !== '') {
            $candidates[] = $envSecret;
        }

        $disallowedHashes = [
            '41382352e8e157c26b70103722973736ec4791928e98a818473bef2f3cf94a33',
            '53383621236e91de0538fa03ac25ff9840b1794d05704e7579df7b3bf6ca30b8',
            'c368e4169e30ef8707db860cc224dec58d3df7ac77ff4de2cb83da5407bed252',
            '057ba03d6c44104863dc7361fe4578965d1887360f90a0895882e58a6248fc86',
            '2bb80d537b1da3e38bd30361aa855686bde0eacd7162fef6a25fe97bf527a25b',
            '37a8eec1ce19687d132fe29051dca629d164e2c4958ba141d5f4133a33f0688f',
        ];

        foreach ($candidates as $c) {
            if (!is_string($c)) continue;
            $val = trim($c);
            if (strlen($val) < 16) continue;
            if (in_array(hash('sha256', strtolower($val)), $disallowedHashes, true)) continue;
            return $val;
        }
        return null;
    }
}

if (!function_exists('rrbbVotesIsConfigured')) {
    function rrbbVotesIsConfigured(?array $config = null): bool {
        return rrbbVotesSecretKey($config) !== null;
    }
}

if (!function_exists('rrbbCloudflareCidrs')) {
    function rrbbCloudflareCidrs(): array {
        return [
            // IPv4 oficiales de Cloudflare (https://www.cloudflare.com/ips-v4)
            '173.245.48.0/20',
            '103.21.244.0/22',
            '103.22.200.0/22',
            '103.31.4.0/22',
            '141.101.64.0/18',
            '108.162.192.0/18',
            '190.93.240.0/20',
            '188.114.96.0/20',
            '197.234.240.0/22',
            '198.41.128.0/17',
            '162.158.0.0/15',
            '104.16.0.0/13',
            '104.24.0.0/14',
            '172.64.0.0/13',
            '131.0.72.0/22',
            // IPv6 oficiales de Cloudflare (https://www.cloudflare.com/ips-v6)
            '2400:cb00::/32',
            '2606:4700::/32',
            '2803:f800::/32',
            '2405:b500::/32',
            '2405:8100::/32',
            '2a06:98c0::/29',
            '2c0f:f248::/32',
        ];
    }
}

if (!function_exists('rrbbIpInCidrs')) {
    function rrbbIpInCidrs(string $ip, array $cidrs): bool {
        $ipBin = @inet_pton(trim($ip));
        if ($ipBin === false) {
            return false;
        }
        foreach ($cidrs as $cidr) {
            if (!is_string($cidr) || $cidr === '') continue;
            if (strpos($cidr, '/') === false) {
                $netBin = @inet_pton(trim($cidr));
                if ($netBin !== false && $netBin === $ipBin) {
                    return true;
                }
                continue;
            }
            [$net, $maskStr] = explode('/', $cidr, 2);
            $netBin = @inet_pton(trim($net));
            if ($netBin === false || strlen($netBin) !== strlen($ipBin)) {
                continue;
            }
            $maxBits = strlen($ipBin) * 8;
            $mask    = (int)$maskStr;
            if ($mask < 0 || $mask > $maxBits) {
                continue;
            }
            $fullBytes = intdiv($mask, 8);
            $remBits   = $mask % 8;
            if ($fullBytes > 0 && substr($ipBin, 0, $fullBytes) !== substr($netBin, 0, $fullBytes)) {
                continue;
            }
            if ($remBits > 0) {
                $byteMask = (0xFF << (8 - $remBits)) & 0xFF;
                if ((ord($ipBin[$fullBytes]) & $byteMask) !== (ord($netBin[$fullBytes]) & $byteMask)) {
                    continue;
                }
            }
            return true;
        }
        return false;
    }
}

if (!function_exists('rrbbIsTrustedProxyIp')) {
    function rrbbIsTrustedProxyIp(string $remoteIp, ?array $config = null): bool {
        if (filter_var($remoteIp, FILTER_VALIDATE_IP) === false) {
            return false;
        }
        $trusted = rrbbCloudflareCidrs();
        $extra   = $config['trusted_proxies'] ?? [];
        if (is_array($extra)) {
            foreach ($extra as $item) {
                if (is_string($item) && trim($item) !== '') {
                    $trusted[] = trim($item);
                }
            }
        }
        return rrbbIpInCidrs($remoteIp, $trusted);
    }
}

if (!function_exists('rrbbResolveClientIp')) {
    /**
     * Resuelve la IP real del cliente sin confiar en X-Forwarded-For ni en
     * HTTP_CF_CONNECTING_IP salvo cuando REMOTE_ADDR pertenece a un proxy Cloudflare
     * o proxy de confianza configurado explícitamente.
     */
    function rrbbResolveClientIp(?array $config = null, ?array $server = null): string {
        $srv      = $server ?? $_SERVER;
        $remoteIp = trim((string)($srv['REMOTE_ADDR'] ?? ''));
        if (filter_var($remoteIp, FILTER_VALIDATE_IP) === false) {
            $remoteIp = '';
        }

        if ($remoteIp !== '' && rrbbIsTrustedProxyIp($remoteIp, $config)) {
            $cfIp = trim((string)($srv['HTTP_CF_CONNECTING_IP'] ?? ''));
            if ($cfIp !== '' && strpos($cfIp, ',') === false && filter_var($cfIp, FILTER_VALIDATE_IP) !== false) {
                return $cfIp;
            }
        }

        return $remoteIp !== '' ? $remoteIp : '0.0.0.0';
    }
}

if (!function_exists('rrbbEnsureVotesSchema')) {
    function rrbbEnsureVotesSchema(PDO $pdo, bool $force = false): void {
        $driver = strtolower((string)$pdo->getAttribute(PDO::ATTR_DRIVER_NAME));
        if ($driver === 'sqlite') {
            $pdo->exec("
                CREATE TABLE IF NOT EXISTS weekly_pizza_votes (
                    id INTEGER PRIMARY KEY AUTOINCREMENT,
                    pizza_key VARCHAR(96) NOT NULL,
                    db_item_id INTEGER NULL,
                    voter_hash CHAR(64) NOT NULL,
                    ip_ua_hash CHAR(64) NOT NULL,
                    ip_hash CHAR(64) NOT NULL,
                    rating INTEGER NOT NULL,
                    created_at DATETIME NOT NULL,
                    UNIQUE (pizza_key, voter_hash),
                    UNIQUE (pizza_key, ip_ua_hash)
                )
            ");
            $pdo->exec("CREATE INDEX IF NOT EXISTS idx_wpv_pizza ON weekly_pizza_votes (pizza_key)");
            $pdo->exec("CREATE INDEX IF NOT EXISTS idx_wpv_pizza_ip ON weekly_pizza_votes (pizza_key, ip_hash)");
            $pdo->exec("CREATE INDEX IF NOT EXISTS idx_wpv_ip_created ON weekly_pizza_votes (ip_hash, created_at)");
            $pdo->exec("CREATE INDEX IF NOT EXISTS idx_wpv_voter_created ON weekly_pizza_votes (voter_hash, created_at)");
            return;
        }

        $flagFile = rtrim(sys_get_temp_dir(), '/\\') . '/rrbb_weekly_votes_schema_v1.ok';
        if (!$force && @is_file($flagFile) && (time() - (int)@filemtime($flagFile) < 86400)) {
            return;
        }

        $pdo->exec("
            CREATE TABLE IF NOT EXISTS weekly_pizza_votes (
                id BIGINT AUTO_INCREMENT PRIMARY KEY,
                pizza_key VARCHAR(96) NOT NULL,
                db_item_id INT NULL,
                voter_hash CHAR(64) NOT NULL,
                ip_ua_hash CHAR(64) NOT NULL,
                ip_hash CHAR(64) NOT NULL,
                rating TINYINT UNSIGNED NOT NULL,
                created_at DATETIME NOT NULL,
                UNIQUE KEY uq_pizza_voter (pizza_key, voter_hash),
                UNIQUE KEY uq_pizza_ipua (pizza_key, ip_ua_hash),
                INDEX idx_pizza_key (pizza_key),
                INDEX idx_pizza_ip (pizza_key, ip_hash),
                INDEX idx_ip_created (ip_hash, created_at),
                INDEX idx_voter_created (voter_hash, created_at)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
        ");

        @file_put_contents($flagFile, (string)time());
    }
}

if (!function_exists('rrbbGetVoterContext')) {
    function rrbbGetVoterContext(?array $config = null, bool $allowCreateCookie = true, ?array $server = null, ?array $cookies = null): array {
        $secret = rrbbVotesSecretKey($config);
        if ($secret === null) {
            return [
                'configured' => false,
                'has_cookie' => false,
                'token'      => '',
                'voter_hash' => null,
                'ip_ua_hash' => null,
                'ip_hash'    => null,
            ];
        }

        $srv        = $server ?? $_SERVER;
        $cookieJar  = $cookies ?? $_COOKIE;
        $remoteIp   = trim((string)($srv['REMOTE_ADDR'] ?? ''));
        $isTrusted  = ($remoteIp !== '' && rrbbIsTrustedProxyIp($remoteIp, $config));
        $ip         = rrbbResolveClientIp($config, $srv);
        $ua         = substr((string)($srv['HTTP_USER_AGENT'] ?? ''), 0, 512);

        $rawToken   = (string)($cookieJar['rrbb_voter'] ?? '');
        $hasCookie  = (bool)preg_match('/^[a-f0-9]{32,64}$/', $rawToken);
        $token      = $hasCookie ? $rawToken : '';

        if (!$hasCookie && $allowCreateCookie) {
            $token     = bin2hex(random_bytes(32));
            $hasCookie = true;
            if ($cookies === null) {
                $_COOKIE['rrbb_voter'] = $token;
            }
        }

        if ($hasCookie && $allowCreateCookie && $cookies === null && !headers_sent()) {
            $isHttps = (!empty($srv['HTTPS']) && $srv['HTTPS'] !== 'off')
                || ((string)($srv['SERVER_PORT'] ?? '') === '443')
                || ($isTrusted && strtolower((string)($srv['HTTP_X_FORWARDED_PROTO'] ?? '')) === 'https');
            setcookie('rrbb_voter', $token, [
                'expires'  => time() + 31536000, // 1 año
                'path'     => '/',
                'secure'   => $isHttps,
                'httponly' => true,
                'samesite' => 'Lax',
            ]);
        }

        return [
            'configured' => true,
            'has_cookie' => $hasCookie,
            'token'      => $token,
            'voter_hash' => $hasCookie ? hash_hmac('sha256', 'voter|' . $token, $secret) : null,
            'ip_ua_hash' => hash_hmac('sha256', 'ipua|' . $ip . '|' . $ua, $secret),
            'ip_hash'    => hash_hmac('sha256', 'ip|' . $ip, $secret),
        ];
    }
}

if (!function_exists('rrbbGetRevealedRatingsForVoter')) {
    /**
     * Devuelve únicamente las puntuaciones (mi voto + promedio + total de votos)
     * de aquellas pizzas que ESTE usuario ya votó.
     * Nunca expone promedios ni conteos de pizzas no votadas.
     */
    function rrbbGetRevealedRatingsForVoter(PDO $pdo, array $voterCtx, array $allowedKeys = []): array {
        if (empty($voterCtx['configured']) || empty($voterCtx['ip_ua_hash'])) {
            return [];
        }
        $allowedMap = !empty($allowedKeys) ? array_flip($allowedKeys) : null;

        try {
            if (!empty($voterCtx['voter_hash'])) {
                $st = $pdo->prepare("
                    SELECT pizza_key, rating
                    FROM weekly_pizza_votes
                    WHERE voter_hash = ? OR ip_ua_hash = ?
                ");
                $st->execute([$voterCtx['voter_hash'], $voterCtx['ip_ua_hash']]);
            } else {
                $st = $pdo->prepare("
                    SELECT pizza_key, rating
                    FROM weekly_pizza_votes
                    WHERE ip_ua_hash = ?
                ");
                $st->execute([$voterCtx['ip_ua_hash']]);
            }
            $rows = $st ? $st->fetchAll(PDO::FETCH_ASSOC) : [];
        } catch (PDOException $e) {
            error_log('rrbbGetRevealedRatingsForVoter error: ' . $e->getMessage());
            return [];
        }

        $myVotes = [];
        foreach ($rows as $row) {
            $pk = (string)($row['pizza_key'] ?? '');
            if ($pk === '') continue;
            if ($allowedMap !== null && !isset($allowedMap[$pk])) continue;
            $myVotes[$pk] = (int)$row['rating'];
        }

        if (empty($myVotes)) {
            return [];
        }

        $revealed = [];
        $keys     = array_keys($myVotes);
        foreach (array_chunk($keys, 200) as $chunk) {
            $placeholders = implode(',', array_fill(0, count($chunk), '?'));
            $stAgg = $pdo->prepare("
                SELECT pizza_key, COUNT(*) AS cnt, AVG(rating) AS avg_rating
                FROM weekly_pizza_votes
                WHERE pizza_key IN ($placeholders)
                GROUP BY pizza_key
            ");
            $stAgg->execute($chunk);
            foreach ($stAgg->fetchAll(PDO::FETCH_ASSOC) as $agg) {
                $pk = (string)$agg['pizza_key'];
                $revealed[$pk] = [
                    'my_vote' => $myVotes[$pk],
                    'avg'     => round((float)$agg['avg_rating'], 1),
                    'votes'   => (int)$agg['cnt'],
                ];
            }
        }

        return $revealed;
    }
}

if (!function_exists('rrbbCastPizzaVote')) {
    function rrbbCastPizzaVote(PDO $pdo, string $pizzaKey, ?int $dbItemId, int $rating, array $voterCtx): array {
        if (empty($voterCtx['configured']) || empty($voterCtx['voter_hash']) || empty($voterCtx['ip_ua_hash']) || empty($voterCtx['ip_hash'])) {
            return [
                'ok'    => false,
                'code'  => 503,
                'error' => 'El sistema de votaciones no está disponible en este momento.',
            ];
        }

        $pizzaKey = trim($pizzaKey);
        if ($pizzaKey === '' || strlen($pizzaKey) > 96) {
            return ['ok' => false, 'code' => 400, 'error' => 'Pizza inválida.'];
        }
        if ($rating < 1 || $rating > 5) {
            return ['ok' => false, 'code' => 400, 'error' => 'La puntuación debe estar entre 1 y 5 estrellas.'];
        }

        $readExistingAndStats = static function () use ($pdo, $pizzaKey, $voterCtx): array {
            $stMine = $pdo->prepare("
                SELECT rating
                FROM weekly_pizza_votes
                WHERE pizza_key = ? AND (voter_hash = ? OR ip_ua_hash = ?)
                LIMIT 1
            ");
            $stMine->execute([$pizzaKey, $voterCtx['voter_hash'], $voterCtx['ip_ua_hash']]);
            $myVote = $stMine->fetchColumn();

            $stAgg = $pdo->prepare("
                SELECT COUNT(*) AS cnt, AVG(rating) AS avg_rating
                FROM weekly_pizza_votes
                WHERE pizza_key = ?
            ");
            $stAgg->execute([$pizzaKey]);
            $agg = $stAgg->fetch(PDO::FETCH_ASSOC) ?: ['cnt' => 0, 'avg_rating' => 0];

            return [
                'my_vote' => $myVote !== false ? (int)$myVote : null,
                'cnt'     => (int)$agg['cnt'],
                'avg'     => round((float)($agg['avg_rating'] ?? 0), 1),
            ];
        };

        $cur = $readExistingAndStats();
        if ($cur['my_vote'] !== null) {
            return [
                'ok'            => true,
                'already_voted' => true,
                'pizza_key'     => $pizzaKey,
                'my_vote'       => $cur['my_vote'],
                'avg'           => $cur['avg'],
                'votes'         => $cur['cnt'],
            ];
        }

        // Anti-abuso por IP y por identidad de votante
        $stPizzaIp = $pdo->prepare("SELECT COUNT(*) FROM weekly_pizza_votes WHERE pizza_key = ? AND ip_hash = ?");
        $stPizzaIp->execute([$pizzaKey, $voterCtx['ip_hash']]);
        if ((int)$stPizzaIp->fetchColumn() >= 5) {
            return [
                'ok'    => false,
                'code'  => 429,
                'error' => 'Se alcanzó el límite de votos desde esta conexión para esta pizza.',
            ];
        }

        $tz        = new DateTimeZone('America/Argentina/Cordoba');
        $nowStr    = (new DateTimeImmutable('now', $tz))->format('Y-m-d H:i:s');
        $sinceHour = (new DateTimeImmutable('-60 minutes', $tz))->format('Y-m-d H:i:s');

        $stIpHour = $pdo->prepare("SELECT COUNT(*) FROM weekly_pizza_votes WHERE ip_hash = ? AND created_at >= ?");
        $stIpHour->execute([$voterCtx['ip_hash'], $sinceHour]);
        if ((int)$stIpHour->fetchColumn() >= 60) {
            return [
                'ok'    => false,
                'code'  => 429,
                'error' => 'Demasiados votos seguidos desde esta conexión. Intentá más tarde.',
            ];
        }

        $stVoterHour = $pdo->prepare("SELECT COUNT(*) FROM weekly_pizza_votes WHERE voter_hash = ? AND created_at >= ?");
        $stVoterHour->execute([$voterCtx['voter_hash'], $sinceHour]);
        if ((int)$stVoterHour->fetchColumn() >= 30) {
            return [
                'ok'    => false,
                'code'  => 429,
                'error' => 'Alcanzaste el límite temporal de votos por hora. Intentá más tarde.',
            ];
        }

        try {
            $stIns = $pdo->prepare("
                INSERT INTO weekly_pizza_votes (pizza_key, db_item_id, voter_hash, ip_ua_hash, ip_hash, rating, created_at)
                VALUES (?, ?, ?, ?, ?, ?, ?)
            ");
            $stIns->execute([
                $pizzaKey,
                ($dbItemId !== null && $dbItemId > 0) ? $dbItemId : null,
                $voterCtx['voter_hash'],
                $voterCtx['ip_ua_hash'],
                $voterCtx['ip_hash'],
                $rating,
                $nowStr,
            ]);
        } catch (PDOException $e) {
            $sqlState = (string)$e->getCode();
            $msg      = $e->getMessage();
            if ($sqlState === '23000' || stripos($msg, 'UNIQUE') !== false || stripos($msg, 'Duplicate') !== false) {
                $after = $readExistingAndStats();
                if ($after['my_vote'] !== null) {
                    return [
                        'ok'            => true,
                        'already_voted' => true,
                        'pizza_key'     => $pizzaKey,
                        'my_vote'       => $after['my_vote'],
                        'avg'           => $after['avg'],
                        'votes'         => $after['cnt'],
                    ];
                }
            }
            throw $e;
        }

        $after = $readExistingAndStats();
        return [
            'ok'            => true,
            'already_voted' => false,
            'pizza_key'     => $pizzaKey,
            'my_vote'       => $rating,
            'avg'           => $after['avg'],
            'votes'         => $after['cnt'],
        ];
    }
}

if (!function_exists('rrbbPurgeExpiredVoteIpHashes')) {
    /**
     * Anonimiza hashes derivados de IP pasados N días (default 90),
     * manteniendo intactos los votos, promedios y unicidad por voter_hash.
     */
    function rrbbPurgeExpiredVoteIpHashes(PDO $pdo, int $retentionDays = 90): int {
        $days   = max(1, $retentionDays);
        $tz     = new DateTimeZone('America/Argentina/Cordoba');
        $cutoff = (new DateTimeImmutable("-{$days} days", $tz))->format('Y-m-d H:i:s');
        $driver = strtolower((string)$pdo->getAttribute(PDO::ATTR_DRIVER_NAME));
        $concatExpr = ($driver === 'sqlite') ? "('purged:' || id)" : "CONCAT('purged:', id)";
        $st = $pdo->prepare("
            UPDATE weekly_pizza_votes
            SET ip_hash = '', ip_ua_hash = {$concatExpr}
            WHERE created_at < ? AND ip_hash <> ''
        ");
        $st->execute([$cutoff]);
        return $st->rowCount();
    }
}
