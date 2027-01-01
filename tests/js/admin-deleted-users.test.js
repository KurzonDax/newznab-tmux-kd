import assert from 'node:assert/strict';
import test from 'node:test';
import { deletedUserClick } from '../../resources/js/alpine/components/admin/deleted-user-actions.js';

function button(className, dataset) {
    return {
        getAttribute: name => dataset[name] ?? null,
        matches: selector => selector === '.' + className,
    };
}

function click(target) {
    let prevented = false;
    const event = {
        target: { closest: selector => (target.matches(selector) ? target : null) },
        preventDefault() { prevented = true; },
    };
    deletedUserClick(event);
    return prevented;
}

function page() {
    const asked = [];
    const form = { action: '', method: '', submitted: 0, submit() { this.submitted++; } };
    globalThis.showConfirm = options => asked.push(options);
    globalThis.document = { getElementById: id => (id === 'individualActionForm' ? form : null) };
    return { asked, form };
}

test('a Restore button asks to restore that user and posts the form to the restore route', () => {
    const { asked, form } = page();
    assert.equal(click(button('restore-user-btn', { 'data-user-id': '42', 'data-username': 'alice' })), true);

    assert.equal(asked.length, 1);
    assert.equal(asked[0].title, 'Restore User');
    assert.equal(asked[0].message, 'Are you sure you want to restore user "alice"?');
    assert.equal(asked[0].type, 'success');
    assert.equal(asked[0].confirmText, 'Restore');
    assert.equal(form.submitted, 0);
    asked[0].onConfirm();
    assert.equal(form.action, '/admin/deleted-users/restore/42');
    assert.equal(form.method, 'POST');
    assert.equal(form.submitted, 1);
});

test('a Delete button asks to delete that user permanently and posts the form to the permanent-delete route', () => {
    const { asked, form } = page();
    assert.equal(click(button('delete-user-btn', { 'data-user-id': '7' })), true);

    assert.equal(asked.length, 1);
    assert.equal(asked[0].title, 'Permanently Delete User');
    assert.equal(asked[0].message, 'Are you sure you want to permanently delete user "this user"? This action cannot be undone.');
    assert.equal(asked[0].type, 'danger');
    assert.equal(asked[0].confirmText, 'Delete Permanently');
    asked[0].onConfirm();
    assert.equal(form.action, '/admin/deleted-users/permanent-delete/7');
    assert.equal(form.method, 'POST');
    assert.equal(form.submitted, 1);
});

test('any other click is left alone', () => {
    const { asked } = page();
    assert.equal(click(button('user-checkbox', {})), false);
    assert.equal(asked.length, 0);
});
