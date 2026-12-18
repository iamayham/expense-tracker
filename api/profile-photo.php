<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/functions.php';

header('Cache-Control: private, no-store');
header('X-Content-Type-Options: nosniff');
header('Cross-Origin-Resource-Policy: same-origin');
header("Content-Security-Policy: default-src 'none'; sandbox");
$version = $_GET['v'] ?? '';
if (!isLoggedIn() || !is_string($version) || !preg_match('/\A[a-f0-9]{32}\z/', $version)) {
    http_response_code(404);
    exit;
}

try {
    $query = db()->prepare('SELECT mime_type, file_data FROM account_profile_photos WHERE user_id = :id AND version = :version');
    $query->execute(['id' => currentUserId(), 'version' => $version]);
    $photo = $query->fetch();
} catch (PDOException $exception) {
    $photo = false;
}
if (!$photo || !in_array($photo['mime_type'], profilePhotoMimeTypes(), true)) {
    http_response_code(404);
    exit;
}
$data = (string) $photo['file_data'];
header('Content-Type: ' . $photo['mime_type']);
header('Content-Length: ' . strlen($data));
echo $data;
