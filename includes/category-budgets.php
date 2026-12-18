<?php
declare(strict_types=1);

/** The limits recur monthly; deleting a user or category removes its limits. */
function ensureCategoryBudgets(): void
{
    static $ready = false;
    if ($ready) {
        return;
    }
    db()->exec('CREATE TABLE IF NOT EXISTS category_budgets (
        user_id INT UNSIGNED NOT NULL,
        category_id INT UNSIGNED NOT NULL,
        amount DECIMAL(10,2) NOT NULL,
        currency CHAR(3) NOT NULL,
        PRIMARY KEY (user_id, category_id),
        FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
        FOREIGN KEY (category_id) REFERENCES categories(id) ON DELETE CASCADE
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4');
    $ready = true;
}

function categoryBudgetsForUser(int $userId): array
{
    ensureCategoryBudgets();
    $statement = db()->prepare('SELECT b.category_id, b.amount, b.currency, c.name,
            COALESCE(SUM(e.amount), 0) AS spent
        FROM category_budgets b
        JOIN categories c ON c.id = b.category_id AND (c.user_id = b.user_id OR c.is_default = 1)
        LEFT JOIN expenses e ON e.category_id = b.category_id AND e.user_id = b.user_id
            AND e.expense_date >= :start AND e.expense_date < :end
        WHERE b.user_id = :id
        GROUP BY b.category_id, b.amount, b.currency, c.name ORDER BY c.name');
    $statement->execute(['id' => $userId, 'start' => date('Y-m-01'), 'end' => date('Y-m-01', strtotime('first day of next month'))]);
    return $statement->fetchAll();
}

function saveCategoryBudget(int $userId, int $categoryId, string $input): bool
{
    if (!in_array($categoryId, array_map('intval', array_column(getUserCategories($userId), 'id')), true)) {
        return false;
    }
    $input = trim($input);
    if (!preg_match('/^\d{1,8}(?:\.\d{1,2})?$/D', $input)) {
        return false;
    }
    ensureCategoryBudgets();
    if ((float) $input === 0.0) {
        db()->prepare('DELETE FROM category_budgets WHERE user_id = ? AND category_id = ?')->execute([$userId, $categoryId]);
        return true;
    }
    db()->prepare('INSERT INTO category_budgets (user_id, category_id, amount, currency) VALUES (?, ?, ?, ?)
        ON DUPLICATE KEY UPDATE amount = VALUES(amount), currency = VALUES(currency)')
        ->execute([$userId, $categoryId, $input, currentUserCurrency()]);
    return true;
}

function categoryBudgetProgress(array $budget, string $currency): ?int
{
    $limit = convertCurrency((float) $budget['amount'], (string) $budget['currency'], $currency);
    return $limit !== null && $limit > 0 ? (int) floor((float) $budget['spent'] / $limit * 100) : null;
}

function checkCategoryBudgetAlert(int $userId, int $categoryId): void
{
    try {
        $user = notificationUser($userId);
        if (!$user || (int) $user['notify_reminders'] !== 1) {
            return;
        }
        foreach (categoryBudgetsForUser($userId) as $budget) {
            if ((int) $budget['category_id'] !== $categoryId) {
                continue;
            }
            $percent = categoryBudgetProgress($budget, (string) $user['preferred_currency']);
            if ($percent === null || $percent < 80) {
                return;
            }
            if (!claimNotificationEvent($userId, 'category-budget-80-' . $categoryId . '-' . date('Y-m'))) {
                return;
            }
            $lang = (string) $user['language'];
            notifyUser($user, tl($lang, 'Category budget alert'),
                tl($lang, 'You have used {p}% of your monthly budget for {category}.', [
                    'p' => $percent, 'category' => tl($lang, (string) $budget['name']),
                ]), url('pages/categories.php#category-budgets'));
            return;
        }
    } catch (Throwable $exception) {
        error_log('Category budget check failed: ' . $exception->getMessage());
    }
}
