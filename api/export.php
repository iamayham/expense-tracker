<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/functions.php';

requireLogin();

$userId = currentUserId();
$user = getCurrentUser($userId);

if (!$user) {
    http_response_code(404);
    exit('User profile not found.');
}

$exportData = [
    'exported_at' => date('c'),
    'user' => $user,
    'expenses' => listExpensesForUser($userId),
    'income' => listIncomeForUser($userId),
];

header('Content-Type: application/json; charset=UTF-8');
header('Content-Disposition: attachment; filename="trackexpenses-export-' . date('Ymd-His') . '.json"');
echo json_encode($exportData, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
exit;
