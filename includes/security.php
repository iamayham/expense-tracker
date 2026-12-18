<?php
declare(strict_types=1);

/*
 * Small safety helpers:
 * - browser security headers on every page
 * - limits on how often someone can try passwords, codes, sign-ups and demos
 * - signing other devices out after a password change
 */

function sendSecurityHeaders(): void
{
    if (PHP_SAPI === 'cli' || headers_sent()) {
        return;
    }

    header('X-Content-Type-Options: nosniff');
    header('X-Frame-Options: SAMEORIGIN');
    header('Referrer-Policy: strict-origin-when-cross-origin');
    header('Permissions-Policy: camera=(self), microphone=(), geolocation=(), payment=()');
    header("Content-Security-Policy: frame-ancestors 'self'; base-uri 'self'; object-src 'none'; form-action 'self'", false);

    if (isHttpsRequest()) {
        header('Strict-Transport-Security: max-age=31536000');
    }
}

function ensureThrottleTable(): bool
{
    static $ready = null;
    if ($ready !== null) {
        return $ready;
    }

    try {
        if (!schemaChecked('throttle')) {
            db()->exec(
                'CREATE TABLE IF NOT EXISTS auth_throttle (
                    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
                    bucket VARCHAR(80) NOT NULL,
                    created_at DATETIME NOT NULL,
                    INDEX idx_auth_throttle_bucket (bucket, created_at)
                ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci'
            );
            markSchemaChecked('throttle');
        }
        $ready = true;
    } catch (PDOException $exception) {
        $ready = false;
    }

    return $ready;
}

/** A short, fixed-length key, so no email or address is stored as plain text. */
function throttleBucket(string $kind, string $value): string
{
    return $kind . ':' . substr(hash('sha256', strtolower(trim($value))), 0, 40);
}

function throttleCount(string $bucket, int $windowSeconds): int
{
    if (!ensureThrottleTable()) {
        return 0;
    }

    $statement = db()->prepare(
        'SELECT COUNT(*) FROM auth_throttle WHERE bucket = :bucket AND created_at >= DATE_SUB(NOW(), INTERVAL :window SECOND)'
    );
    $statement->bindValue('bucket', $bucket);
    $statement->bindValue('window', $windowSeconds, PDO::PARAM_INT);
    $statement->execute();

    return (int) $statement->fetchColumn();
}

function throttleHit(string $bucket): void
{
    if (!ensureThrottleTable()) {
        return;
    }

    db()->prepare('INSERT INTO auth_throttle (bucket, created_at) VALUES (:bucket, NOW())')->execute(['bucket' => $bucket]);

    // Keep the table small.
    if (random_int(1, 50) === 1) {
        db()->exec('DELETE FROM auth_throttle WHERE created_at < DATE_SUB(NOW(), INTERVAL 1 DAY)');
    }
}

function throttleClear(string $bucket): void
{
    if (!ensureThrottleTable()) {
        return;
    }

    db()->prepare('DELETE FROM auth_throttle WHERE bucket = :bucket')->execute(['bucket' => $bucket]);
}

/** True when this bucket already reached $max tries in the window. */
function throttleBlocked(string $bucket, int $max, int $windowSeconds): bool
{
    return throttleCount($bucket, $windowSeconds) >= $max;
}

/** Ties a session to the password it signed in with. */
function passwordStamp(string $passwordHash): string
{
    return substr(hash('sha256', 'pw|' . $passwordHash), 0, 24);
}

/** After a password change: sign out every other device and keep this one. */
function signOutOtherDevices(int $userId, bool $keepCurrent): void
{
    db()->prepare('DELETE FROM remember_tokens WHERE user_id = :user_id')->execute(['user_id' => $userId]);

    $statement = db()->prepare('SELECT password_hash FROM users WHERE id = :id LIMIT 1');
    $statement->execute(['id' => $userId]);
    $hash = (string) $statement->fetchColumn();

    if ($keepCurrent && currentUserId() === $userId) {
        $_SESSION['pw_stamp'] = passwordStamp($hash);
        $_SESSION['user_checked_at'] = time();
        if (!empty($_POST['remember_me']) || isset($_COOKIE[rememberCookieName()])) {
            createRememberToken($userId);
        }
    }
}
