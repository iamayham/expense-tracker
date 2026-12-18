<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/functions.php';

requireLogin();
if (isDemoUser()) {
    redirect('index.php');
}

$userId = currentUserId();
$finish = static function (): void {
    $target = $_SESSION['first_login_return'] ?? null;
    unset($_SESSION['first_login_return']);
    redirect(is_array($target) ? billReminderPath($target['id'], $target['due']) : 'index.php');
};
$state = db()->prepare('SELECT first_login_step FROM users WHERE id = ?');
$state->execute([$userId]);
$stored = $state->fetchColumn();
$step = $stored === false ? 2 : (int) $stored;

if ($step >= 2) {
    $finish();
}

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    verifyCsrf();
    $action = (string) ($_POST['setup_action'] ?? '');

    if ($step === 0 && in_array($action, ['reminders', 'skip_reminders'], true)) {
        $inApp = $action === 'reminders' && isset($_POST['notify_reminders']);
        $email = $action === 'reminders' && isset($_POST['notify_bill_email']);
        $save = db()->prepare('UPDATE users SET first_login_step = 1, notify_reminders = ?, notify_bill_email = ? WHERE id = ? AND first_login_step = 0');
        $save->execute([$inApp || $email ? 1 : 0, $email ? 1 : 0, $userId]);
    } elseif ($step === 1 && $action === 'finish') {
        db()->prepare('UPDATE users SET first_login_step = 2 WHERE id = ? AND first_login_step = 1')->execute([$userId]);
        $finish();
    }
    redirect('pages/setup.php');
}

if ($step === 1) {
    $credentials = db()->prepare('SELECT 1 FROM webauthn_credentials WHERE user_id = ? LIMIT 1');
    $credentials->execute([$userId]);
    if ($credentials->fetchColumn() !== false) {
        db()->prepare('UPDATE users SET first_login_step = 2 WHERE id = ? AND first_login_step = 1')->execute([$userId]);
        $finish();
    }
}

$pageTitle = t('Set up your account');
require_once __DIR__ . '/../includes/header.php';
?>
<section class="card settings-card" style="width:100%;max-width:34rem;margin-inline:auto" aria-labelledby="setup-title">
    <div class="settings-card-header">
        <div>
            <p class="eyebrow settings-eyebrow"><?= e($step === 0 ? t('Step 1 of 2') : t('Step 2 of 2')); ?></p>
            <h1 id="setup-title"><?= e($step === 0 ? t('Notifications and reminders') : t('Face or fingerprint sign-in')); ?></h1>
            <p class="muted"><?= e($step === 0 ? t('Choose how to get bill reminders. You can change this in Settings anytime.') : t('Sign in with Face ID, fingerprint or your device lock instead of typing your password. Your face and fingerprint stay on your device.')); ?></p>
        </div>
    </div>
    <?php if ($step === 0): ?>
        <div class="push-card" data-push-card>
            <div class="push-card-text">
                <strong><?= e(t('Notifications on this device')); ?></strong>
                <small class="muted" data-push-status><?= e(t('Checking this browser...')); ?></small>
            </div>
            <div class="push-card-actions">
                <button class="button secondary" type="button" data-push-enable hidden><?= e(t('Turn on')); ?></button>
                <button class="button secondary" type="button" data-push-test hidden><?= e(t('Send a test')); ?></button>
                <button class="button secondary" type="button" data-push-disable hidden><?= e(t('Turn off')); ?></button>
            </div>
            <p class="push-help muted" data-push-ios-help hidden><?= e(t('On iPhone and iPad, first add Expense Tracker to your Home Screen (Share, then Add to Home Screen), then open it from there and turn notifications on.')); ?></p>
        </div>
        <form method="post" class="settings-form">
            <input type="hidden" name="csrf_token" value="<?= e(csrfToken()); ?>">
            <div class="settings-switch-list">
                <label class="settings-switch-row">
                    <span><strong><?= e(t('Bill and budget alerts')); ?></strong><small class="muted"><?= e(t('Show bill and budget alerts in the app and on enabled devices.')); ?></small></span>
                    <span class="switch"><input type="checkbox" name="notify_reminders"><span class="switch-slider"></span></span>
                </label>
                <label class="settings-switch-row">
                    <span><strong><?= e(t('Bill reminder emails')); ?></strong><small class="muted"><?= e(t('Also email me three days before a bill and on the due date when bill alerts are enabled.')); ?></small></span>
                    <span class="switch"><input type="checkbox" name="notify_bill_email"><span class="switch-slider"></span></span>
                </label>
            </div>
            <div class="settings-actions">
                <button class="button" type="submit" name="setup_action" value="reminders"><?= e(t('Continue')); ?></button>
                <button class="button secondary" type="submit" name="setup_action" value="skip_reminders"><?= e(t('Skip for now')); ?></button>
            </div>
        </form>
    <?php else: ?>
        <p class="biometric-message alert alert-error" data-biometric-message hidden></p>
        <div class="settings-actions" data-biometric-supported hidden>
            <button class="button" type="button" data-biometric-setup data-api="<?= e(url('api/webauthn.php')); ?>" data-csrf="<?= e(csrfToken()); ?>"><?= e(t('Turn on for this device')); ?></button>
        </div>
        <p class="muted" data-biometric-unsupported hidden><?= e(t('This device or browser does not support face or fingerprint sign-in.')); ?></p>
        <form method="post" class="settings-form">
            <input type="hidden" name="csrf_token" value="<?= e(csrfToken()); ?>">
            <input type="hidden" name="setup_action" value="finish">
            <div class="settings-actions">
                <button class="button secondary" type="submit"><?= e(t('Skip for now')); ?></button>
            </div>
        </form>
    <?php endif; ?>
</section>
<?php require_once __DIR__ . '/../includes/footer.php'; ?>
