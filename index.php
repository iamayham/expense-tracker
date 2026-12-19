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
$upcomingBills = listBillsForUser(currentUserId(), 'upcoming', 3);
$billsSummary = billsSummaryForUser(currentUserId());
$insights = buildMonthlyInsights(currentUserId());
$categoryBudgets = array_values(array_filter(listCategoryBudgets(currentUserId()), static fn (array $row): bool => $row['budget'] !== null));
usort($categoryBudgets, static fn (array $a, array $b): int => $b['percent'] <=> $a['percent']);
$showWelcome = shouldShowWelcome(currentUserId());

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
    <div class="dash-hero-actions">
        <a class="dash-hero-button is-primary" href="<?= e(url('?add=1')); ?>" data-open-quick-add-modal>
            <span aria-hidden="true">+</span> <?= e(t('Add expense')); ?>
        </a>
        <a class="dash-hero-button" href="<?= e(url('pages/income.php#income-form')); ?>">
            <span aria-hidden="true">+</span> <?= e(t('Add income')); ?>
        </a>
    </div>
</section>

<?php if ($insights): ?>
<section class="card insights-card" aria-labelledby="insights-title">
    <div class="insights-head">
        <span class="insights-icon" aria-hidden="true">
            <svg viewBox="0 0 24 24" width="20" height="20" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M12 3l1.9 4.6L18.5 9.5l-4.6 1.9L12 16l-1.9-4.6L5.5 9.5l4.6-1.9z"/><path d="M19 15l.8 1.9 1.9.8-1.9.8L19 20.5l-.8-2-1.9-.8 1.9-.8z"/></svg>
        </span>
        <div>
            <h2 id="insights-title"><?= e(t('Smart summary')); ?></h2>
            <p class="muted"><?= e(t('{month} so far, compared with the same days last month', ['month' => monthNameLocal((int) date('n'))])); ?></p>
        </div>
    </div>
    <ul class="insights-list">
        <?php foreach ($insights as $insight): ?>
            <li class="insight is-<?= e($insight['tone']); ?>"><?= e($insight['text']); ?></li>
        <?php endforeach; ?>
    </ul>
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

    <section class="card category-budgets-card">
        <div class="section-header">
            <div>
                <h2><?= e(t('Category budgets')); ?></h2>
                <p class="muted"><?= e(t('This month, for each category')); ?></p>
            </div>
            <a class="text-link" href="<?= e(url('pages/budgets.php')); ?>"><?= $categoryBudgets ? t('Edit') : t('Set budgets'); ?></a>
        </div>
        <?php if ($categoryBudgets): ?>
            <ul class="mini-budget-list">
                <?php foreach (array_slice($categoryBudgets, 0, 4) as $row): ?>
                    <li>
                        <div class="mini-budget-head">
                            <strong><?= e(categoryLabel($row['name'])); ?></strong>
                            <span class="budget-item-note <?= e($row['tone']); ?>"><?= e(formatCurrency($row['spent'])); ?> / <?= e(formatCurrency((float) $row['budget'])); ?></span>
                        </div>
                        <div class="budget-bar <?= e($row['tone']); ?>" role="progressbar" aria-valuemin="0" aria-valuemax="100" aria-valuenow="<?= e((string) min(100, $row['percent'])); ?>" aria-label="<?= e(categoryLabel($row['name'])); ?>">
                            <span style="width: <?= e((string) min(100, $row['percent'])); ?>%;"></span>
                        </div>
                    </li>
                <?php endforeach; ?>
            </ul>
        <?php else: ?>
            <p class="muted bills-dash-empty"><?= e(t('Set a monthly limit for food, shopping or anything else, and get a warning at 80%.')); ?></p>
        <?php endif; ?>
    </section>

    <section class="card bills-dash-card">
        <div class="section-header">
            <div>
                <h2><?= e(t('Upcoming bills')); ?></h2>
                <p class="muted"><?= $billsSummary['month_count'] > 0 ? e(t('{amount} due in the next 30 days', ['amount' => formatCurrency($billsSummary['month_total'])])) : t('Nothing due in the next 30 days'); ?></p>
                <?php if ($billsSummary['overdue_count'] > 0): ?><p class="bill-due is-overdue"><?= e(t('{n} overdue', ['n' => $billsSummary['overdue_count']])); ?> · <?= e(formatCurrency($billsSummary['overdue_total'])); ?></p><?php endif; ?>
            </div>
            <a class="text-link" href="<?= e(url('pages/bills.php')); ?>"><?= $upcomingBills ? t('See all') : t('Add a bill'); ?></a>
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
            <p class="muted bills-dash-empty"><?= e(t('Add rent, a loan payment or a subscription and get a reminder before it is due.')); ?></p>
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
<?php if ($showWelcome): ?>
<div class="welcome-sheet" data-welcome data-welcome-url="<?= e(url('api/welcome.php')); ?>">
    <div class="welcome-card" role="dialog" aria-modal="true" aria-labelledby="welcomeTitle">
        <input type="hidden" name="csrf_token" value="<?= e(csrfToken()); ?>">
        <img class="welcome-logo" src="<?= e(url('assets/icons/app-icon-192.png')); ?>" alt="" width="56" height="56">
        <h2 id="welcomeTitle"><?= e(t('Welcome to ExpenseTracker')); ?></h2>
        <p class="muted"><?= e(t('Three quick steps to get started.')); ?></p>
        <ol class="welcome-steps">
            <li>
                <span class="welcome-num" aria-hidden="true">1</span>
                <div><strong><?= e(t('Add your first expense')); ?></strong><span class="muted"><?= e(t('Coffee, groceries, a bill. Anything you paid.')); ?></span></div>
            </li>
            <li>
                <span class="welcome-num" aria-hidden="true">2</span>
                <div><strong><?= e(t('Add your income')); ?></strong><span class="muted"><?= e(t('Your salary or any money that comes in.')); ?></span></div>
                <a class="text-link" href="<?= e(url('pages/income.php')); ?>" data-welcome-done><?= e(t('Add')); ?></a>
            </li>
            <li>
                <span class="welcome-num" aria-hidden="true">3</span>
                <div><strong><?= e(t('Set a budget')); ?></strong><span class="muted"><?= e(t('A monthly limit for a category, like food.')); ?></span></div>
                <a class="text-link" href="<?= e(url('pages/budgets.php')); ?>" data-welcome-done><?= e(t('Set')); ?></a>
            </li>
        </ol>
        <div class="welcome-actions">
            <button type="button" data-open-quick-add-modal data-welcome-done><?= e(t('Add first expense')); ?></button>
            <button class="button secondary" type="button" data-welcome-done><?= e(t('Skip')); ?></button>
        </div>
    </div>
</div>
<?php endif; ?>
<?php require_once __DIR__ . '/includes/footer.php'; ?>
