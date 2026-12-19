<?php
declare(strict_types=1);

require_once __DIR__ . '/includes/functions.php';

requireLogin();

$userId = currentUserId();
if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST' && ($_POST['action'] ?? '') === 'dismiss_welcome') {
    verifyCsrf();
    db()->prepare('UPDATE users SET welcome_dismissed = 1 WHERE id = ?')->execute([$userId]);
    redirect('index.php');
}
$guide = db()->prepare('SELECT welcome_dismissed,
    EXISTS (SELECT 1 FROM expenses WHERE user_id = users.id) AS has_expense,
    EXISTS (SELECT 1 FROM income WHERE user_id = users.id) AS has_income
    FROM users WHERE id = ?');
$guide->execute([$userId]);
$guideState = $guide->fetch() ?: ['welcome_dismissed' => 1, 'has_expense' => 0, 'has_income' => 0];
$showGuide = !isDemoUser() && !$guideState['welcome_dismissed'] && (!$guideState['has_expense'] || !$guideState['has_income']);

$summary = getDashboardSummary($userId);
$incomeSummary = getIncomeSummaryForUser(currentUserId());
$monthlyIncome = (float) ($incomeSummary['monthly_income'] ?? 0);
$monthlyExpenses = (float) ($summary['monthly_total'] ?? 0);
$budgetProgress = $monthlyIncome > 0 ? min(100, ($monthlyExpenses / $monthlyIncome) * 100) : 0;
$isNegativeBalance = (float) $summary['total_balance'] < 0;
$billOverview = dashboardBillsForUser($userId);
$upcomingBills = $billOverview['upcoming'];

$pageTitle = t('Dashboard');
$pageSubtitle = t('Here is how your month looks.');
$pageActions = '';
require_once __DIR__ . '/includes/header.php';
?>
<?php
$leftToSpend = $monthlyIncome - $monthlyExpenses;
$budgetTone = $budgetProgress >= 90 ? 'is-danger' : ($budgetProgress >= 70 ? 'is-warning' : 'is-good');
$recentTransactions = array_slice($summary['recent_transactions'], 0, 5);
?>
<section class="dash-hero">
    <div class="dash-hero-main">
        <p class="dash-hero-label"><?= e(t('Total balance')); ?></p>
        <p class="dash-hero-amount <?= $isNegativeBalance ? 'is-negative' : ''; ?>"><?= e(formatCurrency($summary['total_balance'])); ?></p>
        <p class="dash-hero-note"><?= $isNegativeBalance ? t('Your paid expenses are higher than your income.') : t('Income minus paid expenses.'); ?></p>
    </div>
    <div class="dash-hero-actions" style="display:grid;grid-template-columns:repeat(3,minmax(0,1fr));gap:.375rem;width:100%;max-width:23rem">
        <a class="dash-hero-button is-primary" style="box-sizing:border-box;min-width:0;min-height:44px;padding:3px 4px;border-radius:9px;justify-content:center;text-align:center;white-space:normal;font-size:.8125rem;line-height:1.18;text-decoration:none" aria-describedby="dash-expense-help" href="<?= e(url('?add=1')); ?>" data-open-quick-add-modal>
            <?= e(t('Add expense')); ?>
        </a>
        <a class="dash-hero-button" style="box-sizing:border-box;min-width:0;min-height:44px;padding:3px 4px;border-radius:9px;justify-content:center;text-align:center;white-space:normal;font-size:.8125rem;line-height:1.18;text-decoration:none" aria-describedby="dash-bill-help" href="<?= e(url('pages/bills.php#bill-form')); ?>">
            <?= e(t('Add bill')); ?>
        </a>
        <a class="dash-hero-button" style="box-sizing:border-box;min-width:0;min-height:44px;padding:3px 4px;border-radius:9px;justify-content:center;text-align:center;white-space:normal;font-size:.8125rem;line-height:1.18;text-decoration:none" href="<?= e(url('pages/income.php#income-form')); ?>">
            <?= e(t('Add income')); ?>
        </a>
        <span id="dash-expense-help" hidden><?= e(t('Already paid')); ?></span>
        <span id="dash-bill-help" hidden><?= e(t('Still to pay')); ?></span>
    </div>
</section>

<?php if ($showGuide): ?>
<section class="card first-steps" aria-labelledby="first-steps-title">
    <div class="section-header">
        <div>
            <h2 id="first-steps-title"><?= e(t('Get started')); ?></h2>
            <p class="muted"><?= e(t('Add your first expense and income to see how your balance works.')); ?></p>
        </div>
        <form method="post">
            <input type="hidden" name="csrf_token" value="<?= e(csrfToken()); ?>">
            <input type="hidden" name="action" value="dismiss_welcome">
            <button type="submit" class="button button-sm secondary"><?= e(t('Skip for now')); ?></button>
        </form>
    </div>
    <ol>
        <li><?= e(t('Open your dashboard')); ?> <span class="muted">✓</span></li>
        <li><?php if ($guideState['has_expense']): ?><?= e(t('Add your first expense')); ?> ✓<?php else: ?>
            <a href="<?= e(url('pages/add.php')); ?>" data-open-quick-add-modal><?= e(t('Add your first expense')); ?></a><?php endif; ?></li>
        <li><?php if ($guideState['has_income']): ?><?= e(t('Add your first income')); ?> ✓<?php else: ?>
            <a href="<?= e(url('pages/income.php#income-form')); ?>"><?= e(t('Add your first income')); ?></a><?php endif; ?></li>
    </ol>
</section>
<?php endif; ?>

<div class="dash-grid">
    <section class="card budget-card">
        <div class="section-header">
            <div>
                <h2><?= e(t('Monthly budget')); ?></h2>
                <p class="muted"><?= e(t('Spending compared with this month\'s income')); ?></p>
            </div>
            <span class="budget-percent <?= e($budgetTone); ?>"><?= e(number_format($budgetProgress, 0)); ?>%</span>
        </div>
        <div class="budget-bar <?= e($budgetTone); ?>" role="progressbar" aria-valuemin="0" aria-valuemax="100" aria-valuenow="<?= e(number_format($budgetProgress, 0)); ?>">
            <span style="width: <?= e(number_format($budgetProgress, 2, '.', '')); ?>%;"></span>
        </div>
        <dl class="budget-figures">
            <div>
                <dt><?= e(t('Income')); ?></dt>
                <dd><?= e(formatCurrency($monthlyIncome)); ?></dd>
            </div>
            <div>
                <dt><?= e(t('Spent')); ?></dt>
                <dd><?= e(formatCurrency($monthlyExpenses)); ?></dd>
            </div>
            <div>
                <dt><?= $leftToSpend < 0 ? t('Over by') : t('Left'); ?></dt>
                <dd class="<?= $leftToSpend < 0 ? 'is-negative' : 'is-positive'; ?>"><?= e(formatCurrency(abs($leftToSpend))); ?></dd>
            </div>
        </dl>
    </section>

    <section class="card bills-dash-card">
        <div class="section-header">
            <div>
                <h2><?= e(t('Unpaid this month')); ?></h2>
                <?php if ($billOverview['month_count'] > 0): ?>
                    <p><strong><?= e(formatCurrency($billOverview['month_total'])); ?></strong> <span class="muted">· <?= e(tn($billOverview['month_count'], '{n} bill', '{n} bills')); ?></span></p>
                <?php else: ?>
                    <p class="muted"><?= e(t('No unpaid bills due this month.')); ?></p>
                <?php endif; ?>
                <?php if ($billOverview['overdue_count'] > 0): ?>
                    <p class="bill-due is-overdue"><?= e(t('{n} overdue', ['n' => $billOverview['overdue_count']])); ?></p>
                <?php endif; ?>
            </div>
            <a class="text-link" href="<?= e(url('pages/bills.php')); ?>" style="flex:none;white-space:nowrap"><?= e(t('See all')); ?></a>
        </div>
        <?php if ($upcomingBills): ?>
            <h3 class="muted" style="font-size:.875rem"><?= e(t('Upcoming bills')); ?></h3>
            <ul class="tx-list">
                <?php foreach ($upcomingBills as $bill):
                    $tone = billTone((string) $bill['due_date']); ?>
                    <li class="tx-row">
                        <span class="tx-avatar bill-avatar <?= e($tone); ?>" aria-hidden="true"><?= e(date('j', (int) strtotime((string) $bill['due_date']))); ?></span>
                        <div class="tx-main">
                            <a href="<?= e(url(billReminderPath((int) $bill['id'], (string) $bill['due_date']))); ?>"><strong><?= e((string) $bill['title']); ?></strong></a>
                            <small class="bill-due <?= e($tone); ?>"><?= e(billDueLabel((string) $bill['due_date'])); ?></small>
                        </div>
                        <span class="tx-amount"><?= e(formatCurrency((float) $bill['amount'])); ?></span>
                    </li>
                <?php endforeach; ?>
            </ul>
        <?php else: ?>
            <p class="muted bills-dash-empty"><?= e(t('No upcoming bills.')); ?></p>
        <?php endif; ?>
    </section>

    <section class="card recent-list-card">
        <div class="section-header">
            <div>
                <h2><?= e(t('Recent expenses')); ?></h2>
                <p class="muted"><?= e(t('Your latest entries')); ?></p>
            </div>
            <a class="text-link" href="<?= e(url('pages/expenses.php')); ?>"><?= e(t('See all')); ?></a>
        </div>
        <?php if ($recentTransactions): ?>
            <ul class="tx-list">
                <?php foreach ($recentTransactions as $transaction): ?>
                    <?php $categoryName = categoryLabel((string) ($transaction['category_name'] ?? 'Uncategorized')); ?>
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
                <p><?= e(t('No expenses yet.')); ?></p>
                <a class="button button-sm" href="<?= e(url('?add=1')); ?>" data-open-quick-add-modal><?= e(t('Add your first expense')); ?></a>
            </div>
        <?php endif; ?>
    </section>
</div>
<?php require_once __DIR__ . '/includes/footer.php'; ?>
