<?php
declare(strict_types=1);

require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/session.php';

startAppSession($pdo);

require_once __DIR__ . '/i18n.php';

if (!isset($_SESSION['remember_login_checked'])) {
    $_SESSION['remember_login_checked'] = 1;
    tryLoginFromRememberToken();
}

function db(): PDO
{
    global $pdo;

    return $pdo;
}

function appName(): string
{
    return 'Expense Tracker';
}

function currentUserName(): string
{
    return (string) ($_SESSION['user_name'] ?? 'Guest');
}

function currentUserEmail(): string
{
    return (string) ($_SESSION['user_email'] ?? '');
}

function currentUserAvatarUrl(): string
{
    if (array_key_exists('user_avatar_url', $_SESSION)) {
        return trim((string) $_SESSION['user_avatar_url']);
    }

    $userId = (int) ($_SESSION['user_id'] ?? 0);

    if ($userId <= 0) {
        return '';
    }

    try {
        $statement = db()->prepare('SELECT avatar_url FROM users WHERE id = :id LIMIT 1');
        $statement->execute(['id' => $userId]);
        $avatarUrl = trim((string) $statement->fetchColumn());
    } catch (Throwable $exception) {
        return '';
    }

    $_SESSION['user_avatar_url'] = $avatarUrl;

    return $avatarUrl;
}

function currentUserThemePreference(): string
{
    $theme = (string) ($_SESSION['user_theme_preference'] ?? 'system');

    return in_array($theme, ['light', 'dark', 'system'], true) ? $theme : 'system';
}

function currentUserCurrency(): string
{
    $currency = strtoupper((string) ($_SESSION['user_currency'] ?? 'USD'));
    $currencies = availableCurrencies();

    return array_key_exists($currency, $currencies) ? $currency : 'USD';
}

function appBasePath(): string
{
    static $basePath;

    if ($basePath !== null) {
        return $basePath;
    }

    $documentRoot = realpath($_SERVER['DOCUMENT_ROOT'] ?? '') ?: '';
    $appRoot = realpath(__DIR__ . '/..') ?: '';

    if ($documentRoot !== '' && $appRoot !== '' && str_starts_with($appRoot, $documentRoot)) {
        $basePath = str_replace('\\', '/', substr($appRoot, strlen($documentRoot))) ?: '';
    } else {
        $basePath = '';
    }

    return rtrim($basePath, '/');
}

function url(string $path = ''): string
{
    $basePath = appBasePath();
    $normalizedPath = ltrim($path, '/');

    if ($normalizedPath === '') {
        return $basePath !== '' ? $basePath . '/' : '/';
    }

    return ($basePath !== '' ? $basePath : '') . '/' . $normalizedPath;
}

function currentRoute(): string
{
    $requestPath = parse_url($_SERVER['REQUEST_URI'] ?? '', PHP_URL_PATH) ?: '';
    $basePath = appBasePath();

    if ($basePath !== '' && str_starts_with($requestPath, $basePath)) {
        $requestPath = substr($requestPath, strlen($basePath));
    }

    return ltrim($requestPath, '/');
}

function routeIs(string $path): bool
{
    return currentRoute() === ltrim($path, '/');
}

function isLoggedIn(): bool
{
    return isset($_SESSION['user_id']);
}

function rememberCookieName(): string
{
    return 'expense_tracker_remember';
}

function setRememberCookie(string $value, int $expiresAt): void
{
    $secure = isHttpsRequest();
    setcookie(rememberCookieName(), $value, [
        'expires' => $expiresAt,
        'path' => '/',
        'domain' => '',
        'secure' => $secure,
        'httponly' => true,
        'samesite' => 'Lax',
    ]);
}

function clearRememberCookie(): void
{
    setRememberCookie('', time() - 3600);
}

function clearRememberTokenForCurrentCookie(): void
{
    $cookie = (string) ($_COOKIE[rememberCookieName()] ?? '');
    if ($cookie === '' || !str_contains($cookie, ':')) {
        clearRememberCookie();
        return;
    }

    [$selector] = explode(':', $cookie, 2);
    if ($selector !== '') {
        $statement = db()->prepare('DELETE FROM remember_tokens WHERE selector = :selector');
        $statement->execute(['selector' => $selector]);
    }

    clearRememberCookie();
}

function hydrateUserSession(array $user): void
{
    $_SESSION['user_id'] = (int) $user['id'];
    $_SESSION['user_name'] = (string) $user['name'];
    $_SESSION['user_email'] = (string) $user['email'];
    $_SESSION['user_avatar_url'] = (string) ($user['avatar_url'] ?? '');
    $_SESSION['user_currency'] = (string) ($user['preferred_currency'] ?? 'USD');
    $_SESSION['user_theme_preference'] = (string) ($user['theme_preference'] ?? 'system');
}

function createRememberToken(int $userId, int $days = 30): void
{
    $selector = bin2hex(random_bytes(9));
    $validator = bin2hex(random_bytes(32));
    $tokenHash = hash('sha256', $validator);
    $expiresAt = time() + ($days * 86400);

    // Only clear expired tokens, so signing in on one device keeps the others signed in.
    $deleteExpired = db()->prepare('DELETE FROM remember_tokens WHERE expires_at < NOW()');
    $deleteExpired->execute();

    $insert = db()->prepare(
        'INSERT INTO remember_tokens (user_id, selector, token_hash, expires_at)
         VALUES (:user_id, :selector, :token_hash, :expires_at)'
    );
    $insert->execute([
        'user_id' => $userId,
        'selector' => $selector,
        'token_hash' => $tokenHash,
        'expires_at' => date('Y-m-d H:i:s', $expiresAt),
    ]);

    setRememberCookie($selector . ':' . $validator, $expiresAt);
}

function completeUserLogin(array $user, bool $rememberMe = false): void
{
    session_regenerate_id(true);
    hydrateUserSession($user);
    applySavedLanguageForUser((int) $user['id']);

    if ($rememberMe) {
        createRememberToken((int) $user['id']);
        return;
    }

    clearRememberTokenForCurrentCookie();
}

function tryLoginFromRememberToken(): void
{
    if (isLoggedIn()) {
        return;
    }

    $cookie = (string) ($_COOKIE[rememberCookieName()] ?? '');
    if ($cookie === '' || !str_contains($cookie, ':')) {
        return;
    }

    [$selector, $validator] = explode(':', $cookie, 2);
    if ($selector === '' || $validator === '') {
        clearRememberCookie();
        return;
    }

    $statement = db()->prepare(
        'SELECT rt.id, rt.user_id, rt.token_hash, rt.expires_at, u.id AS uid, u.name, u.email, u.avatar_url, u.preferred_currency, u.theme_preference
         FROM remember_tokens rt
         INNER JOIN users u ON u.id = rt.user_id
         WHERE rt.selector = :selector
         LIMIT 1'
    );
    $statement->execute(['selector' => $selector]);
    $record = $statement->fetch();

    if (!$record) {
        // Leave the cookie alone: a parallel request may have just refreshed it.
        return;
    }

    if (strtotime((string) $record['expires_at']) < time()) {
        $delete = db()->prepare('DELETE FROM remember_tokens WHERE id = :id');
        $delete->execute(['id' => (int) $record['id']]);
        clearRememberCookie();
        return;
    }

    if (!hash_equals((string) $record['token_hash'], hash('sha256', $validator))) {
        $deleteAll = db()->prepare('DELETE FROM remember_tokens WHERE user_id = :user_id');
        $deleteAll->execute(['user_id' => (int) $record['user_id']]);
        clearRememberCookie();
        return;
    }

    session_regenerate_id(true);
    hydrateUserSession([
        'id' => (int) $record['uid'],
        'name' => (string) $record['name'],
        'email' => (string) $record['email'],
        'avatar_url' => (string) ($record['avatar_url'] ?? ''),
        'preferred_currency' => (string) ($record['preferred_currency'] ?? 'USD'),
        'theme_preference' => (string) ($record['theme_preference'] ?? 'system'),
    ]);

    // Keep the same token (no rotation) so several tabs or requests at once
    // don't sign each other out.
}

function currentUserId(): int
{
    return (int) ($_SESSION['user_id'] ?? 0);
}

function currentUserExists(): bool
{
    $userId = currentUserId();

    if ($userId <= 0) {
        return false;
    }

    // Checked again every few minutes, not on every click (the database is remote).
    if ((int) ($_SESSION['user_checked_id'] ?? 0) === $userId && (int) ($_SESSION['user_checked_at'] ?? 0) > time() - 300) {
        return true;
    }

    $statement = db()->prepare('SELECT COUNT(*) FROM users WHERE id = :id');
    $statement->execute(['id' => $userId]);
    $exists = (int) $statement->fetchColumn() > 0;

    if ($exists) {
        $_SESSION['user_checked_id'] = $userId;
        $_SESSION['user_checked_at'] = time();
    }

    return $exists;
}

function requireGuest(): void
{
    if (isLoggedIn()) {
        redirect('');
    }
}

function requireLogin(): void
{
    if (!isLoggedIn()) {
        $route = currentRoute();
        if ($route !== '' && $route !== 'index.php') {
            setFlash('info', t('Please log in to continue.'));
        }
        redirect('auth/login.php');
    }

    if (!currentUserExists()) {
        $_SESSION = [];

        if (ini_get('session.use_cookies')) {
            $params = session_get_cookie_params();
            setcookie(session_name(), '', time() - 42000, $params['path'], $params['domain'], (bool) $params['secure'], (bool) $params['httponly']);
        }

        session_destroy();
        session_start();
        setFlash('error', t('Your session expired after a database reset. Please log in again.'));
        redirect('auth/login.php');
    }

    runScheduledNotifications();
    runBillReminders();

    if (($_SESSION['auto_bills_day'] ?? '') !== date('Y-m-d')) {
        $_SESSION['auto_bills_day'] = date('Y-m-d');
        runAutoBills(currentUserId());
    }
}

function redirect(string $path): void
{
    header('Location: ' . url($path));
    exit;
}

function e(?string $value): string
{
    return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
}

function old(string $key, string $default = ''): string
{
    return e($_POST[$key] ?? $default);
}

function setFlash(string $type, string $message): void
{
    $_SESSION['flash'] = [
        'type' => $type,
        'message' => $message,
    ];
}

function getFlash(): ?array
{
    if (!isset($_SESSION['flash'])) {
        return null;
    }

    $flash = $_SESSION['flash'];
    unset($_SESSION['flash']);

    return $flash;
}

function csrfToken(): string
{
    if (empty($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }

    return $_SESSION['csrf_token'];
}

function verifyCsrf(): void
{
    $token = (string) ($_POST['csrf_token'] ?? ($_SERVER['HTTP_X_CSRF_TOKEN'] ?? ''));

    if (hash_equals((string) ($_SESSION['csrf_token'] ?? ''), $token) && $token !== '') {
        return;
    }

    // The request is refused either way. A page opened before the session
    // ended (or a form sent twice after signing in) gets a fresh page with a
    // new token and a short note, instead of a blank error screen.
    $accept = strtolower((string) ($_SERVER['HTTP_ACCEPT'] ?? ''));
    $isApi = isset($_SERVER['HTTP_X_CSRF_TOKEN'])
        || isset($_SERVER['HTTP_X_REQUESTED_WITH'])
        || str_contains($accept, 'application/json')
        || str_contains((string) ($_SERVER['REQUEST_URI'] ?? ''), '/api/');

    if ($isApi) {
        csrfToken();
        setFlash('error', t('Your session expired. Please try again.'));
        http_response_code(419);
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode([
            'success' => false,
            'message' => t('Your session expired. Please refresh the page and try again.'),
            'data' => ['reload' => true],
        ]);
        exit;
    }

    csrfToken();
    setFlash('error', t('Your session expired. Please try again.'));
    $path = (string) (parse_url((string) ($_SERVER['REQUEST_URI'] ?? '/'), PHP_URL_PATH) ?: '/');
    if (!str_starts_with($path, '/') || str_starts_with($path, '//')) {
        $path = '/';
    }
    header('Location: ' . $path, true, 303);
    exit;
}

function formatCurrency(float $amount): string
{
    $currency = currentUserCurrency();
    $symbols = [
        'USD' => '$',
        'SAR' => 'SAR ',
        'PHP' => 'PHP ',
        'EUR' => 'EUR ',
        'GBP' => 'GBP ',
    ];

    $text = ($symbols[$currency] ?? ($currency . ' ')) . number_format($amount, 2);

    // Keep the symbol and the number together inside Arabic sentences.
    return isRtl() ? "\u{2066}" . $text . "\u{2069}" : $text;
}

function formatDate(string $date): string
{
    return formatDateFor(appLang(), $date);
}

function validateEmail(string $email): bool
{
    return (bool) filter_var($email, FILTER_VALIDATE_EMAIL);
}

function sendBrevoTransactionalEmail(string $toEmail, string $toName, string $subject, string $htmlContent): bool
{
    $apiKey = trim((string) (getenv('BREVO_API_KEY') ?: ''));
    $senderEmail = trim((string) (getenv('BREVO_SENDER_EMAIL') ?: 'noreply@trackexpenses.org'));
    $senderName = trim((string) (getenv('BREVO_SENDER_NAME') ?: appName()));

    if ($apiKey === '' || !function_exists('curl_init') || !validateEmail($toEmail) || !validateEmail($senderEmail)) {
        return false;
    }

    $payload = [
        'sender' => ['name' => $senderName, 'email' => $senderEmail],
        'to' => [['name' => $toName !== '' ? $toName : $toEmail, 'email' => $toEmail]],
        'subject' => $subject,
        'htmlContent' => $htmlContent,
    ];

    $ch = curl_init('https://api.brevo.com/v3/smtp/email');
    if ($ch === false) {
        return false;
    }

    curl_setopt_array($ch, [
        CURLOPT_POST => true,
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_TIMEOUT => 15,
        CURLOPT_HTTPHEADER => [
            'accept: application/json',
            'content-type: application/json',
            'api-key: ' . $apiKey,
        ],
        CURLOPT_POSTFIELDS => json_encode($payload, JSON_THROW_ON_ERROR),
    ]);

    $response = curl_exec($ch);
    $httpCode = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $curlError = curl_errno($ch);
    curl_close($ch);

    if ($curlError !== 0) {
        return false;
    }

    if ($response === false) {
        return false;
    }

    return $httpCode >= 200 && $httpCode < 300;
}

function passwordResetEmailContent(string $name, string $otpCode, string $lang): array
{
    $dir = langDir($lang);
    $subject = tl($lang, 'Your Expense Tracker password reset code');
    $paragraph = static fn(string $key): string => '<p style="margin:0 0 14px;">' . e(tl($lang, $key)) . '</p>';
    $greeting = $name !== '' ? tl($lang, 'Hi {name},', ['name' => $name]) : tl($lang, 'Hello,');
    $html = '<div lang="' . e($lang) . '" dir="' . $dir . '" style="background:#eef3f2;padding:24px;color:#17252a;font:16px/1.55 Arial,Tahoma,sans-serif">'
        . '<div style="max-width:480px;margin:auto;background:#fff;border:1px solid #dce8e4;border-top:4px solid #08785c;border-radius:12px;padding:24px">'
        . '<p style="margin:0;color:#08785c;font-weight:700;">' . e(appName()) . '</p>'
        . '<h1 style="margin:10px 0 14px;font-size:23px;">' . e(tl($lang, 'Reset your password')) . '</h1>'
        . '<p style="margin:0 0 14px;">' . e($greeting) . '</p>'
        . $paragraph('Enter this one-time code on the password reset screen:')
        . '<p dir="ltr" style="margin:0 0 14px;padding:12px;background:#edf7f3;text-align:center;font:700 28px monospace;letter-spacing:.25em;">' . e($otpCode) . '</p>'
        . $paragraph('This code expires in 10 minutes. Do not share it.')
        . $paragraph('If you did not request a password reset, you can ignore this email.')
        . '</div></div>';

    return [$subject, $html];
}

function sendPasswordResetOtpEmail(string $email, string $name, string $otpCode, string $lang = 'en'): bool
{
    [$subject, $html] = passwordResetEmailContent($name, $otpCode, $lang === 'ar' ? 'ar' : 'en');
    return sendBrevoTransactionalEmail($email, $name, $subject, $html);
}

function validateAmount($amount): bool
{
    return is_numeric($amount) && (float) $amount >= 0;
}

function validateDate(string $date): bool
{
    $parsed = DateTime::createFromFormat('Y-m-d', $date);

    return $parsed instanceof DateTime && $parsed->format('Y-m-d') === $date;
}

function normalizeText(string $value): string
{
    return trim(preg_replace('/\s+/', ' ', $value) ?? '');
}

function getUserCategories(int $userId, bool $fresh = false): array
{
    static $cache = [];

    if (!$fresh && isset($cache[$userId])) {
        return $cache[$userId];
    }

    $statement = db()->prepare(
        'SELECT id, name, is_default
         FROM categories
         WHERE user_id = :user_id OR is_default = 1
         ORDER BY is_default DESC, name ASC'
    );
    $statement->execute(['user_id' => $userId]);

    return $cache[$userId] = $statement->fetchAll();
}

function getCurrentUser(int $userId): ?array
{
    $statement = db()->prepare(
        'SELECT id, name, email, avatar_url, preferred_currency, theme_preference, balance, notify_reminders, notify_updates, notify_bill_email
         FROM users
         WHERE id = :id
         LIMIT 1'
    );
    $statement->execute(['id' => $userId]);
    $user = $statement->fetch();

    return $user ?: null;
}

function availableCurrencies(): array
{
    return [
        'USD' => 'US Dollar (USD)',
        'SAR' => 'Saudi Riyal (SAR)',
        'PHP' => 'Philippine Peso (PHP)',
        'EUR' => 'Euro (EUR)',
        'GBP' => 'British Pound (GBP)',
    ];
}

function userOwnsCategory(int $userId, int $categoryId): bool
{
    $statement = db()->prepare(
        'SELECT COUNT(*)
         FROM categories
         WHERE id = :id AND (user_id = :user_id OR is_default = 1)'
    );
    $statement->execute([
        'id' => $categoryId,
        'user_id' => $userId,
    ]);

    return (int) $statement->fetchColumn() > 0;
}

function syncUserBalance(int $userId): void
{
    $statement = db()->prepare(
        'UPDATE users
         SET balance = COALESCE((
             SELECT SUM(amount)
             FROM income
             WHERE user_id = :income_user_id
         ), 0) - COALESCE((
             SELECT SUM(amount)
             FROM expenses
             WHERE user_id = :balance_user_id
               AND payment_status = "paid"
         ), 0),
         updated_at = NOW()
         WHERE id = :target_user_id'
    );
    $statement->execute([
        'income_user_id' => $userId,
        'balance_user_id' => $userId,
        'target_user_id' => $userId,
    ]);
}

function jsonResponse(bool $success, string $message, array $data = [], int $statusCode = 200): void
{
    http_response_code($statusCode);
    header('Content-Type: application/json; charset=UTF-8');
    echo json_encode([
        'success' => $success,
        'message' => $message,
        'data' => $data,
    ], JSON_THROW_ON_ERROR);
    exit;
}

function isHttpsRequest(): bool
{
    $host = strtolower((string) ($_SERVER['HTTP_HOST'] ?? ''));

    if (str_contains($host, 'localhost') || str_contains($host, '127.0.0.1')) {
        return true;
    }

    $https = strtolower((string) ($_SERVER['HTTPS'] ?? ''));
    $forwardedProto = strtolower((string) ($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? ''));
    $forwardedSsl = strtolower((string) ($_SERVER['HTTP_X_FORWARDED_SSL'] ?? ''));

    return $https === 'on' || $https === '1' || $forwardedProto === 'https' || $forwardedSsl === 'on';
}

function validateCategoryNameInput(string $name): array
{
    $errors = [];

    if ($name === '') {
        $errors[] = t('Category name is required.');
    }

    if (mb_strlen($name) > 50) {
        $errors[] = t('Category name must not exceed 50 characters.');
    }

    return $errors;
}

function categoryNameExistsForUser(int $userId, string $name, int $ignoreCategoryId = 0): bool
{
    $statement = db()->prepare(
        'SELECT COUNT(*)
         FROM categories
         WHERE user_id = :user_id
           AND LOWER(name) = LOWER(:name)
           AND id <> :id'
    );
    $statement->execute([
        'user_id' => $userId,
        'name' => $name,
        'id' => $ignoreCategoryId,
    ]);

    return (int) $statement->fetchColumn() > 0;
}

function getEditableCategoryForUser(int $userId, int $categoryId): ?array
{
    $statement = db()->prepare(
        'SELECT id, user_id, name, is_default
         FROM categories
         WHERE id = :id
           AND user_id = :user_id
           AND is_default = 0
         LIMIT 1'
    );
    $statement->execute([
        'id' => $categoryId,
        'user_id' => $userId,
    ]);
    $category = $statement->fetch();

    return $category ?: null;
}

function saveCategoryForUser(int $userId, string $rawName, int $categoryId = 0): array
{
    $name = normalizeText($rawName);
    $errors = validateCategoryNameInput($name);

    if (!$errors && categoryNameExistsForUser($userId, $name, $categoryId)) {
        $errors[] = t('You already have a category with this name.');
    }

    if ($errors) {
        return ['success' => false, 'errors' => $errors];
    }

    if ($categoryId > 0) {
        $category = getEditableCategoryForUser($userId, $categoryId);

        if (!$category) {
            return ['success' => false, 'errors' => [t('Only your custom categories can be edited.')]];
        }

        $statement = db()->prepare(
            'UPDATE categories
             SET name = :name, updated_at = NOW()
             WHERE id = :id
               AND user_id = :user_id
               AND is_default = 0'
        );
        $statement->execute([
            'name' => $name,
            'id' => $categoryId,
            'user_id' => $userId,
        ]);

        return ['success' => true, 'message' => t('Category updated successfully.')];
    }

    $statement = db()->prepare(
        'INSERT INTO categories (user_id, name, is_default, created_at, updated_at)
         VALUES (:user_id, :name, 0, NOW(), NOW())'
    );
    $statement->execute([
        'user_id' => $userId,
        'name' => $name,
    ]);

    return ['success' => true, 'message' => t('Category added successfully.')];
}

function deleteCategoryForUser(int $userId, int $categoryId): array
{
    $category = getEditableCategoryForUser($userId, $categoryId);

    if (!$category) {
        return ['success' => false, 'errors' => [t('Only your custom categories can be deleted.')]];
    }

    $statement = db()->prepare(
        'SELECT COUNT(*)
         FROM expenses
         WHERE user_id = :user_id
           AND category_id = :category_id'
    );
    $statement->execute([
        'user_id' => $userId,
        'category_id' => $categoryId,
    ]);

    if ((int) $statement->fetchColumn() > 0) {
        return ['success' => false, 'errors' => [t('This category is used by existing expenses and cannot be deleted.')]];
    }

    $delete = db()->prepare(
        'DELETE FROM categories
         WHERE id = :id
           AND user_id = :user_id
           AND is_default = 0'
    );
    $delete->execute([
        'id' => $categoryId,
        'user_id' => $userId,
    ]);

    return ['success' => true, 'message' => t('Category deleted successfully.')];
}

function validateExpenseInput(int $userId, array $input, bool $isNewExpense = true): array
{
    $errors = [];
    $title = normalizeText((string) ($input['title'] ?? ''));
    $amount = $input['amount'] ?? '';
    $categoryId = (int) ($input['category_id'] ?? 0);
    $expenseDate = (string) ($input['expense_date'] ?? '');
    $paymentStatus = (string) ($input['payment_status'] ?? 'pending');
    $mainCurrency = currentUserCurrency();
    $currency = strtoupper(trim((string) ($input['currency'] ?? $mainCurrency)));

    if (!array_key_exists($currency, availableCurrencies())) {
        $errors[] = t('Please select a valid currency.');
        $currency = $mainCurrency;
    }

    if ($title === '') {
        $errors[] = t('Title is required.');
    }

    if (!validateAmount($amount) || (float) $amount <= 0) {
        $errors[] = t('Amount must be greater than zero.');
    }

    if (!validateDate($expenseDate)) {
        $errors[] = t('Please provide a valid expense date.');
    }

    if (!userOwnsCategory($userId, $categoryId)) {
        $errors[] = t('Please choose a valid category.');
    }

    if (!in_array($paymentStatus, ['paid', 'pending'], true)) {
        $errors[] = t('Please choose a valid payment status.');
    } elseif ($isNewExpense && $expenseDate > date('Y-m-d')) {
        // A new scheduled expense has not been paid yet. Leave existing records alone.
        $paymentStatus = 'pending';
    }

    return [
        'errors' => $errors,
        'data' => [
            'title' => $title,
            'amount' => (float) $amount,
            'category_id' => $categoryId,
            'expense_date' => $expenseDate,
            'payment_status' => $paymentStatus,
            'currency' => $currency,
        ],
    ];
}

function saveExpenseForUser(int $userId, array $input, int $expenseId = 0, array $files = []): array
{
    ensureExtrasSchema();
    $validated = validateExpenseInput($userId, $input, $expenseId <= 0);
    $errors = $validated['errors'];
    $data = $validated['data'];
    [$receiptErrors, $receipt] = readUploadedReceipt($files['receipt'] ?? null);
    $errors = array_merge($errors, $receiptErrors);

    // An amount in another currency is kept as typed and converted to the main currency for totals.
    $mainCurrency = currentUserCurrency();
    $data['original_amount'] = null;
    $data['original_currency'] = null;

    if (!$errors && $data['currency'] !== $mainCurrency) {
        $converted = convertCurrency($data['amount'], $data['currency'], $mainCurrency);

        if ($converted === null || $converted <= 0) {
            $errors[] = t('The exchange rate could not be loaded right now. Please try again in a minute.');
        } else {
            $data['original_amount'] = $data['amount'];
            $data['original_currency'] = $data['currency'];
            $data['amount'] = $converted;
        }
    }

    if ($errors) {
        return ['success' => false, 'errors' => $errors, 'data' => $data];
    }

    $savedMessage = $data['original_currency'] !== null
        ? ' ' . t('{original} is {converted}.', [
            'original' => formatMoneyIn((float) $data['original_amount'], (string) $data['original_currency']),
            'converted' => formatMoneyIn((float) $data['amount'], $mainCurrency),
        ])
        : '';

    if ($expenseId > 0) {
        $existingExpense = getExpenseById($userId, $expenseId);

        if (!$existingExpense) {
            return ['success' => false, 'errors' => [t('Expense not found.')], 'data' => $data];
        }

        $statement = db()->prepare(
            'UPDATE expenses
             SET title = :title,
                 amount = :amount,
                 category_id = :category_id,
                 expense_date = :expense_date,
                 payment_status = :payment_status,
                 original_amount = :original_amount,
                 original_currency = :original_currency,
                 updated_at = NOW()
             WHERE id = :id
               AND user_id = :user_id'
        );
        $statement->execute([
            'title' => $data['title'],
            'amount' => $data['amount'],
            'category_id' => $data['category_id'],
            'expense_date' => $data['expense_date'],
            'payment_status' => $data['payment_status'],
            'original_amount' => $data['original_amount'],
            'original_currency' => $data['original_currency'],
            'id' => $expenseId,
            'user_id' => $userId,
        ]);

        if ($receipt) {
            saveReceiptForExpense($userId, $expenseId, $receipt);
        } elseif (!empty($input['remove_receipt'])) {
            deleteReceiptForExpense($userId, $expenseId);
        }

        syncUserBalance($userId);

        checkBudgetAlerts($userId);
        checkCategoryBudgetAlert($userId, (int) $data['category_id']);

        return ['success' => true, 'message' => t('Expense updated successfully.') . $savedMessage, 'note' => trim($savedMessage), 'data' => $data];
    }

    $statement = db()->prepare(
        'INSERT INTO expenses (user_id, category_id, title, amount, original_amount, original_currency, expense_date, payment_status, created_at, updated_at)
         VALUES (:user_id, :category_id, :title, :amount, :original_amount, :original_currency, :expense_date, :payment_status, NOW(), NOW())'
    );
    $statement->execute([
        'user_id' => $userId,
        'category_id' => $data['category_id'],
        'title' => $data['title'],
        'amount' => $data['amount'],
        'original_amount' => $data['original_amount'],
        'original_currency' => $data['original_currency'],
        'expense_date' => $data['expense_date'],
        'payment_status' => $data['payment_status'],
    ]);
    $newExpenseId = (int) db()->lastInsertId();

    if ($receipt && $newExpenseId > 0) {
        saveReceiptForExpense($userId, $newExpenseId, $receipt);
    }

    syncUserBalance($userId);

    checkBudgetAlerts($userId);
    checkCategoryBudgetAlert($userId, (int) $data['category_id']);

    return ['success' => true, 'message' => t('Expense added successfully.') . $savedMessage, 'note' => trim($savedMessage), 'data' => $data + ['id' => $newExpenseId]];
}

function toggleExpenseStatusForUser(int $userId, int $expenseId): array
{
    $expense = getExpenseById($userId, $expenseId);

    if (!$expense) {
        return ['success' => false, 'errors' => [t('Expense not found.')]];
    }

    $nextStatus = ($expense['payment_status'] ?? 'pending') === 'paid' ? 'pending' : 'paid';
    $statement = db()->prepare(
        'UPDATE expenses
         SET payment_status = :payment_status, updated_at = NOW()
         WHERE id = :id
           AND user_id = :user_id'
    );
    $statement->execute([
        'payment_status' => $nextStatus,
        'id' => $expenseId,
        'user_id' => $userId,
    ]);
    syncUserBalance($userId);

    return ['success' => true, 'message' => t('Payment status updated successfully.'), 'status' => $nextStatus];
}

function deleteExpenseForUser(int $userId, int $expenseId): array
{
    $expense = getExpenseById($userId, $expenseId);

    if (!$expense) {
        return ['success' => false, 'errors' => [t('Expense not found.')]];
    }

    $statement = db()->prepare(
        'DELETE FROM expenses
         WHERE id = :id
           AND user_id = :user_id'
    );
    $statement->execute([
        'id' => $expenseId,
        'user_id' => $userId,
    ]);
    syncUserBalance($userId);

    return ['success' => true, 'message' => t('Expense deleted successfully.')];
}

function listExpensesForUser(int $userId, array $filters = []): array
{
    $filterCategory = (int) ($filters['category_id'] ?? 0);
    $filterFrom = (string) ($filters['from_date'] ?? '');
    $filterTo = (string) ($filters['to_date'] ?? '');
    $filterSearch = normalizeText((string) ($filters['search'] ?? ''));

    ensureExtrasSchema();
    $query = 'SELECT e.id, e.category_id, e.title, e.amount, e.original_amount, e.original_currency, e.expense_date, e.payment_status,
                     c.name AS category_name,
                     EXISTS (SELECT 1 FROM expense_receipts r WHERE r.expense_id = e.id) AS has_receipt
              FROM expenses e
              LEFT JOIN categories c ON c.id = e.category_id
              WHERE e.user_id = :user_id';
    $params = ['user_id' => $userId];

    $status = $filters['payment_status'] ?? '';
    if (in_array($status, ['paid', 'pending'], true)) {
        $query .= ' AND e.payment_status = :payment_status';
        $params['payment_status'] = $status;
    }

    if ($filterCategory > 0) {
        $query .= ' AND e.category_id = :category_id';
        $params['category_id'] = $filterCategory;
    }

    if ($filterFrom !== '' && validateDate($filterFrom)) {
        $query .= ' AND e.expense_date >= :from_date';
        $params['from_date'] = $filterFrom;
    }

    if ($filterTo !== '' && validateDate($filterTo)) {
        $query .= ' AND e.expense_date <= :to_date';
        $params['to_date'] = $filterTo;
    }

    if ($filterSearch !== '') {
        $query .= ' AND (e.title LIKE :search OR c.name LIKE :search)';
        $params['search'] = '%' . $filterSearch . '%';
    }

    $query .= ' ORDER BY e.expense_date DESC, e.id DESC';

    // Optional paging: the expenses page loads a batch at a time.
    $limit = (int) ($filters['limit'] ?? 0);
    if ($limit > 0) {
        $query .= ' LIMIT ' . min($limit, 1000) . ' OFFSET ' . max(0, (int) ($filters['offset'] ?? 0));
    }

    $statement = db()->prepare($query);
    $statement->execute($params);

    return $statement->fetchAll();
}

/** How many expenses the expenses page shows at a time. */
const EXPENSES_BATCH = 50;

function getExpenseSummaryForUser(int $userId): array
{
    $statement = db()->prepare(
        'SELECT
            COALESCE(SUM(amount), 0) AS total_expenses,
            COALESCE(SUM(CASE
                WHEN YEAR(expense_date) = YEAR(CURDATE()) AND MONTH(expense_date) = MONTH(CURDATE())
                THEN amount ELSE 0 END), 0) AS monthly_expenses,
            COALESCE(SUM(CASE WHEN payment_status = "pending" THEN amount ELSE 0 END), 0) AS upcoming_deductions
         FROM expenses
         WHERE user_id = :user_id'
    );
    $statement->execute(['user_id' => $userId]);

    return $statement->fetch() ?: [
        'total_expenses' => 0,
        'monthly_expenses' => 0,
        'upcoming_deductions' => 0,
    ];
}

function validateIncomeInput(array $input): array
{
    $errors = [];
    $title = normalizeText((string) ($input['title'] ?? ''));
    $source = normalizeText((string) ($input['source'] ?? ''));
    $amount = $input['amount'] ?? '';
    $incomeDate = (string) ($input['income_date'] ?? '');

    if ($title === '') {
        $errors[] = t('Title is required.');
    }

    if (!validateAmount($amount) || (float) $amount <= 0) {
        $errors[] = t('Amount must be greater than zero.');
    }

    if (!validateDate($incomeDate)) {
        $errors[] = t('Please provide a valid income date.');
    }

    return [
        'errors' => $errors,
        'data' => [
            'title' => $title,
            'source' => $source,
            'amount' => (float) $amount,
            'income_date' => $incomeDate,
        ],
    ];
}

function saveIncomeForUser(int $userId, array $input, int $incomeId = 0): array
{
    $validated = validateIncomeInput($input);
    $errors = $validated['errors'];
    $data = $validated['data'];

    if ($errors) {
        return ['success' => false, 'errors' => $errors, 'data' => $data];
    }

    if ($incomeId > 0) {
        $existingIncome = getIncomeById($userId, $incomeId);

        if (!$existingIncome) {
            return ['success' => false, 'errors' => [t('Income entry not found.')], 'data' => $data];
        }

        $statement = db()->prepare(
            'UPDATE income
             SET title = :title,
                 source = :source,
                 amount = :amount,
                 income_date = :income_date,
                 updated_at = NOW()
             WHERE id = :id
               AND user_id = :user_id'
        );
        $statement->execute([
            'title' => $data['title'],
            'source' => $data['source'] !== '' ? $data['source'] : null,
            'amount' => $data['amount'],
            'income_date' => $data['income_date'],
            'id' => $incomeId,
            'user_id' => $userId,
        ]);
        syncUserBalance($userId);

        return ['success' => true, 'message' => t('Income updated successfully.'), 'data' => $data];
    }

    $statement = db()->prepare(
        'INSERT INTO income (user_id, title, source, amount, income_date, created_at, updated_at)
         VALUES (:user_id, :title, :source, :amount, :income_date, NOW(), NOW())'
    );
    $statement->execute([
        'user_id' => $userId,
        'title' => $data['title'],
        'source' => $data['source'] !== '' ? $data['source'] : null,
        'amount' => $data['amount'],
        'income_date' => $data['income_date'],
    ]);
    syncUserBalance($userId);

    return ['success' => true, 'message' => t('Income added successfully.'), 'data' => $data];
}

function deleteIncomeForUser(int $userId, int $incomeId): array
{
    $income = getIncomeById($userId, $incomeId);

    if (!$income) {
        return ['success' => false, 'errors' => [t('Income entry not found.')]];
    }

    $statement = db()->prepare(
        'DELETE FROM income
         WHERE id = :id
           AND user_id = :user_id'
    );
    $statement->execute([
        'id' => $incomeId,
        'user_id' => $userId,
    ]);
    syncUserBalance($userId);

    return ['success' => true, 'message' => t('Income deleted successfully.')];
}

function listIncomeForUser(int $userId, array $filters = []): array
{
    $filterFrom = (string) ($filters['from_date'] ?? '');
    $filterTo = (string) ($filters['to_date'] ?? '');

    $query = 'SELECT id, title, source, amount, income_date
              FROM income
              WHERE user_id = :user_id';
    $params = ['user_id' => $userId];

    if ($filterFrom !== '' && validateDate($filterFrom)) {
        $query .= ' AND income_date >= :from_date';
        $params['from_date'] = $filterFrom;
    }

    if ($filterTo !== '' && validateDate($filterTo)) {
        $query .= ' AND income_date <= :to_date';
        $params['to_date'] = $filterTo;
    }

    $query .= ' ORDER BY income_date DESC, id DESC';
    $statement = db()->prepare($query);
    $statement->execute($params);

    return $statement->fetchAll();
}

function getIncomeSummaryForUser(int $userId): array
{
    $statement = db()->prepare(
        'SELECT
            COALESCE(SUM(amount), 0) AS total_income,
            COALESCE(SUM(CASE
                WHEN YEAR(income_date) = YEAR(CURDATE()) AND MONTH(income_date) = MONTH(CURDATE())
                THEN amount ELSE 0 END), 0) AS monthly_income,
            COALESCE(MAX(income_date), NULL) AS latest_income_date
         FROM income
         WHERE user_id = :user_id'
    );
    $statement->execute(['user_id' => $userId]);

    return $statement->fetch() ?: [
        'total_income' => 0,
        'monthly_income' => 0,
        'latest_income_date' => null,
    ];
}

function updateProfileForUser(int $userId, array $input, array $files = []): array
{
    if (isDemoUser()) {
        return ['success' => false, 'errors' => [t('This is a demo account, so profile, password and account changes are turned off. Create your own free account to keep your data.')]];
    }

    $name = normalizeText((string) ($input['name'] ?? ''));
    $email = strtolower(trim((string) ($input['email'] ?? '')));
    $avatarUrl = trim((string) ($input['avatar_url'] ?? ''));
    $avatarMode = (string) ($input['avatar_mode'] ?? 'generated');
    $errors = [];

    if ($name === '' || mb_strlen($name) < 2) {
        $errors[] = t('Name must be at least 2 characters.');
    }

    if (!validateEmail($email)) {
        $errors[] = t('Please enter a valid email address.');
    }

    if ($avatarMode === 'uploaded' && $avatarUrl !== '' && filter_var($avatarUrl, FILTER_VALIDATE_URL) === false) {
        $errors[] = t('Profile picture must be a valid URL.');
    }

    if (!in_array($avatarMode, ['generated', 'uploaded'], true)) {
        $errors[] = t('Please choose a valid avatar option.');
    }

    if (
        isset($files['avatar_file']) &&
        is_array($files['avatar_file']) &&
        ($files['avatar_file']['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE
    ) {
        $fileError = (int) ($files['avatar_file']['error'] ?? UPLOAD_ERR_NO_FILE);

        if ($fileError !== UPLOAD_ERR_OK) {
            $errors[] = t('Profile image upload failed. Please try again.');
        } else {
            $tmpPath = (string) ($files['avatar_file']['tmp_name'] ?? '');
            $mimeType = mime_content_type($tmpPath) ?: '';
            $allowedTypes = [
                'image/jpeg' => 'jpg',
                'image/png' => 'png',
                'image/webp' => 'webp',
            ];

            if (!isset($allowedTypes[$mimeType])) {
                $errors[] = t('Profile image must be JPG, PNG, or WEBP.');
            }

            if ((int) ($files['avatar_file']['size'] ?? 0) > 2 * 1024 * 1024) {
                $errors[] = t('Profile image must be smaller than 2MB.');
            }
        }
    }

    if (!$errors) {
        $existsStatement = db()->prepare('SELECT COUNT(*) FROM users WHERE email = :email AND id <> :id');
        $existsStatement->execute([
            'email' => $email,
            'id' => $userId,
        ]);

        if ((int) $existsStatement->fetchColumn() > 0) {
            $errors[] = t('Another account is already using this email address.');
        }
    }

    if ($errors) {
        return ['success' => false, 'errors' => $errors];
    }

    if (
        isset($files['avatar_file']) &&
        is_array($files['avatar_file']) &&
        ($files['avatar_file']['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_OK
    ) {
        $mimeType = mime_content_type((string) $files['avatar_file']['tmp_name']) ?: '';
        $allowedTypes = [
            'image/jpeg' => 'jpg',
            'image/png' => 'png',
            'image/webp' => 'webp',
        ];
        $extension = $allowedTypes[$mimeType] ?? 'jpg';
        $uploadBaseDir = dirname(__DIR__) . '/uploads';
        $uploadDir = $uploadBaseDir . '/avatars';

        if (!is_dir($uploadBaseDir) && !mkdir($uploadBaseDir, 0775, true) && !is_dir($uploadBaseDir)) {
            return ['success' => false, 'errors' => [t('Could not prepare the uploads folder. Please check folder permissions.')]];
        }

        if (!is_dir($uploadDir) && !mkdir($uploadDir, 0775, true) && !is_dir($uploadDir)) {
            return ['success' => false, 'errors' => [t('Could not prepare the avatar upload folder. Please check folder permissions.')]];
        }

        if (!is_writable($uploadDir)) {
            return ['success' => false, 'errors' => [t('Avatar upload folder is not writable. Please update folder permissions for uploads/avatars.')]];
        }

        $fileName = sprintf('user-%d-%d.%s', $userId, time(), $extension);
        $destinationPath = $uploadDir . '/' . $fileName;

        if (!move_uploaded_file((string) $files['avatar_file']['tmp_name'], $destinationPath)) {
            return ['success' => false, 'errors' => [t('Profile image could not be saved.')]];
        }

        $avatarUrl = url('uploads/avatars/' . $fileName);
        $avatarMode = 'uploaded';
    }

    if ($avatarMode === 'generated') {
        $avatarUrl = '';
    }

    $statement = db()->prepare(
        'UPDATE users
         SET name = :name,
             email = :email,
             avatar_url = :avatar_url,
             updated_at = NOW()
         WHERE id = :id'
    );
    $statement->execute([
        'name' => $name,
        'email' => $email,
        'avatar_url' => $avatarUrl !== '' ? $avatarUrl : null,
        'id' => $userId,
    ]);

    $_SESSION['user_name'] = $name;
    $_SESSION['user_email'] = $email;
    $_SESSION['user_avatar_url'] = $avatarUrl;

    return ['success' => true, 'message' => t('Profile updated successfully')];
}

function updatePasswordForUser(int $userId, string $password, string $confirmPassword): array
{
    if (isDemoUser()) {
        return ['success' => false, 'errors' => [t('This is a demo account, so profile, password and account changes are turned off. Create your own free account to keep your data.')]];
    }

    $errors = [];

    if (strlen($password) < 8) {
        $errors[] = t('Password must be at least 8 characters.');
    }

    if ($password !== $confirmPassword) {
        $errors[] = t('Password confirmation does not match.');
    }

    if ($errors) {
        return ['success' => false, 'errors' => $errors];
    }

    $statement = db()->prepare(
        'UPDATE users
         SET password_hash = :password_hash, updated_at = NOW()
         WHERE id = :id'
    );
    $statement->execute([
        'password_hash' => password_hash($password, PASSWORD_DEFAULT),
        'id' => $userId,
    ]);

    return ['success' => true, 'message' => t('Password updated')];
}

function updatePreferencesForUser(int $userId, string $preferredCurrency, string $themePreference): array
{
    $preferredCurrency = strtoupper(trim($preferredCurrency));
    $themePreference = trim($themePreference);
    $currencies = availableCurrencies();
    $errors = [];

    if (!array_key_exists($preferredCurrency, $currencies)) {
        $errors[] = t('Please select a valid currency.');
    }

    if (!in_array($themePreference, ['light', 'dark', 'system'], true)) {
        $errors[] = t('Please select a valid theme.');
    }

    if ($errors) {
        return ['success' => false, 'errors' => $errors];
    }

    $statement = db()->prepare(
        'UPDATE users
         SET preferred_currency = :preferred_currency,
             theme_preference = :theme_preference,
             updated_at = NOW()
         WHERE id = :id'
    );
    $statement->execute([
        'preferred_currency' => $preferredCurrency,
        'theme_preference' => $themePreference,
        'id' => $userId,
    ]);

    $_SESSION['user_currency'] = $preferredCurrency;
    $_SESSION['user_theme_preference'] = $themePreference;

    return ['success' => true, 'message' => t('Preferences saved')];
}

function updateNotificationPreferencesForUser(int $userId, bool $notifyReminders, bool $notifyUpdates, bool $notifyBillEmail): array
{
    $statement = db()->prepare(
        'UPDATE users
         SET notify_reminders = :notify_reminders,
             notify_updates = :notify_updates,
             notify_bill_email = :notify_bill_email,
             updated_at = NOW()
         WHERE id = :id'
    );
    $statement->execute([
        'notify_reminders' => $notifyReminders ? 1 : 0,
        'notify_updates' => $notifyUpdates ? 1 : 0,
        'notify_bill_email' => $notifyBillEmail ? 1 : 0,
        'id' => $userId,
    ]);

    return ['success' => true, 'message' => t('Notification preferences saved')];
}

function deleteAccountForUser(int $userId, string $confirmation, string $currentPassword): array
{
    if (isDemoUser()) {
        return ['success' => false, 'errors' => [t('This is a demo account, so profile, password and account changes are turned off. Create your own free account to keep your data.')]];
    }

    $errors = [];

    if (strtolower(trim($confirmation)) !== 'delete') {
        $errors[] = t('Type DELETE to confirm account removal.');
    }

    if ($currentPassword === '') {
        $errors[] = t('Enter your current password to confirm deletion.');
    }

    if (!$errors) {
        $statement = db()->prepare('SELECT password_hash FROM users WHERE id = :id LIMIT 1');
        $statement->execute(['id' => $userId]);
        $passwordHash = (string) $statement->fetchColumn();

        if ($passwordHash === '' || !password_verify($currentPassword, $passwordHash)) {
            $errors[] = t('Current password is incorrect.');
        }
    }

    if ($errors) {
        return ['success' => false, 'errors' => $errors];
    }

    $statement = db()->prepare('DELETE FROM users WHERE id = :id');
    $statement->execute(['id' => $userId]);

    $_SESSION = [];

    if (ini_get('session.use_cookies')) {
        $params = session_get_cookie_params();
        setcookie(session_name(), '', time() - 42000, $params['path'], $params['domain'], (bool) $params['secure'], (bool) $params['httponly']);
    }

    session_destroy();
    session_start();
    setFlash('success', t('Your account was deleted.'));

    return ['success' => true, 'message' => t('Your account was deleted.')];
}

function getExpenseById(int $userId, int $expenseId): ?array
{
    $statement = db()->prepare(
        'SELECT *
         FROM expenses
         WHERE id = :id AND user_id = :user_id'
    );
    $statement->execute([
        'id' => $expenseId,
        'user_id' => $userId,
    ]);

    $expense = $statement->fetch();

    return $expense ?: null;
}

function getIncomeById(int $userId, int $incomeId): ?array
{
    $statement = db()->prepare(
        'SELECT *
         FROM income
         WHERE id = :id AND user_id = :user_id'
    );
    $statement->execute([
        'id' => $incomeId,
        'user_id' => $userId,
    ]);

    $income = $statement->fetch();

    return $income ?: null;
}

function getDashboardSummary(int $userId): array
{
    $balanceStatement = db()->prepare('SELECT COALESCE(balance, 0) FROM users WHERE id = :user_id LIMIT 1');
    $balanceStatement->execute(['user_id' => $userId]);

    $monthlyStatement = db()->prepare(
        'SELECT COALESCE(SUM(amount), 0)
         FROM expenses
         WHERE user_id = :user_id
           AND YEAR(expense_date) = YEAR(CURDATE())
           AND MONTH(expense_date) = MONTH(CURDATE())'
    );
    $monthlyStatement->execute(['user_id' => $userId]);

    $recentStatement = db()->prepare(
        'SELECT e.id, e.title, e.amount, e.expense_date, c.name AS category_name
         FROM expenses e
         LEFT JOIN categories c ON c.id = e.category_id
         WHERE e.user_id = :user_id
         ORDER BY e.expense_date DESC, e.id DESC
         LIMIT 5'
    );
    $recentStatement->execute(['user_id' => $userId]);

    $chartStatement = db()->prepare(
        'SELECT DATE_FORMAT(expense_date, "%b") AS month_name, DATE_FORMAT(expense_date, "%Y-%m") AS month_key, SUM(amount) AS total
         FROM expenses
         WHERE user_id = :user_id
           AND expense_date >= DATE_SUB(CURDATE(), INTERVAL 5 MONTH)
         GROUP BY month_key, month_name
         ORDER BY month_key ASC'
    );
    $chartStatement->execute(['user_id' => $userId]);

    $categoryStatement = db()->prepare(
        'SELECT c.name AS category_name, SUM(e.amount) AS total
         FROM expenses e
         LEFT JOIN categories c ON c.id = e.category_id
         WHERE e.user_id = :user_id
         GROUP BY c.name
         ORDER BY total DESC
         LIMIT 5'
    );
    $categoryStatement->execute(['user_id' => $userId]);

    $upcomingStatement = db()->prepare(
        'SELECT COUNT(*) AS pending_count, COALESCE(SUM(amount), 0) AS pending_total
         FROM expenses
         WHERE user_id = :user_id
           AND payment_status = "pending"'
    );
    $upcomingStatement->execute(['user_id' => $userId]);
    $upcoming = $upcomingStatement->fetch() ?: ['pending_count' => 0, 'pending_total' => 0];

    return [
        'total_balance' => (float) $balanceStatement->fetchColumn(),
        'monthly_total' => (float) $monthlyStatement->fetchColumn(),
        'recent_transactions' => $recentStatement->fetchAll(),
        'chart_data' => $chartStatement->fetchAll(),
        'category_breakdown' => $categoryStatement->fetchAll(),
        'upcoming_deductions_total' => (float) $upcoming['pending_total'],
        'upcoming_deductions_count' => (int) $upcoming['pending_count'],
    ];
}

require_once __DIR__ . '/notifications.php';
require_once __DIR__ . '/bills.php';
require_once __DIR__ . '/extras.php';
require_once __DIR__ . '/category-budgets.php';
