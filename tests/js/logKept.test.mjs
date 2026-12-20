/**
 * Dashboard → AI Activity: what the card says about its own log must be true for
 * the settings in force. It said "kept for 90 days" with auto-delete off, and
 * "no IP logged" while flagged clients' addresses were being stored.
 *
 * Run: npm run test:js
 */
import { test } from 'node:test';
import assert from 'node:assert/strict';
import { recordsKept, ipsKept } from '../../resources/admin/js/logKept.js';

test('auto-delete on: the period, and the cap that can come first', () => {
  assert.equal(recordsKept({ window: 30, retention: 30, autoPrune: true, maxRows: 50000 }),
    'Records are deleted after 30 days, or sooner if the log reaches 50,000 rows.');
});

test('auto-delete off: no period is promised, however long it is set', () => {
  for (const retention of [7, 30, 90]) {
    const said = recordsKept({ window: Math.min(30, retention), retention, autoPrune: false, maxRows: 25000 });
    assert.match(said, /kept until the log reaches 25,000 rows, then the oldest are deleted\.$/);
    assert.doesNotMatch(said, /90 days|deleted after/);
  }
});

test('a log deeper than the cards says what the cards cover', () => {
  assert.equal(recordsKept({ window: 30, retention: 90, autoPrune: true, maxRows: 50000 }),
    'These cards cover the last 30 days; the Request Log shows everything kept. Records are deleted after 90 days, or sooner if the log reaches 50,000 rows.');
});

test('with the cap removed by a filter, no cap is named', () => {
  assert.equal(recordsKept({ window: 30, retention: 30, autoPrune: true, maxRows: 0 }), 'Records are deleted after 30 days.');
  assert.match(recordsKept({ window: 30, retention: 30, autoPrune: false, maxRows: 0 }), /kept until you clear the log\.$/);
});

test('"no IP addresses" only while none are stored', () => {
  assert.match(ipsKept({ storesIps: false }), /no IP addresses/);
  assert.match(ipsKept({ storesIps: true }), /only for flagged clients/);
  assert.doesNotMatch(ipsKept({ storesIps: true }), /no IP/);
});
