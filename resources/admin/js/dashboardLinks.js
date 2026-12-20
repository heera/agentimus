/**
 * Where a Dashboard number goes when it is clicked. Two rules: a zero is not a
 * link (an empty list reads as a broken screen), and a number links only to a
 * list that counts the same thing. `note` is the sentence the Request Log
 * opens with, so the reader knows what they are looking at.
 */

/**
 * Requests that were answered, over some days: what every read count on the
 * Dashboard holds. The log also lists refused ones, hence `served`.
 *
 * @param {number} count The number on screen.
 * @param {{from: string, to: string, words: string, only?: object}} span Days, how to say them, and any narrower filter.
 * @returns {object|null} A goTo() address, or null.
 */
export function readsLink(count, { from, to, words, only = {} }) {
  if (!(count > 0) || !from || !to) return null;
  return {
    tab: 'log',
    log: { ...only, verdict: 'served', from, to, note: `${words}. Refused requests are left out, so this matches the Dashboard’s count.` },
  };
}

/** Everything the log holds from one client. No number is promised, so nothing is left out. */
export function clientLink(agent) {
  return agent ? { tab: 'log', log: { agent, note: `Every request the log holds from ${agent}.` } } : null;
}

/** Readers AI sent on one day: the Visitors card that lists who sent them. */
export function visitorsLink(count, day) {
  return count > 0 && day ? { tab: 'visitors', anchor: 'ar-ai-sources', ai: { from: day, to: day } } : null;
}

const setting = (anchor) => ({ tab: 'settings', anchor });

/**
 * The rows of What Your Site Runs. A row links to the one place that changes or
 * explains it; a row with no such place is left out and stays plain text.
 *
 * @param {{signals?: object, search?: object}} s The card's own payload.
 * @returns {Object<string, object|null>} Row name → goTo() address.
 */
export function systemLinks({ signals, search } = {}) {
  const se = search || {};
  return {
    mcp: { tab: 'connections', anchor: 'ar-sec-mcp' },
    webmcp: { tab: 'connections', anchor: 'ar-sec-webmcp' },
    securityTxt: setting('ar-sec-security'),
    indexnow: setting('ar-feat-indexnow_enabled'),
    // Covered needs nothing done, and its two halves live on two tabs.
    sitemap: signals && !signals.sitemapCovered ? setting('ar-feat-enable_sitemap') : null,
    digest: setting('ar-sec-digest'),
    cloudflare: setting('ar-sec-cloudflare'),
    // The engine still to connect, when there is one.
    engines: setting(se.googleOn && !se.bingOn ? 'ar-sec-bing' : 'ar-sec-google'),
    indexWatch: se.googleOn ? { tab: 'visibility', view: 'aisearch', anchor: 'ar-google-index' } : null,
    unknown: null === se.unknownHosts || undefined === se.unknownHosts
      ? setting('ar-feat-log_unknown_referrers')
      : { tab: 'visitors', anchor: 'ar-ai-unknown' },
    worklist: { tab: 'findings', anchor: 'ar-work' },
  };
}
