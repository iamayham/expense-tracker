const assert = require('node:assert/strict');
const test = require('node:test');
const vm = require('node:vm');
const {readFileSync} = require('node:fs');

function quickBill() {
    const source = readFileSync('assets/js/app.js', 'utf8');
    const section = source.slice(source.indexOf('function normalizeQuickEntryDigits'), source.indexOf('/* ---------- Quick add:'));
    const handlers = {};
    const fields = {
        '[data-quick-bill-line]': {value:'', addEventListener:(name, fn) => { handlers[name] = fn; }},
        '#bill_title': {value:'', maxLength:120},
        '#bill_amount': {value:''},
        '#bill_due': {value:'', focused:false, focus() { this.focused = true; }},
    };
    const document = {
        addEventListener: (_type, fn) => fn(),
        querySelector: () => ({querySelector:(selector) => fields[selector]}),
    };
    vm.runInNewContext(section, {document});
    return {fields, handlers, type(text) {
        fields['[data-quick-bill-line]'].value = text;
        handlers.input();
    }};
}

test('one-line bills fill name and amount in English and Arabic without inventing a date', () => {
    const bill = quickBill();
    bill.type('Coffee 20');
    assert.equal(bill.fields['#bill_title'].value, 'Coffee');
    assert.equal(bill.fields['#bill_amount'].value, '20');
    bill.type('اشتراك ٢٠٫٥٠');
    assert.equal(bill.fields['#bill_title'].value, 'اشتراك');
    assert.equal(bill.fields['#bill_amount'].value, '20.50');
    assert.equal(bill.fields['#bill_due'].value, '');
});

test('Enter moves to the due date rather than submitting', () => {
    const bill = quickBill();
    bill.type('ChatGPT 20');
    let prevented = false;
    bill.handlers.keydown({key:'Enter',preventDefault() { prevented = true; }});
    assert.ok(prevented);
    assert.ok(bill.fields['#bill_due'].focused);
});
