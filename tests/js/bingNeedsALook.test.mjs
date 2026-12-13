/**
 * The Bing card's "Needs a look": the pages Bing flags, drawn from the real
 * BingPanel.vue. Same grammar as the Google card — a badge with the count, one
 * fold per reason, a row per page — with redirects in a fold of their own that
 * the badge never counts.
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
const stub = { render() { return null; } };

async function loadPanel() {
  const { descriptor } = parse(readFileSync(resolve(componentDir, 'BingPanel.vue'), 'utf8'), { filename: 'BingPanel.vue' });
  const script = rewriteDefault(descriptor.script.content, '__component')
    .replace(/import (\w+) from '\.\/(\w+)\.vue';/g, 'const $1 = { render() { return null; } };')
    // Browser-only: the hover bubble touches window when loaded.
    .replace(/import \{ uaTip \} from '[^']+';/, 'const uaTip = { data() { return { uaTip: { show: false } }; } };')
    .replace(/from '(\.\.\/[^']+)'/g, (_, rel) => `from '${pathToFileURL(resolve(componentDir, rel)).href}'`);
  const { code, errors } = compileTemplate({ source: descriptor.template.content, filename: 'BingPanel.vue', id: 'bing', compilerOptions: { bindingMetadata: {} } });
  assert.deepEqual(errors, []);
  const dir = resolve(here, '../../node_modules/.cache/agentimus-tests');
  mkdirSync(dir, { recursive: true });
  const file = resolve(dir, `BingPanel.${process.pid}.mjs`);
  writeFileSync(file, `${script}\n${code}\n__component.render = render;\nexport default __component;\n`);
  return (await import(pathToFileURL(file).href)).default;
}

const day = (date, extra = {}) => ({
  date, reported: true, inIndex: 290, crawled: 40, ok: 38, redirects: 1, clientErrors: 1, serverErrors: 0, blockedByRobots: 0, ...extra,
});

function summary(crawlIssues, crawlErrors = 16) {
  return {
    connected: true, siteUrl: 'https://example.com/', lastPollAt: 1765600000, lastError: '', lastQueryError: '',
    days: 30,
    totals: { inIndex: 293, crawledLatest: 42, crawlErrors, blockedByRobots: 0 },
    trend: [day('2026-12-11'), day('2026-12-12')],
    conflicts: [], feeds: [], feedsAt: 0,
    indexnow: null,
    crawlIssues,
  };
}

const flagged = () => ({
  at: 1765600000, total: 4, listed: 4, problems: 2,
  groups: [
    { key: 'not-found', label: 'Page not found', sub: 'Answered not found.', problem: true, count: 2, rows: [
      { url: 'https://example.com/tag/video', code: 404, inLinks: 3, now: 404, nowAt: 1765600000 },
      { url: 'https://example.com/category/wordpress', code: 404, inLinks: 0, now: 0, nowAt: 0 },
    ] },
    { key: 'redirect', label: 'Redirects Bing still follows', sub: 'Not errors.', problem: false, count: 2, rows: [
      { url: 'https://example.com/old-post', code: 301, inLinks: 1 },
      { url: 'https://example.com/caf%C3%A9?x=1', code: 301, inLinks: 0 },
    ] },
  ],
});

async function draw(data) {
  const Panel = await loadPanel();
  const Wrapped = { ...Panel, data() { return { ...Panel.data.call(this), loaded: true, summary: data }; } };
  const app = createSSRApp(Wrapped, { api: null, active: false });
  for (const name of ['Short', 'InlineAlert', 'Teleport']) app.component(name, stub);
  app.config.warnHandler = () => {};
  // The date helpers read the page's boot data.
  const previous = { window: globalThis.window, document: globalThis.document };
  globalThis.window = globalThis.window || {};
  globalThis.document = globalThis.document || { documentElement: { lang: 'en-US' } };
  try {
    return await renderToString(app);
  } finally {
    globalThis.window = previous.window;
    globalThis.document = previous.document;
  }
}

test('the flagged pages are listed under Needs a look, one fold per reason', async () => {
  const html = await draw(summary(flagged()));

  assert.match(html, />Needs a look</);
  // The badge counts the broken pages only — never the redirects.
  assert.match(html, /ar-gidx__seccount[^>]*>2</);
  assert.match(html, /Page not found \(2 pages\)/);
  assert.match(html, />\/tag\/video</);
  assert.match(html, /3 links point here/);
  assert.match(html, /no links Bing knows/);
  assert.match(html, /HTTP 404/);
  assert.match(html, />Ask Bing</);
});

test('redirects sit in their own fold, after the problems, dimmed', async () => {
  const html = await draw(summary(flagged()));

  assert.match(html, /Redirects Bing still follows \(2 pages\)/);
  assert.ok(html.indexOf('Page not found') < html.indexOf('Redirects Bing still follows'));
  assert.match(html, /ar-gidx__chip is-dim[^>]*>HTTP 301</);
  // A percent-encoded address reads as the owner wrote it.
  assert.match(html, />\/café\?x=1</);
});

test('the card says the tile counts requests and the list names pages', async () => {
  const html = await draw(summary(flagged()));

  assert.match(html, /The 16 crawl errors above count every failed request over 30 days/);
  assert.match(html, /so the two numbers differ/);
});

test('errors counted but no page flagged: the card says so instead of going silent', async () => {
  const html = await draw(summary({ at: 1765600000, total: 0, listed: 0, problems: 0, groups: [] }));

  assert.doesNotMatch(html, />Needs a look</);
  assert.match(html, /Bing counted 16 failed requests over 30 days, but no page it flags is broken today/);
});

test('only redirects flagged: the fold shows, with no Needs-a-look badge', async () => {
  const only = flagged();
  only.groups = only.groups.filter((g) => !g.problem);
  only.problems = 0;
  const html = await draw(summary(only, 0));

  assert.doesNotMatch(html, />Needs a look</);
  assert.match(html, /Redirects Bing still follows \(2 pages\)/);
});

test('a list that was never fetched draws nothing — it is unknown, not empty', async () => {
  const html = await draw(summary({ at: 0, total: 0, listed: 0, problems: 0, groups: [] }));

  assert.doesNotMatch(html, />Needs a look</);
  assert.doesNotMatch(html, /no page it flags is broken/);
  assert.doesNotMatch(html, /two numbers differ/);
});

test('a page that answers fine today leaves Needs a look for its own quiet fold', async () => {
  // The live case: Bing said 404 for both; one had been answering 200 for weeks.
  const data = {
    at: 1765600000, total: 2, listed: 2, problems: 1,
    groups: [
      { key: 'not-found', label: 'Page not found', sub: 'Answered not found.', problem: true, count: 1, rows: [
        { url: 'https://example.com/tag/video', code: 404, inLinks: 0, now: 404, nowAt: 1765600000 },
      ] },
      { key: 'healed', label: 'Answering fine now — Bing hasn’t looked again', sub: 'Nothing to fix.', problem: false, count: 1, rows: [
        { url: 'https://example.com/category/wordpress', code: 404, inLinks: 0, now: 200, nowAt: 1765600000 },
      ] },
    ],
  };
  const html = await draw(summary(data));

  assert.match(html, /ar-gidx__seccount[^>]*>1</);
  assert.match(html, /Still answers 404 today\./);
  assert.match(html, /Answering fine now — Bing hasn’t looked again \(1 page\)/);
  assert.match(html, /Bing last got HTTP 404 here; this site answers 200 today\./);
  // The fixed page's chip shows today's answer, in the healthy colour.
  assert.match(html, /ar-gidx__chip is-ok[^>]*>HTTP 200</);
  assert.ok(html.indexOf('Page not found') < html.indexOf('Answering fine now'));
});

test('a page the site could not be asked about keeps Bing’s word, with no claim about today', async () => {
  const html = await draw(summary(flagged()));

  // /tag/video was asked (still 404); /category/wordpress was not (now: 0).
  assert.equal((html.match(/Still answers 404 today\./g) || []).length, 1);
});

test('a redirect that lands on a missing page is listed as a problem, with where it lands', async () => {
  // The live case: Bing listed /tag/facebook-share as a 301; it lands on a 404.
  const data = {
    at: 1765600000, total: 2, listed: 2, problems: 1,
    groups: [
      { key: 'not-found', label: 'Page not found', sub: 'Answered not found.', problem: true, count: 1, rows: [
        { url: 'https://example.com/tag/facebook-share', code: 301, inLinks: 0, now: 301, final: 404, to: 'https://example.com/tag/facebook-share/', nowAt: 1765600000 },
      ] },
      { key: 'redirect', label: 'Redirects Bing still follows', sub: 'Not errors.', problem: false, count: 1, rows: [
        { url: 'http://example.com/', code: 301, inLinks: 21, now: 301, final: 200, to: 'https://example.com/', nowAt: 1765600000 },
      ] },
    ],
  };
  const html = await draw(summary(data));

  assert.match(html, /Sends visitors on to \/tag\/facebook-share\/ — and that page answers 404 today\./);
  // The chip shows where it ends up, not the first hop.
  assert.match(html, /ar-gidx__chip is-warn[^>]*>HTTP 404</);
  // A working redirect says where it lands, and keeps its own code.
  assert.match(html, /Sends visitors on to \/, which answers 200\./);
  assert.match(html, /ar-gidx__chip is-dim[^>]*>HTTP 301</);
});

test('the http:// twin of a page shows its whole address, not a bare path', async () => {
  const data = {
    at: 1765600000, total: 1, listed: 1, problems: 0,
    groups: [
      { key: 'redirect', label: 'Redirects Bing still follows', sub: 'Not errors.', problem: false, count: 1, rows: [
        { url: 'http://example.com/', code: 301, inLinks: 21, now: 0, final: 0, to: '', nowAt: 0 },
      ] },
    ],
  };
  const html = await draw(summary(data, 0));

  assert.match(html, />http:\/\/example\.com\/</);
});

test('a page removed on purpose (410) sits in its own quiet fold, outside the badge', async () => {
  const data = {
    at: 1765600000, total: 2, listed: 2, problems: 1,
    groups: [
      { key: 'not-found', label: 'Page not found', sub: 'Answered not found.', problem: true, count: 1, rows: [
        { url: 'https://example.com/tag/video', code: 404, inLinks: 0, now: 404, final: 404, to: '', nowAt: 1765600000 },
      ] },
      { key: 'gone', label: 'Removed on purpose', sub: 'These addresses answer 410.', problem: false, count: 1, rows: [
        { url: 'http://example.com/old-post', code: 301, inLinks: 5, now: 301, final: 410, to: 'https://example.com/old-post', nowAt: 1765600000 },
      ] },
    ],
  };
  const html = await draw(summary(data));

  assert.match(html, /ar-gidx__seccount[^>]*>1</);
  assert.match(html, /Removed on purpose \(1 page\)/);
  // Dimmed, not amber: nothing here needs fixing.
  assert.match(html, /ar-gidx__chip is-dim[^>]*>HTTP 410</);
  assert.match(html, /5 links point here/);
  assert.match(html, /<p class="ar-gidx__note">Sends visitors on to \/old-post — and that page answers 410 today\./);
});
