/**
 * Page Insight's opening sentence: where the page stands, from the payload.
 *
 * Run: npm run test:js
 */
import { test } from 'node:test';
import assert from 'node:assert/strict';
import { pageVerdict, issues, suggestions, bestRank } from '../../resources/admin/js/pageVerdict.js';

const page = (over = {}) => ({
  post: { public: true },
  traffic: { recording: true, window: 30, bots: { total: 4 }, ai: { total: 0 } },
  google: { connected: true, row: { verdict: 'pass', healedAt: 0 } },
  ranking: [],
  citations: { tracked: false, answers: 0 },
  advice: [],
  ...over,
});

test('a healthy page is described in one sentence', () => {
  const v = pageVerdict(page());
  assert.equal(v.tone, 'ok');
  assert.equal(v.text, 'Google has it, AI bots read it 4 times in 30 days, AI assistants sent no one, no issues found.');
});

test('the best rank any engine reports is named with its engine', () => {
  const data = page({ ranking: [
    { engine: 'Google', position: 12.4, impressions: 90 },
    { engine: 'Bing', position: 4.1, impressions: 30 },
  ] });
  assert.equal(bestRank(data).engine, 'Bing');
  assert.match(pageVerdict(data).text, /it ranks around position 4\.1 on Bing/);
});

test('a page nobody ranks says nothing about rank', () => {
  assert.equal(bestRank(page()), null);
  assert.doesNotMatch(pageVerdict(page()).text, /ranks/);
});

test('a content suggestion is not an issue', () => {
  const data = page({ advice: [{ id: 'check-alt', tone: 'tip' }, { id: 'description', tone: 'tip' }] });
  assert.equal(issues(data).length, 0);
  assert.equal(suggestions(data).length, 2);
  assert.equal(pageVerdict(data).tone, 'ok');
  assert.match(pageVerdict(data).text, /no issues found\.$/);
});

test('a page Google drops reads as bad and counts its issues', () => {
  const v = pageVerdict(page({
    google: { connected: true, row: { verdict: 'neutral', healedAt: 0 } },
    advice: [{ id: 'google-not-indexed', tone: 'bad' }, { id: 'coverage', tone: 'warn' }, { id: 'check-alt', tone: 'tip' }],
  }));
  assert.equal(v.tone, 'bad');
  assert.match(v.text, /^Google is not showing it, .*, 2 issues to fix\.$/);
});

test('AI answers that cited the page are counted', () => {
  assert.match(pageVerdict(page({ citations: { tracked: true, answers: 3 } })).text, /3 AI answers cited it/);
});

test('a page that is not public says only that', () => {
  const v = pageVerdict(page({ post: { public: false } }));
  assert.equal(v.tone, 'info');
  assert.doesNotMatch(v.text, /Google has it/);
});

test('what was not measured is left out, not reported as zero', () => {
  const v = pageVerdict(page({ google: { connected: false, row: null }, traffic: { recording: false } }));
  assert.equal(v.text, 'No issues found.');
});
