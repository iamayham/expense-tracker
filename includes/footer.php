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
    <script src="<?= e(url('assets/js/offline-expenses.js?v=5')); ?>" defer></script>
    <script>
        (function () {
            if (!('serviceWorker' in navigator)) return;
            const service = navigator.serviceWorker;
            const arabic = <?= appLang() === 'ar' ? 'true' : 'false'; ?>;
            const labels = arabic ? {
                ready: 'يتوفر تحديث جديد', changes: 'تظهر الأحرف الأولى من اسمك بدل الصورة، وتقدر تضغط عليها لفتح الإعدادات.', update: 'حدّث الآن', applying: 'جارٍ التحديث…',
                editing: 'احفظ أو أنهِ التعديل قبل تحديث التطبيق.', offline: 'اتصل بالإنترنت لتحديث التطبيق.',
                retry: 'لم يكتمل التحديث. جرّب مرة ثانية.'
            } : {
                ready: 'An app update is available', changes: 'Your initials replace your profile photo. Tap them to open Settings.', update: 'Update now', applying: 'Updating…',
                editing: 'Finish or save your edits before updating.', offline: 'Connect to the internet to update.',
                retry: 'The update didn’t finish. Please try again.'
            };
            let registration, banner, status, button, requested = false, activating = null, readyToReload = false, timer = 0;
            let checkedAt = 0;
            const dirtied = new Set();
            function currentForm(event) {
                const el = event.target;
                return el instanceof Element ? el.closest('form') : null;
            }
            function refreshButton() {
                if (!button) return;
                const editing = [...dirtied].some(function (form) {
                    return form.isConnected && !form.closest('[hidden]');
                });
                button.disabled = requested || editing || navigator.onLine === false;
                button.textContent = requested ? labels.applying : labels.update;
                status.textContent = editing ? labels.editing : navigator.onLine === false ? labels.offline : labels.ready + ': ' + labels.changes;
            }
            function offerUpdate() {
                if (!registration.waiting || !service.controller) return;
                if (!banner) {
                    banner = document.createElement('section');
                    banner.className = 'alert alert-info actions';
                    banner.style.cssText = 'display:flex;align-items:center;justify-content:space-between;flex-wrap:wrap;gap:.5rem;';
                    status = document.createElement('span');
                    status.setAttribute('role', 'status');
                    button = document.createElement('button');
                    button.type = 'button';
                    button.className = 'button secondary';
                    banner.append(status, button);
                    (document.querySelector('main') || document.body).prepend(banner);
                    button.addEventListener('click', function () {
                        refreshButton();
                        if (button.disabled) return;
                        if (readyToReload) {
                            window.location.reload();
                            return;
                        }
                        const worker = registration.waiting;
                        if (!worker) return;
                        requested = true;
                        activating = worker;
                        refreshButton();
                        timer = window.setTimeout(function () {
                            requested = false;
                            activating = null;
                            if (!registration.waiting && service.controller) {
                                banner.remove();
                                banner = null;
                                button = null;
                                return;
                            }
                            refreshButton();
                            status.textContent = labels.retry;
                        }, 12000);
                        worker.postMessage({ type: 'ACTIVATE_EXPENSE_TRACKER_UPDATE' });
                    });
                }
                refreshButton();
            }
            function checkUpdate() {
                if (!registration) return;
                offerUpdate();
                if (navigator.onLine !== false && document.visibilityState !== 'hidden' && Date.now() - checkedAt > 30000) {
                    checkedAt = Date.now();
                    registration.update().catch(function () {});
                }
            }
            function onEdit(event) {
                const form = currentForm(event);
                if (form && event.target.matches('input:not([type=hidden]), textarea, select, [contenteditable=true]')) {
                    dirtied.add(form);
                    refreshButton();
                }
            }
            document.addEventListener('input', onEdit, true);
            document.addEventListener('change', onEdit, true);
            document.addEventListener('reset', function (event) {
                dirtied.delete(currentForm(event));
                refreshButton();
            });
            document.addEventListener('click', function () {
                if (banner) window.setTimeout(refreshButton, 0);
            });
            document.addEventListener('visibilitychange', checkUpdate);
            window.addEventListener('pageshow', checkUpdate);
            window.addEventListener('online', checkUpdate);
            window.addEventListener('offline', refreshButton);
            service.addEventListener('controllerchange', function () {
                if (requested && service.controller === activating) {
                    window.clearTimeout(timer);
                    requested = false;
                    readyToReload = true;
                    refreshButton();
                    if (button && !button.disabled) window.location.reload();
                } else if (banner && registration && !registration.waiting) {
                    banner.remove();
                    banner = null;
                    button = null;
                }
            });
            window.addEventListener('load', function () {
                service.register(<?= json_encode(url('sw.js'), JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT); ?>, { updateViaCache: 'none' }).then(function (reg) {
                    registration = reg;
                    function watch(worker) {
                        if (worker) worker.addEventListener('statechange', offerUpdate);
                    }
                    watch(reg.installing);
                    reg.addEventListener('updatefound', function () { watch(reg.installing); });
                    checkUpdate();
                }).catch(function () {});
            });
        })();
    </script>
</body>
</html>
