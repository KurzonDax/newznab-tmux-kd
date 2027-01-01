/**
 * The deleted-users page's Restore and Delete Permanently row buttons, kept free of any Alpine
 * import so they can be exercised headlessly. features.js hands document clicks to
 * `deletedUserClick`.
 *
 * Each button asks first, then posts #individualActionForm to its own route for the user in
 * data-user-id.
 */
const USER_ACTIONS = [
    {
        selector: '.restore-user-btn',
        title: 'Restore User',
        message: username => 'Are you sure you want to restore user "' + username + '"?',
        type: 'success',
        confirmText: 'Restore',
        route: '/admin/deleted-users/restore/',
    },
    {
        selector: '.delete-user-btn',
        title: 'Permanently Delete User',
        message: username => 'Are you sure you want to permanently delete user "' + username + '"? This action cannot be undone.',
        type: 'danger',
        confirmText: 'Delete Permanently',
        route: '/admin/deleted-users/permanent-delete/',
    },
];

export function deletedUserClick(e) {
    for (const action of USER_ACTIONS) {
        const button = e.target.closest(action.selector);
        if (!button) continue;
        e.preventDefault();
        const userId = button.getAttribute('data-user-id');
        const username = button.getAttribute('data-username') || 'this user';
        showConfirm({ title: action.title, message: action.message(username), type: action.type, confirmText: action.confirmText, onConfirm: function() {
            const form = document.getElementById('individualActionForm');
            if (form) { form.action = action.route + userId; form.method = 'POST'; form.submit(); }
        }});
        return;
    }
}
