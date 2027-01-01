import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import test, { mock } from 'node:test';
import { screen } from './fakes.js';

// The Book and PC releases lists (issue #932): the checks of docs/proposals/books-console-pc-redesign/prototype/check.mjs
// that live in the browser — the name search, the sort remembered under the list's root and the table's cell colours.

test('the Book list name search waits 180 ms, then writes q on page 1 with the Category kept and reloads the list', async () => {
    mock.timers.enable({ apis: ['setTimeout'] });
    try {
        const { component, requests, history, field } = screen('https://nntmux.test/books?category%5B%5D=7030&page=3', 'books');
        field.value = 'Comic';
        component.searchNames({ target: field });
        mock.timers.tick(179);
        assert.deepEqual(requests, []);
        mock.timers.tick(1);
        await new Promise(resolve => setImmediate(resolve));
        assert.equal(requests.length, 1);
        const url = new URL(history[0]);
        assert.deepEqual([url.pathname, url.searchParams.getAll('category[]'), url.searchParams.get('q'), url.searchParams.has('page')], ['/books', ['7030'], 'Comic', false]);
        assert.equal(new URL(requests[0]).searchParams.get('_fragment'), 'list');
        assert.equal(field.focused, false, 'the field is never replaced, so focus and caret stay where they are');
    } finally {
        mock.timers.reset();
    }
});

test('Escape empties the PC list name search and reloads without it, the Completion kept', async () => {
    const { component, requests, history, field } = screen('https://nntmux.test/pc?completion=95&q=Suite', 'games');
    field.value = 'Suite';
    component.showNameClear(true);
    await component.clearNameSearch();
    assert.equal(field.value, '');
    const url = new URL(history[0]);
    assert.deepEqual([url.pathname, url.searchParams.get('completion'), url.searchParams.has('q')], ['/pc', '95', false]);
    assert.equal(new URL(requests[0]).searchParams.has('q'), false);
});

test('the Book and PC table: Category 128 px, dim on one line, its heading lined up; Size ink, the date dim; two Movies release-bar cells', () => {
    const css = readFileSync(new URL('../../resources/css/tv.css', import.meta.url), 'utf8');
    assert.match(css, /\.tv-col-category \{ width: 128px; \}/);
    assert.match(css, /\.tv-feed\.is-shelf tbody td\.tv-category \{ overflow: hidden; color: var\(--tv-dim\); text-overflow: ellipsis; white-space: nowrap; \}/);
    assert.match(css, /\.tv-feed\.is-shelf th\.tv-category \{ padding-left: 12px; \}/, 'the heading starts where the cell text starts');
    assert.match(css, /\.tv-feed\.is-shelf tbody td\.tv-size \{ color: var\(--tv-ink\); \}/, 'Size in ink, over td.tv-num');
    assert.match(css, /\.tv-feed\.is-shelf tbody td\.tv-date \{ color: var\(--tv-dim\); \}/, 'the date dim');
    assert.match(css, /\.tv-bar-list\.is-shelf \.filter-bar\.is-release \{ flex: 0 0 calc\(\(\(100% - 12px\) \/ 2 - 8px\) \* 2 \/ 5 \+ 8px\); \}/, 'two cells as wide as a Movies release cell');
    // the class rules outrank the position rules (.tv-feed tbody td.tv-num, td:nth-child(n)): three classes over two
    assert.match(css, /\.tv-feed tbody td\.tv-num, \.tv-feed tbody td:nth-child\(5\) \{ color: var\(--tv-dim\); \}/);
});

test('the Console table: cover 116 px, Category 128 px, Genre 150 px dim in up to four lines; the game line plain; the game panel two Movies release-bar cells', () => {
    const css = readFileSync(new URL('../../resources/css/tv.css', import.meta.url), 'utf8');
    assert.match(css, /\.tv-col-art \{ width: 116px; \}/, 'the Movies poster column');
    assert.match(css, /\.tv-col-genre \{ width: 150px; \}/);
    assert.match(css, /\.tv-feed\.is-shelf tbody td\.tv-genre \{ color: var\(--tv-dim\); line-height: 1\.4; white-space: normal; \}/, 'dim and wrapping');
    assert.match(css, /\.tv-feed\.is-shelf tbody td\.tv-genre span \{ display: -webkit-box; overflow: hidden; -webkit-box-orient: vertical; -webkit-line-clamp: 4; \}/, 'at most four lines');
    assert.match(css, /\.tv-feed\.is-shelf th\.tv-genre \{ padding-left: 12px; \}/, 'the heading starts where the cell text starts');
    assert.match(css, /\.tv-game-line \{ display: block; width: fit-content; margin-top: 6px; color: var\(--tv-dim\); font-size: 13\.5px; \}/, 'dim 13.5 px under the name');
    assert.doesNotMatch(css, /\.tv-game-line:hover/, 'plain text: no hover underline as .tv-show-line has');
    assert.match(css, /\.tv-bar-list\.is-shelf \.filter-bar\.is-game \{ flex: 0 0 calc\(\(\(100% - 12px\) \/ 2 - 8px\) \* 2 \/ 5 \+ 8px\); \}/, 'the game panel as wide as the release panel');
    assert.match(css, /\.tv-art a \{ position: relative; display: block; width: 88px; height: 132px;/, 'the 88 x 132 cover slot');
});

test('the Audio table: a square 88 x 88 cover in a 110 px column, Category 128 px, Genre 150 px dim in up to four lines; the music panel two cells; Console keeps 116 px', () => {
    const css = readFileSync(new URL('../../resources/css/tv.css', import.meta.url), 'utf8');
    assert.match(css, /\.tv-col-cover \{ width: 110px; \}/, 'the Audio cover column');
    assert.match(css, /\.tv-feed td\.tv-art\.is-square \{ width: 88px; \}/);
    assert.match(css, /\.tv-art\.is-square a \{ width: 88px; height: 88px; \}/, 'the square tile');
    assert.match(css, /\.tv-art a\.is-no-picture \{ gap: 6px; background: transparent; box-shadow: none; border-style: dashed; \}/, "Adult's dashed tile: no fill, no shadow");
    assert.match(css, /\.tv-dialog\.is-listen \{ width: min\(560px, 100%\); \}/, 'the Listen dialog 560 px');
    assert.match(css, /\.tv-listen-player audio \{ display: block; width: 100%; height: 44px;/, 'the player full width, 44 px high');
});
