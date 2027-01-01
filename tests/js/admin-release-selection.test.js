import assert from 'node:assert/strict';
import test from 'node:test';
import { releaseListSelection, releaseReportSelection } from '../../resources/js/alpine/components/admin/release-selection.js';

function page() {
    const box = className => ({ className, checked: false });
    const boxes = [box('release-checkbox'), box('release-checkbox'), box('report-checkbox'), box('report-checkbox'), box('report-checkbox')];
    const root = { querySelectorAll: selector => boxes.filter(item => '.' + item.className === selector) };
    return { boxes, root, of: className => boxes.filter(item => item.className === className) };
}

function mount(factory, root) {
    const component = factory();
    component.$root = root;
    component.init();
    return component;
}

for (const [name, factory, own, other] of [
    ['the release list', releaseListSelection, 'release-checkbox', 'report-checkbox'],
    ['the release reports', releaseReportSelection, 'report-checkbox', 'release-checkbox'],
]) {
    test(`${name} selects, counts and clears only its own boxes`, () => {
        const { root, of } = page();
        of(own)[0].checked = true;
        const component = mount(factory, root);
        assert.equal(component.selectedCount, 1, 'init counts a box the browser restored');

        component.selectAll();
        assert.deepEqual(of(own).map(item => item.checked), of(own).map(() => true));
        assert.deepEqual(of(other).map(item => item.checked), of(other).map(() => false));
        assert.equal(component.selectedCount, of(own).length);

        of(own)[1].checked = false;
        of(other)[0].checked = true;
        component.onCheckboxChange();
        assert.equal(component.selectedCount, of(own).length - 1);
        assert.deepEqual(component.checkboxes(), of(own));

        component.clearSelection();
        assert.deepEqual(of(own).map(item => item.checked), of(own).map(() => false));
        assert.equal(of(other)[0].checked, true, 'the other page\'s boxes are never touched');
        assert.equal(component.selectedCount, 0);
    });
}

test('the selection reads its boxes from the root captured at init', () => {
    const { root, of } = page();
    const component = mount(releaseReportSelection, root);
    component.$root = { querySelectorAll: () => [] };
    assert.deepEqual(component.checkboxes(), of('report-checkbox'));
});
