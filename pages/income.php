<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/functions.php';

requireLogin();

$userId = currentUserId();
$editingIncome = null;
$errors = [];

if (isset($_GET['edit'])) {
    $editingIncome = getIncomeById($userId, (int) $_GET['edit']);
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verifyCsrf();
    $action = (string) ($_POST['action'] ?? 'save');

    if ($action === 'edit') {
        $editingIncome = getIncomeById($userId, (int) ($_POST['income_id'] ?? 0));

        if (!$editingIncome) {
            setFlash('error', t('Income entry not found.'));
            redirect('pages/income.php');
        }
    } elseif ($action === 'delete') {
        $result = deleteIncomeForUser($userId, (int) ($_POST['income_id'] ?? 0));
        setFlash($result['success'] ? 'success' : 'error', $result['message'] ?? implode(' ', $result['errors'] ?? ['Unable to delete income.']));

        redirect('pages/income.php');
    } elseif ($action === 'stop_recurring' || $action === 'update_recurring') {
        $ruleId = (int) ($_POST['rule_id'] ?? 0);
        $result = $action === 'stop_recurring'
            ? stopRecurringIncomeForUser($userId, $ruleId)
            : updateRecurringIncomeForUser($userId, $ruleId, $_POST);
        setFlash($result['success'] ? 'success' : 'error', $result['message'] ?? implode(' ', $result['errors'] ?? []));

        redirect('pages/income.php');
    } elseif ($action === 'save') {
        $incomeId = (int) ($_POST['income_id'] ?? 0);
        $result = saveIncomeForUser($userId, $_POST, $incomeId);

        if ($result['success']) {
            setFlash('success', $result['message'] ?? t('Income saved successfully.'));
            redirect('pages/income.php');
        }

        $errors = $result['errors'] ?? [];
        $editingIncome = array_merge(['id' => $incomeId], $result['data'] ?? []);
    }
}

$filterFrom = (string) ($_GET['from_date'] ?? '');
$filterTo = (string) ($_GET['to_date'] ?? '');
$incomeEntries = listIncomeForUser($userId, [
    'from_date' => $filterFrom,
    'to_date' => $filterTo,
]);
$incomeSummary = getIncomeSummaryForUser($userId);
$recurringIncome = listRecurringIncomeForUser($userId);
$activeRuleIds = array_map(static fn (array $rule): int => (int) $rule['id'], $recurringIncome);
$editingRule = $editingIncome ? getRecurringIncomeForUser($userId, (int) ($editingIncome['recurring_id'] ?? 0)) : null;
$editingRuleActive = $editingRule && (int) $editingRule['active'] === 1;
$currentMonthLabel = monthNameLocal((int) date('n'));
$latestIncomeLabel = !empty($incomeSummary['latest_income_date'])
    ? formatDate((string) $incomeSummary['latest_income_date'])
    : t('No income yet');

$pageTitle = t('Income');
$pageSubtitle = t('Record salary, side income, and other money coming in');
$pageActions = '<div class="topbar-action-group">'
    . '<a class="button button-lg" href="#income-form">' . e(t('Add Income')) . '</a>'
    . '</div>';
require_once __DIR__ . '/../includes/header.php';
?>
<?php if ($errors): ?>
    <div class="alert alert-error"><?= e(implode(' ', $errors)); ?></div>
<?php endif; ?>

<div class="grid grid-3 metrics-grid">
    <section class="card metric-card expense-summary-card">
        <div class="metric-icon">T</div>
        <div>
            <p class="muted"><?= e(t('Total Income')); ?></p>
            <p class="metric"><?= e(formatCurrency((float) $incomeSummary['total_income'])); ?></p>
            <p class="muted"><?= e(t('All income recorded')); ?></p>
        </div>
    </section>
    <section class="card metric-card expense-summary-card">
        <div class="metric-icon">M</div>
        <div>
            <p class="muted"><?= e($currentMonthLabel); ?></p>
            <p class="metric"><?= e(formatCurrency((float) $incomeSummary['monthly_income'])); ?></p>
            <p class="muted"><?= e(t('Current month income')); ?></p>
        </div>
    </section>
    <section class="card metric-card expense-summary-card">
        <div class="metric-icon">L</div>
        <div>
            <p class="muted"><?= e(t('Latest Income')); ?></p>
            <p class="metric" style="font-size: 1.3rem;"><?= e($latestIncomeLabel); ?></p>
            <p class="muted"><?= e(t('Most recent entry date')); ?></p>
        </div>
    </section>
</div>

<div class="expenses-layout section-gap">
    <section class="card expense-form-card">
        <div id="income-form"></div>
        <div class="card-header-block">
            <h2><?= $editingIncome ? t('Edit Income') : t('Add Income'); ?></h2>
            <p class="muted"><?= e(t('Capture money coming in so your balance stays accurate.')); ?></p>
        </div>
        <?php if ($editingIncome): ?>
            <script>
                window.location.hash = 'income-form';
            </script>
        <?php endif; ?>
        <form method="post">
            <input type="hidden" name="csrf_token" value="<?= e(csrfToken()); ?>">
            <input type="hidden" name="action" value="save">
            <input type="hidden" name="income_id" value="<?= e((string) ($editingIncome['id'] ?? '0')); ?>">
            <div class="form-grid">
                <div class="field full">
                    <label for="title"><?= e(t('Title')); ?></label>
                    <input id="title" type="text" name="title" value="<?= e($editingIncome['title'] ?? ''); ?>" required>
                </div>
                <div class="field">
                    <label for="source"><?= e(t('Source')); ?></label>
                    <input id="source" type="text" name="source" value="<?= e($editingIncome['source'] ?? ''); ?>" placeholder="<?= e(t('Employer, client, refund...')); ?>">
                </div>
                <div class="field">
                    <label for="amount"><?= e(t('Amount')); ?></label>
                    <input id="amount" type="number" step="0.01" min="0.01" name="amount" value="<?= e((string) ($editingIncome['amount'] ?? '')); ?>" required>
                </div>
                <div class="field">
                    <label for="income_date"><?= e(t('Date')); ?></label>
                    <input id="income_date" type="date" name="income_date" value="<?= e($editingIncome['income_date'] ?? date('Y-m-d')); ?>" required>
                </div>
                <?php if ($editingRuleActive): ?>
                    <label class="field full bill-repeat">
                        <input type="checkbox" name="apply_to_coming" value="1" <?= !empty($editingIncome['apply_to_coming']) ? 'checked' : ''; ?>>
                        <span><strong><?= e(t('Use this amount for the coming months too')); ?></strong><small class="muted"><?= e(t('This entry repeats every month. Leave this off to change only this month.')); ?></small></span>
                    </label>
                <?php else: ?>
                    <label class="field full bill-repeat">
                        <input type="checkbox" name="repeat_monthly" value="1" <?= !empty($editingIncome['repeat_monthly']) ? 'checked' : ''; ?>>
                        <span><strong><?= e(t('Repeats every month [income]')); ?></strong><small class="muted"><?= e(t('For a salary or other fixed income. It is added on the same day each month, and you can still add extra income.')); ?></small></span>
                    </label>
                <?php endif; ?>
            </div>
            <div class="actions" style="margin-top: 1rem;">
                <button class="button-lg" type="submit" data-loading-button data-loading-text="<?= e($editingIncome ? t('Updating...') : t('Adding...')); ?>"><?= $editingIncome ? t('Update Income') : t('Add Income'); ?></button>
                <?php if ($editingIncome): ?>
                    <a class="button secondary" href="<?= e(url('pages/income.php')); ?>"><?= e(t('Cancel')); ?></a>
                <?php endif; ?>
            </div>
        </form>
    </section>

    <section class="card filter-card">
        <div class="card-header-block">
            <h2><?= e(t('Filter Income')); ?></h2>
            <p class="muted"><?= e(t('Focus on a specific date range')); ?></p>
        </div>
        <form method="get">
            <div class="form-grid">
                <div class="field">
                    <label for="from_date"><?= e(t('From')); ?></label>
                    <input id="from_date" type="date" name="from_date" value="<?= e($filterFrom); ?>">
                </div>
                <div class="field">
                    <label for="to_date"><?= e(t('To')); ?></label>
                    <input id="to_date" type="date" name="to_date" value="<?= e($filterTo); ?>">
                </div>
            </div>
            <div class="actions filter-actions" style="margin-top: 1rem;">
                <button type="submit" data-loading-button data-loading-text="<?= e(t('Applying...')); ?>"><?= e(t('Apply Filters')); ?></button>
                <a class="button secondary" href="<?= e(url('pages/income.php')); ?>"><?= e(t('Reset')); ?></a>
            </div>
        </form>
    </section>
</div>

<?php if ($recurringIncome): ?>
<section class="card section-gap recurring-income-card">
    <div class="card-header-block">
        <h2><?= e(t('Monthly income')); ?></h2>
        <p class="muted"><?= e(t('Added for you on the same day every month.')); ?></p>
    </div>
    <ul class="tx-list recurring-list">
        <?php foreach ($recurringIncome as $rule): ?>
            <li class="tx-row recurring-row">
                <span class="tx-avatar bill-avatar is-later" aria-hidden="true"><?= e((string) (int) $rule['day_of_month']); ?></span>
                <div class="tx-main">
                    <strong><?= e((string) $rule['title']); ?></strong>
                    <small class="bill-due"><?= e(t('Next on {date}', ['date' => formatDate((string) $rule['next_date'])])); ?></small>
                </div>
                <span class="tx-amount amount-positive"><?= e(formatCurrency((float) $rule['amount'])); ?></span>
                <details class="recurring-edit">
                    <summary class="button secondary button-sm"><?= e(t('Edit')); ?></summary>
                    <form method="post" class="recurring-edit-form">
                        <input type="hidden" name="csrf_token" value="<?= e(csrfToken()); ?>">
                        <input type="hidden" name="action" value="update_recurring">
                        <input type="hidden" name="rule_id" value="<?= e((string) $rule['id']); ?>">
                        <div class="form-grid">
                            <div class="field">
                                <label for="rule-title-<?= (int) $rule['id']; ?>"><?= e(t('Title')); ?></label>
                                <input id="rule-title-<?= (int) $rule['id']; ?>" type="text" name="title" value="<?= e((string) $rule['title']); ?>" required>
                            </div>
                            <div class="field">
                                <label for="rule-amount-<?= (int) $rule['id']; ?>"><?= e(t('Amount for coming months')); ?></label>
                                <input id="rule-amount-<?= (int) $rule['id']; ?>" type="number" step="0.01" min="0.01" name="amount" value="<?= e((string) $rule['amount']); ?>" required>
                            </div>
                            <input type="hidden" name="source" value="<?= e((string) ($rule['source'] ?? '')); ?>">
                        </div>
                        <div class="actions">
                            <button type="submit" class="button-sm" data-loading-button data-loading-text="<?= e(t('Saving...')); ?>"><?= e(t('Save changes')); ?></button>
                        </div>
                    </form>
                    <form method="post" class="recurring-stop-form" onsubmit="return confirm(<?= e(json_encode(t('Stop adding this income every month? Entries already added stay.'), JSON_UNESCAPED_UNICODE)); ?>);">
                        <input type="hidden" name="csrf_token" value="<?= e(csrfToken()); ?>">
                        <input type="hidden" name="action" value="stop_recurring">
                        <input type="hidden" name="rule_id" value="<?= e((string) $rule['id']); ?>">
                        <button type="submit" class="danger button-sm"><?= e(t('Stop repeating')); ?></button>
                    </form>
                </details>
            </li>
        <?php endforeach; ?>
    </ul>
</section>
<?php endif; ?>

<section class="card section-gap table-card">
    <div class="card-header-block">
        <h2><?= e(t('Income History')); ?></h2>
        <p class="muted"><?= e(t('Every income entry in one place.')); ?></p>
    </div>
    <div class="table-wrap">
        <table>
            <thead>
            <tr>
                <th><?= e(t('Title')); ?></th>
                <th><?= e(t('Source')); ?></th>
                <th><?= e(t('Date')); ?></th>
                <th><?= e(t('Amount')); ?></th>
                <th><?= e(t('Actions')); ?></th>
            </tr>
            </thead>
            <tbody>
            <?php if ($incomeEntries): ?>
                <?php foreach ($incomeEntries as $income): ?>
                    <tr>
                        <td data-label="Title"><strong><?= e($income['title']); ?></strong><?php if (in_array((int) ($income['recurring_id'] ?? 0), $activeRuleIds, true)): ?> <span class="badge repeat-badge"><?= e(t('Monthly')); ?></span><?php endif; ?></td>
                        <td data-label="Source"><?= e($income['source'] ?: t('Direct')); ?></td>
                        <td data-label="Date"><?= e(formatDate((string) $income['income_date'])); ?></td>
                        <td data-label="Amount" class="amount-positive"><?= e(formatCurrency((float) $income['amount'])); ?></td>
                        <td data-label="Actions">
                            <div class="table-actions-inline">
                                <form method="post" class="inline-form">
                                    <input type="hidden" name="csrf_token" value="<?= e(csrfToken()); ?>">
                                    <input type="hidden" name="action" value="edit">
                                    <input type="hidden" name="income_id" value="<?= e((string) $income['id']); ?>">
                                    <button class="button secondary" type="submit" data-loading-button data-loading-text="<?= e(t('Loading...')); ?>"><?= e(t('Edit')); ?></button>
                                </form>
                                <form method="post" class="inline-form">
                                    <input type="hidden" name="csrf_token" value="<?= e(csrfToken()); ?>">
                                    <input type="hidden" name="action" value="delete">
                                    <input type="hidden" name="income_id" value="<?= e((string) $income['id']); ?>">
                                    <button class="danger" type="submit" data-loading-button data-loading-text="<?= e(t('Deleting...')); ?>"><?= e(t('Delete')); ?></button>
                                </form>
                            </div>
                        </td>
                    </tr>
                <?php endforeach; ?>
            <?php else: ?>
                <tr>
                    <td colspan="5" class="muted" data-label="Info"><?= e(t('No income found for the selected filters.')); ?></td>
                </tr>
            <?php endif; ?>
            </tbody>
        </table>
    </div>
</section>
<?php require_once __DIR__ . '/../includes/footer.php'; ?>
