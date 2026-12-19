<?php
declare(strict_types=1);

/*
 * Monthly limit per category, and small per-user flags (like "welcome seen").
 * Default categories are shared by everyone, so a limit lives in its own table,
 * one row per user and category, and never on the category itself.
 */

function ensureBudgetTables(): void
{
    static $ready = false;

    if ($ready || schemaChecked('budgets')) {
        $ready = true;

        return;
    }

    db()->exec(
        'CREATE TABLE IF NOT EXISTS category_budgets (
            user_id INT UNSIGNED NOT NULL,
            category_id INT UNSIGNED NOT NULL,
            amount DECIMAL(12,2) NOT NULL,
            updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            PRIMARY KEY (user_id, category_id),
            CONSTRAINT fk_category_budgets_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
            CONSTRAINT fk_category_budgets_category FOREIGN KEY (category_id) REFERENCES categories(id) ON DELETE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci'
    );
    db()->exec(
        'CREATE TABLE IF NOT EXISTS user_flags (
            user_id INT UNSIGNED NOT NULL,
            flag VARCHAR(40) NOT NULL,
            created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY (user_id, flag),
            CONSTRAINT fk_user_flags_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci'
    );
    markSchemaChecked('budgets');
    $ready = true;
}

function userHasFlag(int $userId, string $flag): bool
{
    ensureBudgetTables();
    $statement = db()->prepare('SELECT 1 FROM user_flags WHERE user_id = :user_id AND flag = :flag LIMIT 1');
    $statement->execute(['user_id' => $userId, 'flag' => $flag]);

    return (bool) $statement->fetchColumn();
}

function setUserFlag(int $userId, string $flag): void
{
    ensureBudgetTables();
    db()->prepare('INSERT IGNORE INTO user_flags (user_id, flag) VALUES (:user_id, :flag)')
        ->execute(['user_id' => $userId, 'flag' => $flag]);
}

/** Every category of the user with its limit (or null) and what was spent in it this month. */
function listCategoryBudgets(int $userId, ?string $monthKey = null): array
{
    ensureBudgetTables();
    $monthKey = $monthKey ?? date('Y-m');
    $start = $monthKey . '-01';

    $statement = db()->prepare(
        'SELECT c.id, c.name, b.amount AS budget,
                (SELECT COALESCE(SUM(e.amount), 0) FROM expenses e
                  WHERE e.user_id = :user_id_spent AND e.category_id = c.id
                    AND e.expense_date >= :start AND e.expense_date < DATE_ADD(:start2, INTERVAL 1 MONTH)) AS spent
         FROM categories c
         LEFT JOIN category_budgets b ON b.category_id = c.id AND b.user_id = :user_id_budget
         WHERE c.user_id = :user_id OR c.is_default = 1
         ORDER BY (b.amount IS NULL), c.is_default DESC, c.name ASC'
    );
    $statement->execute([
        'user_id_spent' => $userId,
        'user_id_budget' => $userId,
        'user_id' => $userId,
        'start' => $start,
        'start2' => $start,
    ]);

    return array_map(static function (array $row): array {
        $budget = $row['budget'] !== null ? (float) $row['budget'] : null;
        $spent = (float) $row['spent'];
        $percent = $budget !== null && $budget > 0 ? (int) floor($spent / $budget * 100) : 0;

        return [
            'id' => (int) $row['id'],
            'name' => (string) $row['name'],
            'budget' => $budget,
            'spent' => $spent,
            'percent' => $percent,
            'tone' => budgetTone($percent),
        ];
    }, $statement->fetchAll());
}

function budgetTone(int $percent): string
{
    return $percent >= 100 ? 'is-danger' : ($percent >= 80 ? 'is-warning' : 'is-good');
}

/** Saves the limits from the budgets form: an empty box or 0 removes that category's limit. */
function saveCategoryBudgets(int $userId, array $amounts): array
{
    ensureBudgetTables();
    $errors = [];
    $clean = [];

    foreach ($amounts as $categoryId => $raw) {
        $categoryId = (int) $categoryId;
        $raw = str_replace([',', ' '], '', trim((string) $raw));

        if ($categoryId <= 0 || !userOwnsCategory($userId, $categoryId)) {
            continue;
        }

        if ($raw === '' || (is_numeric($raw) && (float) $raw == 0.0)) {
            $clean[$categoryId] = null;
            continue;
        }

        if (!is_numeric($raw) || (float) $raw < 0 || (float) $raw > 999999999) {
            $errors[] = t('Please enter a valid amount for each limit.');
            break;
        }

        $clean[$categoryId] = round((float) $raw, 2);
    }

    if ($errors) {
        return ['success' => false, 'errors' => $errors];
    }

    $upsert = db()->prepare(
        'INSERT INTO category_budgets (user_id, category_id, amount) VALUES (:user_id, :category_id, :amount)
         ON DUPLICATE KEY UPDATE amount = VALUES(amount)'
    );
    $remove = db()->prepare('DELETE FROM category_budgets WHERE user_id = :user_id AND category_id = :category_id');

    foreach ($clean as $categoryId => $amount) {
        if ($amount === null) {
            $remove->execute(['user_id' => $userId, 'category_id' => $categoryId]);
        } else {
            $upsert->execute(['user_id' => $userId, 'category_id' => $categoryId, 'amount' => $amount]);
        }
    }

    return ['success' => true, 'message' => t('Budgets saved.')];
}

/**
 * After an expense is saved in a category: once a month at 80% and once at 100% of that
 * category's limit, returns a short warning for the screen and adds it to the bell.
 */
function checkCategoryBudgetAlert(int $userId, int $categoryId, string $expenseDate): ?string
{
    try {
        $monthKey = date('Y-m');

        if (substr($expenseDate, 0, 7) !== $monthKey) {
            return null;
        }

        $row = null;
        foreach (listCategoryBudgets($userId, $monthKey) as $item) {
            if ($item['id'] === $categoryId) {
                $row = $item;
                break;
            }
        }

        if ($row === null || $row['budget'] === null || $row['budget'] <= 0 || $row['percent'] < 80) {
            return null;
        }

        $name = categoryLabel($row['name']);
        $eventBase = 'catbudget-' . $categoryId . '-';

        if ($row['percent'] >= 100) {
            if (!claimNotificationEvent($userId, $eventBase . '100-' . $monthKey)) {
                return null;
            }
            claimNotificationEvent($userId, $eventBase . '80-' . $monthKey);
            $message = t('You have gone over your {category} budget for this month.', ['category' => $name]);
        } else {
            if (!claimNotificationEvent($userId, $eventBase . '80-' . $monthKey)) {
                return null;
            }
            $message = t('You have used {p}% of your {category} budget for this month.', ['p' => $row['percent'], 'category' => $name]);
        }

        $user = notificationUser($userId);
        if ($user !== null && (int) $user['notify_reminders'] === 1) {
            $body = t('{spent} of {budget}', ['spent' => formatCurrency($row['spent']), 'budget' => formatCurrency((float) $row['budget'])]);
            addNotification($userId, $message, $body, url('pages/budgets.php'));
            pushToUser($userId, $message, $body, url('pages/budgets.php'));
        }

        return $message;
    } catch (Throwable $exception) {
        error_log('Category budget check failed: ' . $exception->getMessage());

        return null;
    }
}

/** The short welcome shows once, to someone who has not added anything yet. */
function shouldShowWelcome(int $userId): bool
{
    if (isDemoUser() || userHasFlag($userId, 'welcome_seen')) {
        return false;
    }

    $statement = db()->prepare(
        'SELECT (SELECT COUNT(*) FROM expenses WHERE user_id = :a) + (SELECT COUNT(*) FROM income WHERE user_id = :b)'
    );
    $statement->execute(['a' => $userId, 'b' => $userId]);

    if ((int) $statement->fetchColumn() > 0) {
        // Already using the app: no welcome, now or later.
        setUserFlag($userId, 'welcome_seen');

        return false;
    }

    return true;
}
