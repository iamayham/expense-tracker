<?php
declare(strict_types=1);

/*
 * Monthly income: an income entry can repeat every month, like a salary.
 * Each rule adds a new income entry on its day of the month, the same way repeating
 * bills are added, so the user only types it once. They can still add extra income,
 * change one month's entry, change the amount for the coming months, or stop it.
 */

function ensureRecurringIncomeTable(): bool
{
    static $ready = null;

    if ($ready !== null) {
        return $ready;
    }

    if (schemaChecked('income-recurring')) {
        return $ready = true;
    }

    try {
        db()->exec(
            "CREATE TABLE IF NOT EXISTS income_recurring (
                id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
                user_id INT UNSIGNED NOT NULL,
                title VARCHAR(150) NOT NULL,
                source VARCHAR(100) NULL,
                amount DECIMAL(10, 2) NOT NULL,
                day_of_month TINYINT UNSIGNED NOT NULL,
                next_date DATE NOT NULL,
                active TINYINT(1) NOT NULL DEFAULT 1,
                created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
                updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                CONSTRAINT fk_income_recurring_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
                KEY idx_income_recurring_due (active, next_date),
                KEY idx_income_recurring_user (user_id, active)
            ) ENGINE=InnoDB"
        );
        $column = db()->query("SHOW COLUMNS FROM income LIKE 'recurring_id'");
        if ($column !== false && $column->fetch() === false) {
            // A plain nullable column: existing income rows are left as they are.
            db()->exec('ALTER TABLE income ADD COLUMN recurring_id INT UNSIGNED NULL AFTER income_date, ADD KEY idx_income_recurring (recurring_id)');
        }
        markSchemaChecked('income-recurring');

        return $ready = true;
    } catch (PDOException $exception) {
        error_log('Recurring income table check failed: ' . $exception->getMessage());

        return $ready = false;
    }
}

/** The first date on this day of the month that comes after today, starting from $fromDate. */
function nextRecurringIncomeDate(string $fromDate, int $day): string
{
    $today = date('Y-m-d');
    $next = nextMonthlyDueDate($fromDate, $day);

    for ($i = 0; $i < 600 && $next <= $today; $i++) {
        $next = nextMonthlyDueDate($next, $day);
    }

    return $next;
}

function getRecurringIncomeForUser(int $userId, int $ruleId): ?array
{
    if ($ruleId <= 0 || !ensureRecurringIncomeTable()) {
        return null;
    }

    $statement = db()->prepare('SELECT * FROM income_recurring WHERE id = :id AND user_id = :user_id LIMIT 1');
    $statement->execute(['id' => $ruleId, 'user_id' => $userId]);
    $rule = $statement->fetch();

    return $rule ?: null;
}

function listRecurringIncomeForUser(int $userId): array
{
    if (!ensureRecurringIncomeTable()) {
        return [];
    }

    $statement = db()->prepare(
        'SELECT id, title, source, amount, day_of_month, next_date
         FROM income_recurring
         WHERE user_id = :user_id AND active = 1
         ORDER BY next_date ASC, id ASC'
    );
    $statement->execute(['user_id' => $userId]);

    return $statement->fetchAll();
}

/** Starts a monthly rule from an income entry and links the entry to it. */
function startRecurringIncomeFromEntry(int $userId, int $incomeId, array $data): bool
{
    if (!ensureRecurringIncomeTable()) {
        return false;
    }

    $day = (int) date('j', (int) strtotime((string) $data['income_date']));
    $statement = db()->prepare(
        'INSERT INTO income_recurring (user_id, title, source, amount, day_of_month, next_date)
         VALUES (:user_id, :title, :source, :amount, :day_of_month, :next_date)'
    );
    $statement->execute([
        'user_id' => $userId,
        'title' => $data['title'],
        'source' => ($data['source'] ?? '') !== '' ? $data['source'] : null,
        'amount' => $data['amount'],
        'day_of_month' => $day,
        'next_date' => nextRecurringIncomeDate((string) $data['income_date'], $day),
    ]);
    $ruleId = (int) db()->lastInsertId();

    db()->prepare('UPDATE income SET recurring_id = :rule_id WHERE id = :id AND user_id = :user_id')
        ->execute(['rule_id' => $ruleId, 'id' => $incomeId, 'user_id' => $userId]);

    return true;
}

/** Changes the title, source and amount used for the coming months. */
function updateRecurringIncomeForUser(int $userId, int $ruleId, array $input): array
{
    $rule = getRecurringIncomeForUser($userId, $ruleId);

    if (!$rule || (int) $rule['active'] !== 1) {
        return ['success' => false, 'errors' => [t('Monthly income not found.')]];
    }

    $title = normalizeText((string) ($input['title'] ?? $rule['title']));
    $source = normalizeText((string) ($input['source'] ?? (string) $rule['source']));
    $amount = $input['amount'] ?? '';

    if ($title === '') {
        return ['success' => false, 'errors' => [t('Title is required.')]];
    }

    if (!validateAmount($amount) || (float) $amount <= 0) {
        return ['success' => false, 'errors' => [t('Amount must be greater than zero.')]];
    }

    db()->prepare(
        'UPDATE income_recurring SET title = :title, source = :source, amount = :amount, updated_at = NOW()
         WHERE id = :id AND user_id = :user_id'
    )->execute([
        'title' => $title,
        'source' => $source !== '' ? $source : null,
        'amount' => (float) $amount,
        'id' => $ruleId,
        'user_id' => $userId,
    ]);

    return ['success' => true, 'message' => t('Monthly income updated for the coming months.')];
}

function stopRecurringIncomeForUser(int $userId, int $ruleId): array
{
    $rule = getRecurringIncomeForUser($userId, $ruleId);

    if (!$rule || (int) $rule['active'] !== 1) {
        return ['success' => false, 'errors' => [t('Monthly income not found.')]];
    }

    db()->prepare('UPDATE income_recurring SET active = 0, updated_at = NOW() WHERE id = :id AND user_id = :user_id')
        ->execute(['id' => $ruleId, 'user_id' => $userId]);

    return ['success' => true, 'message' => t('Monthly income stopped. Entries already added stay in your history.')];
}

/** Adds every monthly income entry that is due. Catches up on missed months, at most a year back. */
function runAutoIncome(?int $userId = null): int
{
    try {
        if (!ensureRecurringIncomeTable()) {
            return 0;
        }

        $sql = 'SELECT id FROM income_recurring WHERE active = 1 AND next_date <= CURDATE()'
            . ($userId !== null ? ' AND user_id = :user_id' : '')
            . ' ORDER BY next_date ASC LIMIT 200';
        $statement = db()->prepare($sql);
        $statement->execute($userId !== null ? ['user_id' => $userId] : []);
        $added = 0;
        $touchedUsers = [];

        foreach ($statement->fetchAll() as $row) {
            for ($i = 0; $i < 12; $i++) {
                $pdo = db();
                $pdo->beginTransaction();

                try {
                    $ruleStatement = $pdo->prepare('SELECT * FROM income_recurring WHERE id = :id FOR UPDATE');
                    $ruleStatement->execute(['id' => (int) $row['id']]);
                    $rule = $ruleStatement->fetch();

                    if (!$rule || (int) $rule['active'] !== 1 || (string) $rule['next_date'] > date('Y-m-d')) {
                        $pdo->commit();
                        break;
                    }

                    $pdo->prepare(
                        'INSERT INTO income (user_id, title, source, amount, income_date, recurring_id, created_at, updated_at)
                         VALUES (:user_id, :title, :source, :amount, :income_date, :recurring_id, NOW(), NOW())'
                    )->execute([
                        'user_id' => (int) $rule['user_id'],
                        'title' => $rule['title'],
                        'source' => $rule['source'],
                        'amount' => $rule['amount'],
                        'income_date' => $rule['next_date'],
                        'recurring_id' => (int) $rule['id'],
                    ]);
                    $pdo->prepare('UPDATE income_recurring SET next_date = :next_date WHERE id = :id')
                        ->execute([
                            'next_date' => nextMonthlyDueDate((string) $rule['next_date'], (int) $rule['day_of_month']),
                            'id' => (int) $rule['id'],
                        ]);
                    $pdo->commit();
                    $added++;
                    $touchedUsers[(int) $rule['user_id']] = true;
                } catch (Throwable $exception) {
                    if ($pdo->inTransaction()) {
                        $pdo->rollBack();
                    }
                    throw $exception;
                }
            }
        }

        foreach (array_keys($touchedUsers) as $touchedUser) {
            syncUserBalance($touchedUser);
        }

        return $added;
    } catch (Throwable $exception) {
        error_log('Automatic income failed: ' . $exception->getMessage());

        return 0;
    }
}
