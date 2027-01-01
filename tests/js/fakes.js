import { readFileSync } from 'node:fs';
import { tvImageDialog } from '../../resources/js/alpine/components/tv-dialogs-component.js';
import { tvReleases } from '../../resources/js/alpine/components/tv-releases-component.js';

// Fakes shared by the tests in tests/js. Not a test file: `node --test tests/js/*.test.js` never runs it on its own.

/** A fake element's attributes: getAttribute, setAttribute, removeAttribute and hasAttribute over `values`. */
export function attributes(initial = {}) {
    const values = { ...initial };
    return {
        values,
        getAttribute: name => values[name] ?? null,
        setAttribute(name, value) { values[name] = String(value); },
        removeAttribute(name) { delete values[name]; },
        hasAttribute: name => name in values,
    };
}

/** The TV screens' image dialog, mounted on a fake document; `click` is its document click handler. */
export function imageDialog(image = {}) {
    const listeners = {};
    globalThis.window = { requestAnimationFrame: callback => callback() };
    globalThis.document = {
        addEventListener: (name, handler) => { listeners[name] = handler; },
        removeEventListener() {},
        createElement: tag => ({ tag, children: [], append(...nodes) { this.children.push(...nodes); } }),
    };
    const dialog = tvImageDialog();
    dialog.$refs = { player: { replaceChildren() {}, querySelector: () => null }, image };
    dialog.$nextTick = callback => callback();
    dialog.init();
    return { dialog, click: listeners.click };
}

/** A releases list (tvReleases) at a URL, its sort remembered under preferenceRoot, with the name search's field and clear button. */
export function screen(href, preferenceRoot) {
    const requests = [], history = [], posts = [];
    globalThis.document = { querySelector: () => null };
    globalThis.window = {
        location: { href, assign(url) { this.href = url; } },
        history: { replaceState: (state, title, url) => { history.push(url); window.location.href = url; } },
        showToast() {},
    };
    globalThis.fetch = async (url, options = {}) => {
        if (options.method === 'POST') {
            posts.push(JSON.parse(options.body));
            return { ok: true, json: async () => ({}) };
        }
        requests.push(String(url));
        return { ok: true, redirected: false, text: async () => '<nav>new list</nav>' };
    };
    const component = tvReleases();
    component.$el = { dataset: { preferenceUrl: '/profile/update-view', preferenceRoot, filtersClock: '5000' }, querySelectorAll: () => [], querySelector: () => null };
    const classes = new Set(['tv-name-search-clear', 'is-hidden']);
    const clear = {
        classList: { toggle: (name, on) => (on ? classes.add(name) : classes.delete(name)), contains: name => classes.has(name) },
        get hidden() { return classes.has('is-hidden'); },
        setAttribute(name, value) { this[name] = value; },
        removeAttribute(name) { delete this[name]; },
    };
    const field = { value: '', focused: false, focus() { this.focused = true; } };
    component.$refs = { list: { innerHTML: '' }, nameSearch: field, nameClear: clear };
    component.init();
    return { component, requests, history, posts, field, clear };
}

/** A CSS file's rules, comments dropped: each selector to its declarations, joined across the rules that name it. */
export function cssRules(file) {
    const rules = new Map();
    for (const [, selectors, body] of readFileSync(new URL(file, import.meta.url), 'utf8').replace(/\/\*[\s\S]*?\*\//g, '').matchAll(/([^{}]+)\{([^{}]*)\}/g)) {
        for (const selector of selectors.split(',').map(part => part.trim().replace(/\s+/g, ' '))) {
            rules.set(selector, [rules.get(selector) ?? '', body.trim()].filter(Boolean).join(' '));
        }
    }
    return rules;
}

/** A control the modal code can focus: connected, laid out, and taking `document.activeElement` when focused. */
export function focusable(document) {
    return { isConnected: true, getClientRects: () => [1], focus() { document.activeElement = this; } };
}

/** Alpine's reactivity, enough for modalLifecycle: setting `open` runs the $watch callback; $nextTick runs at once. */
export function watchOpen(component) {
    let watcher = () => {};
    let open = component.open;
    Object.defineProperty(component, 'open', { get: () => open, set(value) { open = value; watcher(value); }, configurable: true });
    component.$watch = (name, fn) => { watcher = fn; };
    component.$nextTick = fn => fn();
}
