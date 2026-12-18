/**
 * Dialogs share one Escape, one Tab trap and one way back.
 *
 * Each open dialog used to add its own document Escape listener, so a
 * confirmation opened from inside another dialog closed BOTH on one Esc.
 * Now only the topmost open dialog hears Escape, Tab and Shift+Tab stay
 * inside it, and closing it puts focus back where it was before it opened.
 *
 * Runs resources/admin/js/docEsc.js against a small fake document.
 *
 * Run: npm run test:js
 */
import { test, beforeEach } from 'node:test';
import assert from 'node:assert/strict';

// ---- a fake document: just enough DOM for focus and keydown ---------------
function fakeDoc() {
  const listeners = { capture: new Set(), bubble: new Set() };
  const doc = {
    activeElement: null,
    addEventListener(type, fn, capture) { if ('keydown' === type) listeners[capture ? 'capture' : 'bubble'].add(fn); },
    removeEventListener(type, fn, capture) { if ('keydown' === type) listeners[capture ? 'capture' : 'bubble'].delete(fn); },
    listenerCount: () => listeners.capture.size + listeners.bubble.size,
    // A keydown: capture at the document, then the target's own handler
    // (a panel's @keydown.esc), then bubble back to the document.
    key(key, { shift = false, atTarget } = {}) {
      const e = { key, shiftKey: shift, defaultPrevented: false, preventDefault() { this.defaultPrevented = true; } };
      for (const fn of [...listeners.capture]) fn(e);
      if (atTarget) atTarget(e);
      for (const fn of [...listeners.bubble]) fn(e);
      return e;
    },
  };
  doc.body = el('body', [], doc);
  doc.activeElement = doc.body;
  return doc;
}

function el(name, kids = [], doc = globalThis.document) {
  const node = {
    name, kids, isConnected: true, parent: null,
    focus() { globalThis.document.activeElement = node; },
    contains(other) { for (let n = other; n; n = n.parent) if (n === node) return true; return false; },
    querySelectorAll() { const out = []; const walk = (n) => n.kids.forEach((k) => { if (k.focusable) out.push(k); walk(k); }); walk(node); return out; },
    getClientRects() { return [1]; },
  };
  kids.forEach((k) => { k.parent = node; });
  return node;
}
const button = (name) => Object.assign(el(name), { focusable: true });

let bindDocEsc;
let noteOpener;
beforeEach(async () => {
  globalThis.document = fakeDoc();
  // A fresh module each test: the stack is module state.
  ({ bindDocEsc, noteOpener } = await import(`../../resources/admin/js/docEsc.js?t=${Math.random()}`));
});

test('Esc closes only the topmost dialog', () => {
  const closed = [];
  const unOuter = bindDocEsc(() => closed.push('outer'));
  const unConfirm = bindDocEsc(() => closed.push('confirm'));
  document.key('Escape');
  assert.deepEqual(closed, ['confirm']);
  unConfirm();
  document.key('Escape');
  assert.deepEqual(closed, ['confirm', 'outer']);
  unOuter();
  document.key('Escape');
  assert.deepEqual(closed, ['confirm', 'outer']);
});

test('a dialog whose own panel closes it on Esc does not let the one under it close too', () => {
  const closed = [];
  bindDocEsc(() => closed.push('outer'));
  let unConfirm;
  unConfirm = bindDocEsc(() => { closed.push('confirm'); unConfirm(); });
  // The panel's @keydown.esc closes it (and unbinds) before the key reaches the document.
  document.key('Escape', { atTarget: () => { if (!closed.includes('confirm')) { closed.push('confirm'); unConfirm(); } } });
  assert.deepEqual(closed, ['confirm']);
});

test('Tab and Shift+Tab go round inside the topmost dialog', () => {
  const a = button('a');
  const b = button('b');
  const c = button('c');
  const panel = el('panel', [a, b, c]);
  const outside = button('outside');
  document.body.kids.push(panel, outside);
  bindDocEsc(() => {}, () => panel);

  c.focus();
  let e = document.key('Tab');
  assert.equal(document.activeElement, a);
  assert.equal(e.defaultPrevented, true);

  e = document.key('Tab', { shift: true });
  assert.equal(document.activeElement, c);
  assert.equal(e.defaultPrevented, true);

  // In the middle, the browser's own Tab is left alone.
  b.focus();
  e = document.key('Tab');
  assert.equal(e.defaultPrevented, false);

  // Focus that escaped (a click on the backdrop) is brought back in.
  outside.focus();
  document.key('Tab');
  assert.equal(document.activeElement, a);
});

test('the trap follows the topmost dialog only', () => {
  const lower = el('lower', [button('l1'), button('l2')]);
  const yes = button('yes');
  const no = button('no');
  const confirm = el('confirm', [no, yes]);
  bindDocEsc(() => {}, () => lower);
  bindDocEsc(() => {}, confirm);
  yes.focus();
  document.key('Tab');
  assert.equal(document.activeElement, no);
});

test('a dialog with nothing to focus keeps focus on its panel', () => {
  const panel = el('panel');
  bindDocEsc(() => {}, () => panel);
  const e = document.key('Tab');
  assert.equal(document.activeElement, panel);
  assert.equal(e.defaultPrevented, true);
});

test('closing returns focus to what had it before the dialog opened', () => {
  const opener = button('opener');
  const inside = button('inside');
  const panel = el('panel', [inside]);
  document.body.kids.push(opener, panel);
  opener.focus();
  const un = bindDocEsc(() => {}, () => panel);
  inside.focus();
  un();
  assert.equal(document.activeElement, opener);
});

test('stacked: closing the confirmation returns focus to the button in the dialog under it', () => {
  const ask = button('ask');
  const outer = el('outer', [ask]);
  const yes = button('yes');
  const confirm = el('confirm', [yes]);
  bindDocEsc(() => {}, () => outer);
  ask.focus();
  const un = bindDocEsc(() => {}, () => confirm);
  yes.focus();
  un();
  assert.equal(document.activeElement, ask);
});

test('focus the owner moved elsewhere on purpose is not taken back', () => {
  const opener = button('opener');
  const other = button('other');
  const panel = el('panel', [button('inside')]);
  opener.focus();
  const un = bindDocEsc(() => {}, () => panel);
  other.focus();
  un();
  assert.equal(document.activeElement, other);
});

test('an opener that is gone (its row was removed) is not focused', () => {
  const opener = button('opener');
  const panel = el('panel', [button('inside')]);
  opener.focus();
  const un = bindDocEsc(() => {}, () => panel);
  document.activeElement = document.body;
  opener.isConnected = false;
  un();
  assert.equal(document.activeElement, document.body);
});

test('unbinding twice is harmless, and the last close removes the listeners', () => {
  const un = bindDocEsc(() => {});
  assert.ok(document.listenerCount() > 0);
  un();
  un();
  assert.equal(document.listenerCount(), 0);
});

test('every dialog that binds Escape hands over its panel for the trap', async () => {
  const { readFileSync, readdirSync } = await import('node:fs');
  const { resolve, dirname } = await import('node:path');
  const { fileURLToPath } = await import('node:url');
  const root = resolve(dirname(fileURLToPath(import.meta.url)), '../../resources/admin/components');
  const files = (dir) => readdirSync(dir, { withFileTypes: true }).flatMap((e) => (e.isDirectory() ? files(resolve(dir, e.name)) : e.name.endsWith('.vue') ? [resolve(dir, e.name)] : []));
  const bare = [];
  for (const f of files(root)) {
    const src = readFileSync(f, 'utf8');
    // Two arguments on one line: the close handler and the panel ref.
    src.split('\n').forEach((line, i) => {
      if (/bindDocEsc\(/.test(line) && !/^import/.test(line.trim()) && !/,\s*\(\)\s*=>\s*this\.\$refs\.\w+\)/.test(line)) bare.push(`${f.split('/components/')[1]}:${i + 1}`);
    });
    // A dialog left on the stack after its card is gone would hold Escape
    // and the Tab trap forever: every binding is undone on unmount too.
    const unmount = (src.match(/beforeUnmount\(\) \{([\s\S]*?)\n  \},/) || [])[1] || '';
    for (const name of new Set([...src.matchAll(/this\.(_unEsc\w*) = /g)].map((m) => m[1]))) {
      if (!unmount.includes(`this.${name}()`)) bare.push(`${f.split('/components/')[1]}: ${name} not undone in beforeUnmount`);
    }
    // A dialog's own document Escape listener bypasses the stack.
    if (/aria-modal="true"/.test(src) && /addEventListener\('keydown'/.test(src) && /'Escape' === e\.key\) this\.(close|\$emit)/.test(src)) bare.push(`${f.split('/components/')[1]}: own document Escape listener`);
  }
  assert.deepEqual(bare, []);
});

test('a dialog opened from a menu gives focus back to the button that opened the menu', () => {
  // The menu item that was clicked is gone once the menu closes, so the
  // caller names where focus should go back to before the dialog opens.
  const moreButton = button('more');
  const item = button('report an issue');
  item.focus();
  item.isConnected = false; // The menu closed as the dialog opened.
  assert.equal(typeof noteOpener, 'function');
  noteOpener(moreButton);
  const panel = el('panel', [button('send')]);
  const un = bindDocEsc(() => {}, () => panel);
  document.activeElement = document.body;
  un();
  assert.equal(document.activeElement, moreButton);
});

test('a noted opener is used once, by the next dialog only', () => {
  const noted = button('noted');
  noteOpener(noted);
  bindDocEsc(() => {}, () => el('first'));
  const own = button('own');
  own.focus();
  const un = bindDocEsc(() => {}, () => el('second', [button('x')]));
  document.activeElement = document.body;
  un();
  assert.equal(document.activeElement, own);
});

test('every dialog that covers the page is on the shared stack', async () => {
  const { readFileSync, readdirSync } = await import('node:fs');
  const { resolve, dirname } = await import('node:path');
  const { fileURLToPath } = await import('node:url');
  const root = resolve(dirname(fileURLToPath(import.meta.url)), '../../resources/admin/components');
  const files = (dir) => readdirSync(dir, { withFileTypes: true }).flatMap((e) => (e.isDirectory() ? files(resolve(dir, e.name)) : e.name.endsWith('.vue') ? [resolve(dir, e.name)] : []));
  const missing = files(root)
    .filter((f) => /aria-modal="true"/.test(readFileSync(f, 'utf8')) && !/bindDocEsc\(/.test(readFileSync(f, 'utf8')))
    .map((f) => f.split('/components/')[1]);
  assert.deepEqual(missing, []);
});
