/**
 * The Request Log counts the site's days. A reader ahead of the site can pick a
 * day it has not started, and "nothing was read" is then the wrong answer.
 *
 * Draws the real RequestLog.vue.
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

globalThis.window = { localStorage: { getItem: () => null, setItem() {} }, AgentimusData: { timezone: '-05:00' }, innerWidth: 1200, addEventListener() {}, removeEventListener() {} };
globalThis.document = { documentElement: { lang: 'en' }, addEventListener() {}, removeEventListener() {} };

const here = dirname(fileURLToPath(import.meta.url));
const componentDir = resolve(here, '../../resources/admin/components');

async function loadLog() {
  const { descriptor } = parse(readFileSync(resolve(componentDir, 'RequestLog.vue'), 'utf8'), { filename: 'RequestLog.vue' });
  const script = rewriteDefault(descriptor.script.content, '__component')
    .replace(/import (\w+) from '\.\/[^']+\.vue';/g, 'const $1 = { render() { return null; } };')
    .replace(/from '(\.\.\/[^']+)'/g, (_, rel) => `from '${pathToFileURL(resolve(componentDir, rel)).href}'`);
  const { code, errors } = compileTemplate({ source: descriptor.template.content, filename: 'RequestLog.vue', id: 'request-log' });
  assert.deepEqual(errors, []);
  const dir = resolve(here, '../../node_modules/.cache/agentimus-tests');
  mkdirSync(dir, { recursive: true });
  const file = resolve(dir, `RequestLogDay.${process.pid}.mjs`);
  writeFileSync(file, `${script}\n${code}\n__component.render = render;\nexport default __component;\n`);
  return (await import(pathToFileURL(file).href)).default;
}

// The site sits at -05:00; its day, worked out here.
const siteDay = (offset) => new Date(Date.now() - 5 * 3600000 + offset * 86400000).toISOString().slice(0, 10);

async function emptyMessage(view, from) {
  const Log = await loadLog();
  const app = createSSRApp({
    ...Log,
    created: undefined,
    data() {
      const d = Log.data.call(this);
      return { ...d, view, loading: false, loaded: true, appliedFilters: { ...d.appliedFilters, from, to: from } };
    },
  }, { api: null, active: false, preset: null });
  app.config.warnHandler = () => {};
  app.directive('tip', {});
  const html = (await renderToString(app)).replace(/<!--[\s\S]*?-->/g, '');
  return (html.match(/<div class="ar-log__empty">([\s\S]*?)<\/div>/) || ['', ''])[1].trim();
}

for (const view of ['rows', 'visits', 'pages']) {
  test(`${view}: a day the site has not reached says so, instead of "nothing"`, async () => {
    const text = await emptyMessage(view, siteDay(1));
    assert.match(text, /has not started yet/);
    assert.match(text, /on your site/);
    assert.doesNotMatch(text, /No post or page|Nothing matched/);
  });
}

test('a day already under way keeps the ordinary message', async () => {
  assert.match(await emptyMessage('pages', siteDay(0)), /No post or page was read/);
  assert.match(await emptyMessage('rows', siteDay(0)), /Nothing matched those filters/);
});
