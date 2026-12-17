<?php
declare(strict_types=1);

/*
 * Data for the "Add expense" sheet, loaded when the sheet opens:
 * - frequent: expenses entered at least twice lately, shown as one-tap buttons
 * - history: the category last used for each title, so "coffee 15" picks the
 *   same category the user chose before
 */

require_once __DIR__ . '/../includes/functions.php';

if (!isLoggedIn()) {
    jsonResponse(false, t('Please log in.'), [], 401);
}

requireLogin();
$userId = currentUserId();

$frequent = db()->prepare(
    'SELECT e.title, e.category_id, COUNT(*) AS uses,
            SUBSTRING_INDEX(GROUP_CONCAT(CONCAT(COALESCE(e.original_amount, e.amount), "|", COALESCE(e.original_currency, "")) ORDER BY e.expense_date DESC, e.id DESC), ",", 1) AS last_amount
     FROM expenses e
     WHERE e.user_id = :user_id
       AND e.expense_date >= DATE_SUB(CURDATE(), INTERVAL 120 DAY)
     GROUP BY LOWER(e.title), e.title, e.category_id
     HAVING uses >= 2
     ORDER BY uses DESC, MAX(e.expense_date) DESC
     LIMIT 6'
);
$frequent->execute(['user_id' => $userId]);

$history = db()->prepare(
    'SELECT LOWER(e.title) AS title, e.category_id
     FROM expenses e
     INNER JOIN (
         SELECT LOWER(title) AS t, MAX(id) AS last_id
         FROM expenses
         WHERE user_id = :user_id
         GROUP BY LOWER(title)
         ORDER BY last_id DESC
         LIMIT 300
     ) latest ON latest.last_id = e.id'
);
$history->execute(['user_id' => $userId]);

$historyMap = [];
foreach ($history->fetchAll() as $row) {
    $historyMap[(string) $row['title']] = (int) $row['category_id'];
}

jsonResponse(true, '', [
    'frequent' => array_map(static function (array $row): array {
        [$amount, $currency] = array_pad(explode('|', (string) $row['last_amount'], 2), 2, '');

        return [
            'title' => (string) $row['title'],
            'category_id' => (int) $row['category_id'],
            'amount' => (float) $amount,
            'currency' => $currency !== '' ? $currency : currentUserCurrency(),
        ];
    }, $frequent->fetchAll()),
    'history' => (object) $historyMap,
]);
