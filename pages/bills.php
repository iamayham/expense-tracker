<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/functions.php';

$billTarget = billReminderTarget($_GET);
$reminderView = array_key_exists('bill', $_GET) || array_key_exists('due', $_GET);
if ($billTarget && !isLoggedIn()) {
    redirect('auth/login.php?bill=' . $billTarget['id'] . '&due=' . $billTarget['due']);
}
requireLogin();

$userId = currentUserId();
$filter = $_GET['filter'] ?? null;
$recurringOnly = $filter === 'recurring';
$dueWindowOnly = $filter === 'next-30-days';
$dueWindowPath = 'pages/bills.php?filter=next-30-days';
$listPath = $dueWindowOnly ? $dueWindowPath : ($recurringOnly ? 'pages/bills.php?filter=recurring' : 'pages/bills.php');
$detailRequested = array_key_exists('detail', $_GET) && !$reminderView;
$detailId = filter_var($_GET['detail'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
$editingBill = null;
$errors = [];

if (isset($_GET['edit'])) {
    $editingBill = getBillForUser($userId, (int) $_GET['edit']);
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verifyCsrf();
    $action = (string) ($_POST['action'] ?? 'save');
    $billId = (int) ($_POST['bill_id'] ?? 0);

    if ($reminderView && ($action !== 'paid' || !$billTarget || $billId !== $billTarget['id'])) {
        setFlash('info', t('This bill is no longer available to pay.'));
        redirect('pages/bills.php');
    }

    if ($action === 'paid') {
        $expectedDue = $billTarget['due'] ?? ($_POST['expected_due'] ?? null);
        $result = is_string($expectedDue) && validateDate($expectedDue)
            ? markBillPaidForUser($userId, $billId, null, $expectedDue)
            : ['success' => false, 'errors' => [t('This bill is no longer available to pay.')]];
        setFlash($result['success'] ? 'success' : 'error', $result['message'] ?? implode(' ', $result['errors'] ?? ['Could not mark the bill as paid.']));
        redirect($detailRequested && $detailId === $billId ? 'pages/bills.php?detail=' . $billId : $listPath);
    } elseif ($action === 'delete') {
        $result = deleteBillForUser($userId, $billId);
        setFlash($result['success'] ? 'success' : 'error', $result['message'] ?? implode(' ', $result['errors'] ?? ['Could not delete the bill.']));
        redirect($listPath);
    } elseif ($action === 'save') {
        $result = saveBillForUser($userId, $_POST, $billId);

        if ($result['success']) {
            setFlash('success', $result['message'] ?? t('Bill saved.'));
            redirect($listPath);
        }

        $errors = $result['errors'] ?? [];
        $editingBill = array_merge(['id' => $billId], $result['data'] ?? []);
    }
}

if ($reminderView || $detailRequested) {
    $viewId = $reminderView ? ($billTarget['id'] ?? false) : $detailId;
    $bill = $viewId ? getBillForUser($userId, $viewId) : null;
    $canPay = $bill && $bill['status'] === 'upcoming' && (!$reminderView || (string) $bill['due_date'] === $billTarget['due']);
    $showDetails = $bill && (!$reminderView || $canPay);
    $payments = [];
    $historyAvailable = true;
    if ($showDetails) {
        try {
            $payments = billPaymentsForUser($userId, (int) $bill['id']);
        } catch (PDOException $exception) {
            $historyAvailable = false;
            error_log('Bill payment history unavailable.');
        }
    }
    $pageTitle = t('View bill');
    $pageActions = '<a class="button secondary" href="' . e(url('pages/bills.php')) . '">' . e(t('All bills')) . '</a>';
    require_once __DIR__ . '/../includes/header.php';
    ?>
    <section class="card bills-list-card">
        <?php if ($showDetails): ?>
            <div class="section-header"><div>
                <h2><?= e((string) $bill['title']); ?></h2>
                <?php if ($canPay): ?><p class="muted"><?= e(t('Only mark paid after paying outside the app.')); ?></p><?php endif; ?>
                <p class="muted"><?= e(t($canPay && !empty($bill['repeat_monthly']) ? 'Next due date' : 'Due date')); ?>: <?= e(formatDate((string) $bill['due_date'])); ?></p>
            </div></div>
            <p><strong><?= e(formatCurrency((float) $bill['amount'])); ?></strong>
                <?php if ($canPay): ?><span class="bill-due <?= e(billTone((string) $bill['due_date'])); ?>"><?= e(billDueLabel((string) $bill['due_date'])); ?></span><?php else: ?><?= e(t('Paid')); ?><?php endif; ?></p>
            <?php if ($canPay): ?>
            <div class="bill-actions">
                <form method="post" class="inline-form">
                    <input type="hidden" name="csrf_token" value="<?= e(csrfToken()); ?>">
                    <input type="hidden" name="action" value="paid">
                    <input type="hidden" name="bill_id" value="<?= (int) $bill['id']; ?>">
                    <input type="hidden" name="expected_due" value="<?= e((string) $bill['due_date']); ?>">
                    <button class="button bill-paid-button" type="submit" data-loading-button data-loading-text="<?= e(t('Saving...')); ?>"><?= e(t('Mark as paid')); ?></button>
                </form>
            </div>
            <?php endif; ?>
            <div class="bills-paid">
                <h3><?= e(t('Payment history')); ?></h3>
                <?php if (!$historyAvailable): ?>
                    <p class="muted"><?= e(t('Payment history is temporarily unavailable.')); ?></p>
                <?php elseif (!$payments): ?>
                    <p class="muted"><?= e(t('New payments will appear here once you record them.')); ?></p>
                <?php else: ?>
                    <ul class="bill-list">
                        <?php foreach ($payments as $payment): ?>
                            <li class="bill-row">
                                <div class="bill-main">
                                    <strong><?= e(formatDate((string) $payment['payment_date'])); ?></strong>
                                    <span class="bill-meta"><?= e(t('Due date')); ?>: <?= e(formatDate((string) $payment['due_date'])); ?></span>
                                </div>
                                <strong><?= e(formatMoneyIn((float) $payment['amount'], (string) $payment['currency'])); ?></strong>
                            </li>
                        <?php endforeach; ?>
                    </ul>
                <?php endif; ?>
            </div>
        <?php else: ?>
            <p class="muted"><?= e(t('This bill is no longer available to pay.')); ?></p>
        <?php endif; ?>
    </section>
    <?php
    require_once __DIR__ . '/../includes/footer.php';
    return;
}

$allBills = listBillsForUser($userId);
$billsSummary = billsWindowSummary($allBills);
$bills = $dueWindowOnly ? $billsSummary['due_bills']
    : ($recurringOnly ? array_values(array_filter($allBills, static fn(array $bill): bool => (int) $bill['repeat_monthly'] === 1)) : $allBills);
$paidBills = $recurringOnly || $dueWindowOnly ? [] : listBillsForUser($userId, 'paid', 5);
$shortBillDate = static function (string $date): string {
    $day = new DateTimeImmutable($date);
    return $day->format('j') . ' ' . monthNameLocal((int) $day->format('n'), true);
};
$dueWindowLabel = t('{from} – {through}', [
    'from' => $shortBillDate($billsSummary['from']),
    'through' => $shortBillDate($billsSummary['through']),
]);
$categories = getUserCategories($userId);
$selectedCategory = (int) ($editingBill['category_id'] ?? 0);

if ($selectedCategory === 0 && !$editingBill) {
    foreach ($categories as $category) {
        if (strcasecmp((string) $category['name'], 'Bills') === 0) {
            $selectedCategory = (int) $category['id'];
        }
    }
}

$nextBill = $allBills[0] ?? null;

$pageTitle = t('Bills');
$pageSubtitle = t('What you need to pay and when');
$pageActions = $dueWindowOnly ? '' : '<a class="button button-lg" href="#bill-form">' . e(t('Add bill')) . '</a>';
require_once __DIR__ . '/../includes/header.php';
?>
<?php if ($errors): ?>
    <div class="alert alert-error"><?= e(implode(' ', $errors)); ?></div>
<?php endif; ?>

<?php if (!$dueWindowOnly): ?>
<div class="bills-tiles">
    <section class="card analytics-tile bill-window-tile">
        <p class="muted"><?= e(t('Due in the next 30 days')); ?></p>
        <p class="analytics-tile-value"><?= e(formatCurrency($billsSummary['month_total'])); ?></p>
        <p class="analytics-change muted"><?= e(tn($billsSummary['month_count'], '{n} bill', '{n} bills')); ?> · <bdi><?= e($dueWindowLabel); ?></bdi></p>
        <a class="button secondary bill-window-button" href="<?= e(url($dueWindowPath)); ?>"><?= e(t('View these bills')); ?></a>
    </section>
    <section class="card analytics-tile <?= $billsSummary['overdue_count'] > 0 ? 'is-alert' : ''; ?>">
        <p class="muted"><?= e(t('Overdue')); ?></p>
        <p class="analytics-tile-value"><?= e(formatCurrency($billsSummary['overdue_total'])); ?></p>
        <p class="analytics-change <?= $billsSummary['overdue_count'] > 0 ? 'is-up' : 'muted'; ?>"><?= $billsSummary['overdue_count'] > 0 ? e(tn((int) $billsSummary['overdue_count'], '{n} not paid yet', '{n} not paid yet')) : t('Nothing overdue'); ?></p>
    </section>
    <section class="card analytics-tile">
        <p class="muted"><?= e(t('Next bill')); ?></p>
        <p class="analytics-tile-value analytics-tile-text"><?= e($nextBill ? (string) $nextBill['title'] : t('None')); ?></p>
        <p class="analytics-change muted"><?= $nextBill ? e(billDueLabel((string) $nextBill['due_date'])) : t('Add one below'); ?></p>
    </section>
</div>

<?php endif; ?>

<div class="bills-layout section-gap<?= $dueWindowOnly ? ' bills-layout-window' : ''; ?>">
    <section class="card bills-list-card" id="upcoming">
        <div class="section-header">
            <div>
                <h2><?= e(t($dueWindowOnly ? 'Bills due in this period' : 'Upcoming')); ?></h2>
                <?php if ($dueWindowOnly): ?>
                    <p class="muted bill-window-summary"><bdi><?= e($dueWindowLabel); ?></bdi> · <?= e(tn($billsSummary['month_count'], '{n} bill', '{n} bills')); ?> · <bdi><?= e(formatCurrency($billsSummary['month_total'])); ?></bdi></p>
                <?php else: ?>
                    <p class="muted"><?= e(t('Only mark paid after paying outside the app.')); ?></p>
                <?php endif; ?>
            </div>
        </div>
        <nav class="actions<?= $dueWindowOnly ? ' bill-window-nav' : ''; ?>" style="gap:.5rem;flex-wrap:wrap;margin:.75rem 0" aria-label="<?= e(t('Bill filters')); ?>">
            <a class="button button-sm<?= ($recurringOnly || $dueWindowOnly) ? ' secondary' : ''; ?>" href="<?= e(url('pages/bills.php')); ?>"<?= !$recurringOnly && !$dueWindowOnly ? ' aria-current="page"' : ''; ?>><?= e(t('All bills')); ?></a>
            <?php if (!$dueWindowOnly): ?>
            <a class="button button-sm<?= !$recurringOnly ? ' secondary' : ''; ?>" href="<?= e(url('pages/bills.php?filter=recurring')); ?>"<?= $recurringOnly ? ' aria-current="page"' : ''; ?>><?= e(t('Subscriptions & recurring')); ?></a>
            <?php endif; ?>
        </nav>
        <?php if ($bills): ?>
            <ul class="bill-list">
                <?php foreach ($bills as $bill):
                    $tone = billTone((string) $bill['due_date']); ?>
                    <li class="bill-row <?= e($tone); ?>">
                        <div class="bill-date" aria-hidden="true">
                            <span><?= e(monthNameLocal((int) date('n', (int) strtotime((string) $bill['due_date'])), true)); ?></span>
                            <strong><?= e(date('j', (int) strtotime((string) $bill['due_date']))); ?></strong>
                        </div>
                        <div class="bill-main">
                            <strong><a href="<?= e(url('pages/bills.php?detail=' . (int) $bill['id'])); ?>"><?= e((string) $bill['title']); ?></a></strong>
                            <span class="bill-meta">
                                <span class="bill-due <?= e($tone); ?>"><?= e(billDueLabel((string) $bill['due_date'])); ?></span>
                                <?php if ((int) $bill['repeat_monthly'] === 1): ?><span class="bill-tag"><?= e(t('Every month')); ?></span><?php endif; ?><?php if ((int) ($bill['auto_add'] ?? 0) === 1): ?><span class="bill-tag"><?= e(t('Automatic')); ?></span><?php endif; ?>
                                <?php if (!empty($bill['category_name'])): ?><span class="bill-tag"><?= e(categoryLabel((string) $bill['category_name'])); ?></span><?php endif; ?>
                            </span>
                        </div>
                        <div class="bill-amount"><?= e(formatCurrency((float) $bill['amount'])); ?></div>
                        <div class="bill-actions">
                            <form method="post" class="inline-form">
                                <input type="hidden" name="csrf_token" value="<?= e(csrfToken()); ?>">
                                <input type="hidden" name="action" value="paid">
                                <input type="hidden" name="bill_id" value="<?= (int) $bill['id']; ?>">
                                <input type="hidden" name="expected_due" value="<?= e((string) $bill['due_date']); ?>">
                                <button class="button bill-paid-button" type="submit" data-loading-button data-loading-text="<?= e(t('Saving...')); ?>"><?= e(t('Mark as paid')); ?></button>
                            </form>
                            <a class="button secondary" href="<?= e(url('pages/bills.php?edit=' . (int) $bill['id'] . '#bill-form')); ?>"><?= e(t('Edit')); ?></a>
                            <form method="post" class="inline-form" onsubmit="return confirm(t('Delete this bill? Payments you already recorded stay in your expenses.'));">
                                <input type="hidden" name="csrf_token" value="<?= e(csrfToken()); ?>">
                                <input type="hidden" name="action" value="delete">
                                <input type="hidden" name="bill_id" value="<?= (int) $bill['id']; ?>">
                                <button class="button secondary bill-delete-button" type="submit" aria-label="<?= e(t('Delete {name}', ['name' => (string) $bill['title']])); ?>"><?= e(t('Delete')); ?></button>
                            </form>
                        </div>
                    </li>
                <?php endforeach; ?>
            </ul>
        <?php else: ?>
            <div class="empty-state">
                <p class="muted"><?= e($dueWindowOnly ? t('No unpaid bills due in this period.') : ($recurringOnly ? t('No recurring bills yet.') : t('No bills yet. Add rent, a loan payment or a subscription and you will get a reminder before it is due.'))); ?></p>
            </div>
        <?php endif; ?>

        <?php if ($paidBills): ?>
            <div class="bills-paid">
                <h3><?= e(t('Paid one-off bills')); ?></h3>
                <ul>
                    <?php foreach ($paidBills as $paid): ?>
                        <li><span><?= e((string) $paid['title']); ?></span><span class="muted"><?= e(t('{amount} · paid {date}', ['amount' => formatCurrency((float) $paid['amount']), 'date' => formatDate((string) $paid['paid_at'])])); ?></span></li>
                    <?php endforeach; ?>
                </ul>
            </div>
        <?php endif; ?>
    </section>

    <?php if (!$dueWindowOnly): ?>
    <section class="card bills-form-card">
        <div id="bill-form"></div>
        <div class="card-header-block">
            <h2><?= !empty($editingBill['id']) ? t('Edit bill') : t('Add a bill'); ?></h2>
            <p class="muted"><?= e(t('Rent, a loan payment, a subscription, school fees...')); ?></p>
        </div>
        <form method="post" data-quick-bill-form>
            <input type="hidden" name="csrf_token" value="<?= e(csrfToken()); ?>">
            <input type="hidden" name="action" value="save">
            <input type="hidden" name="bill_id" value="<?= (int) ($editingBill['id'] ?? 0); ?>">
            <div class="form-grid">
                <?php if (empty($editingBill['id'])): ?>
                    <div class="field full">
                        <label for="quickBillLine"><?= e(t('Type it in one line')); ?></label>
                        <input id="quickBillLine" type="text" autocomplete="off" enterkeyhint="next" placeholder="<?= e(t('Coffee 20')); ?>" aria-describedby="quickBillHint" data-quick-bill-line>
                        <small class="muted" id="quickBillHint"><?= e(t('Fill the name and amount, then choose a due date.')); ?></small>
                    </div>
                <?php endif; ?>
                <div class="field full">
                    <label for="bill_title"><?= e(t('Name')); ?></label>
                    <input id="bill_title" type="text" name="title" maxlength="120" value="<?= e((string) ($editingBill['title'] ?? '')); ?>" placeholder="<?= e(t('Rent')); ?>" required>
                </div>
                <div class="field">
                    <label for="bill_amount"><?= e(t('Amount')); ?></label>
                    <input id="bill_amount" type="number" step="0.01" min="0.01" name="amount" value="<?= e((string) ($editingBill['amount'] ?? '')); ?>" required>
                </div>
                <div class="field">
                    <label for="bill_due"><?= e(t('Due date')); ?></label>
                    <input id="bill_due" type="date" name="due_date" value="<?= e((string) ($editingBill['due_date'] ?? '')); ?>" required>
                </div>
                <div class="field full">
                    <label for="bill_category"><?= e(t('Category')); ?></label>
                    <select id="bill_category" name="category_id">
                        <?php foreach ($categories as $category): ?>
                            <option value="<?= (int) $category['id']; ?>" <?= (int) $category['id'] === $selectedCategory ? 'selected' : ''; ?>><?= e(categoryLabel((string) $category['name'])); ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <label class="field full bill-repeat">
                    <input type="checkbox" name="repeat_monthly" value="1" <?= !empty($editingBill['repeat_monthly']) || !$editingBill ? 'checked' : ''; ?>>
                    <span><strong><?= e(t('Repeats every month')); ?></strong><small class="muted"><?= e(t('After you mark it as paid, it moves to the same day next month.')); ?></small></span>
                </label>
                <label class="field full bill-repeat">
                    <input type="checkbox" name="auto_add" value="1" <?= !empty($editingBill['auto_add']) ? 'checked' : ''; ?>>
                    <span><strong><?= e(t('Add it to my expenses automatically')); ?></strong><small class="muted"><?= e(t('For fixed costs like rent or subscriptions. On the due date it is recorded as paid, so you don\'t have to enter it.')); ?></small></span>
                </label>
            </div>
            <div class="actions" style="margin-top: 1rem;">
                <button class="button-lg" type="submit" data-loading-button data-loading-text="<?= e(t('Saving...')); ?>"><?= !empty($editingBill['id']) ? t('Save changes') : t('Add bill'); ?></button>
                <?php if (!empty($editingBill['id'])): ?>
                    <a class="button secondary" href="<?= e(url('pages/bills.php')); ?>"><?= e(t('Cancel')); ?></a>
                <?php endif; ?>
            </div>
        </form>
    </section>
    <?php endif; ?>
</div>
<?php require_once __DIR__ . '/../includes/footer.php'; ?>
