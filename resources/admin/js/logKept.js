/**
 * The AI Activity card's sentences about its own log: how long records last, and
 * whether any IP address is kept. Each follows the owner's settings.
 */
const num = (v) => Number(v).toLocaleString('en-US');

/**
 * @param {{window?: number, retention?: number, autoPrune?: boolean, maxRows?: number}|null} d The activity payload.
 * @returns {string} What is kept and what deletes it.
 */
export function recordsKept(d) {
  const { window: shown = 30, autoPrune = true, maxRows = 50000 } = d || {};
  const retention = (d && d.retention) || shown;
  // ⛔ The switch first: with auto-delete off the period deletes nothing, however
  // long it is. maxRows is 0 when a filter has removed the cap.
  let kept;
  if (false === autoPrune) {
    kept = maxRows > 0
      ? `Records are kept until the log reaches ${num(maxRows)} rows, then the oldest are deleted.`
      : 'Records are kept until you clear the log.';
  } else {
    kept = `Records are deleted after ${retention} days${maxRows > 0 ? `, or sooner if the log reaches ${num(maxRows)} rows` : ''}.`;
  }
  // The log can go back further than these cards do.
  return false === autoPrune || retention > shown
    ? `These cards cover the last ${shown} days; the Request Log shows everything kept. ${kept}`
    : kept;
}

/**
 * @param {{storesIps?: boolean}|null} d The activity payload.
 * @returns {string} Where the log lives, and whether it holds an address.
 */
export function ipsKept(d) {
  return d && d.storesIps
    ? 'Stored only on your site. IP addresses are kept only for flagged clients.'
    : 'Stored only on your site, with no IP addresses.';
}
