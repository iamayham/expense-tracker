<?php
declare(strict_types=1);

/*
 * English and Arabic. English text is the key: t('Bills') shows "الفواتير" in Arabic.
 * The choice is kept in the session and a cookie, and on the user's row so emails and
 * notifications go out in their language.
 */

const APP_LANGUAGES = ['en' => 'English', 'ar' => 'العربية'];

function appLang(): string
{
    static $lang = null;

    if ($lang !== null) {
        return $lang;
    }

    $candidate = (string) ($_SESSION['lang'] ?? ($_COOKIE['lang'] ?? ''));
    $lang = array_key_exists($candidate, APP_LANGUAGES) ? $candidate : 'en';

    return $lang;
}


function isRtl(?string $lang = null): bool
{
    return ($lang ?? appLang()) === 'ar';
}

function langDir(?string $lang = null): string
{
    return isRtl($lang) ? 'rtl' : 'ltr';
}

function arabicDictionary(): array
{
    static $dictionary = null;

    if ($dictionary === null) {
        $dictionary = require __DIR__ . '/../lang/ar.php';
    }

    return $dictionary;
}

/** Translate into a given language. Placeholders look like {name}. */
function tl(string $lang, string $text, array $vars = []): string
{
    if ($lang === 'ar' && isset(arabicDictionary()[$text])) {
        $text = arabicDictionary()[$text];
    } else {
        // A key like 'Paid [button]' tells two uses of one English word apart.
        $text = preg_replace('/ \[[a-z]+\]$/', '', $text);
    }

    foreach ($vars as $key => $value) {
        $text = str_replace('{' . $key . '}', (string) $value, $text);
    }

    return $text;
}

function t(string $text, array $vars = []): string
{
    return tl(appLang(), $text, $vars);
}

/** Singular or plural English key, e.g. tn(3, '{n} bill', '{n} bills'). */
function tln(string $lang, int $count, string $one, string $many, array $vars = []): string
{
    $vars['n'] = $count;

    if ($lang === 'ar' && $count !== 1) {
        // Arabic has a dual form and a different plural from 11 up.
        $form = $count === 2 ? '|2' : ($count >= 11 ? '|11' : '');
        $dictionary = arabicDictionary();
        if ($form !== '' && isset($dictionary[$many . $form])) {
            return tl($lang, $many . $form, $vars);
        }
    }

    return tl($lang, $count === 1 ? $one : $many, $vars);
}

function tn(int $count, string $one, string $many, array $vars = []): string
{
    return tln(appLang(), $count, $one, $many, $vars);
}

/** Built-in category names (Food, Bills...) shown in the current language. */
function categoryLabel(?string $name): string
{
    $name = (string) $name;

    return $name === '' ? '' : t($name);
}

function setAppLanguage(string $lang): void
{
    if (!array_key_exists($lang, APP_LANGUAGES)) {
        return;
    }

    $_SESSION['lang'] = $lang;
    $secure = isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off';
    setcookie('lang', $lang, [
        'expires' => time() + 365 * 86400,
        'path' => '/',
        'secure' => $secure,
        'httponly' => false,
        'samesite' => 'Lax',
    ]);

    if (!empty($_SESSION['user_id'])) {
        try {
            $statement = db()->prepare('UPDATE users SET language = :language WHERE id = :id');
            $statement->execute(['language' => $lang, 'id' => (int) $_SESSION['user_id']]);
        } catch (PDOException $exception) {
            error_log('Language save failed: ' . $exception->getMessage());
        }
    }
}

/** After sign-in: use the language saved on the account, or save the one in use now. */
function applySavedLanguageForUser(int $userId): void
{
    try {
        $statement = db()->prepare('SELECT language FROM users WHERE id = :id LIMIT 1');
        $statement->execute(['id' => $userId]);
        $saved = (string) ($statement->fetchColumn() ?: '');
    } catch (PDOException $exception) {
        return;
    }

    if ($saved !== '' && array_key_exists($saved, APP_LANGUAGES)) {
        $_SESSION['lang'] = $saved;
        return;
    }

    $current = (string) ($_SESSION['lang'] ?? ($_COOKIE['lang'] ?? ''));
    if (array_key_exists($current, APP_LANGUAGES)) {
        $_SESSION['lang'] = $current;
        $update = db()->prepare('UPDATE users SET language = :language WHERE id = :id');
        $update->execute(['language' => $current, 'id' => $userId]);
    }
}

/** The language a given user reads in (for emails and notifications). */
function userLanguage(int $userId): string
{
    try {
        $statement = db()->prepare('SELECT language FROM users WHERE id = :id LIMIT 1');
        $statement->execute(['id' => $userId]);
        $lang = (string) ($statement->fetchColumn() ?: 'en');
    } catch (PDOException $exception) {
        $lang = 'en';
    }

    return array_key_exists($lang, APP_LANGUAGES) ? $lang : 'en';
}

/** "Dec 17, 2026" in English, "17 ديسمبر 2026" in Arabic. */
function formatDateFor(string $lang, string $date, bool $withYear = true): string
{
    $timestamp = strtotime($date);
    if (!$timestamp) {
        return $date;
    }

    if ($lang !== 'ar') {
        return date($withYear ? 'M d, Y' : 'M j', $timestamp);
    }

    $month = arabicMonthName((int) date('n', $timestamp));

    return date('j', $timestamp) . ' ' . $month . ($withYear ? ' ' . date('Y', $timestamp) : '');
}

function arabicMonthName(int $month): string
{
    $names = [1 => 'يناير', 'فبراير', 'مارس', 'أبريل', 'مايو', 'يونيو', 'يوليو', 'أغسطس', 'سبتمبر', 'أكتوبر', 'نوفمبر', 'ديسمبر'];

    return $names[$month] ?? '';
}

function monthNameFor(string $lang, int $month, bool $short = false): string
{
    if ($lang === 'ar') {
        return arabicMonthName($month);
    }

    return date($short ? 'M' : 'F', mktime(0, 0, 0, $month, 1));
}

function monthNameLocal(int $month, bool $short = false): string
{
    return monthNameFor(appLang(), $month, $short);
}

function weekdayNameLocal(int $timestamp): string
{
    if (appLang() !== 'ar') {
        return date('D', $timestamp);
    }

    $names = ['الأحد', 'الإثنين', 'الثلاثاء', 'الأربعاء', 'الخميس', 'الجمعة', 'السبت'];

    return $names[(int) date('w', $timestamp)];
}

/** English / العربية switch. $back is the route to come back to. */
function languageSwitch(string $back, string $extraClass = ''): string
{
    if ($back === currentRoute() && $_GET !== []) {
        $params = $_GET;
        unset($params['add']);
        if ($params !== []) {
            $back .= '?' . http_build_query($params, '', '&', PHP_QUERY_RFC3986);
        }
    }

    $html = '<form class="lang-switch ' . e($extraClass) . '" method="post" action="' . e(url('auth/lang.php'))
        . '" aria-label="' . e(t('Language')) . '" dir="ltr">'
        . '<input type="hidden" name="csrf_token" value="' . e(csrfToken()) . '">'
        . '<input type="hidden" name="back" value="' . e($back) . '">';

    foreach (APP_LANGUAGES as $code => $label) {
        $active = $code === appLang();
        $html .= '<button class="lang-switch-option' . ($active ? ' is-active' : '')
            . '" type="submit" name="to" value="' . e($code) . '" lang="' . e($code)
            . '" aria-pressed="' . ($active ? 'true' : 'false') . '">' . e($label) . '</button>';
    }

    return $html . '</form>';
}
