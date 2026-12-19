<?php
declare(strict_types=1);

/*
 * Upcoming bills: things the user has to pay by a date (rent, a loan payment, a subscription).
 * A bill can repeat every month. Paying it records an expense; a repeating bill then moves to next month.
 * Reminders go out 3 days before and on the due date (in the app, as a device notification and by email).
 */

function ensureBillsTable(): void
{
    static $done = false;

    if ($done) {
        return;
    }

    if (schemaChecked('bills')) {
        $done = true;
        return;
    }

    try {
        db()->exec(
            "CREATE TABLE IF NOT EXISTS bills (
                id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
                user_id INT UNSIGNED NOT NULL,
                category_id INT UNSIGNED NULL,
                title VARCHAR(120) NOT NULL,
                amount DECIMAL(12, 2) NOT NULL,
                due_date DATE NOT NULL,
                due_day TINYINT UNSIGNED NOT NULL,
                repeat_monthly TINYINT(1) NOT NULL DEFAULT 0,
                status ENUM('upcoming', 'paid') NOT NULL DEFAULT 'upcoming',
                paid_at DATETIME NULL,
                created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
                updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                CONSTRAINT fk_bills_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
                CONSTRAINT fk_bills_category FOREIGN KEY (category_id) REFERENCES categories(id) ON DELETE SET NULL,
                KEY idx_bills_user_status_due (user_id, status, due_date),
                KEY idx_bills_status_due (status, due_date)
            ) ENGINE=InnoDB"
        );
        $autoColumn = db()->query("SHOW COLUMNS FROM bills LIKE 'auto_add'");
        if ($autoColumn !== false && $autoColumn->fetch() === false) {
            db()->exec('ALTER TABLE bills ADD COLUMN auto_add TINYINT(1) NOT NULL DEFAULT 0 AFTER repeat_monthly');
        }
        $done = true;
        markSchemaChecked('bills');
    } catch (PDOException $exception) {
        error_log('Bills table check failed: ' . $exception->getMessage());
    }
}

/** Install separately before starting a payment transaction (MySQL DDL implicitly commits). */
function ensureBillPaymentsTable(): void
{
    static $done = false;
    if ($done || schemaChecked('bill_payments_v1')) {
        return;
    }
    db()->exec(
        "CREATE TABLE IF NOT EXISTS bill_payments (
            bill_id INT UNSIGNED NOT NULL,
            due_date DATE NOT NULL,
            payment_date DATE NOT NULL,
            amount DECIMAL(12, 2) NOT NULL,
            currency VARCHAR(3) NOT NULL,
            PRIMARY KEY (bill_id, due_date),
            CONSTRAINT fk_tracking_bill_payment FOREIGN KEY (bill_id) REFERENCES bills(id) ON DELETE CASCADE
        ) ENGINE=InnoDB"
    );
    $done = true;
    markSchemaChecked('bill_payments_v1');
}

function billPaymentsForUser(int $userId, int $billId): array
{
    ensureBillsTable();
    ensureBillPaymentsTable();
    $statement = db()->prepare(
        'SELECT p.due_date, p.payment_date, p.amount, p.currency FROM bill_payments p
         INNER JOIN bills b ON b.id = p.bill_id
         WHERE b.user_id = :user_id AND p.bill_id = :bill_id
         ORDER BY p.payment_date DESC, p.due_date DESC LIMIT 24'
    );
    $statement->execute(['user_id' => $userId, 'bill_id' => $billId]);
    return $statement->fetchAll();
}

/** The same day next month, or the last day of that month when it is shorter. */
function nextMonthlyDueDate(string $dueDate, int $dueDay): string
{
    $next = (new DateTimeImmutable($dueDate))->modify('first day of next month');
    $day = min(max(1, $dueDay), (int) $next->format('t'));

    return $next->setDate((int) $next->format('Y'), (int) $next->format('n'), $day)->format('Y-m-d');
}

function billDaysLeft(string $dueDate): int
{
    $today = new DateTimeImmutable('today');
    $due = new DateTimeImmutable($dueDate);

    return (int) $today->diff($due)->format('%r%a');
}

function billDueLabel(string $dueDate): string
{
    $days = billDaysLeft($dueDate);

    if ($days < 0) {
        return tn(abs($days), 'Overdue by {n} day', 'Overdue by {n} days');
    }

    if ($days === 0) {
        return t('Due today');
    }

    if ($days === 1) {
        return t('Due tomorrow');
    }

    return tn($days, 'Due in {n} day', 'Due in {n} days');
}

function billTone(string $dueDate): string
{
    $days = billDaysLeft($dueDate);

    return $days < 0 ? 'is-overdue' : ($days <= 3 ? 'is-soon' : 'is-later');
}

function listBillsForUser(int $userId, string $status = 'upcoming', int $limit = 0): array
{
    ensureBillsTable();
    $sql = 'SELECT b.*, c.name AS category_name
            FROM bills b
            LEFT JOIN categories c ON c.id = b.category_id
            WHERE b.user_id = :user_id AND b.status = :status
            ORDER BY ' . ($status === 'paid' ? 'b.paid_at DESC' : 'b.due_date ASC, b.id ASC');

    if ($limit > 0) {
        $sql .= ' LIMIT ' . $limit;
    }

    $statement = db()->prepare($sql);
    $statement->execute(['user_id' => $userId, 'status' => $status]);

    return $statement->fetchAll();
}

/** Calendar-month amount and up to three upcoming dates; not counted as spending. */
function dashboardBillsForUser(int $userId, ?DateTimeImmutable $today = null): array
{
    $today ??= new DateTimeImmutable('today');
    $start = $today->modify('first day of this month')->format('Y-m-d');
    $end = $today->modify('first day of next month')->format('Y-m-d');
    $date = $today->format('Y-m-d');
    $total = $count = $overdue = 0;
    $upcoming = [];
    foreach (listBillsForUser($userId) as $bill) {
        $due = (string) $bill['due_date'];
        if ($due >= $start && $due < $end) {
            $total += (int) round((float) $bill['amount'] * 100);
            $count++;
        }
        if ($due < $date) {
            $overdue++;
        } elseif (count($upcoming) < 3) {
            $upcoming[] = $bill;
        }
    }
    return ['month_total' => $total / 100, 'month_count' => $count, 'overdue_count' => $overdue, 'upcoming' => $upcoming];
}

function getBillForUser(int $userId, int $billId): ?array
{
    ensureBillsTable();
    $statement = db()->prepare('SELECT * FROM bills WHERE id = :id AND user_id = :user_id LIMIT 1');
    $statement->execute(['id' => $billId, 'user_id' => $userId]);
    $bill = $statement->fetch();

    return $bill ?: null;
}

/** Totals for upcoming bills: overdue, due within the next 30 days. */
/** The cards and filtered list use the same set of upcoming bills and date boundaries. */
function billsWindowSummary(array $upcomingBills, ?DateTimeImmutable $today = null): array
{
    $today ??= new DateTimeImmutable('today');
    $from = $today->format('Y-m-d');
    $through = $today->modify('+30 days')->format('Y-m-d');
    $dueBills = [];
    $dueCents = 0;
    $overdueCents = 0;
    $overdueCount = 0;

    foreach ($upcomingBills as $bill) {
        if ($bill['status'] !== 'upcoming') {
            continue;
        }
        $due = (string) $bill['due_date'];
        $cents = (int) round((float) $bill['amount'] * 100);
        if ($due < $from) {
            $overdueCents += $cents;
            $overdueCount++;
        } elseif ($due <= $through) {
            $dueBills[] = $bill;
            $dueCents += $cents;
        }
    }

    return [
        'from' => $from,
        'through' => $through,
        'month_total' => $dueCents / 100,
        'month_count' => count($dueBills),
        'overdue_total' => $overdueCents / 100,
        'overdue_count' => $overdueCount,
        'due_bills' => $dueBills,
    ];
}

function billsSummaryForUser(int $userId): array
{
    return billsWindowSummary(listBillsForUser($userId));
}

function validateBillInput(int $userId, array $input): array
{
    $title = trim((string) ($input['title'] ?? ''));
    $amount = (string) ($input['amount'] ?? '');
    $dueDate = (string) ($input['due_date'] ?? '');
    $categoryId = (int) ($input['category_id'] ?? 0);
    $repeat = !empty($input['repeat_monthly']) ? 1 : 0;
    $autoAdd = !empty($input['auto_add']) ? 1 : 0;
    $errors = [];

    if ($title === '' || mb_strlen($title) > 120) {
        $errors[] = t('Please give the bill a name (up to 120 characters).');
    }

    if (!validateAmount($amount) || (float) $amount <= 0) {
        $errors[] = t('Please enter an amount above zero.');
    }

    if (!validateDate($dueDate)) {
        $errors[] = t('Please choose a valid due date.');
    }

    $allowedCategories = array_map(static fn(array $c): int => (int) $c['id'], getUserCategories($userId));

    if ($categoryId !== 0 && !in_array($categoryId, $allowedCategories, true)) {
        $errors[] = t('Please choose one of your categories.');
    }

    return [
        'errors' => $errors,
        'data' => [
            'title' => $title,
            'amount' => $amount,
            'due_date' => $dueDate,
            'category_id' => $categoryId > 0 ? $categoryId : null,
            'repeat_monthly' => $repeat,
            'auto_add' => $autoAdd,
        ],
    ];
}

function saveBillForUser(int $userId, array $input, int $billId = 0): array
{
    ensureBillsTable();
    $validated = validateBillInput($userId, $input);
    $data = $validated['data'];

    if ($validated['errors']) {
        return ['success' => false, 'errors' => $validated['errors'], 'data' => $data];
    }

    $params = [
        'user_id' => $userId,
        'category_id' => $data['category_id'],
        'title' => $data['title'],
        'amount' => round((float) $data['amount'], 2),
        'due_date' => $data['due_date'],
        'due_day' => (int) substr($data['due_date'], 8, 2),
        'repeat_monthly' => $data['repeat_monthly'],
        'auto_add' => $data['auto_add'],
    ];

    if ($billId > 0) {
        if (!getBillForUser($userId, $billId)) {
            return ['success' => false, 'errors' => [t('Bill not found.')], 'data' => $data];
        }

        $statement = db()->prepare(
            'UPDATE bills SET category_id = :category_id, title = :title, amount = :amount, due_date = :due_date,
                 due_day = :due_day, repeat_monthly = :repeat_monthly, auto_add = :auto_add
             WHERE id = :id AND user_id = :user_id'
        );
        $statement->execute($params + ['id' => $billId]);

        return ['success' => true, 'message' => t('Bill updated.'), 'data' => $data];
    }

    $statement = db()->prepare(
        'INSERT INTO bills (user_id, category_id, title, amount, due_date, due_day, repeat_monthly, auto_add)
         VALUES (:user_id, :category_id, :title, :amount, :due_date, :due_day, :repeat_monthly, :auto_add)'
    );
    $statement->execute($params);

    return ['success' => true, 'message' => t('Bill added. You will get a reminder 3 days before and on the due date.'), 'data' => $data];
}

function deleteBillForUser(int $userId, int $billId): array
{
    ensureBillsTable();
    $statement = db()->prepare('DELETE FROM bills WHERE id = :id AND user_id = :user_id');
    $statement->execute(['id' => $billId, 'user_id' => $userId]);

    return $statement->rowCount() > 0
        ? ['success' => true, 'message' => t('Bill deleted.')]
        : ['success' => false, 'errors' => [t('Bill not found.')]];
}

/** The category a paid bill is recorded under: its own, else "Bills", else the first available. */
function billExpenseCategoryId(int $userId, ?int $categoryId): int
{
    $categories = getUserCategories($userId);

    foreach ($categories as $category) {
        if ($categoryId !== null && (int) $category['id'] === $categoryId) {
            return $categoryId;
        }
    }

    foreach ($categories as $category) {
        if (strcasecmp((string) $category['name'], 'Bills') === 0) {
            return (int) $category['id'];
        }
    }

    return $categories ? (int) $categories[0]['id'] : 0;
}

/** Record the payment and advance the bill together, once per due date. */
function markBillPaidForUser(int $userId, int $billId, ?string $expenseDate = null, ?string $expectedDueDate = null): array
{
    ensureBillsTable();
    $pdo = db();
    $next = null;

    try {
        ensureBillPaymentsTable();
        $pdo->beginTransaction();
        $statement = $pdo->prepare('SELECT * FROM bills WHERE id = :id AND user_id = :user_id FOR UPDATE');
        $statement->execute(['id' => $billId, 'user_id' => $userId]);
        $bill = $statement->fetch();
        if (!$bill || $bill['status'] !== 'upcoming'
            || ($expectedDueDate !== null && (string) $bill['due_date'] !== $expectedDueDate)) {
            $pdo->rollBack();
            return ['success' => false, 'errors' => [t('This bill is no longer available to pay.')]];
        }

        $categoryId = billExpenseCategoryId($userId, $bill['category_id'] !== null ? (int) $bill['category_id'] : null);
        $date = $expenseDate ?? date('Y-m-d');
        $validated = validateExpenseInput($userId, [
            'title' => (string) $bill['title'],
            'amount' => (string) $bill['amount'],
            'category_id' => $categoryId,
            'expense_date' => $date,
            'payment_status' => 'paid',
        ]);
        if ($validated['errors'] || $validated['data']['payment_status'] !== 'paid') {
            $pdo->rollBack();
            return ['success' => false, 'errors' => $validated['errors'] ?: [t('The payment could not be recorded.')]];
        }
        $insert = $pdo->prepare(
            "INSERT INTO expenses (user_id, category_id, title, amount, expense_date, payment_status, created_at, updated_at)
             VALUES (:user_id, :category_id, :title, :amount, :expense_date, 'paid', NOW(), NOW())"
        );
        $insert->execute([
            'user_id' => $userId, 'category_id' => $categoryId, 'title' => $validated['data']['title'],
            'amount' => $bill['amount'], 'expense_date' => $date,
        ]);

        $history = $pdo->prepare(
            'INSERT INTO bill_payments (bill_id, due_date, payment_date, amount, currency)
             SELECT :bill_id, :due_date, :payment_date, :amount, preferred_currency
             FROM users WHERE id = :user_id'
        );
        $history->execute([
            'bill_id' => $billId, 'due_date' => $bill['due_date'],
            'payment_date' => $date, 'amount' => $bill['amount'], 'user_id' => $userId,
        ]);

        if ((int) $bill['repeat_monthly'] === 1) {
            $next = nextMonthlyDueDate((string) $bill['due_date'], (int) $bill['due_day']);
            $update = $pdo->prepare('UPDATE bills SET due_date = :due_date, paid_at = NOW() WHERE id = :id AND user_id = :user_id');
            $update->execute(['due_date' => $next, 'id' => $billId, 'user_id' => $userId]);
        } else {
            $update = $pdo->prepare("UPDATE bills SET status = 'paid', paid_at = NOW() WHERE id = :id AND user_id = :user_id");
            $update->execute(['id' => $billId, 'user_id' => $userId]);
        }
        syncUserBalance($userId);
        $pdo->commit();
    } catch (Throwable $exception) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        error_log('Bill payment could not be recorded.');
        return ['success' => false, 'errors' => [t('The payment could not be recorded.')]];
    }

    // Alerts are ancillary; never tell the user to retry a committed payment.
    try {
        checkBudgetAlerts($userId);
        checkCategoryBudgetAlert($userId, $categoryId);
    } catch (Throwable $exception) {
        error_log('Bill payment budget alert could not be checked.');
    }

    return ['success' => true, 'message' => $next !== null
        ? t('Paid and added to your expenses. Next one is due {date}.', ['date' => formatDate($next)])
        : t('Paid and added to your expenses.')];
}


/**
 * Fixed monthly costs (rent, subscriptions) marked "add automatically" are
 * recorded as paid expenses on their due date, then move to next month.
 * Runs for the signed-in user once a day per session, and for everyone in
 * the hourly job.
 */
function runAutoBills(?int $userId = null): int
{
    try {
        ensureBillsTable();
        $sql = 'SELECT id, user_id FROM bills
                WHERE status = "upcoming" AND auto_add = 1 AND due_date <= CURDATE()'
            . ($userId !== null ? ' AND user_id = :user_id' : '')
            . ' ORDER BY due_date ASC LIMIT 200';
        $statement = db()->prepare($sql);
        $statement->execute($userId !== null ? ['user_id' => $userId] : []);
        $added = 0;

        foreach ($statement->fetchAll() as $row) {
            // One request at a time per bill, so a due date is never added twice.
            $lockName = 'et-auto-bill-' . (int) $row['id'];
            $lock = db()->prepare('SELECT GET_LOCK(:name, 0)');
            $lock->execute(['name' => $lockName]);
            if ((int) $lock->fetchColumn() !== 1) {
                continue;
            }

            try {
                // Catch up on missed months, at most a year back.
                for ($i = 0; $i < 12; $i++) {
                    $bill = getBillForUser((int) $row['user_id'], (int) $row['id']);
                    if (!$bill || $bill['status'] !== 'upcoming' || (int) ($bill['auto_add'] ?? 0) !== 1 || (string) $bill['due_date'] > date('Y-m-d')) {
                        break;
                    }
                    $result = markBillPaidForUser((int) $row['user_id'], (int) $row['id'], (string) $bill['due_date'], (string) $bill['due_date']);
                    if (empty($result['success'])) {
                        break;
                    }
                    $added++;
                    if ((int) $bill['repeat_monthly'] !== 1) {
                        break;
                    }
                }
            } finally {
                db()->prepare('SELECT RELEASE_LOCK(:name)')->execute(['name' => $lockName]);
            }
        }

        return $added;
    } catch (Throwable $exception) {
        error_log('Automatic bills failed: ' . $exception->getMessage());

        return 0;
    }
}

/** Hourly: remind about bills due within 3 days and on the due date. Each reminder is sent once. */
function runBillReminders(): void
{
    if (!hourlyJobDue('bill-reminders')) {
        return;
    }

    try {
        ensureNotificationTables();
        ensureBillsTable();
        $statement = db()->prepare(
            'INSERT INTO app_state (state_key, state_value) VALUES ("bill_reminders_last_run", :value)
             ON DUPLICATE KEY UPDATE state_value = IF(state_value = VALUES(state_value), state_value, VALUES(state_value))'
        );
        $statement->execute(['value' => date('Y-m-d H')]);

        if ($statement->rowCount() === 0) {
            return;
        }

        runAutoBills();

        $bills = db()->query(
            'SELECT b.id, b.user_id, b.title, b.amount, b.due_date
             FROM bills b
             JOIN users u ON u.id = b.user_id
             WHERE b.status = "upcoming"
               AND u.notify_reminders = 1
               AND b.due_date BETWEEN CURDATE() AND DATE_ADD(CURDATE(), INTERVAL 3 DAY)
             ORDER BY b.due_date ASC
             LIMIT 200'
        )->fetchAll();

        foreach ($bills as $bill) {
            sendBillReminder($bill);
        }
    } catch (Throwable $exception) {
        error_log('Bill reminders failed: ' . $exception->getMessage());
    }
}

/** The same fixed destination is used by email, in-app alerts, and login. */
function billReminderPath(int $billId, string $dueDate): string
{
    return 'pages/bills.php?bill=' . $billId . '&due=' . rawurlencode($dueDate);
}

/** @return array{id: int, due: string}|null */
function billReminderTarget(array $params): ?array
{
    $id = $params['bill'] ?? null;
    $due = $params['due'] ?? null;
    if (!is_string($id) || filter_var($id, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]) === false
        || !is_string($due) || !preg_match('/^([0-9]{4})-([0-9]{2})-([0-9]{2})$/D', $due, $date)
        || !checkdate((int) $date[2], (int) $date[3], (int) $date[1])) {
        return null;
    }
    return ['id' => (int) $id, 'due' => $due];
}

function sendBillReminder(array $bill): void
{
    $userId = (int) $bill['user_id'];
    $days = billDaysLeft((string) $bill['due_date']);
    $stage = $days === 0 ? 'today' : 'soon';

    if (!claimNotificationEvent($userId, 'bill-' . $bill['id'] . '-' . $bill['due_date'] . '-' . $stage)) {
        return;
    }

    $user = notificationUser($userId);

    if ($user === null) {
        return;
    }

    $lang = (string) ($user['language'] ?? 'en');
    $amount = formatCurrencyFor((float) $bill['amount'], (string) $user['preferred_currency']);
    $dateLabel = formatDateFor($lang, (string) $bill['due_date']);
    $vars = ['name' => (string) $bill['title'], 'n' => $days];
    $title = $days === 0
        ? tl($lang, '{name} is due today', $vars)
        : ($days === 1 ? tl($lang, '{name} is due tomorrow', $vars) : tln($lang, $days, '{name} is due in {n} days', '{name} is due in {n} days', ['name' => (string) $bill['title']]));
    $body = tl($lang, '{amount} due on {date}. Once you have paid it, mark it as paid on the Bills page.', ['amount' => $amount, 'date' => $dateLabel]);
    $path = billReminderPath((int) $bill['id'], (string) $bill['due_date']);
    $link = url($path);
    $email = emailLayout(
        $title,
        '<p style="margin:0 0 8px;font-size:15px;"><strong>' . e((string) $bill['title']) . '</strong>: ' . e($amount) . '</p>'
            . '<p style="margin:0;color:#5b6576;">' . e(tl($lang, 'Due on {date}. Once you have paid it, mark it as paid so your balance stays right.', ['date' => $dateLabel])) . '</p>',
        tl($lang, 'View bill'),
        absoluteAppUrl($path),
        $lang
    );

    notifyUser($user, $title, $body, $link, (int) $user['notify_bill_email'] === 1 ? $email : null);
}
