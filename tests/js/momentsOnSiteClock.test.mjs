/**
 * A stored moment is shown as the day it was ON THE SITE, on every screen —
 * his ruling, 12-17. Each case is 19:00 UTC on the 16th: the 17th at +06:00.
 *
 * Draws the real components.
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

process.env.TZ = 'Pacific/Honolulu';
globalThis.document = { documentElement: { lang: 'en-US' } };
globalThis.window = { AgentimusData: { dateFormat: 'Y-m-d', timeFormat: 'H:i', timezone: '+06:00' } };

const here = dirname(fileURLToPath(import.meta.url));
const componentDir = resolve(here, '../../resources/admin/components');
const GMT = '2026-12-16 19:00:00';

async function load(name) {
  const { descriptor } = parse(readFileSync(resolve(componentDir, `${name}.vue`), 'utf8'), { filename: `${name}.vue` });
  const script = rewriteDefault(descriptor.script.content, '__component')
    .replace(/import (\w+) from '\.\/(\w+)\.vue';/g, 'const $1 = { render() { return null; } };')
    .replace(/from '(\.\.\/[^']+)'/g, (_, rel) => `from '${pathToFileURL(resolve(componentDir, rel)).href}'`);
  const { code, errors } = compileTemplate({ source: descriptor.template.content, filename: `${name}.vue`, id: 'mom' });
  assert.deepEqual(errors, []);
  const dir = resolve(here, '../../node_modules/.cache/agentimus-tests');
  mkdirSync(dir, { recursive: true });
  const file = resolve(dir, `${name}.moments.${process.pid}.mjs`);
  writeFileSync(file, `${script}\n${code}\n__component.render = render;\nexport default __component;\n`);
  return (await import(pathToFileURL(file).href)).default;
}

async function draw(name, state, props) {
  const C = await load(name);
  const app = createSSRApp({ ...C, methods: { ...C.methods, load() {} }, data() { return { ...C.data.call(this), ...state }; } }, props);
  app.config.warnHandler = () => {};
  app.directive('tip', {});
  return (await renderToString(app)).replace(/<!--[\s\S]*?-->/g, '');
}

test('Google’s last visit to a page', async () => {
  const { methods } = await load('GoogleIndexPanel');
  assert.equal(methods.day(Date.parse('2026-12-16T19:00:00Z') / 1000), '2026-12-17');
  assert.equal(methods.day(0), '');
});

test('Page Insight: when a page was last edited', async () => {
  const row = { id: 7, title: 'Home', type: 'Page', status: 'publish', bots: 4, ai: 0, clicks: null, modified: GMT };
  const html = await draw('PageInsight', { found: [row], foundFor: '' }, { api: null, active: false, post: 0 });
  assert.match(html, /<td data-label="Last edited">2026-12-17<\/td>/);
});

test('Page Insight: the same date above a page’s own report', () => {
  const source = readFileSync(resolve(componentDir, 'PageInsight.vue'), 'utf8');
  assert.doesNotMatch(source, /modified\.slice/, 'a GMT moment cut to ten characters is the GMT day');
});

test('Report: when the last citation check ran', async () => {
  const day = '2026-12-10';
  for (const scheduled of [true, false]) {
    const html = await draw('ReportPanel', {
      loadedOnce: true,
      data: {
        range: { from: day, to: day, days: 1, label: day, open: false, today: '2026-12-17' },
        reads: { freshness: 'live', total: 0, prev: 0, byClient: [], retention: 30 },
        visits: { freshness: 'live', total: 0, prev: 0, bySource: [] },
        impostors: { freshness: 'live', total: 0 },
        access: { freshness: 'live', events: 0, latest: [] },
        robots: { freshness: 'state', change: null },
        search: { freshness: 'lagging', engines: [] },
        sales: { enabled: false, totals: [], bySource: [] },
        citations: { freshness: 'lagging', enabled: true, runs: 0, summary: null, lastRunAt: GMT, scheduled },
        score: { freshness: 'state', now: null, band: '' },
        nudge: { freshness: 'state', top: null },
      },
    }, { api: {}, active: false });
    assert.match(html, /The last was 2026-12-17\./);
  }
});
