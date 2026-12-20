/**
 * A CSS rule aimed at a Settings tab by name must name a tab that exists. The
 * Disconnect buttons sat on the right until a redesign renamed "sources" to "reports";
 * the rules stayed behind, matched nothing, and nothing said so.
 *
 * Run: npm run test:js
 */
import { test } from 'node:test';
import assert from 'node:assert/strict';
import { readFileSync, readdirSync } from 'node:fs';
import { dirname, resolve } from 'node:path';
import { fileURLToPath } from 'node:url';

const admin = resolve(dirname(fileURLToPath(import.meta.url)), '../../resources/admin');
const names = (text) => new Set([...text.matchAll(/data-group="([\w-]+)"/g)].map((m) => m[1]));

test('every tab the stylesheets name is a tab Settings draws', () => {
  const drawn = names(readFileSync(resolve(admin, 'components/SettingsForm.vue'), 'utf8'));
  assert.ok(drawn.size > 1);
  for (const file of readdirSync(resolve(admin, 'css'))) {
    for (const name of names(readFileSync(resolve(admin, 'css', file), 'utf8'))) {
      assert.ok(drawn.has(name), `${file} styles the tab "${name}", which does not exist`);
    }
  }
});
