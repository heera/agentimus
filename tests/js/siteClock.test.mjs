/**
 * Every time and day the app prints is on the site's clock (Settings →
 * General → Timezone), not the browser's and not UTC — his ruling, 12-17.
 *
 * TZ is pinned away from every zone used here, so a helper that reads the
 * browser's clock cannot pass by luck.
 *
 * Run: npm run test:js
 */
import { test } from 'node:test';
import assert from 'node:assert/strict';

process.env.TZ = 'Pacific/Honolulu';
globalThis.document = { documentElement: { lang: 'en-US' } };
const boot = { dateFormat: 'Y-m-d', timeFormat: 'H:i', timezone: '+06:00', today: '2026-12-17' };
globalThis.window = { AgentimusData: boot };

const { formatDate, formatDay, formatStamp, formatTime, siteToday, siteDayNote } = await import('../../resources/admin/js/wpDate.js');

const at = (iso) => new Date(iso);

test('a plain offset, the way WordPress names one', () => {
  boot.timezone = '+06:00';
  assert.equal(formatStamp(at('2026-12-16T22:55:00Z')), '2026-12-17 04:55');
  boot.timezone = '-09:30';
  assert.equal(formatStamp(at('2026-12-16T22:55:00Z')), '2026-12-16 13:25');
});

test('a named zone keeps its own daylight saving', () => {
  boot.timezone = 'America/New_York';
  assert.equal(formatTime(at('2026-07-01T12:00:00Z')), '08:00');
  assert.equal(formatTime(at('2026-12-01T12:00:00Z')), '07:00');
  assert.equal(formatDate(at('2026-12-01T04:59:00Z')), '2026-11-30');
});

test('a named day prints as itself in every zone', () => {
  for (const zone of ['+06:00', '-11:00', 'America/New_York', 'UTC']) {
    boot.timezone = zone;
    assert.equal(formatDay('2026-12-17'), '2026-12-17');
  }
  assert.equal(formatDay(''), '');
});

test('the site’s today is its own, and the note speaks only when the reader’s clock differs', () => {
  const now = at('2026-12-16T22:55:00Z');
  boot.timezone = '+06:00';
  assert.equal(siteToday(now), '2026-12-17');
  boot.timezone = 'UTC';
  assert.equal(siteToday(now), '2026-12-16');

  // The reader sits in Honolulu, where it is still the 16th.
  assert.equal(siteDayNote('2026-12-16', now), '');
  assert.match(siteDayNote('2026-12-17', now), /your site’s timezone/);
  assert.doesNotMatch(siteDayNote('2026-12-17', now), /UTC/);
});
