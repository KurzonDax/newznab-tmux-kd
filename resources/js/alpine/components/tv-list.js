/**
 * Helpers shared by the list components of the TV, Movies and home screens: posting a JSON
 * request with the CSRF token, rewriting one filter in the URL, loading the list fragment,
 * drawing it into a ref, and saving a sort preference.
 */

/** What a list component says when its releases could not be loaded. */
export const LOAD_FAILED = 'Could not load the releases. Reload the page and try again.';

export async function postJson(url, body) {
    const response = await fetch(url, {
        method: 'POST',
        headers: {
            'Content-Type': 'application/json', Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest',
            'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]')?.content ?? '',
        },
        body: JSON.stringify(body),
    });
    if (!response.ok) throw new Error('Request failed');
    return response.json();
}

/**
 * The current URL with one filter's values replaced and the page dropped: name[] for a
 * multi-select menu, name=value for a one-choice (single) menu.
 */
export function filterUrl(href, name, values, single = false) {
    const url = new URL(href);
    [...url.searchParams.keys()].filter(key => key === name || key.startsWith(name + '[')).forEach(key => url.searchParams.delete(key));
    values.forEach(value => url.searchParams.append(single ? name : name + '[]', value));
    url.searchParams.delete('page');
    return url;
}

/**
 * The current URL with several filters replaced and the page dropped: a list sets name[], a
 * value sets name=value, and an empty list or value removes the filter.
 */
export function paramsUrl(href, params) {
    let url = new URL(href);
    Object.entries(params).forEach(([name, value]) => {
        const list = Array.isArray(value);
        url = filterUrl(url.toString(), name, list ? value : [value].filter(item => item !== null && item !== ''), !list);
    });
    url.searchParams.delete('page');
    return url;
}

/** The current URL without its page, for a new sort. */
export function firstPageUrl(href) {
    const url = new URL(href);
    url.searchParams.delete('page');
    return url;
}

/** Fetches a fragment (?_fragment=list by default) of a URL; throws when it fails or redirects. */
export async function fetchList(url, signal, name = 'list') {
    const fragment = new URL(url.toString());
    fragment.searchParams.set('_fragment', name);
    const response = await fetch(fragment.toString(), { signal, headers: { 'X-Requested-With': 'XMLHttpRequest' } });
    if (!response.ok || response.redirected) throw new Error('Could not load the list');
    return response.text();
}

/**
 * Loads a fragment of a URL into the component's ref `ref` in place of the load in flight (the
 * component's `request`, aborted here). True when it was drawn; false when a later load replaced it
 * or it failed, a failure other than that abort saying `message`.
 */
export async function loadInto(component, ref, url, fragment = 'list', message = LOAD_FAILED) {
    component.request?.abort();
    const request = new AbortController();
    component.request = request;
    try {
        const html = await fetchList(url, request.signal, fragment);
        if (request.signal.aborted) return false;
        component.$refs[ref].innerHTML = html;
        return true;
    } catch (error) {
        if (error.name !== 'AbortError') window.showToast(message, 'error');
        return false;
    }
}

/**
 * Saves a list screen's sort as the user's preference under `key` for the screen's data-preference-root
 * (TV by default) and opens the list's first page; a failed save leaves the page as it is and says so.
 */
export async function saveSort(screen, key, value) {
    try {
        await postJson(screen.dataset.preferenceUrl, { root: screen.dataset.preferenceRoot ?? 'tv', [key]: value });
    } catch {
        window.showToast('Could not save your sort order. Please try again.', 'error');
        return;
    }
    window.location.assign(firstPageUrl(window.location.href).toString());
}
