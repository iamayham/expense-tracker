<?php
declare(strict_types=1);

/**
 * Sessions are kept in the database instead of the server's disk.
 *
 * The app runs on a host that restarts the container when it sleeps, which
 * wiped every file session. That signed people out mid-flow, broke password
 * reset codes and showed "Invalid CSRF token" on forms opened before the
 * restart. Database sessions survive restarts.
 */
final class DatabaseSessionHandler implements SessionHandlerInterface, SessionUpdateTimestampHandlerInterface
{
    private PDO $pdo;
    private string $lockName = '';
    private int $lastActivity = 0;

    public function __construct(PDO $pdo)
    {
        $this->pdo = $pdo;
    }

    public function open(string $path, string $name): bool
    {
        return true;
    }

    public function close(): bool
    {
        // The lock is freed when the request ends and its database connection
        // closes, so no extra round trip to the remote database here.
        return true;
    }

    public function read(string $id): string|false
    {
        // Same as file sessions: one request at a time per session, so two
        // requests at once can't overwrite each other's changes.
        $this->releaseLock();
        $this->lockName = 'et_sess_' . substr(hash('sha256', $id), 0, 48);

        // Take the lock and read the session in one round trip to the database.
        try {
            $statement = $this->pdo->prepare(
                'SELECT GET_LOCK(:name, 10); '
                . 'SELECT data, last_activity FROM app_sessions WHERE id = :id AND last_activity >= :cutoff LIMIT 1'
            );
            $statement->execute([
                'name' => $this->lockName,
                'id' => $id,
                'cutoff' => time() - sessionLifetimeSeconds(),
            ]);
            $statement->nextRowset();
            $row = $statement->fetch(PDO::FETCH_ASSOC);
            $statement->closeCursor();
        } catch (PDOException $exception) {
            $this->lockName = '';
            $statement = $this->pdo->prepare('SELECT data, last_activity FROM app_sessions WHERE id = :id AND last_activity >= :cutoff LIMIT 1');
            $statement->execute([
                'id' => $id,
                'cutoff' => time() - sessionLifetimeSeconds(),
            ]);
            $row = $statement->fetch(PDO::FETCH_ASSOC);
        }
        $this->lastActivity = $row ? (int) $row['last_activity'] : 0;

        return $row ? (string) $row['data'] : '';
    }

    public function validateId(string $id): bool
    {
        $statement = $this->pdo->prepare('SELECT 1 FROM app_sessions WHERE id = :id LIMIT 1');
        $statement->execute(['id' => $id]);

        return $statement->fetchColumn() !== false;
    }

    public function updateTimestamp(string $id, string $data): bool
    {
        // Nothing changed this request: only touch the row every few minutes,
        // which saves a database round trip on most page loads.
        if ($this->lastActivity > time() - 300) {
            return true;
        }

        return $this->write($id, $data);
    }

    public function write(string $id, string $data): bool
    {
        $statement = $this->pdo->prepare(
            'INSERT INTO app_sessions (id, data, last_activity)
             VALUES (:id, :data, :last_activity)
             ON DUPLICATE KEY UPDATE data = VALUES(data), last_activity = VALUES(last_activity)'
        );

        return $statement->execute([
            'id' => $id,
            'data' => $data,
            'last_activity' => time(),
        ]);
    }

    public function destroy(string $id): bool
    {
        $statement = $this->pdo->prepare('DELETE FROM app_sessions WHERE id = :id');
        $statement->execute(['id' => $id]);

        return true;
    }

    public function gc(int $max_lifetime): int|false
    {
        $statement = $this->pdo->prepare('DELETE FROM app_sessions WHERE last_activity < :cutoff');
        $statement->execute(['cutoff' => time() - $max_lifetime]);

        return $statement->rowCount();
    }

    private function releaseLock(): void
    {
        if ($this->lockName === '') {
            return;
        }

        try {
            $release = $this->pdo->prepare('SELECT RELEASE_LOCK(:name)');
            $release->execute(['name' => $this->lockName]);
        } catch (PDOException $exception) {
            // The lock also ends with the connection.
        }

        $this->lockName = '';
    }
}

function sessionLifetimeSeconds(): int
{
    // A week of inactivity. Pages left open for hours still submit fine.
    return 7 * 86400;
}

function startAppSession(PDO $pdo): void
{
    if (session_status() === PHP_SESSION_ACTIVE) {
        return;
    }

    $secure = (isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
        || strtolower((string) ($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '')) === 'https';

    ini_set('session.gc_maxlifetime', (string) sessionLifetimeSeconds());
    ini_set('session.gc_probability', '1');
    ini_set('session.gc_divisor', '200');

    session_set_cookie_params([
        'lifetime' => 0,
        'path' => '/',
        'domain' => '',
        'secure' => $secure,
        'httponly' => true,
        'samesite' => 'Lax',
    ]);

    ini_set('session.lazy_write', '1');
    // Refuse session ids the server never handed out.
    ini_set('session.use_strict_mode', '1');
    ini_set('session.use_only_cookies', '1');

    try {
        if (!schemaChecked('core')) {
            $pdo->query('SELECT 1 FROM app_sessions LIMIT 1');
        }
        session_set_save_handler(new DatabaseSessionHandler($pdo), true);
    } catch (PDOException $exception) {
        // Table not ready yet: fall back to the default file sessions.
    }

    session_start();
}
