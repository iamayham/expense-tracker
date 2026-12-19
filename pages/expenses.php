<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/functions.php';

requireLogin();

$userId = currentUserId();
$categories = getUserCategories($userId);
$errors = [];
$filterStatus = $_GET['payment_status'] ?? '';
$filterStatus = in_array($filterStatus, ['paid', 'pending'], true) ? $filterStatus : '';
$statusReturn = 'pages/expenses.php' . ($filterStatus !== '' ? '?payment_status=' . $filterStatus : '');

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verifyCsrf();
    $action = $_POST['action'] ?? 'save';

    if ($action === 'toggle_status') {
        $result = toggleExpenseStatusForUser($userId, (int) ($_POST['expense_id'] ?? 0));
        setFlash($result['success'] ? 'success' : 'error', $result['message'] ?? implode(' ', $result['errors'] ?? ['Unable to update expense.']));

        redirect($statusReturn);
    }

    if ($action === 'delete') {
        $result = deleteExpenseForUser($userId, (int) ($_POST['expense_id'] ?? 0));
        setFlash($result['success'] ? 'success' : 'error', $result['message'] ?? implode(' ', $result['errors'] ?? ['Unable to delete expense.']));

        redirect('pages/expenses.php');
    }

    $expenseId = (int) ($_POST['expense_id'] ?? 0);
    $result = saveExpenseForUser($userId, $_POST, $expenseId, $_FILES);

    if ($result['success']) {
        setFlash('success', $result['message'] ?? t('Expense saved successfully.'));
        redirect('pages/expenses.php');
    }

    $errors = $result['errors'] ?? [];
}

$filterCategory = (int) ($_GET['category_id'] ?? 0);
$filterFrom = $_GET['from_date'] ?? '';
$filterTo = $_GET['to_date'] ?? '';
$filterSearch = trim((string) ($_GET['search'] ?? ''));
$expenses = listExpensesForUser($userId, [
    'payment_status' => $filterStatus,
    'category_id' => $filterCategory,
    'from_date' => $filterFrom,
    'to_date' => $filterTo,
    'search' => $filterSearch,
    'limit' => EXPENSES_BATCH + 1,
]);
$hasMoreExpenses = count($expenses) > EXPENSES_BATCH;
$expenses = array_slice($expenses, 0, EXPENSES_BATCH);
$expenseSummary = getExpenseSummaryForUser($userId);
$currentMonthLabel = monthNameLocal((int) date('n'));

$pageTitle = t('Expenses');
$pageSubtitle = t('Everything you have spent');
$pageActions = '<button class="button button-lg" type="button" data-open-quick-add-modal>' . e(t('Add expense')) . '</button>';
require_once __DIR__ . '/../includes/header.php';
?>
<?php if ($errors): ?>
    <div class="alert alert-error"><?= e(implode(' ', $errors)); ?></div>
<?php endif; ?>

<div
    data-expenses-page
    data-api-url="<?= e(url('api/expenses.php')); ?>"
>
<div class="expenses-filters">
    <section class="card filter-card">
        <form class="expense-status-filters" method="get" action="<?= e(url('pages/expenses.php')); ?>"
              aria-label="<?= e(t('Payment status')); ?>">
            <?php foreach (array_filter([
                'search' => $filterSearch, 'category_id' => $filterCategory,
                'from_date' => $filterFrom, 'to_date' => $filterTo,
            ], static fn ($value): bool => $value !== '' && $value !== 0) as $name => $value): ?>
                <input type="hidden" name="<?= e($name); ?>" value="<?= e((string) $value); ?>">
            <?php endforeach; ?>
            <?php foreach (['' => 'All', 'paid' => 'Paid', 'pending' => 'Not paid'] as $key => $label): ?>
                <?php $selected = (string) $key === $filterStatus; ?>
                <button class="button button-sm expense-filter-button <?= $selected ? '' : 'secondary'; ?>"
                        type="submit" name="payment_status" value="<?= e((string) $key); ?>"
                        aria-pressed="<?= $selected ? 'true' : 'false'; ?>"><?= e(t($label)); ?></button>
            <?php endforeach; ?>
        </form>
        <form id="reset-expense-filters" method="get" action="<?= e(url('pages/expenses.php')); ?>"></form>
        <form method="get" data-expense-filter-form>
            <input type="hidden" name="payment_status" value="<?= e($filterStatus); ?>">
            <div class="form-grid">
                <div class="field full">
                    <label for="search"><?= e(t('Search')); ?></label>
                    <input id="search" type="search" name="search" value="<?= e($filterSearch); ?>" placeholder="<?= e(t('Search by name or category')); ?>">
                </div>
                <div class="field full">
                    <label for="filter_category_id"><?= e(t('Category')); ?></label>
                    <select id="filter_category_id" name="category_id">
                        <option value=""><?= e(t('All categories')); ?></option>
                        <?php foreach ($categories as $category): ?>
                            <option value="<?= e((string) $category['id']); ?>" <?= $filterCategory === (int) $category['id'] ? 'selected' : ''; ?>>
                                <?= e(categoryLabel($category['name'])); ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="field">
                    <label for="from_date"><?= e(t('From')); ?></label>
                    <input id="from_date" type="date" name="from_date" title="YYYY-MM-DD" value="<?= e($filterFrom); ?>">
                </div>
                <div class="field">
                    <label for="to_date"><?= e(t('To')); ?></label>
                    <input id="to_date" type="date" name="to_date" title="YYYY-MM-DD" value="<?= e($filterTo); ?>">
                </div>
            </div>
            <div class="actions" style="margin-top: 1rem;">
                <button type="submit" data-loading-button data-loading-text="<?= e(t('Searching...')); ?>"><?= e(t('Search')); ?></button>
                <button class="button secondary expense-filter-button" type="submit" form="reset-expense-filters"><?= e(t('Reset')); ?></button>
            </div>
        </form>
        <script>
            (() => {
                const card = document.currentScript.closest('.filter-card');
                const statusForm = card.querySelector('.expense-status-filters');
                const searchForm = card.querySelector('[data-expense-filter-form]');
                // Search updates results without reloading, so read its latest values.
                statusForm.addEventListener('formdata', ({ formData }) => {
                    const search = new FormData(searchForm);
                    for (const name of ['search', 'category_id', 'from_date', 'to_date']) {
                        const value = search.get(name);
                        if (value) formData.set(name, value);
                        else formData.delete(name);
                    }
                });
            })();
        </script>
    </section>
</div>

<section class="card section-gap table-card">
    <div class="card-header-block card-header-row">
        <div>
            <h2><?= e(t('All expenses')); ?></h2>
            <p class="muted"><?= e(t('Every transaction in one place.')); ?></p>
        </div>
        <button class="button secondary" type="button" data-open-export-modal><?= e(t('Download')); ?></button>
    </div>
    <div class="table-wrap">
        <table>
            <thead>
            <tr>
                <th><?= e(t('Title')); ?></th>
                <th><?= e(t('Category')); ?></th>
                <th><?= e(t('Date')); ?></th>
                <th><?= e(t('Amount')); ?></th>
            </tr>
            </thead>
            <tbody data-expenses-tbody>
            <?php if ($expenses): ?>
                <?php foreach ($expenses as $expense): ?>
                    <tr>
                        <td data-label="Title">
                            <strong><?= e($expense['title']); ?></strong>
                            <div class="table-meta">
                                <form method="post" class="inline-form" data-expense-toggle-form>
                            <input type="hidden" name="csrf_token" value="<?= e(csrfToken()); ?>">
                            <input type="hidden" name="action" value="toggle_status">
                            <input type="hidden" name="expense_id" value="<?= (int) $expense['id']; ?>">
                            <?php $paid = ($expense['payment_status'] ?? '') === 'paid'; ?>
                            <button type="submit" class="button button-sm secondary expense-status-button <?= $paid ? 'is-paid' : ''; ?>"
                                    data-loading-button
                                    data-loading-text="<?= e(t('Saving...')); ?>"><?= e(t($paid ? 'Mark as unpaid' : 'Mark as paid')); ?></button>
                        </form>
                            </div>
                        </td>
                        <td data-label="Category"><?= e(categoryLabel($expense['category_name'] ?? 'Uncategorized')); ?></td>
                        <td data-label="Date"><?= e(formatDate($expense['expense_date'])); ?></td>
                        <td data-label="Amount" class="<?= ($expense['payment_status'] ?? 'pending') === 'paid' ? 'amount-positive' : 'amount-negative'; ?>">
                            <?= e(formatCurrency((float) $expense['amount'])); ?> <span class="expense-payment-state">· <?= e(t((($expense['payment_status'] ?? '') === 'paid') ? 'Paid' : 'Not paid')); ?></span>
                            <?= expenseExtrasHtml($expense); ?>
                            <div class="table-actions-inline">
                                <button
                                    class="button secondary"
                                    type="button"
                                    data-expense-edit
                                    data-expense-id="<?= e((string) $expense['id']); ?>"
                                    data-expense-title="<?= e($expense['title']); ?>"
                                    <?= expenseEditAttributes($expense); ?>
                                    data-expense-date="<?= e($expense['expense_date']); ?>"
                                    data-expense-category-id="<?= e((string) ($expense['category_id'] ?? '')); ?>"
                                    data-expense-payment-status="<?= e($expense['payment_status'] ?? 'pending'); ?>"
                                ><?= e(t('Edit')); ?></button>
                                <form method="post" class="inline-form" data-expense-delete-form>
                                    <input type="hidden" name="csrf_token" value="<?= e(csrfToken()); ?>">
                                    <input type="hidden" name="action" value="delete">
                                    <input type="hidden" name="expense_id" value="<?= e((string) $expense['id']); ?>">
                                    <button class="danger" type="submit" data-loading-button data-loading-text="<?= e(t('Deleting...')); ?>"><?= e(t('Delete')); ?></button>
                                </form>
                            </div>
                        </td>
                    </tr>
                <?php endforeach; ?>
            <?php else: ?>
                <tr>
                    <td colspan="4" class="muted"><?= e(t('No expenses found for the selected filters.')); ?></td>
                </tr>
            <?php endif; ?>
            </tbody>
        </table>
    </div>
    <div class="expense-mobile-list" data-expense-mobile-list>
        <?php foreach ($expenses as $expense): ?>
            <article class="expense-mobile-card" data-swipe-card>
                <div class="expense-mobile-main">
                    <strong><?= e($expense['title']); ?></strong>
                    <span class="muted"><?= e(categoryLabel($expense['category_name'] ?? 'Uncategorized')); ?> • <?= e(formatDate($expense['expense_date'])); ?></span>
                    <div class="<?= ($expense['payment_status'] ?? 'pending') === 'paid' ? 'amount-positive' : 'amount-negative'; ?>">
                        <?= e(formatCurrency((float) $expense['amount'])); ?> <span class="expense-payment-state">· <?= e(t((($expense['payment_status'] ?? '') === 'paid') ? 'Paid' : 'Not paid')); ?></span>
                    </div>
                    <?= expenseExtrasHtml($expense); ?>
                    <form method="post" class="inline-form" data-expense-toggle-form>
                            <input type="hidden" name="csrf_token" value="<?= e(csrfToken()); ?>">
                            <input type="hidden" name="action" value="toggle_status">
                            <input type="hidden" name="expense_id" value="<?= (int) $expense['id']; ?>">
                            <?php $paid = ($expense['payment_status'] ?? '') === 'paid'; ?>
                            <button type="submit" class="button button-sm secondary expense-status-button <?= $paid ? 'is-paid' : ''; ?>"
                                    data-loading-button
                                    data-loading-text="<?= e(t('Saving...')); ?>"><?= e(t($paid ? 'Mark as unpaid' : 'Mark as paid')); ?></button>
                        </form>
                </div>
                <div class="expense-mobile-actions">
                    <button
                        class="button secondary button-sm"
                        type="button"
                        data-expense-edit
                        data-expense-id="<?= e((string) $expense['id']); ?>"
                        data-expense-title="<?= e($expense['title']); ?>"
                        <?= expenseEditAttributes($expense); ?>
                        data-expense-date="<?= e($expense['expense_date']); ?>"
                        data-expense-category-id="<?= e((string) ($expense['category_id'] ?? '')); ?>"
                        data-expense-payment-status="<?= e($expense['payment_status'] ?? 'pending'); ?>"
                    ><?= e(t('Edit')); ?></button>
                    <form method="post" class="inline-form" data-expense-delete-form>
                        <input type="hidden" name="csrf_token" value="<?= e(csrfToken()); ?>">
                        <input type="hidden" name="action" value="delete">
                        <input type="hidden" name="expense_id" value="<?= e((string) $expense['id']); ?>">
                        <button class="danger button-sm" type="submit" data-loading-button data-loading-text="<?= e(t('Deleting...')); ?>"><?= e(t('Delete')); ?></button>
                    </form>
                </div>
            </article>
        <?php endforeach; ?>
    </div>
    <div class="expenses-more">
        <button class="button secondary" type="button" data-expenses-more data-batch="<?= e((string) EXPENSES_BATCH); ?>" <?= $hasMoreExpenses ? '' : 'hidden'; ?>><?= e(t('Show more')); ?></button>
    </div>
</section>
</div>
<div class="modal-backdrop quick-add-sheet" id="expenseEditModal" hidden>
    <div class="modal-card" role="dialog" aria-modal="true" aria-label="<?= e(t('Edit Expense')); ?>">
        <div class="modal-header">
            <div>
                <h3><?= e(t('Edit Expense')); ?></h3>
                <p class="muted"><?= e(t('Update details without leaving this page.')); ?></p>
            </div>
            <button class="modal-close" type="button" data-modal-close aria-label="<?= e(t('Close')); ?>">&times;</button>
        </div>
        <form method="post" data-expense-edit-form enctype="multipart/form-data">
            <input type="hidden" name="csrf_token" value="<?= e(csrfToken()); ?>">
            <input type="hidden" name="action" value="save">
            <input type="hidden" name="expense_id" value="0" data-edit-expense-id>
            <div class="form-grid">
                <div class="field full">
                    <label for="edit_expense_title"><?= e(t('Title')); ?></label>
                    <input id="edit_expense_title" type="text" name="title" required>
                </div>
                <div class="field">
                    <label for="edit_expense_amount"><?= e(t('Amount')); ?></label>
                    <div class="amount-input">
                        <input id="edit_expense_amount" type="number" inputmode="decimal" step="0.01" min="0.01" name="amount" required>
                        <?= currencySelect('edit_expense_currency', currentUserCurrency()); ?>
                    </div>
                </div>
                <div class="field">
                    <label for="edit_expense_date"><?= e(t('Date')); ?></label>
                    <input id="edit_expense_date" type="date" name="expense_date" required>
                </div>
                <div class="field">
                    <label for="edit_expense_category"><?= e(t('Category')); ?></label>
                    <select id="edit_expense_category" name="category_id" required>
                        <option value=""><?= e(t('Select a category')); ?></option>
                        <?php foreach ($categories as $category): ?>
                            <option value="<?= e((string) $category['id']); ?>">
                                <?= e(categoryLabel($category['name'])); ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="field">
                    <label><?= e(t('Payment Status')); ?></label>
                    <div class="radio-group">
                        <label class="radio-pill">
                            <input type="radio" name="payment_status" value="paid">
                            <span><?= e(t('Paid')); ?></span>
                        </label>
                        <label class="radio-pill">
                            <input type="radio" name="payment_status" value="pending" checked>
                            <span><?= e(t('Not paid')); ?></span>
                        </label>
                    </div>
                </div>
                <div class="field full">
                    <div class="receipt-current" data-edit-receipt-current hidden>
                        <a class="receipt-link" href="#" target="_blank" rel="noopener" data-edit-receipt-link><?= e(t('View receipt')); ?></a>
                        <label class="checkbox-inline"><input type="checkbox" name="remove_receipt" value="1" data-edit-receipt-remove> <?= e(t('Remove receipt')); ?></label>
                    </div>
                    <?= receiptPicker('edit_expense_receipt'); ?>
                </div>
            </div>
            <div class="actions" style="margin-top: 1rem;">
                <button class="button-lg" type="submit" data-loading-button data-loading-text="<?= e(t('Updating...')); ?>"><?= e(t('Update Expense')); ?></button>
            </div>
        </form>
    </div>
</div>
<div class="modal-backdrop quick-add-sheet" id="exportModal" hidden>
    <div class="modal-card" role="dialog" aria-modal="true" aria-label="<?= e(t('Download a month')); ?>">
        <div class="modal-header">
            <div>
                <h3><?= e(t('Download a month')); ?></h3>
                <p class="muted"><?= e(t('Pick a month, then choose Excel or PDF.')); ?></p>
            </div>
            <button class="modal-close" type="button" data-modal-close aria-label="<?= e(t('Close')); ?>">&times;</button>
        </div>
        <div class="field">
            <label for="export_month"><?= e(t('Month')); ?></label>
            <input id="export_month" type="month" value="<?= e(date('Y-m')); ?>" max="<?= e(date('Y-m')); ?>" data-export-month>
        </div>
        <div class="actions export-actions" style="margin-top: 1rem;">
            <a class="button button-lg" href="<?= e(url('api/export.php?format=xlsx&month=' . date('Y-m'))); ?>" data-export-link="<?= e(url('api/export.php?format=xlsx&month=')); ?>"><?= e(t('Excel')); ?></a>
            <a class="button secondary button-lg" href="<?= e(url('pages/report.php?month=' . date('Y-m'))); ?>" target="_blank" rel="noopener" data-export-link="<?= e(url('pages/report.php?month=')); ?>"><?= e(t('PDF')); ?></a>
        </div>
    </div>
</div>
<?php require_once __DIR__ . '/../includes/footer.php'; ?>
