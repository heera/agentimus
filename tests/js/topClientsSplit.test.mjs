/**
 * Dashboard → Top Clients: a client's count is who was CLAIMED. Under it, the
 * row says who was really there — verified, unchecked, spoofed — in the
 * Request Log's own words. Shown only where something was proven either way.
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
    // Browser-only helpers that touch window when loaded.
    .replace(/import \{ uaTip \} from '[^']+';/, 'const uaTip = { data() { return { uaTip: { show: false } }; } };')
    .replace(/import \{ tipGuard \} from '[^']+';/, 'const tipGuard = {};')
    .replace(/from '(\.\.\/[^']+)'/g, (_, rel) => `from '${pathToFileURL(resolve(componentDir, rel)).href}'`);
  const { code, errors } = compileTemplate({ source: descriptor.template.content, filename: 'ActivityPanel.vue', id: 'activity', compilerOptions: { bindingMetadata: {} } });
  assert.deepEqual(errors, []);
  const dir = resolve(here, '../../node_modules/.cache/agentimus-tests');
  mkdirSync(dir, { recursive: true });
  const file = resolve(dir, `ActivityPanel.${process.pid}.mjs`);
  writeFileSync(file, `${script}\n${code}\n__component.render = render;\nexport default __component;\n`);
  return (await import(pathToFileURL(file).href)).default;
}

const client = (label, hits, extra = {}) => ({
  label, hits, trend: 0, earlier: 0, recent: 0, verified: 0, spoofed: 0, spoofedRefused: 0, unchecked: hits, ...extra,
});

async function draw(byAgent) {
  const Panel = await loadPanel();
  const data = {
    enabled: true, window: 30,
    totals: { today: 1, week: 1, month: 1, impostors: 0 },
    byAgent, byEndpoint: [], daily: [], recent: [],
    threats: { sources: [] },
  };
  const app = createSSRApp(Panel, { data, loaded: true, api: null });
  for (const name of ['Short', 'Brief', 'InlineAlert', 'Teleport', 'PagerBar', 'AudiencePanel', 'SystemsCard', 'SurfaceTiles', 'RefreshCrank']) app.component(name, stub);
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

const splitOf = (html, label) => {
  const row = html.split('<li').find((li) => li.includes(`>${label}<`)) || '';
  return (row.match(/<p class="ar-act-split">([\s\S]*?)<\/p>/) || [, ''])[1].replace(/<!--[\s\S]*?-->/g, '');
};

test('a client says how many of its requests were verified, unchecked and spoofed', async () => {
  const html = await draw([client('GPTBot', 1265, { verified: 1190, unchecked: 45, spoofed: 35, spoofedRefused: 5 })]);
  const split = splitOf(html, 'GPTBot');

  assert.match(split, />1,190 verified</);
  assert.match(split, />45 unchecked</);
  assert.match(split, /is-bad[^>]*>35 spoofed \(5 refused\)</);
});

test('impostors that were all turned away say so', async () => {
  const html = await draw([client('PerplexityBot', 298, { verified: 298, unchecked: 0, spoofed: 114, spoofedRefused: 114 })]);
  const split = splitOf(html, 'PerplexityBot');

  assert.match(split, />114 spoofed \(all refused\)</);
  // Nothing unchecked: the word does not appear with a zero.
  assert.doesNotMatch(split, /unchecked/);
});

test('a client nobody could check keeps a clean row, not a line of zeros', async () => {
  const html = await draw([client('Bytespider', 160)]);

  assert.match(html, />Bytespider</);
  assert.equal(splitOf(html, 'Bytespider'), '');
});
