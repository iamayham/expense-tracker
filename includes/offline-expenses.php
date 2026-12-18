<?php
declare(strict_types=1);

/** This is a browser partition key, not a credential. Sync independently checks the session and CSRF token. */
function offlineExpenseScope(): string
{
    return hash('sha256', 'expense-tracker:offline:v1:' . currentUserId() . ':' . strtolower(currentUserEmail()));
}

function ensureOfflineExpenseReceipts(): void
{
    if (schemaChecked('offline-expense-receipts-v1')) {
        return;
    }

    db()->exec('CREATE TABLE IF NOT EXISTS offline_expense_receipts (
        user_id INT UNSIGNED NOT NULL,
        client_id CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
        created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
        PRIMARY KEY (user_id, client_id),
        CONSTRAINT offline_receipt_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
    ) ENGINE=InnoDB');
    markSchemaChecked('offline-expense-receipts-v1');
}

/** Record a local expense exactly once, including if the connection drops after commit. */
function syncOfflineExpense(int $userId, string $clientId, array $input): array
{
    $pdo = db();
    ensureExtrasSchema();
    ensureOfflineExpenseReceipts();

    $existing = $pdo->prepare('SELECT 1 FROM offline_expense_receipts WHERE user_id = ? AND client_id = ?');
    $existing->execute([$userId, $clientId]);
    if ($existing->fetchColumn()) {
        return ['code' => 200];
    }

    $validated = validateExpenseInput($userId, $input);
    $data = $validated['data'];
    if ($validated['errors'] || mb_strlen($data['title']) > 150 || $data['amount'] > 99999999.99) {
        return ['code' => 422, 'message' => implode(' ', $validated['errors']) ?: t('Check the name and amount before syncing.')];
    }

    $originalAmount = $originalCurrency = null;
    $amount = $data['amount'];
    if ($data['currency'] !== currentUserCurrency()) {
        $amount = convertCurrency($data['amount'], $data['currency'], currentUserCurrency());
        if ($amount === null || $amount < 0.01) {
            return ['code' => 503];
        }
        if ($amount > 99999999.99) {
            return ['code' => 422, 'message' => t('Check the name and amount before syncing.')];
        }
        $originalAmount = $data['amount'];
        $originalCurrency = $data['currency'];
    }

    $pdo->beginTransaction();
    try {
        $claim = $pdo->prepare('INSERT INTO offline_expense_receipts (user_id, client_id) VALUES (?, ?)');
        try {
            $claim->execute([$userId, $clientId]);
        } catch (PDOException $error) {
            if ((int) ($error->errorInfo[1] ?? 0) !== 1062) {
                throw $error;
            }
            $pdo->rollBack();
            return ['code' => 200];
        }

        $write = $pdo->prepare(
            'INSERT INTO expenses (user_id, category_id, title, amount, original_amount, original_currency, expense_date, payment_status, created_at, updated_at)
             SELECT ?, c.id, ?, ?, ?, ?, ?, ?, NOW(), NOW() FROM categories c
             WHERE c.id = ? AND (c.user_id = ? OR c.is_default = 1)'
        );
        $write->execute([$userId, $data['title'], $amount, $originalAmount, $originalCurrency, $data['expense_date'],
            $data['payment_status'], $data['category_id'], $userId]);
        if ($write->rowCount() !== 1) {
            $pdo->rollBack();
            return ['code' => 422, 'message' => t('Please choose a valid category.')];
        }
        syncUserBalance($userId);
        $pdo->commit();
    } catch (Throwable $error) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        throw $error;
    }

    try {
        checkBudgetAlerts($userId);
        checkCategoryBudgetAlert($userId, (int) $data['category_id']);
    } catch (Throwable $error) {
        error_log('Budget notification check failed after offline expense sync.');
    }

    return ['code' => 200];
}
