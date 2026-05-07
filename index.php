<?php
declare(strict_types=1);

require_once __DIR__ . '/includes/functions.php';

requireLogin();

$summary = getDashboardSummary(currentUserId());
$incomeSummary = getIncomeSummaryForUser(currentUserId());
$monthlyIncome = (float) ($incomeSummary['monthly_income'] ?? 0);
$monthlyExpenses = (float) ($summary['monthly_total'] ?? 0);
$budgetProgress = $monthlyIncome > 0 ? min(100, ($monthlyExpenses / $monthlyIncome) * 100) : 0;
$isNegativeBalance = (float) $summary['total_balance'] < 0;

$pageTitle = 'Dashboard';
$pageSubtitle = 'A compact view of your month.';
$pageActions = '<div class="topbar-action-group">'
    . '<a class="button button-lg secondary dashboard-cta" href="' . e(url('pages/income.php#income-form')) . '">Add Income</a>'
    . '<a class="button button-lg dashboard-cta" href="' . e(url('pages/expenses.php#expense-form')) . '">Add Expense</a>'
    . '</div>';
require_once __DIR__ . '/includes/header.php';
?>
<section class="hero-card card compact-balance-card">
    <div>
        <span class="eyebrow">Financial Overview</span>
        <h2><?= e(formatCurrency($summary['total_balance'])); ?></h2>
        <p class="muted">Track your monthly balance, budget progress, and latest transactions in one view.</p>
    </div>
</section>

<div class="grid grid-3 metrics-grid quick-stats-grid">
    <section class="card metric-card">
        <div class="metric-icon" aria-hidden="true">
            <svg viewBox="0 0 24 24" fill="none">
                <path d="M4 7.5A2.5 2.5 0 0 1 6.5 5H16a3 3 0 0 1 0 6H6.5A2.5 2.5 0 0 0 4 13.5m0-6v9A2.5 2.5 0 0 0 6.5 19H18a2 2 0 1 0 0-4h-1.5" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"/>
            </svg>
        </div>
        <div>
            <p class="muted">Total Balance</p>
            <p
                class="metric metric-compact <?= $isNegativeBalance ? 'negative-balance' : ''; ?>"
                style="<?= $isNegativeBalance ? 'color:#e53935;' : ''; ?>"
            ><?= e(formatCurrency($summary['total_balance'])); ?></p>
            <p class="muted">
                <?= $isNegativeBalance ? '&#9888; Over budget' : 'Updated from income and paid expenses'; ?>
            </p>
        </div>
    </section>
    <section class="card metric-card">
        <div class="metric-icon" aria-hidden="true">
            <svg viewBox="0 0 24 24" fill="none">
                <path d="M5 18.5V10m5 8.5V5.5m5 13V13m5 5.5V8.5" stroke="currentColor" stroke-width="1.8" stroke-linecap="round"/>
            </svg>
        </div>
        <div>
            <p class="muted">Monthly Expenses</p>
            <p class="metric metric-compact"><?= e(formatCurrency($summary['monthly_total'])); ?></p>
            <p class="muted">Current month activity</p>
        </div>
    </section>
    <section class="card metric-card">
        <div class="metric-icon" aria-hidden="true">
            <svg viewBox="0 0 24 24" fill="none">
                <path d="M12 7v5l3 2m6-2a9 9 0 1 1-18 0 9 9 0 0 1 18 0Z" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"/>
            </svg>
        </div>
        <div>
            <p class="muted">Upcoming Deductions</p>
            <p class="metric metric-compact"><?= e(formatCurrency($summary['upcoming_deductions_total'])); ?></p>
            <p class="muted"><?= e((string) $summary['upcoming_deductions_count']); ?> pending item(s)</p>
        </div>
    </section>
</div>

<div class="grid grid-2 section-gap">
    <section class="card">
        <div class="section-header">
            <div>
                <h2>Budget Progress</h2>
                <p class="muted">Current month expenses vs income</p>
            </div>
        </div>
        <p class="metric metric-compact"><?= e(number_format($budgetProgress, 1)); ?>%</p>
        <div style="height:10px;background:#e2e8f0;border-radius:999px;overflow:hidden;">
            <div style="height:100%;width:<?= e((string) $budgetProgress); ?>%;background:linear-gradient(135deg,#22c55e,#16a34a);"></div>
        </div>
        <p class="muted" style="margin-top:0.7rem;">
            Income: <?= e(formatCurrency($monthlyIncome)); ?> | Expenses: <?= e(formatCurrency($monthlyExpenses)); ?>
        </p>
    </section>

    <section class="card recent-card">
        <div class="section-header">
            <div>
                <h2>Recent Transactions</h2>
                <p class="muted">Latest 3 recorded expenses</p>
            </div>
            <a class="button secondary button-sm" href="<?= e(url('pages/expenses.php')); ?>">See all</a>
        </div>

        <div class="table-wrap">
            <table>
                <thead>
                <tr>
                    <th>Title</th>
                    <th>Category</th>
                    <th>Date</th>
                    <th>Amount</th>
                </tr>
                </thead>
                <tbody>
                <?php if ($summary['recent_transactions']): ?>
                    <?php foreach (array_slice($summary['recent_transactions'], 0, 3) as $transaction): ?>
                        <tr>
                            <td data-label="Title"><?= e($transaction['title']); ?></td>
                            <td data-label="Category"><?= e($transaction['category_name'] ?? 'Uncategorized'); ?></td>
                            <td data-label="Date"><?= e(formatDate($transaction['expense_date'])); ?></td>
                            <td data-label="Amount"><?= e(formatCurrency((float) $transaction['amount'])); ?></td>
                        </tr>
                    <?php endforeach; ?>
                <?php else: ?>
                    <tr>
                        <td colspan="4" class="muted">No expenses recorded yet.</td>
                    </tr>
                <?php endif; ?>
                </tbody>
            </table>
        </div>
    </section>
</div>
<?php require_once __DIR__ . '/includes/footer.php'; ?>
