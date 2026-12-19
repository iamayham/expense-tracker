const assert = require('node:assert/strict');
const vm = require('node:vm');
const test = require('node:test');
const {readFileSync} = require('node:fs');

function browser() {
    const files = new Map();
    const handlers = {};
    const results = [];
    const sent = [];
    const statuses = [];
    const navigator = {onLine: false};
    const localStorage = {
        get length() { return files.size; },
        key: (i) => [...files.keys()][i],
        getItem: (key) => files.get(key) || null,
        setItem: (key, value) => files.set(key, value),
        removeItem: (key) => files.delete(key),
    };
    const config = {
        scope: 'signed-in-account', currency: 'SAR', currencies: ['SAR'],
        categories: [{id:'12', label:'Food'}], endpoint:'/api/offline-expense.php',
    };
    let currentScope = config.scope;
    let dropFirstResponse = true;
    const elements = [];
    const document = {
        documentElement: {lang:'en'},
        getElementById: (id) => id === 'offlineConfig' ? {dataset:{config:JSON.stringify(config)}} : null,
        querySelector: () => ({prepend: (...nodes) => elements.push(...nodes)}),
        createElement: () => ({dataset: {}, style: {}, setAttribute() {}}),
        addEventListener: (type, fn) => { handlers[type] = fn; },
    };
    class FormData {
        constructor(form) { this.fields = new Map(Object.entries(form?.fields || {})); }
        set(k, v) { this.fields.set(k, v); }
        get(k) { return this.fields.get(k); }
    }
    const context = {
        window: {addEventListener: document.addEventListener, setInterval(){}, setTimeout(){}, clearTimeout(){}, dispatchEvent(){}},
        document, navigator, localStorage, FormData, CustomEvent: class {},
        AbortSignal: {}, crypto: {randomUUID: () => 'a3c346ac-08f2-48f7-a8d9-c4ae3bcaf3aa'},
        fetch: async (_url, {method,body}) => {
            if (method === 'GET') return {ok: true, json: async () => ({data:{scope:currentScope,csrf:'fake-csrf'}})};
            const id = body.get('client_id');
            sent.push(id);
            statuses.push(body.get('payment_status'));
            if (dropFirstResponse) { dropFirstResponse = false; throw new Error('Connection lost after commit'); }
            return {status:200, json:async () => ({success:true})};
        },
    };
    vm.runInNewContext(readFileSync('assets/js/offline-expenses.js','utf8'),context);
    return {
        entries: () => [...files.values()].map(JSON.parse).filter((v) => v.client_id),
        submit(changes = {}) {
            const form = {
                fields: {title:'Lunch',amount:'25.40',currency:'SAR',expense_date:'2026-12-18',category_id:'12',payment_status:'paid',...changes},
                matches: () => true, querySelector: () => null, appendChild: (node) => results.push(node),
                reset() {},
            };
            handlers.submit({target:form, preventDefault(){}, stopImmediatePropagation(){}});
            return results.at(-1).textContent;
        },
        async online(scope = config.scope) {
            currentScope = scope;
            navigator.onLine = true;
            handlers.online();
            await new Promise((done) => setImmediate(done));
        },
        queueLink: () => elements[0],
        notice: () => elements[1].textContent,
        sent,
        statuses,
    };
}

test('saves without a connection and retries with the identical key after a dropped acknowledgement', async () => {
    const app = browser();
    assert.match(app.submit(), /Saved on this device/);
    assert.equal(app.entries()[0].amount, '25.40');
    assert.equal(app.sent.length, 0);
    await app.online();
    assert.equal(app.entries().length, 1);
    await app.online();
    assert.deepEqual(app.sent, [app.sent[0], app.sent[0]]);
    assert.equal(app.entries().length, 0);
});

test('never uploads the queued expense into a different signed-in account', async () => {
    const app = browser();
    app.submit();
    await app.online('wrong-account');
    assert.equal(app.sent.length, 0);
    assert.equal(app.entries().length, 1);
});

test('does not claim local success for file attachments or invalid data', () => {
    const app = browser();
    assert.match(app.submit({receipt:{size:42}}), /save a receipt/);
    assert.match(app.submit({amount:'-9'}), /Check the name/);
    assert.equal(app.entries().length, 0);
});

test('an offline navigation redirects to the cached offline expenses screen', async () => {
    const handlers = {};
    const scope = 'https://tracker.example/app/';
    vm.runInNewContext(readFileSync('sw.js','utf8'), {
        self:{location:{origin:'https://tracker.example'},registration:{scope},addEventListener:(name,fn)=>handlers[name]=fn},
        caches:{match:async (url) => url === scope + 'offline.html' ? new Response('Offline') : undefined},
        fetch:async () => {throw new Error('Offline');},
        Response, URL, setTimeout:() => {},
    });
    let response;
    handlers.fetch({request:{url:scope+'pages/expenses.php',method:'GET',mode:'navigate'},respondWith:(value)=>{response=value;}});
    const result = await response;
    assert.equal(result.status,302);
    assert.equal(result.headers.get('Location'),scope+'offline.html');
});

test('future expenses are saved and synced as not paid', async () => {
    const app = browser();
    assert.match(app.submit({expense_date:'2099-01-15'}), /Saved on this device/);
    assert.equal(app.entries()[0].payment_status, 'pending');
    await app.online();
    await app.online();
    assert.deepEqual(app.statuses, ['pending', 'pending']);
});

test('past expense keeps its selected payment state', () => {
    for (const payment_status of ['paid', 'pending']) {
        const app = browser();
        app.submit({expense_date:'2020-01-01',payment_status});
        assert.equal(app.entries()[0].payment_status, payment_status);
    }
});


test('online hides the offline action even while an expense is queued', async () => {
    const app = browser();
    assert.equal(app.queueLink().hidden, false);
    assert.equal(app.queueLink().textContent, "Offline expenses");
    assert.match(app.submit(), /Waiting to sync/);
    await app.online();
    assert.equal(app.entries().length, 1);
    assert.equal(app.queueLink().hidden, true);
    assert.equal(app.queueLink().style.display, 'none');
    assert.equal(app.notice(), 'Waiting to sync');
    await app.online();
    assert.equal(app.queueLink().hidden, true);
    assert.equal(app.notice(), 'Expenses synced to your account.');
});
