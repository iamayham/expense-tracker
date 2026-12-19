<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/functions.php';

requireLogin();

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') {
    jsonResponse(false, t('Method not allowed.'), [], 405);
}

verifyCsrf();
setUserFlag(currentUserId(), 'welcome_seen');

jsonResponse(true, 'ok');
