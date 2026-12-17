<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/webauthn.php';

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') {
    jsonResponse(false, t('Method not allowed.'), [], 405);
}

verifyCsrf();

$input = json_decode((string) file_get_contents('php://input'), true);
if (!is_array($input)) {
    $input = $_POST;
}

$action = (string) ($input['action'] ?? '');

try {
    switch ($action) {
        case 'login_options':
            if (isLoggedIn()) {
                jsonResponse(true, '', ['redirect' => url('')]);
            }
            jsonResponse(true, '', ['options' => webauthnLoginOptions()]);

        case 'login_verify':
            if (isLoggedIn()) {
                jsonResponse(true, '', ['redirect' => url('')]);
            }
            $user = webauthnFinishLogin($input);
            completeUserLogin($user, true);
            setFlash('success', t('Welcome back, {name}.', ['name' => $user['name']]));
            jsonResponse(true, '', ['redirect' => url('')]);

        case 'register_options':
        case 'register_verify':
        case 'remove':
            if (!isLoggedIn()) {
                jsonResponse(false, t('Please log in.'), [], 401);
            }
            requireLogin();
            $userId = currentUserId();

            if ($action === 'register_options') {
                jsonResponse(true, '', ['options' => webauthnRegistrationOptions($userId, currentUserName(), currentUserEmail())]);
            }

            if ($action === 'register_verify') {
                webauthnFinishRegistration($userId, $input);
                setFlash('success', t('Face or fingerprint sign-in is on for this device.'));
                jsonResponse(true, t('Face or fingerprint sign-in is on for this device.'));
            }

            $delete = db()->prepare('DELETE FROM webauthn_credentials WHERE id = :id AND user_id = :user_id');
            $delete->execute(['id' => (int) ($input['id'] ?? 0), 'user_id' => $userId]);
            setFlash('success', t('Device removed.'));
            jsonResponse(true, t('Device removed.'));
    }
} catch (PDOException $exception) {
    error_log('WebAuthn database error: ' . $exception->getMessage());
    $message = str_contains($exception->getMessage(), 'Duplicate')
        ? t('This device is already set up.')
        : t('Something went wrong.');
    jsonResponse(false, $message, [], 400);
} catch (Throwable $exception) {
    jsonResponse(false, t($exception->getMessage()), [], 400);
}

jsonResponse(false, t('Unknown action.'), [], 400);
