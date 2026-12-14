/**
 * Page Insight, the screen: a picker (a table of pages, searched as it is
 * typed) and a report on one page.
 *
 * Draws the real PageInsight.vue.
 *
 * Run: npm run test:js
 */
import { test } from 'node:test';
import assert from 'node:assert/strict';
import { mkdirSync, readFileSync, writeFileSync } from 'node:fs';
import { dirname, resolve } from 'node:path';
import { fileURLToPath, pathToFileURL } from 'node:url';
import { parse, compileTemplate, rewriteDefault } from '@vue/compiler-sfc';
import { createSSRApp } from 'vue';
import { renderToString } from 'vue/server-renderer';

const here = dirname(fileURLToPath(import.meta.url));
const componentDir = resolve(here, '../../resources/admin/components');

async function loadScreen() {
  const { descriptor } = parse(readFileSync(resolve(componentDir, 'PageInsight.vue'), 'utf8'), { filename: 'PageInsight.vue' });
  const script = rewriteDefault(descriptor.script.content, '__component')
    .replace(/import (\w+) from '\.\/(\w+)\.vue';/g, 'const $1 = { render() { return null; } };')
    .replace(/from '(\.\.\/[^']+)'/g, (_, rel) => `from '${pathToFileURL(resolve(componentDir, rel)).href}'`);
  const { code, errors } = compileTemplate({ source: descriptor.template.content, filename: 'PageInsight.vue', id: 'pin', compilerOptions: { bindingMetadata: {} } });
  assert.deepEqual(errors, []);
  const dir = resolve(here, '../../node_modules/.cache/agentimus-tests');
  mkdirSync(dir, { recursive: true });
  const file = resolve(dir, `PageInsight.${process.pid}.mjs`);
  writeFileSync(file, `${script}\n${code}\n__component.render = render;\nexport default __component;\n`);
  return (await import(pathToFileURL(file).href)).default;
}

async function draw(state, props = {}) {
  const Screen = await loadScreen();
  // The report is handed in as state: the load a new page triggers is switched
  // off here, since there is no server to answer it.
  const app = createSSRApp({ ...Screen, methods: { ...Screen.methods, load() {} }, data() { return { ...Screen.data.call(this), ...state }; } }, { api: null, active: false, post: 0, ...props });
  app.config.warnHandler = () => {};
  const previous = { window: globalThis.window, document: globalThis.document };
  globalThis.window = globalThis.window || {};
  globalThis.document = globalThis.document || { documentElement: { lang: 'en-US' } };
  try {
    return (await renderToString(app)).replace(/<!--[\s\S]*?-->/g, '');
  } finally {
    globalThis.window = previous.window;
    globalThis.document = previous.document;
  }
}

const row = (extra = {}) => ({ id: 7, title: 'Home', type: 'Page', status: 'publish', bots: 4, ai: 0, clicks: null, modified: '2026-05-19 10:00:00', ...extra });

const report = (extra = {}) => ({
  post: { id: 7, title: 'Home', type: 'Page', status: 'publish', public: true, tracked: true, url: 'https://example.test/', edit: 'https://example.test/wp-admin/post.php?post=7', modified: '2026-05-19 10:00:00' },
  traffic: { window: 30, recording: true, pageViews: true, daily: [], ai: { total: 0, bySource: [] }, bots: { total: 0, byBot: [], more: 0, leftOut: 0, notReaders: 0 }, search: null },
  identity: { verified: 0, unchecked: 0, spoofed: 0, spoofedRefused: 0 },
  check: { summary: {}, checks: [], coverage: null, needsWork: false },
  google: { connected: true, status: 'ok', row: null },
  bing: { connected: false, issue: null, issuesAt: 0 },
  aiGets: { markdownUrl: 'https://example.test/index.md', description: '', descriptionOwn: false, descriptionOn: true },
  live: { page: 0, pageTo: '', markdown: 0, at: 0 },
  ranking: [],
  citations: { tracked: false, answers: 0, total: 0, by: [], last: 0 },
  links: 1,
  wild: [
    { id: 'opens', group: 'search', label: 'The page opens', status: 'unmeasured', value: 'Not measured', detail: 'Unknown.' },
    { id: 'google', group: 'search', label: 'In Google', status: 'pass', value: 'Indexed', detail: 'Submitted and indexed' },
  ],
  advice: [{ id: 'check-image', tone: 'tip', title: 'No featured image', detail: 'Add one.', action: 'edit' }],
  ...extra,
});

test('the picker is a table that names each page’s own numbers, and a page nobody reported shows a dash', async () => {
  const html = await draw({ found: [row(), row({ id: 8, title: 'Tea', clicks: 0 })], foundFor: '' });

  for (const head of ['Title', 'Type', 'Bot reads', 'Readers from AI', 'Search clicks', 'Last edited']) {
    // Every header orders the whole list, so its name sits inside a button.
    assert.match(html, new RegExp(`<th scope="col"[^>]*><button type="button" class="ar-log__sort"[^>]*>\\s*${head}\\s*<span`));
  }
  assert.match(html, /<td data-label="Search clicks">—<\/td>/, 'no engine report is not zero clicks');
  assert.match(html, /<td data-label="Search clicks">0<\/td>/, 'a reported zero stays a zero');
  assert.match(html, /All Pages/);
});

test('the picker has no Search button: typing searches', async () => {
  const html = await draw({ found: [row()], foundFor: '' });
  assert.doesNotMatch(html, /type="submit"/);
  assert.match(html, /type="search"/);
});

test('a slow earlier answer never overwrites the list for what was typed last', async () => {
  const Screen = await loadScreen();
  const gates = {};
  const vm = {
    findTurn: 0, finding: false, found: null, foundFor: null,
    list: { total: 0, page: 1, per: 20, sort: '', dir: 'desc', types: [] },
    sort: { by: '', dir: '' }, typeFilter: '', hasFilter: '', listPage: 1,
    api: { findPageInsight: (q) => new Promise((done) => { gates[q] = done; }) },
  };
  const first = Screen.methods.find.call(vm, 'te');
  const second = Screen.methods.find.call(vm, 'tea');
  gates.tea({ pages: [row({ title: 'Tea' })] });
  await second;
  gates.te({ pages: [row({ title: 'Terms' })] });
  await first;

  assert.equal(vm.foundFor, 'tea');
  assert.equal(vm.found[0].title, 'Tea');
});

test('the report carries no score, and an unmeasured fact says so', async () => {
  const html = await draw({ data: report() }, { post: 7 });

  assert.doesNotMatch(html, /\bscore\b/i);
  assert.doesNotMatch(html, /of 100/);
  assert.match(html, /Not measured/);
  assert.match(html, /Indexed/);
});

test('every Edit link opens the editor in a new tab', async () => {
  const html = await draw({ data: report() }, { post: 7 });
  const edits = html.match(/<a[^>]*post\.php\?post=7[^>]*>/g) || [];

  assert.ok(edits.length >= 2, 'the header and the suggestions both link to the editor');
  for (const a of edits) assert.match(a, /target="_blank"/);
});

test('content checks are suggestions, never issues', async () => {
  const html = await draw({ data: report() }, { post: 7 });
  const suggestions = html.split('Suggestions')[1] || '';

  assert.match(suggestions, /No featured image/);
  assert.doesNotMatch(html.split('Suggestions')[0], /No featured image/);
});

test('the asked-when line never says "ago" twice', async () => {
  const now = Math.floor(Date.now() / 1000);
  const html = await draw({ data: report({
    live: { page: 200, pageTo: '', markdown: 200, at: now },
    google: { connected: true, status: 'ok', row: { verdict: 'pass', state: 'Submitted and indexed', inspectedAt: now - 2 * 86400 } },
  }) }, { post: 7 });

  assert.match(html, /Your site was asked just now\./);
  assert.match(html, /Google was asked 2d ago\./);
  assert.doesNotMatch(html, /ago ago|just now ago/);
});

test('the asked-when line keeps a space before what Check Now does', async () => {
  // heera.it, 12-14: "Google was asked 56m ago.Check Now asks your site…".
  const now = Math.floor(Date.now() / 1000);
  const withGoogle = await draw({ data: report({
    live: { page: 200, pageTo: '', markdown: 200, at: now },
    google: { connected: true, status: 'ok', row: { verdict: 'pass', state: 'Submitted and indexed', inspectedAt: now - 3360 } },
  }) }, { post: 7 });
  const siteOnly = await draw({ data: report({ live: { page: 200, pageTo: '', markdown: 200, at: now } }) }, { post: 7 });

  for (const html of [withGoogle, siteOnly]) {
    assert.doesNotMatch(html, /\.[A-Z]/, 'no sentence glued onto the one before it');
  }
  assert.match(withGoogle, /Google was asked 56m ago\. Check Now/);
  assert.match(siteOnly, /Your site was asked just now\. Check Now/);
});

test('a header click orders the whole list: numbers start highest, words A to Z, a second click turns it round', async () => {
  const Screen = await loadScreen();
  const asked = [];
  const vm = {
    findTurn: 0, finding: false, found: null, foundFor: '',
    list: { total: 0, page: 1, per: 20, sort: 'bots', dir: 'desc', types: [] },
    sort: { by: '', dir: '' }, typeFilter: '', hasFilter: '', listPage: 3,
    api: { findPageInsight: async (q, opts) => { asked.push(opts); return { pages: [], total: 0, page: 1, per: 20, sort: opts.sort, dir: opts.dir, types: [] }; } },
  };
  vm.find = (...a) => Screen.methods.find.call(vm, ...a);
  vm.refind = () => Screen.methods.refind.call(vm);

  Screen.methods.sortBy.call(vm, 'ai');
  await new Promise((r) => setTimeout(r, 0));
  assert.deepEqual([asked[0].sort, asked[0].dir, asked[0].page], ['ai', 'desc', 1], 'a new column asks the server from the first screen');

  Screen.methods.sortBy.call(vm, 'ai');
  await new Promise((r) => setTimeout(r, 0));
  assert.equal(asked[1].dir, 'asc');

  Screen.methods.sortBy.call(vm, 'title');
  await new Promise((r) => setTimeout(r, 0));
  assert.deepEqual([asked[2].sort, asked[2].dir], ['title', 'asc']);
});
