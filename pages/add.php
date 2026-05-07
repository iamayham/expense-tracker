<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/functions.php';

requireLogin();

$userId = currentUserId();
$categories = getUserCategories($userId);
$errors = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verifyCsrf();

    $result = saveExpenseForUser($userId, $_POST, 0);
    if ($result['success']) {
        setFlash('success', 'Expense added successfully.');
        redirect('pages/expenses.php');
    }

    $errors = $result['errors'] ?? ['Unable to save expense.'];
}

$pageTitle = 'Add Expense';
$pageSubtitle = 'Quickly record a new expense';
require_once __DIR__ . '/../includes/header.php';
?>
<?php if ($errors): ?>
    <div class="alert alert-error"><?= e(implode(' ', $errors)); ?></div>
<?php endif; ?>

<section class="card expense-form-card section-gap">
    <div class="card-header-block">
        <h2>New Expense</h2>
        <p class="muted">Fast entry screen optimized for mobile.</p>
    </div>
    <form method="post">
        <input type="hidden" name="csrf_token" value="<?= e(csrfToken()); ?>">
        <input type="hidden" name="action" value="save">
        <div class="form-grid">
            <div class="field full">
                <label for="title">Title</label>
                <input id="title" type="text" name="title" required>
            </div>
            <div class="field">
                <label for="amount">Amount</label>
                <input id="amount" type="number" step="0.01" min="0.01" name="amount" required>
            </div>
            <div class="field">
                <label for="expense_date">Date</label>
                <input id="expense_date" type="date" name="expense_date" value="<?= e(date('Y-m-d')); ?>" required>
            </div>
            <div class="field full">
                <label for="category_id">Category</label>
                <select id="category_id" name="category_id" required>
                    <option value="">Select a category</option>
                    <?php foreach ($categories as $category): ?>
                        <option value="<?= e((string) $category['id']); ?>">
                            <?= e($category['name']); ?><?= (int) $category['is_default'] === 1 ? ' (Default)' : ''; ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="field full">
                <label>Payment Status</label>
                <div class="radio-group">
                    <label class="radio-pill">
                        <input type="radio" name="payment_status" value="paid">
                        <span>Paid</span>
                    </label>
                    <label class="radio-pill">
                        <input type="radio" name="payment_status" value="pending" checked>
                        <span>Pending</span>
                    </label>
                </div>
            </div>
        </div>
        <div class="actions" style="margin-top: 1rem;">
            <button class="button-lg" type="submit">Save Expense</button>
        </div>
    </form>
</section>
<?php require_once __DIR__ . '/../includes/footer.php'; ?>
