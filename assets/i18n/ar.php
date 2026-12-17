<?php
declare(strict_types=1);

// The Arabic words for the app's scripts, sent as a small cached file instead of
// inside every page. The ?v= in its address changes when lang/ar.php changes.
// No session or database here, so it is quick.
$dictionary = require __DIR__ . '/../../lang/ar.php';

header('Content-Type: application/javascript; charset=UTF-8');
header('Cache-Control: public, max-age=31536000, immutable');
header('X-Content-Type-Options: nosniff');

echo 'window.APP_I18N = ', json_encode($dictionary, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP), ';';
