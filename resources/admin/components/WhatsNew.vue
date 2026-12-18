<script>
import { bindDocEsc } from '../js/docEsc.js';

/**
 * The once-per-release "What's new" card — shown at the top of the plugin's own
 * Dashboard after an update, and nowhere else. Deliberately NOT a site-wide admin
 * notice and NOT a redirect: release notes belong where the owner already is when
 * they care about the plugin. Dismiss ("Got it") stores the version server-side,
 * so the card appears exactly once per release, never per session.
 *
 * Content comes hand-curated from the server (3–4 headline items per release) —
 * the changelog's highlights, not its whole text. "Full Changelog" opens an
 * in-admin dialog reading the BUNDLED readme (no trip to wordpress.org, no
 * outbound call); dialog conventions match the others: fixed panel, Esc or
 * Close only, no backdrop-click close.
 */
export default {
  name: 'WhatsNew',
  props: {
    // ⭐⭐ 'card' = the dashboard's once-per-release moment, dismissible and
    // perishable. 'panel' = the same items opened on purpose from More, for
    // ever. ⛔ ONE source of items, two shells — two hand-written copies of the
    // same release notes is the exact shape that drifts, and the drift stays
    // invisible until somebody reads both.
    //
    // ⚠️ Dismissing the card used to bury BOTH the highlights and the changelog
    // dialog below until the next release. "Got it" now means only "stop showing
    // me the card"; nothing becomes unreachable.
    mode: { type: String, default: 'card' },
    data: { type: Object, required: true }, // { version, news, items, releases: [{version, items}], more }
    api: { type: Object, default: null },
  },
  emits: ['dismiss', 'close', 'open-panel'],
  data() {
    return {
      closing: false,
      closeError: '', // Why "Got it" did not stick; the card stays until it does.
      logLoading: false,
      logError: '',
      logEntries: null, // null = never fetched; [] = fetched, empty.
    };
  },
  computed: {
    // The card's releases: every one since the owner last closed it, newest
    // first (Admin::whats_new_since()). An older payload has only `items`.
    cardReleases() {
      const r = this.data.releases;
      if (Array.isArray(r) && r.length) return r;
      return [{ version: this.data.news || this.data.version, items: this.data.items || [] }];
    },
    cardTitle() {
      const r = this.cardReleases;
      if (r.length === 1) return `What’s new in ${r[0].version}`;
      const older = r.length - 1 + (this.data.more || 0);
      return older === 1
        ? `What’s new in ${r[0].version} and ${r[1].version}`
        : `What’s new in ${r[0].version} and ${older} earlier releases`;
    },
    // ⭐ One mark per item, so the eye has a column of anchors down the left of
    // the card instead of five equal walls of text. Keyed by what the item is
    // ABOUT, chosen with the copy, with a fallback so an item that names no
    // icon still draws something rather than collapsing the row.
    // ⛔ All in one accent, never a colour each: the palette here carries
    // meaning elsewhere in this plugin, and a rainbow of tiles would spend it
    // on decoration.
    icons() {
      return {
        page: 'M7 3h7l4 4v14H7z M14 3v4h4',
        image: 'M4 5h16v14H4z M8.5 11a1.5 1.5 0 1 0 0-3 1.5 1.5 0 0 0 0 3z M4 16l4.5-4 3.5 3 3-2.5L20 17',
        shield: 'M12 3l7 3v6c0 4-3 6.5-7 9-4-2.5-7-5-7-9V6z M9 12l2 2 4-4',
        link: 'M10 13a4 4 0 0 0 5.7 0l2.3-2.3a4 4 0 0 0-5.7-5.7L11 6.3 M14 11a4 4 0 0 0-5.7 0L6 13.3a4 4 0 0 0 5.7 5.7L13 17.7',
        search: 'M11 18a7 7 0 1 0 0-14 7 7 0 0 0 0 14z M20 20l-4-4',
        clock: 'M12 21a9 9 0 1 0 0-18 9 9 0 0 0 0 18z M12 7v5l3 2',
      };
    },
  },
  mounted() {
    // The panel shell covers the page: on the shared dialog stack for as
    // long as it is drawn (it is v-if'd open and closed).
    if ('panel' === this.mode) this._unEsc = bindDocEsc(() => this.$emit('close'), () => this.$refs.panel);
  },
  beforeUnmount() {
    if (this._unEsc) this._unEsc();
  },
  methods: {
    iconPath(item) {
      return this.icons[item && item.icon] || this.icons.page;
    },
    // The fold opening IS the request. ⛔ Not on dialog open: most people come
    // here for this release and never touch the older ones.
    onOlder(e) {
      if (e.target.open) this.openLog();
    },
    // ⛔ The card closes only when the server kept the answer. It used to
    // close on any outcome and swallow the error, so a failed save (heera.it,
    // 12-14) looked dismissed and came back on every page load, with nothing
    // saying why. A failed save now keeps the card and names the reason.
    async gotIt() {
      if (this.closing) return;
      this.closing = true;
      this.closeError = '';
      try {
        if (this.api) await this.api.markWhatsNewSeen();
      } catch (e) {
        this.closing = false;
        this.closeError = (e && e.message) || 'Couldn’t save that. Try again.';
        return;
      }
      this.$emit('dismiss');
    },
    async openLog() {
      this.$nextTick(() => {
        if (this.$refs.logPanel) this.$refs.logPanel.focus();
      });
      if (null !== this.logEntries || !this.api) return; // Already fetched (or no API handle).
      this.logLoading = true;
      this.logError = '';
      try {
        const r = await this.api.getChangelog();
        this.logEntries = r.entries || [];
      } catch (e) {
        this.logError = 'Couldn’t read the changelog — ' + ((e && e.message) || 'request failed') + '.';
        this.logEntries = null; // Retry on next open.
      } finally {
        this.logLoading = false;
      }
    },
  },
};
</script>

<template>
  <!-- The on-demand shell. Same items, no "just updated" tag and no dismiss —
       nothing here is perishable when you opened it on purpose. -->
  <Teleport v-if="'panel' === mode" to="body">
    <div class="ar-modal" @click.self="$emit('close')">
      <div
        ref="panel"
        class="ar-modal__panel"
        role="dialog"
        aria-modal="true"
        aria-labelledby="ar-wn-title"
        tabindex="-1"
        @keydown.esc="$emit('close')"
      >
        <div class="ar-modal__head">
          <p class="ar-wn__ver">Version {{ data.news || data.version }}</p>
          <h2 id="ar-wn-title" class="ar-modal__title">What’s New</h2>
          <p class="ar-modal__lead">
            The headlines from this release. Everything before it is in the changelog,
            read from the plugin on your own server.
          </p>
        </div>
        <div class="ar-modal__body">
          <div class="ar-modal__scroll ar-wn__list">
            <div v-for="(item, i) in data.items" :key="i" class="ar-wn__item">
              <h4 class="ar-wn__itemtitle">{{ item.title }}</h4>
              <p class="ar-wn__itemtext">{{ item.text }}</p>
            </div>

            <!-- ⭐ NOT a second dialog. Release notes already read newest-first
                 and then older, so the older ones belong further down the same
                 scroll — a modal stacked on a modal makes the reader manage two
                 things to read one. Still fetched on demand: opening What's New
                 must not cost a request nobody asked for. -->
            <details class="ar-fold ar-wn__older" @toggle="onOlder">
              <summary>Older releases</summary>
              <p class="ar-wn__oldernote">
                Every release this install knows about, newest first — the same notes shown on
                WordPress.org, read from the plugin on your own server.
              </p>
              <p v-if="logLoading" class="ar-wn__oldernote">
                <span class="ar-spinner" aria-hidden="true"></span> Reading the changelog…
              </p>
              <p v-if="logError" class="ar-act-log__state is-error">{{ logError }}</p>
              <section v-for="e in (logEntries || [])" :key="e.version" class="ar-chlog__entry">
                <h3 class="ar-chlog__ver">{{ e.version }}</h3>
                <ul class="ar-chlog__list">
                  <!-- eslint-disable-next-line vue/no-v-html — server-escaped before formatting -->
                  <li v-for="(n, i) in e.notes" :key="i" class="ar-chlog__note" v-html="n"></li>
                </ul>
              </section>
            </details>
          </div>
        </div>
        <div class="ar-modal__actions">
          <span class="ar-support__foot">Agentimus {{ data.version }}</span>
          <a
            class="ar-linkbtn"
            href="https://wordpress.org/plugins/agentimus/#developers"
            target="_blank"
            rel="noopener"
          >View on WordPress.org</a>
          <button type="button" class="ar-btn" @click="$emit('close')">Close</button>
        </div>
      </div>
    </div>
  </Teleport>

  <section v-else class="ar-card ar-whatsnew" aria-label="What's new in this update">
    <div class="ar-whatsnew__head">
      <span class="ar-whatsnew__spark" aria-hidden="true">
        <svg viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round">
          <path d="M12 3l1.9 5.1L19 10l-5.1 1.9L12 17l-1.9-5.1L5 10l5.1-1.9z" />
          <path d="M19 15.5l.9 2.1 2.1.9-2.1.9-.9 2.1-.9-2.1-2.1-.9 2.1-.9z" />
        </svg>
      </span>
      <h2 class="ar-whatsnew__title">{{ cardTitle }}</h2>
      <span class="ar-whatsnew__tag">Just updated</span>
    </div>

    <!-- One group per release since the owner last closed the card. A lone
         release needs no label: the title already names it. -->
    <template v-for="rel in cardReleases" :key="rel.version">
    <h3 v-if="cardReleases.length > 1" class="ar-whatsnew__rel">{{ rel.version }}</h3>
    <div class="ar-whatsnew__grid">
      <div v-for="(item, i) in rel.items" :key="i" class="ar-whatsnew__item">
        <span class="ar-whatsnew__mark" aria-hidden="true">
          <svg viewBox="0 0 24 24" width="17" height="17" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round">
            <path :d="iconPath(item)" />
          </svg>
        </span>
        <div class="ar-whatsnew__words">
          <strong class="ar-whatsnew__itemtitle">{{ item.title }}</strong>
          <p class="ar-whatsnew__itemtext">{{ item.text }}</p>
        </div>
      </div>
    </div>
    </template>
    <p v-if="data.more" class="ar-whatsnew__more">
      {{ data.more === 1 ? 'One earlier release' : `${data.more} earlier releases` }} also had news. It’s in the full changelog.
    </p>

    <div class="ar-whatsnew__foot">
      <!-- ⛔ No longer a dialog of its own. The card asks for the panel, which
           carries the highlights AND the older releases in one scroll — a card
           that opened its own modal meant two surfaces telling one story. -->
      <button type="button" class="ar-linkbtn ar-linkbtn--act" @click="$emit('open-panel')">Full Changelog</button>
      <button type="button" class="ar-btn ar-whatsnew__gotit" :disabled="closing" @click="gotIt">
        {{ closing ? 'Closing…' : 'Got It' }}
      </button>
    </div>
    <p v-if="closeError" class="ar-whatsnew__error" role="alert">Couldn’t close this card: {{ closeError }}</p>

  </section>

</template>
