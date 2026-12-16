/**
 * Report, AI Reads: the list names the busiest five clients, so it must also
 * say how many reads everyone else made — the rows add up to the big number.
 *
 * Draws the real ReportPanel.vue.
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

async function loadPanel() {
  const { descriptor } = parse(readFileSync(resolve(componentDir, 'ReportPanel.vue'), 'utf8'), { filename: 'ReportPanel.vue' });
  const script = rewriteDefault(descriptor.script.content, '__component')
    .replace(/import (\w+) from '\.\/(\w+)\.vue';/g, 'const $1 = { render() { return null; } };')
    .replace(/from '(\.\.\/[^']+)'/g, (_, rel) => `from '${pathToFileURL(resolve(componentDir, rel)).href}'`);
  const { code, errors } = compileTemplate({ source: descriptor.template.content, filename: 'ReportPanel.vue', id: 'arep' });
  assert.deepEqual(errors, []);
  const dir = resolve(here, '../../node_modules/.cache/agentimus-tests');
  mkdirSync(dir, { recursive: true });
  const file = resolve(dir, `ReportPanel.${process.pid}.mjs`);
  writeFileSync(file, `${script}\n${code}\n__component.render = render;\nexport default __component;\n`);
  return (await import(pathToFileURL(file).href)).default;
}

/** The AI Reads list, as [name, count] pairs in the order they are drawn. */
async function readRows(total, byClient) {
  const day = '2026-12-16';
  const data = {
    range: { from: day, to: day, days: 1, label: day, open: true, today: day },
    reads: { freshness: 'live', total, prev: 744, byClient, retention: 30 },
    visits: { freshness: 'live', total: 0, prev: 0, bySource: [] },
    impostors: { freshness: 'live', total: 0 },
    access: { freshness: 'live', events: 0, latest: [] },
    robots: { freshness: 'state', change: null },
    search: { freshness: 'lagging', engines: [] },
    sales: { enabled: false, totals: [], bySource: [] },
    citations: { freshness: 'lagging', enabled: false, runs: 0, summary: null, lastRunAt: '', scheduled: false },
    score: { freshness: 'state', now: null, band: '' },
    nudge: { freshness: 'state', top: null },
  };
  const previous = globalThis.window;
  globalThis.window = previous || {};
  try {
    const Panel = await loadPanel();
    const app = createSSRApp({ ...Panel, data() { return { ...Panel.data.call(this), data, loadedOnce: true }; } }, { api: {}, active: false });
    app.config.warnHandler = () => {};
    app.directive('tip', {});
    const html = await renderToString(app);
    const list = (html.match(/<ul class="arep__rows arep__rows--two"[\s\S]*?<\/ul>/) || [''])[0];
    return [...list.matchAll(/arep__who[^>]*>([^<]*)<\/span>\s*<span class="arep__count"[^>]*>([^<]*)</g)].map((m) => [m[1], m[2]]);
  } finally {
    globalThis.window = previous;
  }
}

const five = [
  { label: 'MirendilBot', hits: 220 },
  { label: 'gwundernas', hits: 165 },
  { label: 'ShapBot', hits: 140 },
  { label: 'meta-webindexer', hits: 69 },
  { label: 'PerplexityBot', hits: 66 },
];

test('the rows add up to the total: reads past the top five get their own last row', async () => {
  const rows = await readRows(1099, five);
  assert.equal(rows.length, 6);
  assert.deepEqual(rows[5], ['All others', '439']);
  assert.equal(rows.reduce((n, r) => n + Number(r[1]), 0), 1099);
});

test('when the named clients made every read, no extra row is drawn', async () => {
  const rows = await readRows(660, five);
  assert.deepEqual(rows.map((r) => r[0]), five.map((r) => r.label));
});
