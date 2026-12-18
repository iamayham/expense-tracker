<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/offline-expenses.php';

header('Cache-Control: no-store');
if (!isLoggedIn() || !currentUserExists()) {
    jsonResponse(false, t('Please log in to continue.'), [], 401);
}

$method = $_SERVER['REQUEST_METHOD'] ?? '';
if ($method === 'GET') {
    jsonResponse(true, '', ['scope' => offlineExpenseScope(), 'csrf' => csrfToken()]);
}
if ($method !== 'POST') {
    jsonResponse(false, t('Method not allowed.'), [], 405);
}
verifyCsrf();
$scope = $_POST['scope'] ?? '';
if (!is_string($scope) || !hash_equals(offlineExpenseScope(), $scope)) {
    jsonResponse(false, t('Please log in to the original account.'), [], 409);
}

$clientId = $_POST['client_id'] ?? '';
if (!is_string($clientId) || !preg_match('/^[a-f0-9]{8}-[a-f0-9]{4}-4[a-f0-9]{3}-[89ab][a-f0-9]{3}-[a-f0-9]{12}$/D', $clientId)) {
    jsonResponse(false, t('Invalid offline expense.'), [], 422);
}
$input = [];
foreach (['title', 'amount', 'currency', 'expense_date', 'category_id', 'payment_status'] as $key) {
    if (!isset($_POST[$key]) || !is_string($_POST[$key]) || strlen($_POST[$key]) > 600) {
        jsonResponse(false, t('Invalid offline expense.'), [], 422);
    }
    $input[$key] = $_POST[$key];
}

try {
    $result = syncOfflineExpense(currentUserId(), $clientId, $input);
    $code = $result['code'];
    jsonResponse($code === 200, $result['message'] ?? ($code === 200 ? t('Expense added successfully.') : t('Sync will retry when the connection returns.')), [], $code);
} catch (Throwable $error) {
    error_log('Offline expense sync failed: ' . get_class($error));
    jsonResponse(false, t('Sync will retry when the connection returns.'), [], 503);
}
