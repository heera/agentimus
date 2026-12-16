/**
 * Format dates the way THIS WordPress formats dates.
 *
 * The app used to print timestamps with toLocale*() — the browser's idea of a date —
 * which ignored the formats the owner chose under Settings → General. These helpers
 * render with the site's own `date_format`/`time_format` (injected into the boot
 * payload by Admin::bootstrap_data()), implementing the PHP date() tokens those
 * options are written in. Month and weekday names come from Intl in the admin
 * language (<html lang>), so a translated admin keeps translated names.
 *
 * ⭐ ONE CLOCK: the site's (Settings → General → Timezone), like every other date
 * in wp-admin, and the one the counts are kept in ({@see inc/SiteDay.php}). His
 * ruling, 12-17. A moment in time goes through formatDate/formatTime/formatStamp;
 * a day that is already a name ('2026-12-17') goes through formatDay, which must
 * never move it.
 *
 * The `utc` flag reads the UTC face instead — for a Date built to carry a wall
 * clock there, never for a real moment.
 */

const FALLBACK_DATE = 'F j, Y';
const FALLBACK_TIME = 'g:i a';

function opt(key, fallback) {
  const boot = window.AgentimusData || {};
  return typeof boot[key] === 'string' && boot[key] ? boot[key] : fallback;
}

const zoneFormats = {};

/**
 * Minutes the site is ahead of UTC at a moment. WordPress names its zone either
 * as a place ("Asia/Dhaka") or, for a plain offset, as "+06:00" — which older
 * browsers refuse as a timeZone, so that one is read by hand.
 */
function siteOffset(d) {
  const zone = opt('timezone', '');
  const plain = /^([+-])(\d{2}):(\d{2})$/.exec(zone);
  if (plain) return ('-' === plain[1] ? -1 : 1) * (Number(plain[2]) * 60 + Number(plain[3]));
  if (zone) {
    try {
      zoneFormats[zone] = zoneFormats[zone] || new Intl.DateTimeFormat('en-US', {
        timeZone: zone, hourCycle: 'h23', year: 'numeric', month: 'numeric', day: 'numeric', hour: 'numeric', minute: 'numeric', second: 'numeric',
      });
      const p = {};
      zoneFormats[zone].formatToParts(d).forEach((x) => { p[x.type] = Number(x.value); });
      const wall = Date.UTC(p.year, p.month - 1, p.day, p.hour, p.minute, p.second);
      return Math.round((wall - Math.floor(d.getTime() / 1000) * 1000) / 60000);
    } catch (e) {
      // A zone this browser does not know: its own clock is the nearest answer.
    }
  }
  return -d.getTimezoneOffset();
}

/** The same moment as a Date whose UTC face reads what the site's clock reads. */
function onSiteClock(d) {
  return new Date(d.getTime() + siteOffset(d) * 60000);
}

// One Intl formatter per token — they are expensive to construct and the
// month/weekday name shapes never change within a page load.
const intlCache = {};
function intlName(token, opts, d) {
  if (!intlCache[token]) {
    const lang = document.documentElement.lang || undefined;
    intlCache[token] = new Intl.DateTimeFormat(lang, { ...opts, timeZone: 'UTC' });
  }
  return intlCache[token].format(d);
}

const pad = (n) => (n < 10 ? '0' : '') + n;

// English ordinal suffix for `S` (as in "jS F Y"). The app's surrounding prose is
// English, so English suffixes rather than a shipped translation table.
function ordinal(j) {
  if (j % 100 >= 11 && j % 100 <= 13) return 'th';
  return ['th', 'st', 'nd', 'rd'][j % 10] || 'th';
}

// The site's timezone for `T`: the zone's short name where it has one ("GMT+6",
// "EST"), the offset itself where that is all the site chose.
function tzAbbr(d) {
  const zone = opt('timezone', '');
  if (/^[+-]/.test(zone)) return zone;
  const lang = document.documentElement.lang || undefined;
  try {
    const part = new Intl.DateTimeFormat(lang, { timeZoneName: 'short', ...(zone ? { timeZone: zone } : {}) })
      .formatToParts(d)
      .find((p) => 'timeZoneName' === p.type);
    return part ? part.value : '';
  } catch (e) {
    return zone;
  }
}

/**
 * The PHP date() tokens a Settings → General format can realistically hold.
 * Unknown letters pass through as literals, `\x` escapes exactly like PHP.
 */
function tokens(moment, utc) {
  const d = utc ? moment : onSiteClock(moment);
  const Y = d.getUTCFullYear();
  const n = d.getUTCMonth() + 1;
  const j = d.getUTCDate();
  const w = d.getUTCDay();
  const G = d.getUTCHours();
  const i = d.getUTCMinutes();
  const s = d.getUTCSeconds();
  const g = G % 12 || 12;
  return {
    d: pad(j),
    j: String(j),
    S: ordinal(j),
    D: intlName('D', { weekday: 'short' }, d),
    l: intlName('l', { weekday: 'long' }, d),
    N: String(0 === w ? 7 : w),
    w: String(w),
    F: intlName('F', { month: 'long' }, d),
    M: intlName('M', { month: 'short' }, d),
    m: pad(n),
    n: String(n),
    Y: String(Y),
    y: String(Y).slice(-2),
    a: G < 12 ? 'am' : 'pm',
    A: G < 12 ? 'AM' : 'PM',
    g: String(g),
    h: pad(g),
    G: String(G),
    H: pad(G),
    i: pad(i),
    s: pad(s),
    T: utc ? 'UTC' : tzAbbr(moment),
    U: String(Math.floor(moment.getTime() / 1000)),
  };
}

function run(fmt, d, utc) {
  if (!(d instanceof Date) || Number.isNaN(d.getTime())) return '';
  const t = tokens(d, utc);
  let out = '';
  for (let k = 0; k < fmt.length; k++) {
    const c = fmt.charAt(k);
    if ('\\' === c) {
      k += 1;
      out += k < fmt.length ? fmt.charAt(k) : '';
    } else {
      out += Object.prototype.hasOwnProperty.call(t, c) ? t[c] : c;
    }
  }
  return out;
}

/** The site's date format (Settings → General → "Date Format"). */
export function formatDate(d, utc = false) {
  return run(opt('dateFormat', FALLBACK_DATE), d, utc);
}

/** A day by name ('2026-12-17'), in the site's date format. Never shifted: it is a day, not a moment. */
export function formatDay(day) {
  return day ? formatDate(new Date(`${day}T00:00:00Z`), true) : '';
}

/** The site's day of a moment stored as GMT text ('2026-12-16 19:00:00'), in the site's date format. */
export function formatGmt(text) {
  return text ? formatDate(new Date(`${String(text).replace(' ', 'T')}Z`)) : '';
}

/** The day it is on the site now, 'YYYY-MM-DD'. Asked fresh each time: a tab can stay open past midnight. */
export function siteToday(now = new Date()) {
  return onSiteClock(now).toISOString().slice(0, 10);
}

/** The site's time format (Settings → General → "Time Format"). */
export function formatTime(d, utc = false) {
  return run(opt('timeFormat', FALLBACK_TIME), d, utc);
}

/** A time of day to the second, for rows that sit seconds apart. On the site's clock, in the reader's own style. */
export function siteClock(d) {
  return onSiteClock(d).toLocaleTimeString([], { hour: 'numeric', minute: '2-digit', second: '2-digit', timeZone: 'UTC' });
}

/** Date and time together, joined the way core's list tables join them. */
export function formatStamp(d, utc = false) {
  const date = formatDate(d, utc);
  const time = formatTime(d, utc);
  return date && time ? `${date} ${time}` : date || time;
}

/**
 * The app's short relative age — "just now" / "5m ago" / "3h ago" / "2d ago".
 * The one wording used across the data panels (Request Log, Edge/Bing/Google
 * "updated Nm ago", the review feed). Takes epoch MILLISECONDS already
 * normalised by the caller: an ISO string via `new Date(iso).getTime()`, a
 * Unix-seconds stamp via `Number(ts) * 1000`. Empty for a missing or
 * unparseable time (NaN or 0), and "just now" for anything in the future.
 *
 * "just now" covers a rounded age under one minute — so an item 30–59s old
 * reads "1m ago" (the minute-first rounding four of the six former copies
 * used). From one minute up, every former copy was already byte-identical.
 */
export function relTimeShort(ms) {
  if (!ms) return '';
  // Rounded DOWN, as a clock is read: 46 hours is "1d ago", never "2d" —
  // rounding up named a day before the date beside it (his catch, 12-14).
  const m = Math.floor((Date.now() - ms) / 60000);
  if (m < 1) return 'just now';
  if (m < 60) return `${m}m ago`;
  const h = Math.floor(m / 60);
  if (h < 24) return `${h}h ago`;
  return `${Math.floor(h / 24)}d ago`;
}

/**
 * Why a day-scoped card can name a date the reader's own clock has left — or
 * '' when the two agree and there is nothing to explain.
 *
 * Days are the site's days. An owner whose site is on their own timezone never
 * sees this; it speaks for the one who is travelling, and for the many sites
 * still on WordPress's default of UTC.
 *
 * @param {string} today The day it is on the site, 'YYYY-MM-DD'.
 * @param {Date}   now   The moment to compare at.
 * @returns {string}
 */
export function siteDayNote(today, now = new Date()) {
  if (!today) return '';
  const here = `${now.getFullYear()}-${String(now.getMonth() + 1).padStart(2, '0')}-${String(now.getDate()).padStart(2, '0')}`;
  if (here === today) return '';
  return `Days here follow your site’s timezone (Settings → General). Your own clock is on ${formatDay(here)}.`;
}
