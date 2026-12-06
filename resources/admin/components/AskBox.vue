<script>
/**
 * The Ask box: one search over Agentimus itself — screens, every Settings
 * switch and card, the open findings and the readiness checks. Type what you
 * want in your own words ("share cards", "sitemap", "who visited") and go
 * there, or flip a switch right in the results.
 *
 * Why (12-06 UI review, his "make it easy like abc"): 15 screens and ~90
 * switches meant an owner had to KNOW where a thing lived. Asking is easier
 * than finding. This version needs no AI and sends nothing anywhere: it reads
 * what is already on the page.
 *
 * The Settings part is read from the DOM when the box opens. Settings is
 * always mounted (v-show), so every switch is there with its label, its short
 * line and its full text — and a new switch is searchable the day it ships,
 * with no second list to keep in step.
 *
 * Opens with "/" (outside a text field), or the header button. Arrow keys move, Enter goes,
 * Esc closes.
 */

// The Settings tabs by their data-group key — kept beside the groups list in
// SettingsForm.vue (same words).
const GROUP_LABELS = {
  identity: 'About You',
  read: 'What AI Can Read',
  search: 'Search & Sharing',
  bots: 'Bots',
  apps: 'AI Apps',
  reports: 'Reports & Data',
  advanced: 'Advanced',
};

const MAX_PER_KIND = 6;

function clean(text) {
  return String(text || '').replace(/\s+/g, ' ').trim();
}

export default {
  name: 'AskBox',
  props: {
    // [{ id, label, description }] — every screen you can go to.
    screens: { type: Array, default: () => [] },
    // The Findings payload's rows: { id, title, why, action }.
    findings: { type: Array, default: () => [] },
    // Readiness rows: { id, label, status, detail, fix, action }.
    readiness: { type: Array, default: () => [] },
  },
  emits: ['navigate'],
  data() {
    return { open: false, query: '', at: 0, settingsIndex: [], tick: 0 };
  },
  computed: {
    words() {
      return this.query.toLowerCase().split(/\s+/).filter(Boolean);
    },
    groups() {
      if (!this.words.length) return [];
      // `tick` re-reads switch states after a flip.
      void this.tick;
      const match = (hay) => this.words.every((w) => hay.includes(w));
      // A hit in the NAME ranks above a hit only in the explanation.
      const rank = (name, hay) => (this.words.every((w) => name.toLowerCase().includes(w)) ? 0 : 1) + (match(hay) ? 0 : 9);
      const pick = (items) => items
        .map((it) => ({ it, r: rank(it.title, it.hay) }))
        .filter((x) => x.r < 9)
        .sort((a, b) => a.r - b.r)
        .slice(0, MAX_PER_KIND)
        .map((x) => x.it);

      const switches = pick(this.settingsIndex.filter((s) => s.kind === 'switch')).map((s) => ({ ...s, on: s.input.checked }));
      const cards = pick(this.settingsIndex.filter((s) => s.kind === 'card'));
      const screens = pick(this.screens.map((s) => ({
        kind: 'screen',
        key: 'screen-' + s.id,
        title: s.label,
        sub: s.description || '',
        hay: (s.label + ' ' + (s.description || '')).toLowerCase(),
        go: { tab: s.id },
      })));
      const findings = pick(this.findings.map((f) => ({
        kind: 'finding',
        key: 'finding-' + f.id,
        title: clean(f.title),
        sub: clean(f.why),
        hay: (clean(f.title) + ' ' + clean(f.why)).toLowerCase(),
        go: f.action && f.action.tab ? f.action : { tab: 'findings' },
      })));
      const checks = pick(this.readiness.map((r) => ({
        kind: 'check',
        key: 'check-' + r.id,
        title: clean(r.label),
        sub: clean(r.detail),
        status: r.status,
        hay: (clean(r.label) + ' ' + clean(r.detail) + ' ' + clean(r.fix)).toLowerCase(),
        go: r.action && r.action.tab ? r.action : { tab: 'readiness' },
      })));

      return [
        { name: 'Switches', items: switches },
        { name: 'Settings', items: cards },
        { name: 'Screens', items: screens },
        { name: 'Needs you', items: findings },
        { name: 'Readiness checks', items: checks },
      ].filter((g) => g.items.length);
    },
    flat() {
      return this.groups.flatMap((g) => g.items);
    },
  },
  watch: {
    query() {
      this.at = 0;
    },
  },
  mounted() {
    // "/" opens it, the usual search key — never while typing in a field.
    // ⛔ Not ⌘K: WordPress's own command palette owns ⌘K in wp-admin (6.3+),
    // and both opened at once (12-06).
    this._onKey = (e) => {
      if ('/' !== e.key || e.metaKey || e.ctrlKey || e.altKey || this.open) return;
      const t = e.target;
      const typing = t && (t.isContentEditable || /^(INPUT|TEXTAREA|SELECT)$/.test(t.tagName));
      if (typing) return;
      e.preventDefault();
      this.show();
    };
    document.addEventListener('keydown', this._onKey);
    // A dialog keeps the keyboard. 12-06: something on the screen behind (the
    // About page's menu) took focus while the box was open, so arrows and
    // Enter went to the page. Focus that lands outside the panel comes back
    // to the field.
    this._onFocusIn = (e) => {
      if (!this.open) return;
      const panel = this.$refs.panel;
      if (panel && !panel.contains(e.target)) {
        this.$nextTick(() => this.$refs.input && this.$refs.input.focus());
      }
    };
    document.addEventListener('focusin', this._onFocusIn);
  },
  beforeUnmount() {
    document.removeEventListener('keydown', this._onKey);
    document.removeEventListener('focusin', this._onFocusIn);
  },
  methods: {
    show() {
      this.settingsIndex = this.readSettings();
      this.open = true;
      this.$nextTick(() => this.$refs.input && this.$refs.input.focus());
    },
    close() {
      this.open = false;
      this.query = '';
      if (this.$refs.trigger) this.$refs.trigger.focus();
    },
    // Every switch and card in Settings, as the page shows them right now.
    readSettings() {
      const root = document.getElementById('agentimus-app');
      if (!root) return [];
      const out = [];
      root.querySelectorAll('[data-group] .ar-toggle').forEach((label, i) => {
        const input = label.querySelector('input[type="checkbox"]');
        const strong = label.querySelector('strong');
        if (!input || !strong) return;
        const group = label.closest('[data-group]').getAttribute('data-group');
        const brief = label.querySelector('.ar-brief');
        const short = brief ? clean(brief.firstChild && brief.firstChild.textContent) : clean((label.querySelector('small') || {}).textContent);
        const full = clean((label.querySelector('.ar-brief__full') || label.querySelector('small') || {}).textContent);
        const section = label.closest('section[id]');
        const anchor = label.id || (section ? section.id : '');
        const title = clean(strong.firstChild ? strong.firstChild.textContent : strong.textContent);
        out.push({
          kind: 'switch',
          key: 'switch-' + i,
          title,
          sub: short,
          where: 'Settings → ' + (GROUP_LABELS[group] || 'Settings'),
          input,
          // A switch inside a turned-off parent can't be flipped from here.
          locked: !!label.closest('[inert]') || input.disabled,
          hay: (title + ' ' + short + ' ' + full + ' ' + (GROUP_LABELS[group] || '')).toLowerCase(),
          go: { tab: 'settings', anchor },
        });
      });
      root.querySelectorAll('[data-group] section.ar-card[id]').forEach((sec) => {
        const h = sec.querySelector('.ar-card__title');
        if (!h) return;
        const group = sec.closest('[data-group]').getAttribute('data-group');
        const title = clean(h.textContent);
        const lead = clean((sec.querySelector('.ar-card__lead') || {}).textContent);
        out.push({
          kind: 'card',
          key: 'card-' + sec.id,
          title,
          sub: 'Settings → ' + (GROUP_LABELS[group] || 'Settings'),
          hay: (title + ' ' + lead + ' ' + (GROUP_LABELS[group] || '')).toLowerCase(),
          go: { tab: 'settings', anchor: sec.id },
        });
      });
      return out;
    },
    activate(item) {
      if (!item) return;
      if ('switch' === item.kind && !item.locked) {
        // The real switch, clicked: v-model and autosave do the rest, exactly as
        // if the owner had flipped it on the Settings screen.
        item.input.click();
        this.tick++;
        return;
      }
      this.$emit('navigate', item.go);
      this.open = false;
      this.query = '';
    },
    goTo(item) {
      this.$emit('navigate', item.go);
      this.open = false;
      this.query = '';
    },
    onKey(e) {
      const n = this.flat.length;
      if ('Escape' === e.key) {
        e.preventDefault();
        this.close();
      } else if ('ArrowDown' === e.key && n) {
        e.preventDefault();
        this.at = (this.at + 1) % n;
        this.scrollActive();
      } else if ('ArrowUp' === e.key && n) {
        e.preventDefault();
        this.at = (this.at - 1 + n) % n;
        this.scrollActive();
      } else if ('Enter' === e.key && n) {
        e.preventDefault();
        this.activate(this.flat[this.at]);
      }
    },
    scrollActive() {
      this.$nextTick(() => {
        const el = this.$refs.list && this.$refs.list.querySelector('.is-at');
        if (el) el.scrollIntoView({ block: 'nearest' });
      });
    },
    indexOf(item) {
      return this.flat.indexOf(item);
    },
    pickTry(text) {
      this.query = text;
      this.$nextTick(() => this.$refs.input && this.$refs.input.focus());
    },
  },
};
</script>

<template>
  <button
    ref="trigger"
    type="button"
    class="ar__review-btn ar-ask__btn"
    aria-label="Search Agentimus (press /)"
    v-tip="'Search Agentimus — screens, settings, findings (press /)'"
    @click="show"
  >
    <svg viewBox="0 0 24 24" width="15" height="15" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" aria-hidden="true"><circle cx="11" cy="11" r="6.6" /><path d="m20 20-4.2-4.2" /></svg>
  </button>

  <Teleport to="body">
    <div v-if="open" class="ar-ask" @mousedown.self="close">
      <div ref="panel" class="ar-ask__panel" role="dialog" aria-modal="true" aria-label="Search Agentimus">
        <div class="ar-ask__field">
          <svg viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" aria-hidden="true"><circle cx="11" cy="11" r="6.6" /><path d="m20 20-4.2-4.2" /></svg>
          <label for="ar-ask-input" class="ar-ask__sr">Search Agentimus</label>
          <input
            id="ar-ask-input"
            ref="input"
            v-model="query"
            type="search"
            class="ar-ask__input"
            placeholder="What are you looking for? e.g. sitemap, share cards, who visited"
            autocomplete="off"
            role="combobox"
            aria-controls="ar-ask-list"
            :aria-expanded="flat.length ? 'true' : 'false'"
            @keydown="onKey"
          />
          <kbd class="ar-ask__esc">Esc</kbd>
        </div>

        <div id="ar-ask-list" ref="list" class="ar-ask__list" role="listbox">
          <div v-if="!words.length" class="ar-ask__tries">
            <span class="ar-ask__tries-head">Try</span>
            <button v-for="t in ['sitemap', 'share cards', 'who visited', 'block a bot', 'weekly email', 'connect ChatGPT']" :key="t" type="button" class="ar-ask__try" @click="pickTry(t)">{{ t }}</button>
          </div>

          <p v-else-if="!flat.length" class="ar-ask__none">Nothing in Agentimus matches “{{ query }}”.</p>

          <div v-for="g in groups" :key="g.name" class="ar-ask__group">
            <div class="ar-ask__group-name">{{ g.name }}</div>
            <div
              v-for="it in g.items"
              :key="it.key"
              class="ar-ask__row"
              :class="{ 'is-at': indexOf(it) === at }"
              role="option"
              :aria-selected="indexOf(it) === at ? 'true' : 'false'"
              @mouseenter="at = indexOf(it)"
            >
              <button type="button" class="ar-ask__main" @click="it.kind === 'switch' ? goTo(it) : activate(it)">
                <span class="ar-ask__title">{{ it.title }}</span>
                <span class="ar-ask__sub">{{ it.kind === 'switch' ? it.where + (it.sub ? ' · ' + it.sub : '') : it.sub }}</span>
              </button>
              <button
                v-if="it.kind === 'switch'"
                type="button"
                class="ar-ask__switch"
                :class="{ 'is-on': it.on }"
                role="switch"
                :aria-checked="it.on ? 'true' : 'false'"
                :aria-label="it.title"
                :disabled="it.locked"
                v-tip="it.locked ? 'Its parent switch is off — open it in Settings' : (it.on ? 'On — click to turn off' : 'Off — click to turn on')"
                @click="activate(it)"
              ><span class="ar-ask__knob"></span></button>
              <span v-else-if="it.kind === 'check'" class="ar-ask__status" :class="'is-' + it.status">{{ it.status }}</span>
            </div>
          </div>
        </div>

        <div class="ar-ask__foot">
          <span><kbd>↑</kbd><kbd>↓</kbd> move</span>
          <span><kbd>Enter</kbd> open or flip</span>
          <span><kbd>/</kbd> open from any screen</span>
        </div>
      </div>
    </div>
  </Teleport>
</template>
