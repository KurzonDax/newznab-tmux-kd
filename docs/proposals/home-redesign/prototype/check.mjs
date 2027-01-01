// Drives headless Chrome over CDP: clicks every control of the four home-page mockups (home.html) and reports pass/fail.
// One check per rule the mockups claim.   ONLY=2 node check.mjs      (V=1 prints progress on stderr)
import {spawn} from 'node:child_process';
import {mkdtempSync} from 'node:fs';
import {tmpdir} from 'node:os';
const BASE = process.env.HM_BASE || 'http://localhost:8769/', PORT = 9393;
const ONLY = process.env.ONLY === '2'; // the public copy carries the approved Shelves page alone: the other mockups' checks are skipped
const chrome = spawn('/Applications/Google Chrome.app/Contents/MacOS/Google Chrome', ['--headless=new', '--disable-gpu', `--remote-debugging-port=${PORT}`, `--user-data-dir=${mkdtempSync(tmpdir() + '/hmcdp-')}`, 'about:blank'], {stdio: 'ignore'});
const sleep = ms => new Promise(r => setTimeout(r, ms));
const results = []; let ws, seq = 0; const pending = new Map(), errors = [];
for (let i = 0; i < 40; i++) { try { const t = await (await fetch(`http://localhost:${PORT}/json`)).json(); const p = t.find(x => x.type === 'page'); if (p) { ws = new WebSocket(p.webSocketDebuggerUrl); await new Promise(r => ws.onopen = r); break; } } catch {} await sleep(250); }
ws.onmessage = m => { const d = JSON.parse(m.data); if (d.id && pending.has(d.id)) { pending.get(d.id)(d.result); pending.delete(d.id); } if (d.method === 'Runtime.exceptionThrown') errors.push(d.params.exceptionDetails.exception?.description || d.params.exceptionDetails.text); };
const send = (method, params = {}) => new Promise(r => { const id = ++seq; pending.set(id, r); ws.send(JSON.stringify({id, method, params})); });
const js = async expr => { const r = await send('Runtime.evaluate', {expression: expr, awaitPromise: true, returnByValue: true}); if (r.exceptionDetails) { results.push(['FAIL', 'eval threw', expr.slice(0, 90) + ' :: ' + (r.exceptionDetails.exception?.description || '').split('\n')[0]]); return undefined; } return r.result.value; };
const ok = (name, cond, extra = '') => { results.push([cond ? 'PASS' : 'FAIL', name, extra]); if (process.env.V) console.error((cond ? 'PASS ' : 'FAIL ') + name + (cond ? '' : ' ' + extra)); };
const key = (k, code) => send('Input.dispatchKeyEvent', {type: 'keyDown', key: k, code: code || k, windowsVirtualKeyCode: k === 'Escape' ? 27 : 0}).then(() => send('Input.dispatchKeyEvent', {type: 'keyUp', key: k, code: code || k}));
const load = async (hash = '#/1') => { await send('Page.navigate', {url: BASE + 'home.html?r=' + Math.random() + hash}); for (let i = 0; i < 60 && !(await js('!!window.READY')); i++) await sleep(200); await sleep(300); };
const click = async sel => { const r = await js(`(()=>{const e=document.querySelector(${JSON.stringify(sel)});if(!e)return false;e.click();return true;})()`); await sleep(250); return r; };
const text = sel => js(`document.querySelector(${JSON.stringify(sel)})?.textContent.trim()`);
const count = sel => js(`document.querySelectorAll(${JSON.stringify(sel)}).length`);
const noOverflow = () => js(`[...document.querySelectorAll('.blk')].every(b=>b.scrollHeight-b.clientHeight<=1)`);
const rect = sel => js(`(()=>{const e=document.querySelector(${JSON.stringify(sel)});if(!e)return null;const r=e.getBoundingClientRect();return [r.left,r.top,r.width,r.height];})()`);
// a real pointer drag: press on a grip, move in steps to the target's top (or left) edge, release
const dragTo = async (gripSel, targetSel, side = 'before') => { const a = await rect(gripSel), b = await rect(targetSel); if (!a || !b) return false;
  const sx = a[0] + a[2] / 2, sy = a[1] + a[3] / 2; const tx = side === 'left' ? b[0] + 6 : side === 'right' ? b[0] + b[2] - 6 : b[0] + b[2] / 2; const ty = side === 'before' ? b[1] + 4 : side === 'after' ? b[1] + b[3] - 4 : b[1] + b[3] / 2;
  await send('Input.dispatchMouseEvent', {type: 'mousePressed', x: sx, y: sy, button: 'left', clickCount: 1});
  for (let i = 1; i <= 8; i++) { await send('Input.dispatchMouseEvent', {type: 'mouseMoved', x: sx + (tx - sx) * i / 8, y: sy + (ty - sy) * i / 8, button: 'left'}); await sleep(25); }
  await send('Input.dispatchMouseEvent', {type: 'mouseReleased', x: tx, y: ty, button: 'left', clickCount: 1}); await sleep(350); return true; };

await send('Runtime.enable'); await send('Page.enable'); await send('Emulation.setFocusEmulationEnabled', {enabled: true});
await send('Emulation.setDeviceMetricsOverride', {width: 1600, height: 1000, deviceScaleFactor: 1, mobile: false});

try {
  await load(); await js('localStorage.clear()'); await load(ONLY ? '#/2' : '#/1');
  // ---- shared: header, selector, theme, row buttons ----
  ok('the header carries the nine category buttons of #908', await count('#navlinks a.l') === 9);
  if (ONLY) { ok('the public copy carries the Shelves page alone, no selector', await count('.proto') === 0 && await count('.hsec.shelf') > 0); await click('[data-shelf=TV] .rail .tile'); }
  ok('no implementation-speak in the page copy', await js(`!/bounded query|indexed query|mockup's slice/i.test(document.getElementById('app').innerText)`));
  ok('the theme button flips light and dark', await click('#theme') && await js(`document.documentElement.dataset.theme`) === 'light' && await click('#theme') && await js(`document.documentElement.dataset.theme`) === 'dark');
  const cart0 = +(await text('#cartn'));
  const firstCart = await js(`document.querySelector('.feed [data-cart]').dataset.cart`);
  await click(`.feed [data-cart="${firstCart}"]`);
  ok('a row’s Cart button adds the release and the header count follows', +(await text('#cartn')) === cart0 + 1 && await js(`document.querySelector('.feed [data-cart="${firstCart}"]').getAttribute('aria-pressed')==='true'`));
  await click(`.feed [data-cart="${firstCart}"]`); ok('clicking Cart again removes it', +(await text('#cartn')) === cart0);
  const firstNzb = await js(`document.querySelector('.feed [data-copynzb]').dataset.copynzb`);
  await click(`.feed [data-copynzb="${firstNzb}"]`); ok('Copy link puts the NZB link on the clipboard', await js(`(window.__copied||'').includes(BYID[${firstNzb}].guid)`));
  await click('.feed .rname'); ok('a release name says it opens the release page in the app', await js(`document.getElementById('toast').classList.contains('on')&&/release page/.test(document.getElementById('toast').textContent)`));

  await js('localStorage.clear()'); await load('#/2');
  // ---- idea 2: Shelves ----
  ok('idea 2: five shelves by default, Following first', await js(`[...document.querySelectorAll('.hsec.shelf')].map(s=>s.dataset.shelf).join()==='Following,TV,Movies,Audio,Books'`));
  ok('idea 2: the TV shelf holds one tile per show with new episodes today', await count('[data-shelf=TV] .rail .tile') === await js('D.newEpisodes24.length'));
  ok('idea 2: the Movies shelf holds one tile per film posted this week', await count('[data-shelf=Movies] .rail .tile') === await js('D.newFilms7.length'));
  ok('idea 2: every rail tile is the same width, whatever its name, and shelves follow each other without a blank band', await js(`[...document.querySelectorAll('.rail')].every(r=>[...r.querySelectorAll('.tile')].every(t=>Math.abs(t.getBoundingClientRect().width-148)<1))`) && await js(`(()=>{const s=[...document.querySelectorAll('.hsec.shelf')];return s.every((x,i)=>i===0||x.getBoundingClientRect().top-s[i-1].getBoundingClientRect().bottom<60);})()`));
  ok('idea 2: album tiles are square',await js(`(()=>{const a=document.querySelector('[data-shelf=Audio] .tile .art').getBoundingClientRect();return Math.abs(a.width-a.height)<1;})()`));
  ok('idea 2: a tile’s title sits right under its artwork (no gap from button centring)', await js(`(()=>{const t=document.querySelector('[data-shelf=Audio] .rail .tile:nth-child(3)');const a=t.querySelector('.art').getBoundingClientRect(),b=t.querySelector('b').getBoundingClientRect();return b.top-a.bottom<16&&a.top-t.getBoundingClientRect().top<2;})()`));
  const tvTile = await js(`document.querySelector('[data-shelf=TV] .rail .tile').dataset.tile`);
  await click(`[data-shelf=TV] [data-tile="${tvTile}"]`); ok('idea 2: a show tile opens a panel of its releases under the rail', await count('[data-shelf=TV] .shelfpanel') === 1 && await count('[data-shelf=TV] .shelfpanel .feed tbody tr') > 0 && await js(`document.querySelector('[data-shelf=TV] [data-tile="${tvTile}"]').getAttribute('aria-expanded')==='true'`));
  const tvTile2 = await js(`document.querySelector('[data-shelf=TV] .rail .tile:nth-child(2)').dataset.tile`);
  await click(`[data-shelf=TV] [data-tile="${tvTile2}"]`); ok('idea 2: another tile swaps the panel', await js(`document.querySelector('[data-shelf=TV] .shelfpanel').dataset.panel==='${tvTile2}'`) && await count('.shelfpanel') === 1);
  await click('[data-closepanel]'); ok('idea 2: the panel closes', await count('.shelfpanel') === 0);
  await click(`[data-shelf=TV] [data-tile="${tvTile2}"]`); await key('Escape'); ok('idea 2: Escape closes the panel', await count('.shelfpanel') === 0);
  const sl0 = await js(`document.querySelector('.rail[data-railof=TV]').scrollLeft`); await click('[data-rail="TV:1"]'); await sleep(700);
  ok('idea 2: the right arrow scrolls the rail', await js(`document.querySelector('.rail[data-railof=TV]').scrollLeft`) > sl0);
  const bookTile = await js(`document.querySelector('[data-shelf=Books] .rail .tile').dataset.tile`);
  await click(`[data-shelf=Books] [data-tile="${bookTile}"]`); ok('idea 2: a release card opens its own row with the four buttons', await count('[data-shelf=Books] .shelfpanel .feed tbody tr') === 1 && await count('[data-shelf=Books] .shelfpanel [data-nzb]') === 1);
  await click('[data-cust=m2]'); await click('#modal [data-m2on=Books]'); ok('idea 2: unticking Books removes the shelf', await count('[data-shelf=Books]') === 0);
  { const a = await rect('#modal .row[data-key=Movies] [data-grip]'); await send('Input.dispatchMouseEvent', {type: 'mousePressed', x: a[0] + 10, y: a[1] + 10, button: 'left', clickCount: 1}); await send('Input.dispatchMouseEvent', {type: 'mouseMoved', x: a[0] - 30, y: a[1] + 60, button: 'left'}); await sleep(150);
    ok('idea 2: a pointer drag lifts a styled ghost of the row (box, label, grip) and leaves a faded gap', await js(`(()=>{const g=document.querySelector('.ghost');if(!g)return false;const box=g.querySelector('.box'),lbl=g.querySelector('.lbl');return !!box&&!!lbl&&getComputedStyle(box).borderRadius!=='0px'&&getComputedStyle(lbl).display!=='inline'&&g.querySelector('.grip')&&+getComputedStyle(document.querySelector('#modal .row.dragging')).opacity<.5;})()`));
    await send('Input.dispatchMouseEvent', {type: 'mouseReleased', x: a[0] - 30, y: a[1] + 60, button: 'left', clickCount: 1}); await sleep(300); }
  await dragTo('#modal .row[data-key=Movies] [data-grip]', '#modal .row[data-key=TV]', 'before'); ok('idea 2: dragging Movies above TV puts it before TV', await js(`[...document.querySelectorAll('.hsec.shelf')].map(s=>s.dataset.shelf).join()==='Following,Movies,TV,Audio'`));
  await js(`document.querySelector('#modal .row[data-key=TV] [data-grip]').focus()`); await key(' ', 'Space'); await key('ArrowUp'); await key('ArrowUp'); await key(' ', 'Space');
  ok('idea 2: the keyboard path (Space, arrows, Space) moves TV to the top', await js(`[...document.querySelectorAll('.hsec.shelf')].map(s=>s.dataset.shelf).join()==='TV,Following,Movies,Audio'`));
  await dragTo('#modal .row[data-key=TV] [data-grip]', '#modal .row[data-key=Movies]', 'after');
  await js(`document.querySelector('#modal .row[data-key=Audio] [data-grip]').focus()`); await key(' ', 'Space'); await key('ArrowUp');
  ok('idea 2: a keyboard move announces the new position', await js(`/Audio · position 3 of 9/.test(document.getElementById('toast').textContent)`));
  await key('Escape'); ok('idea 2: Escape with a grabbed row puts it back and keeps the dialog open', await count('#modal .dlg') === 1 && await js(`[...document.querySelectorAll('#modal .row[data-key]')].map(r=>r.dataset.key).slice(0,4).join()==='Following,Movies,TV,Audio'`) && await js(`document.querySelector('#modal .row[data-key=Audio] [data-grip]').getAttribute('aria-pressed')==='false'`));
  await click('#modal [data-m2on=Adult]'); ok('idea 2: the Adult shelf shows preview pictures 16:9 on the releases that have one', await count('[data-shelf=Adult] .tile.pic img') === await js(`REL.Adult.filter(r=>r.pv).length`) && await count('[data-shelf=Adult] .tile.pic .nopic') === await js(`REL.Adult.filter(r=>!r.pv).length`) && await js(`(()=>{const a=document.querySelector('[data-shelf=Adult] .tile.pic .art').getBoundingClientRect();return Math.abs(a.width/a.height-16/9)<.02;})()`));
  const picTile = await js(`document.querySelector('[data-shelf=Adult] .tile.pic').dataset.tile`); await click(`[data-shelf=Adult] [data-tile="${picTile}"]`); ok('idea 2: a picture tile opens its row with the Preview chip', await count('[data-shelf=Adult] .shelfpanel .rc.k-pv') === 1);
  await key('Escape'); await load('#/2'); ok('idea 2: shelves are remembered after a reload', await js(`[...document.querySelectorAll('.hsec.shelf')].map(s=>s.dataset.shelf).join()==='Following,Movies,TV,Audio,Adult'`));
  await js('localStorage.clear()'); await load('#/3');

  // ---- both themes, no runtime errors ----
  for (const m of ONLY ? [2] : [1, 2, 3, 4]) { await load('#/' + m); await js(`document.documentElement.dataset.theme='light'`); await sleep(200); ok(`mockup ${m} renders in light`, await count('#app .hsec, #app .blk, #app .feed') > 0); }
} catch (e) { results.push(['FAIL', 'script error', String(e && e.stack || e)]); }
ok('no uncaught exceptions during the run', errors.length === 0, errors.slice(0, 3).join(' | '));
const fails = results.filter(r => r[0] === 'FAIL');
for (const [s, n, x] of results) if (s === 'FAIL' || process.env.V) console.log(s, n, x || '');
console.log(`${results.length} checks, ${fails.length} failures`);
ws.close(); chrome.kill('SIGKILL'); process.exit(fails.length ? 1 : 0);
