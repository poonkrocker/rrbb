<?php
/**
 * _archivo_votes_helpers.php — Sistema de puntuación 1–5 estrellas para /archivo.
 *
 * Regla principal: nadie puede ver el promedio ni la cantidad de votos de una pizza
 * hasta que haya emitido su propio voto para esa pizza.
 * Identidad de votante: cookie persistente (voter_hash) + huella IP+UA (ip_ua_hash)
 * + límites por IP (ip_hash) para evitar votos múltiples del mismo dispositivo.
 */

declare(strict_types=1);

if (!function_exists('rrbbVotesSecretKey')) {
    function rrbbVotesSecretKey(?array $config = null): string {
        $candidates = [
            $config['track_salt'] ?? null,
            $config['db']['password'] ?? null,
        ];
        foreach ($candidates as $c) {
            if (is_string($c) && trim($c) !== '') {
                return trim($c);
            }
        }
        return 'rrbb-votes-2026';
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
                INDEX idx_ip_created (ip_hash, created_at)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
        ");

        @file_put_contents($flagFile, (string)time());
    }
}

if (!function_exists('rrbbGetVoterContext')) {
    function rrbbGetVoterContext(?array $config = null, bool $allowCreateCookie = true): array {
        $ip = (string)($_SERVER['HTTP_CF_CONNECTING_IP'] ?? $_SERVER['REMOTE_ADDR'] ?? '');
        if (strpos($ip, ',') !== false) {
            $ip = trim(explode(',', $ip)[0]);
        }
        $ua = (string)($_SERVER['HTTP_USER_AGENT'] ?? '');

        $token = (string)($_COOKIE['rrbb_voter'] ?? '');
        if (!preg_match('/^[a-f0-9]{32,64}$/', $token)) {
            if ($allowCreateCookie) {
                $token = bin2hex(random_bytes(16));
                $_COOKIE['rrbb_voter'] = $token;
                if (!headers_sent()) {
                    $isHttps = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
                        || (strtolower((string)($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '')) === 'https')
                        || ((string)($_SERVER['SERVER_PORT'] ?? '') === '443');
                    setcookie('rrbb_voter', $token, [
                        'expires'  => time() + 63072000,
                        'path'     => '/',
                        'secure'   => $isHttps,
                        'httponly' => true,
                        'samesite' => 'Lax',
                    ]);
                }
            } else {
                $token = 'nocookie:' . $ip . '|' . $ua;
            }
        }

        $secret = rrbbVotesSecretKey($config);

        return [
            'token'      => $token,
            'voter_hash' => hash('sha256', $secret . '|voter|' . $token),
            'ip_ua_hash' => hash('sha256', $secret . '|ipua|' . $ip . '|' . $ua),
            'ip_hash'    => hash('sha256', $secret . '|ip|' . $ip),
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
        $allowedMap = !empty($allowedKeys) ? array_flip($allowedKeys) : null;

        $fetchMine = static function () use ($pdo, $voterCtx): array {
            $st = $pdo->prepare("
                SELECT pizza_key, rating
                FROM weekly_pizza_votes
                WHERE voter_hash = ? OR ip_ua_hash = ?
            ");
            $st->execute([$voterCtx['voter_hash'], $voterCtx['ip_ua_hash']]);
            return $st ? $st->fetchAll(PDO::FETCH_ASSOC) : [];
        };

        try {
            $rows = $fetchMine();
        } catch (PDOException $e) {
            rrbbEnsureVotesSchema($pdo, true);
            $rows = $fetchMine();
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

        // Anti-abuso por IP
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
