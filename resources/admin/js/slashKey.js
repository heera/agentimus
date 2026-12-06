/**
 * Whether a key press should open the Agentimus search box: "/" alone, and
 * never while the person is typing into a field.
 */
export function opensSearch(e) {
  if (!e || '/' !== e.key || e.metaKey || e.ctrlKey || e.altKey) return false;
  const t = e.target;
  if (!t) return true;
  if (t.isContentEditable || /^(TEXTAREA|SELECT)$/.test(t.tagName)) return false;
  // An input only counts as typing when it takes text. A switch, a choice or
  // a button does not (12-06: focus sat on a switch and "/" did nothing).
  if ('INPUT' === t.tagName) {
    return /^(checkbox|radio|button|submit|reset|range|color|file|image)$/i.test(t.type || '');
  }
  return true;
}
