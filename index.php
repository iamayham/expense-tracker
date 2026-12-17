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
$pageSubtitle = 'Here is how your month looks.';
$pageActions = '';
require_once __DIR__ . '/includes/header.php';
?>
<?php
$leftToSpend = $monthlyIncome - $monthlyExpenses;
$budgetTone = $budgetProgress >= 90 ? 'is-danger' : ($budgetProgress >= 70 ? 'is-warning' : 'is-good');
$recentTransactions = array_slice($summary['recent_transactions'], 0, 5);
$upcomingBills = listBillsForUser(currentUserId(), 'upcoming', 3);
$billsSummary = billsSummaryForUser(currentUserId());
?>
<section class="dash-hero">
    <div class="dash-hero-main">
        <p class="dash-hero-label">Total balance</p>
        <p class="dash-hero-amount <?= $isNegativeBalance ? 'is-negative' : ''; ?>"><?= e(formatCurrency($summary['total_balance'])); ?></p>
        <p class="dash-hero-note"><?= $isNegativeBalance ? 'Your paid expenses are higher than your income.' : 'Income minus paid expenses.'; ?></p>
    </div>
    <div class="dash-hero-actions">
        <a class="dash-hero-button is-primary" href="<?= e(url('pages/expenses.php#expense-form')); ?>">
            <span aria-hidden="true">+</span> Add expense
        </a>
        <a class="dash-hero-button" href="<?= e(url('pages/income.php#income-form')); ?>">
            <span aria-hidden="true">+</span> Add income
        </a>
    </div>
</section>

<div class="dash-stats">
    <section class="card stat-tile">
        <span class="stat-tile-icon is-income" aria-hidden="true"><svg viewBox="0 0 24 24" fill="none"><path d="M12 19V5m0 0-5 5m5-5 5 5" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round"/></svg></span>
        <div>
            <p class="stat-tile-label">Income this month</p>
            <p class="stat-tile-value"><?= e(formatCurrency($monthlyIncome)); ?></p>
        </div>
    </section>
    <section class="card stat-tile">
        <span class="stat-tile-icon is-expense" aria-hidden="true"><svg viewBox="0 0 24 24" fill="none"><path d="M12 5v14m0 0-5-5m5 5 5-5" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round"/></svg></span>
        <div>
            <p class="stat-tile-label">Spent this month</p>
            <p class="stat-tile-value"><?= e(formatCurrency($monthlyExpenses)); ?></p>
        </div>
    </section>
    <section class="card stat-tile">
        <span class="stat-tile-icon is-pending" aria-hidden="true"><svg viewBox="0 0 24 24" fill="none"><circle cx="12" cy="12" r="8" stroke="currentColor" stroke-width="1.8"/><path d="M12 8v4.2l2.6 1.6" stroke="currentColor" stroke-width="1.8" stroke-linecap="round"/></svg></span>
        <div>
            <p class="stat-tile-label">Not paid yet</p>
            <p class="stat-tile-value"><?= e(formatCurrency($summary['upcoming_deductions_total'])); ?></p>
            <p class="stat-tile-note"><?= e((string) $summary['upcoming_deductions_count']); ?> item<?= (int) $summary['upcoming_deductions_count'] === 1 ? '' : 's'; ?></p>
        </div>
    </section>
</div>

<div class="dash-grid">
    <section class="card budget-card">
        <div class="section-header">
            <div>
                <h2>Monthly budget</h2>
                <p class="muted">Spending compared with this month's income</p>
            </div>
            <span class="budget-percent <?= e($budgetTone); ?>"><?= e(number_format($budgetProgress, 0)); ?>%</span>
        </div>
        <div class="budget-bar <?= e($budgetTone); ?>" role="progressbar" aria-valuemin="0" aria-valuemax="100" aria-valuenow="<?= e(number_format($budgetProgress, 0)); ?>">
            <span style="width: <?= e(number_format($budgetProgress, 2, '.', '')); ?>%;"></span>
        </div>
        <dl class="budget-figures">
            <div>
                <dt>Income</dt>
                <dd><?= e(formatCurrency($monthlyIncome)); ?></dd>
            </div>
            <div>
                <dt>Spent</dt>
                <dd><?= e(formatCurrency($monthlyExpenses)); ?></dd>
            </div>
            <div>
                <dt><?= $leftToSpend < 0 ? 'Over by' : 'Left'; ?></dt>
                <dd class="<?= $leftToSpend < 0 ? 'is-negative' : 'is-positive'; ?>"><?= e(formatCurrency(abs($leftToSpend))); ?></dd>
            </div>
        </dl>
    </section>

    <section class="card bills-dash-card">
        <div class="section-header">
            <div>
                <h2>Upcoming bills</h2>
                <p class="muted"><?= $billsSummary['month_count'] > 0 ? e(formatCurrency($billsSummary['month_total'])) . ' due in the next 30 days' : 'Nothing due in the next 30 days'; ?></p>
            </div>
            <a class="text-link" href="<?= e(url('pages/bills.php')); ?>"><?= $upcomingBills ? 'See all' : 'Add a bill'; ?></a>
        </div>
        <?php if ($upcomingBills): ?>
            <ul class="tx-list">
                <?php foreach ($upcomingBills as $bill):
                    $tone = billTone((string) $bill['due_date']); ?>
                    <li class="tx-row">
                        <span class="tx-avatar bill-avatar <?= e($tone); ?>" aria-hidden="true"><?= e(date('j', (int) strtotime((string) $bill['due_date']))); ?></span>
                        <div class="tx-main">
                            <strong><?= e((string) $bill['title']); ?></strong>
                            <small class="bill-due <?= e($tone); ?>"><?= e(billDueLabel((string) $bill['due_date'])); ?></small>
                        </div>
                        <span class="tx-amount"><?= e(formatCurrency((float) $bill['amount'])); ?></span>
                    </li>
                <?php endforeach; ?>
            </ul>
        <?php else: ?>
            <p class="muted bills-dash-empty">Add rent, a loan payment or a subscription and get a reminder before it is due.</p>
        <?php endif; ?>
    </section>

    <section class="card recent-list-card">
        <div class="section-header">
            <div>
                <h2>Recent expenses</h2>
                <p class="muted">Your latest entries</p>
            </div>
            <a class="text-link" href="<?= e(url('pages/expenses.php')); ?>">See all</a>
        </div>
        <?php if ($recentTransactions): ?>
            <ul class="tx-list">
                <?php foreach ($recentTransactions as $transaction): ?>
                    <?php $categoryName = (string) ($transaction['category_name'] ?? 'Uncategorized'); ?>
                    <li class="tx-row">
                        <span class="tx-avatar" aria-hidden="true"><?= e(strtoupper(mb_substr($categoryName, 0, 1))); ?></span>
                        <div class="tx-main">
                            <strong><?= e($transaction['title']); ?></strong>
                            <span><?= e($categoryName); ?> · <?= e(formatDate($transaction['expense_date'])); ?></span>
                        </div>
                        <span class="tx-amount">-<?= e(formatCurrency((float) $transaction['amount'])); ?></span>
                    </li>
                <?php endforeach; ?>
            </ul>
        <?php else: ?>
            <div class="empty-state">
                <p>No expenses yet.</p>
                <a class="button button-sm" href="<?= e(url('pages/expenses.php#expense-form')); ?>">Add your first expense</a>
            </div>
        <?php endif; ?>
    </section>
</div>
<?php require_once __DIR__ . '/includes/footer.php'; ?>
