<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/functions.php';

/*
 * "Try demo": every visitor gets a fresh, private demo account filled with
 * sample data. Demo accounts use the reserved @demo.invalid domain, never get
 * emails, and are deleted a day later, so real users' data is never touched.
 */

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') {
    // A link such as /auth/demo.php?start=1 (from a portfolio page) opens the
    // demo straight away: the page posts the usual form with this visitor's token.
    if ((string) ($_GET['start'] ?? '') !== '1') {
        redirect('auth/login.php');
    }
    $action = e(url('auth/demo.php'));
    $token = e(csrfToken());
    $label = e(t('Preparing demo...'));
    $button = e(t('Try the demo'));
    header('Content-Type: text/html; charset=utf-8');
    echo <<<HTML
<!doctype html>
<html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex"><title>Expense Tracker demo</title>
<style>body{margin:0;min-height:100vh;display:grid;place-items:center;font-family:system-ui,sans-serif;background:#f3f6f4;color:#0f2a22}
@media (prefers-color-scheme:dark){body{background:#06231e;color:#e6f2ee}}
button{font:inherit;padding:12px 22px;border:0;border-radius:12px;background:#059669;color:#fff;cursor:pointer}</style></head>
<body><form id="demo" method="post" action="{$action}"><input type="hidden" name="csrf_token" value="{$token}">
<p>{$label}</p><noscript><button type="submit">{$button}</button></noscript></form>
<script>document.getElementById('demo').submit();</script></body></html>
HTML;
    exit;
}

verifyCsrf();

if (isLoggedIn() && !isDemoUser()) {
    redirect('');
}

// A small brake against someone creating accounts in a loop.
$recentStarts = array_filter(
    (array) ($_SESSION['demo_starts'] ?? []),
    static fn ($time): bool => is_int($time) && $time > time() - 3600
);

if (count($recentStarts) >= 10) {
    setFlash('error', t('Please wait a little before starting another demo.'));
    redirect('auth/login.php');
}

// And a site-wide brake, since a script can drop its cookies between tries.
$demoBucket = throttleBucket('demo', 'all');
if (throttleBlocked($demoBucket, 120, 3600)) {
    setFlash('error', t('Please wait a little before starting another demo.'));
    redirect('auth/login.php');
}
throttleHit($demoBucket);

$pdo = db();

// Remove demo accounts older than a day (their rows cascade; expenses first because of the category key).
try {
    $pdo->exec(
        "DELETE e FROM expenses e JOIN users u ON u.id = e.user_id
         WHERE u.email LIKE '%@demo.invalid' AND u.created_at < NOW() - INTERVAL 1 DAY"
    );
    $pdo->exec("DELETE FROM users WHERE email LIKE '%@demo.invalid' AND created_at < NOW() - INTERVAL 1 DAY");
} catch (PDOException $exception) {
    error_log('Demo cleanup failed: ' . $exception->getMessage());
}

$defaultCategories = [];

foreach ($pdo->query('SELECT id, name FROM categories WHERE user_id IS NULL AND is_default = 1')->fetchAll() as $row) {
    $defaultCategories[(string) $row['name']] = (int) $row['id'];
}

$fallbackCategory = $defaultCategories['Other'] ?? (int) reset($defaultCategories);

if ($fallbackCategory === 0) {
    setFlash('error', t('The demo is not available right now.'));
    redirect('auth/login.php');
}

$categoryId = static function (string $name) use ($defaultCategories, $fallbackCategory): int {
    return $defaultCategories[$name] ?? $fallbackCategory;
};

try {
    $pdo->beginTransaction();

    $email = 'demo-' . bin2hex(random_bytes(6)) . '@demo.invalid';
    $insertUser = $pdo->prepare(
        'INSERT INTO users (name, email, password_hash, preferred_currency, theme_preference, notify_reminders, notify_updates)
         VALUES (:name, :email, :password_hash, "USD", "system", 1, 0)'
    );
    $insertUser->execute([
        'name' => t('Demo User'),
        'email' => $email,
        'password_hash' => password_hash(bin2hex(random_bytes(24)), PASSWORD_DEFAULT),
    ]);
    $userId = (int) $pdo->lastInsertId();

    $insertIncome = $pdo->prepare(
        'INSERT INTO income (user_id, title, source, amount, income_date) VALUES (:user_id, :title, :source, :amount, :income_date)'
    );
    $insertExpense = $pdo->prepare(
        'INSERT INTO expenses (user_id, category_id, title, amount, expense_date, payment_status)
         VALUES (:user_id, :category_id, :title, :amount, :expense_date, :payment_status)'
    );

    $today = new DateTimeImmutable('today');
    $monthlyPlan = [
        // [category, title, base amount, day of month]
        ['Bills', t('Apartment rent'), 1200, 1],
        ['Bills', t('Electricity bill'), 85, 6],
        ['Bills', t('Internet bill'), 45, 12],
        ['Food', t('Groceries'), 260, 4],
        ['Food', t('Groceries'), 190, 18],
        ['Food', t('Dinner out'), 64, 22],
        ['Transport', t('Fuel'), 70, 9],
        ['Transport', t('Ride share'), 28, 25],
        ['Shopping', t('Clothes'), 120, 15],
        ['Health', t('Gym membership'), 40, 3],
        ['Entertainment', t('Streaming subscriptions'), 24, 10],
        ['Entertainment', t('Cinema night'), 38, 20],
        ['Education', t('Online course'), 49, 14],
    ];

    for ($back = 5; $back >= 0; $back--) {
        $monthStart = $today->modify('first day of this month')->modify('-' . $back . ' months');
        $daysInMonth = (int) $monthStart->format('t');
        $lastDay = $back === 0 ? (int) $today->format('j') : $daysInMonth;
        // Small month-to-month changes so the charts have a shape.
        $swing = [0.92, 1.05, 0.97, 1.12, 0.9, 1.0][5 - $back];

        $insertIncome->execute([
            'user_id' => $userId,
            'title' => t('Monthly salary'),
            'source' => t('Job'),
            'amount' => 3200,
            'income_date' => $monthStart->format('Y-m-d'),
        ]);

        $freelanceDay = min(19, $daysInMonth - 1) + 1;
        if ($back % 2 === 0 && ($back > 0 || $freelanceDay <= $lastDay)) {
            $insertIncome->execute([
                'user_id' => $userId,
                'title' => t('Freelance project'),
                'source' => t('Client'),
                'amount' => 450 + 50 * $back,
                'income_date' => $monthStart->modify('+' . min(19, $daysInMonth - 1) . ' days')->format('Y-m-d'),
            ]);
        }

        foreach ($monthlyPlan as $index => [$category, $title, $amount, $day]) {
            $isFixed = $category === 'Bills' && $day === 1;
            $value = $isFixed ? $amount : round($amount * $swing * (1 + (($index + $back) % 3 - 1) * 0.08), 2);

            if ($day > $lastDay && $back === 0) {
                // Later this month: the Bills page covers what is still to pay.
                continue;
            }

            $insertExpense->execute([
                'user_id' => $userId,
                'category_id' => $categoryId($category),
                'title' => $title,
                'amount' => $value,
                'expense_date' => $monthStart->modify('+' . (min($day, $daysInMonth) - 1) . ' days')->format('Y-m-d'),
                'payment_status' => 'paid',
            ]);
        }
    }

    $pdo->commit();
} catch (Throwable $exception) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }

    error_log('Demo account creation failed: ' . $exception->getMessage());
    setFlash('error', t('The demo could not start just now. Please try again.'));
    redirect('auth/login.php');
}

// A few category limits so the Budgets card has something to show.
try {
    ensureBudgetTables();
    $insertBudget = $pdo->prepare('INSERT IGNORE INTO category_budgets (user_id, category_id, amount) VALUES (:user_id, :category_id, :amount)');
    foreach (['Food' => 600, 'Shopping' => 150, 'Entertainment' => 100] as $budgetCategory => $budgetAmount) {
        if (isset($defaultCategories[$budgetCategory])) {
            $insertBudget->execute(['user_id' => $userId, 'category_id' => $defaultCategories[$budgetCategory], 'amount' => $budgetAmount]);
        }
    }
} catch (Throwable $exception) {
    error_log('Demo budgets failed: ' . $exception->getMessage());
}

// A few upcoming bills so the Bills page and its reminders have something to show.
try {
    ensureBillsTable();
    $billToday = new DateTimeImmutable('today');
    $insertBill = $pdo->prepare(
        'INSERT INTO bills (user_id, category_id, title, amount, due_date, due_day, repeat_monthly)
         VALUES (:user_id, :category_id, :title, :amount, :due_date, :due_day, :repeat_monthly)'
    );
    $demoBills = [
        ['Bills', t('Car loan payment'), 340, 2, 1],
        ['Bills', t('Internet and phone'), 65, 9, 1],
        ['Health', t('Health insurance'), 180, 20, 0],
        ['Entertainment', t('Streaming subscription'), 15.99, -1, 1],
    ];

    foreach ($demoBills as [$category, $title, $amount, $inDays, $repeat]) {
        $due = $billToday->modify(($inDays >= 0 ? '+' : '') . $inDays . ' days');
        $insertBill->execute([
            'user_id' => $userId,
            'category_id' => $categoryId($category),
            'title' => $title,
            'amount' => $amount,
            'due_date' => $due->format('Y-m-d'),
            'due_day' => (int) $due->format('j'),
            'repeat_monthly' => $repeat,
        ]);
    }
} catch (Throwable $exception) {
    error_log('Demo bills could not be added: ' . $exception->getMessage());
}

// The salary repeats every month, so the Income page shows how monthly income works.
try {
    $salaryStatement = $pdo->prepare(
        'SELECT id, title, source, amount, income_date FROM income
         WHERE user_id = :user_id AND income_date = :income_date AND title = :title LIMIT 1'
    );
    $salaryStatement->execute([
        'user_id' => $userId,
        'income_date' => (new DateTimeImmutable('first day of this month'))->format('Y-m-d'),
        'title' => t('Monthly salary'),
    ]);
    $salary = $salaryStatement->fetch();

    if ($salary) {
        startRecurringIncomeFromEntry($userId, (int) $salary['id'], [
            'title' => (string) $salary['title'],
            'source' => (string) $salary['source'],
            'amount' => (float) $salary['amount'],
            'income_date' => (string) $salary['income_date'],
        ]);
    }
} catch (Throwable $exception) {
    error_log('Demo monthly income could not be added: ' . $exception->getMessage());
}

syncUserBalance($userId);

$statement = $pdo->prepare('SELECT id, name, email, avatar_url, preferred_currency, theme_preference FROM users WHERE id = :id LIMIT 1');
$statement->execute(['id' => $userId]);
$user = $statement->fetch();

$recentStarts[] = time();
completeUserLogin($user, false);
$_SESSION['demo_starts'] = array_values($recentStarts);

redirect('');
