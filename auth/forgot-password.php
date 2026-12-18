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
            // A second tap within 30 seconds doesn't send another code, so the
            // code already on its way stays the one to type.
            $recentStatement = db()->prepare(
                'SELECT COUNT(*) FROM password_reset_otps
                 WHERE user_id = :user_id
                   AND used_at IS NULL
                   AND created_at >= DATE_SUB(NOW(), INTERVAL 30 SECOND)'
            );
            $recentStatement->execute(['user_id' => $userId]);

            if ((int) $recentStatement->fetchColumn() > 0) {
                $_SESSION['password_reset_email'] = $email;
                $_SESSION['password_reset_otp_verified'] = false;
                setFlash('success', t('A 6-digit OTP has been sent to your email.'));
                redirect('auth/forgot-password.php');
            }

            // At most 5 codes an hour for one account, so nobody can flood
            // the inbox or collect codes to guess at.
            $sendBucket = throttleBucket('otp-send', (string) $userId);
            if (throttleBlocked($sendBucket, 5, 3600)) {
                setFlash('error', t('Too many codes were requested. Please wait an hour and try again.'));
                redirect('auth/forgot-password.php');
            }
            throttleHit($sendBucket);

            $otpCodeToSend = str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT);
            $otpHash = hash('sha256', $otpCodeToSend);

            // Earlier codes that are still valid keep working, so asking for a
            // new code by mistake doesn't break the one already received.
            $deleteExisting = db()->prepare(
                'DELETE FROM password_reset_otps
                 WHERE expires_at < NOW()
                    OR (user_id = :user_id AND used_at IS NOT NULL)'
            );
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
            if (!preg_match('/^\d{6}$/', $otpCode)) {
                $errors[] = t('OTP must be a 6-digit number.');
            }

            // 10 wrong codes in an hour for one account stops further tries,
            // however many codes were sent.
            $guessBucket = throttleBucket('otp-guess', (string) $userId);
            if (!$errors && throttleBlocked($guessBucket, 10, 3600)) {
                $errors[] = t('Too many invalid attempts. Please wait an hour and request a new OTP.');
            }

            if (!$errors) {
                // The same code sent twice (double tap, slow network) counts as
                // verified again instead of failing as "expired".
                $alreadyVerified = db()->prepare(
                    'SELECT id, otp_hash
                     FROM password_reset_otps
                     WHERE user_id = :user_id
                       AND used_at IS NULL
                       AND verified_at IS NOT NULL
                       AND expires_at >= NOW()
                     ORDER BY id DESC'
                );
                $alreadyVerified->execute(['user_id' => $userId]);
                $submittedHashCheck = hash('sha256', $otpCode);

                foreach ($alreadyVerified->fetchAll() as $verifiedRecord) {
                    if (hash_equals((string) $verifiedRecord['otp_hash'], $submittedHashCheck)) {
                        $_SESSION['password_reset_email'] = $email;
                        $_SESSION['password_reset_otp_verified'] = true;
                        redirect('auth/forgot-password.php');
                    }
                }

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
                            throttleHit($guessBucket);
                            $errors[] = t('Invalid OTP. Please try again.');
                        }
                    }

                    if (!$errors && $matchedOtpId > 0) {
                        $verifyOtp = db()->prepare('UPDATE password_reset_otps SET verified_at = NOW() WHERE id = :id');
                        $verifyOtp->execute(['id' => $matchedOtpId]);
                        $_SESSION['password_reset_email'] = $email;
                        $_SESSION['password_reset_otp_verified'] = true;
                        // Load the new password step as its own page, so a refresh
                        // or the back button never sends the code again.
                        redirect('auth/forgot-password.php');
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

                    // Any device signed in with the old password is signed out.
                    signOutOtherDevices($userId, false);
                    throttleClear(throttleBucket('login', $email));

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
        <span class="auth-logo-icon" aria-hidden="true"><img src="<?= e(url('assets/icons/app-logo.svg?v=2')); ?>" alt="" width="40" height="40"></span>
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
                    <input id="otp_code" type="text" name="otp_code" pattern="\d{6}" inputmode="numeric" autocomplete="one-time-code" maxlength="6" required autofocus>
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
        <button class="auth-submit" type="submit" data-loading-button data-loading-text="<?= e(t('Please wait...')); ?>"><?= e($otpVerified ? t('Reset Password') : ($emailInFlow !== '' ? t('Verify OTP') : t('Send OTP'))); ?></button>
    </form>
    <?php if ($emailInFlow !== '' && !$otpVerified): ?>
        <form method="post" class="otp-resend">
            <input type="hidden" name="csrf_token" value="<?= e(csrfToken()); ?>">
            <input type="hidden" name="email" value="<?= e($emailInFlow); ?>">
            <input type="hidden" name="action" value="send_otp">
            <span class="muted"><?= e(t('Didn\'t get the code?')); ?></span>
            <button class="otp-resend-button" type="submit" data-loading-button data-loading-text="<?= e(t('Sending...')); ?>"><?= e(t('Send a new code')); ?></button>
        </form>
    <?php endif; ?>
</div>
<?php require_once __DIR__ . '/../includes/footer.php'; ?>
