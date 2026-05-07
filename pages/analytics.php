<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/functions.php';

requireLogin();

$summary = getDashboardSummary(currentUserId());
$incomeSummary = getIncomeSummaryForUser(currentUserId());
$chartLabels = array_column($summary['chart_data'], 'month_name');
$chartValues = array_map(static fn(array $row): float => (float) $row['total'], $summary['chart_data']);
$pieLabels = array_map(static fn(array $row): string => (string) ($row['category_name'] ?? 'Other'), $summary['category_breakdown']);
$pieValues = array_map(static fn(array $row): float => (float) $row['total'], $summary['category_breakdown']);

$monthlyIncome = (float) ($incomeSummary['monthly_income'] ?? 0);
$monthlyExpenses = (float) ($summary['monthly_total'] ?? 0);
$weeklyAverage = $monthlyExpenses / 4;
$monthlyNet = $monthlyIncome - $monthlyExpenses;

$pageTitle = 'Analytics';
$pageSubtitle = 'Weekly and monthly spending intelligence';
require_once __DIR__ . '/../includes/header.php';
?>
<div class="grid grid-3 metrics-grid">
    <section class="card metric-card">
        <div class="metric-icon">W</div>
        <div>
            <p class="muted">Weekly Avg Spend</p>
            <p class="metric"><?= e(formatCurrency($weeklyAverage)); ?></p>
        </div>
    </section>
    <section class="card metric-card">
        <div class="metric-icon">M</div>
        <div>
            <p class="muted">Monthly Spend</p>
            <p class="metric"><?= e(formatCurrency($monthlyExpenses)); ?></p>
        </div>
    </section>
    <section class="card metric-card">
        <div class="metric-icon">N</div>
        <div>
            <p class="muted">Monthly Net</p>
            <p class="metric <?= $monthlyNet < 0 ? 'negative-balance' : ''; ?>"><?= e(formatCurrency($monthlyNet)); ?></p>
        </div>
    </section>
</div>

<div class="grid grid-2 section-gap">
    <section class="card chart-card">
        <div class="section-header">
            <div>
                <h2>Spending Categories</h2>
                <p class="muted">Distribution by category</p>
            </div>
        </div>
        <?php if ($pieValues): ?>
            <canvas
                data-chart-type="pie"
                data-labels='<?= e(json_encode($pieLabels, JSON_THROW_ON_ERROR)); ?>'
                data-values='<?= e(json_encode($pieValues, JSON_THROW_ON_ERROR)); ?>'
            ></canvas>
        <?php else: ?>
            <p class="muted">No category data yet.</p>
        <?php endif; ?>
    </section>
    <section class="card chart-card">
        <div class="section-header">
            <div>
                <h2>Monthly Trend</h2>
                <p class="muted">Last six months</p>
            </div>
        </div>
        <?php if ($chartValues): ?>
            <canvas
                data-chart-type="line"
                data-labels='<?= e(json_encode($chartLabels, JSON_THROW_ON_ERROR)); ?>'
                data-values='<?= e(json_encode($chartValues, JSON_THROW_ON_ERROR)); ?>'
            ></canvas>
        <?php else: ?>
            <p class="muted">No trend data yet.</p>
        <?php endif; ?>
    </section>
</div>
<?php require_once __DIR__ . '/../includes/footer.php'; ?>
