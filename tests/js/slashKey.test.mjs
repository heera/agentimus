/**
 * "/" opens the search box — except while typing in a field.
 *
 * Live check on heera.it, 12-06: opening a switch from the search box puts
 * focus on that switch, and "/" then did nothing — a switch was treated as a
 * text field. A checkbox, radio or button takes no typed text, so "/" must
 * still open the box from there.
 *
 * Run: npm run test:js
 */
import { test } from 'node:test';
import assert from 'node:assert/strict';
import { opensSearch } from '../../resources/admin/js/slashKey.js';

const key = (target, extra = {}) => ({ key: '/', target, ...extra });
const input = (type) => ({ tagName: 'INPUT', type });

test('opens from the page', () => {
  assert.equal(opensSearch(key({ tagName: 'DIV' })), true);
});

test('never while typing text', () => {
  for (const t of ['text', 'search', 'url', 'email', 'number', 'password', '']) {
    assert.equal(opensSearch(key(input(t))), false, `input type "${t}"`);
  }
  assert.equal(opensSearch(key({ tagName: 'TEXTAREA' })), false);
  assert.equal(opensSearch(key({ tagName: 'SELECT' })), false);
  assert.equal(opensSearch(key({ tagName: 'DIV', isContentEditable: true })), false);
});

test('opens from a switch, a choice or a button — they take no typed text', () => {
  for (const t of ['checkbox', 'radio', 'button', 'submit', 'range', 'color']) {
    assert.equal(opensSearch(key(input(t))), true, `input type "${t}"`);
  }
  assert.equal(opensSearch(key({ tagName: 'BUTTON' })), true);
});

test('not with a modifier, and not for other keys', () => {
  assert.equal(opensSearch(key({ tagName: 'DIV' }, { metaKey: true })), false);
  assert.equal(opensSearch({ key: 'k', target: { tagName: 'DIV' } }), false);
});
