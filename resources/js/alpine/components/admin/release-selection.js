/**
 * Bulk row selection of the admin release list (admin/release-list.js) and the release reports
 * page (release-report.js), kept free of any Alpine import so it can be exercised headlessly.
 * Each page selects only its own boxes, read from the component root captured at init.
 */
function checkboxSelection(selector) {
    return {
        selectedCount: 0,
        rootEl: null,

        init() {
            this.rootEl = this.$root;
            this.syncSelectionState();
        },

        componentRoot() {
            return this.rootEl || this.$root;
        },

        checkboxes() {
            const root = this.componentRoot();

            return root ? [...root.querySelectorAll(selector)] : [];
        },

        setAllSelection(checked) {
            const boxes = this.checkboxes();
            boxes.forEach(cb => {
                cb.checked = checked;
            });
            this.selectedCount = checked ? boxes.length : 0;
        },

        selectAll() {
            this.setAllSelection(true);
        },

        clearSelection() {
            this.setAllSelection(false);
        },

        syncSelectionState() {
            this.selectedCount = this.checkboxes().filter(cb => cb.checked).length;
        },

        onCheckboxChange() {
            this.syncSelectionState();
        },
    };
}

/** The admin release list's `.release-checkbox` rows. */
export const releaseListSelection = () => checkboxSelection('.release-checkbox');

/** The release reports page's `.report-checkbox` rows. */
export const releaseReportSelection = () => checkboxSelection('.report-checkbox');
