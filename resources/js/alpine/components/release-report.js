/**
 * Alpine.data('adminReleaseReports') - Admin release reports page
 */
import Alpine from '@alpinejs/csp';
import { releaseReportSelection } from './admin/release-selection.js';

Alpine.data('adminReleaseReports', () => ({
    ...releaseReportSelection(),

    descModalOpen: false,
    descContent: '',
    descReason: '',
    descReporter: '',
    revertModalOpen: false,
    revertActionUrl: '',
    revertStatus: '',
    responseModalOpen: false,
    responseActionUrl: '',
    responseContent: '',
    responseIsPublic: true,

    showDescription(description, reason, reporter) {
        this.descContent = description || 'No additional details provided.';
        this.descReason = reason || 'Unknown';
        this.descReporter = reporter || 'Unknown';
        this.descModalOpen = true;
    },

    closeDescription() { this.descModalOpen = false; },

    showRevert(actionUrl, status) {
        this.revertActionUrl = actionUrl;
        this.revertStatus = status;
        this.revertModalOpen = true;
    },

    closeRevert() { this.revertModalOpen = false; },

    submitRevert() {
        const form = this.$refs.revertForm;
        if (form) { form.action = this.revertActionUrl; form.submit(); }
    },

    showResponse(actionUrl, response, isPublic) {
        this.responseActionUrl = actionUrl;
        this.responseContent = response || '';
        this.responseIsPublic = isPublic !== false;
        this.responseModalOpen = true;
    },

    closeResponse() { this.responseModalOpen = false; },

    responseCharCount() {
        return (this.responseContent || '').length;
    },

    submitResponse() {
        const form = this.$refs.responseForm;
        if (form) { form.action = this.responseActionUrl; form.submit(); }
    },

    validateBulkAction(e) {
        const action = this.componentRoot()?.querySelector('select[name="action"]')?.value;
        const checkedCount = this.checkboxes().filter(cb => cb.checked).length;
        if (!action) { e.preventDefault(); alert('Please select an action.'); return; }
        if (checkedCount === 0) { e.preventDefault(); alert('Please select at least one report.'); return; }
        if (action === 'delete') {
            if (!confirm('Are you sure you want to DELETE ' + checkedCount + ' release(s)? This action cannot be undone.')) e.preventDefault();
        }
    }
}));
