<?php
declare(strict_types=1);

require_once __DIR__ . '/avatar.php';

$flash = $flash ?? getFlash();
$pageTitle = $pageTitle ?? appName();
$pageSubtitle = $pageSubtitle ?? '';
$loggedIn = isLoggedIn();
$pageActions = $pageActions ?? '';
$showInstallBanner = $showInstallBanner ?? false;
$currentRoute = currentRoute();
$themePreference = $loggedIn ? currentUserThemePreference() : 'system';
$bodyThemeClass = $themePreference === 'dark' ? 'theme-dark' : 'theme-light';
$bodyCurrency = $loggedIn ? currentUserCurrency() : 'USD';
$avatarUrl = $loggedIn ? currentUserAvatarUrl() : '';
$mobileGreeting = $loggedIn ? t('Hi, {name}', ['name' => (isRtl() ? "\u{2068}" . currentUserName() . "\u{2069}" : currentUserName())]) : '';
$mobileDateLabel = weekdayNameLocal(time()) . (isRtl() ? '، ' : ', ') . date('d');
$mobileMonthLabel = monthNameLocal((int) date('n')) . ' ' . date('Y');
$quickAddCategories = $loggedIn ? getUserCategories(currentUserId()) : [];
$cssVersion = (string) (filemtime(__DIR__ . '/../assets/css/style.css') ?: time());
$unreadNotifications = $loggedIn ? unreadNotificationCount(currentUserId()) : 0;
$isDemoAccount = $loggedIn && isDemoUser();
$bellButton = static function (string $extraClass) use ($unreadNotifications): string {
    return '<button class="icon-button notification-bell ' . $extraClass . '" type="button" aria-label="' . e(t('Notifications')) . '" aria-haspopup="true" aria-expanded="false" data-notifications-toggle>'
        . '<svg viewBox="0 0 24 24" fill="none"><path d="M14.857 17H9.143m5.714 0H18l-1.714-2.286V10.143a4.286 4.286 0 1 0-8.572 0v4.571L6 17h3.143m5.714 0a2.857 2.857 0 1 1-5.714 0" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"/></svg>'
        . '<span class="notification-dot" data-notification-dot' . ($unreadNotifications > 0 ? '' : ' hidden') . '>' . ($unreadNotifications > 9 ? '9+' : (string) $unreadNotifications) . '</span>'
        . '</button>';
};
?>
<!DOCTYPE html>
<html lang="<?= e(appLang()); ?>" dir="<?= e(langDir()); ?>">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, viewport-fit=cover">
    <title><?= e($pageTitle); ?></title>
    <meta name="theme-color" content="#f3f6f4" media="(prefers-color-scheme: light)">
    <meta name="theme-color" content="#06231e" media="(prefers-color-scheme: dark)">
    <meta name="color-scheme" content="light dark">
    <style>
        .profile-settings-link:is(:link,:visited,:hover,:active){text-decoration:none}
        .profile-settings-link:focus-visible{outline:2px solid currentColor;outline-offset:3px}
        [data-avatar]{position:relative;overflow:hidden}
        [data-avatar] > img[data-avatar-image]{position:absolute;inset:0;width:100%;height:100%;border-radius:inherit;object-fit:cover}
        [data-avatar-image][hidden]{display:none!important}
        [data-avatar-image]:not([hidden]) + [data-avatar-initials]{visibility:hidden}
        .app-splash{position:fixed;inset:0;z-index:9999;display:flex;flex-direction:column;align-items:center;justify-content:center;gap:18px;background:#f3f6f4;transition:opacity .35s ease,visibility .35s ease}
        .theme-dark .app-splash{background:#06231e}
        .app-splash img{width:104px;height:104px;border-radius:26px;box-shadow:0 18px 40px rgba(5,150,105,.28);animation:splash-pop .6s cubic-bezier(.2,1.4,.4,1) both}
        .app-splash span{font:800 22px/1 system-ui,-apple-system,"Segoe UI",sans-serif;color:#052620;letter-spacing:-.02em;animation:splash-rise .5s .18s ease-out both}
        .app-splash span b{color:#059669;font-weight:800}
        .theme-dark .app-splash span{color:#ecfdf5}
        .theme-dark .app-splash span b{color:#34d399}
        .app-splash.is-done{opacity:0;visibility:hidden}
        .no-splash .app-splash{display:none}
        @keyframes splash-pop{0%{transform:scale(.4) rotate(-12deg);opacity:0}100%{transform:none;opacity:1}}
        @keyframes splash-rise{0%{transform:translateY(10px);opacity:0}100%{transform:none;opacity:1}}
        @media (prefers-reduced-motion:reduce){.app-splash img,.app-splash span{animation:none}}
    
        form.lang-switch{direction:ltr;max-inline-size:100%;margin-block-start:0}
        form.lang-switch>button.lang-switch-option{
            appearance:none;-webkit-appearance:none;min-block-size:44px;min-inline-size:0;
            border:1px solid transparent;background:transparent;color:var(--ui-text-2,#475569);
            padding:.35rem .65rem;font:inherit;font-size:.875rem;font-weight:700;line-height:1.15;
            cursor:pointer;text-decoration:none;white-space:nowrap;user-select:none;-webkit-touch-callout:none
        }
        form.lang-switch>button.lang-switch-option:lang(ar){font-family:Tajawal,Tahoma,system-ui,sans-serif}
        form.sidebar-lang-switch>button.lang-switch-option{color:#cbd5e1}
        form.lang-switch>button.lang-switch-option.is-active{background:#08745b;color:#fff}
        form.lang-switch>button.lang-switch-option:focus-visible{outline:2px solid currentColor;outline-offset:1px}
        :is(a[href^="/"]:not([href^="//"]),a[href^="#"],.mobile-tab,.nav-item,.dash-hero-button,.profile-settings-link,.analytics-month-bar .icon-button,a.button){
            -webkit-touch-callout:none;-webkit-user-select:none;user-select:none
        }
        .app-nav-form{display:contents}
        .app-nav-form>button{appearance:none;-webkit-appearance:none;background-color:transparent;border:0;font-family:inherit;cursor:pointer;min-inline-size:0}
        .app-nav-form>button.nav-item{text-align:start;font-size:inherit}
        .app-nav-form>button.mobile-profile-avatar{padding:0}
        .app-nav-form>button:focus-visible{outline:2px solid currentColor;outline-offset:2px}
        html[dir="rtl"] body .dash-hero-amount{direction:ltr;unicode-bidi:isolate;text-align:right;overflow-wrap:anywhere}
        html[dir="rtl"] body .analytics-tile-value{direction:ltr;unicode-bidi:isolate;text-align:right}
    </style>
    <script>
        (function () {
            const syncAvatar = function (event) {
                const image = event.target;
                if (image instanceof HTMLImageElement && image.hasAttribute('data-avatar-image')) {
                    image.hidden = event.type === 'error' || image.naturalWidth === 0;
                }
            };
            document.addEventListener('load', syncAvatar, true);
            document.addEventListener('error', syncAvatar, true);
            document.addEventListener('DOMContentLoaded', function () {
                document.querySelectorAll('[data-avatar-image]').forEach(function (image) {
                    if (image.complete) image.hidden = image.naturalWidth === 0;
                });
            });
        })();
        (function () {
            try {
                if (sessionStorage.getItem('et_splash_seen')) {
                    document.documentElement.classList.add('no-splash');
                }
            } catch (e) {
                document.documentElement.classList.add('no-splash');
            }
        })();
    </script>
    <meta name="mobile-web-app-capable" content="yes">
    <meta name="apple-mobile-web-app-capable" content="yes">
    <meta name="apple-mobile-web-app-status-bar-style" content="default">
    <meta name="apple-mobile-web-app-title" content="Expense Tracker">
    <link rel="manifest" href="<?= e(url('manifest.json')); ?>">
    <link rel="apple-touch-icon" sizes="180x180" href="<?= e(url('assets/icons/app-apple-180.png?v=2')); ?>">
    <link rel="icon" type="image/svg+xml" href="<?= e(url('assets/icons/app-logo.svg?v=2')); ?>">
    <link rel="icon" type="image/png" sizes="32x32" href="<?= e(url('assets/icons/app-favicon-32.png?v=2')); ?>">
    <?php if (isRtl()): ?>
        <link rel="preconnect" href="https://fonts.googleapis.com">
        <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
        <link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Tajawal:wght@400;500;700;800&display=swap">
    <?php endif; ?>
    <link rel="stylesheet" href="<?= e(url('assets/css/style.css?v=' . $cssVersion)); ?>">
</head>
<body class="<?= e($bodyThemeClass); ?>" data-theme-pref="<?= e($themePreference); ?>" data-csrf="<?= e($loggedIn ? csrfToken() : ''); ?>" data-api-notifications="<?= e(url('api/notifications.php')); ?>" data-sw-url="<?= e(url('sw.js')); ?>" data-user-currency="<?= e($bodyCurrency); ?>" data-install-banner-enabled="<?= $showInstallBanner ? '1' : '0'; ?>" data-route="<?= e($currentRoute); ?>">
<script>
    (function () {
        var body = document.body;
        if (body.getAttribute('data-theme-pref') !== 'system' || !window.matchMedia) {
            return;
        }
        var query = window.matchMedia('(prefers-color-scheme: dark)');
        var apply = function () {
            if (body.getAttribute('data-theme-pref') !== 'system') {
                return;
            }
            body.classList.toggle('theme-dark', query.matches);
            body.classList.toggle('theme-light', !query.matches);
        };
        apply();
        if (query.addEventListener) {
            query.addEventListener('change', apply);
        } else if (query.addListener) {
            query.addListener(apply);
        }
    })();
</script>
<div class="app-splash" data-app-splash aria-hidden="true">
    <img src="<?= e(url('assets/icons/app-icon-192.png?v=2')); ?>" alt="" width="104" height="104">
    <span>Expense<b>Tracker</b></span>
</div>
<script>
    (function () {
        var splash = document.querySelector('[data-app-splash]');
        if (!splash || document.documentElement.classList.contains('no-splash')) {
            return;
        }
        try { sessionStorage.setItem('et_splash_seen', '1'); } catch (e) {}
        var started = Date.now();
        var hidden = false;
        var hide = function () {
            if (hidden) {
                return;
            }
            hidden = true;
            var wait = Math.max(0, 900 - (Date.now() - started));
            setTimeout(function () {
                splash.classList.add('is-done');
                setTimeout(function () { splash.remove(); }, 400);
            }, wait);
        };
        if (document.readyState === 'complete') {
            hide();
        } else {
            window.addEventListener('load', hide, { once: true });
            setTimeout(hide, 2500);
        }
    })();
</script>
<div class="app-shell">
    <?php if ($loggedIn): ?>
        <aside class="sidebar" id="sidebar">
            <div class="sidebar-brand">
                <a class="brand" href="<?= e(url('')); ?>">
                    <span class="brand-icon" aria-hidden="true"><img src="<?= e(url('assets/icons/app-logo.svg?v=2')); ?>" alt="" width="40" height="40"></span>
                    <span class="brand-text">
                        <span class="brand-expense">Expense</span><span class="brand-tracker">Tracker</span>
                    </span>
                </a>
                            </div>

            <nav class="sidebar-nav">
                <form class="app-nav-form" method="get" action="<?= e(url('')); ?>">
                    <button type="submit" class="nav-item <?= routeIs('') || routeIs('index.php') ? 'active' : ''; ?>"<?= (routeIs('') || routeIs('index.php')) ? ' aria-current="page"' : ''; ?>>
                        <span class="nav-icon" aria-hidden="true">
                            <svg viewBox="0 0 24 24" fill="none">
                                <path d="M4 13.5h6.5V20H4v-6.5Zm9.5-9.5H20V20h-6.5V4ZM4 4h6.5v6.5H4V4Z" stroke="currentColor" stroke-width="1.8" stroke-linejoin="round"/>
                            </svg>
                        </span>
                        <span><?= e(t('Dashboard')); ?></span>
                    </button>
                </form>
                <form class="app-nav-form" method="get" action="<?= e(url('pages/expenses.php')); ?>">
                    <button type="submit" class="nav-item <?= routeIs('pages/expenses.php') ? 'active' : ''; ?>"<?= (routeIs('pages/expenses.php')) ? ' aria-current="page"' : ''; ?>>
                        <span class="nav-icon" aria-hidden="true">
                            <svg viewBox="0 0 24 24" fill="none">
                                <path d="M7 4h10l3 3v13H4V4h3Zm0 0v4h10V4M8 12h8M8 16h5" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"/>
                            </svg>
                        </span>
                        <span><?= e(t('Expenses')); ?></span>
                    </button>
                </form>
                <form class="app-nav-form" method="get" action="<?= e(url('pages/bills.php')); ?>">
                    <button type="submit" class="nav-item <?= routeIs('pages/bills.php') ? 'active' : ''; ?>"<?= (routeIs('pages/bills.php')) ? ' aria-current="page"' : ''; ?>>
                        <span class="nav-icon" aria-hidden="true">
                            <svg viewBox="0 0 24 24" fill="none">
                                <rect x="4" y="5" width="16" height="15" rx="2.5" stroke="currentColor" stroke-width="1.8"/>
                                <path d="M8 3v4M16 3v4M4 10h16M9 14.5l2 2 4-4" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"/>
                            </svg>
                        </span>
                        <span><?= e(t('Bills')); ?></span>
                    </button>
                </form>
                <form class="app-nav-form" method="get" action="<?= e(url('pages/analytics.php')); ?>">
                    <button type="submit" class="nav-item <?= routeIs('pages/analytics.php') ? 'active' : ''; ?>"<?= (routeIs('pages/analytics.php')) ? ' aria-current="page"' : ''; ?>>
                        <span class="nav-icon" aria-hidden="true">
                            <svg viewBox="0 0 24 24" fill="none">
                                <path d="M4 18h16M7 14l3-3 3 2 4-5" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"/>
                            </svg>
                        </span>
                        <span><?= e(t('Analytics')); ?></span>
                    </button>
                </form>
                <form class="app-nav-form" method="get" action="<?= e(url('pages/income.php')); ?>">
                    <button type="submit" class="nav-item <?= routeIs('pages/income.php') ? 'active' : ''; ?>"<?= (routeIs('pages/income.php')) ? ' aria-current="page"' : ''; ?>>
                        <span class="nav-icon" aria-hidden="true">
                            <svg viewBox="0 0 24 24" fill="none">
                                <path d="M12 19V5m0 0-4 4m4-4 4 4M5 19h14" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"/>
                            </svg>
                        </span>
                        <span><?= e(t('Income')); ?></span>
                    </button>
                </form>
                <form class="app-nav-form" method="get" action="<?= e(url('pages/categories.php')); ?>">
                    <button type="submit" class="nav-item <?= routeIs('pages/categories.php') ? 'active' : ''; ?>"<?= (routeIs('pages/categories.php')) ? ' aria-current="page"' : ''; ?>>
                        <span class="nav-icon" aria-hidden="true">
                            <svg viewBox="0 0 24 24" fill="none">
                                <path d="M4 8.5A2.5 2.5 0 0 1 6.5 6H12l8 8-6 6-8-8V8.5Z" stroke="currentColor" stroke-width="1.8" stroke-linejoin="round"/>
                                <circle cx="8.5" cy="9.5" r="1" fill="currentColor"/>
                            </svg>
                        </span>
                        <span><?= e(t('Categories')); ?></span>
                    </button>
                </form>
                <form class="app-nav-form" method="get" action="<?= e(url('pages/settings.php')); ?>">
                    <button type="submit" class="nav-item <?= routeIs('pages/settings.php') ? 'active' : ''; ?>"<?= (routeIs('pages/settings.php')) ? ' aria-current="page"' : ''; ?>>
                        <span class="nav-icon" aria-hidden="true">
                            <svg viewBox="0 0 24 24" fill="none">
                                <path d="M12 4v3m0 10v3m8-8h-3M7 12H4m13.657 5.657-2.121-2.121M8.464 8.464 6.343 6.343m11.314 0-2.121 2.121M8.464 15.536l-2.121 2.121M15 12a3 3 0 1 1-6 0 3 3 0 0 1 6 0Z" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"/>
                            </svg>
                        </span>
                        <span><?= e(t('Settings')); ?></span>
                    </button>
                </form>
            </nav>

            <div class="sidebar-footer">
                <?= languageSwitch($currentRoute, 'sidebar-lang-switch'); ?>
                <a class="button secondary sidebar-logout" href="<?= e(url('auth/logout.php')); ?>"><?= e(t('Logout')); ?></a>
            </div>
        </aside>
        <button class="sidebar-overlay" type="button" id="sidebarOverlay" aria-label="<?= e(t('Close menu')); ?>"></button>
    <?php endif; ?>

    <div class="main-panel">
        <?php if ($loggedIn): ?>
            <header class="topbar">
                <div class="topbar-left">
                    <button class="menu-toggle" type="button" id="menuToggle" aria-label="<?= e(t('Toggle menu')); ?>">☰</button>
                    <div>
                        <p class="eyebrow">Expense Tracker</p>
                        <h1 class="topbar-title"><?= e($pageTitle); ?></h1>
                        <?php if ($pageSubtitle !== ''): ?>
                            <p class="topbar-subtitle"><?= e($pageSubtitle); ?></p>
                        <?php endif; ?>
                    </div>
                </div>
                <div class="topbar-actions">
                    <?php if ($pageActions !== ''): ?>
                        <?= $pageActions; ?>
                    <?php endif; ?>
                    <?= $bellButton('topbar-bell'); ?>
                    <div class="profile-chip">
                        <?= profileAvatar(currentUserName(), $avatarUrl, 'profile-avatar'); ?>
                        <div>
                            <strong><?= e(currentUserName()); ?></strong>
                            <small><?= e(t('Personal')); ?></small>
                        </div>
                    </div>
                </div>
            </header>
        <?php endif; ?>
        <?php if ($loggedIn): ?>
            <header class="mobile-sticky-header">
                <div class="mobile-sticky-header-main">
                    <div>
                        <p class="mobile-header-date"><?= e($mobileDateLabel); ?></p>
                        <p class="mobile-header-month"><?= e($mobileMonthLabel); ?></p>
                        <p class="mobile-header-greeting"><?= e($mobileGreeting); ?></p>
                    </div>
                    <div class="mobile-header-actions">
                    <?= $bellButton('mobile-bell'); ?>
                    <form class="app-nav-form" method="get" action="<?= e(url('pages/settings.php')); ?>">
                        <button type="submit" class="mobile-profile-avatar profile-settings-link" aria-label="<?= e(t('Profile Settings')); ?>">
                            <?= profileAvatar(currentUserName(), $avatarUrl, 'profile-avatar'); ?>
                        </button>
                    </form>
                    </div>
                </div>
            </header>
            <nav class="mobile-bottom-nav" aria-label="<?= e(t('Bottom navigation')); ?>">
                <form class="app-nav-form" method="get" action="<?= e(url('')); ?>">
                    <button type="submit" class="mobile-tab <?= routeIs('') || routeIs('index.php') ? 'active' : ''; ?>"<?= (routeIs('') || routeIs('index.php')) ? ' aria-current="page"' : ''; ?>>
                        <span class="mobile-tab-icon" aria-hidden="true"><svg viewBox="0 0 24 24" fill="none"><path d="M4 13.5h6.5V20H4v-6.5Zm9.5-9.5H20V20h-6.5V4ZM4 4h6.5v6.5H4V4Z" stroke="currentColor" stroke-width="1.8" stroke-linejoin="round"/></svg></span>
                        <span class="mobile-tab-label"><?= e(t('Home')); ?></span>
                    </button>
                </form>
                <form class="app-nav-form" method="get" action="<?= e(url('pages/expenses.php')); ?>">
                    <button type="submit" class="mobile-tab <?= routeIs('pages/expenses.php') ? 'active' : ''; ?>"<?= (routeIs('pages/expenses.php')) ? ' aria-current="page"' : ''; ?>>
                        <span class="mobile-tab-icon" aria-hidden="true"><svg viewBox="0 0 24 24" fill="none"><path d="M7 4h10l3 3v13H4V4h3Zm0 0v4h10V4M8 12h8M8 16h5" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"/></svg></span>
                        <span class="mobile-tab-label"><?= e(t('Expenses')); ?></span>
                    </button>
                </form>
                <button class="mobile-tab mobile-tab-add" type="button" data-open-quick-add-modal aria-label="<?= e(t('Add expense')); ?>">
                    <span class="mobile-tab-add-circle" aria-hidden="true"><svg viewBox="0 0 24 24" fill="none"><path d="M12 5v14M5 12h14" stroke="currentColor" stroke-width="2.2" stroke-linecap="round"/></svg></span>
                </button>
                <form class="app-nav-form" method="get" action="<?= e(url('pages/analytics.php')); ?>">
                    <button type="submit" class="mobile-tab <?= routeIs('pages/analytics.php') ? 'active' : ''; ?>"<?= (routeIs('pages/analytics.php')) ? ' aria-current="page"' : ''; ?>>
                        <span class="mobile-tab-icon" aria-hidden="true"><svg viewBox="0 0 24 24" fill="none"><path d="M4 18h16M7 14l3-3 3 2 4-5" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"/></svg></span>
                        <span class="mobile-tab-label"><?= e(t('Analytics')); ?></span>
                    </button>
                </form>
                <button class="mobile-tab <?= routeIs('pages/settings.php') || routeIs('pages/income.php') || routeIs('pages/categories.php') || routeIs('pages/bills.php') ? 'active' : ''; ?>" type="button" data-open-sidebar aria-label="<?= e(t('More pages')); ?>">
                    <span class="mobile-tab-icon" aria-hidden="true"><svg viewBox="0 0 24 24" fill="none"><path d="M5 7h14M5 12h14M5 17h14" stroke="currentColor" stroke-width="1.8" stroke-linecap="round"/></svg></span>
                    <span class="mobile-tab-label"><?= e(t('More')); ?></span>
                </button>
            </nav>
            <div class="modal-backdrop quick-add-sheet" id="quickAddModal" hidden>
                <div class="modal-card" role="dialog" aria-modal="true" aria-label="<?= e(t('Add expense')); ?>">
                    <div class="modal-header">
                        <div>
                            <h3><?= e(t('Add expense')); ?></h3>
                        </div>
                        <button class="modal-close" type="button" data-modal-close aria-label="<?= e(t('Close')); ?>">&times;</button>
                    </div>
                    <form method="post" action="<?= e(url('pages/add.php')); ?>" enctype="multipart/form-data" data-quick-add-form data-quick-api="<?= e(url('api/quick.php')); ?>">
                        <input type="hidden" name="csrf_token" value="<?= e(csrfToken()); ?>">
                        <input type="hidden" name="payment_status" value="paid">
                        <input type="hidden" name="return_to" value="<?= e(currentRoute()); ?>">
                        <div class="quick-line">
                            <label for="quickLine"><?= e(t('Type it in one line')); ?></label>
                            <input id="quickLine" type="text" autocomplete="off" enterkeyhint="done" placeholder="<?= e(t('Coffee 15')); ?>" data-quick-line>
                            <small class="muted" data-quick-line-hint><?= e(t('Write what it was and the amount. The rest fills in by itself.')); ?></small>
                        </div>
                        <div class="quick-chips" data-quick-chips hidden>
                            <span class="quick-chips-title muted"><?= e(t('Add again with one tap')); ?></span>
                            <div class="quick-chips-list" data-quick-chips-list></div>
                        </div>
                        <div class="form-grid">
                            <div class="field full">
                                <label for="quickAddTitle"><?= e(t('What did you pay for?')); ?></label>
                                <input id="quickAddTitle" type="text" name="title" placeholder="<?= e(t('Groceries')); ?>" required>
                            </div>
                            <div class="field">
                                <label for="quickAddAmount"><?= e(t('Amount')); ?></label>
                                <div class="amount-input">
                                    <input id="quickAddAmount" type="number" inputmode="decimal" step="0.01" min="0.01" name="amount" required>
                                    <?= currencySelect('quickAddCurrency', currentUserCurrency(), true); ?>
                                </div>
                            </div>
                            <div class="field">
                                <label for="quickAddDate"><?= e(t('Date')); ?></label>
                                <input id="quickAddDate" type="date" name="expense_date" value="<?= e(date('Y-m-d')); ?>" aria-describedby="quickAddPaymentHint" required>
                                <small class="muted" role="status" id="quickAddPaymentHint" hidden><?= e(t('Will be saved as not paid.')); ?></small>
                            </div>
                            <div class="field full">
                                <label for="quickAddCategory"><?= e(t('Category')); ?></label>
                                <select id="quickAddCategory" name="category_id" required>
                                    <option value=""><?= e(t('Choose a category')); ?></option>
                                    <?php foreach ($quickAddCategories as $category): ?>
                                        <option value="<?= e((string) $category['id']); ?>" data-name="<?= e(strtolower((string) $category['name'])); ?>"><?= e(categoryLabel($category['name'])); ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                            <div class="field full">
                                <?= receiptPicker('quickAddReceipt'); ?>
                                <button class="receipt-read" type="button" data-receipt-read hidden><?= e(t('Read the amount from the photo')); ?></button>
                                <small class="muted receipt-read-status" data-receipt-read-status hidden></small>
                            </div>
                        </div>
                        <div class="actions" style="margin-top: 0.85rem;">
                            <button class="button-lg" type="submit" data-loading-button data-loading-text="<?= e(t('Saving...')); ?>"><?= e(t('Save')); ?></button>
                        </div>
                    </form>
                </div>
            </div>
        <?php endif; ?>

        <main class="container <?= $loggedIn ? '' : 'guest-container'; ?>">
        <?php if ($loggedIn): ?>
            <div class="notifications-panel" data-notifications-panel hidden role="dialog" aria-label="<?= e(t('Notifications')); ?>">
                <div class="notifications-panel-head">
                    <strong><?= e(t('Notifications')); ?></strong>
                    <a class="text-link" href="<?= e(url('pages/settings.php#notifications')); ?>"><?= e(t('Settings')); ?></a>
                </div>
                <ul class="notifications-list" data-notifications-list>
                    <li class="notifications-empty muted"><?= e(t('Loading...')); ?></li>
                </ul>
            </div>
        <?php endif; ?>
        <?php if ($isDemoAccount): ?>
            <div class="demo-banner">
                <span><strong><?= e(t('You are in the demo.')); ?></strong> <?= e(t('This sample account is deleted after a day.')); ?></span>
                <a class="button demo-banner-button" href="<?= e(url('auth/logout.php?next=register')); ?>"><?= e(t('Create your own account')); ?></a>
            </div>
        <?php endif; ?>
        <?php if ($flash): ?>
            <div class="toast-trigger" data-toast-message="<?= e($flash['message']); ?>" data-toast-type="<?= e($flash['type']); ?>" hidden></div>
        <?php endif; ?>
        <div class="toast-stack" id="toastStack" role="status" aria-live="polite" aria-atomic="true"></div>
