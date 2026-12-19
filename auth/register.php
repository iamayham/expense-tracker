<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/functions.php';

requireGuest();

$errors = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verifyCsrf();

    $name = normalizeText($_POST['name'] ?? '');
    $email = strtolower(trim($_POST['email'] ?? ''));
    $password = (string) ($_POST['password'] ?? '');
    $confirmPassword = (string) ($_POST['confirm_password'] ?? '');

    if ($name === '' || mb_strlen($name) < 2) {
        $errors[] = t('Name must be at least 2 characters.');
    }

    if (!validateEmail($email)) {
        $errors[] = t('Please enter a valid email address.');
    }

    if (strlen($password) < 8) {
        $errors[] = t('Password must be at least 8 characters.');
    }

    if ($password !== $confirmPassword) {
        $errors[] = t('Password confirmation does not match.');
    }

    if (!$errors) {
        $existsStatement = db()->prepare('SELECT COUNT(*) FROM users WHERE email = :email');
        $existsStatement->execute(['email' => $email]);

        if ((int) $existsStatement->fetchColumn() > 0) {
            $errors[] = t('An account with this email already exists.');
        }
    }

    if (!$errors) {
        $statement = db()->prepare(
            'INSERT INTO users (name, email, password_hash, preferred_currency, theme_preference, balance, notify_reminders, notify_updates, notify_bill_email, first_login_step, created_at, updated_at)
             VALUES (:name, :email, :password_hash, "USD", "system", 0, 0, 0, 0, 0, NOW(), NOW())'
        );
        $statement->execute([
            'name' => $name,
            'email' => $email,
            'password_hash' => password_hash($password, PASSWORD_DEFAULT),
        ]);

        setFlash('success', t('Registration successful. You can log in now.'));
        redirect('auth/login.php');
    }
}

$pageTitle = t('Register');
require_once __DIR__ . '/../includes/header.php';
?>
<div class="card auth-card">
    <?= languageSwitch('auth/register.php', 'auth-lang-switch'); ?>
    <div class="auth-logo-wrap" aria-label="<?= e(appName()); ?>">
        <span class="auth-logo-icon" aria-hidden="true"><img src="<?= e(url('assets/icons/app-logo.svg?v=2')); ?>" alt="" width="40" height="40"></span>
        <span class="auth-logo-text">
            <span class="auth-logo-expense">Expense</span><span class="auth-logo-tracker">Tracker</span>
        </span>
    </div>
    <div class="auth-header">
        <div>
            <h1 class="auth-title"><?= e(t('Create Account')); ?></h1>
            <p class="auth-subtitle"><?= e(t('Create your account and start tracking spending with clarity.')); ?></p>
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
                <label for="name"><?= e(t('Full Name')); ?></label>
                <input id="name" type="text" name="name" value="<?= old('name'); ?>" required>
            </div>
            <div class="field full">
                <label for="email"><?= e(t('Email')); ?></label>
                <input id="email" type="email" name="email" value="<?= old('email'); ?>" required>
            </div>
            <div class="field">
                <label for="password"><?= e(t('Password')); ?></label>
                <input id="password" type="password" name="password" required>
            </div>
            <div class="field">
                <label for="confirm_password"><?= e(t('Confirm Password')); ?></label>
                <input id="confirm_password" type="password" name="confirm_password" required>
            </div>
        </div>
        <p class="auth-link muted"><?= e(t('Already registered?')); ?> <a href="<?= e(url('auth/login.php')); ?>"><?= e(t('Log in here')); ?></a>.</p>
        <p class="auth-link muted" style="line-height:1.75">
            <?= e(appLang() === 'ar' ? 'قبل إنشاء الحساب، اقرأ:' : 'Before creating an account, read:'); ?>
            <a href="<?= e(url('legal.php')); ?>"><?= e(appLang() === 'ar' ? 'سياسة الخصوصية' : 'Privacy Policy'); ?></a>
            <span aria-hidden="true"> · </span>
            <a href="<?= e(url('legal.php?doc=terms')); ?>"><?= e(appLang() === 'ar' ? 'شروط الاستخدام' : 'Terms of Use'); ?></a>
        </p>
        <button class="auth-submit" type="submit"><?= e(t('Register')); ?></button>
    </form>
</div>
<?php require_once __DIR__ . '/../includes/footer.php'; ?>
