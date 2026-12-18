<?php
declare(strict_types=1);

/*
 * Notifications: in-app list, Web Push (VAPID + aes128gcm payload encryption,
 * no external library) and Brevo email for budget alerts and monthly summaries.
 *
 * Server env (never committed):
 *   VAPID_PUBLIC_KEY   base64url, 65-byte uncompressed P-256 point
 *   VAPID_PRIVATE_KEY  base64url, 32-byte P-256 private scalar
 *   VAPID_SUBJECT      mailto: or https: contact (optional)
 */

function ensureNotificationTables(): void
{
    static $done = false;

    if ($done) {
        return;
    }

    if (schemaChecked('notifications')) {
        $done = true;
        return;
    }

    $done = true;

    try {
        db()->exec(
            "CREATE TABLE IF NOT EXISTS push_subscriptions (
                id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
                user_id INT UNSIGNED NOT NULL,
                endpoint TEXT NOT NULL,
                endpoint_hash CHAR(64) NOT NULL,
                p256dh VARCHAR(200) NOT NULL,
                auth_secret VARCHAR(100) NOT NULL,
                user_agent VARCHAR(255) NULL,
                created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
                last_used_at DATETIME NULL,
                CONSTRAINT fk_push_subscriptions_user
                    FOREIGN KEY (user_id) REFERENCES users(id)
                    ON DELETE CASCADE,
                UNIQUE KEY unique_push_endpoint (endpoint_hash),
                KEY idx_push_user (user_id)
            ) ENGINE=InnoDB"
        );
        db()->exec(
            "CREATE TABLE IF NOT EXISTS notifications (
                id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
                user_id INT UNSIGNED NOT NULL,
                title VARCHAR(150) NOT NULL,
                body VARCHAR(500) NOT NULL,
                link VARCHAR(255) NULL,
                read_at DATETIME NULL,
                created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
                CONSTRAINT fk_notifications_user
                    FOREIGN KEY (user_id) REFERENCES users(id)
                    ON DELETE CASCADE,
                KEY idx_notifications_user (user_id, created_at)
            ) ENGINE=InnoDB"
        );
        db()->exec(
            "CREATE TABLE IF NOT EXISTS notification_events (
                id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
                user_id INT UNSIGNED NOT NULL,
                event_key VARCHAR(64) NOT NULL,
                created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
                CONSTRAINT fk_notification_events_user
                    FOREIGN KEY (user_id) REFERENCES users(id)
                    ON DELETE CASCADE,
                UNIQUE KEY unique_notification_event (user_id, event_key)
            ) ENGINE=InnoDB"
        );
        db()->exec(
            "CREATE TABLE IF NOT EXISTS app_state (
                state_key VARCHAR(64) PRIMARY KEY,
                state_value VARCHAR(255) NOT NULL,
                updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
            ) ENGINE=InnoDB"
        );
        markSchemaChecked('notifications');
    } catch (PDOException $exception) {
        error_log('Notification tables check failed: ' . $exception->getMessage());
    }
}

/* ---------- base64url ---------- */

function b64urlEncode(string $data): string
{
    return rtrim(strtr(base64_encode($data), '+/', '-_'), '=');
}

function b64urlDecode(string $data): string
{
    $data = strtr(trim($data), '-_', '+/');
    $padding = strlen($data) % 4;

    if ($padding > 0) {
        $data .= str_repeat('=', 4 - $padding);
    }

    $decoded = base64_decode($data, true);

    return $decoded === false ? '' : $decoded;
}

/* ---------- VAPID / keys ---------- */

/**
 * VAPID keys: taken from VAPID_PUBLIC_KEY / VAPID_PRIVATE_KEY when set in the server env.
 * Otherwise the server makes a key pair once and keeps it in its own database (app_state),
 * so the private key never appears in code, the repository or logs.
 */
function vapidKeyPair(): array
{
    static $pair = null;

    if ($pair !== null) {
        return $pair;
    }

    $envPublic = trim((string) (getenv('VAPID_PUBLIC_KEY') ?: ''));
    $envPrivate = trim((string) (getenv('VAPID_PRIVATE_KEY') ?: ''));

    if ($envPublic !== '' && $envPrivate !== '') {
        return $pair = ['public' => $envPublic, 'private' => $envPrivate];
    }

    try {
        ensureNotificationTables();
        $read = static function (): array {
            $statement = db()->query('SELECT state_key, state_value FROM app_state WHERE state_key IN ("vapid_public", "vapid_private")');
            $rows = [];
            foreach ($statement->fetchAll() as $row) {
                $rows[$row['state_key']] = (string) $row['state_value'];
            }

            return $rows;
        };
        $stored = $read();

        if (empty($stored['vapid_public']) || empty($stored['vapid_private'])) {
            $key = openssl_pkey_new(['curve_name' => 'prime256v1', 'private_key_type' => OPENSSL_KEYTYPE_EC]);
            $details = $key !== false ? openssl_pkey_get_details($key) : false;

            if (!is_array($details) || empty($details['ec']['d'])) {
                return $pair = ['public' => '', 'private' => ''];
            }

            $d = str_pad($details['ec']['d'], 32, "\0", STR_PAD_LEFT);
            $public = "\x04" . str_pad($details['ec']['x'], 32, "\0", STR_PAD_LEFT) . str_pad($details['ec']['y'], 32, "\0", STR_PAD_LEFT);
            // INSERT IGNORE: if two requests race, the first pair wins and both read it back.
            $insert = db()->prepare('INSERT IGNORE INTO app_state (state_key, state_value) VALUES (:k, :v)');
            $insert->execute(['k' => 'vapid_private', 'v' => b64urlEncode($d)]);
            $insert->execute(['k' => 'vapid_public', 'v' => b64urlEncode($public)]);
            $stored = $read();
        }

        return $pair = ['public' => (string) ($stored['vapid_public'] ?? ''), 'private' => (string) ($stored['vapid_private'] ?? '')];
    } catch (Throwable $exception) {
        error_log('VAPID key setup failed: ' . $exception->getMessage());

        return $pair = ['public' => '', 'private' => ''];
    }
}

function vapidPublicKey(): string
{
    return vapidKeyPair()['public'];
}

function vapidPrivateKey(): string
{
    return vapidKeyPair()['private'];
}

function vapidSubject(): string
{
    $subject = trim((string) (getenv('VAPID_SUBJECT') ?: ''));

    return $subject !== '' ? $subject : 'https://expenses.ayhamdev.com';
}

function pushIsConfigured(): bool
{
    return strlen(b64urlDecode(vapidPublicKey())) === 65
        && strlen(b64urlDecode(vapidPrivateKey())) === 32
        && function_exists('openssl_pkey_derive')
        && function_exists('curl_init');
}

/** DER length prefix */
function derLength(int $length): string
{
    if ($length < 0x80) {
        return chr($length);
    }

    $bytes = ltrim(pack('N', $length), "\0");

    return chr(0x80 | strlen($bytes)) . $bytes;
}

/** PEM for a P-256 public key from its 65-byte uncompressed point. */
function p256PublicPem(string $point): string
{
    $der = hex2bin('3059301306072a8648ce3d020106082a8648ce3d030107034200') . $point;

    return "-----BEGIN PUBLIC KEY-----\n" . chunk_split(base64_encode($der), 64, "\n") . "-----END PUBLIC KEY-----\n";
}

/** PEM (SEC1) for a P-256 private key from its 32-byte scalar and 65-byte public point. */
function p256PrivatePem(string $scalar, string $point): string
{
    $inner = "\x02\x01\x01"
        . "\x04\x20" . $scalar
        . "\xa0\x0a\x06\x08" . hex2bin('2a8648ce3d030107')
        . "\xa1\x44\x03\x42\x00" . $point;
    $der = "\x30" . derLength(strlen($inner)) . $inner;

    return "-----BEGIN EC PRIVATE KEY-----\n" . chunk_split(base64_encode($der), 64, "\n") . "-----END EC PRIVATE KEY-----\n";
}

/** Convert an OpenSSL DER ECDSA signature to the raw 64-byte r||s form JWT needs. */
function ecdsaDerToRaw(string $der): string
{
    $offset = 2;

    if ((ord($der[1]) & 0x80) !== 0) {
        $offset += ord($der[1]) & 0x7f;
    }

    $parts = [];

    for ($i = 0; $i < 2; $i++) {
        $offset++; // 0x02 INTEGER tag
        $length = ord($der[$offset]);
        $offset++;
        $value = substr($der, $offset, $length);
        $offset += $length;
        $value = ltrim($value, "\0");
        $parts[] = str_pad($value, 32, "\0", STR_PAD_LEFT);
    }

    return $parts[0] . $parts[1];
}

function vapidAuthorizationHeader(string $endpoint): ?string
{
    $parts = parse_url($endpoint);

    if (!is_array($parts) || empty($parts['scheme']) || empty($parts['host'])) {
        return null;
    }

    $audience = $parts['scheme'] . '://' . $parts['host'] . (isset($parts['port']) ? ':' . $parts['port'] : '');
    $header = b64urlEncode(json_encode(['typ' => 'JWT', 'alg' => 'ES256'], JSON_THROW_ON_ERROR));
    $claims = b64urlEncode(json_encode([
        'aud' => $audience,
        'exp' => time() + 12 * 3600,
        'sub' => vapidSubject(),
    ], JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES));
    $signingInput = $header . '.' . $claims;

    $publicPoint = b64urlDecode(vapidPublicKey());
    $privateKey = openssl_pkey_get_private(p256PrivatePem(b64urlDecode(vapidPrivateKey()), $publicPoint));

    if ($privateKey === false) {
        error_log('Web push: VAPID private key could not be loaded.');
        return null;
    }

    $signature = '';

    if (!openssl_sign($signingInput, $signature, $privateKey, OPENSSL_ALGO_SHA256)) {
        return null;
    }

    $jwt = $signingInput . '.' . b64urlEncode(ecdsaDerToRaw($signature));

    return 'vapid t=' . $jwt . ', k=' . b64urlEncode($publicPoint);
}

/** RFC 8291 aes128gcm encryption of one push message. Returns the request body or null. */
function encryptPushPayload(string $payload, string $userPublicB64, string $authSecretB64): ?string
{
    $userPublic = b64urlDecode($userPublicB64);
    $authSecret = b64urlDecode($authSecretB64);

    if (strlen($userPublic) !== 65 || strlen($authSecret) < 16) {
        return null;
    }

    $local = openssl_pkey_new(['curve_name' => 'prime256v1', 'private_key_type' => OPENSSL_KEYTYPE_EC]);

    if ($local === false) {
        return null;
    }

    $details = openssl_pkey_get_details($local);

    if (!is_array($details) || !isset($details['ec']['x'], $details['ec']['y'])) {
        return null;
    }

    $localPublic = "\x04"
        . str_pad($details['ec']['x'], 32, "\0", STR_PAD_LEFT)
        . str_pad($details['ec']['y'], 32, "\0", STR_PAD_LEFT);

    $peer = openssl_pkey_get_public(p256PublicPem($userPublic));

    if ($peer === false) {
        return null;
    }

    $sharedSecret = openssl_pkey_derive($peer, $local, 32);

    if ($sharedSecret === false || $sharedSecret === '') {
        return null;
    }

    $sharedSecret = str_pad($sharedSecret, 32, "\0", STR_PAD_LEFT);

    $prkKey = hash_hmac('sha256', $sharedSecret, $authSecret, true);
    $keyInfo = "WebPush: info\0" . $userPublic . $localPublic;
    $ikm = hash_hmac('sha256', $keyInfo . "\x01", $prkKey, true);

    $salt = random_bytes(16);
    $prk = hash_hmac('sha256', $ikm, $salt, true);
    $contentKey = substr(hash_hmac('sha256', "Content-Encoding: aes128gcm\0\x01", $prk, true), 0, 16);
    $nonce = substr(hash_hmac('sha256', "Content-Encoding: nonce\0\x01", $prk, true), 0, 12);

    $tag = '';
    $cipherText = openssl_encrypt($payload . "\x02", 'aes-128-gcm', $contentKey, OPENSSL_RAW_DATA, $nonce, $tag, '', 16);

    if ($cipherText === false) {
        return null;
    }

    return $salt . pack('N', 4096) . chr(65) . $localPublic . $cipherText . $tag;
}

/**
 * Send one push message. Returns the HTTP status (0 when it could not be sent).
 */
function sendWebPush(array $subscription, array $message): int
{
    if (!pushIsConfigured()) {
        return 0;
    }

    $endpoint = (string) ($subscription['endpoint'] ?? '');

    if (!str_starts_with($endpoint, 'https://')) {
        return 0;
    }

    $authorization = vapidAuthorizationHeader($endpoint);
    $body = encryptPushPayload(
        json_encode($message, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE),
        (string) ($subscription['p256dh'] ?? ''),
        (string) ($subscription['auth_secret'] ?? '')
    );

    if ($authorization === null || $body === null) {
        return 0;
    }

    $ch = curl_init($endpoint);

    if ($ch === false) {
        return 0;
    }

    curl_setopt_array($ch, [
        CURLOPT_POST => true,
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_TIMEOUT => 10,
        CURLOPT_HTTPHEADER => [
            'Authorization: ' . $authorization,
            'Content-Type: application/octet-stream',
            'Content-Encoding: aes128gcm',
            'TTL: 86400',
            'Urgency: normal',
        ],
        CURLOPT_POSTFIELDS => $body,
    ]);

    curl_exec($ch);
    $status = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);

    return $status;
}

/* ---------- subscriptions ---------- */

function savePushSubscription(int $userId, string $endpoint, string $p256dh, string $authSecret, string $userAgent = ''): array
{
    ensureNotificationTables();

    if (!str_starts_with($endpoint, 'https://') || strlen($endpoint) > 2000
        || strlen(b64urlDecode($p256dh)) !== 65 || strlen(b64urlDecode($authSecret)) < 16) {
        return ['success' => false, 'message' => t('This browser sent a subscription we could not use.')];
    }

    $statement = db()->prepare(
        'INSERT INTO push_subscriptions (user_id, endpoint, endpoint_hash, p256dh, auth_secret, user_agent)
         VALUES (:user_id, :endpoint, :endpoint_hash, :p256dh, :auth_secret, :user_agent)
         ON DUPLICATE KEY UPDATE user_id = VALUES(user_id), p256dh = VALUES(p256dh),
             auth_secret = VALUES(auth_secret), user_agent = VALUES(user_agent)'
    );
    $statement->execute([
        'user_id' => $userId,
        'endpoint' => $endpoint,
        'endpoint_hash' => hash('sha256', $endpoint),
        'p256dh' => $p256dh,
        'auth_secret' => $authSecret,
        'user_agent' => substr($userAgent, 0, 255),
    ]);

    return ['success' => true, 'message' => t('Notifications are on for this device.')];
}

function deletePushSubscription(int $userId, string $endpoint): void
{
    ensureNotificationTables();
    $statement = db()->prepare('DELETE FROM push_subscriptions WHERE user_id = :user_id AND endpoint_hash = :endpoint_hash');
    $statement->execute(['user_id' => $userId, 'endpoint_hash' => hash('sha256', $endpoint)]);
}

function countPushSubscriptions(int $userId): int
{
    ensureNotificationTables();
    $statement = db()->prepare('SELECT COUNT(*) FROM push_subscriptions WHERE user_id = :user_id');
    $statement->execute(['user_id' => $userId]);

    return (int) $statement->fetchColumn();
}

/** Push to every device of a user. Returns how many devices accepted it. */
function pushToUser(int $userId, string $title, string $body, string $link): int
{
    ensureNotificationTables();

    if (!pushIsConfigured()) {
        return 0;
    }

    $statement = db()->prepare('SELECT id, endpoint, p256dh, auth_secret FROM push_subscriptions WHERE user_id = :user_id');
    $statement->execute(['user_id' => $userId]);
    $delivered = 0;

    foreach ($statement->fetchAll() as $subscription) {
        $status = sendWebPush($subscription, [
            'title' => $title,
            'body' => $body,
            'url' => $link,
            'tag' => 'expense-tracker',
        ]);

        if ($status >= 200 && $status < 300) {
            $delivered++;
            db()->prepare('UPDATE push_subscriptions SET last_used_at = NOW() WHERE id = :id')->execute(['id' => $subscription['id']]);
        } elseif ($status === 404 || $status === 410) {
            db()->prepare('DELETE FROM push_subscriptions WHERE id = :id')->execute(['id' => $subscription['id']]);
        } else {
            error_log('Web push: delivery returned HTTP ' . $status . '.');
        }
    }

    return $delivered;
}

/* ---------- in-app notifications ---------- */

function addNotification(int $userId, string $title, string $body, string $link = ''): void
{
    ensureNotificationTables();
    $statement = db()->prepare('INSERT INTO notifications (user_id, title, body, link) VALUES (:user_id, :title, :body, :link)');
    $statement->execute([
        'user_id' => $userId,
        'title' => mb_substr($title, 0, 150),
        'body' => mb_substr($body, 0, 500),
        'link' => $link !== '' ? mb_substr($link, 0, 255) : null,
    ]);
}

function listNotifications(int $userId, int $limit = 15): array
{
    ensureNotificationTables();
    $statement = db()->prepare(
        'SELECT id, title, body, link, read_at, created_at FROM notifications
         WHERE user_id = :user_id ORDER BY created_at DESC, id DESC LIMIT ' . max(1, min(50, $limit))
    );
    $statement->execute(['user_id' => $userId]);

    return $statement->fetchAll();
}

function unreadNotificationCount(int $userId): int
{
    ensureNotificationTables();

    try {
        $statement = db()->prepare('SELECT COUNT(*) FROM notifications WHERE user_id = :user_id AND read_at IS NULL');
        $statement->execute(['user_id' => $userId]);

        return (int) $statement->fetchColumn();
    } catch (PDOException $exception) {
        return 0;
    }
}

function markNotificationsRead(int $userId): void
{
    ensureNotificationTables();
    db()->prepare('UPDATE notifications SET read_at = NOW() WHERE user_id = :user_id AND read_at IS NULL')->execute(['user_id' => $userId]);
}

/** Record a one-time event. Returns false when it was already recorded. */
function claimNotificationEvent(int $userId, string $eventKey): bool
{
    ensureNotificationTables();

    try {
        $statement = db()->prepare('INSERT INTO notification_events (user_id, event_key) VALUES (:user_id, :event_key)');
        $statement->execute(['user_id' => $userId, 'event_key' => $eventKey]);

        return true;
    } catch (PDOException $exception) {
        return false;
    }
}

/** In-app + push + (optionally) email for one user. */
function notifyUser(array $user, string $title, string $body, string $link, ?string $emailHtml = null): void
{
    $userId = (int) $user['id'];
    addNotification($userId, $title, $body, $link);

    try {
        pushToUser($userId, $title, $body, $link);
    } catch (Throwable $exception) {
        error_log('Web push failed: ' . $exception->getMessage());
    }

    if ($emailHtml !== null && !isDemoEmail((string) $user['email'])) {
        $sent = sendBrevoTransactionalEmail((string) $user['email'], (string) $user['name'], $title, $emailHtml);

        if (!$sent) {
            error_log('Notification email was not accepted by the mail service.');
        }
    }
}

function emailLayout(string $heading, string $innerHtml, string $buttonLabel, string $buttonUrl, string $lang = 'en'): string
{
    $dir = langDir($lang);

    return '<div dir="' . $dir . '" style="font-family:Arial,Tahoma,sans-serif;background:#f3f5f8;padding:24px;color:#0f172a;text-align:' . ($dir === 'rtl' ? 'right' : 'left') . ';">'
        . '<div style="max-width:520px;margin:0 auto;background:#ffffff;border-radius:16px;padding:24px;border:1px solid #e4e8ee;">'
        . '<p style="margin:0 0 4px;color:#059669;font-weight:bold;">' . e(appName()) . '</p>'
        . '<h2 style="margin:0 0 12px;font-size:20px;">' . e($heading) . '</h2>'
        . $innerHtml
        . '<p style="margin:20px 0 0;"><a href="' . e($buttonUrl) . '" style="background:#059669;color:#ffffff;text-decoration:none;padding:10px 16px;border-radius:10px;font-weight:bold;">' . e($buttonLabel) . '</a></p>'
        . '<p style="margin:20px 0 0;font-size:12px;color:#8a94a6;">' . e(tl($lang, 'You can turn these emails off in Settings, Notifications.')) . '</p>'
        . '</div></div>';
}

function absoluteAppUrl(string $path): string
{
    $host = (string) ($_SERVER['HTTP_HOST'] ?? '');
    $base = getenv('APP_URL') ?: ($host !== '' ? (isHttpsRequest() ? 'https://' : 'http://') . $host : 'https://expenses.ayhamdev.com');

    return rtrim((string) $base, '/') . url($path);
}

/** Money formatted with a given user's currency (not the session's). */
function formatCurrencyFor(float $amount, string $currency): string
{
    $symbols = ['USD' => '$', 'SAR' => 'SAR ', 'PHP' => 'PHP ', 'EUR' => 'EUR ', 'GBP' => 'GBP '];

    return ($symbols[$currency] ?? ($currency . ' ')) . number_format($amount, 2);
}

function monthTotalsForUser(int $userId, string $monthKey): array
{
    $start = $monthKey . '-01';
    $expenseStatement = db()->prepare(
        'SELECT COALESCE(SUM(amount), 0) FROM expenses
         WHERE user_id = :user_id AND expense_date >= :start AND expense_date < DATE_ADD(:start2, INTERVAL 1 MONTH)'
    );
    $expenseStatement->execute(['user_id' => $userId, 'start' => $start, 'start2' => $start]);
    $incomeStatement = db()->prepare(
        'SELECT COALESCE(SUM(amount), 0) FROM income
         WHERE user_id = :user_id AND income_date >= :start AND income_date < DATE_ADD(:start2, INTERVAL 1 MONTH)'
    );
    $incomeStatement->execute(['user_id' => $userId, 'start' => $start, 'start2' => $start]);

    return ['spent' => (float) $expenseStatement->fetchColumn(), 'income' => (float) $incomeStatement->fetchColumn()];
}

/** After an expense changes: alert once per month at 80% and 100% of the month's income. */
function checkBudgetAlerts(int $userId): void
{
    try {
        $user = notificationUser($userId);

        if ($user === null || (int) $user['notify_reminders'] !== 1) {
            return;
        }

        $monthKey = date('Y-m');
        $totals = monthTotalsForUser($userId, $monthKey);

        if ($totals['income'] <= 0) {
            return;
        }

        $percent = (int) floor($totals['spent'] / $totals['income'] * 100);
        $lang = (string) ($user['language'] ?? 'en');
        $currency = (string) $user['preferred_currency'];
        $spent = formatCurrencyFor($totals['spent'], $currency);
        $income = formatCurrencyFor($totals['income'], $currency);
        $link = url('index.php');

        if ($percent >= 100 && claimNotificationEvent($userId, 'budget-100-' . $monthKey)) {
            claimNotificationEvent($userId, 'budget-80-' . $monthKey);
            $title = tl($lang, 'You have spent more than this month\'s income');
            $body = tl($lang, 'You have spent {spent} this month, which is {p}% of your {income} income.', ['spent' => $spent, 'p' => $percent, 'income' => $income]);
            notifyUser($user, $title, $body, $link, emailLayout($title, '<p style="margin:0;">' . e($body) . '</p>', tl($lang, 'Open dashboard'), absoluteAppUrl('index.php'), $lang));
        } elseif ($percent >= 80 && $percent < 100 && claimNotificationEvent($userId, 'budget-80-' . $monthKey)) {
            $title = tl($lang, 'You have used {p}% of this month\'s income', ['p' => $percent]);
            $left = formatCurrencyFor($totals['income'] - $totals['spent'], $currency);
            $body = tl($lang, 'You have spent {spent} of {income}. {left} is left for the rest of the month.', ['spent' => $spent, 'income' => $income, 'left' => $left]);
            notifyUser($user, $title, $body, $link, emailLayout($title, '<p style="margin:0;">' . e($body) . '</p>', tl($lang, 'Open dashboard'), absoluteAppUrl('index.php'), $lang));
        }
    } catch (Throwable $exception) {
        error_log('Budget alert check failed: ' . $exception->getMessage());
    }
}

function notificationUser(int $userId): ?array
{
    $statement = db()->prepare(
        'SELECT id, name, email, preferred_currency, notify_reminders, notify_updates, notify_bill_email, COALESCE(language, "en") AS language FROM users WHERE id = :id LIMIT 1'
    );
    $statement->execute(['id' => $userId]);
    $user = $statement->fetch();

    return is_array($user) ? $user : null;
}

function sendMonthlySummary(array $user, string $monthKey): void
{
    $userId = (int) $user['id'];
    $totals = monthTotalsForUser($userId, $monthKey);

    if (!claimNotificationEvent($userId, 'summary-' . $monthKey)) {
        return;
    }

    if ($totals['spent'] <= 0 && $totals['income'] <= 0) {
        return;
    }

    $start = $monthKey . '-01';
    $categoryStatement = db()->prepare(
        'SELECT COALESCE(c.name, "Other") AS name, SUM(e.amount) AS total
         FROM expenses e LEFT JOIN categories c ON c.id = e.category_id
         WHERE e.user_id = :user_id AND e.expense_date >= :start AND e.expense_date < DATE_ADD(:start2, INTERVAL 1 MONTH)
         GROUP BY c.name ORDER BY total DESC LIMIT 3'
    );
    $categoryStatement->execute(['user_id' => $userId, 'start' => $start, 'start2' => $start]);
    $topCategories = $categoryStatement->fetchAll();

    $currency = (string) $user['preferred_currency'];
    $lang = (string) ($user['language'] ?? 'en');
    $monthLabel = monthNameFor($lang, (int) date('n', (int) strtotime($start))) . ' ' . date('Y', (int) strtotime($start));
    $net = $totals['income'] - $totals['spent'];
    $title = tl($lang, 'Your {month} summary', ['month' => $monthLabel]);
    $moneyVars = ['spent' => formatCurrencyFor($totals['spent'], $currency), 'income' => formatCurrencyFor($totals['income'], $currency), 'net' => formatCurrencyFor(abs($net), $currency)];
    $body = $net >= 0
        ? tl($lang, 'You spent {spent} and earned {income}, so {net} was left.', $moneyVars)
        : tl($lang, 'You spent {spent} and earned {income}, so you were {net} over.', $moneyVars);

    $rows = '';

    foreach ($topCategories as $category) {
        $rows .= '<tr><td style="padding:6px 0;">' . e(tl($lang, (string) $category['name'])) . '</td><td style="padding:6px 0;text-align:' . ($lang === 'ar' ? 'left' : 'right') . ';font-weight:bold;">'
            . e(formatCurrencyFor((float) $category['total'], $currency)) . '</td></tr>';
    }

    $inner = '<p style="margin:0 0 12px;">' . e($body) . '</p>'
        . ($rows !== '' ? '<p style="margin:12px 0 4px;color:#5b6576;">' . e(tl($lang, 'Where most of it went')) . '</p><table style="width:100%;border-collapse:collapse;">' . $rows . '</table>' : '');

    $emailHtml = (int) $user['notify_updates'] === 1
        ? emailLayout($title, $inner, tl($lang, 'See your analytics'), absoluteAppUrl('pages/analytics.php?month=' . $monthKey), $lang)
        : null;

    notifyUser($user, $title, $body, url('pages/analytics.php?month=' . $monthKey), $emailHtml);
}

/**
 * Send last month's summary to everyone who has not had it yet.
 * Runs at most once an hour, on any request, so no cron job is needed.
 */
function runScheduledNotifications(): void
{
    try {
        // Summaries go out in the first week of a month only.
        if ((int) date('j') > 7) {
            return;
        }

        if (!hourlyJobDue('monthly-summary')) {
            return;
        }

        ensureNotificationTables();
        $now = date('Y-m-d H');
        $statement = db()->prepare(
            'INSERT INTO app_state (state_key, state_value) VALUES ("notifications_last_run", :value)
             ON DUPLICATE KEY UPDATE state_value = IF(state_value = VALUES(state_value), state_value, VALUES(state_value))'
        );
        $statement->execute(['value' => $now]);

        // rowCount is 0 when this hour already ran (value unchanged).
        if ($statement->rowCount() === 0) {
            return;
        }

        $lastMonth = date('Y-m', (int) strtotime('first day of last month'));
        $users = db()->prepare(
            'SELECT u.id, u.name, u.email, u.preferred_currency, u.notify_reminders, u.notify_updates
             FROM users u
             WHERE u.email NOT LIKE "%@demo.invalid"
               AND NOT EXISTS (
                 SELECT 1 FROM notification_events ne WHERE ne.user_id = u.id AND ne.event_key = :event_key
             )
             LIMIT 25'
        );
        $users->execute(['event_key' => 'summary-' . $lastMonth]);

        foreach ($users->fetchAll() as $user) {
            sendMonthlySummary($user, $lastMonth);
        }
    } catch (Throwable $exception) {
        error_log('Scheduled notifications failed: ' . $exception->getMessage());
    }
}

/* ---------- demo accounts ---------- */

function isDemoEmail(string $email): bool
{
    return str_ends_with(strtolower($email), '@demo.invalid');
}

function isDemoUser(): bool
{
    return isLoggedIn() && isDemoEmail(currentUserEmail());
}
