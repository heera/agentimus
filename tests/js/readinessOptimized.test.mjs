/**
 * Draws the real Readiness screen's Optimized card from its .vue file.
 *
 * Live check on heera.it, 12-06 (1.61.0-dev1): with every page passing, the
 * card was still amber (its class was fixed to is-warn) beside three green
 * groups, and its all-clear said "Anything set aside is listed below" — a
 * list that moved to Your Content → Set Aside on this branch.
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
  const { descriptor } = parse(readFileSync(resolve(componentDir, 'ReadinessPanel.vue'), 'utf8'), { filename: 'ReadinessPanel.vue' });
  const stub = '{ render() { return null; } }';
  const script = rewriteDefault(descriptor.script.content, '__component')
    .replace(/import (\w+) from '\.\/[^']+\.vue';/g, `const $1 = ${stub};`)
    .replace(/from '(\.\.\/[^']+)'/g, (_, rel) => `from '${pathToFileURL(resolve(componentDir, rel)).href}'`);
  const { code, errors } = compileTemplate({ source: descriptor.template.content, filename: 'ReadinessPanel.vue', id: 'readiness-panel' });
  assert.deepEqual(errors, []);
  const dir = resolve(here, '../../node_modules/.cache/agentimus-tests');
  mkdirSync(dir, { recursive: true });
  const file = resolve(dir, `ReadinessPanel.${process.pid}.mjs`);
  writeFileSync(file, `${script}\n${code}\n__component.render = render;\nexport default __component;\n`);
  return (await import(pathToFileURL(file).href)).default;
}

const Short = { props: ['short', 'tag'], template: '<p>{{ short }}</p>', render() { return null; } };

async function draw(props) {
  const Panel = await loadPanel();
  const app = createSSRApp(Panel, props);
  app.component('Short', Short);
  app.directive('tip', {});
  return (await renderToString(app)).replace(/<!--[\s\S]*?-->/g, '');
}

const card = (html) => {
  const at = html.indexOf('id="ar-group-optimized"');
  assert.ok(at > 0, 'the Optimized card draws');
  return html.slice(html.lastIndexOf('<div', at), html.indexOf('</ul>', at) > 0 ? html.length : html.length);
};
const cardClass = (html) => (html.slice(html.lastIndexOf('<div', html.indexOf('id="ar-group-optimized"')), html.indexOf('>', html.indexOf('id="ar-group-optimized"'))).match(/class="([^"]+)"/) || [])[1];

const set = [{ id: 1, title: 'Thanks', url: '/thanks' }];

test('every page passing: the card is green, not amber', async () => {
  const html = await draw({ optimize: [], optimizeIgnored: set, optimizeGraded: 93 });
  assert.match(cardClass(html), /\bis-pass\b/);
  assert.doesNotMatch(cardClass(html), /\bis-warn\b/);
});

test('pages to fix: the card stays amber', async () => {
  const html = await draw({ optimize: [{ id: 'a', label: 'Fix me', count: 1, why: 'Too short.', pages: [{ id: 1, title: 'A page', url: '/a', edit: '/edit' }] }], optimizeGraded: 93 });
  assert.match(cardClass(html), /\bis-warn\b/);
});

test('the all-clear names no list "below" — set-aside pages live in Your Content', async () => {
  const html = await draw({ optimize: [], optimizeIgnored: set, optimizeGraded: 93 });
  assert.match(card(html), /reads well for an assistant/);
  assert.doesNotMatch(card(html), /listed below/);
});
