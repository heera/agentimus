/**
 * The page's REST nonce dies after a day (or when the login cookie is
 * renewed), and the admin copied it once at load. Every call after that came
 * back "Your sign-in on this page has expired. Reload the page" — even though
 * the owner was still logged in. On that one failure the helper now asks
 * WordPress for a fresh nonce (admin-ajax.php?action=rest-nonce, core since
 * 5.3) and tries the call once more. Only when that fails does it say reload.
 *
 * Run: npm run test:js
 */
import { test } from 'node:test';
import assert from 'node:assert/strict';
import { createApi } from '../../resources/admin/js/api.js';

const json = (status, body) => new Response(JSON.stringify(body), { status, headers: { 'Content-Type': 'application/json' } });
const expired = () => json(403, { code: 'rest_cookie_invalid_nonce', message: 'Cookie check failed', data: { status: 403 } });

function site({ renew }) {
  const seen = [];
  globalThis.fetch = async (url, opts = {}) => {
    const nonce = (opts.headers || {})['X-WP-Nonce'];
    seen.push({ url: String(url), nonce, method: opts.method || 'GET', body: opts.body });
    if (String(url).includes('action=rest-nonce')) return renew();
    return 'f2e5a123ab' === nonce ? json(200, { ok: true }) : expired();
  };
  return seen;
}

const boot = () => ({ restUrl: 'https://site.test/wp-json/agentimus/v1', ajaxUrl: 'https://site.test/wp-admin/admin-ajax.php', nonce: '5ca1e00000' });

test('an expired nonce is renewed and the call tried once more', async () => {
  const seen = site({ renew: () => new Response('f2e5a123ab', { status: 200 }) });
  const api = createApi(boot());
  assert.deepEqual(await api.saveSettings({ a: 1 }), { ok: true });
  assert.equal(seen.length, 3);
  assert.equal(seen[0].nonce, '5ca1e00000');
  assert.match(seen[1].url, /admin-ajax\.php\?action=rest-nonce/);
  assert.equal(seen[2].nonce, 'f2e5a123ab');
  assert.equal(seen[2].method, 'POST');
  assert.equal(seen[2].body, seen[0].body);
});

test('the fresh nonce is kept for the calls that follow', async () => {
  const seen = site({ renew: () => new Response('f2e5a123ab', { status: 200 }) });
  const api = createApi(boot());
  await api.getFindings();
  seen.length = 0;
  await api.getFindings();
  assert.equal(seen.length, 1);
  assert.equal(seen[0].nonce, 'f2e5a123ab');
});

test('logged out: WordPress answers 0, and the screen says to reload', async () => {
  const seen = site({ renew: () => new Response('0', { status: 400 }) });
  const api = createApi(boot());
  await assert.rejects(api.getFindings(), (e) => e.kind === 'nonce' && /Reload the page/.test(e.message));
  assert.equal(seen.filter((s) => !s.url.includes('rest-nonce')).length, 1, 'no retry with a nonce that was never renewed');
});

test('a renewed nonce that still fails is not retried again and again', async () => {
  let n = 0;
  const seen = site({ renew: () => new Response(`abcdef${n++}000`.slice(0, 10), { status: 200 }) });
  const api = createApi(boot());
  await assert.rejects(api.getFindings(), (e) => e.kind === 'nonce' && /Reload the page/.test(e.message));
  assert.equal(seen.length, 3);
});

test('calls failing together share one renewal', async () => {
  const seen = site({ renew: () => new Response('f2e5a123ab', { status: 200 }) });
  const api = createApi(boot());
  await Promise.all([api.getFindings(), api.getFindings(), api.getFindings()]);
  assert.equal(seen.filter((s) => s.url.includes('rest-nonce')).length, 1);
});

test('without ajaxUrl in the boot data the admin\'s own ajaxurl is used', async () => {
  const seen = site({ renew: () => new Response('f2e5a123ab', { status: 200 }) });
  const b = boot();
  delete b.ajaxUrl;
  globalThis.window = { ajaxurl: '/wp-admin/admin-ajax.php' };
  try {
    await createApi(b).getFindings();
  } finally {
    delete globalThis.window;
  }
  assert.equal(seen[1].url, '/wp-admin/admin-ajax.php?action=rest-nonce');
});
