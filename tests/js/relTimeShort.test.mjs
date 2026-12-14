/**
 * "Ago" never claims more time than has passed. Found 2026-12-14: a read at
 * 1:30 am yesterday, hovered just before midnight (46 hours), said "2d ago".
 */
import { test } from 'node:test';
import assert from 'node:assert/strict';
import { relTimeShort } from '../../resources/admin/js/wpDate.js';

const H = 3600 * 1000;

test('46 hours is one day, not two', () => {
  assert.equal(relTimeShort(Date.now() - 46 * H), '1d ago');
});

test('90 minutes is one hour, not two', () => {
  assert.equal(relTimeShort(Date.now() - 90 * 60 * 1000), '1h ago');
});

test('23 hours 40 minutes is still hours', () => {
  assert.equal(relTimeShort(Date.now() - (23 * H + 40 * 60 * 1000)), '23h ago');
});

test('exactly two days is two days', () => {
  assert.equal(relTimeShort(Date.now() - 48 * H), '2d ago');
});
