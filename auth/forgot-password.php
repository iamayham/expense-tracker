<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/functions.php';

requireGuest();

$errors = [];
$emailInFlow = '';
$otpVerified = false;

if (isset($_SESSION['password_reset_email']) && validateEmail((string) $_SESSION['password_reset_email'])) {
    $emailInFlow = (string) $_SESSION['password_reset_email'];
}

if (isset($_SESSION['password_reset_otp_verified']) && $_SESSION['password_reset_otp_verified'] === true) {
    $otpVerified = true;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verifyCsrf();

    $email = strtolower(trim($_POST['email'] ?? ''));
    $otpCode = trim((string) ($_POST['otp_code'] ?? ''));
    $password = (string) ($_POST['password'] ?? '');
    $confirmPassword = (string) ($_POST['confirm_password'] ?? '');
    $action = (string) ($_POST['action'] ?? 'send_otp');

    if (!validateEmail($email)) {
        $errors[] = t('Please enter a valid email address.');
    }

    if (!$errors) {
        $statement = db()->prepare('SELECT id, name, email FROM users WHERE email = :email LIMIT 1');
        $statement->execute(['email' => $email]);
        $user = $statement->fetch();
        $userId = (int) ($user['id'] ?? 0);

        if ($userId <= 0) {
            unset($_SESSION['password_reset_email'], $_SESSION['password_reset_otp_verified']);
            $errors[] = t('No account was found for that email address.');
        } elseif ($action === 'send_otp') {
            $otpCodeToSend = str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT);
            $otpHash = hash('sha256', $otpCodeToSend);

            $deleteExisting = db()->prepare('DELETE FROM password_reset_otps WHERE user_id = :user_id OR expires_at < NOW()');
            $deleteExisting->execute(['user_id' => $userId]);

            $insertOtp = db()->prepare(
                'INSERT INTO password_reset_otps (user_id, otp_hash, expires_at, created_at)
                 VALUES (:user_id, :otp_hash, DATE_ADD(NOW(), INTERVAL 10 MINUTE), NOW())'
            );
            $insertOtp->execute([
                'user_id' => $userId,
                'otp_hash' => $otpHash,
            ]);

            if (!sendPasswordResetOtpEmail((string) $user['email'], (string) ($user['name'] ?? ''), $otpCodeToSend)) {
                $rollbackOtp = db()->prepare('DELETE FROM password_reset_otps WHERE user_id = :user_id AND used_at IS NULL');
                $rollbackOtp->execute(['user_id' => $userId]);
                $errors[] = t('Unable to send OTP email right now. Please check Brevo API settings and try again.');
            } else {
                $_SESSION['password_reset_email'] = $email;
                $_SESSION['password_reset_otp_verified'] = false;
                setFlash('success', t('A 6-digit OTP has been sent to your email.'));
                redirect('auth/forgot-password.php');
            }
        } elseif ($action === 'verify_otp') {
            if ($emailInFlow === '' || $emailInFlow !== $email) {
                $errors[] = t('Please request a new OTP for this email address.');
            }

            if (!preg_match('/^\d{6}$/', $otpCode)) {
                $errors[] = t('OTP must be a 6-digit number.');
            }

            if (!$errors) {
                $otpStatement = db()->prepare(
                    'SELECT id, otp_hash, attempts
                     FROM password_reset_otps
                     WHERE user_id = :user_id
                       AND used_at IS NULL
                       AND verified_at IS NULL
                       AND expires_at >= NOW()
                     ORDER BY id DESC'
                );
                $otpStatement->execute(['user_id' => $userId]);
                $otpRecords = $otpStatement->fetchAll();

                if (!$otpRecords) {
                    $errors[] = t('OTP is invalid or expired. Please request a new one.');
                } else {
                    $matchedOtpId = 0;
                    $latestRecord = $otpRecords[0];
                    $latestAttempts = (int) ($latestRecord['attempts'] ?? 0);

                    if ($latestAttempts >= 5) {
                        $errors[] = t('Too many invalid attempts. Please request a new OTP.');
                    } else {
                        $submittedHash = hash('sha256', $otpCode);

                        foreach ($otpRecords as $otpRecord) {
                            if (hash_equals((string) $otpRecord['otp_hash'], $submittedHash)) {
                                $matchedOtpId = (int) $otpRecord['id'];
                                break;
                            }
                        }

                        if ($matchedOtpId <= 0) {
                            $increment = db()->prepare('UPDATE password_reset_otps SET attempts = attempts + 1 WHERE id = :id');
                            $increment->execute(['id' => (int) $latestRecord['id']]);
                            $errors[] = t('Invalid OTP. Please try again.');
                        }
                    }

                    if (!$errors && $matchedOtpId > 0) {
                        $verifyOtp = db()->prepare('UPDATE password_reset_otps SET verified_at = NOW() WHERE id = :id');
                        $verifyOtp->execute(['id' => $matchedOtpId]);
                        $_SESSION['password_reset_email'] = $email;
                        $_SESSION['password_reset_otp_verified'] = true;
                        $emailInFlow = $email;
                        $otpVerified = true;
                    }
                }
            }
        } elseif ($action === 'reset_password') {
            if (!$otpVerified || $emailInFlow === '' || $emailInFlow !== $email) {
                $errors[] = t('Please verify OTP before resetting your password.');
            }

            if (strlen($password) < 8) {
                $errors[] = t('Password must be at least 8 characters.');
            }

            if ($password !== $confirmPassword) {
                $errors[] = t('Password confirmation does not match.');
            }

            if (!$errors) {
                $otpStatement = db()->prepare(
                    'SELECT id
                     FROM password_reset_otps
                     WHERE user_id = :user_id
                       AND used_at IS NULL
                       AND verified_at IS NOT NULL
                       AND expires_at >= NOW()
                     ORDER BY id DESC
                     LIMIT 1'
                );
                $otpStatement->execute(['user_id' => $userId]);
                $verifiedOtp = $otpStatement->fetch();

                if (!$verifiedOtp) {
                    $errors[] = t('OTP session expired. Please request and verify a new OTP.');
                } else {
                    $update = db()->prepare(
                        'UPDATE users
                         SET password_hash = :password_hash, updated_at = NOW()
                         WHERE id = :id'
                    );
                    $update->execute([
                        'password_hash' => password_hash($password, PASSWORD_DEFAULT),
                        'id' => $userId,
                    ]);

                    $markUsed = db()->prepare('UPDATE password_reset_otps SET used_at = NOW() WHERE id = :id');
                    $markUsed->execute(['id' => (int) $verifiedOtp['id']]);

                    unset($_SESSION['password_reset_email'], $_SESSION['password_reset_otp_verified']);
                    setFlash('success', t('Password reset successful. You can log in now.'));
                    redirect('auth/login.php');
                }
            }
        }
    }
}

$pageTitle = t('Forgot Password');
require_once __DIR__ . '/../includes/header.php';
?>
<div class="card auth-card">
    <?= languageSwitch('auth/forgot-password.php', 'auth-lang-switch'); ?>
    <div class="auth-logo-wrap" aria-label="<?= e(appName()); ?>">
        <span class="auth-logo-icon" aria-hidden="true">
            <svg viewBox="0 0 24 24" fill="none">
                <path d="M6.5 4.5h8A2.5 2.5 0 0 1 17 7v10.5H6.5A2.5 2.5 0 0 1 4 15V7a2.5 2.5 0 0 1 2.5-2.5Z" stroke="currentColor" stroke-width="1.8" stroke-linejoin="round"/>
                <path d="M8 9h5.5M8 12h4M8 15h3" stroke="currentColor" stroke-width="1.8" stroke-linecap="round"/>
                <path d="M18.5 8.5v6M21 10.5v4M16 12v2" stroke="#22c55e" stroke-width="1.8" stroke-linecap="round"/>
                <circle cx="15.5" cy="15.5" r="3.5" fill="#22c55e"/>
                <path d="M15.5 13.9v3.2M16.7 14.8c0-.44-.47-.8-1.05-.8-.58 0-1.05.36-1.05.8s.47.8 1.05.8c.58 0 1.05.36 1.05.8s-.47.8-1.05.8c-.58 0-1.05-.36-1.05-.8" stroke="#ffffff" stroke-width="1.2" stroke-linecap="round"/>
            </svg>
        </span>
        <span class="auth-logo-text">
            <span class="auth-logo-expense">Expense</span><span class="auth-logo-tracker">Tracker</span>
        </span>
    </div>
    <div class="auth-header">
        <div>
            <h1 class="auth-title"><?= e(t('Reset Password')); ?></h1>
            <p class="auth-subtitle"><?= e(t('Enter your email, verify the OTP sent to you, then choose a new password.')); ?></p>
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
                <input
                    id="email"
                    type="email"
                    name="email"
                    value="<?= e($emailInFlow !== '' ? $emailInFlow : old('email')); ?>"
                    <?= $emailInFlow !== '' ? 'readonly' : '' ?>
                    required
                >
            </div>
            <?php if ($emailInFlow !== '' && !$otpVerified): ?>
                <div class="field full">
                    <label for="otp_code"><?= e(t('OTP Code')); ?></label>
                    <input id="otp_code" type="text" name="otp_code" pattern="\d{6}" inputmode="numeric" maxlength="6" required>
                </div>
            <?php endif; ?>
            <?php if ($otpVerified): ?>
                <div class="field full">
                    <label for="password"><?= e(t('New Password')); ?></label>
                    <div class="password-field">
                        <input id="password" type="password" name="password" required data-password-input>
                        <button class="password-toggle" type="button" data-password-toggle aria-label="<?= e(t('Show password')); ?>" title="<?= e(t('Show password')); ?>"></button>
                    </div>
                </div>
                <div class="field full">
                    <label for="confirm_password"><?= e(t('Confirm New Password')); ?></label>
                    <div class="password-field">
                        <input id="confirm_password" type="password" name="confirm_password" required data-password-input>
                        <button class="password-toggle" type="button" data-password-toggle aria-label="<?= e(t('Show password')); ?>" title="<?= e(t('Show password')); ?>"></button>
                    </div>
                </div>
            <?php endif; ?>
        </div>
        <?php if ($otpVerified): ?>
            <input type="hidden" name="action" value="reset_password">
        <?php elseif ($emailInFlow !== ''): ?>
            <input type="hidden" name="action" value="verify_otp">
        <?php else: ?>
            <input type="hidden" name="action" value="send_otp">
        <?php endif; ?>
        <p class="auth-link muted"><a href="<?= e(url('auth/login.php')); ?>"><?= e(t('Back to login')); ?></a></p>
        <button class="auth-submit" type="submit"><?= $otpVerified ? t('Reset Password') : ($emailInFlow !== '' ? t('Verify OTP') : t('Send OTP')); ?></button>
    </form>
    <?php if ($emailInFlow !== '' && !$otpVerified): ?>
        <form method="post" style="margin-top:12px;">
            <input type="hidden" name="csrf_token" value="<?= e(csrfToken()); ?>">
            <input type="hidden" name="email" value="<?= e($emailInFlow); ?>">
            <input type="hidden" name="action" value="send_otp">
            <button class="auth-submit" type="submit"><?= e(t('Request New OTP')); ?></button>
        </form>
    <?php endif; ?>
</div>
<?php require_once __DIR__ . '/../includes/footer.php'; ?>
