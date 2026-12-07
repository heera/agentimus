/**
 * Settings → About You: saving the profile, Services or Projects must say so
 * with the same "Settings saved." notice every other settings save shows. The
 * small "Saved ✓" beside each button was easy to miss (his catch, 12-08).
 *
 * Runs App.vue's real save methods against a stub API. Child components are
 * stubbed; only the script is loaded.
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
    .replace(/import (\w+) from '\.\/[^']+\.vue';/g, 'const $1 = { render() { return null; } };')
    // Browser-only helpers that touch the page when loaded.
    .replace(/import \{ tipGuard \} from '[^']+';/, 'const tipGuard = {};')
    .replace(/import \{ setTheme, resolvedTheme \} from '[^']+';/, 'const setTheme = () => {}; const resolvedTheme = () => "light";')
    .replace(/from '(\.\/[^']+)'/g, (_, rel) => `from '${pathToFileURL(resolve(adminDir, rel)).href}'`);
  const dir = resolve(here, '../../node_modules/.cache/agentimus-tests');
  mkdirSync(dir, { recursive: true });
  const file = resolve(dir, `App.${process.pid}.mjs`);
  writeFileSync(file, `${script}\nexport default __component;\n`);
  return (await import(pathToFileURL(file).href)).default;
}

// A stand-in for the mounted App: its methods, the state a save touches, and
// a flash() that records what the owner would see.
function fakeApp(App, identity) {
  const settings = { identity };
  const saved = { identity: { ...identity, services: [], projects: [] } };
  const app = {
    profileSaving: false, profileSaved: false,
    servicesSaving: false, servicesSaved: false,
    projectsSaving: false, projectsSaved: false,
    readiness: null,
    settings,
    savedSnapshot: JSON.stringify(saved),
    profileDirty: true,
    flashes: [],
    flash(kind, text) { this.flashes.push([kind, text]); },
    silentRefreshFindings() {},
    api: { saveSettings: async (payload) => ({ settings: payload }) },
  };
  for (const [name, fn] of Object.entries(App.methods)) {
    if (!(name in app) || name === 'saveProfile' || name === 'saveServices' || name === 'saveProjects') app[name] = fn;
  }
  app.identityListDirty = App.methods.identityListDirty;
  app.saveIdentityList = App.methods.saveIdentityList;
  return app;
}

const identity = () => ({
  entity_type: 'Person', name: 'Ann', role: '', about: '', not_description: '', audience: '', contact_email: '',
  services: [{ name: 'Audits', description: '', url: '' }],
  projects: [{ name: 'Tool', description: '', url: '', repo: '', download: '', version: '1.0' }],
});

for (const [label, method] of [['profile', 'saveProfile'], ['Services', 'saveServices'], ['Projects', 'saveProjects']]) {
  test(`saving ${label} on About You shows "Settings saved."`, async () => {
    const App = await loadApp();
    const app = fakeApp(App, identity());
    await app[method]();
    assert.deepEqual(app.flashes, [['success', 'Settings saved.']]);
  });
}

test('a failed About You save shows the error, not "Settings saved."', async () => {
  const App = await loadApp();
  const app = fakeApp(App, identity());
  app.api.saveSettings = async () => { throw new Error('Could not save.'); };
  await app.saveServices();
  assert.deepEqual(app.flashes, [['error', 'Could not save.']]);
});
