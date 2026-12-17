<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/functions.php';

/*
 * "Try demo": every visitor gets a fresh, private demo account filled with
 * sample data. Demo accounts use the reserved @demo.invalid domain, never get
 * emails, and are deleted a day later, so real users' data is never touched.
 */

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') {
    redirect('auth/login.php');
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
    setFlash('error', 'Please wait a little before starting another demo.');
    redirect('auth/login.php');
}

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
    setFlash('error', 'The demo is not available right now.');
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
         VALUES (:name, :email, :password_hash, "USD", "light", 1, 0)'
    );
    $insertUser->execute([
        'name' => 'Demo User',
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
        ['Bills', 'Apartment rent', 1200, 1],
        ['Bills', 'Electricity bill', 85, 6],
        ['Bills', 'Internet bill', 45, 12],
        ['Food', 'Groceries', 260, 4],
        ['Food', 'Groceries', 190, 18],
        ['Food', 'Dinner out', 64, 22],
        ['Transport', 'Fuel', 70, 9],
        ['Transport', 'Ride share', 28, 25],
        ['Shopping', 'Clothes', 120, 15],
        ['Health', 'Gym membership', 40, 3],
        ['Entertainment', 'Streaming subscriptions', 24, 10],
        ['Entertainment', 'Cinema night', 38, 20],
        ['Education', 'Online course', 49, 14],
    ];

    for ($back = 5; $back >= 0; $back--) {
        $monthStart = $today->modify('first day of this month')->modify('-' . $back . ' months');
        $daysInMonth = (int) $monthStart->format('t');
        $lastDay = $back === 0 ? (int) $today->format('j') : $daysInMonth;
        // Small month-to-month changes so the charts have a shape.
        $swing = [0.92, 1.05, 0.97, 1.12, 0.9, 1.0][5 - $back];

        $insertIncome->execute([
            'user_id' => $userId,
            'title' => 'Monthly salary',
            'source' => 'Job',
            'amount' => 3200,
            'income_date' => $monthStart->format('Y-m-d'),
        ]);

        if ($back % 2 === 0) {
            $insertIncome->execute([
                'user_id' => $userId,
                'title' => 'Freelance project',
                'source' => 'Client',
                'amount' => 450 + 50 * $back,
                'income_date' => $monthStart->modify('+' . min(19, $daysInMonth - 1) . ' days')->format('Y-m-d'),
            ]);
        }

        foreach ($monthlyPlan as $index => [$category, $title, $amount, $day]) {
            $isFixed = $category === 'Bills' && $day === 1;
            $value = $isFixed ? $amount : round($amount * $swing * (1 + (($index + $back) % 3 - 1) * 0.08), 2);

            if ($day > $lastDay && $back === 0) {
                // Upcoming this month: shown as not paid yet.
                $insertExpense->execute([
                    'user_id' => $userId,
                    'category_id' => $categoryId($category),
                    'title' => $title,
                    'amount' => $value,
                    'expense_date' => $monthStart->modify('+' . ($day - 1) . ' days')->format('Y-m-d'),
                    'payment_status' => 'pending',
                ]);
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
    setFlash('error', 'The demo could not start just now. Please try again.');
    redirect('auth/login.php');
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
        ['Bills', 'Car loan payment', 340, 2, 1],
        ['Bills', 'Internet and phone', 65, 9, 1],
        ['Health', 'Health insurance', 180, 20, 0],
        ['Entertainment', 'Streaming subscription', 15.99, -1, 1],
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

syncUserBalance($userId);

$statement = $pdo->prepare('SELECT id, name, email, avatar_url, preferred_currency, theme_preference FROM users WHERE id = :id LIMIT 1');
$statement->execute(['id' => $userId]);
$user = $statement->fetch();

$recentStarts[] = time();
completeUserLogin($user, false);
$_SESSION['demo_starts'] = array_values($recentStarts);

redirect('');
