<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/functions.php';

requireLogin();

$userId = currentUserId();
$editingBill = null;
$errors = [];

if (isset($_GET['edit'])) {
    $editingBill = getBillForUser($userId, (int) $_GET['edit']);
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verifyCsrf();
    $action = (string) ($_POST['action'] ?? 'save');
    $billId = (int) ($_POST['bill_id'] ?? 0);

    if ($action === 'paid') {
        $result = markBillPaidForUser($userId, $billId);
        setFlash($result['success'] ? 'success' : 'error', $result['message'] ?? implode(' ', $result['errors'] ?? ['Could not mark the bill as paid.']));
        redirect('pages/bills.php');
    } elseif ($action === 'delete') {
        $result = deleteBillForUser($userId, $billId);
        setFlash($result['success'] ? 'success' : 'error', $result['message'] ?? implode(' ', $result['errors'] ?? ['Could not delete the bill.']));
        redirect('pages/bills.php');
    } elseif ($action === 'save') {
        $result = saveBillForUser($userId, $_POST, $billId);

        if ($result['success']) {
            setFlash('success', $result['message'] ?? 'Bill saved.');
            redirect('pages/bills.php');
        }

        $errors = $result['errors'] ?? [];
        $editingBill = array_merge(['id' => $billId], $result['data'] ?? []);
    }
}

$bills = listBillsForUser($userId);
$paidBills = listBillsForUser($userId, 'paid', 5);
$billsSummary = billsSummaryForUser($userId);
$categories = getUserCategories($userId);
$selectedCategory = (int) ($editingBill['category_id'] ?? 0);

if ($selectedCategory === 0 && !$editingBill) {
    foreach ($categories as $category) {
        if (strcasecmp((string) $category['name'], 'Bills') === 0) {
            $selectedCategory = (int) $category['id'];
        }
    }
}

$nextBill = $bills[0] ?? null;

$pageTitle = 'Bills';
$pageSubtitle = 'What you need to pay and when';
$pageActions = '<a class="button button-lg" href="#bill-form">Add bill</a>';
require_once __DIR__ . '/../includes/header.php';
?>
<?php if ($errors): ?>
    <div class="alert alert-error"><?= e(implode(' ', $errors)); ?></div>
<?php endif; ?>

<div class="bills-tiles">
    <section class="card analytics-tile">
        <p class="muted">Due in the next 30 days</p>
        <p class="analytics-tile-value"><?= e(formatCurrency($billsSummary['month_total'])); ?></p>
        <p class="analytics-change muted"><?= $billsSummary['month_count']; ?> bill<?= $billsSummary['month_count'] === 1 ? '' : 's'; ?></p>
    </section>
    <section class="card analytics-tile <?= $billsSummary['overdue_count'] > 0 ? 'is-alert' : ''; ?>">
        <p class="muted">Overdue</p>
        <p class="analytics-tile-value"><?= e(formatCurrency($billsSummary['overdue_total'])); ?></p>
        <p class="analytics-change <?= $billsSummary['overdue_count'] > 0 ? 'is-up' : 'muted'; ?>"><?= $billsSummary['overdue_count'] > 0 ? $billsSummary['overdue_count'] . ' not paid yet' : 'Nothing overdue'; ?></p>
    </section>
    <section class="card analytics-tile">
        <p class="muted">Next bill</p>
        <p class="analytics-tile-value analytics-tile-text"><?= e($nextBill ? (string) $nextBill['title'] : 'None'); ?></p>
        <p class="analytics-change muted"><?= $nextBill ? e(billDueLabel((string) $nextBill['due_date'])) : 'Add one below'; ?></p>
    </section>
</div>

<div class="bills-layout section-gap">
    <section class="card bills-list-card">
        <div class="section-header">
            <div>
                <h2>Upcoming</h2>
                <p class="muted">You get a reminder 3 days before and on the due date.</p>
            </div>
        </div>
        <?php if ($bills): ?>
            <ul class="bill-list">
                <?php foreach ($bills as $bill):
                    $tone = billTone((string) $bill['due_date']); ?>
                    <li class="bill-row <?= e($tone); ?>">
                        <div class="bill-date" aria-hidden="true">
                            <span><?= e(date('M', (int) strtotime((string) $bill['due_date']))); ?></span>
                            <strong><?= e(date('j', (int) strtotime((string) $bill['due_date']))); ?></strong>
                        </div>
                        <div class="bill-main">
                            <strong><?= e((string) $bill['title']); ?></strong>
                            <span class="bill-meta">
                                <span class="bill-due <?= e($tone); ?>"><?= e(billDueLabel((string) $bill['due_date'])); ?></span>
                                <?php if ((int) $bill['repeat_monthly'] === 1): ?><span class="bill-tag">Every month</span><?php endif; ?>
                                <?php if (!empty($bill['category_name'])): ?><span class="bill-tag"><?= e((string) $bill['category_name']); ?></span><?php endif; ?>
                            </span>
                        </div>
                        <div class="bill-amount"><?= e(formatCurrency((float) $bill['amount'])); ?></div>
                        <div class="bill-actions">
                            <form method="post" class="inline-form">
                                <input type="hidden" name="csrf_token" value="<?= e(csrfToken()); ?>">
                                <input type="hidden" name="action" value="paid">
                                <input type="hidden" name="bill_id" value="<?= (int) $bill['id']; ?>">
                                <button class="button bill-paid-button" type="submit" data-loading-button data-loading-text="Saving...">Paid</button>
                            </form>
                            <a class="button secondary" href="<?= e(url('pages/bills.php?edit=' . (int) $bill['id'] . '#bill-form')); ?>">Edit</a>
                            <form method="post" class="inline-form" onsubmit="return confirm('Delete this bill? Payments you already recorded stay in your expenses.');">
                                <input type="hidden" name="csrf_token" value="<?= e(csrfToken()); ?>">
                                <input type="hidden" name="action" value="delete">
                                <input type="hidden" name="bill_id" value="<?= (int) $bill['id']; ?>">
                                <button class="button secondary bill-delete-button" type="submit" aria-label="Delete <?= e((string) $bill['title']); ?>">Delete</button>
                            </form>
                        </div>
                    </li>
                <?php endforeach; ?>
            </ul>
        <?php else: ?>
            <div class="empty-state">
                <p class="muted">No bills yet. Add rent, a loan payment or a subscription and you will get a reminder before it is due.</p>
            </div>
        <?php endif; ?>

        <?php if ($paidBills): ?>
            <div class="bills-paid">
                <h3>Paid one-off bills</h3>
                <ul>
                    <?php foreach ($paidBills as $paid): ?>
                        <li><span><?= e((string) $paid['title']); ?></span><span class="muted"><?= e(formatCurrency((float) $paid['amount'])); ?> · paid <?= e(formatDate((string) $paid['paid_at'])); ?></span></li>
                    <?php endforeach; ?>
                </ul>
            </div>
        <?php endif; ?>
    </section>

    <section class="card bills-form-card">
        <div id="bill-form"></div>
        <div class="card-header-block">
            <h2><?= !empty($editingBill['id']) ? 'Edit bill' : 'Add a bill'; ?></h2>
            <p class="muted">Rent, a loan payment, a subscription, school fees...</p>
        </div>
        <form method="post">
            <input type="hidden" name="csrf_token" value="<?= e(csrfToken()); ?>">
            <input type="hidden" name="action" value="save">
            <input type="hidden" name="bill_id" value="<?= (int) ($editingBill['id'] ?? 0); ?>">
            <div class="form-grid">
                <div class="field full">
                    <label for="bill_title">Name</label>
                    <input id="bill_title" type="text" name="title" maxlength="120" value="<?= e((string) ($editingBill['title'] ?? '')); ?>" placeholder="Rent" required>
                </div>
                <div class="field">
                    <label for="bill_amount">Amount</label>
                    <input id="bill_amount" type="number" step="0.01" min="0.01" name="amount" value="<?= e((string) ($editingBill['amount'] ?? '')); ?>" required>
                </div>
                <div class="field">
                    <label for="bill_due">Due date</label>
                    <input id="bill_due" type="date" name="due_date" value="<?= e((string) ($editingBill['due_date'] ?? '')); ?>" required>
                </div>
                <div class="field full">
                    <label for="bill_category">Category</label>
                    <select id="bill_category" name="category_id">
                        <?php foreach ($categories as $category): ?>
                            <option value="<?= (int) $category['id']; ?>" <?= (int) $category['id'] === $selectedCategory ? 'selected' : ''; ?>><?= e((string) $category['name']); ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <label class="field full bill-repeat">
                    <input type="checkbox" name="repeat_monthly" value="1" <?= !empty($editingBill['repeat_monthly']) || !$editingBill ? 'checked' : ''; ?>>
                    <span><strong>Repeats every month</strong><small class="muted">After you tap Paid, it moves to the same day next month.</small></span>
                </label>
            </div>
            <div class="actions" style="margin-top: 1rem;">
                <button class="button-lg" type="submit" data-loading-button data-loading-text="Saving..."><?= !empty($editingBill['id']) ? 'Save changes' : 'Add bill'; ?></button>
                <?php if (!empty($editingBill['id'])): ?>
                    <a class="button secondary" href="<?= e(url('pages/bills.php')); ?>">Cancel</a>
                <?php endif; ?>
            </div>
        </form>
    </section>
</div>
<?php require_once __DIR__ . '/../includes/footer.php'; ?>
