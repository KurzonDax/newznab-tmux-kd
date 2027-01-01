import assert from 'node:assert/strict';
import test from 'node:test';
import { confirmForm, confirmLink } from '../../resources/js/alpine/components/confirm-link-component.js';

function mount(factory, el) {
    const component = factory();
    component.$el = el;
    component.init();
    return component;
}

function dialogs() {
    const asked = [];
    globalThis.window = { location: { href: '/admin' }, showConfirm: options => asked.push(options) };
    return asked;
}

test('confirmLink keeps its defaults when the data attributes are absent and navigates once confirmed', () => {
    const asked = dialogs();
    const link = mount(confirmLink, { dataset: {}, href: '/admin/delete/7' });
    link.navigate();

    assert.equal(asked.length, 1);
    const { onConfirm, ...shown } = asked[0];
    assert.deepEqual(shown, { title: 'Confirm Action', message: 'Are you sure?', type: 'danger', confirmText: 'Delete', cancelText: 'Cancel' });
    assert.equal(window.location.href, '/admin');
    onConfirm();
    assert.equal(window.location.href, '/admin/delete/7');
});

test('confirmLink reads the data attributes, data-url before the href', () => {
    const asked = dialogs();
    const link = mount(confirmLink, {
        dataset: { url: '/admin/run', message: 'Run it?', title: 'Run', type: 'warning', confirmText: 'Run', cancelText: 'Back' },
        href: '/admin/other',
    });
    link.navigate();

    const { onConfirm, ...shown } = asked[0];
    assert.deepEqual(shown, { title: 'Run', message: 'Run it?', type: 'warning', confirmText: 'Run', cancelText: 'Back' });
    onConfirm();
    assert.equal(window.location.href, '/admin/run');
});

test('confirmForm keeps its own defaults when the data attributes are absent and submits the form once confirmed', () => {
    const asked = dialogs();
    let submitted = 0;
    const form = mount(confirmForm, { dataset: {}, submit() { submitted++; } });
    form.submit();

    assert.equal(asked.length, 1);
    const { onConfirm, ...shown } = asked[0];
    assert.deepEqual(shown, { title: 'Confirm Action', message: 'Are you sure?', type: 'warning', confirmText: 'Confirm', cancelText: 'Cancel' });
    assert.equal(submitted, 0);
    onConfirm();
    assert.equal(submitted, 1);
    assert.equal(window.location.href, '/admin');
});

test('without the styled dialog both fall back to the native confirm', () => {
    let submitted = 0;
    const answers = [true, false];
    globalThis.window = { location: { href: '/admin' } };
    globalThis.confirm = message => { assert.equal(message, 'Sure?'); return answers.shift(); };
    try {
        mount(confirmForm, { dataset: { message: 'Sure?' }, submit() { submitted++; } }).submit();
        mount(confirmLink, { dataset: { message: 'Sure?' }, href: '/admin/go' }).navigate();
    } finally {
        delete globalThis.confirm;
    }
    assert.equal(submitted, 1);
    assert.equal(window.location.href, '/admin');
});
