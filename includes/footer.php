        </main>
    </div>
</div>

    <?php $jsVersion = (string) (filemtime(__DIR__ . '/../assets/js/app.js') ?: time()); ?>
    <script defer src="https://cdn.jsdelivr.net/npm/chart.js"></script>
    <script>window.APP_LANG = <?= json_encode(appLang()); ?>; window.APP_I18N = <?= json_encode(appLang() === 'ar' ? arabicDictionary() : new stdClass(), JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP); ?>;</script>
    <script src="<?= e(url('assets/js/app.js?v=' . $jsVersion)); ?>"></script>
    <script>
        if ('serviceWorker' in navigator) {
            window.addEventListener('load', function () {
                navigator.serviceWorker.register('<?= e(url('sw.js')); ?>').catch(function () {
                    // Ignore service worker registration failures.
                });
            });
        }
    </script>
</body>
</html>
