<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/functions.php';

requireLogin();

$userId = currentUserId();
$user = getCurrentUser($userId);

if (!$user) {
    http_response_code(404);
    exit('User profile not found.');
}

$format = (string) ($_GET['format'] ?? 'json');

if ($format === 'pdf') {
    redirect('pages/report.php?month=' . validExportMonth((string) ($_GET['month'] ?? '')));
}

if ($format === 'xlsx') {
    $month = validExportMonth((string) ($_GET['month'] ?? ''));
    $currency = currentUserCurrency();
    $rows = [];
    $total = 0.0;

    foreach (monthExpensesForExport($userId, $month) as $expense) {
        $amount = (float) $expense['amount'];
        $total += $amount;
        $rows[] = [
            formatDate((string) $expense['expense_date']),
            (string) $expense['title'],
            categoryLabel((string) ($expense['category_name'] ?? 'Uncategorized')),
            $amount,
            $expense['original_currency'] ? (float) $expense['original_amount'] : null,
            $expense['original_currency'] ? (string) $expense['original_currency'] : '',
            ($expense['payment_status'] ?? 'paid') === 'paid' ? t('Paid') : t('Not Paid'),
        ];
    }

    $header = [
        t('Date'),
        t('Title'),
        t('Category'),
        t('Amount ({currency})', ['currency' => $currency]),
        t('Original amount'),
        t('Original currency'),
        t('Status'),
    ];
    $totalRow = [t('Total'), exportMonthLabel($month), '', round($total, 2)];

    header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
    header('Content-Disposition: attachment; filename="expenses-' . $month . '.xlsx"');
    header('Cache-Control: no-store');
    echo buildXlsx($header, $rows, $totalRow, isRtl());
    exit;
}

$exportData = [
    'exported_at' => date('c'),
    'user' => $user,
    'expenses' => listExpensesForUser($userId),
    'income' => listIncomeForUser($userId),
];

header('Content-Type: application/json; charset=UTF-8');
header('Content-Disposition: attachment; filename="trackexpenses-export-' . date('Ymd-His') . '.json"');
echo json_encode($exportData, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
exit;
