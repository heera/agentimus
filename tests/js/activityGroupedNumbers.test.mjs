/**
 * Dashboard → AI Activity: counts are grouped (16,396, not 16396), the same way
 * the Humans and Machines cards above them write the same numbers.
 *
 * Draws the real ActivityPanel.vue.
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
  const { descriptor } = parse(readFileSync(resolve(componentDir, 'ActivityPanel.vue'), 'utf8'), { filename: 'ActivityPanel.vue' });
  const script = rewriteDefault(descriptor.script.content, '__component')
    .replace(/import (\w+) from '\.\/(\w+)\.vue';/g, 'const $1 = { render() { return null; } };')
    .replace(/import \{ uaTip \} from '[^']+';/, 'const uaTip = { data() { return { uaTip: { show: false } }; } };')
    .replace(/import \{ tipGuard \} from '[^']+';/, 'const tipGuard = {};')
    .replace(/from '(\.\.\/[^']+)'/g, (_, rel) => `from '${pathToFileURL(resolve(componentDir, rel)).href}'`);
  const { code, errors } = compileTemplate({ source: descriptor.template.content, filename: 'ActivityPanel.vue', id: 'activity' });
  assert.deepEqual(errors, []);
  const dir = resolve(here, '../../node_modules/.cache/agentimus-tests');
  mkdirSync(dir, { recursive: true });
  const file = resolve(dir, `ActivityGrouped.${process.pid}.mjs`);
  writeFileSync(file, `${script}\n${code}\n__component.render = render;\nexport default __component;\n`);
  return (await import(pathToFileURL(file).href)).default;
}

const Panel = await loadPanel();

async function draw() {
  const row = (label, hits) => ({ label, hits, trend: 0, earlier: 0, recent: 0, verified: 0, spoofed: 0, spoofedRefused: 0, unchecked: hits });
  const data = {
    enabled: true, window: 30,
    totals: { today: 1212, week: 5109, month: 16396, agents: 1302 },
    byAgent: [row('GPTBot', 4321)], byEndpoint: [row('llms.txt', 3877)],
    daily: [{ date: '2026-12-20', hits: 2468, clients: [] }], recent: [],
    referrals: { totals: { today: 1023, window: 7531 }, bySource: [], daily: [] },
    threats: { sources: [] },
  };
  const app = createSSRApp(Panel, { data, loaded: true, api: null });
  for (const name of ['Short', 'Brief', 'InlineAlert', 'Teleport', 'PagerBar', 'AudiencePanel', 'SystemsCard', 'SurfaceTiles', 'RefreshCrank']) app.component(name, stub);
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

test('the four tiles group their thousands', async () => {
  const html = await draw();
  for (const n of ['1,212', '5,109', '16,396', '1,302']) assert.ok(html.includes(`<strong>${n}</strong>`), n);
});

test('the ranked lists, the bars and Traffic from AI do too', async () => {
  const html = await draw();
  assert.match(html, /ar-act-rank__n">4,321</);
  assert.match(html, /ar-act-rank__n">3,877</);
  assert.match(html, /: 2,468 requests\. Select to open/);
  assert.match(html, /<strong>1,023<\/strong>/);
  assert.match(html, /<strong>7,531<\/strong>/);
});
