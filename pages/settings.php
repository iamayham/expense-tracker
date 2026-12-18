<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/functions.php';

requireLogin();

$userId = currentUserId();
$errors = [];
$flash = getFlash();
$currencies = availableCurrencies();
$user = getCurrentUser($userId);

if (!$user) {
    setFlash('error', t('User profile could not be loaded.'));
    redirect('auth/login.php');
}

$profileData = [
    'name' => (string) $user['name'],
    'email' => (string) $user['email'],
    'avatar_url' => (string) ($user['avatar_url'] ?? ''),
];

$preferencesData = [
    'preferred_currency' => (string) ($user['preferred_currency'] ?? 'USD'),
    'theme_preference' => (string) ($user['theme_preference'] ?? 'system'),
    'notify_reminders' => (int) ($user['notify_reminders'] ?? 1),
    'notify_updates' => (int) ($user['notify_updates'] ?? 1),
];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verifyCsrf();
    $action = $_POST['action'] ?? '';

    if ($action === 'profile') {
        $profileData = [
            'name' => normalizeText($_POST['name'] ?? ''),
            'email' => strtolower(trim($_POST['email'] ?? '')),
            'avatar_url' => (string) ($user['avatar_url'] ?? ''),
        ];
        $result = updateProfileForUser($userId, $_POST);

        if ($result['success']) {
            setFlash('success', $result['message'] ?? t('Profile updated successfully'));
            redirect('pages/settings.php');
        }

        $errors = $result['errors'] ?? [];
    }

    if ($action === 'profile_photo' || $action === 'remove_profile_photo') {
        $file = $action === 'profile_photo' ? ($_FILES['avatar_file'] ?? []) : null;
        $result = updateProfilePhotoForUser($userId, $file);
        setFlash(
            $result['success'] ? 'success' : 'error',
            $result['message'] ?? implode(' ', $result['errors'] ?? [])
        );
        redirect('pages/settings.php#profile-photo');
    }

    if ($action === 'security') {
        $result = updatePasswordForUser(
            $userId,
            (string) ($_POST['password'] ?? ''),
            (string) ($_POST['confirm_password'] ?? '')
        );

        if ($result['success']) {
            setFlash('success', $result['message'] ?? t('Password updated'));
            redirect('pages/settings.php');
        }

        $errors = $result['errors'] ?? [];
    }

    if ($action === 'preferences') {
        $preferencesData['preferred_currency'] = strtoupper(trim($_POST['preferred_currency'] ?? 'USD'));
        $preferencesData['theme_preference'] = (string) ($_POST['theme_preference'] ?? 'system');
        $result = updatePreferencesForUser(
            $userId,
            $preferencesData['preferred_currency'],
            $preferencesData['theme_preference']
        );

        if ($result['success']) {
            setFlash('success', $result['message'] ?? t('Preferences saved'));
            redirect('pages/settings.php');
        }

        $errors = $result['errors'] ?? [];
    }

    if ($action === 'notifications') {
        $notifyReminders = isset($_POST['notify_reminders']) ? 1 : 0;
        $notifyUpdates = isset($_POST['notify_updates']) ? 1 : 0;

        $preferencesData['notify_reminders'] = $notifyReminders;
        $preferencesData['notify_updates'] = $notifyUpdates;

        $result = updateNotificationPreferencesForUser($userId, $notifyReminders === 1, $notifyUpdates === 1);
        setFlash($result['success'] ? 'success' : 'error', $result['message'] ?? implode(' ', $result['errors'] ?? ['Unable to save notifications.']));
        redirect('pages/settings.php');
    }

    if ($action === 'delete_account') {
        $result = deleteAccountForUser(
            $userId,
            (string) ($_POST['delete_confirmation'] ?? ''),
            (string) ($_POST['current_password'] ?? '')
        );

        if ($result['success']) {
            redirect('auth/register.php');
        }

        $errors = $result['errors'] ?? [];
    }
}

$biometricStatement = db()->prepare('SELECT id, label, created_at FROM webauthn_credentials WHERE user_id = :user_id ORDER BY id');
$biometricStatement->execute(['user_id' => currentUserId()]);
$biometricDevices = $biometricStatement->fetchAll();

$pageTitle = t('Settings');
$pageSubtitle = t('Manage your profile, preferences, and account security');
require_once __DIR__ . '/../includes/header.php';
?>
<?php if ($errors): ?>
    <div class="toast-trigger" data-toast-message="<?= e(implode(' ', $errors)); ?>" data-toast-type="error" hidden></div>
<?php endif; ?>

<div class="settings-grid section-gap">
    <section class="card settings-card settings-card-wide">
        <div class="settings-card-header">
            <div>
                <p class="eyebrow settings-eyebrow"><?= e(t('Profile Settings')); ?></p>
                <h2><?= e(t('Personal Information')); ?></h2>
                <p class="muted"><?= e(t('Keep your account details current and personalize your profile.')); ?></p>
            </div>
        </div>

        <section class="profile-photo-settings" id="profile-photo" aria-labelledby="profile-photo-title" data-profile-photo>
            <div class="profile-photo-summary">
                <div class="settings-avatar-preview" aria-hidden="true">
                    <?php if (($profileData['avatar_url'] ?? '') !== ''): ?>
                        <img src="<?= e($profileData['avatar_url']); ?>" alt="">
                    <?php else: ?>
                        <span><?= e(mb_strtoupper(mb_substr($profileData['name'], 0, 1))); ?></span>
                    <?php endif; ?>
                    <img alt="" data-photo-preview hidden>
                </div>
                <div class="profile-photo-meta">
                    <h3 id="profile-photo-title"><?= e(t('Profile photo')); ?></h3>
                    <?php if (isDemoUser()): ?>
                        <p class="field-note"><?= e(t('Profile photos are available on personal accounts only.')); ?></p>
                    <?php else: ?>
                        <div class="profile-photo-options">
                            <button class="button secondary" type="button" data-photo-choose hidden><?= e(t($profileData['avatar_url'] !== '' ? 'Change photo' : 'Choose a photo')); ?></button>
                            <?php if ($profileData['avatar_url'] !== ''): ?>
                                <form method="post" class="profile-photo-remove" data-photo-remove>
                                    <input type="hidden" name="csrf_token" value="<?= e(csrfToken()); ?>">
                                    <input type="hidden" name="action" value="remove_profile_photo">
                                    <button class="text-button profile-photo-remove-button" type="submit"><?= e(t('Remove photo')); ?></button>
                                </form>
                            <?php endif; ?>
                        </div>
                    <?php endif; ?>
                </div>
            </div>
            <?php if (!isDemoUser()): ?>
                <form method="post" enctype="multipart/form-data" class="profile-photo-form">
                    <input type="hidden" name="csrf_token" value="<?= e(csrfToken()); ?>">
                    <input type="hidden" name="action" value="profile_photo">
                    <input type="hidden" name="MAX_FILE_SIZE" value="2097152">
                    <label for="settings-avatar-file" data-photo-native><?= e(t('Choose a photo')); ?></label>
                    <input id="settings-avatar-file" type="file" name="avatar_file"
                           accept="image/jpeg,image/png,image/webp" aria-describedby="profile-photo-hint" required>
                    <p class="field-note" id="profile-photo-hint"><?= e(t('JPG, PNG, or WebP, up to 2 MB.')); ?></p>
                    <p class="field-note profile-photo-filename" data-photo-filename aria-live="polite" hidden></p>
                    <div class="profile-photo-options" data-photo-actions>
                        <button class="button" type="submit"><?= e(t('Save photo')); ?></button>
                        <button class="button secondary" type="button" data-photo-cancel hidden><?= e(t('Cancel')); ?></button>
                    </div>
                </form>
            <?php endif; ?>
        </section>

        <form method="post" class="settings-form" data-settings-form>
            <input type="hidden" name="csrf_token" value="<?= e(csrfToken()); ?>">
            <input type="hidden" name="action" value="profile">

            <div class="form-grid">
                <div class="field">
                    <label for="settings-name"><?= e(t('Name')); ?></label>
                    <input id="settings-name" type="text" name="name" value="<?= e($profileData['name']); ?>" required>
                </div>
                <div class="field">
                    <label for="settings-email"><?= e(t('Email')); ?></label>
                    <input id="settings-email" type="email" name="email" value="<?= e($profileData['email']); ?>" required>
                </div>
            </div>

            <div class="settings-actions">
                <button class="button" type="submit" data-loading-button data-loading-text="<?= e(t('Saving...')); ?>"><?= e(t('Save Profile')); ?></button>
            </div>
        </form>
    </section>

    <section class="card settings-card" id="biometric">
        <div class="settings-card-header">
            <div>
                <p class="eyebrow settings-eyebrow"><?= e(t('Security')); ?></p>
                <h2><?= e(t('Face or fingerprint sign-in')); ?></h2>
                <p class="muted"><?= e(t('Sign in with Face ID, fingerprint or your device lock instead of typing your password. Your face and fingerprint stay on your device.')); ?></p>
            </div>
        </div>
        <?php if ($biometricDevices): ?>
            <ul class="biometric-devices">
                <?php foreach ($biometricDevices as $device): ?>
                    <li>
                        <span>
                            <strong><?= e((string) ($device['label'] !== '' ? $device['label'] : t('This device'))); ?></strong>
                            <small class="muted"><?= e(t('Added {date}', ['date' => formatDate((string) $device['created_at'])])); ?></small>
                        </span>
                        <button class="button secondary small" type="button" data-biometric-remove="<?= (int) $device['id']; ?>" data-api="<?= e(url('api/webauthn.php')); ?>" data-csrf="<?= e(csrfToken()); ?>"><?= e(t('Remove')); ?></button>
                    </li>
                <?php endforeach; ?>
            </ul>
        <?php endif; ?>
        <p class="biometric-message alert alert-error" data-biometric-message hidden></p>
        <div class="settings-actions" data-biometric-supported hidden>
            <button class="button" type="button" data-biometric-setup data-api="<?= e(url('api/webauthn.php')); ?>" data-csrf="<?= e(csrfToken()); ?>"><?= e($biometricDevices ? t('Add this device') : t('Turn on for this device')); ?></button>
        </div>
        <p class="muted" data-biometric-unsupported hidden><?= e(t('This device or browser does not support face or fingerprint sign-in.')); ?></p>
    </section>

    <section class="card settings-card">
        <div class="settings-card-header">
            <div>
                <p class="eyebrow settings-eyebrow"><?= e(t('Security')); ?></p>
                <h2><?= e(t('Change Password')); ?></h2>
                <p class="muted"><?= e(t('Use a strong password to keep your account protected.')); ?></p>
            </div>
        </div>

        <form method="post" class="settings-form" data-settings-form>
            <input type="hidden" name="csrf_token" value="<?= e(csrfToken()); ?>">
            <input type="hidden" name="action" value="security">

            <div class="form-grid">
                <div class="field full">
                    <label for="settings-password"><?= e(t('New Password')); ?></label>
                    <div class="password-field">
                        <input id="settings-password" type="password" name="password" minlength="8" required data-password-input>
                        <button class="password-toggle" type="button" data-password-toggle aria-label="<?= e(t('Show password')); ?>" title="<?= e(t('Show password')); ?>"></button>
                    </div>
                    <small class="field-note"><?= e(t('Use at least 8 characters.')); ?></small>
                </div>
                <div class="field full">
                    <label for="settings-confirm-password"><?= e(t('Confirm Password')); ?></label>
                    <div class="password-field">
                        <input id="settings-confirm-password" type="password" name="confirm_password" minlength="8" required data-password-input>
                        <button class="password-toggle" type="button" data-password-toggle aria-label="<?= e(t('Show password')); ?>" title="<?= e(t('Show password')); ?>"></button>
                    </div>
                </div>
            </div>

            <div class="settings-actions">
                <button class="button" type="submit" data-loading-button data-loading-text="<?= e(t('Updating...')); ?>"><?= e(t('Update Password')); ?></button>
            </div>
        </form>
    </section>

    <section class="card settings-card">
        <div class="settings-card-header">
            <div>
                <p class="eyebrow settings-eyebrow"><?= e(t('Preferences')); ?></p>
                <h2><?= e(t('Workspace Preferences')); ?></h2>
                <p class="muted"><?= e(t('Choose how your dashboard feels and displays money.')); ?></p>
            </div>
        </div>

        <form method="post" class="settings-form" data-settings-form data-theme-form>
            <input type="hidden" name="csrf_token" value="<?= e(csrfToken()); ?>">
            <input type="hidden" name="action" value="preferences">

            <div class="form-grid">
                <div class="field">
                    <label for="settings-currency"><?= e(t('Currency')); ?></label>
                    <select id="settings-currency" name="preferred_currency">
                        <?php foreach ($currencies as $code => $label): ?>
                            <option value="<?= e($code); ?>" <?= $preferencesData['preferred_currency'] === $code ? 'selected' : ''; ?>>
                                <?= e($label); ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="field">
                    <span class="field-label"><?= e(t('Language')); ?></span>
                    <?= languageSwitch('pages/settings.php'); ?>
                    <small class="field-note"><?= e(t('Your choice is saved to your account.')); ?></small>
                </div>
                <div class="field">
                    <label><?= e(t('Theme')); ?></label>
                    <div class="radio-group">
                        <label class="radio-pill">
                            <input type="radio" name="theme_preference" value="system" <?= $preferencesData['theme_preference'] === 'system' ? 'checked' : ''; ?> data-theme-option>
                            <span><?= e(t('Same as phone')); ?></span>
                        </label>
                        <label class="radio-pill">
                            <input type="radio" name="theme_preference" value="light" <?= $preferencesData['theme_preference'] === 'light' ? 'checked' : ''; ?> data-theme-option>
                            <span><?= e(t('Light')); ?></span>
                        </label>
                        <label class="radio-pill">
                            <input type="radio" name="theme_preference" value="dark" <?= $preferencesData['theme_preference'] === 'dark' ? 'checked' : ''; ?> data-theme-option>
                            <span><?= e(t('Dark')); ?></span>
                        </label>
                    </div>
                </div>
            </div>

            <div class="settings-actions">
                <button class="button" type="submit" data-loading-button data-loading-text="<?= e(t('Saving...')); ?>"><?= e(t('Save Preferences')); ?></button>
            </div>
        </form>
        <div class="settings-actions" style="margin-top:0.5rem;">
            <a class="button secondary" href="<?= e(url('api/export.php')); ?>"><?= e(t('Export Data')); ?></a>
        </div>
    </section>

    <section class="card settings-card" id="notifications">
        <div class="settings-card-header">
            <div>
                <p class="eyebrow settings-eyebrow"><?= e(t('Notifications')); ?></p>
                <h2><?= e(t('Alerts and summaries')); ?></h2>
                <p class="muted"><?= e(t('Get a heads-up before you overspend, on your phone, your computer and by email.')); ?></p>
            </div>
        </div>

        <div class="push-card" data-push-card>
            <div class="push-card-text">
                <strong><?= e(t('Notifications on this device')); ?></strong>
                <small class="muted" data-push-status><?= e(t('Checking this browser...')); ?></small>
            </div>
            <div class="push-card-actions">
                <button class="button" type="button" data-push-enable hidden><?= e(t('Turn on')); ?></button>
                <button class="button secondary" type="button" data-push-test hidden><?= e(t('Send a test')); ?></button>
                <button class="button secondary" type="button" data-push-disable hidden><?= e(t('Turn off')); ?></button>
            </div>
            <p class="push-help muted" data-push-ios-help hidden><?= e(t('On iPhone and iPad, first add Expense Tracker to your Home Screen (Share, then Add to Home Screen), then open it from there and turn notifications on.')); ?></p>
        </div>

        <form method="post" class="settings-form" data-settings-form>
            <input type="hidden" name="csrf_token" value="<?= e(csrfToken()); ?>">
            <input type="hidden" name="action" value="notifications">

            <div class="settings-switch-list">
                <label class="settings-switch-row">
                    <span>
                        <strong><?= e(t('Bill and budget alerts')); ?></strong>
                        <small class="muted"><?= e(t('A reminder 3 days before a bill is due and on the day, and a heads-up when this month\'s spending reaches 80% and 100% of your income. Sent as a notification and an email.')); ?></small>
                    </span>
                    <span class="switch">
                        <input type="checkbox" name="notify_reminders" <?= (int) $preferencesData['notify_reminders'] === 1 ? 'checked' : ''; ?>>
                        <span class="switch-slider"></span>
                    </span>
                </label>

                <label class="settings-switch-row">
                    <span>
                        <strong><?= e(t('Monthly summary email')); ?></strong>
                        <small class="muted"><?= e(t('At the start of each month: what you spent, what you earned and your top categories.')); ?></small>
                    </span>
                    <span class="switch">
                        <input type="checkbox" name="notify_updates" <?= (int) $preferencesData['notify_updates'] === 1 ? 'checked' : ''; ?>>
                        <span class="switch-slider"></span>
                    </span>
                </label>
            </div>

            <div class="settings-actions">
                <button class="button" type="submit" data-loading-button data-loading-text="<?= e(t('Saving...')); ?>"><?= e(t('Save Notifications')); ?></button>
            </div>
        </form>
    </section>

    <section class="card settings-card danger-zone-card settings-card-wide">
        <div class="settings-card-header">
            <div>
                <p class="eyebrow settings-eyebrow settings-eyebrow-danger"><?= e(t('Danger Zone')); ?></p>
                <h2><?= e(t('Delete Account')); ?></h2>
                <p class="muted"><?= e(t('This permanently removes your account, categories, and expenses.')); ?></p>
            </div>
        </div>

        <form method="post" class="settings-form" data-settings-form id="deleteAccountForm">
            <input type="hidden" name="csrf_token" value="<?= e(csrfToken()); ?>">
            <input type="hidden" name="action" value="delete_account">

            <div class="form-grid">
                <div class="field full">
                    <label for="delete-confirmation"><?= e(t('Type DELETE to confirm')); ?></label>
                    <input id="delete-confirmation" type="text" name="delete_confirmation" placeholder="DELETE">
                </div>
                <div class="field full">
                    <label for="delete-password"><?= e(t('Current Password')); ?></label>
                    <div class="password-field">
                        <input id="delete-password" type="password" name="current_password" required data-password-input>
                        <button class="password-toggle" type="button" data-password-toggle aria-label="<?= e(t('Show password')); ?>" title="<?= e(t('Show password')); ?>"></button>
                    </div>
                </div>
            </div>

            <div class="settings-danger-banner">
                <strong><?= e(t('Warning:')); ?></strong> <?= e(t('This action cannot be undone.')); ?>
            </div>

            <div class="settings-actions">
                <button class="button danger" type="button" id="openDeleteAccountModal"><?= e(t('Delete Account')); ?></button>
            </div>
        </form>
    </section>
</div>

<div class="modal-backdrop" id="deleteAccountModal" hidden>
    <div class="modal-card modal-card-sm" role="dialog" aria-modal="true" aria-labelledby="deleteAccountModalTitle">
        <div class="modal-header">
            <div>
                <h3 id="deleteAccountModalTitle"><?= e(t('Delete account?')); ?></h3>
                <p class="muted"><?= e(t('This will permanently remove your profile, categories, and expenses.')); ?></p>
            </div>
            <button class="modal-close" type="button" data-modal-close aria-label="<?= e(t('Close delete account modal')); ?>">×</button>
        </div>
        <div class="settings-danger-banner">
            <?= e(t('Type')); ?> <strong>DELETE</strong> <?= e(t('and enter your current password before continuing.')); ?>
        </div>
        <div class="modal-actions">
            <button class="button secondary" type="button" data-modal-close><?= e(t('Cancel')); ?></button>
            <button class="button danger" type="button" id="confirmDeleteAccount" data-loading-button data-loading-text="<?= e(t('Deleting...')); ?>"><?= e(t('Yes, Delete Account')); ?></button>
        </div>
    </div>
</div>
<?php require_once __DIR__ . '/../includes/footer.php'; ?>
