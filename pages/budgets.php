<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/functions.php';

requireLogin();

$userId = currentUserId();
$errors = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verifyCsrf();
    $result = saveCategoryBudgets($userId, is_array($_POST['budget'] ?? null) ? $_POST['budget'] : []);

    if ($result['success']) {
        setFlash('success', $result['message']);
        redirect('pages/budgets.php');
    }

    $errors = $result['errors'] ?? [];
}

$budgets = listCategoryBudgets($userId);
$currency = currentUserCurrency();

$pageTitle = t('Budgets');
$pageSubtitle = t('A monthly limit for each category');
$pageActions = '';
require_once __DIR__ . '/../includes/header.php';
?>
<?php if ($errors): ?>
    <div class="alert alert-error"><?= e(implode(' ', $errors)); ?></div>
<?php endif; ?>

<section class="card section-gap budgets-card">
    <div class="card-header-block">
        <h2><?= e(t('Monthly limit for each category')); ?></h2>
        <p class="muted"><?= e(t('Leave a box empty for no limit. You get a warning at 80%.')); ?></p>
    </div>

    <form method="post" class="budgets-form">
        <input type="hidden" name="csrf_token" value="<?= e(csrfToken()); ?>">
        <ul class="budget-list">
            <?php foreach ($budgets as $row):
                $name = categoryLabel($row['name']);
                $inputId = 'budget_' . $row['id']; ?>
                <li class="budget-item">
                    <div class="budget-item-head">
                        <label for="<?= e($inputId); ?>"><strong><?= e($name); ?></strong></label>
                        <div class="budget-input">
                            <input
                                id="<?= e($inputId); ?>"
                                type="text"
                                inputmode="decimal"
                                name="budget[<?= e((string) $row['id']); ?>]"
                                value="<?= $row['budget'] !== null ? e(rtrim(rtrim(number_format($row['budget'], 2, '.', ''), '0'), '.')) : ''; ?>"
                                placeholder="<?= e(t('No limit')); ?>"
                                aria-label="<?= e(t('Monthly limit for {category}', ['category' => $name])); ?>"
                            >
                            <span class="budget-currency" aria-hidden="true"><?= e($currency); ?></span>
                        </div>
                    </div>
                    <?php if ($row['budget'] !== null): ?>
                        <div class="budget-bar <?= e($row['tone']); ?>" role="progressbar" aria-valuemin="0" aria-valuemax="100" aria-valuenow="<?= e((string) min(100, $row['percent'])); ?>" aria-label="<?= e($name); ?>">
                            <span style="width: <?= e((string) min(100, $row['percent'])); ?>%;"></span>
                        </div>
                        <p class="budget-item-note <?= e($row['tone']); ?>">
                            <?= e(t('{spent} of {budget} this month', ['spent' => formatCurrency($row['spent']), 'budget' => formatCurrency((float) $row['budget'])])); ?>
                            · <?= e($row['percent'] . '%'); ?>
                        </p>
                    <?php elseif ($row['spent'] > 0): ?>
                        <p class="budget-item-note muted"><?= e(t('{spent} spent this month', ['spent' => formatCurrency($row['spent'])])); ?></p>
                    <?php endif; ?>
                </li>
            <?php endforeach; ?>
        </ul>
        <div class="actions">
            <button type="submit" data-loading-button data-loading-text="<?= e(t('Saving...')); ?>"><?= e(t('Save budgets')); ?></button>
        </div>
    </form>
</section>
<?php require_once __DIR__ . '/../includes/footer.php'; ?>
