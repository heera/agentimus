<script>
/**
 * The client manager — every standing decision about a client in one dialog:
 * blocked, trusted (always allowed), and ignored from the review queue, each
 * with its decision date (where recorded) and the recognition catalog's
 * identity for known crawlers. Opened from Settings → Bots; deliberately
 * NOT part of the review bell, which surfaces new clients rather than
 * managing old decisions.
 *
 * Actions are instant (each returns the refreshed payload, so the dialog
 * always re-renders from one server truth): Stop ignoring forgets a dismissal,
 * Unblock / Stop trusting take a token off the corresponding list. ("Untrust"
 * and "un-ignore" are not real words — the coined hyphens read as dashes in
 * the uppercase mono buttons, so the labels use plain verbs instead.) The
 * parent is
 * handed the settings-shaped lists after every mutation so the open Settings
 * form (and its saved snapshot) stay in step.
 *
 * Dialog conventions match the day reports: fixed size, Esc or Close only —
 * no backdrop-click close — and a centered spinner while loading.
 */
import { formatDate } from '../js/wpDate.js';
import { confirm } from '../js/confirm.js';
import { bindDocEsc } from '../js/docEsc.js';
import { edgeRowLabel, edgeAddAllMessage } from '../js/edgeBlockWords.js';

export default {
  name: 'ClientManager',
  props: {
    api: { type: Object, default: null },
  },
  emits: ['close', 'changed', 'edge-changed'],
  data() {
    return {
      loading: true,
      error: '',
      data: { blocked: [], allowed: [], ignored: [] },
      busy: '', // key/token of the row whose action is in flight
      // Whether the blocking master switch is on — the Blocked tab's note must
      // say honestly whether this list is enforced right now or waiting.
      blockOn: false,
      scrollMore: false,
      // One section at a time, switched by tabs — three stacked sections made
      // users scroll to find the one they came for (Heera, 2026-07-13).
      view: 'blocked',
      // Each blocked name's Cloudflare status. Loads after the list, because it
      // asks Cloudflare: the list must not wait for it. Null until it answers.
      edge: null,
      edgeBusy: '',
      edgeNote: '',
    };
  },
  computed: {
    edgeOn() {
      return !!(this.edge && this.edge.available);
    },
    edgeRows() {
      const rows = {};
      if (this.edgeOn) {
        this.edge.rows.forEach((r) => { rows[String(r.token).toLowerCase()] = r; });
      }
      return rows;
    },
    edgeCanAdd() {
      return this.edgeOn ? this.edge.rows.filter((r) => r.status === 'can_add') : [];
    },
  },
  mounted() {
    // On the shared dialog stack: "Add all that pass" asks its confirmation
    // on top of this dialog, and Esc there must close only the confirmation.
    this._unEsc = bindDocEsc(() => this.$emit('close'), () => this.$refs.dialog);
    this.load();
    this.$nextTick(() => {
      const el = this.$refs.dialog;
      if (el) el.focus();
    });
  },
  beforeUnmount() {
    if (this._unEsc) this._unEsc();
  },
  methods: {
    async load() {
      this.loading = true;
      this.error = '';
      if (!this.api || !this.api.getClients) {
        this.loading = false;
        this.error = 'Unable to load in this context.';
        return;
      }
      try {
        this.apply(await this.api.getClients());
        this.loadEdge();
        // Land on a tab that has something to show (an owner opening this for
        // the ignored list shouldn't find an empty "Blocked" first).
        if (!this.data[this.view].length) {
          const first = ['blocked', 'allowed', 'ignored'].find((k) => this.data[k].length);
          if (first) this.view = first;
        }
      } catch (e) {
        this.error = (e && e.message) || 'Failed to load.';
      } finally {
        this.loading = false;
      }
    },
    show(view) {
      this.view = view;
      const el = this.$refs.scroll;
      if (el) el.scrollTop = 0;
      this.$nextTick(() => this.updateScrollHint());
    },
    apply(res) {
      this.data = {
        blocked: res.blocked || [],
        allowed: res.allowed || [],
        ignored: res.ignored || [],
      };
      if (res.settings) {
        this.blockOn = !!res.settings.block_agents;
        this.$emit('changed', res.settings);
      }
      this.$nextTick(() => this.updateScrollHint());
    },
    updateScrollHint() {
      const el = this.$refs.scroll;
      this.scrollMore = !!el && el.scrollHeight - el.scrollTop - el.clientHeight > 4;
    },
    scrollBody() {
      const el = this.$refs.scroll;
      if (!el) return;
      const reduce = window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches;
      el.scrollBy({ top: Math.round(el.clientHeight * 0.8), behavior: reduce ? 'auto' : 'smooth' });
    },
    dateLabel(at) {
      if (!at) return '';
      return formatDate(new Date(at * 1000));
    },
    // What the chip can't already say. The token chip shows the name, so
    // repeating it here ("ChatGPT-User  ChatGPT-User · OpenAI") was noise —
    // show the catalog name only when it differs from the token beyond case,
    // and always the operator (the part a token never carries).
    identity(row) {
      if (!row.known) return '';
      const name = String(row.known.name || '');
      const op = String(row.known.operator || '');
      const repeatsToken = name.toLowerCase() === String(row.token || '').toLowerCase();
      if (repeatsToken) return op;
      return op ? `${name} · ${op}` : name;
    },
    async unignore(row) {
      if (this.busy) return;
      this.busy = row.key;
      try {
        this.apply(await this.api.undismissClient(row.key));
      } catch (e) {
        this.error = (e && e.message) || 'Could not bring it back.';
      } finally {
        this.busy = '';
      }
    },
    async loadEdge() {
      if (!this.api || !this.api.getEdgeBlocks) return;
      try {
        this.edge = await this.api.getEdgeBlocks();
        this.$emit('edge-changed');
      } catch (e) {
        this.edge = null;
      }
    },
    edgeRow(row) {
      return this.edgeRows[String(row.token).toLowerCase()] || null;
    },
    edgeLabel(edgeRow) {
      return edgeRowLabel(edgeRow);
    },
    // After any change, tell the owner what happened and re-read the one truth.
    async afterEdge(out) {
      if (out.error) {
        this.edgeNote = out.error;
      } else if (out.refusals && out.refusals.length) {
        this.edgeNote = out.refusals[0].message;
      } else {
        this.edgeNote = '';
      }
      this.$emit('edge-changed');
      await this.loadEdge();
    },
    async addEdge(row, force = false) {
      if (this.edgeBusy) return;
      if (force) {
        const ok = await confirm({
          title: `Block ${row.token} at Cloudflare Anyway?`,
          message: 'Nothing with this name has visited recently, so nothing shows what the rule would catch. Do this only if you are sure of the name. Cloudflare will challenge any client that uses it, on every page.',
          confirmLabel: 'Block Anyway',
          cancelLabel: 'Cancel',
        });
        if (!ok) return;
      }
      this.edgeBusy = row.token;
      try {
        await this.afterEdge(await this.api.addEdgeBlock(row.token, force));
      } catch (e) {
        this.edgeNote = (e && e.message) || 'Could not block it at Cloudflare.';
      } finally {
        this.edgeBusy = '';
      }
    },
    async addAllEdge() {
      if (this.edgeBusy || !this.edgeCanAdd.length) return;
      const ok = await confirm({
        title: 'Block These at Cloudflare?',
        message: edgeAddAllMessage(this.edge.rows),
        confirmLabel: 'Block',
        cancelLabel: 'Cancel',
      });
      if (!ok) return;
      this.edgeBusy = '*';
      try {
        await this.afterEdge(await this.api.addEdgeBlocks(this.edgeCanAdd.map((r) => r.token)));
      } catch (e) {
        this.edgeNote = (e && e.message) || 'Could not block them at Cloudflare.';
      } finally {
        this.edgeBusy = '';
      }
    },
    async removeToken(row, list) {
      if (this.busy) return;
      this.busy = row.token;
      try {
        this.apply(await this.api.removeClientToken(row.token, list));
        this.$emit('edge-changed');
        this.loadEdge();
      } catch (e) {
        this.error = (e && e.message) || 'Could not remove.';
      } finally {
        this.busy = '';
      }
    },
  },
};
</script>

<template>
  <transition name="ar-modal" appear>
    <div class="ar-modal">
      <div
        ref="dialog"
        class="ar-modal__panel ar-modal__panel--day"
        role="dialog"
        aria-modal="true"
        aria-labelledby="ar-cm-title"
        tabindex="-1"
        @keydown.esc="$emit('close')"
      >
        <div class="ar-modal__head">
          <h2 id="ar-cm-title" class="ar-modal__title">Manage Clients</h2>
          <p class="ar-modal__lead">
            Everything you've decided about visiting crawlers and AI assistants — and when you
            decided it. Undoing here applies immediately.
          </p>
          <div class="ar-rev-tabs" role="tablist" aria-label="Decision type">
            <button type="button" class="ar-rev-tab" :class="{ 'is-active': view === 'blocked' }" role="tab" :aria-selected="view === 'blocked'" @click="show('blocked')">
              Blocked <span class="ar-rev-tab__n">{{ data.blocked.length }}</span>
            </button>
            <button type="button" class="ar-rev-tab" :class="{ 'is-active': view === 'allowed' }" role="tab" :aria-selected="view === 'allowed'" @click="show('allowed')">
              Allowed <span class="ar-rev-tab__n">{{ data.allowed.length }}</span>
            </button>
            <button type="button" class="ar-rev-tab" :class="{ 'is-active': view === 'ignored' }" role="tab" :aria-selected="view === 'ignored'" @click="show('ignored')">
              Ignored <span class="ar-rev-tab__n">{{ data.ignored.length }}</span>
            </button>
          </div>
        </div>

        <div class="ar-modal__body">
          <div ref="scroll" class="ar-modal__scroll" :class="{ 'is-loading': loading }" @scroll="updateScrollHint">
            <template v-if="!loading">
              <p v-if="error" class="ar-act-log__state is-error">{{ error }}</p>

              <div v-if="view === 'blocked'" class="ar-cm__section">
                <!-- The scope notice leads the list — a footnote under 11 rows was
                     below the fold, and what a block reaches (and whether it is
                     enforced RIGHT NOW) must be read before the rows. -->
                <p v-if="data.blocked.length" class="ar-cm__notice" :class="{ 'is-off': !blockOn }">
                  <template v-if="blockOn">These clients are refused at this plugin’s machine files (llms.txt, markdown pages, discovery).</template>
                  <template v-else><strong>Blocking is turned off in Settings right now</strong>, so this list waits — nothing is refused until you turn it on.</template>
                  {{ ' ' }}
                  <template v-if="edgeOn">Only clients at Cloudflare are stopped on your normal pages.</template>
                  <template v-else>A block here does not cover your normal pages — that needs your host or CDN.</template>
                  Blocking is also separate from robots.txt, which is only a request to bots.
                </p>
                <p v-if="edge && edge.reason === 'switched_off' && data.blocked.length" class="ar-cm__edgehint">
                  Blocking at Cloudflare is off. Turn it on under Data sources to see each client’s status here.
                </p>
                <div v-if="edgeOn && data.blocked.length" class="ar-cm__edgebar">
                  <span class="ar-cm__edgecount">Blocked at Cloudflare: {{ edge.used }} of about {{ edge.capacity }}</span>
                  <button v-if="edge.canRead && !edge.slotsFull && edgeCanAdd.length" type="button" class="ar-cm__undo" :disabled="!!edgeBusy" @click="addAllEdge">
                    {{ edgeBusy === '*' ? 'Blocking…' : `Also Block ${edgeCanAdd.length} at Cloudflare` }}
                  </button>
                  <p class="ar-cm__edgehint">Bots Cloudflare has verified skip this rule.</p>
                  <p v-if="edge.needsPermission" class="ar-cm__edgewarn" role="alert">Your Cloudflare token needs the Zone WAF: Edit permission before anything can be blocked there.</p>
                  <p v-else-if="!edge.canRead" class="ar-cm__edgewarn" role="alert">Cloudflare could not be read: {{ edge.cloudflareError }}</p>
                  <p v-if="edge.slotsFull" class="ar-cm__edgewarn" role="alert">All your Cloudflare custom rules are in use. Free one under Security → Security rules before blocking anything here.</p>
                  <p v-if="edge.error" class="ar-cm__edgewarn" role="alert">The rule could not be changed: {{ edge.error }}. Agentimus tries again every hour.</p>
                  <InlineAlert v-if="edgeNote" type="warning" :text="edgeNote" />
                </div>
                <ul v-if="data.blocked.length" class="ar-cm__list">
                  <li v-for="row in data.blocked" :key="'b:' + row.token" class="ar-cm__row ar-cm__row--blocked">
                    <span class="ar-cm__who">
                      <code class="ar-cm__token">{{ row.token }}</code>
                      <span v-if="identity(row)" class="ar-cm__known">{{ identity(row) }}</span>
                    </span>
                    <!-- The tab already says "Blocked" — the verb would repeat it on every row. -->
                    <span class="ar-cm__meta">{{ row.at ? dateLabel(row.at) : '' }}</span>
                    <!-- One line of buttons on every row: Unblock always sits at the right edge,
                         and the Cloudflare button keeps one width beside it. -->
                    <span class="ar-cm__actions">
                      <template v-if="edgeRow(row)">
                        <button v-if="edge.canRead && !edge.slotsFull && edgeRow(row).status === 'can_add'" type="button" class="ar-cm__undo ar-cm__undo--edge" :disabled="!!edgeBusy" @click="addEdge(row)">
                          {{ edgeBusy === row.token ? 'Blocking…' : 'Also Block at Cloudflare' }}
                        </button>
                        <button v-else-if="edge.canRead && !edge.slotsFull && edgeRow(row).status === 'unseen'" type="button" class="ar-cm__undo ar-cm__undo--edge" :disabled="!!edgeBusy" @click="addEdge(row, true)">
                          {{ edgeBusy === row.token ? 'Blocking…' : 'Also Block at Cloudflare' }}
                        </button>
                      </template>
                      <button type="button" class="ar-cm__undo" :class="{ 'ar-cm__undo--quiet': edgeRow(row) }" :disabled="busy === row.token" @click="removeToken(row, 'blocked_agents')">
                        {{ busy === row.token ? 'Removing…' : 'Unblock' }}
                      </button>
                    </span>
                    <span v-if="edgeRow(row)" class="ar-cm__edgetext" :class="'is-' + edgeRow(row).status">{{ edgeLabel(edgeRow(row)) }}</span>
                  </li>
                </ul>
                <p v-else class="ar-cm__none">No blocked clients yet — when you Block one from the review bell or the Request Log, it lands here with its date.</p>
              </div>

              <div v-else-if="view === 'allowed'" class="ar-cm__section">
                <!-- "Trusted" grants nothing — it must not read like a robots.txt
                     permission or an invitation. Leads the list, like Blocked's. -->
                <p v-if="data.allowed.length" class="ar-cm__notice">
                  Trusted only means: this site never blocks these clients and never asks you about
                  them again. It sends nothing to the bot and changes nothing in robots.txt.
                </p>
                <ul v-if="data.allowed.length" class="ar-cm__list">
                  <li v-for="row in data.allowed" :key="'a:' + row.token" class="ar-cm__row">
                    <span class="ar-cm__who">
                      <code class="ar-cm__token">{{ row.token }}</code>
                      <span v-if="identity(row)" class="ar-cm__known">{{ identity(row) }}</span>
                      <!-- Trusted here, told to stay away in robots.txt — maybe
                           deliberate, but the two surfaces may only disagree
                           out loud. -->
                      <span v-if="row.robots" class="ar-cm__robots">robots.txt asks it to stay away<svg class="ar-rev-vwhy" v-tip="'Your robots.txt tells this bot to stay away from the whole site (the AI-training block list in Settings). Trusting it here does not remove that line — an honest bot obeys robots.txt and will stay away anyway.'" tabindex="0" role="img" aria-label="Why" viewBox="0 0 16 16" width="11" height="11" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round"><circle cx="8" cy="8" r="6.4" /><path d="M8 7.4v3.2" /><path d="M8 5.1v.1" /></svg></span>
                    </span>
                    <span class="ar-cm__meta">{{ row.at ? dateLabel(row.at) : '' }}</span>
                    <button type="button" class="ar-cm__undo ar-cm__undo--danger" :disabled="busy === row.token" @click="removeToken(row, 'allowed_agents')">
                      {{ busy === row.token ? 'Removing…' : 'Stop Trusting' }}
                    </button>
                  </li>
                </ul>
                <p v-else class="ar-cm__none">No trusted clients beyond the built-in search engines — when you Allow one from the review bell, it lands here.</p>
              </div>

              <div v-else class="ar-cm__section">
                <ul v-if="data.ignored.length" class="ar-cm__list">
                  <li v-for="row in data.ignored" :key="'i:' + row.key" class="ar-cm__row">
                    <span class="ar-cm__who">
                      <strong v-if="row.label" class="ar-cm__name">{{ row.label }}</strong>
                      <em v-else class="ar-cm__name ar-cm__name--anon">Unnamed client</em>
                    </span>
                    <span class="ar-cm__meta">
                      {{ row.at ? dateLabel(row.at) : '' }}{{ row.hits ? ` · ${row.hits} ${row.hits === 1 ? 'hit' : 'hits'} then` : '' }}
                    </span>
                    <button type="button" class="ar-cm__undo" :disabled="busy === row.key" @click="unignore(row)">
                      {{ busy === row.key ? 'Removing…' : 'Stop Ignoring' }}
                    </button>
                  </li>
                </ul>
                <p v-else class="ar-cm__none">Nothing ignored yet — clients you dismiss from the review bell wait here, in case you change your mind.</p>
                <p v-if="data.ignored.length" class="ar-cm__note">
                  An ignored client comes back on its own if its traffic grows a lot.
                  Un-ignoring only brings it back to the review bell sooner, if it still visits.
                </p>
              </div>
            </template>
          </div>
          <div v-if="loading" class="ar-day-loadover" role="status">
            <span class="ar-spinner" aria-hidden="true"></span>
            <span class="ar-day-loadover__label">Loading…</span>
          </div>
          <div class="ar-modal__fade" :class="{ 'is-visible': scrollMore }">
            <button type="button" class="ar-modal__fade-btn" :disabled="!scrollMore" aria-label="Scroll down for more" @click="scrollBody">
              <svg viewBox="0 0 16 16" class="ar-modal__chev" width="15" height="15" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M4 6l4 4 4-4" /></svg>
            </button>
          </div>
        </div>

        <div class="ar-modal__actions">
          <button type="button" class="ar-btn ar-btn--ghost" @click="$emit('close')">Close</button>
        </div>
      </div>
    </div>
  </transition>
</template>
