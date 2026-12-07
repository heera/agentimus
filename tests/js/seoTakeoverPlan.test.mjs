/**
 * What "Let Agentimus handle SEO" will and won't do, row by row (his ask,
 * 12-08): every row says yes or no, and a no says why. A row also follows
 * Agentimus's own switches — with the SEO plugin's copy muted, a switch that
 * is off here means the page has NONE of that tag.
 *
 * Run: npm run test:js
 */
import { test } from 'node:test';
import assert from 'node:assert/strict';
import { takeoverPlan } from '../../resources/admin/js/seoTakeoverPlan.js';

const on = {
  enable_seo_titles: true,
  enable_ai_description: true,
  ai_description_meta_tag: true,
  enable_social_cards: true,
  enable_canonicals: true,
  enable_schema: true,
};
const byKey = (rows) => Object.fromEntries(rows.map((r) => [r.key, r]));

test('with every switch on, the five tags are Agentimus’s and the sitemap is not', () => {
  const rows = byKey(takeoverPlan('Yoast SEO', on));
  for (const k of ['titles', 'description', 'cards', 'canonical', 'schema']) {
    assert.equal(rows[k].status, 'yes', k);
  }
  assert.equal(rows.sitemap.status, 'no');
  assert.match(rows.sitemap.note, /Yoast SEO/);
});

test('every no and every warning carries a reason', () => {
  const rows = takeoverPlan('Rank Math', { ...on, enable_social_cards: false, enable_schema: false });
  for (const r of rows.filter((x) => x.status !== 'yes')) {
    assert.ok(r.note && r.note.length > 10, r.key);
  }
});

test('a switched-off Agentimus feature means the page would have none', () => {
  const rows = byKey(takeoverPlan('Yoast SEO', { ...on, enable_social_cards: false }));
  assert.equal(rows.cards.status, 'warn');
  assert.match(rows.cards.note, /no share cards/i);
});

test('the description needs both the AI description and its meta tag', () => {
  assert.equal(byKey(takeoverPlan('Yoast SEO', { ...on, ai_description_meta_tag: false })).description.status, 'warn');
  assert.equal(byKey(takeoverPlan('Yoast SEO', { ...on, enable_ai_description: false })).description.status, 'warn');
});

test('titles always print: without the SEO title field they are the post titles', () => {
  const t = byKey(takeoverPlan('Yoast SEO', { ...on, enable_seo_titles: false })).titles;
  assert.equal(t.status, 'yes');
  assert.match(t.note, /post title/i);
});

test('canonical links stay on single pages when the archive switch is off', () => {
  const c = byKey(takeoverPlan('Yoast SEO', { ...on, enable_canonicals: false })).canonical;
  assert.equal(c.status, 'warn');
  assert.match(c.note, /single/i);
});

import { takeoverApproved } from '../../resources/admin/js/seoTakeoverPlan.js';

test('the switch counts as on only for the suites the owner said yes beside', () => {
  const seo = { active_ids: ['rankmath'] };
  assert.equal(takeoverApproved(seo, { seo_takeover: true, seo_takeover_for: 'yoast' }), false);
  assert.equal(takeoverApproved(seo, { seo_takeover: true, seo_takeover_for: 'rankmath' }), true);
  assert.equal(takeoverApproved(seo, { seo_takeover: false, seo_takeover_for: 'rankmath' }), false);
  assert.equal(takeoverApproved({ active_ids: [] }, { seo_takeover: true, seo_takeover_for: 'yoast' }), false);
});
