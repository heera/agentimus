/**
 * What's New → "Got it": the card closes only when the server kept the
 * answer. It used to close on any outcome and swallow the error, so a failed
 * save on heera.it (12-14) looked dismissed and came back on every page load.
 *
 * Runs WhatsNew.vue's real gotIt() against a stub API.
 *
 * Run: npm run test:js
 */
import { test } from 'node:test';
import assert from 'node:assert/strict';
import { mkdirSync, readFileSync, writeFileSync } from 'node:fs';
import { dirname, resolve } from 'node:path';
import { fileURLToPath, pathToFileURL } from 'node:url';
import { parse, rewriteDefault } from '@vue/compiler-sfc';

const here = dirname(fileURLToPath(import.meta.url));
const file = resolve(here, '../../resources/admin/components/WhatsNew.vue');

async function load() {
  const { descriptor } = parse(readFileSync(file, 'utf8'), { filename: 'WhatsNew.vue' });
  // Relative imports point at the component's own folder, not the cache.
  const script = rewriteDefault(descriptor.script.content, '__component')
    .replace(/from '(\.\.\/[^']+)'/g, (_, rel) => `from '${pathToFileURL(resolve(dirname(file), rel)).href}'`);
  const dir = resolve(here, '../../node_modules/.cache/agentimus-tests');
  mkdirSync(dir, { recursive: true });
  const out = resolve(dir, `WhatsNew.${process.pid}.mjs`);
  writeFileSync(out, `${script}\nexport default __component;\n`);
  return { comp: (await import(pathToFileURL(out).href)).default, template: descriptor.template.content };
}

function card(comp, api) {
  const vm = { ...comp.data(), api, emitted: [], $emit(name) { this.emitted.push(name); } };
  vm.gotIt = comp.methods.gotIt;
  return vm;
}

test('a failed save keeps the card open and says why', async () => {
  const { comp } = await load();
  const vm = card(comp, {
    markWhatsNewSeen: async () => { throw new Error('Your sign-in on this page has expired.'); },
  });
  await vm.gotIt();
  assert.deepEqual(vm.emitted, [], 'the card must not close when the save failed');
  assert.equal(vm.closing, false, 'the button is usable again');
  assert.match(vm.closeError, /sign-in on this page has expired/);
});

test('a saved answer closes the card', async () => {
  const { comp } = await load();
  const vm = card(comp, { markWhatsNewSeen: async () => ({ seen: '1.64.1' }) });
  await vm.gotIt();
  assert.deepEqual(vm.emitted, ['dismiss']);
  assert.equal(vm.closeError, '');
});

test('the card shows the reason', async () => {
  const { template } = await load();
  assert.match(template, /v-if="closeError"[^>]*role="alert"[^>]*>[^<]*\{\{ closeError \}\}/);
});
