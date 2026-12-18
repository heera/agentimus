// Document-level Escape for dialogs. A panel-scoped @keydown.esc only hears the
// key while focus is INSIDE the panel — one backdrop click parks focus on <body>
// and Esc goes silent (found on Agent preview, 2026-07-13). So every dialog also
// binds Escape at the document for exactly as long as it is open. The panel
// handler stays for the common case; this is the safety net.
//
// ⭐ ONE STACK for every open dialog. Each dialog used to add its own listener,
// so a confirmation opened from inside another dialog closed BOTH on one Esc.
// Now only the topmost dialog hears Escape; Tab and Shift+Tab go round inside
// it; and closing it puts focus back on what had it before it opened.
//
// Usage: this._unEsc = bindDocEsc(() => this.close(), () => this.$refs.panel)
//        … later  this._unEsc().
// The second argument (the panel, or a function returning it) is what the Tab
// trap keeps focus inside. A function, because a dialog bound from a watcher
// is not drawn yet.

const FOCUSABLE = 'a[href], area[href], button:not([disabled]), input:not([disabled]):not([type="hidden"]), '
  + 'select:not([disabled]), textarea:not([disabled]), [tabindex]:not([tabindex="-1"]), [contenteditable="true"]';

const stack = [];
let pending = null; // an opener named by noteOpener() for the next dialog
let pressed = null; // the dialog on top when the current key went down

const rootOf = (entry) => {
  const r = 'function' === typeof entry.root ? entry.root() : entry.root;
  return r || null;
};

const visible = (el) => !el.hidden && ('function' !== typeof el.getClientRects || el.getClientRects().length > 0);

// Capture phase: note which dialog is on top BEFORE any panel handler runs.
// If the panel's own @keydown.esc closes it, the dialog under it must not
// then close on the same key when it bubbles to the document.
function onCapture(e) {
  pressed = stack[stack.length - 1] || null;
  if ('Tab' === e.key && pressed) trap(pressed, e);
}

function onBubble(e) {
  const top = pressed;
  pressed = null;
  if ('Escape' !== e.key || !top || !stack.includes(top)) return;
  top.handler(e);
}

function trap(entry, e) {
  const root = rootOf(entry);
  if (!root) return;
  const items = Array.from(root.querySelectorAll(FOCUSABLE)).filter(visible);
  const active = document.activeElement;
  if (!items.length) {
    e.preventDefault();
    if (root.focus) root.focus();
    return;
  }
  const first = items[0];
  const last = items[items.length - 1];
  const inside = active && root.contains(active);
  if (!inside) {
    e.preventDefault();
    (e.shiftKey ? last : first).focus();
  } else if (!e.shiftKey && active === last) {
    e.preventDefault();
    first.focus();
  } else if (e.shiftKey && (active === first || active === root)) {
    e.preventDefault();
    last.focus();
  }
}

// A dialog opened from a menu: the item that was clicked is gone once the
// menu closes, so the caller names where focus goes back to (the button that
// opened the menu). Used once, by the next dialog that binds.
export function noteOpener(el) {
  pending = el || null;
}

export function bindDocEsc(handler, root = null) {
  const entry = { handler, root, opener: pending || document.activeElement };
  pending = null;
  if (!stack.length) {
    document.addEventListener('keydown', onCapture, true);
    document.addEventListener('keydown', onBubble);
  }
  stack.push(entry);
  let done = false;
  return () => {
    if (done) return;
    done = true;
    const at = stack.indexOf(entry);
    if (-1 !== at) stack.splice(at, 1);
    if (!stack.length) {
      document.removeEventListener('keydown', onCapture, true);
      document.removeEventListener('keydown', onBubble);
    }
    // Focus goes back only if it is still in this dialog (or nowhere). Focus
    // the owner moved elsewhere on purpose stays where they put it.
    const opener = entry.opener;
    const active = document.activeElement;
    const panel = rootOf(entry);
    const lost = !active || active === document.body || (panel && panel.contains(active));
    if (lost && opener && opener !== document.body && opener.isConnected && opener.focus && !(panel && panel.contains(opener))) {
      opener.focus();
    }
  };
}
