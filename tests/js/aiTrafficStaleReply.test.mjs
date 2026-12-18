/**
 * AI Traffic: change the filter twice quickly and two reports are in flight.
 * If the first (older) one answers last, it overwrote the newer filter's
 * result — the screen showed numbers for a question nobody was asking. The
 * same for the Sales card. Each read now takes a ticket; only the newest
 * may paint.
 *
 * Runs AiTrafficPanel.vue's own methods against a fake `this`.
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
const componentDir = resolve(here, '../../resources/admin/components');

async function loadPanel() {
  const { descriptor } = parse(readFileSync(resolve(componentDir, 'AiTrafficPanel.vue'), 'utf8'), { filename: 'AiTrafficPanel.vue' });
  const script = rewriteDefault(descriptor.script.content, '__component')
    .replace(/import (\w+) from '\.\/(\w+)\.vue';/g, 'const $1 = {};')
    .replace(/import \{ uaTip \} from '[^']+';/, 'const uaTip = {};')
    .replace(/from '(\.\.\/[^']+)'/g, (_, rel) => `from '${pathToFileURL(resolve(componentDir, rel)).href}'`);
  const dir = resolve(here, '../../node_modules/.cache/agentimus-tests');
  mkdirSync(dir, { recursive: true });
  const file = resolve(dir, `AiTrafficPanel.stale.${process.pid}.mjs`);
  writeFileSync(file, `${script}\nexport default __component;\n`);
  return (await import(pathToFileURL(file).href)).default;
}

const Panel = await loadPanel();

function deferred() {
  let resolve;
  const promise = new Promise((r) => { resolve = r; });
  return { promise, resolve };
}

function instance(api) {
  const vm = { api, applied: {}, filters: {}, sources: ['x'], report: null, sales: null, loading: false, error: '', stale: false, dayCache: {}, selectedDay: -1 };
  for (const [name, fn] of Object.entries(Panel.methods)) vm[name] = fn.bind(vm);
  return vm;
}

const report = (tag) => ({ tag, range: { from: `${tag}-from`, to: `${tag}-to` } });

test('an older report answering last does not overwrite the newer filter', async () => {
  const older = deferred();
  const newer = deferred();
  const queue = [older.promise, newer.promise];
  const vm = instance({ getAiTraffic: () => queue.shift(), getAiSales: async (r) => ({ for: r.from }) });
  const first = vm.load();
  const second = vm.load();
  newer.resolve(report('newer'));
  await second;
  assert.equal(vm.report.tag, 'newer');
  older.resolve(report('older'));
  await first;
  assert.equal(vm.report.tag, 'newer');
  assert.equal(vm.filters.from, 'newer-from');
  assert.equal(vm.loading, false);
  await new Promise((r) => setTimeout(r));
  assert.deepEqual(vm.sales, { for: 'newer-from' });
});

test('the older report still loading does not end the newer one\'s spinner', async () => {
  const older = deferred();
  const newer = deferred();
  const queue = [older.promise, newer.promise];
  const vm = instance({ getAiTraffic: () => queue.shift() });
  const first = vm.load();
  vm.load();
  older.resolve(report('older'));
  await first;
  assert.equal(vm.loading, true);
  newer.resolve(report('newer'));
});

test('an older failure does not paint an error over the newer report', async () => {
  let failOld;
  const queue = [new Promise((_, r) => { failOld = r; }), Promise.resolve(report('newer'))];
  const vm = instance({ getAiTraffic: () => queue.shift() });
  const first = vm.load();
  await vm.load();
  failOld(new Error('timeout'));
  await first;
  assert.equal(vm.error, '');
  assert.equal(vm.report.tag, 'newer');
});

test('an older Sales answer does not overwrite the newer range', async () => {
  const older = deferred();
  const queue = [older.promise, Promise.resolve({ for: 'newer' })];
  const vm = instance({ getAiSales: () => queue.shift() });
  const first = vm.loadSales({ from: 'a', to: 'b' });
  await vm.loadSales({ from: 'c', to: 'd' });
  older.resolve({ for: 'older' });
  await first;
  assert.deepEqual(vm.sales, { for: 'newer' });
});
