<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/functions.php';

if (!isLoggedIn()) {
    jsonResponse(false, t('Please log in.'), [], 401);
}

requireLogin();

$userId = currentUserId();
$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';

$formatItem = static function (array $row): array {
    return [
        'id' => (int) $row['id'],
        'title' => (string) $row['title'],
        'body' => (string) $row['body'],
        'url' => (string) ($row['link'] ?? ''),
        'read' => $row['read_at'] !== null,
        'created_at' => (string) $row['created_at'],
        'when' => formatDate((string) $row['created_at']),
    ];
};

if ($method === 'GET') {
    jsonResponse(true, t('Notifications loaded.'), [
        'items' => array_map($formatItem, listNotifications($userId)),
        'unread' => unreadNotificationCount($userId),
        'push' => [
            'configured' => pushIsConfigured(),
            'public_key' => vapidPublicKey(),
            'devices' => countPushSubscriptions($userId),
        ],
    ]);
}

if ($method !== 'POST') {
    jsonResponse(false, t('Method not allowed.'), [], 405);
}

verifyCsrf();

$input = $_POST;
$raw = file_get_contents('php://input');

if (is_string($raw) && $raw !== '' && str_contains((string) ($_SERVER['CONTENT_TYPE'] ?? ''), 'application/json')) {
    $decoded = json_decode($raw, true);

    if (is_array($decoded)) {
        $input = $decoded;
    }
}

$action = (string) ($input['action'] ?? '');

if ($action === 'subscribe') {
    if (!pushIsConfigured()) {
        jsonResponse(false, t('Notifications are not set up on the server yet.'), [], 503);
    }

    $subscription = is_array($input['subscription'] ?? null) ? $input['subscription'] : [];
    $result = savePushSubscription(
        $userId,
        (string) ($subscription['endpoint'] ?? ''),
        (string) ($subscription['keys']['p256dh'] ?? ''),
        (string) ($subscription['keys']['auth'] ?? ''),
        (string) ($_SERVER['HTTP_USER_AGENT'] ?? '')
    );

    jsonResponse($result['success'], $result['message'], ['devices' => countPushSubscriptions($userId)], $result['success'] ? 200 : 422);
}

if ($action === 'unsubscribe') {
    deletePushSubscription($userId, (string) ($input['endpoint'] ?? ''));
    jsonResponse(true, t('Notifications are off for this device.'), ['devices' => countPushSubscriptions($userId)]);
}

if ($action === 'test') {
    $title = t('Notifications are working');
    $body = t('This is a test from {app}. Bill and budget alerts will look like this.', ['app' => appName()]);
    addNotification($userId, $title, $body, url('pages/settings.php#notifications'));
    $delivered = pushToUser($userId, $title, $body, url('pages/settings.php#notifications'));

    jsonResponse(true, $delivered > 0
        ? tn($delivered, 'Test sent to {n} device.', 'Test sent to {n} devices.')
        : t('Test added to your notifications. No device has notifications turned on yet.'), ['delivered' => $delivered]);
}

if ($action === 'read') {
    markNotificationsRead($userId);
    jsonResponse(true, t('Marked as read.'), ['unread' => 0]);
}

jsonResponse(false, t('Unknown action.'), [], 422);
