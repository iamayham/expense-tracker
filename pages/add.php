<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/functions.php';

requireLogin();

$userId = currentUserId();
$categories = getUserCategories($userId);
$errors = [];

// The old Add page is gone: expenses are added from the "Add expense" sheet on any page.
// This file only takes that sheet's form and sends the user back where they were.
$returnTo = (string) ($_POST['return_to'] ?? '');
if (!preg_match('#^(|index\.php|pages/[a-z-]+\.php)$#', $returnTo)) {
    $returnTo = 'pages/expenses.php';
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    redirect('?add=1');
}

verifyCsrf();
$input = $_POST;
$input['payment_status'] = in_array($input['payment_status'] ?? '', ['paid', 'pending'], true) ? $input['payment_status'] : 'paid';
$result = saveExpenseForUser($userId, $input, 0, $_FILES);

if ($result['success']) {
    $added = trim(t('Expense added successfully.') . ' ' . ($result['note'] ?? ''));
    if (!empty($result['budget_warning'])) {
        setFlash('warning', $added . ' ' . $result['budget_warning']);
    } else {
        setFlash('success', $added);
    }
} else {
    setFlash('error', implode(' ', $result['errors'] ?? ['The expense could not be saved. Please try again.']));
}

redirect($returnTo);
