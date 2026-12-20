<script>
import { confirm } from '../js/confirm.js';
import { tileIcon } from '../js/groupIcons.js';
import { surfaceName, isRenamed } from '../js/surfaceNames.js';
import { readsLink, clientLink } from '../js/dashboardLinks.js';
import { recordsKept, ipsKept } from '../js/logKept.js';
import { shortTitle, readablePath } from '../js/pageName.js';
import SelectMenu from './SelectMenu.vue';

import { uaTip } from '../js/uaTip.js';
import { tipGuard } from '../js/tipGuard.js';
import { bindDocEsc } from '../js/docEsc.js';
import { formatDay, formatTime, formatStamp, relTimeShort, siteToday } from '../js/wpDate.js';

export default {
  name: 'ActivityPanel',
  mixins: [uaTip],
  components: { SelectMenu },
  props: {
    data: { type: Object, default: () => ({}) },
    summary: { type: Object, default: null },
    loaded: { type: Boolean, default: false },
    refreshing: { type: Boolean, default: false },
    // Whether auto-refresh is armed (controlled from the bell menu). Drives the
    // passive "Auto-updating" marker so this card explains its own live numbers.
    live: { type: Boolean, default: false },
    api: { type: Object, default: null },
  },
  emits: ['refresh', 'clear', 'navigate', 'flash'],
  data() {
    return {
      feedMore: false,
      // Hint for an unverified network chip — folds in the "it's the IP, not the browser"
      // explanation, in plain language (no PTR/reverse-DNS jargon), so a self-declared name
      // is never read as a site the visitor came from. Shared by both feed surfaces.
      netTip:
        'This name comes from the visitor’s IP address, not their browser. It’s what the '
        + 'network that owns the IP calls itself — looked up from the IP, and not confirmed '
        + 'by Agentimus, so it may not be a real website you can open.',
      // The per-day report modal. The page itself never reflows; clicking a bar
      // opens this focused overlay with the day's breakdown + full request log.
      dayModal: { open: false, loading: false, error: '', date: '', total: 0, rows: [], capped: false },
      // The Traffic-from-AI twin of dayModal — same dialog conventions, fed by
      // /activity/ai-day (source → landing-page pairings; days are the finest
      // "when" stored, so there are no per-visit times).
      aiDay: { open: false, loading: false, error: '', date: '', hits: 0, rows: [], rowCount: 0, capped: false },
      aiDayScrollMore: false,
      dayScrollMore: false,
      // Whether each breakdown column is unfolded past its top-N summary (per day).
      dayExpand: { clients: false, endpoints: false },
      // Styled hover tooltip above the bars.
      tip: { show: false, day: null, x: 0, caret: 0 },
      refTip: { show: false, day: null, x: 0, caret: 0 },
      // Styled hover tooltip for long inline values (a full User-Agent). position:fixed
      // so the scrolling request feed / day modal never clips it — replaces the native
      // title="…" bubble with the same dark look as the chart tooltip.
      // Same styled bubble, for the unverified-network hint ({@see netTip}) — a custom
      // tooltip rather than a native title="…", so it matches the UA/chart tooltips.
      netHint: { show: false, x: 0, y: 0, caret: 16, below: false },
    };
  },
  mounted() {
    window.addEventListener('resize', this.updateFeedHint);
    this.$nextTick(this.updateFeedHint);
    // Scrolling drops the chart and network bubbles like it drops the UA one.
    this._tipUnguards = [
      tipGuard.register(this.hideTip),
      tipGuard.register(this.hideRefTip),
      tipGuard.register(this.hideNetHint),
    ];
  },
  beforeUnmount() {
    window.removeEventListener('resize', this.updateFeedHint);
    if (this._unEscDay) this._unEscDay();
    if (this._unEscAiDay) this._unEscAiDay();
    (this._tipUnguards || []).forEach((off) => off());
  },
  watch: {
    recentGrouped() {
      this.$nextTick(this.updateFeedHint);
    },
  },
  computed: {
    // Public/sign-in split for the summary tiles — mirrors the Discovery hub's
    // reconciliation, so the two screens can never show different providers
    // numbers without saying why. Zero when the payload lacks the split fields.
    dashProvidersHeld() {
      const s = this.summary || {};
      if (typeof s.providersPublic !== 'number') return 0;
      return Math.max(0, (s.providers || 0) - s.providersPublic);
    },
    dashToolsHeld() {
      const s = this.summary || {};
      if (typeof s.toolsPublic !== 'number') return 0;
      return Math.max(0, (s.tools || 0) - s.toolsPublic);
    },
    // The four tiles: each number, its words, and the list behind it.
    tiles() {
      const { since, today } = this.data;
      const days = this.data.window || 30;
      const week = (this.daily[this.daily.length - 7] || {}).date || since;
      const t = this.totals;
      return [
        { n: t.today, label: 'today', to: readsLink(t.today, { from: today, to: today, words: 'Requests answered today' }) },
        { n: t.week, label: '7 days', to: readsLink(t.week, { from: week, to: today, words: 'Requests answered in the last 7 days' }) },
        { n: t.month, label: `${days} days`, to: readsLink(t.month, { from: since, to: today, words: `Requests answered in the last ${days} days` }) },
        { n: t.agents, label: `clients, ${days} days`, to: t.agents > 0 ? { tab: 'dashboard', anchor: 'ar-act-clients' } : null },
      ];
    },
    recordsKept() {
      return recordsKept(this.data);
    },
    ipsKept() {
      return ipsKept(this.data);
    },
    totals() {
      return this.data.totals || { today: 0, week: 0, month: 0, all: 0, agents: 0 };
    },
    daily() {
      return this.data.daily || [];
    },
    byAgent() {
      return this.decorateRank(this.data.byAgent);
    },
    byEndpoint() {
      return this.decorateRank(this.data.byEndpoint);
    },
    // The half-window length the trend arrows compare (and their tooltips cite).
    trendHalfDays() {
      return Math.floor((this.data.window || 30) / 2);
    },
    // Traffic AI sent you (humans arriving from ChatGPT/Perplexity/… — the mirror
    // of the bot log above).
    referrals() {
      return this.data.referrals || null;
    },
    refTotals() {
      return (this.referrals && this.referrals.totals) || { today: 0, window: 0 };
    },
    refSources() {
      return (this.referrals && this.referrals.bySource) || [];
    },
    refPages() {
      return (this.referrals && this.referrals.topPages) || [];
    },
    // Per-day AI-referral breakdown (newest first), each day carrying its
    // source → page rows. The day is the finest "when" the store keeps. The full,
    // expandable list lives on the AI traffic screen; here it only feeds the sparkline.
    refDaily() {
      return (this.referrals && this.referrals.daily) || [];
    },
    // The five that fit a summary card. The rest are one click away.
    refTopSources() {
      return this.refSources.slice(0, 5);
    },
    refTopPages() {
      return this.refPages.slice(0, 5);
    },
    /**
     * A continuous day series for the sparkline, oldest → newest. The store returns ONLY
     * days that had a visit, so a quiet week would otherwise draw as a solid wall of bars
     * with the gaps closed up — the shape of the month would be a lie. Zero-fill it.
     * Walked back from the site's own today, by calendar arithmetic on the UTC face.
     */
    refSpark() {
      const byDate = new Map(this.refDaily.map((d) => [d.date, d.hits]));
      const days = this.data.window || 30;
      const today = new Date(`${siteToday()}T00:00:00Z`);
      const out = [];
      for (let i = days - 1; i >= 0; i--) {
        const dt = new Date(Date.UTC(today.getUTCFullYear(), today.getUTCMonth(), today.getUTCDate() - i));
        const date = dt.toISOString().slice(0, 10);
        out.push({ date, hits: byDate.get(date) || 0 });
      }
      return out;
    },
    refSparkMax() {
      return Math.max(1, ...this.refSpark.map((d) => d.hits));
    },
    refSparkAria() {
      return `AI-referred visits per day over the last ${this.refSpark.length} days, ${this.refTotals.window} in total`;
    },
    // Counted server-side over the whole window. refSources is the leaderboard, capped
    // at 8, so its length would under-report a site that hears from more sources.
    refSourceCount() {
      return this.referrals && typeof this.referrals.sourceCount === 'number'
        ? this.referrals.sourceCount
        : this.refSources.length;
    },
    // Only used to word the link through to the full report — the diagnostic itself
    // lives on the AI traffic screen now.
    unknownOn() {
      return !!(this.data.unknownSources && this.data.unknownSources.enabled);
    },
    recent() {
      return this.data.recent || [];
    },
    // Already grouped by the server's query (client + address + UA, newest first,
    // each with its hit count) — grouping here, after a 50-hit cut, let one burst
    // fill the card.
    recentGrouped() {
      return this.recent.map((r) => ({ ...r, network: r.network || '', verdict: r.verdict || 0, count: r.hits || 1 }));
    },
    // Whether any recent row carries an owning network — the "Identify every bot" column only
    // appears when there's data for it, so a default install shows a plain table.
    hasNetwork() {
      return this.recentGrouped.some((r) => r.network);
    },
    maxDaily() {
      return Math.max(1, ...this.daily.map((d) => d.hits));
    },
    maxAgent() {
      return Math.max(1, ...this.byAgent.map((a) => a.hits));
    },
    maxEndpoint() {
      return Math.max(1, ...this.byEndpoint.map((e) => e.hits));
    },
    // The bar highlighted while its report is open.
    selectedDay() {
      return this.dayModal.open ? this.dayModal.date : null;
    },
    // The chart record for the open day — instant breakdown (clients/endpoints +
    // distinct counts) while the full log loads.
    modalDetail() {
      if (!this.dayModal.date) return null;
      return this.daily.find((d) => d.date === this.dayModal.date) || null;
    },
    // Full per-day breakdown, derived from the already-loaded request log (each row
    // carries its client + endpoint) — so "+N more" can unfold the complete list
    // with no extra fetch. On a capped day (>500 hits) this covers the rows we hold.
    fullDayClients() {
      return this.tallyDay('agent');
    },
    fullDayEndpoints() {
      return this.tallyDay('endpoint');
    },
    // What each column renders: the full list when expanded, else the top-N summary.
    shownClients() {
      if (!this.modalDetail) return [];
      return this.dayExpand.clients ? this.fullDayClients : this.modalDetail.clients;
    },
    shownEndpoints() {
      if (!this.modalDetail) return [];
      return this.dayExpand.endpoints ? this.fullDayEndpoints : this.modalDetail.endpoints;
    },
    // Days with activity — the set the modal's prev/next/dropdown move through.
    hitDays() {
      return this.daily.filter((d) => d.hits > 0);
    },
    dayNavIndex() {
      return this.hitDays.findIndex((d) => d.date === this.dayModal.date);
    },
    dayHasPrev() {
      return this.dayNavIndex > 0;
    },
    dayHasNext() {
      return this.dayNavIndex >= 0 && this.dayNavIndex < this.hitDays.length - 1;
    },
    hitDaysDesc() {
      return this.hitDays.slice().reverse();
    },
    // Options for the day picker (custom SelectMenu): newest first, each labelled with
    // its date and hit count — the same text the old native <option>s carried.
    dayOptions() {
      return this.hitDaysDesc.map((d) => ({
        value: d.date,
        label: `${this.dateLabel(d.date)} · ${this.num(d.hits)} ${d.hits === 1 ? 'request' : 'requests'}`,
      }));
    },
    // ---- AI-traffic day modal (the endpoint-activity modal's twin) ----------
    aiHitDays() {
      return this.refSpark.filter((d) => d.hits > 0);
    },
    aiDayIndex() {
      return this.aiHitDays.findIndex((d) => d.date === this.aiDay.date);
    },
    aiDayHasPrev() {
      return this.aiDayIndex > 0;
    },
    aiDayHasNext() {
      return this.aiDayIndex >= 0 && this.aiDayIndex < this.aiHitDays.length - 1;
    },
    aiDayOptions() {
      return this.aiHitDays
        .slice()
        .reverse()
        .map((d) => ({
          value: d.date,
          label: `${this.dateLabel(d.date)} · ${this.num(d.hits)} ${d.hits === 1 ? 'visit' : 'visits'}`,
        }));
    },
  },
  methods: {
    // Counts with grouped digits: 16,396, as the cards above write them.
    num(v) {
      return (Number(v) || 0).toLocaleString('en-US');
    },
    clientLink,
    // A ranked row's own requests, over the days the row counts.
    rankLink(count, only, name) {
      const days = this.data.window || 30;
      return readsLink(count, { from: this.data.since, to: this.data.today, only, words: `Requests answered in the last ${days} days: ${name}` })
        || { tab: 'log', log: only };
    },
    surfaceName,
    shortTitle,
    readablePath,
    isRenamed,
    tileIcon,
    barHeight(hits) {
      const h = Math.round((hits / this.maxDaily) * 100);
      return `${hits > 0 ? Math.max(8, h) : 2}%`;
    },
    topClientsText(d) {
      return (d.clients || []).slice(0, 3).map((t) => `${t.label} ${this.num(t.hits)}`).join(' · ');
    },
    barAria(d) {
      const noun = d.hits === 1 ? 'request' : 'requests';
      return d.hits
        ? `${this.dateLabel(d.date)}: ${this.num(d.hits)} ${noun}. Select to open this day's report.`
        : `${this.dateLabel(d.date)}: no requests.`;
    },
    // ---- Day-report modal (the only thing a bar click changes) -----------------
    selectDay(d) {
      if (d.hits) this.openDay(d.date);
    },
    openDay(date) {
      this.loadDay(date);
      // Esc is caught at the document, not just the panel: with backdrop-click
      // close removed, a stray outside click parks focus off the dialog and a
      // panel-scoped keydown would never hear the key. On the shared dialog
      // stack, so a dialog opened over it takes the key first.
      if (this._unEscDay) this._unEscDay();
      this._unEscDay = bindDocEsc(() => this.closeDayModal(), () => this.$refs.dayDialog);
      this.$nextTick(() => {
        const el = this.$refs.dayDialog;
        if (el) el.focus();
      });
    },
    // Tally the loaded day-log rows by a field into busiest-first {label, hits}.
    tallyDay(field) {
      const counts = new Map();
      for (const r of (this.dayModal.rows || [])) {
        const label = (r && r[field]) || '';
        counts.set(label, (counts.get(label) || 0) + 1);
      }
      return Array.from(counts, ([label, hits]) => ({ label, hits })).sort((a, b) => b.hits - a.hits);
    },
    // Load (or switch to) a day inside the open modal. Guards a stale response.
    async loadDay(date) {
      this.dayModal = { open: true, loading: true, error: '', date, total: 0, rows: [], capped: false };
      this.dayScrollMore = false;
      this.dayExpand = { clients: false, endpoints: false };
      // Back to the top NOW, not after the fetch: the breakdown swaps to the new
      // day instantly (chart data), and the busy state lives up there — a reader
      // parked deep in the old day's request list would otherwise see nothing
      // happen until the rows arrive.
      this.$nextTick(() => {
        const el = this.$refs.dayScroll;
        if (el) el.scrollTop = 0;
      });
      if (!this.api || !this.api.getActivityDay) {
        this.dayModal.loading = false;
        this.dayModal.error = 'Unable to load requests in this context.';
        return;
      }
      try {
        const res = await this.api.getActivityDay(date);
        if (!this.dayModal.open || this.dayModal.date !== date) return;
        this.dayModal.rows = res.rows || [];
        this.dayModal.total = res.total || 0;
        this.dayModal.capped = !!res.capped;
      } catch (e) {
        if (this.dayModal.open && this.dayModal.date === date) {
          this.dayModal.error = (e && e.message) || 'Failed to load requests.';
        }
      } finally {
        if (this.dayModal.open && this.dayModal.date === date) this.dayModal.loading = false;
        this.$nextTick(() => this.updateDayScrollHint());
      }
    },
    closeDayModal() {
      this.dayModal.open = false;
      if (this._unEscDay) this._unEscDay();
      this._unEscDay = null;
    },
    stepDay(delta) {
      const i = this.dayNavIndex;
      if (i < 0) return;
      const next = this.hitDays[i + delta];
      if (next) this.loadDay(next.date);
    },
    // ---- AI-traffic day modal (same conventions as the endpoint one) ----------
    openAiDay(d) {
      if (!d.hits) return;
      this.loadAiDay(d.date);
      if (this._unEscAiDay) this._unEscAiDay();
      this._unEscAiDay = bindDocEsc(() => this.closeAiDay(), () => this.$refs.aiDayDialog);
      this.$nextTick(() => {
        const el = this.$refs.aiDayDialog;
        if (el) el.focus();
      });
    },
    async loadAiDay(date) {
      this.aiDay = { open: true, loading: true, error: '', date, hits: 0, rows: [], rowCount: 0, capped: false };
      if (!this.api || !this.api.getAiTrafficDay) {
        this.aiDay.loading = false;
        this.aiDay.error = 'Unable to load visits in this context.';
        return;
      }
      try {
        // Always the full day (bounded at 200 server-side): the dialog scrolls,
        // so a "Show All" click between the reader and the tail is pure friction.
        const res = await this.api.getAiTrafficDay(date, { full: 1 });
        if (!this.aiDay.open || this.aiDay.date !== date) return;
        this.aiDay.hits = res.hits || 0;
        this.aiDay.rows = res.rows || [];
        this.aiDay.rowCount = res.rowCount || 0;
        this.aiDay.capped = !!res.capped;
      } catch (e) {
        if (this.aiDay.open && this.aiDay.date === date) {
          this.aiDay.error = (e && e.message) || 'Failed to load visits.';
        }
      } finally {
        if (this.aiDay.open && this.aiDay.date === date) this.aiDay.loading = false;
        this.$nextTick(() => this.updateAiDayScrollHint());
      }
    },
    onAiDayScroll() {
      this.updateAiDayScrollHint();
    },
    updateAiDayScrollHint() {
      const el = this.$refs.aiDayScroll;
      this.aiDayScrollMore = !!el && el.scrollHeight - el.scrollTop - el.clientHeight > 4;
    },
    scrollAiDayBody() {
      const el = this.$refs.aiDayScroll;
      if (!el) return;
      const reduce = window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches;
      el.scrollBy({ top: Math.round(el.clientHeight * 0.8), behavior: reduce ? 'auto' : 'smooth' });
    },
    closeAiDay() {
      this.aiDay.open = false;
      if (this._unEscAiDay) this._unEscAiDay();
      this._unEscAiDay = null;
    },
    stepAiDay(delta) {
      const i = this.aiDayIndex;
      if (i < 0) return;
      const next = this.aiHitDays[i + delta];
      if (next) this.loadAiDay(next.date);
    },
    onDayScroll() {
      this.updateDayScrollHint();
    },
    updateDayScrollHint() {
      const el = this.$refs.dayScroll;
      this.dayScrollMore = !!el && el.scrollHeight - el.scrollTop - el.clientHeight > 4;
    },
    scrollDayBody() {
      const el = this.$refs.dayScroll;
      if (!el) return;
      const reduce = window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches;
      el.scrollBy({ top: Math.round(el.clientHeight * 0.8), behavior: reduce ? 'auto' : 'smooth' });
    },
    // ---- Styled hover tooltip --------------------------------------------------
    showTip(d, ev) {
      const bar = ev.currentTarget;
      // Scroll-induced mouseenters wait for a real mouse move (see tipGuard).
      if (tipGuard.suppress(ev, bar, () => this.showTip(d, { currentTarget: bar, type: 'retry' }))) return;
      this.tip.day = d;
      this.tip.show = true;
      const wrap = this.$refs.sparkWrap;
      if (wrap && bar) {
        const w = wrap.getBoundingClientRect();
        const b = bar.getBoundingClientRect();
        this.tip.x = b.left + b.width / 2 - w.left;
      }
      this.$nextTick(() => this.positionTip(bar));
    },
    hideTip() {
      this.tip.show = false;
    },
    // The AI-traffic sparkline's styled tooltip — same mechanics as showTip/
    // positionTip, its own wrap/element/state because the two charts live in
    // different cards and can in principle be hovered in quick succession.
    showRefTip(d, ev) {
      const bar = ev.currentTarget;
      if (tipGuard.suppress(ev, bar, () => this.showRefTip(d, { currentTarget: bar, type: 'retry' }))) return;
      this.refTip.day = d;
      this.refTip.show = true;
      const wrap = this.$refs.refSparkWrap;
      if (wrap && bar) {
        const w = wrap.getBoundingClientRect();
        const b = bar.getBoundingClientRect();
        this.refTip.x = b.left + b.width / 2 - w.left;
      }
      this.$nextTick(() => {
        const tipEl = this.$refs.refTipEl;
        if (!wrap || !tipEl || !bar) return;
        const w = wrap.getBoundingClientRect();
        const b = bar.getBoundingClientRect();
        const tw = tipEl.offsetWidth;
        const pad = 6;
        const center = b.left + b.width / 2 - w.left;
        const half = tw / 2;
        const x = Math.max(half + pad, Math.min(center, w.width - half - pad));
        this.refTip.x = x;
        this.refTip.caret = Math.max(10, Math.min(center - (x - half), tw - 10));
      });
    },
    hideRefTip() {
      this.refTip.show = false;
    },
    positionTip(bar) {
      const wrap = this.$refs.sparkWrap;
      const tipEl = this.$refs.tipEl;
      if (!wrap || !tipEl || !bar) return;
      const w = wrap.getBoundingClientRect();
      const b = bar.getBoundingClientRect();
      const tw = tipEl.offsetWidth;
      const pad = 6;
      const center = b.left + b.width / 2 - w.left;
      const half = tw / 2;
      const x = Math.max(half + pad, Math.min(center, w.width - half - pad));
      this.tip.x = x;
      this.tip.caret = Math.max(10, Math.min(center - (x - half), tw - 10));
    },
    // A shown network is only *confirmed* when its hit forward-confirmed (verdict 1 — a
    // real, verifiable engine). Any other network is just the visitor IP's self-declared
    // reverse-DNS (PTR) name: it may not even resolve forward, so flag it as unverified
    // rather than let it read like a site the visitor came from.
    netUnverified(r) {
      return !!(r && r.network) && 1 !== r.verdict;
    },
    // Show/hide the styled hint bubble for an unverified network chip. Positioned off the
    // hovered chip's rect (fixed viewport), same measure-and-clamp as showUaTip so the box
    // never overflows and the caret keeps pointing at the chip. Content is the static netTip.
    showNetHint(ev) {
      const el = ev.currentTarget;
      if (tipGuard.suppress(ev, el, () => this.showNetHint({ currentTarget: el, type: 'retry' }))) return;
      const rect = el.getBoundingClientRect();
      const below = rect.top < 96; // not enough room above → drop below.
      const anchor = rect.left + 16;
      this.netHint = {
        show: true,
        x: Math.max(rect.left, 12),
        y: below ? rect.bottom + 8 : rect.top - 8,
        caret: 16,
        below,
      };
      this.$nextTick(() => {
        const el = this.$refs.netHintEl;
        if (!el) return;
        const w = el.offsetWidth;
        const x = Math.max(12, Math.min(this.netHint.x, window.innerWidth - w - 12));
        this.netHint.x = x;
        this.netHint.caret = Math.max(12, Math.min(anchor - x, w - 16));
      });
    },
    hideNetHint() {
      this.netHint.show = false;
    },
    // Attach a growth/down delta to each breakdown row, once per data change, so the
    // template stays declarative (Top clients / By endpoint).
    decorateRank(list) {
      return (list || []).map((r) => ({ ...r, delta: this.trendView(r) }));
    },
    // A calm trend indicator: a colored arrow + % ONLY where there's enough signal to make
    // the claim honestly. Anything else — too few hits, no earlier baseline to compare
    // against, or movement within the dead-band — reads as a quiet "–" (no trend claimed),
    // so half-vs-half jitter on sparse/spiky bot traffic isn't dressed up as a swing.
    // The referral rows' bubble: the row's share of the window's AI visits —
    // the one number the leaderboard doesn't already show.
    refShareTip(hits) {
      const total = (this.refTotals && this.refTotals.window) || 0;
      if (!total) return `${this.num(hits)} ${1 === hits ? 'visit' : 'visits'}`;
      return `${this.num(hits)} of ${this.num(total)} readers from AI · ${Math.round((hits / total) * 100)}%`;
    },
    // The styled bubble behind a trend row: the two half-window sums the arrow
    // was computed from — real numbers, not a bare percentage to guess at.
    trendTip(r) {
      if (!r.delta || 'flat' === r.delta.dir) {
        return 'No trend claimed — steady, or too few requests to say.';
      }
      return `Recent ${this.trendHalfDays} days: ${this.num(r.recent)} · the ${this.trendHalfDays} before: ${this.num(r.earlier)}`;
    },
    trendView(r) {
      const MIN_HITS = 20; // below this, too little volume to call a trend.
      const BAND = 10;     // |change| within this reads as steady, not movement.
      const t = r ? r.trend : null;
      const hits = (r && r.hits) || 0;
      if (hits < MIN_HITS || t === null || t === undefined || Math.abs(t) <= BAND) {
        return { dir: 'flat', label: '–' };
      }
      return t > 0 ? { dir: 'up', label: `↑ ${t}%` } : { dir: 'down', label: `↓ ${Math.abs(t)}%` };
    },
    // ---- Formatting ------------------------------------------------------------
    listMax(list) {
      return Math.max(1, ...(list || []).map((x) => x.hits));
    },
    pct(hits, max) {
      return `${Math.max(2, Math.round((hits / max) * 100))}%`;
    },
    // The site's own display formats and timezone (Settings → General).
    dateLabel(date) {
      const dt = new Date(`${date}T00:00:00Z`);
      if (Number.isNaN(dt.getTime())) return date;
      return formatDay(date);
    },
    exactTime(iso) {
      const dt = new Date(iso);
      if (Number.isNaN(dt.getTime())) return '';
      return formatTime(dt);
    },
    exactStamp(iso) {
      const dt = new Date(iso);
      if (Number.isNaN(dt.getTime())) return iso;
      return formatStamp(dt);
    },
    ago(iso) {
      return relTimeShort(new Date(iso).getTime());
    },
    // ---- Recent feed scroll cue ------------------------------------------------
    async confirmClear() {
      const ok = await confirm({
        title: 'Clear the Activity Log?',
        message: 'This permanently deletes the entire AI activity log. This cannot be undone.',
        confirmLabel: 'Clear Log',
        cancelLabel: 'Cancel',
        tone: 'danger',
      });
      if (ok) this.$emit('clear');
    },
    onFeedScroll() {
      this.updateFeedHint();
    },
    updateFeedHint() {
      const el = this.$refs.feedScroll;
      this.feedMore = !!el && el.scrollHeight - el.scrollTop - el.clientHeight > 4;
    },
    scrollFeed() {
      const el = this.$refs.feedScroll;
      if (!el) return;
      const reduce = window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches;
      el.scrollBy({ top: Math.round(el.clientHeight * 0.8), behavior: reduce ? 'auto' : 'smooth' });
    },
  },
};
</script>

<template>
  <div class="ar-act">
    <!-- At-a-glance summary (clickable → jumps to the relevant tab) -->
    <!-- Readiness isn't a tile here — it's the rail's AEO/GEO card, which owns the score
         and rungs. Repeating "19/19 · 100%" beside a "91" gauge just shows two readiness
         numbers. These three describe the agent SURFACE instead. -->

    <!-- First load in flight: show a skeleton, not the empty state. -->
    <template v-if="!loaded">
      <section class="ar-card" aria-busy="true">
        <h2 class="ar-card__title">AI Activity</h2>
        <p class="ar-card__lead">Loading recent activity…</p>
        <div class="ar-skel">
          <div class="ar-skel__tiles">
            <span class="ar-skel__box"></span>
            <span class="ar-skel__box"></span>
            <span class="ar-skel__box"></span>
            <span class="ar-skel__box"></span>
          </div>
          <span class="ar-skel__line" style="width: 88%"></span>
          <span class="ar-skel__line" style="width: 72%"></span>
          <span class="ar-skel__line" style="width: 80%"></span>
        </div>
      </section>
    </template>

    <!-- Logging disabled -->
    <section v-else-if="data.enabled === false" class="ar-card">
      <h2 class="ar-card__title">AI Activity</h2>
      <p class="ar-card__lead">
        Activity logging is off. Enable <strong>Record AI activity &amp; referrals</strong> on the
        Visit Log card under Settings → Reports & Data, and this screen starts recording which
        AI tools and crawlers fetch your site&rsquo;s AI files.
      </p>
    </section>

    <template v-else>
      <!-- Overview: totals + chart -->
      <section class="ar-card">
        <!-- Ruled head: the lead keeps its tight old spot under the title, the
             buttons sit centered at the right, and the masthead rule lives on
             the HEAD's own bottom edge — full card width, always below the
             buttons, never stopping short at the text column. -->
        <div class="ar-card__head ar-card__head--ruled">
          <div>
            <div class="ar-act-titlerow">
              <h2 class="ar-card__title">AI Activity</h2>
              <span v-if="live" class="ar-live-mark" v-tip="`Auto-refresh is on — these stats update on their own. Refresh forces an update now.`">
                <span class="ar-live-mark__dot" aria-hidden="true"></span>Auto-refresh
              </span>
            </div>
            <Short class="ar-card__lead" short="Who requested what: AI assistants, crawlers and browsers.">
              {{ ipsKept }} {{ recordsKept }}
            </Short>
          </div>
          <div class="ar-act-controls">
            <!-- data-reserve holds the busy label's width from the start, so the
                 Refresh → Refreshing… swap never rewraps the lead beside it. -->
            <button type="button" class="ar-btn ar-btn--ghost ar-btn--reserve" data-reserve="Refreshing…" :disabled="refreshing" @click="$emit('refresh')">
              <span>{{ refreshing ? 'Refreshing…' : 'Refresh' }}</span>
            </button>
            <button type="button" class="ar-btn ar-btn--danger" @click="confirmClear">Clear Log</button>
          </div>
        </div>

        <div class="ar-wd-stats ar-act-stats ar-act-stats--4">
          <component
            :is="t.to ? 'button' : 'div'"
            v-for="t in tiles"
            :key="t.label"
            :type="t.to ? 'button' : null"
            class="ar-wd-stat"
            :class="{ 'is-go': t.to }"
            @click="t.to && $emit('navigate', t.to)"
          ><strong>{{ num(t.n) }}</strong><span>{{ t.label }}</span></component>
        </div>

        <div class="ar-act-sparkwrap" ref="sparkWrap">
          <!-- On phones the chart keeps its bars touch-wide and scrolls sideways
               (opening at the newest days) instead of squeezing 30 targets into
               one screen; wider screens fit as before. -->
          <div class="ar-act-sparkscroll">
          <div class="ar-act-spark" role="group" aria-label="Requests per day — select a day to open its report" @mouseleave="hideTip">
            <button
              v-for="(d, i) in daily"
              :key="i"
              type="button"
              class="ar-act-bar"
              :class="{ 'is-active': selectedDay === d.date }"
              :aria-label="barAria(d)"
              @click="selectDay(d)"
              @mouseenter="showTip(d, $event)"
              @focus="showTip(d, $event)"
              @blur="hideTip"
            >
              <span class="ar-act-bar__fill" :class="{ 'is-zero': d.hits === 0 }" :style="{ height: barHeight(d.hits) }"></span>
            </button>
          </div>
          </div>
          <transition name="ar-tip">
            <div
              v-if="tip.show && tip.day"
              ref="tipEl"
              class="ar-act-tip"
              :style="{ transform: 'translateX(calc(' + tip.x + 'px - 50%))' }"
              role="tooltip"
              aria-hidden="true"
            >
              <span class="ar-act-tip__date">{{ dateLabel(tip.day.date) }}</span>
              <span class="ar-act-tip__hits">{{ num(tip.day.hits) }} {{ tip.day.hits === 1 ? 'request' : 'requests' }}</span>
              <span v-if="tip.day.hits" class="ar-act-tip__top">{{ topClientsText(tip.day) }}</span>
              <span class="ar-act-tip__caret" :style="{ left: tip.caret + 'px' }"></span>
            </div>
          </transition>
        </div>
        <p class="ar-act-sparkcap">Requests per day · last {{ daily.length }} days · click a bar for that day's report</p>
      </section>

      <!-- Overall breakdown (whole window — static). Two free-standing cards,
           direct children of the .ar-act grid so its gap separates them;
           endpoints first (what was fetched says more than who fetched it). -->
      <section class="ar-card">
        <h2 class="ar-card__title">Most Requested <span class="ar-card__tag">Last {{ data.window || 30 }} days</span></h2>
        <!-- The arrow claim must match what trend_pct actually computes: the
             two HALVES of this window, not this window vs the one before. -->
        <p class="ar-card__lead">
          What gets read — requests for each one, busiest first. The arrow
          compares the recent {{ trendHalfDays }} days with the {{ trendHalfDays }} before; hover a
          row for the numbers behind it.
        </p>
        <!-- Each row drills into the Request Log, pre-filtered to its endpoint —
             every hit behind the number, with client and verdict. -->
        <ul v-if="byEndpoint.length" class="ar-act-rank ar-act-rank--trend">
          <li v-for="e in byEndpoint" :key="e.label">
            <button
              type="button"
              class="ar-act-rank__btn"
              :aria-label="`Open the Request Log filtered to ${surfaceName(e.label)}`"
              @click="$emit('navigate', rankLink(e.hits, { endpoint: e.label }, surfaceName(e.label)))"
              @mouseenter="showUaTip($event, trendTip(e), 'Click for every request', 'cursor')"
              @mouseleave="hideUaTip"
            >
              <!-- ⛔ surfaceName(), never the raw key: `rest:discovery` carries a prefix we
                   invented and `markdown` is every .md twin rolled into one row — neither
                   is a thing the owner has seen. The raw key rides the title so a
                   developer can still match a row back to the database. -->
              <span class="ar-act-rank__label"><code v-tip="isRenamed(e.label) ? e.label : null">{{ surfaceName(e.label) }}</code></span>
              <span class="ar-act-delta" :class="'is-' + e.delta.dir">{{ e.delta.label }}</span>
              <span class="ar-act-rank__track"><span class="ar-act-rank__bar" :style="{ width: pct(e.hits, maxEndpoint) }"></span></span>
              <span class="ar-act-rank__n">{{ num(e.hits) }}</span>
            </button>
          </li>
        </ul>
        <p v-else class="ar-wd-empty">
          No requests yet. Your guide files are live and waiting — crawlers usually find them
          within a day or two, and every read counts up here. Worth a look tomorrow.
        </p>
      </section>

      <!-- ⭐ Named so the Audience card's "N different clients" row can land here:
           that number counts the clients, this card is where they are listed. -->
      <section id="ar-act-clients" class="ar-card">
        <h2 class="ar-card__title">Top Clients <span class="ar-card__tag"><template v-if="totals.agents > byAgent.length">Busiest {{ byAgent.length }} of {{ num(totals.agents) }} · </template>Last {{ data.window || 30 }} days</span></h2>
        <p class="ar-card__lead">
          Who does the reading — the clients behind those requests: AI assistants, crawlers and browsers,
          busiest first. Names are what each client declares about itself — where a name could be
          checked, the row says how many of its requests really were that client.
        </p>
        <!-- Same drill-down: the Request Log filtered to this client — what one
             bot actually fetches, the intersection that screen was built for. -->
        <ul v-if="byAgent.length" class="ar-act-rank ar-act-rank--trend">
          <li v-for="a in byAgent" :key="a.label">
            <button
              type="button"
              class="ar-act-rank__btn"
              :aria-label="`Open the Request Log filtered to ${a.label}`"
              @click="$emit('navigate', rankLink(a.hits, { agent: a.label }, a.label))"
              @mouseenter="showUaTip($event, trendTip(a), 'Click for every request', 'cursor')"
              @mouseleave="hideUaTip"
            >
              <span class="ar-act-rank__label">{{ a.label }}</span>
              <span class="ar-act-delta" :class="'is-' + a.delta.dir">{{ a.delta.label }}</span>
              <span class="ar-act-rank__track"><span class="ar-act-rank__bar" :style="{ width: pct(a.hits, maxAgent) }"></span></span>
              <span class="ar-act-rank__n">{{ num(a.hits) }}</span>
            </button>
            <!-- ⭐ Who was really there. The count above is who was CLAIMED: a
                 name anyone can type. This line is what the identity check
                 found — in the Request Log's own words, each number a door to
                 the Log filtered to exactly those requests. Shown only where
                 something was proven either way; a client nobody could check
                 keeps a clean row rather than a line of zeros. -->
            <p v-if="a.verified || a.spoofed" class="ar-act-split">
              <button v-if="a.verified" type="button" class="ar-act-split__n" @click="$emit('navigate', { tab: 'log', log: { agent: a.label, verdict: '1', from: data.since, to: data.today } })">{{ num(a.verified) }} verified</button>
              <button v-if="a.unchecked" type="button" class="ar-act-split__n" @click="$emit('navigate', { tab: 'log', log: { agent: a.label, verdict: '0', from: data.since, to: data.today } })">{{ num(a.unchecked) }} unchecked</button>
              <button v-if="a.spoofed" type="button" class="ar-act-split__n is-bad" @click="$emit('navigate', { tab: 'log', log: { agent: a.label, verdict: '2', from: data.since, to: data.today } })">{{ num(a.spoofed) }} spoofed<template v-if="a.spoofedRefused"> ({{ a.spoofedRefused === a.spoofed ? 'all' : num(a.spoofedRefused) }} refused)</template></button>
            </p>
          </li>
        </ul>
        <p v-else class="ar-wd-empty">
          No readers to name yet. The first crawler or assistant that reads your site will
          appear here — GPTBot, ClaudeBot, PerplexityBot and the rest, each by name, busiest first.
        </p>
      </section>

      <!-- Traffic from AI — one report card: magnitude (KPIs), composition
           (top sources + pages), and the timeline drill-down (which source →
           which page, by day). All from the same aggregate-by-day store. -->

      <!-- Recent requests (latest, live — static) -->
      <section class="ar-card">
        <h2 class="ar-card__title">
          Recent Requests
          <span v-if="recent.length" class="ar-card__tag">Latest {{ recent.length }}</span>
        </h2>
        <p class="ar-card__lead">
          Latest activity across all days. Identified from the User-Agent — major AI crawlers self-identify;
          scripts and anonymous clients may not. Repeat requests are grouped. Your own logged-in visits aren't recorded.
        </p>
        <div v-if="recentGrouped.length" class="ar-act-feedwrap">
          <div ref="feedScroll" class="ar-act-reqs" @scroll="onFeedScroll">
            <table class="ar-act-table ar-act-table--cards">
              <thead>
                <tr>
                  <th scope="col">Client</th>
                  <th scope="col">Address</th>
                  <th v-if="hasNetwork" scope="col">Network</th>
                  <th scope="col">User-Agent</th>
                  <th scope="col">Requests</th>
                  <th scope="col">Last request</th>
                </tr>
              </thead>
              <tbody>
                <tr v-for="(r, i) in recentGrouped" :key="i">
                  <td class="ar-act-table__agent" data-label="Client"><button type="button" class="ar-act-client" :aria-label="`See every request from ${r.agent}`" @click="$emit('navigate', clientLink(r.agent))">{{ r.agent }}</button></td>
                  <td data-label="Address"><code class="ar-act-feed__ep" v-tip="isRenamed(r.endpoint) ? r.endpoint : null">{{ surfaceName(r.endpoint) }}</code></td>
                  <td v-if="hasNetwork" data-label="Network">
                    <svg class="ar-cardico" viewBox="0 0 24 24" aria-hidden="true"><circle cx="12" cy="12" r="8.5" /><path d="M3.5 12h17" /><path d="M12 3.5c2.6 2.5 2.6 14.5 0 17-2.6-2.5-2.6-14.5 0-17z" /></svg>
                    <span
                      v-if="r.network"
                      class="ar-act-feed__net"
                      :class="{ 'is-unverified': netUnverified(r) }"
                      @mouseenter="netUnverified(r) && showNetHint($event)"
                      @mouseleave="hideNetHint"
                    >{{ r.network }}<span v-if="netUnverified(r)" class="ar-act-feed__net-mark" aria-label="unverified">?</span></span>
                    <span v-else class="ar-act-table__dash" aria-label="not identified">—</span>
                  </td>
                  <td class="ar-act-table__uacol" data-label="User-Agent">
                    <code v-if="r.ua" class="ar-act-feed__ua is-copyable" :aria-label="r.ua" @mouseenter="showUaTip($event, r.ua)" @mouseleave="hideUaTip" @click.stop="copyUa(r.ua)">{{ r.ua }}</code>
                    <span v-else class="ar-act-feed__ua is-empty">no User-Agent</span>
                  </td>
                  <td data-label="Requests" :class="{ 'is-empty-cell': r.count <= 1 }"><span class="ar-act-feed__count" v-tip="r.count > 1 ? `${num(r.count)} requests` : null">{{ r.count > 1 ? '×' + num(r.count) : '' }}</span></td>
                  <td class="ar-act-table__at" data-label="Last request"><svg class="ar-cardico" viewBox="0 0 24 24" aria-hidden="true"><circle cx="12" cy="12" r="8.5" /><path d="M12 7.5V12l3 2" /></svg>{{ ago(r.at) }}</td>
                </tr>
              </tbody>
            </table>
          </div>
          <div class="ar-act-feedfade" :class="{ 'is-visible': feedMore }">
            <button
              type="button"
              class="ar-act-feedfade__btn"
              :disabled="!feedMore"
              aria-label="Scroll down for more requests"
              @click="scrollFeed"
            >
              <svg viewBox="0 0 16 16" class="ar-act-feedfade__chev" width="15" height="15" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M4 6l4 4 4-4" /></svg>
            </button>
          </div>
        </div>
        <p v-else class="ar-wd-empty">
          No requests recorded yet — the first crawler or AI assistant to fetch one of them appears here.
        </p>

        <!-- The same relationship the card above has to the AI traffic screen: this is a
             capped, unfiltered slice of what the Request log holds in full. Naming the
             destination rather than reusing "See the Full Report" — two links to two
             different screens must not read as the same link. -->
        <p class="ar-card__more">
          <button type="button" class="ar-linkbtn" @click="$emit('navigate', { tab: 'log', log: {} })">
            Open the Request Log
            <svg viewBox="0 0 16 16" width="13" height="13" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M6 4l4 4-4 4" /></svg>
          </button>
          <span class="ar-card__morenote">every request, filterable by client, address, network and date</span>
        </p>
      </section>
    </template>

    <!-- Day report: a focused overlay; the page behind never reflows. -->
    <Teleport to="body">
      <transition name="ar-modal">
        <!-- No backdrop-click close (Heera, 2026-07-13): a stray click while
             scanning a day's rows would silently drop the report. Esc and the
             Close button remain the two deliberate ways out. -->
        <div v-if="dayModal.open" class="ar-modal">
          <div
            ref="dayDialog"
            class="ar-modal__panel ar-modal__panel--day"
            role="dialog"
            aria-modal="true"
            aria-labelledby="ar-day-title"
            tabindex="-1"
            @keydown.esc="closeDayModal"
            @keydown.left="stepDay(-1)"
            @keydown.right="stepDay(1)"
          >
            <div class="ar-modal__head">
              <div class="ar-day-head">
                <h2 id="ar-day-title" class="ar-modal__title">{{ dateLabel(dayModal.date) }}</h2>
                <div class="ar-day-nav" role="group" aria-label="Switch day">
                  <button type="button" class="ar-day-nav__btn" :disabled="!dayHasPrev || dayModal.loading" aria-label="Previous day with activity" @click="stepDay(-1)">
                    <svg viewBox="0 0 16 16" width="15" height="15" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M10 4l-4 4 4 4" /></svg>
                  </button>
                  <SelectMenu
                    class="ar-day-picker"
                    :model-value="dayModal.date"
                    :options="dayOptions"
                    aria-label="Jump to a day with activity"
                    @update:model-value="loadDay"
                  />
                  <button type="button" class="ar-day-nav__btn" :disabled="!dayHasNext || dayModal.loading" aria-label="Next day with activity" @click="stepDay(1)">
                    <svg viewBox="0 0 16 16" width="15" height="15" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M6 4l4 4-4 4" /></svg>
                  </button>
                </div>
              </div>
              <p class="ar-modal__lead">
                Everything on this day — who visited, what they requested, and every single request (exact times).
              </p>
            </div>

            <div class="ar-modal__body">
              <div ref="dayScroll" class="ar-modal__scroll" :class="{ 'is-loading': dayModal.loading }" @scroll="onDayScroll">
                <!-- Breakdown (instant, from the chart data) — but deliberately held
                     back until the request rows land too: half the report appearing
                     ahead of the other half read as inconsistent (Heera, 2026-07-13).
                     One loading state, then the whole day at once. -->
                <div v-if="modalDetail && !dayModal.loading" class="ar-daybreak">
                  <div class="ar-daybreak__col">
                    <h3 class="ar-daybreak__h">By Client <span class="ar-daybreak__n">{{ num(modalDetail.clientCount) }}</span></h3>
                    <ul class="ar-act-rank">
                      <li v-for="a in shownClients" :key="a.label">
                        <span class="ar-act-rank__label">{{ a.label }}</span>
                        <span class="ar-act-rank__track"><span class="ar-act-rank__bar" :style="{ width: pct(a.hits, listMax(shownClients)) }"></span></span>
                        <span class="ar-act-rank__n">{{ num(a.hits) }}</span>
                      </li>
                    </ul>
                    <button v-if="modalDetail.clientCount > modalDetail.clients.length" type="button" class="ar-act-more" :aria-expanded="dayExpand.clients" @click="dayExpand.clients = !dayExpand.clients">
                      <span>{{ dayExpand.clients ? 'Show Less' : '+' + (modalDetail.clientCount - modalDetail.clients.length) + ' More' }}</span>
                      <span class="ar-act-more__caret" :class="{ 'is-open': dayExpand.clients }" aria-hidden="true"></span>
                    </button>
                    <p v-if="dayExpand.clients && dayModal.capped" class="ar-act-more-note">from the last {{ dayModal.rows.length }} requests this day</p>
                  </div>
                  <div class="ar-daybreak__col">
                    <h3 class="ar-daybreak__h">Most Requested <span class="ar-daybreak__n">{{ num(modalDetail.endpointCount) }}</span></h3>
                    <ul class="ar-act-rank">
                      <li v-for="e in shownEndpoints" :key="e.label">
                        <!-- ⛔ surfaceName(), never the raw key: `rest:discovery` carries a prefix we
                   invented and `markdown` is every .md twin rolled into one row — neither
                   is a thing the owner has seen. The raw key rides the title so a
                   developer can still match a row back to the database. -->
              <span class="ar-act-rank__label"><code v-tip="isRenamed(e.label) ? e.label : null">{{ surfaceName(e.label) }}</code></span>
                        <span class="ar-act-rank__track"><span class="ar-act-rank__bar" :style="{ width: pct(e.hits, listMax(shownEndpoints)) }"></span></span>
                        <span class="ar-act-rank__n">{{ num(e.hits) }}</span>
                      </li>
                    </ul>
                    <button v-if="modalDetail.endpointCount > modalDetail.endpoints.length" type="button" class="ar-act-more" :aria-expanded="dayExpand.endpoints" @click="dayExpand.endpoints = !dayExpand.endpoints">
                      <span>{{ dayExpand.endpoints ? 'Show Less' : '+' + (modalDetail.endpointCount - modalDetail.endpoints.length) + ' More' }}</span>
                      <span class="ar-act-more__caret" :class="{ 'is-open': dayExpand.endpoints }" aria-hidden="true"></span>
                    </button>
                    <p v-if="dayExpand.endpoints && dayModal.capped" class="ar-act-more-note">from the last {{ dayModal.rows.length }} requests this day</p>
                  </div>
                </div>

                <!-- Full request log (hidden with the breakdown while loading) -->
                <div v-if="!dayModal.loading" class="ar-daylog">
                  <h3 class="ar-daybreak__h">
                    Requests
                    <span v-if="!dayModal.error" class="ar-daybreak__n">
                      {{ num(dayModal.total) }}<template v-if="dayModal.capped"> · recent {{ dayModal.rows.length }}</template>
                    </span>
                  </h3>
                  <p v-if="dayModal.error" class="ar-act-log__state is-error">{{ dayModal.error }}</p>
                  <ul v-else-if="dayModal.rows.length" class="ar-act-log">
                    <li v-for="(r, i) in dayModal.rows" :key="i">
                      <span class="ar-act-feed__agent">{{ r.agent }}</span>
                      <span class="ar-act-feed__loc">
                        <!-- Same rule as the Request Log: a row that names its page shows
                             the page alone; one without (other surfaces, rows from before
                             1.51.7) keeps the chip. -->
                        <a
                          v-if="r.path"
                          class="ar-linkbtn ar-log__page"
                          :href="r.path"
                          target="_blank"
                          rel="noopener"
                          @mouseenter="showUaTip($event, r.title || readablePath(r.path), `${readablePath(r.path)} · opens in a new tab`)"
                          @mouseleave="hideUaTip"
                        ><span class="ar-log__pagename">{{ shortTitle(r.title || readablePath(r.path)) }}</span></a>
                        <code v-else class="ar-act-feed__ep" v-tip="isRenamed(r.endpoint) ? r.endpoint : null">{{ surfaceName(r.endpoint) }}</code>
                        <span
                          v-if="r.network"
                          class="ar-act-feed__net"
                          :class="{ 'is-unverified': netUnverified(r) }"
                          @mouseenter="netUnverified(r) && showNetHint($event)"
                          @mouseleave="hideNetHint"
                        ><span class="ar-act-feed__net-lbl">from</span> {{ r.network }}<span v-if="netUnverified(r)" class="ar-act-feed__net-mark" aria-label="unverified">?</span></span>
                      </span>
                      <code v-if="r.ua" class="ar-act-feed__ua is-copyable" :aria-label="r.ua" @mouseenter="showUaTip($event, r.ua)" @mouseleave="hideUaTip" @click.stop="copyUa(r.ua)">{{ r.ua }}</code>
                      <span v-else class="ar-act-feed__ua is-empty">no User-Agent</span>
                      <span class="ar-act-log__at" v-tip="exactStamp(r.at)">{{ exactTime(r.at) }}</span>
                    </li>
                  </ul>
                  <p v-else class="ar-act-log__state">No requests recorded on this day.</p>
                </div>
              </div>
              <!-- Day-switch feedback that cannot be missed: a centered spinner over
                   the dimmed body. (A quiet header chip was tried first and went
                   unnoticed — the state has to live where the user is looking.) -->
              <div v-if="dayModal.loading" class="ar-day-loadover" role="status">
                <span class="ar-spinner" aria-hidden="true"></span>
                <span class="ar-day-loadover__label">Loading…</span>
              </div>
              <div class="ar-modal__fade" :class="{ 'is-visible': dayScrollMore }">
                <button type="button" class="ar-modal__fade-btn" :disabled="!dayScrollMore" aria-label="Scroll down for more" @click="scrollDayBody">
                  <svg viewBox="0 0 16 16" class="ar-modal__chev" width="15" height="15" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M4 6l4 4 4-4" /></svg>
                </button>
              </div>
            </div>

            <div class="ar-modal__actions">
              <button type="button" class="ar-btn ar-btn--ghost" @click="closeDayModal">Close</button>
            </div>
          </div>
        </div>
      </transition>

      <!-- The Traffic-from-AI day report — dayModal's twin, same conventions:
           fixed size, spinner-until-loaded, Esc/Close only (no backdrop close). -->
      <transition name="ar-modal">
        <div v-if="aiDay.open" class="ar-modal">
          <div
            ref="aiDayDialog"
            class="ar-modal__panel ar-modal__panel--day"
            role="dialog"
            aria-modal="true"
            aria-labelledby="ar-aiday-title"
            tabindex="-1"
            @keydown.esc="closeAiDay"
            @keydown.left="stepAiDay(-1)"
            @keydown.right="stepAiDay(1)"
          >
            <div class="ar-modal__head">
              <div class="ar-day-head">
                <h2 id="ar-aiday-title" class="ar-modal__title">{{ dateLabel(aiDay.date) }}</h2>
                <div class="ar-day-nav" role="group" aria-label="Switch day">
                  <button type="button" class="ar-day-nav__btn" :disabled="!aiDayHasPrev || aiDay.loading" aria-label="Previous day with readers from AI" @click="stepAiDay(-1)">
                    <svg viewBox="0 0 16 16" width="15" height="15" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M10 4l-4 4 4 4" /></svg>
                  </button>
                  <SelectMenu
                    class="ar-day-picker"
                    :model-value="aiDay.date"
                    :options="aiDayOptions"
                    aria-label="Jump to a day with readers from AI"
                    @update:model-value="loadAiDay"
                  />
                  <button type="button" class="ar-day-nav__btn" :disabled="!aiDayHasNext || aiDay.loading" aria-label="Next day with readers from AI" @click="stepAiDay(1)">
                    <svg viewBox="0 0 16 16" width="15" height="15" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M6 4l4 4-4 4" /></svg>
                  </button>
                </div>
              </div>
              <p class="ar-modal__lead">
                AI-referred visits on this day — which assistant sent them, and which page they landed on.
                The day is the finest “when” stored, so there are no times.
              </p>
            </div>

            <div class="ar-modal__body">
              <div ref="aiDayScroll" class="ar-modal__scroll" :class="{ 'is-loading': aiDay.loading }" @scroll="onAiDayScroll">
                <div v-if="!aiDay.loading" class="ar-daylog ar-daylog--solo">
                  <h3 class="ar-daybreak__h">
                    Visits
                    <span v-if="!aiDay.error" class="ar-daybreak__n">{{ num(aiDay.hits) }}</span>
                  </h3>
                  <p v-if="aiDay.error" class="ar-act-log__state is-error">{{ aiDay.error }}</p>
                  <ul v-else-if="aiDay.rows.length" class="ar-aiday__detail ar-aiday__detail--modal">
                    <li v-for="(r, i) in aiDay.rows" :key="i" class="ar-aivis">
                      <span class="ar-aivis__src">{{ r.source }}</span>
                      <span class="ar-aivis__arr" aria-hidden="true">→</span>
                      <code
                        class="ar-aivis__path is-copyable"
                        :aria-label="r.path"
                        @mouseenter="clipTip($event, r.path, 'Click to copy')"
                        @mouseleave="hideUaTip"
                        @click.stop="copyVal(r.path, 'Path')"
                      >{{ r.path }}</code>
                      <span class="ar-aivis__n">{{ num(r.hits) }}</span>
                    </li>
                    <li v-if="aiDay.capped" class="ar-aivis ar-aivis--muted">
                      Showing the {{ aiDay.rows.length }} busiest of {{ aiDay.rowCount }} pairings.
                    </li>
                  </ul>
                  <p v-else class="ar-act-log__state">No AI-referred visits recorded on this day.</p>
                </div>
              </div>
              <div v-if="aiDay.loading" class="ar-day-loadover" role="status">
                <span class="ar-spinner" aria-hidden="true"></span>
                <span class="ar-day-loadover__label">Loading…</span>
              </div>
              <div class="ar-modal__fade" :class="{ 'is-visible': aiDayScrollMore }">
                <button type="button" class="ar-modal__fade-btn" :disabled="!aiDayScrollMore" aria-label="Scroll down for more" @click="scrollAiDayBody">
                  <svg viewBox="0 0 16 16" class="ar-modal__chev" width="15" height="15" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M4 6l4 4 4-4" /></svg>
                </button>
              </div>
            </div>

            <div class="ar-modal__actions">
              <button type="button" class="ar-btn ar-btn--ghost" @click="closeAiDay">Close</button>
            </div>
          </div>
        </div>
      </transition>
    </Teleport>

    <!-- Styled hover tooltip for long values (User-Agent). Teleported to <body>: the
         panels animate (.ar__body > * { animation: ar-rise }), and a transform makes an
         element a CONTAINING BLOCK for position:fixed — so a fixed tooltip left inside a
         panel is anchored to the panel, not the viewport, and lands off-screen. At body
         level it is viewport-anchored and never clipped by the scrolling feed / modal. -->
    <Teleport to="body">
      <transition name="ar-tip">
        <div
          v-if="uaTip.show"
          ref="uaTipEl"
          class="ar-act-uatip"
          :class="{ 'is-below': uaTip.below }"
          :style="{ left: uaTip.x + 'px', top: uaTip.y + 'px' }"
          role="tooltip"
          aria-hidden="true"
        ><span class="ar-act-uatip__ua">{{ uaTip.text }}</span><span v-if="uaTip.hint" class="ar-act-uatip__hint">{{ uaTip.hint }}</span><span class="ar-act-uatip__caret" :style="{ left: uaTip.caret + 'px' }"></span></div>
      </transition>
    </Teleport>

    <!-- Same styled bubble as the UA tooltip, for the plain-language unverified-network
         hint. The --info modifier drops the mono font for readable prose. -->
    <Teleport to="body">
      <transition name="ar-tip">
        <div
          v-if="netHint.show"
          ref="netHintEl"
          class="ar-act-uatip ar-act-uatip--info"
          :class="{ 'is-below': netHint.below }"
          :style="{ left: netHint.x + 'px', top: netHint.y + 'px' }"
          role="tooltip"
          aria-hidden="true"
        >{{ netTip }}<span class="ar-act-uatip__caret" :style="{ left: netHint.caret + 'px' }"></span></div>
      </transition>
    </Teleport>
      <section v-if="referrals" class="ar-card ar-ai">
        <h2 class="ar-card__title">Traffic from AI <span class="ar-card__tag">Last {{ data.window || 30 }} days</span></h2>
        <!-- The floor caveat earns its space on a summary card; the longer CDN-mode
             explanation belongs with the full report, which is where it lives. -->
        <p class="ar-card__lead">
          Real visitors who arrived from an AI assistant (ChatGPT, Perplexity, Gemini…). Counted on your
          own site — no IP, nothing sent anywhere. Some readers from AI can’t be detected, so read this as a
          floor: at least this many.
        </p>

        <div class="ar-wd-stats ar-act-stats ar-act-stats--3">
          <div class="ar-wd-stat"><strong>{{ num(refTotals.today) }}</strong><span>today</span></div>
          <div class="ar-wd-stat"><strong>{{ num(refTotals.window) }}</strong><span>{{ data.window || 30 }} days</span></div>
          <div class="ar-wd-stat"><strong>{{ num(refSourceCount) }}</strong><span>sources</span></div>
        </div>

        <template v-if="refTotals.window">
          <!-- Shape of the month. A read-only sparkline, not the 30-row list that used to
               live here: anything whose height grows with the window belongs on the AI
               traffic screen, not on a summary card. -->
          <div ref="refSparkWrap" class="ar-act-sparkwrap ar-act-sparkwrap--ref">
            <!-- Same phone treatment as the endpoint chart: touch-wide bars in a
                 sideways scroller anchored at the newest days. -->
            <div class="ar-act-sparkscroll">
            <div class="ar-refspark" role="group" :aria-label="refSparkAria" @mouseleave="hideRefTip">
              <button
                v-for="(d, i) in refSpark"
                :key="i"
                type="button"
                class="ar-refspark__bar"
                :class="{ 'is-zero': !d.hits, 'is-active': aiDay.open && aiDay.date === d.date }"
                :aria-label="`${dateLabel(d.date)}, ${num(d.hits)} ${d.hits === 1 ? 'visit' : 'visits'}${d.hits ? ' — open this day' : ''}`"
                :style="{ height: pct(d.hits, refSparkMax) }"
                @click="openAiDay(d)"
                @mouseenter="showRefTip(d, $event)"
                @focus="showRefTip(d, $event)"
                @blur="hideRefTip"
              ></button>
            </div>
            </div>
            <transition name="ar-tip">
              <div
                v-if="refTip.show && refTip.day"
                ref="refTipEl"
                class="ar-act-tip"
                :style="{ transform: 'translateX(calc(' + refTip.x + 'px - 50%))' }"
                role="tooltip"
                aria-hidden="true"
              >
                <span class="ar-act-tip__date">{{ dateLabel(refTip.day.date) }}</span>
                <span class="ar-act-tip__hits">{{ num(refTip.day.hits) }} {{ refTip.day.hits === 1 ? 'visit' : 'visits' }}</span>
                <span class="ar-act-tip__caret" :style="{ left: refTip.caret + 'px' }"></span>
              </div>
            </transition>
          </div>
          <p class="ar-act-sparkcap">Visits per day · last {{ refSpark.length }} days · click a bar for that day’s report</p>

          <!-- A dashboard card should tempt you into the report, not BE the
               report. The two rank lists that used to sit here are one click
               away, where they have room and filters. -->
          <p class="ar-card__more">
          <button type="button" class="ar-linkbtn" @click="$emit('navigate', { tab: 'visitors', ai: {} })">
            See the Full Report
            <svg viewBox="0 0 16 16" width="13" height="13" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M6 4l4 4-4 4" /></svg>
          </button>
          <span class="ar-card__morenote">day-by-day visits, every source and landing page{{ unknownOn ? ', and what we couldn’t attribute' : '' }}</span>
          </p>
        </template>

        <p v-else class="ar-wd-empty">
          No AI-referred visits yet. When somebody arrives from ChatGPT, Perplexity or another
          assistant, they’ll show up here.
        </p>
      </section>

  </div>
</template>
