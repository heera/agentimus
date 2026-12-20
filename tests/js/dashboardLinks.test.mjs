/**
 * Dashboard numbers that can be clicked: each opens a list that counts the same
 * thing, a zero opens nothing, and every place a row names really exists.
 *
 * Run: npm run test:js
 */
import { test } from 'node:test';
import assert from 'node:assert/strict';
import { readFileSync, readdirSync } from 'node:fs';
import { dirname, resolve } from 'node:path';
import { fileURLToPath } from 'node:url';
import { readsLink, clientLink, visitorsLink, systemLinks } from '../../resources/admin/js/dashboardLinks.js';

const components = resolve(dirname(fileURLToPath(import.meta.url)), '../../resources/admin/components');
const day = { from: '2026-12-20', to: '2026-12-20', words: 'Requests answered today' };

test('a read count opens the same days, served requests only, and says so', () => {
  const { tab, log } = readsLink(212, day);
  assert.equal(tab, 'log');
  assert.deepEqual([log.from, log.to, log.verdict], ['2026-12-20', '2026-12-20', 'served']);
  assert.match(log.note, /^Requests answered today\. Refused requests are left out/);
});

test('a zero, or a day not known yet, is not a link', () => {
  assert.equal(readsLink(0, day), null);
  assert.equal(readsLink(5, { ...day, from: '' }), null);
  assert.equal(visitorsLink(0, '2026-12-20'), null);
  assert.equal(clientLink(''), null);
});

test('readers AI sent today open that day on Visitors', () => {
  assert.deepEqual(visitorsLink(3, '2026-12-20').ai, { from: '2026-12-20', to: '2026-12-20' });
});

test('a problem opens the setting that fixes it', () => {
  const links = systemLinks({ signals: { sitemapCovered: false }, search: { googleOn: true, bingOn: false, unknownHosts: null } });
  assert.equal(links.cloudflare.anchor, 'ar-sec-cloudflare');
  assert.equal(links.securityTxt.anchor, 'ar-sec-security');
  assert.equal(links.sitemap.anchor, 'ar-feat-enable_sitemap');
  assert.equal(links.engines.anchor, 'ar-sec-bing');
  assert.equal(links.unknown.anchor, 'ar-feat-log_unknown_referrers');
  assert.equal(systemLinks({ signals: { sitemapCovered: true } }).sitemap, null);
});

test('every place a row lands on is drawn somewhere', () => {
  const drawn = readdirSync(components).filter((f) => f.endsWith('.vue')).map((f) => readFileSync(resolve(components, f), 'utf8')).join('\n');
  for (const search of [{ googleOn: true, unknownHosts: 2 }, { googleOn: false, unknownHosts: null }]) {
    for (const [row, to] of Object.entries(systemLinks({ signals: { sitemapCovered: false }, search }))) {
      if (!to) continue;
      // Feature switches build their id from the setting's key.
      const key = to.anchor.replace('ar-feat-', '');
      assert.ok(drawn.includes(`id="${to.anchor}"`) || (key !== to.anchor && drawn.includes(`key: '${key}'`)), `${row} lands on #${to.anchor}, which nothing draws`);
    }
  }
});
