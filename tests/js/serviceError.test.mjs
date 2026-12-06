/**
 * A connected service's raw failure, said once in plain words (12-06 review:
 * Bing showed "Connected", "ERROR!!! InvalidApiKey" and "No numbers yet" at once).
 */
import { test } from 'node:test';
import assert from 'node:assert/strict';
import { serviceProblem } from '../../resources/admin/js/plainError.js';

test('a refused key is said as a refused key', () => {
  for (const raw of ['ERROR!!! InvalidApiKey', 'Authentication failed (status: 400)', 'HTTP 401 Unauthorized', 'invalid_grant', "That doesn't parse as JSON. Paste the whole key file, exactly as downloaded."]) {
    const p = serviceProblem('Bing', raw);
    assert.equal(p.key, true, raw);
    assert.equal(p.text, 'Bing isn’t accepting your key.', raw);
    assert.equal(p.raw, raw);
  }
});

test('anything else is a missed update, not a key problem', () => {
  const p = serviceProblem('Google', 'cURL error 28: Operation timed out');
  assert.equal(p.key, false);
  assert.equal(p.text, 'Google didn’t answer the last update.');
});

test('no error, no problem', () => {
  assert.equal(serviceProblem('Bing', ''), null);
});
