/**
 * AI Traffic: when a full-page cache sits in front of the site and visits are
 * counted on the server, readers sent to cached pages are never seen. The
 * screen has to say so, above the count it qualifies, with the way to fix it
 * — and stay silent when there is no cache or CDN mode is already on.
 *
 * Draws the real AiTrafficPanel.vue.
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
  const { descriptor } = parse(readFileSync(resolve(componentDir, 'AiTrafficPanel.vue'), 'utf8'), { filename: 'AiTrafficPanel.vue' });
  const script = rewriteDefault(descriptor.script.content, '__component')
    .replace(/import (\w+) from '\.\/(\w+)\.vue';/g, 'const $1 = { render() { return null; } };')
    // Browser-only: the hover bubble touches window when loaded.
    .replace(/import \{ uaTip \} from '[^']+';/, 'const uaTip = { data() { return { uaTip: { show: false } }; } };')
    .replace(/from '(\.\.\/[^']+)'/g, (_, rel) => `from '${pathToFileURL(resolve(componentDir, rel)).href}'`);
  const { code, errors } = compileTemplate({ source: descriptor.template.content, filename: 'AiTrafficPanel.vue', id: 'aitraffic', compilerOptions: { bindingMetadata: {} } });
  assert.deepEqual(errors, []);
  const dir = resolve(here, '../../node_modules/.cache/agentimus-tests');
  mkdirSync(dir, { recursive: true });
  const file = resolve(dir, `AiTrafficPanel.${process.pid}.mjs`);
  writeFileSync(file, `${script}\n${code}\n__component.render = render;\nexport default __component;\n`);
  return (await import(pathToFileURL(file).href)).default;
}

const report = (extra) => ({
  enabled: true, beacon: false,
  cache: { detected: false, by: '', at: 0 },
  range: { from: '2026-11-14', to: '2026-12-13', days: 30, min: '2026-09-14', max: '2026-12-13' },
  filters: { source: '', path: '' },
  sourceCount: 0, total: 0, activeDays: 0,
  bySource: [], topPages: [], daily: [],
  unknown: { enabled: false, hosts: [], utm: [] },
  ...extra,
});

async function draw(data) {
  const Panel = await loadPanel();
  const Wrapped = { ...Panel, data() { return { ...Panel.data.call(this), report: data }; } };
  const app = createSSRApp(Wrapped, { api: null, active: false });
  for (const name of ['Short', 'Brief', 'InlineAlert', 'Teleport', 'PagerBar']) app.component(name, stub);
  app.config.warnHandler = () => {};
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

test('a cache in front of server-side counting is named, with the way to fix it', async () => {
  const html = await draw(report({ cache: { detected: true, by: 'Cloudflare', at: 1765600000 } }));

  assert.match(html, /Counting too few/);
  assert.match(html, /some visits from AI are missed/);
  assert.match(html, /Cloudflare answers for your pages before WordPress runs/);
  assert.match(html, />Turn on CDN mode in Settings → Advanced → Caching &amp; CDN</);
});

test('a cache named in lower case still starts its sentence with a capital', async () => {
  const html = await draw(report({ cache: { detected: true, by: 'a caching plugin', at: 1765600000 } }));

  assert.match(html, /A caching plugin answers for your pages/);
});

test('no cache seen: the screen says nothing', async () => {
  const html = await draw(report({ cache: { detected: false, by: '', at: 1765600000 } }));

  assert.doesNotMatch(html, /Counting too few/);
});

test('CDN mode on: the cache hides nothing, so there is no warning', async () => {
  const html = await draw(report({ beacon: true, cache: { detected: true, by: 'Cloudflare', at: 1765600000 } }));

  assert.doesNotMatch(html, /Counting too few/);
});
