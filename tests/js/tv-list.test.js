import assert from 'node:assert/strict';
import test from 'node:test';
import { LOAD_FAILED, loadInto, saveSort } from '../../resources/js/alpine/components/tv-list.js';

function browser(respond) {
    const requests = [], toasts = [], visits = [];
    globalThis.window = {
        location: { href: 'https://example.test/tv?page=3', assign: url => visits.push(url) },
        showToast: (message, type) => toasts.push([message, type]),
    };
    globalThis.document = { querySelector: () => ({ content: 'csrf-token' }) };
    globalThis.fetch = async (url, options = {}) => {
        requests.push({ url: String(url), ...options });
        return respond(url, options);
    };
    return { requests, toasts, visits };
}

test('loadInto draws the fragment into the named ref and aborts the load it replaces', async () => {
    const env = browser(async () => ({ ok: true, redirected: false, text: async () => '<p>rows</p>' }));
    const earlier = new AbortController();
    const component = { request: earlier, $refs: { releases: { innerHTML: '' } } };
    assert.equal(await loadInto(component, 'releases', new URL('https://example.test/film/1'), 'releases'), true);
    assert.equal(earlier.signal.aborted, true);
    assert.equal(component.$refs.releases.innerHTML, '<p>rows</p>');
    assert.equal(env.requests[0].url, 'https://example.test/film/1?_fragment=releases');
    assert.deepEqual(env.toasts, []);
});

test('loadInto says the given message when the list fails and stays quiet when a later load replaced it', async () => {
    const env = browser(async () => ({ ok: false, redirected: false, text: async () => '' }));
    const component = { request: null, $refs: { list: { innerHTML: 'old' } } };
    assert.equal(await loadInto(component, 'list', new URL('https://example.test/tv')), false);
    assert.equal(await loadInto(component, 'list', new URL('https://example.test/tv'), 'list', 'Could not load the films.'), false);
    assert.deepEqual(env.toasts, [[LOAD_FAILED, 'error'], ['Could not load the films.', 'error']]);
    assert.equal(component.$refs.list.innerHTML, 'old');
    assert.equal(LOAD_FAILED, 'Could not load the releases. Reload the page and try again.');

    globalThis.fetch = async (url, { signal }) => { component.request.abort(); signal.throwIfAborted(); };
    assert.equal(await loadInto(component, 'list', new URL('https://example.test/tv')), false);
    assert.equal(env.toasts.length, 2);
});

test('saveSort saves the sort under the key for the screen root, then opens page 1; a failed save stays put', async () => {
    const env = browser(async () => ({ ok: true, json: async () => ({ success: true }) }));
    await saveSort({ dataset: { preferenceUrl: '/preferences' } }, 'shows_sort', 'title');
    await saveSort({ dataset: { preferenceUrl: '/preferences', preferenceRoot: 'movies' } }, 'sort', 'size');
    assert.deepEqual(env.requests.map(request => JSON.parse(request.body)), [{ root: 'tv', shows_sort: 'title' }, { root: 'movies', sort: 'size' }]);
    assert.deepEqual(env.visits, ['https://example.test/tv', 'https://example.test/tv']);

    globalThis.fetch = async () => ({ ok: false });
    await saveSort({ dataset: { preferenceUrl: '/preferences' } }, 'sort', 'size');
    assert.deepEqual(env.toasts, [['Could not save your sort order. Please try again.', 'error']]);
    assert.equal(env.visits.length, 2);
});
