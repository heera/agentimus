/**
 * The WordPress.org screenshots: 15 pictures, all 2560x1440.
 *
 * wp.org shows an enlarged screenshot with its caption underneath, and shrinks
 * the picture until the caption fits: a tall picture to 28% of its size, a wide
 * one to 50%. So every picture here is 16:9 and every caption in readme.txt is
 * one line. The same shape for all also gives the gallery even rows.
 *
 * Each picture is the real admin screen on the local site, cropped to one part
 * that can be read, inside a titled frame. Nothing on the site is saved.
 *
 * Needs, in the folder given as RIG (outside the plugin):
 *   npm i puppeteer-core@24
 *   cookies.tsv   two lines, "name<TAB>value": the wordpress_sec_* and
 *                 wordpress_logged_in_* cookies of an administrator
 *
 * Run:  RIG=/path/to/rig node listing-screenshots.cjs [numbers...]
 * Out:  $RIG/out/screenshot-N.png
 */
const path = require('path');
const fs = require('fs');

const RIG = process.env.RIG || __dirname;
const puppeteer = require(require.resolve('puppeteer-core', { paths: [RIG] }));

const HOST = process.env.HOST || 'wpftest.test';
const CHROME = process.env.CHROME || '/Applications/Google Chrome.app/Contents/MacOS/Google Chrome';
const EDIT_POST = process.env.POST || '3294'; // a post whose page check warns on something
const OUT = path.join(RIG, 'out');
fs.mkdirSync(OUT, { recursive: true });

const W = 1160; // the screen's width inside the frame
const H = 604; // how much of it shows
// A wider screen shows more rows, a narrower one larger text; both fill the frame.
const tall = (width) => Math.round((H * width) / W);
const sleep = (ms) => new Promise((r) => setTimeout(r, ms));

const cookies = fs.readFileSync(path.join(RIG, 'cookies.tsv'), 'utf8').trim().split('\n')
  .map((l) => l.split('\t'))
  .map(([name, value]) => ({ name, value, domain: HOST, path: '/', secure: true, httpOnly: true }));

// The plugin's own screen, without the WordPress menu and with the page heading
// left out (the frame's title says it).
const APP_CSS = `
  .ar-whatsnew, #adminmenumain, #wpadminbar, #wpfooter, #screen-meta, #screen-meta-links, .ar__pagehead { display: none !important; }
  html.wp-toolbar { padding-top: 0 !important; }
  #wpcontent { margin-left: 0 !important; }
  .ar__sticky, .ar__rail { position: static !important; }
  *, *::before, *::after { transition: none !important; animation: none !important; caret-color: transparent !important; }
`;

// What must never be readable in a picture: the test site's broken demo keys,
// the owner's address, and names the owner typed in as rivals.
const NEVER = /isn.t accepting|(poll|purge|check) failed|Authentication failed|doesn.t parse|couldn.t update|invalidapikey|@gmail|Yoast|All In One SEO|Rank Math|Hira\b/i;

const FRAMES = {
  1: { title: 'Dashboard', sub: 'Who read your site today, and what it runs for AI', go: { tab: 'dashboard' }, wait: '.ar-sys', hide: ['.ar__main > :not(.ar-card):has(+ .ar-today-line)', '.ar-tiles'], from: '.ar-today-line' },
  2: { title: 'In the Index', sub: 'Whether Google and Bing hold your pages', go: { tab: 'visibility' }, sub_tab: 'In the Index', wait: '#ar-google-index .ar-wd-stats', from: '#ar-google-index', hide: ['#ar-google-index .ar-mcp-rail', '.ar-gidx__siteline'] },
  3: { title: 'Search', sub: 'What people searched, and which of your pages they found', go: { tab: 'visibility' }, wait: '.ar-perf__table', from: '.ar-perf', hide: ['.ar-perf__strip', '.ar-perf__trend'] },
  4: { title: 'Readiness Report', sub: 'What works, what is missing, and how to fix it', go: { tab: 'readiness' }, wait: '#ar-group-readable' },
  5: { title: 'Bots', sub: 'Decide what AI may do with your content', go: { tab: 'settings', anchor: 'ar-sec-ai' }, wait: '#ar-sec-ai', from: '#ar-sec-ai' },
  6: { title: 'Request Log', sub: 'Every request a machine made to your site', go: { tab: 'log' }, wait: '.ar-log__table tbody tr', from: '.ar-log', width: 1440, hide: ['.ar-log__viewhint'] },
  7: { title: 'AI Connections', sub: 'Let your AI assistant work on your site, and choose how far it goes', go: { tab: 'connections' }, wait: '#ar-sec-mcp .ar-level__box', from: '#ar-sec-mcp' },
  8: { title: 'Data Sources', sub: 'Your own Cloudflare, Google and Bing numbers, kept on your site', go: { tab: 'settings', anchor: 'ar-sec-cloudflare' }, wait: '#ar-sec-cloudflare', from: '#ar-sec-cloudflare' },
  9: { title: 'Citation Checks', sub: 'Ask the AI assistants whether they mention you', go: { tab: 'settings', anchor: 'ar-sec-citations' }, wait: '#ar-citation-setup', from: '#ar-citation-setup', prep: dropRivals },
  10: { title: 'Discovery', sub: 'What AI assistants can read and do on your site', go: { tab: 'discovery' }, wait: '#ar-wd-providers' },
  11: { title: 'Ask AI in the Editor', sub: 'Describe the post, then get an outline or a draft', shoot: editorAsk },
  12: { title: 'Page Check', sub: 'What makes a page hard to read, section or quote', shoot: editorPanel },
  13: { title: 'Findings', sub: 'What to fix first, with the button that takes you there', go: { tab: 'findings' }, wait: '.ar-today__row' },
  14: { title: 'Services', sub: 'Send alerts and the weekly report to the apps you use', go: { tab: 'integrations', view: 'services' }, wait: '.ar-int__card', from: '.ar-int__lead' },
  15: { title: 'Report', sub: 'What AI did on your site between any two dates', go: { tab: 'report' }, wait: '.arep__reads', from: '.arep', prep: thirtyDays },
};

async function newPage(browser, { width = W, height = tall(width) } = {}) {
  const page = await browser.newPage();
  await page.setViewport({ width, height, deviceScaleFactor: 2 });
  await page.emulateMediaFeatures([{ name: 'prefers-color-scheme', value: 'light' }]);
  await page.evaluateOnNewDocument(() => { try { localStorage.setItem('agentimus-theme', 'light'); } catch (e) {} });
  return page;
}

// Wait for something to be on the page, and say what was missing if it is not.
async function until(page, what, test, ...args) {
  for (const end = Date.now() + 12000; Date.now() < end; await sleep(200)) {
    if (await page.evaluate(test, ...args)) return;
  }
  await page.screenshot({ path: path.join(OUT, 'stuck.png') }); // what it was showing instead
  throw new Error('never appeared: ' + what + ' at ' + page.url());
}
const showing = (s) => [...document.querySelectorAll(s)].some((e) => e.offsetParent || getComputedStyle(e).position === 'fixed');

// Open an admin page and wait for all of its files. With two browsers starting
// together the local server can leave a script or style file hanging, and the
// page stays blank or unstyled: load it again.
async function visit(page, url, what, test, ...args) {
  for (let go = 1; ; go++) {
    await page.goto(url, { waitUntil: 'load', timeout: 15000 }).catch(() => {});
    if (page.url().includes('wp-login')) throw new Error('not signed in');
    try {
      if (await page.evaluate(() => document.readyState) !== 'complete') throw new Error(what + ' did not finish loading');
      return await until(page, what, test, ...args);
    } catch (e) {
      if (go === 3) throw e;
      console.log('  again:', e.message);
      await page.goto('about:blank');
    }
  }
}

// Wait until the screen has stopped changing: no text change for 900ms.
async function settled(page, max = 7000) {
  const end = Date.now() + max;
  let last = '', since = Date.now();
  while (Date.now() < end) {
    const now = await page.evaluate(() => document.body.innerText.length + '|' + document.body.scrollHeight);
    if (now !== last) { last = now; since = Date.now(); } else if (Date.now() - since > 900) return;
    await sleep(150);
  }
}

async function appScreen(browser, f) {
  const page = await newPage(browser, { width: f.width });
  await visit(page, `https://${HOST}/wp-admin/admin.php?page=agentimus#dashboard`, 'the app', showing, '.ar__bar');
  await page.addStyleTag({ content: APP_CSS });
  await settled(page);
  await page.evaluate((t) => {
    const host = [...document.querySelectorAll('*')].find((e) => e.__vue_app__);
    host._vnode.component.proxy.goTo(t);
  }, f.go);
  if (f.sub_tab) {
    await sleep(600);
    await page.evaluate((l) => [...document.querySelectorAll('.ar-subnav__item')]
      .find((x) => x.offsetParent && x.textContent.trim().toLowerCase().startsWith(l.toLowerCase())).click(), f.sub_tab);
  }
  // Every screen stays mounted, so wait for one that is really showing.
  await until(page, f.wait, showing, f.wait);
  await settled(page);
  if (f.prep) { await f.prep(page); await settled(page); }

  await page.evaluate((from, hide) => {
    const shown = (s) => [...document.querySelectorAll(s)].filter((e) => e.offsetParent);
    (hide || []).forEach((s) => { try { shown(s).forEach((e) => { e.style.display = 'none'; }); } catch (e) {} });
    // Start the picture at one card: everything before it on the page steps aside.
    if (from) {
      const main = document.querySelector('.ar__main');
      const first = shown(from).find((e) => main.contains(e));
      if (!first) throw new Error('nothing to start from: ' + from);
      for (let e = first; e !== main; e = e.parentElement) {
        for (let p = e.previousElementSibling; p; p = p.previousElementSibling) p.style.display = 'none';
        e.style.marginTop = '0';
        if (e.parentElement !== main) e.parentElement.style.paddingTop = '0';
      }
    }
    // The test site runs demo keys, so some cards carry errors a real site would not.
    const bad = /isn.t accepting your key|Last (poll|purge) failed|Authentication failed|doesn.t parse as JSON/i;
    document.querySelectorAll('#agentimus-app p, #agentimus-app span, #agentimus-app div').forEach((e) => {
      if (e.children.length < 4 && bad.test(e.textContent) && !e.querySelector('section')) e.style.display = 'none';
    });
    if (document.activeElement) document.activeElement.blur();
  }, f.from, f.hide);
  // A settings link glides to its card, so go back up until it stays there.
  await sleep(300);
  await until(page, 'the top of the page', () => { const y = window.scrollY; window.scrollTo({ top: 0, behavior: 'instant' }); return y === 0; });
  // The menu on top and the thing the picture is about must both be in it.
  const top = (q) => page.evaluate((x) => { const e = [...document.querySelectorAll(x)].find((y) => y.offsetParent); return e ? e.getBoundingClientRect().top : -1; }, q);
  const seen = [await top('.ar__bar'), await top(f.wait)];
  if (seen[0] !== 0 || seen[1] < 0 || seen[1] > tall(f.width || W) - 60) {
    await page.screenshot({ path: path.join(OUT, `stuck-${f.title}.png`) });
    throw new Error(`not in the picture: menu at ${seen[0]}, ${f.wait} at ${seen[1]}`);
  }
  return shot(page, f.width);
}

async function check(page, height) {
  const seen = await page.evaluate((h) => {
    const w = document.createTreeWalker(document.body, NodeFilter.SHOW_TEXT);
    const out = [];
    for (let t; (t = w.nextNode());) {
      if (!t.nodeValue.trim() || !t.parentElement.offsetParent) continue;
      const r = document.createRange(); r.selectNodeContents(t);
      const b = r.getBoundingClientRect();
      if (b.height && b.top < h && b.bottom > 0) out.push(t.nodeValue);
    }
    document.querySelectorAll('input, textarea').forEach((e) => { const b = e.getBoundingClientRect(); if (e.offsetParent && b.top < h && b.bottom > 0) out.push(e.value || ''); });
    return out.join(' ');
  }, height);
  const hit = seen.match(NEVER);
  if (hit) throw new Error('should not be in a picture: ' + hit[0]);
}

async function shot(page, width = W) {
  await check(page, tall(width));
  return page.screenshot({ encoding: 'base64', clip: { x: 0, y: 0, width, height: tall(width) } });
}

async function thirtyDays(page) {
  await page.evaluate(() => [...document.querySelectorAll('.arep__toolbar button')].find((b) => /30 days/i.test(b.textContent)).click());
  await sleep(500);
}

// The rivals and the "X vs Y" questions are what the owner typed in.
async function dropRivals(page) {
  await page.evaluate(() => {
    document.querySelectorAll('#ar-citation-setup .ar-tags__chip').forEach((c) => {
      if (/\bvs\b|hira/i.test(c.textContent)) c.remove();
    });
    document.querySelectorAll('#ar-citation-setup label').forEach((l) => {
      if (!/who are its rivals/i.test(l.textContent)) return;
      const field = l.closest('.ar-field') || l.parentElement;
      field.querySelectorAll('[class*=chip], .ar-tags__list > *').forEach((c) => c.remove());
    });
  });
}

async function openEditor(browser, url, height) {
  const page = await newPage(browser, { height });
  await visit(page, `https://${HOST}/wp-admin/${url}`, 'the editor',
    () => !!(window.wp && wp.data && wp.data.select('core/editor') && wp.data.select('core/editor').getCurrentPostId()));
  await page.evaluate(() => {
    const p = wp.data.dispatch('core/preferences');
    // For this page only: a change here must not reach the account's settings.
    wp.apiFetch.use((o, next) => (/users\/me/.test(o.path || o.url || '') && o.method && o.method !== 'GET' ? Promise.resolve({}) : next(o)));
    p.set('core/edit-post', 'fullscreenMode', true);
    p.set('core/edit-post', 'themeStyles', false);
    p.set('core', 'themeStyles', false);
    p.set('core/edit-post', 'welcomeGuide', false);
    p.set('core', 'enableChoosePatternModal', false);
    p.set('core', 'welcomeGuide', false);
  });
  await page.addStyleTag({ content: '#wpadminbar { display: none !important; } html.wp-toolbar { padding-top: 0 !important; } .is-fullscreen-mode .interface-interface-skeleton { top: 0 !important; }' });
  // The welcome guide, if this account has never closed it.
  await sleep(800);
  await page.evaluate(() => { const b = document.querySelector('.components-guide .components-modal__header button, .edit-post-welcome-guide button[aria-label=Close]'); if (b) b.click(); });
  return page;
}

async function editorAsk(browser) {
  const page = await openEditor(browser, 'post-new.php', tall(W));
  await page.evaluate(() => {
    wp.data.dispatch('core/editor').editPost({ title: 'How to Choose Your First Teapot' });
    wp.data.dispatch('core/edit-post').closeGeneralSidebar();
  });
  await until(page, 'the Ask AI bar', () => !!document.querySelector('.agentimus-ask__input'));
  const box = await page.$('.agentimus-ask__input');
  await box.click();
  await box.type('A practical guide for beginners: clay, glass or cast iron, what size to buy, and the mistakes people make with their first teapot. Friendly, about 900 words.');
  await settled(page);
  return shot(page);
}

async function editorPanel(browser) {
  const page = await openEditor(browser, `post.php?post=${EDIT_POST}&action=edit`, 1400);
  await until(page, 'the meta boxes', () => !!document.querySelector('.edit-post-meta-boxes-main, .editor-meta-boxes-main'));
  await page.evaluate(() => {
    const b = [...document.querySelectorAll('button')].find((x) => /meta boxes/i.test(x.textContent) && x.getAttribute('aria-expanded') === 'false');
    if (b) b.click();
    wp.data.dispatch('core/edit-post').closeGeneralSidebar();
  });
  await until(page, 'the check rows', () => document.querySelectorAll('#agentimus-panel .agentimus-pc__row').length >= 10);
  await page.addStyleTag({ content: `
    .edit-post-meta-boxes-main, .editor-meta-boxes-main { height: auto !important; max-height: none !important; }
    .handle-actions { display: none !important; }
  ` });
  await settled(page);
  // The panel alone, lifted to the top of the page.
  await page.evaluate(() => {
    const el = document.getElementById('agentimus-panel');
    Object.assign(el.style, { position: 'fixed', inset: '0 auto auto 0', width: '880px', minHeight: '700px', padding: '0 12px', boxSizing: 'border-box', margin: '0', zIndex: 9999999, background: '#fff', border: '0' });
    document.body.appendChild(el);
  });
  await sleep(400);
  return shot(page, 880);
}

const frameHtml = (f, png) => `<!doctype html><meta charset="utf-8"><style>
*{margin:0;padding:0;box-sizing:border-box}
body{width:1280px;height:720px;overflow:hidden;position:relative;background:#12241f;font-family:-apple-system,BlinkMacSystemFont,"Segoe UI",sans-serif}
svg.art{position:absolute;inset:0}
header{position:absolute;left:60px;right:60px;top:0;height:116px;display:flex;align-items:center;justify-content:space-between}
h1{font-size:34px;line-height:1.1;font-weight:700;letter-spacing:-.02em;color:#f6f2e8}
p{font-size:18px;line-height:1.3;color:#b9cbbf;margin-top:6px}
.brand{display:flex;align-items:center;gap:12px;font:600 27px/1 "Iowan Old Style",Palatino,Georgia,serif;letter-spacing:-.01em;color:#f6f2e8}
.brand span{padding-top:4px}
.tile{width:38px;height:38px;border-radius:10px;background:#0a1512;display:grid;place-items:center;box-shadow:0 0 0 2px #12241f,0 0 0 3.500px #8fbf8a}
.tile svg{width:24px}
.ui{position:absolute;left:60px;top:116px;width:${W}px;height:${H}px;border-radius:12px 12px 0 0;overflow:hidden;box-shadow:0 0 0 1px rgba(246,242,232,.16),0 24px 60px rgba(0,0,0,.5)}
.ui img{display:block;width:${W}px;height:${H}px}
</style>
<svg class="art" width="1280" height="720" fill="none" stroke="#d9a441" stroke-width="2" stroke-linecap="round">
${[0.34, 0.26, 0.19, 0.13, 0.08].map((o, i) => { const r = 190 + i * 46; return `<path d="M${1280 - r} -20 A${r} ${r} 0 0 0 1280 ${r - 20}" stroke-opacity="${o * 0.6}"/>`; }).join('')}
</svg>
<header><div><h1>${f.title}</h1><p>${f.sub}</p></div>
<div class="brand"><div class="tile"><svg viewBox="0 0 24 24" fill="none" stroke-linecap="round" stroke-linejoin="round"><path d="M4.500 20.500 L12 3.500 L19.500 20.500" stroke="#f6f2e8" stroke-width="2.400"/><path d="M8 13.600 H16" stroke="#e3ad48" stroke-width="2.200"/></svg></div><span>Agentimus</span></div></header>
<div class="ui"><img src="data:image/png;base64,${png}"></div>`;

(async () => {
  const want = process.argv.slice(2);
  const queue = want.length ? want : Object.keys(FRAMES);
  let failed = 0;
  // Two at a time: with more, the local server leaves too many files hanging.
  const work = async () => {
    const browser = await puppeteer.launch({ executablePath: CHROME, headless: 'new', args: ['--ignore-certificate-errors', '--hide-scrollbars', '--font-render-hinting=none', '--force-color-profile=srgb'] });
    await browser.setCookie(...cookies);
    for (let n; (n = queue.shift());) {
      const f = FRAMES[n];
      try {
        const png = await (f.shoot ? f.shoot(browser) : appScreen(browser, f));
        const page = await browser.newPage();
        await page.setViewport({ width: 1280, height: 720, deviceScaleFactor: 2 });
        await page.setContent(frameHtml(f, png), { waitUntil: 'load' });
        await page.screenshot({ path: path.join(OUT, `screenshot-${n}.png`) });
        console.log('✓', n, f.title);
      } catch (e) { failed++; console.log('✗', n, f.title, '-', e.message.split('\n')[0]); }
      for (const p of await browser.pages()) if (p.url() !== 'about:blank' || (await browser.pages()).length > 1) await p.close({ runBeforeUnload: false });
    }
    await browser.close();
  };
  await Promise.all(Array.from({ length: Math.min(2, queue.length) }, work));
  process.exit(failed ? 1 : 0);
})();
