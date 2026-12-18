const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const test = require('node:test');
const vm = require('node:vm');

const header = fs.readFileSync(path.join(__dirname, '../includes/header.php'), 'utf8');
const avatarScript = header.match(/\(function \(\) \{\s*const syncAvatar[\s\S]*?\}\)\(\);/)[0];

test('only a successfully loaded avatar replaces initials; network errors restore them', () => {
    class Image {
        constructor({ naturalWidth, complete, avatar = true }) {
            Object.assign(this, { naturalWidth, complete, avatar, hidden: true });
        }
        hasAttribute(name) {
            return this.avatar && name === 'data-avatar-image';
        }
    }

    const loaded = new Image({ naturalWidth: 64, complete: true });
    const failed = new Image({ naturalWidth: 0, complete: true });
    const pending = new Image({ naturalWidth: 0, complete: false });
    const unrelated = new Image({ naturalWidth: 64, complete: true, avatar: false });
    const events = {};
    vm.runInNewContext(avatarScript, {
        HTMLImageElement: Image,
        document: {
            addEventListener: (name, fn, capture) => { events[name] = { fn, capture }; },
            querySelectorAll: (selector) => {
                assert.equal(selector, '[data-avatar-image]');
                return [loaded, failed, pending];
            },
        },
    });

    assert.equal(events.load.capture, true);
    assert.equal(events.error.capture, true);
    events.DOMContentLoaded.fn();
    assert.equal(loaded.hidden, false);
    assert.equal(failed.hidden, true);
    assert.equal(pending.hidden, true);

    pending.naturalWidth = 100;
    events.load.fn({ target: pending, type: 'load' });
    assert.equal(pending.hidden, false);

    events.error.fn({ target: pending, type: 'error' });
    assert.equal(pending.hidden, true);

    events.load.fn({ target: unrelated, type: 'load' });
    assert.equal(unrelated.hidden, true);
});
