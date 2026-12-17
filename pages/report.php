<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/functions.php';

requireLogin();

// A clean, printable page for one month. The browser's "Save as PDF" turns it into a PDF file,
// which keeps Arabic text shaped correctly.
$userId = currentUserId();
$month = validExportMonth((string) ($_GET['month'] ?? ''));
$expenses = monthExpensesForExport($userId, $month);
$total = 0.0;
$byCategory = [];

foreach ($expenses as $expense) {
    $amount = (float) $expense['amount'];
    $total += $amount;
    $name = categoryLabel((string) ($expense['category_name'] ?? 'Uncategorized'));
    $byCategory[$name] = ($byCategory[$name] ?? 0) + $amount;
}

arsort($byCategory);
$monthLabel = exportMonthLabel($month);
$rtl = isRtl();
?>
<!DOCTYPE html>
<html lang="<?= e(appLang()); ?>" dir="<?= $rtl ? 'rtl' : 'ltr'; ?>">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?= e(t('Expenses for {month}', ['month' => $monthLabel])); ?></title>
    <?php if ($rtl): ?>
        <link rel="preconnect" href="https://fonts.googleapis.com">
        <link href="https://fonts.googleapis.com/css2?family=Tajawal:wght@400;500;700&display=swap" rel="stylesheet">
    <?php endif; ?>
    <style>
        * { box-sizing: border-box; }
        body { margin: 0; padding: 24px; color: #111827; background: #fff;
               font-family: <?= $rtl ? "'Tajawal', " : ''; ?>-apple-system, 'Segoe UI', Roboto, Arial, sans-serif; font-size: 14px; }
        .sheet { max-width: 820px; margin: 0 auto; }
        .toolbar { display: flex; gap: 8px; justify-content: flex-end; margin-bottom: 20px; flex-wrap: wrap; }
        .toolbar button, .toolbar a { font: inherit; padding: 10px 16px; border-radius: 10px; border: 1px solid #d1d5db;
               background: #fff; color: #111827; text-decoration: none; cursor: pointer; }
        .toolbar button { background: #4f46e5; border-color: #4f46e5; color: #fff; font-weight: 600; }
        h1 { font-size: 22px; margin: 0 0 4px; }
        .muted { color: #6b7280; }
        .totals { display: flex; gap: 12px; margin: 18px 0; flex-wrap: wrap; }
        .total-box { border: 1px solid #e5e7eb; border-radius: 12px; padding: 12px 16px; min-width: 160px; }
        .total-box strong { display: block; font-size: 20px; margin-top: 4px; }
        table { width: 100%; border-collapse: collapse; margin-top: 8px; }
        th, td { text-align: start; padding: 8px 6px; border-bottom: 1px solid #e5e7eb; vertical-align: top; }
        th { font-size: 12px; color: #6b7280; font-weight: 600; }
        .num { text-align: end; white-space: nowrap; direction: ltr; unicode-bidi: isolate; }
        .small { font-size: 12px; color: #6b7280; }
        h2 { font-size: 16px; margin: 26px 0 4px; }
        tfoot td { font-weight: 700; border-bottom: 0; }
        @media print {
            body { padding: 0; }
            .toolbar { display: none; }
            @page { margin: 14mm; }
        }
    </style>
</head>
<body>
<div class="sheet">
    <div class="toolbar">
        <a href="<?= e(url('pages/expenses.php')); ?>"><?= e(t('Back')); ?></a>
        <button type="button" onclick="window.print()"><?= e(t('Save as PDF')); ?></button>
    </div>

    <h1><?= e(t('Expenses for {month}', ['month' => $monthLabel])); ?></h1>
    <div class="muted"><?= e(currentUserName()); ?> · <?= e(t('Made on {date}', ['date' => formatDate(date('Y-m-d'))])); ?></div>

    <div class="totals">
        <div class="total-box"><span class="muted"><?= e(t('Total spent')); ?></span><strong><?= e(formatCurrency($total)); ?></strong></div>
        <div class="total-box"><span class="muted"><?= e(t('Expenses')); ?></span><strong><?= e((string) count($expenses)); ?></strong></div>
    </div>

    <?php if ($byCategory): ?>
        <h2><?= e(t('By category')); ?></h2>
        <table>
            <tbody>
            <?php foreach ($byCategory as $name => $amount): ?>
                <tr><td><?= e($name); ?></td><td class="num"><?= e(formatCurrency($amount)); ?></td></tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    <?php endif; ?>

    <h2><?= e(t('All expenses')); ?></h2>
    <?php if ($expenses): ?>
        <table>
            <thead>
            <tr>
                <th><?= e(t('Date')); ?></th>
                <th><?= e(t('Title')); ?></th>
                <th><?= e(t('Category')); ?></th>
                <th class="num"><?= e(t('Amount')); ?></th>
            </tr>
            </thead>
            <tbody>
            <?php foreach ($expenses as $expense): ?>
                <tr>
                    <td><?= e(formatDate((string) $expense['expense_date'])); ?></td>
                    <td><?= e((string) $expense['title']); ?></td>
                    <td><?= e(categoryLabel((string) ($expense['category_name'] ?? 'Uncategorized'))); ?></td>
                    <td class="num">
                        <?= e(formatCurrency((float) $expense['amount'])); ?>
                        <?php if (!empty($expense['original_currency'])): ?>
                            <div class="small"><?= e(formatMoneyIn((float) $expense['original_amount'], (string) $expense['original_currency'])); ?></div>
                        <?php endif; ?>
                    </td>
                </tr>
            <?php endforeach; ?>
            </tbody>
            <tfoot>
            <tr><td colspan="3"><?= e(t('Total')); ?></td><td class="num"><?= e(formatCurrency($total)); ?></td></tr>
            </tfoot>
        </table>
    <?php else: ?>
        <p class="muted"><?= e(t('No expenses in this month.')); ?></p>
    <?php endif; ?>
</div>
<script>
    // Open the print dialog once, where "Save as PDF" is one of the choices.
    if (!sessionStorage.getItem('printed-<?= e($month); ?>')) {
        sessionStorage.setItem('printed-<?= e($month); ?>', '1');
        window.addEventListener('load', function () { setTimeout(function () { window.print(); }, 400); });
    }
</script>
</body>
</html>
