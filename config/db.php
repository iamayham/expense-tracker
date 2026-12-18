<?php
declare(strict_types=1);

if (!function_exists('loadLocalEnvFile')) {
    function loadLocalEnvFile(string $path): void
    {
        if (!is_readable($path)) {
            return;
        }

        $lines = file($path, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
        if ($lines === false) {
            return;
        }

        foreach ($lines as $line) {
            $trimmed = trim($line);
            if ($trimmed === '' || str_starts_with($trimmed, '#') || !str_contains($trimmed, '=')) {
                continue;
            }

            [$key, $value] = explode('=', $trimmed, 2);
            $key = trim($key);
            $value = trim($value);

            if ($key === '' || getenv($key) !== false) {
                continue;
            }

            if (
                (str_starts_with($value, '"') && str_ends_with($value, '"')) ||
                (str_starts_with($value, "'") && str_ends_with($value, "'"))
            ) {
                $value = substr($value, 1, -1);
            }

            putenv($key . '=' . $value);
            $_ENV[$key] = $value;
            $_SERVER[$key] = $value;
        }
    }
}

loadLocalEnvFile(dirname(__DIR__) . '/.env');

$dbHost = getenv('DB_HOST') ?: getenv('MYSQLHOST') ?: 'localhost';
$dbPort = getenv('DB_PORT') ?: getenv('MYSQLPORT') ?: '3306';
$dbName = getenv('DB_NAME') ?: getenv('MYSQLDATABASE') ?: 'expense_tracker';
$dbUser = getenv('DB_USER') ?: getenv('MYSQLUSER') ?: 'root';
$dbPass = getenv('DB_PASS') ?: getenv('MYSQLPASSWORD') ?: '';

$dsn = sprintf('mysql:host=%s;port=%s;dbname=%s;charset=utf8mb4', $dbHost, $dbPort, $dbName);

// The hosted MySQL database sleeps when idle and takes a few seconds to wake up,
// so the first connection after a quiet period can fail. Retry for up to ~30s
// before giving up instead of failing on the first attempt.
if (!function_exists('connectWithRetry')) {
    function connectWithRetry(string $dsn, string $user, string $pass): PDO
    {
        $options = [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            // Emulated prepares send each query in one round trip instead of two
            // (prepare, then execute). The database is remote, so this halves the wait.
            PDO::ATTR_EMULATE_PREPARES => true,
            PDO::ATTR_TIMEOUT => 5,
        ];
        $deadline = microtime(true) + 30;
        $attempt = 0;

        while (true) {
            $attempt++;
            try {
                $connection = new PDO($dsn, $user, $pass, $options);
                if ($attempt > 1) {
                    error_log(sprintf('Database connected after %d attempts.', $attempt));
                }
                return $connection;
            } catch (PDOException $exception) {
                error_log(sprintf('Database connection attempt %d failed: %s', $attempt, $exception->getMessage()));
                if (microtime(true) + 2 >= $deadline) {
                    throw $exception;
                }
                sleep(2);
            }
        }
    }
}

// Schema checks (CREATE TABLE IF NOT EXISTS, SHOW COLUMNS, ...) used to run on
// every page load, which meant dozens of round trips to the remote database
// per click. Now each group runs once per server start; a small marker file
// remembers it. Bump SCHEMA_VERSION when a migration is added.
if (!defined('SCHEMA_VERSION')) {
    define('SCHEMA_VERSION', '2026-12-17c');
}

if (!function_exists('schemaChecked')) {
    function schemaMarkerPath(string $part): string
    {
        return rtrim(sys_get_temp_dir(), '/') . '/et-schema-' . preg_replace('/[^a-z0-9_-]/i', '', $part) . '-' . SCHEMA_VERSION . '.ok';
    }

    function schemaChecked(string $part): bool
    {
        return is_file(schemaMarkerPath($part));
    }

    function markSchemaChecked(string $part): void
    {
        @file_put_contents(schemaMarkerPath($part), (string) time());
    }

    /** True once per hour per server for a background job. */
    function hourlyJobDue(string $name): bool
    {
        $path = rtrim(sys_get_temp_dir(), '/') . '/et-job-' . preg_replace('/[^a-z0-9_-]/i', '', $name);
        $hour = date('Y-m-d H');

        if (is_file($path) && trim((string) @file_get_contents($path)) === $hour) {
            return false;
        }

        @file_put_contents($path, $hour);

        return true;
    }
}

try {
    $pdo = connectWithRetry($dsn, $dbUser, $dbPass);

    // Add first-login setup independently of core migrations and balance recalculation.
    $setupMarker = 'first-login-' . substr(hash('sha256', $dsn), 0, 12);
    if (!schemaChecked($setupMarker)) {
        try {
            $setupColumn = $pdo->query("SHOW COLUMNS FROM users LIKE 'first_login_step'");
            if ($setupColumn !== false && !$setupColumn->fetch()) {
                $pdo->exec('ALTER TABLE users ADD COLUMN first_login_step TINYINT UNSIGNED NOT NULL DEFAULT 2');
            }
            if ($setupColumn !== false) {
                markSchemaChecked($setupMarker);
            }
        } catch (PDOException $exception) {
            error_log('First-login setup schema check did not complete.');
        }
    }

    // Keep older local databases compatible when new columns are added.
    if (!schemaChecked('core')) try {
        $pdo->exec(
            "CREATE TABLE IF NOT EXISTS income (
                id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
                user_id INT UNSIGNED NOT NULL,
                title VARCHAR(150) NOT NULL,
                source VARCHAR(100) NULL,
                amount DECIMAL(10,2) NOT NULL,
                income_date DATE NOT NULL,
                created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
                updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                CONSTRAINT fk_income_user
                    FOREIGN KEY (user_id) REFERENCES users(id)
                    ON DELETE CASCADE,
                KEY idx_income_user_date (user_id, income_date)
            ) ENGINE=InnoDB"
        );
        $pdo->exec(
            "CREATE TABLE IF NOT EXISTS remember_tokens (
                id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
                user_id INT UNSIGNED NOT NULL,
                selector VARCHAR(24) NOT NULL,
                token_hash CHAR(64) NOT NULL,
                expires_at DATETIME NOT NULL,
                created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
                CONSTRAINT fk_remember_tokens_user
                    FOREIGN KEY (user_id) REFERENCES users(id)
                    ON DELETE CASCADE,
                UNIQUE KEY unique_remember_selector (selector),
                KEY idx_remember_user (user_id),
                KEY idx_remember_expires (expires_at)
            ) ENGINE=InnoDB"
        );
        $pdo->exec(
            "CREATE TABLE IF NOT EXISTS app_sessions (
                id VARCHAR(128) NOT NULL PRIMARY KEY,
                data MEDIUMBLOB NOT NULL,
                last_activity INT UNSIGNED NOT NULL,
                KEY idx_app_sessions_activity (last_activity)
            ) ENGINE=InnoDB"
        );
        $pdo->exec(
            "CREATE TABLE IF NOT EXISTS webauthn_credentials (
                id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
                user_id INT UNSIGNED NOT NULL,
                credential_id VARCHAR(512) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
                public_key TEXT NOT NULL,
                sign_count INT UNSIGNED NOT NULL DEFAULT 0,
                label VARCHAR(100) NOT NULL DEFAULT '',
                created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
                last_used_at DATETIME NULL,
                CONSTRAINT fk_webauthn_credentials_user
                    FOREIGN KEY (user_id) REFERENCES users(id)
                    ON DELETE CASCADE,
                UNIQUE KEY unique_webauthn_credential (credential_id),
                KEY idx_webauthn_user (user_id)
            ) ENGINE=InnoDB"
        );
        $pdo->exec(
            "CREATE TABLE IF NOT EXISTS password_reset_otps (
                id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
                user_id INT UNSIGNED NOT NULL,
                otp_hash CHAR(64) NOT NULL,
                expires_at DATETIME NOT NULL,
                verified_at DATETIME NULL,
                used_at DATETIME NULL,
                attempts TINYINT UNSIGNED NOT NULL DEFAULT 0,
                created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
                CONSTRAINT fk_password_reset_otps_user
                    FOREIGN KEY (user_id) REFERENCES users(id)
                    ON DELETE CASCADE,
                KEY idx_password_reset_otps_user (user_id),
                KEY idx_password_reset_otps_expires (expires_at)
            ) ENGINE=InnoDB"
        );

        $columnCheck = $pdo->query("SHOW COLUMNS FROM expenses LIKE 'payment_status'");

        if ($columnCheck !== false && $columnCheck->fetch() === false) {
            $pdo->exec(
                "ALTER TABLE expenses
                 ADD COLUMN payment_status ENUM('paid', 'unpaid') NOT NULL DEFAULT 'unpaid'
                 AFTER expense_date"
            );
        }

        $statusTypeCheck = $pdo->query("SHOW COLUMNS FROM expenses LIKE 'payment_status'");

        if ($statusTypeCheck !== false) {
            $statusColumn = $statusTypeCheck->fetch();

            if (is_array($statusColumn) && isset($statusColumn['Type']) && str_contains((string) $statusColumn['Type'], "'unpaid'")) {
                $pdo->exec("UPDATE expenses SET payment_status = 'pending' WHERE payment_status = 'unpaid'");
                $pdo->exec(
                    "ALTER TABLE expenses
                     MODIFY COLUMN payment_status ENUM('paid', 'pending') NOT NULL DEFAULT 'pending'"
                );
            }
        }

        $userSettingsColumns = [
            "SHOW COLUMNS FROM users LIKE 'notify_bill_email'" => "ALTER TABLE users ADD COLUMN notify_bill_email TINYINT(1) NOT NULL DEFAULT 1",
            "SHOW COLUMNS FROM users LIKE 'welcome_dismissed'" => "ALTER TABLE users ADD COLUMN welcome_dismissed TINYINT(1) NOT NULL DEFAULT 0",
            "SHOW COLUMNS FROM users LIKE 'avatar_url'" => "ALTER TABLE users ADD COLUMN avatar_url VARCHAR(255) NULL AFTER email",
            "SHOW COLUMNS FROM users LIKE 'preferred_currency'" => "ALTER TABLE users ADD COLUMN preferred_currency VARCHAR(10) NOT NULL DEFAULT 'USD' AFTER password_hash",
            "SHOW COLUMNS FROM users LIKE 'theme_preference'" => "ALTER TABLE users ADD COLUMN theme_preference VARCHAR(10) NOT NULL DEFAULT 'system' AFTER preferred_currency",
            "SHOW COLUMNS FROM users LIKE 'notify_reminders'" => "ALTER TABLE users ADD COLUMN notify_reminders TINYINT(1) NOT NULL DEFAULT 1 AFTER theme_preference",
            "SHOW COLUMNS FROM users LIKE 'notify_updates'" => "ALTER TABLE users ADD COLUMN notify_updates TINYINT(1) NOT NULL DEFAULT 1 AFTER notify_reminders",
            "SHOW COLUMNS FROM users LIKE 'balance'" => "ALTER TABLE users ADD COLUMN balance DECIMAL(10,2) NOT NULL DEFAULT 0.00 AFTER theme_preference",
            "SHOW COLUMNS FROM users LIKE 'language'" => "ALTER TABLE users ADD COLUMN language VARCHAR(5) NULL AFTER theme_preference",
        ];

        foreach ($userSettingsColumns as $checkQuery => $alterQuery) {
            $columnCheck = $pdo->query($checkQuery);

            if ($columnCheck !== false && $columnCheck->fetch() === false) {
                $pdo->exec($alterQuery);
            }
        }

        // Theme follows the phone by default. The old default was "light", so move
        // those accounts to "system" once; anyone who picked dark keeps dark.
        $themeColumn = $pdo->query("SHOW COLUMNS FROM users LIKE 'theme_preference'");
        $themeInfo = $themeColumn !== false ? $themeColumn->fetch() : false;

        if (is_array($themeInfo) && (string) ($themeInfo['Default'] ?? '') === 'light') {
            $pdo->exec("UPDATE users SET theme_preference = 'system' WHERE theme_preference = 'light'");
            $pdo->exec("ALTER TABLE users MODIFY COLUMN theme_preference VARCHAR(10) NOT NULL DEFAULT 'system'");
        }

        $pdo->exec(
            "UPDATE users u
             SET balance = COALESCE((
                 SELECT SUM(i.amount)
                 FROM income i
                 WHERE i.user_id = u.id
             ), 0) - COALESCE((
                 SELECT SUM(e.amount)
                 FROM expenses e
                 WHERE e.user_id = u.id
                   AND e.payment_status = 'paid'
             ), 0)"
        );
        markSchemaChecked('core');
    } catch (PDOException $exception) {
        // Ignore migration checks when the table does not exist yet during first import/setup.
    }
} catch (PDOException $exception) {
    http_response_code(500);
    exit('Database connection failed. Please check your configuration.');
}
