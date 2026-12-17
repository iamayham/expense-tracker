<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/functions.php';

requireLogin();

// A receipt photo is only ever shown to the person who owns the expense.
$receipt = getReceiptForUser(currentUserId(), (int) ($_GET['id'] ?? 0));

if (!$receipt) {
    http_response_code(404);
    exit(t('Receipt not found.'));
}

header('Content-Type: ' . $receipt['mime_type']);
header('Content-Length: ' . strlen((string) $receipt['file_data']));
header('Cache-Control: private, max-age=3600');
header('X-Content-Type-Options: nosniff');
header('Content-Security-Policy: default-src \'none\'; img-src \'self\'; style-src \'unsafe-inline\'');
echo $receipt['file_data'];
exit;
