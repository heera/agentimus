/**
 * The Request Log's filters, from the real RequestLog.vue.
 *
 * His call, 12-06: every filter in view; picks wait for "Apply filters";
 * "Clear" is a real button, always there, greyed until something is set.
 * Before this, results reloaded on every pick (no Apply), and "Clear all" was
 * a link that appeared only when a filter was set.
 *
 * The component is mounted with a renderer that draws nothing, so its
 * watchers and methods run for real without a browser.
 *
 * Run: npm run test:js
 */
import { test } from 'node:test';
import assert from 'node:assert/strict';
import { mkdirSync, readFileSync, writeFileSync } from 'node:fs';
import { dirname, resolve } from 'node:path';
import { fileURLToPath, pathToFileURL } from 'node:url';
import { parse, compileTemplate, rewriteDefault } from '@vue/compiler-sfc';
import { createSSRApp, reactive, computed, watch, nextTick } from 'vue';
import { renderToString } from 'vue/server-renderer';

// The browser bits the component reads: a stored view, the site's date format.
globalThis.window = { localStorage: { getItem: () => null, setItem() {} }, AgentimusData: {}, innerWidth: 1200, addEventListener() {}, removeEventListener() {} };
globalThis.document = { documentElement: { lang: 'en' }, addEventListener() {}, removeEventListener() {} };

const here = dirname(fileURLToPath(import.meta.url));
const componentDir = resolve(here, '../../resources/admin/components');

async function loadLog() {
  const { descriptor } = parse(readFileSync(resolve(componentDir, 'RequestLog.vue'), 'utf8'), { filename: 'RequestLog.vue' });
  const stub = '{ render() { return null; } }';
  const script = rewriteDefault(descriptor.script.content, '__component')
    .replace(/import (\w+) from '\.\/[^']+\.vue';/g, `const $1 = ${stub};`)
    .replace(/from '(\.\.\/[^']+)'/g, (_, rel) => `from '${pathToFileURL(resolve(componentDir, rel)).href}'`);
  const { code, errors } = compileTemplate({ source: descriptor.template.content, filename: 'RequestLog.vue', id: 'request-log' });
  assert.deepEqual(errors, []);
  const dir = resolve(here, '../../node_modules/.cache/agentimus-tests');
  mkdirSync(dir, { recursive: true });
  const file = resolve(dir, `RequestLog.${process.pid}.mjs`);
  writeFileSync(file, `${script}\n${code}\n__component.render = render;\nexport default __component;\n`);
  return (await import(pathToFileURL(file).href)).default;
}

function fakeApi() {
  const calls = [];
  return {
    calls,
    async getActivityLog(q) { calls.push(q); return { rows: [], total: 0 }; },
    async getActivityLogFacets() { return {}; },
  };
}

// The component's own data, computed values, methods and watchers, wired the
// way Vue wires them, without drawing anything: enough to see what a pick does.
async function mountLog() {
  const Log = await loadLog();
  const api = fakeApi();
  const props = { api, active: true, preset: null };
  const vm = reactive({ ...props });
  Object.assign(vm, Log.data.call(vm));
  for (const [k, fn] of Object.entries(Log.methods || {})) vm[k] = fn.bind(vm);
  for (const [k, fn] of Object.entries(Log.computed || {})) {
    const c = computed(() => (typeof fn === 'function' ? fn : fn.get).call(vm));
    Object.defineProperty(vm, k, { get: () => c.value });
  }
  vm.$emit = () => {};
  vm.$nextTick = (f) => nextTick(f && f.bind(vm));
  for (const [k, w] of Object.entries(Log.watch || {})) {
    const handler = typeof w === 'function' ? w : w.handler;
    watch(() => vm[k], handler.bind(vm), { deep: !!(w && w.deep) });
  }
  vm.load();
  await new Promise((r) => setTimeout(r, 20));
  return { vm, api };
}

const wait = (ms) => new Promise((r) => setTimeout(r, ms));

test('a pick waits for Apply: the table is not re-read until then', async () => {
  const { vm, api } = await mountLog();
  const before = api.calls.length;
  vm.filters.agent = ['GPTBot'];
  await nextTick();
  await wait(700);
  assert.equal(api.calls.length, before, 'no read on a pick alone');
  assert.equal(vm.dirty, true, 'the screen knows a pick is waiting');
  vm.apply();
  await wait(20);
  assert.equal(api.calls.length, before + 1);
  assert.deepEqual(api.calls.at(-1).agent, ['GPTBot']);
  assert.equal(vm.dirty, false);
});

test('a page turn reads with the applied filters, not a waiting pick', async () => {
  const { vm, api } = await mountLog();
  vm.filters.ua = 'Mozilla';
  vm.apply();
  await wait(20);
  vm.filters.ua = 'curl';
  vm.goPage(2);
  await wait(20);
  assert.equal(api.calls.at(-1).ua, 'Mozilla');
});

async function draw(data) {
  const Log = await loadLog();
  const base = Log.data;
  const app = createSSRApp({ ...Log, data() { return { ...base.call(this), ...data }; } }, { api: null });
  app.directive('tip', {});
  return (await renderToString(app)).replace(/<!--[\s\S]*?-->/g, '');
}
const button = (html, label) => {
  const m = html.match(new RegExp(`<button[^>]*>\\s*${label}\\s*</button>`));
  assert.ok(m, `a "${label}" button is drawn`);
  return m[0];
};

test('Clear and Apply are both buttons, drawn and greyed when nothing is set', async () => {
  const html = await draw({});
  assert.match(button(html, 'Clear'), /\bar-btn\b/);
  assert.match(button(html, 'Clear'), /disabled/);
  assert.match(button(html, 'Apply Filters'), /disabled/);
});

test('a waiting pick turns both on and says it is not applied yet', async () => {
  const html = await draw({ filters: { from: '', to: '', agent: ['GPTBot'], endpoint: [], network: [], ua: '', verdict: [], signer: [], post: '', self: '', q: '' } });
  assert.doesNotMatch(button(html, 'Clear'), /disabled/);
  assert.doesNotMatch(button(html, 'Apply Filters'), /disabled/);
  assert.match(html, /Not applied yet/);
});

test('every filter is in view — none behind a "More filters" button', async () => {
  const html = await draw({});
  for (const label of ['Search', 'Client', 'Address', 'Verification', 'Signature', 'User-Agent starts with', 'From', 'To']) {
    assert.match(html, new RegExp(`class="ar-log__label">${label}<`), label);
  }
  assert.doesNotMatch(html, /More filters/);
});

test('an empty result says the site’s own calls are hidden, when they are', async () => {
  const f = { from: '', to: '', agent: ['WordPress'], endpoint: [], network: [], ua: '', verdict: [], signer: [], post: '', self: '', q: '' };
  const html = await draw({ filters: f, appliedFilters: f, loaded: true, rows: [] });
  assert.match(html, /Nothing matched those filters\. This site’s own calls are hidden/);
  const shown = { ...f, self: 'show' };
  const html2 = await draw({ filters: shown, appliedFilters: shown, loaded: true, rows: [] });
  assert.doesNotMatch(html2, /own calls are hidden/);
});

test('the search box waits for Apply, then sends its words', async () => {
  const { vm, api } = await mountLog();
  const before = api.calls.length;
  vm.filters.q = 'GPTBot /about';
  await nextTick();
  await wait(600);
  assert.equal(api.calls.length, before);
  vm.apply();
  await wait(20);
  assert.equal(api.calls.at(-1).q, 'GPTBot /about');
});

test('opened on By Page, the notes speak from the log’s own settings, and one day is named once', async () => {
  const { vm, api } = await mountLog();
  api.getActivityLog = async () => ({
    pages: [{ postId: 1, title: 'A', bots: 1, ai: 0 }], pageTotal: 1, from: '2026-12-17', to: '2026-12-17',
    pageViewsOn: true, verifyOn: true, identifyOn: true, retentionDays: 90, autoPrune: false, maxRows: 20000,
  });
  await vm.loadPages();

  assert.equal(vm.pageViewsOn, true);
  assert.equal(vm.verifyOn, true);
  assert.equal(vm.identifyOn, true);
  assert.equal(vm.retentionDays, 90);
  assert.equal(vm.autoPrune, false);
  assert.equal(vm.maxRows, 20000);
  assert.equal(vm.rangeLabel(), 'December 17, 2026');

  vm.pagesRange = { from: '2026-12-16', to: '2026-12-17' };
  assert.equal(vm.rangeLabel(), 'December 16, 2026 – December 17, 2026');
});

test('By Page counts posts and pages, so the number is not read as pages of the list', async () => {
  const shown = { view: 'pages', loaded: true, pageLines: [{ postId: 1, title: 'A', bots: 1, ai: 0, readBy: [] }], pagesRange: { from: '2026-12-17', to: '2026-12-17' } };
  const text = (html) => html.replace(/<!--.*?-->/g, '').replace(/<[^>]+>/g, '');
  assert.match(text(await draw({ ...shown, pageTotal: 48 })), /48 posts and pages · December 17, 2026/);
  assert.match(text(await draw({ ...shown, pageTotal: 1 })), /1 post or page · December 17, 2026/);
});

test('Every Request says what it counts and for which days', async () => {
  const text = (html) => html.replace(/<!--.*?-->/g, '').replace(/<[^>]+>/g, '').replace(/\s+/g, ' ');
  const none = { from: '', to: '', agent: [], endpoint: [], network: [], ua: '', verdict: [], signer: [], post: '', self: '', q: '' };
  const rows = [{ id: 1, agent: 'GPTBot', ua: 'GPTBot/1.0', endpoint: 'llms', verdict: 0, at: '2026-12-16T23:00:00+00:00' }];
  const foot = async (dates, total) => text(await draw({ loaded: true, rows, total, appliedFilters: { ...none, ...dates } }));

  assert.match(await foot({ from: '2026-12-17', to: '2026-12-17' }, 277), /of 277 requests · December 17, 2026 /);
  assert.match(await foot({ from: '2026-12-16', to: '2026-12-17' }, 1308), /of 1,308 requests · December 16, 2026 – December 17, 2026 /);
  assert.match(await foot({ from: '2026-12-16' }, 2), /of 2 requests · since December 16, 2026 /);
  assert.match(await foot({ to: '2026-12-16' }, 2), /of 2 requests · up to December 16, 2026 /);
  const plain = await foot({}, 1);
  assert.match(plain, /of 1 request /);
  assert.doesNotMatch(plain, /of 1 request ·/);
});

test('the note says what the row cap removes, and never calls an exact count a floor', async () => {
  const text = (html) => html.replace(/<!--.*?-->/g, '').replace(/<[^>]+>/g, '').replace(/\s+/g, ' ');
  const on = text(await draw({ loaded: true, autoPrune: true, maxRows: 50000 }));
  assert.match(on, /If it passes 50,000 rows, the oldest are removed early, so the earliest days may be incomplete\./);
  const off = text(await draw({ loaded: true, autoPrune: false, maxRows: 50000 }));
  assert.match(off, /after which the oldest are removed to make room\./);
  for (const t of [on, off]) assert.doesNotMatch(t, /floor/);
});

test('a Dashboard number lands on its own requests, with a line saying what they are', async () => {
  const { vm, api } = await mountLog();
  vm.view = 'pages';
  vm.preset = { seq: 1, from: '2026-12-14', to: '2026-12-20', verdict: 'served', note: 'Requests answered in the last 7 days.' };
  await wait(20);
  assert.equal(vm.view, 'rows', 'a count of requests lists requests');
  assert.deepEqual([api.calls.at(-1).from, api.calls.at(-1).to, api.calls.at(-1).verdict], ['2026-12-14', '2026-12-20', ['served']]);
  assert.equal(vm.landingNote, 'Requests answered in the last 7 days.');
  // The reader filters for themselves: the line would now be wrong.
  vm.filters.ua = 'curl';
  vm.apply();
  await wait(20);
  assert.equal(vm.landingNote, '');
});

test('"See Every Request" clears what an earlier link filtered', async () => {
  const { vm, api } = await mountLog();
  vm.preset = { seq: 1, verdict: 'served', from: '2026-12-20', to: '2026-12-20', note: 'Today.' };
  await wait(20);
  vm.preset = { seq: 2 };
  await wait(20);
  assert.equal(api.calls.at(-1).from, '');
  assert.equal(vm.hasFilters, false);
  assert.equal(vm.landingNote, '');
});
