<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/functions.php';

setAppLanguage((string) ($_GET['to'] ?? 'en'));

$back = (string) ($_GET['back'] ?? '');
if (!preg_match('#^(|index\.php|legal\.php|pages/[a-z-]+\.php|auth/(login|register|forgot-password)\.php)(\?[A-Za-z0-9=&_%-]*)?(\#[a-z-]+)?$#', $back)) {
    $back = '';
}

redirect($back);
