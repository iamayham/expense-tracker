<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/functions.php';

$billTarget = billReminderTarget($_GET);
$billPath = $billTarget ? billReminderPath($billTarget['id'], $billTarget['due']) : '';
$loginPath = $billTarget ? 'auth/login.php?bill=' . $billTarget['id'] . '&due=' . $billTarget['due'] : 'auth/login.php';

if (isLoggedIn()) {
    redirect($billPath);
}

$errors = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verifyCsrf();

    $email = strtolower(trim($_POST['email'] ?? ''));
    $password = (string) ($_POST['password'] ?? '');
    $rememberMe = ($_POST['remember_me'] ?? '') === '1';

    if (!validateEmail($email)) {
        $errors[] = t('Please enter a valid email address.');
    }

    if ($password === '') {
        $errors[] = t('Password is required.');
    }

    if (!$errors) {
        $statement = db()->prepare('SELECT id, name, email, avatar_url, password_hash, preferred_currency, theme_preference FROM users WHERE email = :email LIMIT 1');
        $statement->execute(['email' => $email]);
        $user = $statement->fetch();

        if (!$user || !password_verify($password, $user['password_hash'])) {
            $errors[] = t('Invalid email or password.');
        } else {
            completeUserLogin($user, $rememberMe);
            setFlash('success', t('Welcome back, {name}.', ['name' => $user['name']]));
            try {
                $setup = db()->prepare('SELECT first_login_step FROM users WHERE id = ?');
                $setup->execute([(int) $user['id']]);
                $setupStep = $setup->fetchColumn();
                if ($setupStep !== false && in_array((int) $setupStep, [0, 1], true) && !isDemoUser()) {
                    $_SESSION['first_login_return'] = $billTarget;
                    redirect('pages/setup.php');
                }
            } catch (PDOException $exception) {
                // An incomplete rollout must not prevent existing sign-ins.
                error_log('First-login setup status could not be read.');
            }
            redirect($billPath);
        }
    }
}

$pageTitle = t('Login');
$showInstallBanner = true;
require_once __DIR__ . '/../includes/header.php';
?>
<div class="card auth-card">
    <?= languageSwitch($loginPath, 'auth-lang-switch'); ?>
    <div class="auth-logo-wrap" aria-label="<?= e(appName()); ?>">
        <span class="auth-logo-icon" aria-hidden="true"><img src="<?= e(url('assets/icons/app-logo.svg?v=2')); ?>" alt="" width="40" height="40"></span>
        <span class="auth-logo-text">
            <span class="auth-logo-expense">Expense</span><span class="auth-logo-tracker">Tracker</span>
        </span>
    </div>
    <div class="auth-header">
        <div>
            <p class="auth-welcome"><?= e(t('Welcome back')); ?> &#128075;</p>
            <h1 class="auth-title"><?= e(t('Login')); ?></h1>
            <p class="auth-subtitle"><?= e(t('Access your modern expense dashboard and stay in control.')); ?></p>
        </div>
    </div>

    <?php if ($errors): ?>
        <div class="alert alert-error">
            <?= e(implode(' ', $errors)); ?>
        </div>
    <?php endif; ?>

    <form method="post">
        <input type="hidden" name="csrf_token" value="<?= e(csrfToken()); ?>">
        <div class="form-grid">
            <div class="field full">
                <label for="email"><?= e(t('Email')); ?></label>
                <input id="email" type="email" name="email" value="<?= old('email'); ?>" required>
            </div>
            <div class="field full">
                <label for="password"><?= e(t('Password')); ?></label>
                <div class="password-field">
                    <input id="password" type="password" name="password" required data-password-input>
                    <button class="password-toggle" type="button" data-password-toggle aria-label="<?= e(t('Show password')); ?>" title="<?= e(t('Show password')); ?>"></button>
                </div>
            </div>
            <div class="field full">
                <label class="remember-checkbox" for="remember_me">
                    <input class="remember-checkbox-input" id="remember_me" type="checkbox" name="remember_me" value="1" <?= ($_SERVER['REQUEST_METHOD'] !== 'POST' || ($_POST['remember_me'] ?? '') === '1') ? 'checked' : ''; ?>>
                    <span><?= e(t('Keep me signed in')); ?></span>
                </label>
            </div>
        </div>
        <p class="auth-link auth-link-right muted"><a href="<?= e(url('auth/forgot-password.php')); ?>"><?= e(t('Forgot password?')); ?></a></p>
        <button class="auth-submit" type="submit"><?= e(t('Login')); ?></button>
    </form>

    <div class="biometric-login" data-biometric-supported hidden>
        <button class="button secondary biometric-button" type="button" data-biometric-login data-api="<?= e(url('api/webauthn.php')); ?>" data-csrf="<?= e(csrfToken()); ?>">
            <svg viewBox="0 0 24 24" fill="none" aria-hidden="true"><path d="M12 11v3m-4.5-2.5a4.5 4.5 0 0 1 9 0V14a8 8 0 0 1-1.2 4.2M7.5 14.5A10 10 0 0 0 9 19m-5-6.5a8 8 0 0 1 14.6-4.5M4 16.5c.4 1 .9 1.9 1.5 2.7M12 17v3.5M20 12.5v1" stroke="currentColor" stroke-width="1.7" stroke-linecap="round"/></svg>
            <?= e(t('Sign in with face or fingerprint')); ?>
        </button>
        <p class="biometric-message alert alert-error" data-biometric-message hidden></p>
    </div>

    <div class="auth-divider"><span><?= e(t('or')); ?></span></div>

    <form method="post" action="<?= e(url('auth/demo.php')); ?>" class="demo-form">
        <input type="hidden" name="csrf_token" value="<?= e(csrfToken()); ?>">
        <button class="button secondary demo-button" type="submit" data-loading-button data-loading-text="<?= e(t('Preparing demo...')); ?>">
            <svg viewBox="0 0 24 24" fill="none" aria-hidden="true"><path d="M8 5.5v13l10-6.5-10-6.5Z" fill="currentColor"/></svg>
            <?= e(t('Try the demo')); ?>
        </button>
        <p class="demo-note muted"><?= e(t('No sign-up. You get a private account with sample data for a day.')); ?></p>
    </form>

    <p class="auth-link muted"><?= e(t('No account yet?')); ?> <a href="<?= e(url('auth/register.php')); ?>"><?= e(t('Create one')); ?></a>.</p>
</div>
<?php require_once __DIR__ . '/../includes/footer.php'; ?>
