/**
 * Live updates on the review bell, three ways the screen could lie:
 *
 *  - a poll tick fired while "Ignore" was still saving, so the poll's older
 *    answer could land after the Ignore and bring the row back;
 *  - any background poll that left before a Block / Allow / Ignore / Re-check
 *    and came back after it put the older list back on screen;
 *  - after four failed polls the loop stopped but the switch still read on,
 *    and nothing would ever start it again.
 *
 * Runs App.vue's own methods against a fake `this`.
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

async function loadApp() {
  const { descriptor } = parse(readFileSync(resolve(adminDir, 'App.vue'), 'utf8'), { filename: 'App.vue' });
  const script = rewriteDefault(descriptor.script.content, '__component')
    .replace(/import (\w+) from '\.\/[^']+\.vue';/g, 'const $1 = {};')
    .replace(/import \{ tipGuard \} from '[^']+';/, 'const tipGuard = {};')
    .replace(/import \{ setTheme, resolvedTheme \} from '[^']+';/, 'const setTheme = () => {}; const resolvedTheme = () => "light";')
    .replace(/from '(\.\/[^']+)'/g, (_, rel) => `from '${pathToFileURL(resolve(adminDir, rel)).href}'`);
  const dir = resolve(here, '../../node_modules/.cache/agentimus-tests');
  mkdirSync(dir, { recursive: true });
  const file = resolve(dir, `App.live.${process.pid}.mjs`);
  writeFileSync(file, `${script}\nexport default __component;\n`);
  return (await import(pathToFileURL(file).href)).default;
}

const App = await loadApp();

globalThis.window = {
  setInterval: () => 1, clearInterval() {}, addEventListener() {}, removeEventListener() {},
  localStorage: { store: {}, getItem(k) { return this.store[k] ?? null; }, setItem(k, v) { this.store[k] = String(v); } },
};
globalThis.document = { hidden: false, addEventListener() {}, removeEventListener() {} };

function deferred() {
  let resolve, reject;
  const promise = new Promise((a, b) => { resolve = a; reject = b; });
  return { promise, resolve, reject };
}

// A component instance without Vue: data + methods on one object.
function instance(api) {
  const vm = { boot: {}, api, flashes: [] };
  for (const [name, fn] of Object.entries(App.methods)) vm[name] = fn.bind(vm);
  Object.assign(vm, {
    activity: {}, activityLoaded: false, refreshingActivity: false, live: true, liveTick: 0,
    blockingNow: null, allowingNow: null, dismissingNow: null, reverifyingNow: null, reverifyResult: null,
    settings: {}, _lastActivity: Date.now(),
  });
  vm.flash = (type, text) => vm.flashes.push({ type, text });
  vm.silentRefreshFindings = () => {};
  vm.refreshScore = async () => {};
  vm.blockingKeyOf = () => 'k';
  return vm;
}

test('no poll tick leaves while an Ignore is still saving', () => {
  const vm = instance({});
  let polled = 0;
  vm.silentRefreshActivity = () => { polled++; };
  vm.dismissingNow = { ua: 'x' };
  vm.pollTick();
  assert.equal(polled, 0);
  vm.dismissingNow = null;
  vm.pollTick();
  assert.equal(polled, 1);
});

test('a poll that left before an Ignore cannot put the old list back', async () => {
  const poll = deferred();
  const vm = instance({
    getActivity: () => poll.promise,
    dismissAgent: async () => ({ rows: ['after ignore'] }),
  });
  const polling = vm.silentRefreshActivity();
  await vm.dismissAgent({ ua: 'x' });
  poll.resolve({ rows: ['before ignore'] });
  await polling;
  assert.deepEqual(vm.activity, { rows: ['after ignore'] });
});

test('the same holds for Block, Allow and Re-check', async () => {
  for (const action of ['blockAgent', 'allowAgent', 'reverifyBot']) {
    const poll = deferred();
    const answer = { activity: { rows: [action] }, settings: null, status: 'ok' };
    const vm = instance({ getActivity: () => poll.promise, [action]: async () => answer });
    vm.syncBlockSettings = () => {};
    const polling = vm.silentRefreshActivity();
    await vm[action]({ ua: 'x' });
    poll.resolve({ rows: ['stale'] });
    await polling;
    assert.deepEqual(vm.activity, { rows: [action] }, action);
  }
});

test('an older Refresh answer cannot overwrite a newer poll', async () => {
  const first = deferred();
  const answers = [first.promise, Promise.resolve({ rows: ['newer'] })];
  const vm = instance({ getActivity: () => answers.shift() });
  const refreshing = vm.refreshActivity();
  await vm.silentRefreshActivity();
  first.resolve({ rows: ['older'] });
  await refreshing;
  assert.deepEqual(vm.activity, { rows: ['newer'] });
});

test('a poll with nothing in its way still lands', async () => {
  const vm = instance({ getActivity: async () => ({ rows: ['fresh'] }) });
  await vm.silentRefreshActivity();
  assert.deepEqual(vm.activity, { rows: ['fresh'] });
});

test('four failed polls turn the switch off, say so, and it can be turned back on', async () => {
  const vm = instance({ getActivity: async () => { throw new Error('offline'); } });
  let started = 0;
  let stopped = 0;
  vm.startActivityPolling = () => { started++; };
  vm.stopActivityPolling = () => { stopped++; };
  for (let i = 0; i < 4; i++) await vm.silentRefreshActivity();
  assert.equal(stopped, 1);
  assert.equal(vm.live, false, 'the switch must not read on once the loop has stopped');
  assert.equal(vm.flashes.length, 1);
  assert.match(vm.flashes[0].text, /Live updates/);
  assert.equal(window.localStorage.getItem('agentimus:liveUpdates'), null, 'the owner\'s choice is kept for the next page load');

  vm.api.getActivity = async () => ({ rows: ['back'] });
  vm.setLive(true);
  assert.equal(vm.live, true);
  assert.equal(started, 1);
});

test('a poll asked for while an Ignore saves (tab back in view, mouse moved) waits for it', async () => {
  const save = deferred();
  const poll = deferred();
  const vm = instance({ getActivity: () => poll.promise, dismissAgent: () => save.promise });
  const dismissing = vm.dismissAgent({ ua: 'x' });
  const polling = vm.silentRefreshActivity();
  save.resolve({ rows: ['after ignore'] });
  await dismissing;
  poll.resolve({ rows: ['read before the ignore was saved'] });
  await polling;
  assert.deepEqual(vm.activity, { rows: ['after ignore'] });
});
