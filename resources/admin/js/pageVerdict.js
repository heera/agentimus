/**
 * Page Insight's opening sentence, from the payload alone.
 *
 * ⭐ PURE, so the wording can be tested without a screen. ⛔ It only repeats
 * what the payload already says: a number is the payload's number, and a
 * thing nobody measured is left out instead of shown as a zero.
 */

const plural = (n, one, many) => `${Number(n).toLocaleString()} ${1 === Number(n) ? one : many}`;

/** Things wrong out on the internet. A suggestion or a note is not an issue. */
export function issues(data) {
  return ((data && data.advice) || []).filter((a) => 'bad' === a.tone || 'warn' === a.tone);
}

/** How the page is written: offered, never a verdict. */
export function suggestions(data) {
  return ((data && data.advice) || []).filter((a) => 'tip' === a.tone);
}

/** The best position any engine reports for this page, or null. */
export function bestRank(data) {
  const ranks = ((data && data.ranking) || []).filter((r) => r.impressions > 0);
  if (!ranks.length) return null;
  return ranks.reduce((a, b) => (b.position < a.position ? b : a));
}

/**
 * The report's opening sentence: where the page stands.
 *
 * @returns {{tone:'ok'|'warn'|'bad'|'info', text:string}}
 */
export function pageVerdict(data) {
  if (!data || !data.post) return { tone: 'info', text: '' };
  if (!data.post.public) {
    return { tone: 'info', text: 'This page is not public, so no AI assistant or search engine can read it yet.' };
  }
  const bits = [];
  const g = (data.google || {});
  if (g.connected && g.row) {
    bits.push('pass' === g.row.verdict || g.row.healedAt ? 'Google has it' : 'Google is not showing it');
  }
  const rank = bestRank(data);
  if (rank) bits.push(`it ranks around position ${rank.position} on ${rank.engine}`);

  const t = data.traffic || {};
  if (t.recording) {
    const days = t.window || 30;
    const bots = (t.bots && t.bots.total) || 0;
    const ai = (t.ai && t.ai.total) || 0;
    bits.push(bots ? `AI bots read it ${plural(bots, 'time', 'times')} in ${days} days` : `no AI bot has read it in ${days} days`);
    bits.push(ai ? `AI assistants sent ${plural(ai, 'reader', 'readers')}` : 'AI assistants sent no one');
  }
  const c = data.citations || {};
  if (c.tracked && c.answers) bits.push(`${plural(c.answers, 'AI answer', 'AI answers')} cited it`);

  const found = issues(data);
  bits.push(found.length ? `${plural(found.length, 'issue', 'issues')} to fix` : 'no issues found');

  const tone = found.some((a) => 'bad' === a.tone) ? 'bad' : found.length ? 'warn' : 'ok';
  const text = bits.join(', ');
  return { tone, text: `${text.charAt(0).toUpperCase()}${text.slice(1)}.` };
}
