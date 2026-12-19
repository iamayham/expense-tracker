<?php
declare(strict_types=1);

require_once __DIR__ . '/includes/functions.php';
$terms = ($_GET['doc'] ?? '') === 'terms';
$ar = appLang() === 'ar';
$pageTitle = $terms ? ($ar ? 'شروط الاستخدام' : 'Terms of Use') : ($ar ? 'سياسة الخصوصية' : 'Privacy Policy');
$otherHref = $terms ? 'legal.php' : 'legal.php?doc=terms';
$otherLabel = $terms ? ($ar ? 'سياسة الخصوصية' : 'Privacy Policy') : ($ar ? 'شروط الاستخدام' : 'Terms of Use');
$sections = $terms ? [
    ['What the app does', 'وظيفة التطبيق', 'Expense Tracker helps you record expenses, income and bills. It is not a bank or a payment service. “Mark as paid” changes the status in the app only. It does not pay a bill or move money.', 'يساعدك Expense Tracker على تسجيل المصاريف والدخل والفواتير. التطبيق ليس بنكًا ولا خدمة دفع. زر «تسجيل كمدفوعة» يغيّر حالة الفاتورة داخل التطبيق فقط، ولا يدفعها أو يحوّل الأموال.'],
    ['Currencies and reminders', 'العملات والتذكيرات', 'You can record entries in supported currencies. Converted totals are estimates for tracking; the app does not exchange money. Check bill amounts and due dates with the biller directly: reminders can be delayed or missed.', 'تقدر تسجّل العمليات بالعملات المدعومة. المبالغ المحوّلة تقديرية لأغراض التتبع، والتطبيق لا يصرف العملات. تأكد من مبلغ الفاتورة وتاريخ استحقاقها مع الجهة المصدرة؛ ممكن يتأخر التذكير أو ما يوصلك.'],
    ['Using your account', 'استخدام حسابك', 'Keep your login details private and enter only data you’re allowed to use. Don’t try to access other accounts or interfere with the service. You can stop using the app and delete your account from Settings.', 'حافظ على سرية بيانات الدخول، ولا تدخل بيانات ما عندك إذن باستخدامها. لا تحاول الوصول إلى حسابات الآخرين أو تعطيل الخدمة. تقدر توقف استخدام التطبيق وتحذف حسابك من الإعدادات.'],
    ['Changes and legal rights', 'التغييرات والحقوق النظامية', 'We’ll update this page when the terms change. Nothing here limits rights that cannot be waived under applicable law.', 'نحدّث هذه الصفحة إذا تغيّرت الشروط. لا يحدّ أي بند هنا من الحقوق التي لا يجوز التنازل عنها بموجب القانون المطبّق.'],
] : [
    ['Account and app data', 'بيانات الحساب والتطبيق', 'We use your name, email address, password hash and settings to manage your account. We store the expenses, income, bills, categories and receipts you enter so you can view and manage them. We use session cookies to keep you signed in and remember settings.', 'نستخدم اسمك وبريدك الإلكتروني وبصمة كلمة المرور وإعداداتك لإدارة حسابك. نحفظ المصاريف والدخل والفواتير والفئات والإيصالات التي تضيفها حتى تقدر تعرضها وتديرها. نستخدم ملفات تعريف الارتباط لإبقاء جلسة الدخول وحفظ التفضيلات.'],
    ['Reminders and offline entries', 'التذكيرات والمصاريف بدون اتصال', 'We send account emails such as password reset codes when needed. Bill reminder emails and push notifications are optional and can be turned off in Settings. If you add an expense offline, it is stored on that device until it can sync to your account.', 'نرسل رسائل الحساب عند الحاجة، مثل رمز إعادة تعيين كلمة المرور. رسائل تذكير الفواتير والإشعارات اختيارية وتقدر توقفها من الإعدادات. إذا أضفت مصروفًا بدون إنترنت، يُحفظ على جهازك حتى تتم مزامنته مع حسابك.'],
    ['Service providers', 'مزوّدو الخدمة', 'Hostinger hosts the app and its database. Brevo sends account emails and optional bill reminders, using the recipient address and message content.', 'تستضيف Hostinger التطبيق وبياناته. وترسل Brevo رسائل الحساب وتذكيرات الفواتير الاختيارية، باستخدام عنوان المستلم ومحتوى الرسالة.', 'Your browser’s push service delivers notifications if enabled, and Google Fonts loads the Arabic typeface. We may disclose data when legally required.', 'إذا فعّلت الإشعارات، توصلها خدمة متصفحك. ويُحمّل الخط العربي من Google Fonts. قد نفصح عن البيانات إذا طلب القانون ذلك.'],
    ['Retention and your choices', 'الاحتفاظ بالبيانات وخياراتك', 'We keep the records in your account while you use the service unless you delete them. In Settings you can correct account details or delete your account. Backups may retain copies until they expire. You can contact us to ask for a copy, correction or deletion of your data, or to ask how your information is handled.', 'نحتفظ بالسجلات في حسابك ما دمت تستخدم الخدمة ما لم تحذفها. تقدر تصحّح بياناتك أو تحذف حسابك من الإعدادات. قد تبقى نسخ من البيانات في النسخ الاحتياطية حتى انتهاء فترة الاحتفاظ بها. تقدر تتواصل معنا لطلب نسخة من بياناتك أو تصحيحها أو حذفها، أو للاستفسار عن طريقة استخدامها.'],
];
require_once __DIR__ . '/includes/header.php';
?>
<article class="card" style="max-inline-size:46rem;margin-inline:auto;padding:clamp(1rem,4vw,2.5rem);line-height:1.75;overflow-wrap:anywhere">
    <?= languageSwitch($terms ? 'legal.php?doc=terms' : 'legal.php', 'auth-lang-switch'); ?>
    <p class="muted">Expense Tracker</p>
    <h1><?= e($pageTitle); ?></h1>
    <p class="muted"><?= e($ar ? 'آخر تحديث: 19 ديسمبر 2026' : 'Last updated: December 19, 2026'); ?></p>
    <?php foreach ($sections as $row): ?>
        <section style="margin-block-start:1.5rem">
            <h2><?= e($row[$ar ? 1 : 0]); ?></h2>
            <p><?= e($row[$ar ? 3 : 2]); ?></p>
            <?php if (isset($row[4], $row[5])): ?>
                <p><?= e($row[$ar ? 5 : 4]); ?></p>
            <?php endif; ?>
        </section>
    <?php endforeach; ?>
    <section style="margin-block-start:1.5rem">
        <h2><?= e($ar ? 'التواصل' : 'Contact'); ?></h2>
        <p><?= e($ar ? 'يدير أيهم كلثم هذا التطبيق. للاستفسارات:' : 'Expense Tracker is operated by Ayham Kalsam. For questions:'); ?>
            <a href="mailto:ayham.kalsam@gmail.com"><bdi>ayham.kalsam@gmail.com</bdi></a>
        </p>
    </section>
    <nav style="display:flex;flex-wrap:wrap;gap:.75rem 1.25rem;margin-block-start:1.5rem">
        <a href="<?= e(url($otherHref)); ?>"><?= e($otherLabel); ?></a>
        <a href="<?= e(url($loggedIn ? 'pages/settings.php#legal' : 'auth/register.php')); ?>"><?= e($loggedIn ? ($ar ? 'العودة للإعدادات' : 'Back to Settings') : ($ar ? 'العودة للتسجيل' : 'Back to registration')); ?></a>
    </nav>
</article>
<?php require_once __DIR__ . '/includes/footer.php'; ?>
