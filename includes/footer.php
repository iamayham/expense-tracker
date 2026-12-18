        </main>
    </div>
</div>

    <?php $jsVersion = (string) (filemtime(__DIR__ . '/../assets/js/app.js') ?: time()); ?>
    <?php if (!empty($needsCharts)): ?>
    <script defer src="https://cdn.jsdelivr.net/npm/chart.js@4.6.3/dist/chart.umd.min.js"></script>
    <?php endif; ?>
    <script>window.APP_LANG = <?= json_encode(appLang()); ?>; window.APP_I18N = {};</script>
    <?php if (appLang() === 'ar'): ?>
    <script src="<?= e(url('assets/i18n/ar.php?v=' . (string) (filemtime(__DIR__ . '/../lang/ar.php') ?: 1))); ?>"></script>
    <?php endif; ?>
    <script src="<?= e(url('assets/js/app.js?v=' . $jsVersion)); ?>"></script>
    <?php if (isLoggedIn()): $base = rtrim(url(''), '/'); ?>
    <script type="speculationrules"><?= json_encode([
        // Start loading a page as soon as a finger or the mouse is on its link,
        // so the next page is often ready by the time the tap ends.
        'prefetch' => [[
            // Only the app's own pages, which just show data when opened.
            'where' => ['and' => [
                ['or' => [
                    ['href_matches' => $base . '/'],
                    ['href_matches' => $base . '/pages/*'],
                ]],
                ['not' => ['href_matches' => $base . '/pages/add.php*']],
                ['not' => ['selector_matches' => '[target], [download], [data-open-quick-add-modal]']],
            ]],
            'eagerness' => 'moderate',
        ]],
    ], JSON_UNESCAPED_SLASHES | JSON_HEX_TAG); ?></script>
    <?php endif; ?>
    <?php
    require_once __DIR__ . '/offline-expenses.php';
    $offlineConfig = ['scope' => '', 'endpoint' => url('api/offline-expense.php'), 'page' => url('offline.html')];
    if (isLoggedIn()) {
        $offlineConfig += [
            'currency' => currentUserCurrency(),
            'currencies' => array_keys(availableCurrencies()),
            'lang' => appLang(),
            'theme' => currentUserThemePreference(),
            'categories' => array_values(array_map(static fn(array $category): array => [
                'id' => (string) $category['id'],
                'label' => categoryLabel((string) $category['name']),
            ], getUserCategories(currentUserId()))),
        ];
        $offlineConfig['scope'] = offlineExpenseScope();
    }
    ?>
    <div id="offlineConfig" data-config="<?= e(json_encode($offlineConfig, JSON_INVALID_UTF8_SUBSTITUTE)); ?>" hidden></div>
    <script src="<?= e(url('assets/js/offline-expenses.js?v=3')); ?>" defer></script>
    <script>
        if ('serviceWorker' in navigator) {
            window.addEventListener('load', function () {
                navigator.serviceWorker.register('<?= e(url('sw.js')); ?>', { updateViaCache: 'none' }).catch(function () {
                    // Ignore service worker registration failures.
                });
            });
        }
    </script>
</body>
</html>
