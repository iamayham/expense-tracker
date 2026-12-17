<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/functions.php';

requireLogin();

$userId = currentUserId();

$currentMonth = date('Y-m');
$requestedMonth = (string) ($_GET['month'] ?? $currentMonth);
if (!preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $requestedMonth) || $requestedMonth > $currentMonth) {
    $requestedMonth = $currentMonth;
}

$monthStart = new DateTimeImmutable($requestedMonth . '-01');
$previousMonth = $monthStart->modify('-1 month')->format('Y-m');
$nextMonth = $monthStart->modify('+1 month')->format('Y-m');
$hasNextMonth = $nextMonth <= $currentMonth;
$isCurrentMonth = $requestedMonth === $currentMonth;

$selectedTotals = monthTotalsForUser($userId, $requestedMonth);
$previousTotals = monthTotalsForUser($userId, $previousMonth);
$daysCounted = $isCurrentMonth ? (int) date('j') : (int) $monthStart->format('t');
$dailyAverage = $daysCounted > 0 ? $selectedTotals['spent'] / $daysCounted : 0.0;
$changePercent = $previousTotals['spent'] > 0
    ? (($selectedTotals['spent'] - $previousTotals['spent']) / $previousTotals['spent']) * 100
    : null;

// Selected month by category.
$categoryStatement = db()->prepare(
    'SELECT COALESCE(c.name, "Other") AS category_name, SUM(e.amount) AS total, COUNT(*) AS items
     FROM expenses e
     LEFT JOIN categories c ON c.id = e.category_id
     WHERE e.user_id = :user_id
       AND e.expense_date >= :start AND e.expense_date < DATE_ADD(:start2, INTERVAL 1 MONTH)
     GROUP BY category_name
     ORDER BY total DESC'
);
$categoryStatement->execute(['user_id' => $userId, 'start' => $monthStart->format('Y-m-d'), 'start2' => $monthStart->format('Y-m-d')]);
$monthCategories = $categoryStatement->fetchAll();

// Last six months ending at the selected month.
$rangeStart = $monthStart->modify('-5 months');
$monthKeys = [];
$monthLabels = [];
for ($i = 0; $i < 6; $i++) {
    $month = $rangeStart->modify("+{$i} months");
    $monthKeys[] = $month->format('Y-m');
    $monthLabels[] = monthNameLocal((int) $month->format('n'), true);
}
$rangeEnd = $monthStart->modify('+1 month')->format('Y-m-d');

$spendStatement = db()->prepare(
    'SELECT DATE_FORMAT(e.expense_date, "%Y-%m") AS month_key, COALESCE(c.name, "Other") AS category_name, SUM(e.amount) AS total
     FROM expenses e
     LEFT JOIN categories c ON c.id = e.category_id
     WHERE e.user_id = :user_id AND e.expense_date >= :start AND e.expense_date < :end
     GROUP BY month_key, category_name'
);
$spendStatement->execute(['user_id' => $userId, 'start' => $rangeStart->format('Y-m-d'), 'end' => $rangeEnd]);
$spendRows = $spendStatement->fetchAll();

$incomeStatement = db()->prepare(
    'SELECT DATE_FORMAT(income_date, "%Y-%m") AS month_key, SUM(amount) AS total
     FROM income
     WHERE user_id = :user_id AND income_date >= :start AND income_date < :end
     GROUP BY month_key'
);
$incomeStatement->execute(['user_id' => $userId, 'start' => $rangeStart->format('Y-m-d'), 'end' => $rangeEnd]);
$incomeByMonth = [];
foreach ($incomeStatement->fetchAll() as $row) {
    $incomeByMonth[$row['month_key']] = (float) $row['total'];
}

$spendByMonth = array_fill_keys($monthKeys, 0.0);
$categoryTotals = [];
foreach ($spendRows as $row) {
    $spendByMonth[$row['month_key']] = ($spendByMonth[$row['month_key']] ?? 0) + (float) $row['total'];
    $categoryTotals[$row['category_name']] = ($categoryTotals[$row['category_name']] ?? 0) + (float) $row['total'];
}
arsort($categoryTotals);
$topCategories = array_slice(array_keys($categoryTotals), 0, 5);

$stackSeries = [];
foreach ($topCategories as $name) {
    $stackSeries[$name] = array_fill_keys($monthKeys, 0.0);
}
$otherSeries = array_fill_keys($monthKeys, 0.0);
foreach ($spendRows as $row) {
    if (isset($stackSeries[$row['category_name']])) {
        $stackSeries[$row['category_name']][$row['month_key']] += (float) $row['total'];
    } else {
        $otherSeries[$row['month_key']] += (float) $row['total'];
    }
}

$hasRangeData = array_sum($spendByMonth) > 0 || array_sum($incomeByMonth) > 0;

$trendConfig = [
    'type' => 'bar',
    'labels' => $monthLabels,
    'datasets' => [
        ['label' => t('Income'), 'data' => array_map(static fn(string $k): float => round($incomeByMonth[$k] ?? 0, 2), $monthKeys), 'color' => 'income'],
        ['label' => t('Spending'), 'data' => array_map(static fn(string $k): float => round($spendByMonth[$k], 2), $monthKeys), 'color' => 'spend'],
    ],
];

$stackDatasets = [];
foreach ($stackSeries as $name => $values) {
    $stackDatasets[] = ['label' => categoryLabel((string) $name), 'data' => array_map(static fn(float $v): float => round($v, 2), array_values($values))];
}
if (array_sum($otherSeries) > 0) {
    $stackDatasets[] = ['label' => t('Everything else'), 'data' => array_map(static fn(float $v): float => round($v, 2), array_values($otherSeries)), 'color' => 'muted'];
}
$stackConfig = ['type' => 'bar', 'stacked' => true, 'labels' => $monthLabels, 'datasets' => $stackDatasets];

$doughnutConfig = [
    'type' => 'doughnut',
    'labels' => array_map(static fn(array $r): string => categoryLabel((string) $r['category_name']), $monthCategories),
    'datasets' => [['label' => t('Spent'), 'data' => array_map(static fn(array $r): float => round((float) $r['total'], 2), $monthCategories)]],
];

$monthTitle = monthNameLocal((int) $monthStart->format('n')) . ' ' . $monthStart->format('Y');
$selfUrl = static fn(string $month): string => 'analytics.php?month=' . rawurlencode($month);

$pageTitle = t('Analytics');
$needsCharts = true;
$pageSubtitle = t('Where your money went, month by month');
require_once __DIR__ . '/../includes/header.php';
?>
<div class="analytics-month-bar card">
    <a class="button secondary icon-button" href="<?= e($selfUrl($previousMonth)); ?>" aria-label="<?= e(t('Previous month')); ?>">
        <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M15 6l-6 6 6 6"/></svg>
    </a>
    <div class="analytics-month-title">
        <span class="muted"><?= $isCurrentMonth ? t('This month') : t('Month'); ?></span>
        <strong><?= e($monthTitle); ?></strong>
    </div>
    <?php if ($hasNextMonth): ?>
        <a class="button secondary icon-button" href="<?= e($selfUrl($nextMonth)); ?>" aria-label="<?= e(t('Next month')); ?>">
            <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M9 6l6 6-6 6"/></svg>
        </a>
    <?php else: ?>
        <span class="button secondary icon-button is-disabled" aria-hidden="true">
            <svg viewBox="0 0 24 24"><path d="M9 6l6 6-6 6"/></svg>
        </span>
    <?php endif; ?>
</div>

<div class="analytics-tiles">
    <section class="card analytics-tile">
        <p class="muted"><?= e(t('Spent')); ?></p>
        <p class="analytics-tile-value"><?= e(formatCurrency($selectedTotals['spent'])); ?></p>
        <?php if ($changePercent !== null): ?>
            <p class="analytics-change <?= $changePercent > 0 ? 'is-up' : 'is-down'; ?>">
                <?= $changePercent > 0 ? '▲' : '▼'; ?> <?= e(t('{p}% vs {month}', ['p' => number_format(abs($changePercent), 0), 'month' => monthNameLocal((int) $monthStart->modify('-1 month')->format('n'), true)])); ?>
            </p>
        <?php else: ?>
            <p class="analytics-change muted"><?= e(t('No spending last month')); ?></p>
        <?php endif; ?>
    </section>
    <section class="card analytics-tile">
        <p class="muted"><?= e(t('Income')); ?></p>
        <p class="analytics-tile-value"><?= e(formatCurrency($selectedTotals['income'])); ?></p>
        <p class="analytics-change muted"><?= e(t('Left: {amount}', ['amount' => formatCurrency($selectedTotals['income'] - $selectedTotals['spent'])])); ?></p>
    </section>
    <section class="card analytics-tile">
        <p class="muted"><?= e(t('Daily average')); ?></p>
        <p class="analytics-tile-value"><?= e(formatCurrency($dailyAverage)); ?></p>
        <p class="analytics-change muted"><?= e(tn($daysCounted, 'Over {n} day', 'Over {n} days')); ?></p>
    </section>
    <section class="card analytics-tile">
        <p class="muted"><?= e(t('Top category')); ?></p>
        <p class="analytics-tile-value analytics-tile-text"><?= e($monthCategories ? categoryLabel((string) $monthCategories[0]['category_name']) : '—'); ?></p>
        <p class="analytics-change muted"><?= $monthCategories ? e(formatCurrency((float) $monthCategories[0]['total'])) : t('Nothing spent yet'); ?></p>
    </section>
</div>

<div class="analytics-grid section-gap">
    <section class="card chart-card analytics-categories">
        <div class="section-header">
            <div>
                <h2><?= e(t('By category')); ?></h2>
                <p class="muted"><?= e($monthTitle); ?></p>
            </div>
        </div>
        <?php if ($monthCategories): ?>
            <div class="analytics-doughnut">
                <canvas data-chart-config='<?= e(json_encode($doughnutConfig, JSON_THROW_ON_ERROR)); ?>' aria-label="<?= e(t('Spending by category')); ?>"></canvas>
            </div>
            <ul class="category-rank">
                <?php foreach ($monthCategories as $index => $row):
                    $share = $selectedTotals['spent'] > 0 ? ((float) $row['total'] / $selectedTotals['spent']) * 100 : 0; ?>
                    <li>
                        <span class="category-rank-dot" data-palette-index="<?= (int) $index; ?>"></span>
                        <span class="category-rank-name"><?= e(categoryLabel((string) $row['category_name'])); ?></span>
                        <span class="category-rank-bar"><span style="width: <?= e(number_format($share, 1, '.', '')); ?>%" data-palette-index="<?= (int) $index; ?>"></span></span>
                        <span class="category-rank-share"><?= e(number_format($share, 0)); ?>%</span>
                        <span class="category-rank-amount"><?= e(formatCurrency((float) $row['total'])); ?></span>
                    </li>
                <?php endforeach; ?>
            </ul>
        <?php else: ?>
            <p class="muted empty-chart"><?= e(t('No spending in {month}.', ['month' => $monthTitle])); ?></p>
        <?php endif; ?>
    </section>

    <section class="card chart-card">
        <div class="section-header">
            <div>
                <h2><?= e(t('Income vs spending')); ?></h2>
                <p class="muted"><?= e(t('Six months to {month}', ['month' => monthNameLocal((int) $monthStart->format('n'), true) . ' ' . $monthStart->format('Y')])); ?></p>
            </div>
        </div>
        <?php if ($hasRangeData): ?>
            <div class="analytics-chart-box">
                <canvas data-chart-config='<?= e(json_encode($trendConfig, JSON_THROW_ON_ERROR)); ?>' aria-label="<?= e(t('Income and spending by month')); ?>"></canvas>
            </div>
        <?php else: ?>
            <p class="muted empty-chart"><?= e(t('No data for these months yet.')); ?></p>
        <?php endif; ?>
    </section>

    <section class="card chart-card analytics-wide">
        <div class="section-header">
            <div>
                <h2><?= e(t('Categories by month')); ?></h2>
                <p class="muted"><?= e(t('Your top {n} categories over six months', ['n' => count($topCategories)])); ?></p>
            </div>
        </div>
        <?php if ($stackDatasets): ?>
            <div class="analytics-chart-box is-tall">
                <canvas data-chart-config='<?= e(json_encode($stackConfig, JSON_THROW_ON_ERROR)); ?>' aria-label="<?= e(t('Spending by category for each month')); ?>"></canvas>
            </div>
        <?php else: ?>
            <p class="muted empty-chart"><?= e(t('No spending in these months yet.')); ?></p>
        <?php endif; ?>
    </section>
</div>
<?php require_once __DIR__ . '/../includes/footer.php'; ?>
