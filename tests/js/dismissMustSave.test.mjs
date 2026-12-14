/**
 * A dashboard card put away with a button stays away only if the server kept
 * the answer. When the save fails the card must stay (or come back) and say
 * why, never look closed and then return on the next page load — the What's
 * New bug on heera.it, 12-14, had the same shape in these two cards.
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
const adminDir = resolve(here, '../../resources/admin');
const cache = resolve(here, '../../node_modules/.cache/agentimus-tests');

async function loadScript(rel, name, extra = (s) => s) {
  const { descriptor } = parse(readFileSync(resolve(adminDir, rel), 'utf8'), { filename: name });
  const script = extra(rewriteDefault(descriptor.script.content, '__component'));
  mkdirSync(cache, { recursive: true });
  const file = resolve(cache, `${name}.${process.pid}.mjs`);
  writeFileSync(file, `${script}\nexport default __component;\n`);
  return { comp: (await import(pathToFileURL(file).href)).default, template: descriptor.template.content };
}

const loadApp = () => loadScript('App.vue', 'AppDismiss', (s) => s
  .replace(/import (\w+) from '\.\/[^']+\.vue';/g, 'const $1 = { render() { return null; } };')
  .replace(/import \{ tipGuard \} from '[^']+';/, 'const tipGuard = {};')
  .replace(/import \{ setTheme, resolvedTheme \} from '[^']+';/, 'const setTheme = () => {}; const resolvedTheme = () => "light";')
  .replace(/from '(\.\/[^']+)'/g, (_, rel) => `from '${pathToFileURL(resolve(adminDir, rel)).href}'`));

const tick = () => new Promise((r) => setTimeout(r, 0));

test('review card: a failed save keeps the card and says why', async () => {
  const { comp, template } = await loadScript('components/ReviewAsk.vue', 'ReviewAsk');
  const vm = { ...comp.data(), api: { reviewAck: async () => { throw new Error('Your sign-in on this page has expired.'); } }, emitted: [], $emit(n) { this.emitted.push(n); } };
  await comp.methods.answer.call(vm, 'later');
  assert.deepEqual(vm.emitted, []);
  assert.equal(vm.answering, false);
  assert.match(vm.error, /sign-in on this page has expired/);
  assert.match(template, /v-if="error"[^>]*role="alert"/);
});

test('review card: a saved answer closes it', async () => {
  const { comp } = await loadScript('components/ReviewAsk.vue', 'ReviewAsk');
  const vm = { ...comp.data(), api: { reviewAck: async () => ({}) }, emitted: [], $emit(n) { this.emitted.push(n); } };
  await comp.methods.answer.call(vm, 'later');
  assert.deepEqual(vm.emitted, ['dismiss']);
});

test('Worth a look next: a failed save brings the card back and says why', async () => {
  const { comp } = await loadApp();
  const app = { nextSteps: true, flashes: [], flash(k, t) { this.flashes.push([k, t]); }, api: { markNextStepsSeen: async () => { throw new Error('Your sign-in on this page has expired.'); } } };
  comp.methods.dismissNextSteps.call(app);
  assert.equal(app.nextSteps, false, 'it closes at once');
  await tick();
  assert.equal(app.nextSteps, true, 'and comes back when the save failed');
  assert.equal(app.flashes.length, 1);
  assert.match(app.flashes[0][1], /sign-in on this page has expired/);
});

test('Worth a look next: a saved answer keeps it closed', async () => {
  const { comp } = await loadApp();
  const app = { nextSteps: true, flashes: [], flash(k, t) { this.flashes.push([k, t]); }, api: { markNextStepsSeen: async () => ({}) } };
  comp.methods.dismissNextSteps.call(app);
  await tick();
  assert.equal(app.nextSteps, false);
  assert.deepEqual(app.flashes, []);
});
