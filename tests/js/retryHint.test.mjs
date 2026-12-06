/**
 * A panel's load error: the advice is added once, never twice.
 * Found 2026-12-06: "…Reload to try again… — try Refresh, and if it persists,
 * reload the page." on the Agent Access screen.
 */
import { test } from 'node:test';
import assert from 'node:assert/strict';
import { withRetryHint } from '../../resources/admin/js/plainError.js';

test('a message that already says what to do gets no second advice', () => {
  const m = 'Your site hit a PHP error while answering (HTTP 500) — often another plugin failing. Reload to try again.';
  assert.equal(withRetryHint(m), m);
});

test('a bare message gets the advice', () => {
  assert.equal(withRetryHint('That content is not available.'), 'That content is not available. — try Refresh, and if it persists, reload the page.');
});

test('no message, no advice', () => {
  assert.equal(withRetryHint(''), '');
});
