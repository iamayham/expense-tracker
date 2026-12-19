/* Expense entries saved on this device only until the same account acknowledges them. */
(function () {
    'use strict';
    const active = 'expense-tracker:offline:account:v1';
    const prefix = 'expense-tracker:offline:entry:v1:';
    const shell = document.getElementById('offlineExpenses');
    const onlineConfig = document.getElementById('offlineConfig');
    const copy = {
        mode: ['Offline workspace', 'مساحة العمل بدون نت'],
        setup: ['Offline setup needed', 'فعّل الحفظ بدون نت أولًا'],
        back: ['Back to expenses', 'رجوع إلى المصاريف'],
        first: ['Open the app and sign in once while online to use offline expenses on this device.', 'افتح التطبيق وسجّل الدخول مرة وأنت متصل عشان تضيف المصاريف على هذا الجهاز بدون نت.'],
        add: ['Add expense', 'إضافة مصروف'],
        notice: ['Save now. It syncs automatically when you’re back online in the app.', 'احفظ الآن. يتزامن المصروف تلقائيًا لما يرجع النت وأنت فاتح التطبيق.'],
        title: ['Name', 'الاسم'], amount: ['Amount', 'المبلغ'], currency: ['Currency', 'العملة'],
        date: ['Date', 'التاريخ'], category: ['Category', 'الفئة'], payment: ['Payment status', 'حالة الدفع'],
        paid: ['Paid', 'مدفوع'], unpaid: ['Not paid', 'غير مدفوع'], save: ['Save expense', 'حفظ المصروف'],
        waiting: ['Waiting to sync', 'بانتظار المزامنة'],
        syncing: ['Syncing expenses…', 'جاري مزامنة المصاريف…'],
        problem: ['An expense needs attention before it can sync.', 'فيه مصروف يحتاج مراجعة قبل المزامنة.'],
        review: ['Review', 'مراجعة'],
        saved: ['Saved on this device · Waiting to sync', 'انحفظ على الجهاز · بانتظار المزامنة'],
        synced: ['Expenses synced to your account.', 'تمت مزامنة المصاريف مع حسابك.'],
        failed: ['Could not save on this device. Your entry is still in the form.', 'تعذّر الحفظ على الجهاز. بيانات المصروف لسه في النموذج.'],
        rejected: ['Needs attention before it can sync.', 'تعذّرت مزامنة هذا المصروف.'],
        account: ['Sign in to the same account to sync these expenses.', 'سجّل الدخول بنفس الحساب عشان تتزامن مصاريفك.'],
        invalid: ['Check the name, amount, date, and category.', 'تأكد من الاسم والمبلغ والتاريخ والفئة.'],
        receipt: ['Connect to the internet to save a receipt, or remove the photo and save the expense offline.', 'اتصل بالإنترنت لحفظ الإيصال، أو شيل الصورة واحفظ المصروف بدون نت.'],
        full: ['Too many unsynced expenses. Reconnect before adding more.', 'وصلت للحد الأقصى للمصاريف غير المتزامنة. اتصل بالإنترنت قبل إضافة المزيد.'],
        remove: ['Remove from this device', 'حذف من هذا الجهاز'],
        confirm: ['Remove this unsynced expense from this device?', 'تحذف هذا المصروف غير المتزامن من الجهاز؟'],
        openQueue: ['Offline expenses', 'المصاريف بدون إنترنت'],
    };
    const read = (key) => {
        const raw = localStorage.getItem(key);
        return raw ? JSON.parse(raw) : null;
    };
    let config;
    try {
        if (onlineConfig) {
            config = JSON.parse(onlineConfig.dataset.config);
            if (config.scope) localStorage.setItem(active, JSON.stringify(config));
            else {
                localStorage.removeItem(active);
                return;
            }
        } else if (shell) config = read(active);
    } catch (_) {
        return;
    }
    const lang = config?.lang === 'ar' || document.documentElement.lang === 'ar' ? 1 : 0;
    const t = (key) => copy[key][lang];
    if (shell) {
        document.documentElement.lang = lang ? 'ar' : 'en';
        document.documentElement.dir = lang ? 'rtl' : 'ltr';
        if (['light', 'dark'].includes(config?.theme)) document.documentElement.dataset.theme = config.theme;
        shell.querySelectorAll('[data-copy]').forEach((el) => { el.textContent = t(el.dataset.copy); });
        const appLink = document.getElementById('offlineAppLink');
        if (appLink) {
            const updateLink = () => { appLink.hidden = navigator.onLine === false; };
            window.addEventListener('online', updateLink);
            window.addEventListener('offline', updateLink);
            window.addEventListener('pageshow', updateLink);
            updateLink();
        }
    }
    if (!config?.scope || !Array.isArray(config.categories) || !Array.isArray(config.currencies)) return;

    function queue() {
        const records = [];
        const base = prefix + config.scope + ':';
        for (let i = 0; i < localStorage.length; i++) {
            const key = localStorage.key(i);
            if (!key || !key.startsWith(base)) continue;
            try {
                const value = read(key);
                if (value?.client_id && key === base + value.client_id) records.push({ key, value });
            } catch (_) { /* Data not created by this version is not uploaded. */ }
        }
        return records.sort((a, b) => a.value.created - b.value.created);
    }

    let statusBox = document.getElementById('offlineStatus');
    const notice = (message, target = statusBox) => {
        if (target) target.textContent = message;
    };
    const list = document.getElementById('offlineList');
    let queueLink, reviewLink;
    let syncing = false;
    let feedback = '';
    let formMessage;
    let syncNoticeTimer;
    const publishStatus = (key) => {
        feedback = key;
        window.clearTimeout(syncNoticeTimer);
        if (key === 'synced') {
            if (formMessage) notice('', formMessage);
            syncNoticeTimer = window.setTimeout(() => { feedback = ''; if (shell) notice(''); render(); }, 6500);
        }
    };
    function show(el, visible) {
        el.hidden = !visible;
        // The shared button class supplies display:inline-flex, overriding the HTML hidden default.
        el.style.display = visible ? '' : 'none';
    }
    function isActiveAccount() {
        try { return read(active)?.scope === config.scope; } catch (_) { return false; }
    }
    function render() {
        const activeNow = isActiveAccount();
        const records = activeNow ? queue() : [];
        const online = navigator.onLine !== false;
        const needsReview = records.some(({value}) => value.rejected);
        if (queueLink) {
            show(queueLink, activeNow && !online);
            show(reviewLink, activeNow && online && needsReview && !syncing);
            const key = !activeNow ? '' : syncing ? 'syncing' : needsReview ? 'problem'
                : records.length ? (feedback === 'account' ? 'account' : 'waiting') : feedback;
            notice(key ? t(key) : '');
        }
        if (!shell) return;
        if (!activeNow) notice('');
        else if (feedback || syncing) notice(t(syncing ? 'syncing' : feedback));
        const ready = isActiveAccount() && config.categories.length > 0;
        document.getElementById('offlineUnavailable').hidden = ready;
        document.getElementById('offlineAdd').hidden = !ready;
        document.getElementById('offlinePending').hidden = !ready || records.length === 0;
        list.replaceChildren();
        if (!ready) return;
        records.forEach(({key, value}) => {
            const row = document.createElement('li');
            const title = document.createElement('strong');
            title.textContent = value.title + ' · ' + value.currency + ' ' + value.amount;
            const details = document.createElement('small');
            details.textContent = value.expense_date + ' · ' + t(value.payment_status === 'paid' ? 'paid' : 'unpaid');
            const state = document.createElement('small');
            state.textContent = t(value.rejected ? 'rejected' : syncing ? 'syncing' : 'waiting');
            row.append(title, details, state);
            if (value.rejected) {
                const why = document.createElement('p');
                why.className = 'problem';
                why.textContent = value.rejected;
                const remove = document.createElement('button');
                remove.type = 'button';
                remove.textContent = t('remove');
                remove.addEventListener('click', () => {
                    if (isActiveAccount() && window.confirm(t('confirm'))) {
                        localStorage.removeItem(key);
                        render();
                    }
                });
                row.append(why, remove);
            }
            list.append(row);
        });
    }

    function today() {
        const now = new Date();
        return new Date(now.getTime() - now.getTimezoneOffset() * 60000).toISOString().slice(0, 10);
    }

    function record(form) {
        if (!isActiveAccount()) return 'account';
        const data = new FormData(form);
        if (data.get('receipt')?.size) return 'receipt';
        const title = String(data.get('title') || '').trim();
        const amount = Number(data.get('amount'));
        const currency = String(data.get('currency') || config.currency);
        const expense_date = String(data.get('expense_date') || '');
        const category_id = String(data.get('category_id') || '');
        const payment_status = expense_date > today() || data.get('payment_status') !== 'paid' ? 'pending' : 'paid';
        if (!title || [...title].length > 150 || !Number.isFinite(amount) || amount < .01 || amount > 99999999.99
            || Math.abs(amount * 100 - Math.round(amount * 100)) > 0.00001
            || !config.currencies.includes(currency) || !config.categories.some((c) => c.id === category_id)
            || !/^\d{4}-\d{2}-\d{2}$/.test(expense_date)) return 'invalid';
        try {
            if (queue().length >= 100) return 'full';
            const client_id = crypto.randomUUID();
            const value = {client_id, title, amount: amount.toFixed(2), currency, expense_date, category_id, payment_status, created: Date.now()};
            localStorage.setItem(prefix + config.scope + ':' + client_id, JSON.stringify(value));
            return null;
        } catch (_) {
            return 'failed';
        }
    }

    async function request(method, body) {
        return fetch(config.endpoint, {
            method, body, credentials: 'same-origin', cache: 'no-store', redirect: 'error',
            signal: typeof AbortSignal.timeout === 'function' ? AbortSignal.timeout(12000) : undefined,
        });
    }
    async function sync() {
        if (syncing || navigator.onLine === false || !isActiveAccount()) return;
        const records = queue().filter(({value}) => !value.rejected);
        if (!records.length) return;
        syncing = true;
        feedback = '';
        render();
        let acknowledged = 0;
        try {
            const initial = await request('GET');
            if (!initial.ok) {
                if (initial.status === 401) publishStatus('account');
                return;
            }
            const { data: session } = await initial.json();
            if (session?.scope !== config.scope || !session.csrf) {
                publishStatus('account');
                return;
            }
            for (const {key, value} of records) {
                if (!isActiveAccount()) break;
                if (!localStorage.getItem(key)) continue;
                const form = new FormData();
                for (const field of ['client_id', 'title', 'amount', 'currency', 'expense_date', 'category_id', 'payment_status']) {
                    form.set(field, value[field]);
                }
                form.set('scope', config.scope);
                form.set('csrf_token', session.csrf);
                const response = await request('POST', form);
                if (![200, 422].includes(response.status)) break;
                const result = await response.json();
                if (response.status === 200 && result.success === true) {
                    localStorage.removeItem(key);
                    acknowledged++;
                } else if (response.status === 422 && localStorage.getItem(key)) {
                    value.rejected = result.message || t('rejected');
                    localStorage.setItem(key, JSON.stringify(value));
                }
            }
        } catch (_) {
            // Keep each unacknowledged item and retry when the app is connected again.
        } finally {
            syncing = false;
            if (acknowledged) {
                if (isActiveAccount()) publishStatus('synced');
                window.dispatchEvent(new CustomEvent('expense:offline-synced'));
            }
            render();
        }
    }

    if (shell) {
        const form = document.getElementById('offlineForm');
        const populate = (name, values, selected) => {
            const el = form.elements.namedItem(name);
            values.forEach(([id, label]) => el.add(new Option(label, id, false, id === selected)));
        };
        populate('category_id', config.categories.map(({id, label}) => [id, label]));
        populate('currency', config.currencies.map((id) => [id, id]), config.currency);
        const date = form.elements.expense_date;
        const payment = form.elements.payment_status;
        const paidOption = payment.querySelector('option[value="paid"]');
        const updatePaymentDefault = () => {
            const wasFuture = paidOption.disabled;
            paidOption.disabled = date.value > today();
            if (paidOption.disabled) payment.value = 'pending';
            else if (wasFuture) payment.value = 'paid';
        };
        date.value = today();
        date.addEventListener('input', updatePaymentDefault);
        date.addEventListener('change', updatePaymentDefault);
        updatePaymentDefault();
        form.addEventListener('submit', (event) => {
            event.preventDefault();
            publishStatus('');
            const error = record(form);
            notice(t(error || 'saved'));
            if (!error) {
                form.elements.title.value = '';
                form.elements.amount.value = '';
                form.elements.title.focus();
                render();
                void sync();
            }
        });
    } else {
        const main = document.querySelector('main.container');
        if (main) {
            queueLink = document.createElement('a');
            queueLink.className = 'button secondary';
            queueLink.href = config.page;
            queueLink.textContent = t('openQueue');
            show(queueLink, false);
            reviewLink = document.createElement('a');
            reviewLink.href = config.page;
            reviewLink.textContent = t('review');
            reviewLink.style.marginInlineStart = '.5rem';
            show(reviewLink, false);
            statusBox = document.createElement('span');
            statusBox.className = 'muted';
            statusBox.setAttribute('role', 'status');
            main.prepend(queueLink, statusBox, reviewLink);
        }
        document.addEventListener('submit', (event) => {
            const form = event.target;
            if (navigator.onLine !== false || !form.matches('[data-quick-add-form]')) return;
            event.preventDefault();
            event.stopImmediatePropagation();
            let message = form.querySelector('[data-offline-message]');
            if (!message) {
                message = document.createElement('p');
                message.dataset.offlineMessage = '';
                message.setAttribute('role', 'status');
                form.appendChild(message);
            }
            formMessage = message;
            publishStatus('');
            const error = record(form);
            notice(t(error || 'saved'), message);
            if (!error) {
                form.reset();
                render();
            }
        }, true);
    }

    function refresh() { render(); void sync(); }
    window.addEventListener('online', refresh);
    window.addEventListener('offline', render);
    window.addEventListener('storage', render);
    window.addEventListener('pageshow', refresh);
    document.addEventListener('visibilitychange', () => {
        if (!document.hidden) refresh();
    });
    window.setInterval(() => { if (!document.hidden) void sync(); }, 30000);
    refresh();
}());
