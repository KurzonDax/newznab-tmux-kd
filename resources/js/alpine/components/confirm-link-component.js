/**
 * The `confirmLink` and `confirmForm` component bodies, kept free of any Alpine import so they
 * can be exercised headlessly. `confirm-link.js` is the thin registration shim.
 *
 * Both ask with the styled confirmation modal (native confirm() when it is missing) and read
 * data-message, data-title, data-type, data-confirm-text and data-cancel-text from the root.
 * They differ only in their defaults and in what a yes does.
 */
function confirmAction(defaults) {
    return {
        message: 'Are you sure?',
        title: 'Confirm Action',
        type: defaults.type,
        confirmText: defaults.confirmText,
        cancelText: 'Cancel',

        init() {
            const data = this.$el.dataset;
            this.message = data.message || 'Are you sure?';
            this.title = data.title || 'Confirm Action';
            this.type = data.type || defaults.type;
            this.confirmText = data.confirmText || defaults.confirmText;
            this.cancelText = data.cancelText || 'Cancel';
        },

        _ask(onConfirm) {
            if (typeof window.showConfirm === 'function') {
                window.showConfirm({
                    title: this.title,
                    message: this.message,
                    type: this.type,
                    confirmText: this.confirmText,
                    cancelText: this.cancelText,
                    onConfirm,
                });
            } else if (confirm(this.message)) {
                // Fallback to native confirm if modal not available
                onConfirm();
            }
        },
    };
}

/**
 * Confirm before navigating to a URL.
 * Usage: x-data="confirmLink" data-url="/path" data-message="Are you sure?" data-title="Confirm" data-type="danger"
 */
export function confirmLink() {
    const action = confirmAction({ type: 'danger', confirmText: 'Delete' });
    return {
        ...action,
        url: '',

        init() {
            action.init.call(this);
            this.url = this.$el.dataset.url || this.$el.href || '';
        },

        navigate() {
            const url = this.url;
            this._ask(() => { window.location.href = url; });
        },
    };
}

/**
 * Confirm before submitting a form.
 * Usage on form: x-data="confirmForm" data-message="Are you sure?" data-title="Confirm" data-type="warning"
 */
export function confirmForm() {
    return {
        ...confirmAction({ type: 'warning', confirmText: 'Confirm' }),

        submit() {
            const form = this.$el;
            this._ask(() => { form.submit(); });
        },
    };
}
