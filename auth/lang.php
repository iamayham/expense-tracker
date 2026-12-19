<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/functions.php';

$posted = ($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST';
if ($posted) {
    verifyCsrf();
    $language = $_POST['to'] ?? '';
    if (is_string($language)) {
        setAppLanguage($language);
    }
}

$requestedBack = $posted ? ($_POST['back'] ?? '') : ($_GET['back'] ?? '');
$back = is_string($requestedBack) ? $requestedBack : '';
if (strlen($back) > 1024 || !preg_match('#\\A(?:index\\.php|legal\\.php|pages/[a-z-]+\\.php|auth/(?:login|register|forgot-password)\\.php)?(?:\\?[A-Za-z0-9=&_%.~+\\-]*)?(?:\\#[a-z-]+)?\\z#', $back)) {
    $back = '';
}

header('Location: ' . url($back), true, 303);
exit;
