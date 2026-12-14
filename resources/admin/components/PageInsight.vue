<script>
import { formatDate, relTimeShort } from '../js/wpDate.js';
import { pageVerdict, issues, suggestions } from '../js/pageVerdict.js';
import PagerBar from './PagerBar.vue';
import SelectMenu from './SelectMenu.vue';

// The picker's columns. Every one orders the WHOLE list on the server; numbers
// and dates start highest-first, words start A to Z.
const COLUMNS = [
  { key: 'title', label: 'Title', first: 'asc' },
  { key: 'type', label: 'Type', first: 'asc' },
  { key: 'bots', label: 'Bot Reads', first: 'desc' },
  { key: 'ai', label: 'From AI', first: 'desc' },
  { key: 'clicks', label: 'Search Clicks', first: 'desc' },
  { key: 'modified', label: 'Last Edited', first: 'desc' },
];

/**
 * Page Insight: a REPORT on one post, page or custom-type item — how it is
 * doing out on the internet.
 *
 * ⭐ A report, not a dashboard (his ruling, 2026-12-13): one sheet, read top
 * to bottom — where the page stands, what is wrong, how it ranks, who reads
 * it — in plain rows. No score: rank, reach and citations are what the
 * engines and the log reported, and no single number was ever measured.
 *
 * ⭐ Every fact comes from the reader that already owns it on the server
 * ({@see \Agentimus\PageInsight}), so this report cannot disagree with Your
 * Content, the editor or the posts list about the same page.
 *
 * People and machines stay apart: bots are machines, readers sent by AI and
 * searchers are people. They are never added together.
 */
export default {
  name: 'PageInsight',
  components: { PagerBar, SelectMenu },
  props: {
    api: { type: Object, default: null },
    active: { type: Boolean, default: false },
    // The page to show; 0 = none picked yet.
    post: { type: Number, default: 0 },
  },
  emits: ['navigate', 'pick'],
  data() {
    return {
      loading: false,
      error: '',
      data: null,
      // The picker.
      q: '',
      finding: false,
      found: null,
      foundFor: null,
      findTurn: 0,
      // What the server says the list is: its size, its order, its filters.
      list: { total: 0, page: 1, per: 20, sort: '', dir: 'desc', types: [] },
      // What the reader chose: '' = the server's default.
      sort: { by: '', dir: '' },
      typeFilter: '',
      hasFilter: '',
      listPage: 1,
      findTimer: 0,
      // Check Now: what each engine said when asked live.
      checking: false,
      googleError: '',
      bingLive: null,
      hoverDay: -1,
      // The nightly key-page check: pinning in flight, and a refusal to show.
      watching: false,
      watchError: '',
    };
  },
  computed: {
    p() {
      return this.data ? this.data.post : null;
    },
    traffic() {
      return this.data ? this.data.traffic : null;
    },
    verdict() {
      return pageVerdict(this.data);
    },
    issues() {
      return issues(this.data);
    },
    suggestions() {
      return suggestions(this.data);
    },
    notes() {
      return ((this.data && this.data.advice) || []).filter((a) => 'info' === a.tone);
    },
    searchRows() {
      return ((this.data && this.data.wild) || []).filter((r) => 'search' === r.group);
    },
    aiRows() {
      return ((this.data && this.data.wild) || []).filter((r) => 'ai' === r.group);
    },
    ranking() {
      return (this.data && this.data.ranking) || [];
    },
    googleRow() {
      return this.data && this.data.google ? this.data.google.row : null;
    },
    identity() {
      return (this.data && this.data.identity) || { verified: 0, unchecked: 0, spoofed: 0, spoofedRefused: 0 };
    },
    // Nobody came at all: said in one line, not three columns of "nothing".
    quietWho() {
      const t = this.traffic;
      if (!t || !t.recording) return false;
      const i = this.identity;
      return !t.bots.total && !t.ai.total && !t.bots.leftOut && !t.bots.notReaders && !i.spoofed && !i.verified && !this.hasSales;
    },
    // A sale from AI proves someone came, even when the visit was not counted
    // (a cached page, or recording off at the time) — so it opens the columns.
    hasSales() {
      const s = this.data && this.data.sales;
      return !!(s && s.available && s.totals && s.totals.length);
    },
    chart() {
      const days = (this.traffic && this.traffic.daily) || [];
      const max = Math.max(1, ...days.map((x) => Math.max(x.ai, x.bots)));
      const w = 8;
      const h = 56;
      return {
        width: Math.max(1, days.length * w),
        height: h,
        bars: days.map((x, n) => ({
          x: n * w,
          bots: Math.round((x.bots / max) * h),
          ai: Math.round((x.ai / max) * h),
          day: x,
        })),
      };
    },
    dayLine() {
      const days = (this.traffic && this.traffic.daily) || [];
      const x = days[this.hoverDay];
      if (!x) return `Last ${days.length} ${days.length === 1 ? 'day' : 'days'} — point at a day to read it.`;
      return `${this.dayLabel(x.date)}: ${this.num(x.bots)} bot ${x.bots === 1 ? 'read' : 'reads'} · ${this.num(x.ai)} ${x.ai === 1 ? 'reader' : 'readers'} from AI`;
    },
    // What Check Now does, in one short line. It names the Google cost,
    // because that ask spends one of the day's inspections.
    checkNote() {
      const g = this.data && this.data.google.connected && this.p.public;
      const b = this.data && this.data.bing.connected && this.p.public;
      if (g && b) return 'Check Now asks your site, Google and Bing again · uses 1 Google check';
      if (g) return 'Check Now asks your site and Google again · uses 1 Google check';
      if (b) return 'Check Now asks your site and Bing again';
      return 'Check Now asks your site again';
    },
    liveAgo() {
      // Only when the site actually answered: an unanswered ask has no age worth stating.
      const at = this.data && this.data.live && this.data.live.page > 0 ? this.data.live.at : 0;
      return at ? relTimeShort(at * 1000) : '';
    },
    columns() {
      return COLUMNS;
    },
    listPages() {
      return Math.max(1, Math.ceil(this.list.total / Math.max(1, this.list.per)));
    },
    listFrom() {
      return (this.list.page - 1) * this.list.per + 1;
    },
    filtered() {
      return !!(this.typeFilter || this.hasFilter);
    },
    pickerTitle() {
      if (this.foundFor) return 'Matching Pages';
      return this.filtered ? 'Pages' : 'All Pages';
    },
    // The count beside the heading: which rows of how many.
    countLine() {
      const t = this.list.total;
      if (!t) return '';
      const from = (this.list.page - 1) * this.list.per + 1;
      const to = Math.min(t, from + this.found.length - 1);
      const of = `${this.num(t)} ${t === 1 ? 'page' : 'pages'}`;
      const range = t > this.list.per ? `${this.num(from)}–${this.num(to)} of ${of}` : of;
      return this.foundFor ? `${range} for “${this.foundFor}”` : range;
    },
    typeOptions() {
      return [{ value: '', label: 'All types' }].concat((this.list.types || []).map((t) => ({ value: t.slug, label: t.label })));
    },
    hasOptions() {
      return [
        { value: '', label: 'Any traffic' },
        { value: 'bots', label: 'Read by bots' },
        { value: 'ai', label: 'Sent readers by AI' },
        { value: 'clicks', label: 'Has search clicks' },
      ];
    },
  },
  watch: {
    post: {
      immediate: true,
      handler() {
        this.load();
      },
    },
    active(on) {
      if (on && !this.post && null === this.found) this.find('');
    },
    typeFilter() {
      this.refind();
    },
    hasFilter() {
      this.refind();
    },
  },
  mounted() {
    if (this.active && !this.post) this.find('');
  },
  methods: {
    num(v) {
      return Number(v || 0).toLocaleString();
    },
    money(amount, currency) {
      try {
        return new Intl.NumberFormat(undefined, { style: 'currency', currency: currency || 'USD' }).format(amount);
      } catch (e) {
        return `${(Number(amount) || 0).toFixed(2)} ${currency}`;
      }
    },
    dayLabel(day) {
      return formatDate(new Date(`${day}T00:00:00Z`), true);
    },
    ago(ts) {
      return relTimeShort(Number(ts || 0) * 1000);
    },
    async load() {
      this.googleError = '';
      this.bingLive = null;
      this.error = '';
      if (!this.post || !this.api) {
        this.data = null;
        return;
      }
      this.loading = true;
      try {
        this.data = await this.api.getPageInsight(this.post);
      } catch (e) {
        this.data = null;
        this.error = (e && e.message) || 'Could not read this page.';
      } finally {
        this.loading = false;
      }
    },
    // A new search or filter starts from the first screen.
    async find(q, page = 1) {
      if (!this.api) return;
      // ⚠️ Typing fires several asks; only the LAST one asked may land, or a
      // slow early answer would overwrite the list for what is typed now.
      const turn = ++this.findTurn;
      this.finding = true;
      let out = null;
      try {
        out = await this.api.findPageInsight(q, {
          sort: this.sort.by,
          dir: this.sort.dir,
          type: this.typeFilter,
          has: this.hasFilter,
          page,
        });
      } catch (e) {
        out = null;
      }
      if (turn !== this.findTurn) return;
      this.found = (out && out.pages) || [];
      this.list = out ? {
        total: Number(out.total) || 0,
        page: Number(out.page) || 1,
        per: Number(out.per) || 20,
        sort: out.sort || '',
        dir: out.dir || 'desc',
        types: out.types || this.list.types,
      } : { ...this.list, total: 0, page: 1 };
      this.listPage = this.list.page;
      this.foundFor = q;
      this.finding = false;
    },
    refind() {
      this.find((this.foundFor || '').trim());
    },
    goListPage(n) {
      this.find((this.foundFor || '').trim(), n);
    },
    sortBy(key) {
      const col = COLUMNS.find((c) => c.key === key);
      if (!col) return;
      // A second click on the column in force turns it round.
      this.sort = this.list.sort === key
        ? { by: key, dir: 'asc' === this.list.dir ? 'desc' : 'asc' }
        : { by: key, dir: col.first };
      this.refind();
    },
    sortState(key) {
      if (this.list.sort !== key) return 'none';
      return 'asc' === this.list.dir ? 'ascending' : 'descending';
    },
    submitFind() {
      clearTimeout(this.findTimer);
      this.find(this.q.trim());
    },
    // Search as it is typed, once the typing pauses.
    typed() {
      clearTimeout(this.findTimer);
      const q = this.q.trim();
      if (q === (this.foundFor || '')) return;
      this.findTimer = setTimeout(() => this.find(q), 300);
    },
    pick(id) {
      this.$emit('pick', Number(id) || 0);
    },
    another() {
      this.$emit('pick', 0);
      if (null === this.found) this.find('');
    },
    // ⭐ ON DEMAND. Ask the engines first — Google's answer is stored by the
    // server — then read the whole report again, asking the site itself
    // afresh. An explicit click: the Google ask spends one inspection.
    async checkNow() {
      if (this.checking || !this.data) return;
      this.checking = true;
      this.googleError = '';
      const url = this.p.url;
      const asks = [];
      if (this.data.google.connected && this.p.public) {
        asks.push(this.api.checkGoogleIndexUrl(url).catch((e) => { this.googleError = (e && e.message) || 'Google could not be reached.'; }));
      }
      if (this.data.bing.connected && this.p.public) {
        asks.push(
          this.api.checkBingUrl(url).then(
            (out) => { this.bingLive = out || {}; },
            (e) => { this.bingLive = { error: (e && e.message) || 'Bing could not be reached.' }; },
          ),
        );
      }
      await Promise.all(asks);
      try {
        this.data = await this.api.getPageInsight(this.post, true);
      } catch (e) {
        this.error = (e && e.message) || 'Could not read this page.';
      }
      this.checking = false;
    },
    // What Bing said when asked live — a line under the search rows.
    // When it was asked, then what asking again does: one line, not two.
    // ⛔ Built here, not from nested <template>s: Vue's whitespace condensing
    // dropped the space between them ("56m ago.Check Now", heera.it 12-14).
    askedLine() {
      const parts = [];
      if (this.liveAgo) {
        parts.push(`Your site was asked ${this.liveAgo}.`);
        if (this.googleRow && this.googleRow.inspectedAt) parts.push(`Google was asked ${this.ago(this.googleRow.inspectedAt)}.`);
      }
      parts.push(`${this.checkNote}.`);
      return parts.join(' ');
    },
    bingLine() {
      const out = this.bingLive;
      if (!out) return '';
      // Bing's own error text is a code, not a sentence.
      // The server already puts Bing's codes into words (Bing\Rest::plain_error).
      if (out.error) return String(out.error);
      const info = out.info || {};
      if (!info.known) return 'Asked just now: Bing’s crawler has not seen this page yet.';
      const bits = [];
      if (info.discoveredAt) bits.push(`discovered ${this.dayLabel(String(info.discoveredAt).slice(0, 10))}`);
      if (info.lastCrawledAt) bits.push(`last crawled ${this.dayLabel(String(info.lastCrawledAt).slice(0, 10))}`);
      return `Asked just now: Bing’s crawler knows this page — ${bits.join(', ')}.`;
    },
    ctr(r) {
      return r.impressions > 0 ? `${((r.clicks / r.impressions) * 100).toFixed(1)}%` : '—';
    },
    // "Edit page" opens the editor AT the thing to fix: the editor box reads
    // agentimus_go and scrolls to that row or field ({@see EditorPanel::js()}).
    editAt(a) {
      if (!a || !a.target) return this.p.edit;
      return `${this.p.edit}${this.p.edit.includes('?') ? '&' : '?'}agentimus_go=${encodeURIComponent(a.target)}`;
    },
    // The nightly check, in one line: whether it watches this page, and why.
    watchLine() {
      const w = this.data && this.data.watch;
      if (!w) return '';
      const when = w.at ? ` Last checked ${this.ago(w.at)}.` : ' The first check runs tonight.';
      if (w.pinned) return `Checked every night, because you asked.${w.watched ? when : ' The first check runs tonight.'}`;
      if (w.watched && 'home' === w.why) return `Checked every night: it is your homepage.${when}`;
      if (w.watched) return `Checked every night: one of your busiest pages.${when}`;
      // Says WHY, so it never reads as a fault: the list is chosen, not broken.
      return 'Not on the nightly check, which covers your homepage, your 10 busiest pages and any page you add.';
    },
    async toggleWatch() {
      if (this.watching || !this.data || !this.data.watch) return;
      this.watching = true;
      this.watchError = '';
      try {
        const w = await this.api.setPageWatch(this.p.id, !this.data.watch.pinned);
        this.data = { ...this.data, watch: w };
      } catch (e) {
        this.watchError = (e && e.message) || 'Could not save that.';
      }
      this.watching = false;
    },
    seeReads(verdict) {
      const log = { post: this.p.id, postTitle: this.p.title };
      if (verdict) log.verdict = verdict;
      this.$emit('navigate', { tab: 'log', log });
    },
  },
};
</script>

<template>
  <div class="ar-pin">
    <!-- THE PICKER. Shown alone until a page is chosen. -->
    <section v-if="!post" class="ar-card ar-pin__picker">
      <h2 class="ar-card__title">Choose a Page</h2>
      <p class="ar-card__lead">
        Pick any post, page or other item to read its report: how it is doing in search and with AI,
        who reads it, and what is wrong.
      </p>
      <form class="ar-pin__find" role="search" @submit.prevent="submitFind">
        <input v-model="q" class="ar-input" type="search" placeholder="Search by title or address" aria-label="Find a page" @input="typed" />
        <SelectMenu v-model="typeFilter" class="ar-pin__filter" :options="typeOptions" aria-label="Show one type" />
        <SelectMenu v-model="hasFilter" class="ar-pin__filter" :options="hasOptions" aria-label="Show pages with traffic" />
      </form>
      <!-- One line, the report's own heading grammar: a serif name, its gloss beside it. -->
      <h3 class="ar-pin__listhead">
        {{ pickerTitle }}
        <span v-if="finding && found" aria-live="polite">Searching…</span>
        <span v-else-if="found && countLine">{{ countLine }}</span>
      </h3>
      <p v-if="null === found" class="ar-work__tquiet">Loading pages…</p>
      <p v-else-if="!found.length" class="ar-work__tquiet">
        <template v-if="foundFor && filtered">No page matches “{{ foundFor }}” with these filters.</template>
        <template v-else-if="foundFor">No page matches “{{ foundFor }}”.</template>
        <template v-else-if="filtered">No pages match these filters.</template>
        <template v-else>No pages yet.</template>
      </p>
      <div v-else class="ar-rep__scroll">
        <table class="ar-rep__table ar-pin__table">
          <thead>
            <tr>
              <!-- Every column orders the whole list, so every header is a
                   button with both arrows at rest, as on the Request Log. -->
              <th
                v-for="c in columns"
                :key="c.key"
                scope="col"
                :class="{ 'is-sorted': list.sort === c.key }"
                :aria-sort="sortState(c.key)"
              >
                <button type="button" class="ar-log__sort" :disabled="finding" @click="sortBy(c.key)">
                  {{ c.label }}
                  <span class="ar-log__sortmark" aria-hidden="true">
                    <svg width="9" height="12" viewBox="0 0 8 12">
                      <path d="M4 0.6l3.2 4h-6.4z" :class="{ 'is-on': list.sort === c.key && 'asc' === list.dir }" />
                      <path d="M4 11.4l-3.2-4h6.4z" :class="{ 'is-on': list.sort === c.key && 'desc' === list.dir }" />
                    </svg>
                  </span>
                </button>
              </th>
            </tr>
          </thead>
          <tbody>
            <tr v-for="f in found" :key="f.id">
              <td><button type="button" class="ar-pin__foundbtn" @click="pick(f.id)">{{ f.title }}</button></td>
              <td data-label="Type">{{ f.type }}<template v-if="'publish' !== f.status"> · {{ f.status }}</template></td>
              <td data-label="Bot reads">{{ num(f.bots) }}</td>
              <td data-label="From AI">{{ num(f.ai) }}</td>
              <!-- No engine reported this page: a dash, not a zero. -->
              <td data-label="Search clicks">{{ null === f.clicks ? '—' : num(f.clicks) }}</td>
              <td data-label="Edited">{{ f.modified ? dayLabel(f.modified.slice(0, 10)) : '—' }}</td>
            </tr>
          </tbody>
        </table>
      </div>
      <!-- The Request Log's footer: where you are on the left, the pages on the right. -->
      <div v-if="found && found.length && listPages > 1" class="ar-log__foot">
        <p class="ar-log__count">Showing <strong>{{ num(listFrom) }}–{{ num(listFrom + found.length - 1) }}</strong> of {{ num(list.total) }} pages</p>
        <PagerBar :page="listPage" :pages="listPages" :busy="finding" label="Page list" @go="goListPage" />
      </div>
      <!-- The Request Log's note: a rule above it, across the card. -->
      <p v-if="found && found.length" class="ar-log__note">Bot reads and readers from AI cover the last 30 days. Search clicks are your search engine’s own report; a dash means it reported nothing for that page.</p>
    </section>

    <template v-else>
      <section v-if="loading && !data" class="ar-card" aria-busy="true">
        <h2 class="ar-card__title">Page Insight</h2>
        <p class="ar-card__lead">Reading this page…</p>
      </section>

      <section v-else-if="error && !data" class="ar-card">
        <h2 class="ar-card__title">Page Insight</h2>
        <p class="ar-card__lead">{{ error }}</p>
        <button type="button" class="ar-btn ar-btn--ghost ar-btn--small" @click="another">Choose Another Page</button>
      </section>

      <template v-else-if="data">
        <!-- THE REPORT: one sheet, read top to bottom. -->
        <article class="ar-card ar-rep">
          <header class="ar-rep__head">
            <!-- One line above the report: the way back, and the one thing
                 to DO here, as a real button. -->
            <div class="ar-rep__top">
              <button type="button" class="ar-linkbtn ar-rep__back" @click="another">
                <svg viewBox="0 0 16 16" width="14" height="14" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M10 4l-4 4 4 4" /></svg>
                All pages
              </button>
              <button type="button" class="ar-btn ar-btn--small" :disabled="checking" @click="checkNow">{{ checking ? 'Checking…' : 'Check Now' }}</button>
            </div>
            <p class="ar-rep__kind">
              {{ p.type }}<template v-if="'publish' !== p.status"> · {{ p.status.charAt(0).toUpperCase() + p.status.slice(1) }}</template><template v-if="p.modified"> · last edited {{ dayLabel(p.modified.slice(0, 10)) }}</template>
            </p>
            <h2 class="ar-rep__title">{{ p.title }}</h2>
            <!-- WHERE IT STANDS, before any detail. -->
            <p v-if="verdict.text" class="ar-rep__verdict" :data-tone="verdict.tone">{{ verdict.text }}</p>
            <p class="ar-rep__links">
              <a class="ar-linkbtn" :href="p.url" target="_blank" rel="noopener">View page</a>
              <a v-if="p.edit" class="ar-linkbtn" :href="p.edit" target="_blank" rel="noopener">Edit</a>
              <a v-if="data.aiGets.markdownUrl" class="ar-linkbtn" :href="data.aiGets.markdownUrl" target="_blank" rel="noopener">What AI reads</a>
            </p>
          </header>

          <!-- ISSUES: what is wrong out on the internet. Only when there are any. -->
          <section v-if="issues.length || notes.length" class="ar-rep__sec">
            <h3>{{ issues.length ? 'Issues' : 'Note' }}</h3>
            <ul class="ar-rep__list">
              <li v-for="a in [...issues, ...notes]" :key="a.id" :data-tone="a.tone">
                <div>
                  <strong>{{ a.title }}</strong>
                  <span v-if="a.detail">{{ a.detail }}</span>
                </div>
                <a v-if="'edit' === a.action && p.edit" class="ar-linkbtn" :href="editAt(a)" target="_blank" rel="noopener">Edit page</a>
                <a v-else-if="'google' === a.action && googleRow && googleRow.gscLink" class="ar-linkbtn" :href="googleRow.gscLink" target="_blank" rel="noopener">Open in Search Console</a>
                <button v-else-if="'settings' === a.action" type="button" class="ar-linkbtn ar-linkbtn--go" @click="$emit('navigate', { tab: 'settings' })">Open Settings <svg viewBox="0 0 16 16" width="13" height="13" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M6 4l4 4-4 4" /></svg></button>
              </li>
            </ul>
          </section>

          <template v-if="p.public">
            <!-- SEARCH ENGINES: is it reachable, indexed, ranked. -->
            <section class="ar-rep__sec">
              <h3>Search Engines</h3>
              <table class="ar-rep__facts">
                <tbody>
                  <tr v-for="r in searchRows" :key="r.id" :data-status="r.status">
                    <th scope="row">{{ r.label }}</th>
                    <td class="ar-rep__val">{{ r.value }}</td>
                    <td class="ar-rep__why">{{ r.detail }}</td>
                  </tr>
                </tbody>
              </table>
              <p v-if="googleError" class="ar-rep__aside is-warn">Could not ask Google just now: {{ googleError }}</p>
              <p v-if="bingLine()" class="ar-rep__aside" :class="{ 'is-warn': bingLive && bingLive.error }">{{ bingLine() }}</p>
              <!-- When it was asked, then what asking again does: one line, not two. -->
              <p class="ar-rep__aside">{{ askedLine() }}</p>
              <!-- THE NIGHTLY CHECK: what an AI gets from this page, looked at
                   every night; a break lands in Findings. -->
              <p v-if="data.watch" class="ar-rep__aside ar-rep__watch">
                {{ watchLine() }}
                <button type="button" class="ar-linkbtn" :disabled="watching" @click="toggleWatch">{{ data.watch.pinned ? 'Stop checking it' : (data.watch.watched ? 'Always check it' : 'Check it every night') }}</button>
              </p>
              <p v-if="data.watch && data.watch.breaks && data.watch.breaks.length" class="ar-rep__aside is-warn">The last nightly check found a problem on this page. It is listed in Findings.</p>
              <p v-if="watchError" class="ar-rep__aside is-warn">{{ watchError }}</p>
            </section>

            <!-- THE SEARCHES IT RANKS FOR, per engine. Never added together. -->
            <section class="ar-rep__sec">
              <h3>Searches This Page Ranks For</h3>
              <p v-if="!ranking.length" class="ar-rep__empty">
                No search engine has reported a search that showed this page.
                <template v-if="!data.google.connected && !data.bing.connected">Connect Google Search Console or Bing Webmaster Tools to see rankings.</template>
              </p>
              <template v-for="r in ranking" :key="r.source">
                <p class="ar-rep__engine">
                  <strong>{{ r.engine }}</strong>
                  average position {{ r.position }} · {{ num(r.clicks) }} {{ r.clicks === 1 ? 'click' : 'clicks' }} · shown {{ num(r.impressions) }} times · {{ ctr(r) }} clicked · {{ num(r.searches) }} {{ r.searches === 1 ? 'search' : 'searches' }}
                </p>
                <div v-if="r.queries.length" class="ar-rep__scroll">
                  <table class="ar-rep__table">
                    <thead>
                      <tr><th scope="col">Search</th><th scope="col">Position</th><th scope="col">Clicks</th><th scope="col">Shown</th></tr>
                    </thead>
                    <tbody>
                      <tr v-for="s in r.queries" :key="s.query">
                        <td>{{ s.query }}</td>
                        <td :data-rank="s.position <= 10 ? 'one' : s.position <= 20 ? 'two' : 'far'">{{ s.position }}</td>
                        <td>{{ num(s.clicks) }}</td>
                        <td>{{ num(s.impressions) }}</td>
                      </tr>
                    </tbody>
                  </table>
                </div>
                <p v-if="r.searches > r.queries.length" class="ar-rep__aside">The {{ r.queries.length }} most shown of {{ num(r.searches) }}. Positions 1–10 are the first results page.</p>
              </template>
            </section>

            <!-- AI ASSISTANTS: can they read it, do they, do they cite it. -->
            <section class="ar-rep__sec">
              <h3>AI Assistants</h3>
              <table class="ar-rep__facts">
                <tbody>
                  <tr v-for="r in aiRows" :key="r.id" :data-status="r.status">
                    <th scope="row">{{ r.label }}</th>
                    <td class="ar-rep__val">{{ r.value }}</td>
                    <td class="ar-rep__why">{{ r.detail }}</td>
                  </tr>
                </tbody>
              </table>
              <p v-if="data.citations.by && data.citations.by.length" class="ar-rep__aside">
                Cited by: <template v-for="(c, n) in data.citations.by" :key="c.provider">{{ n ? ', ' : '' }}{{ c.provider }} ({{ c.answers }})</template>.
              </p>
            </section>
          </template>

          <!-- WHO CAME: machines and people, side by side, never added up. -->
          <section class="ar-rep__sec">
            <h3>Who Came <span v-if="traffic.recording">last {{ traffic.window }} days</span></h3>
            <p v-if="!traffic.recording" class="ar-rep__empty">Visits are not being recorded, so there is nothing to show. Turn on “Record AI activity &amp; referrals” in Settings.</p>
            <p v-else-if="quietWho" class="ar-rep__empty">Nobody yet. No bot has read this page and no AI assistant has sent anyone.</p>
            <template v-else>
              <div v-if="traffic.bots.total || traffic.ai.total" class="ar-work__tchart">
                <svg :viewBox="`0 0 ${chart.width} ${chart.height}`" preserveAspectRatio="none" role="img" :aria-label="`Bot reads and readers from AI per day, last ${traffic.window} days`">
                  <g v-for="(b, n) in chart.bars" :key="b.day.date" @mouseenter="hoverDay = n" @mouseleave="hoverDay = -1">
                    <rect :x="b.x" y="0" width="8" :height="chart.height" fill="transparent" />
                    <rect v-if="b.bots" class="is-bots" :x="b.x + 1" :y="chart.height - b.bots" width="6" :height="b.bots" />
                    <rect v-if="b.ai" class="is-ai" :x="b.x + 2.5" :y="chart.height - b.ai" width="3" :height="b.ai" />
                  </g>
                </svg>
                <div v-if="traffic.daily.length" class="ar-work__taxis">
                  <span>{{ dayLabel(traffic.daily[0].date) }}</span>
                  <span>{{ dayLabel(traffic.daily[traffic.daily.length - 1].date) }}</span>
                </div>
                <div class="ar-work__tkey">
                  <span><i class="is-bots"></i>Bot reads {{ num(traffic.bots.total) }}</span>
                  <span><i class="is-ai"></i>Readers from AI {{ num(traffic.ai.total) }}</span>
                  <span class="ar-work__tday">{{ dayLine }}</span>
                </div>
              </div>
              <div class="ar-work__tcols">
                <div>
                  <h5>Read by <span class="ar-pin__aud">machines</span></h5>
                  <ul v-if="traffic.bots.byBot.length" class="ar-work__tlist">
                    <li v-for="b in traffic.bots.byBot" :key="b.label">
                      <span>{{ b.label }} <em :class="{ 'is-ok': b.verified }">{{ b.verified ? 'verified' : 'unchecked' }}</em></span>
                      <span class="ar-work__tn">{{ num(b.hits) }}</span>
                    </li>
                    <li v-if="traffic.bots.more" class="ar-work__tquiet">+{{ traffic.bots.more }} more</li>
                  </ul>
                  <p v-else class="ar-work__tquiet">
                    <template v-if="traffic.pageViews">No bot has read this page in these days.</template>
                    <template v-else>Page visits are not being recorded — only reads of the Markdown copy would show here.</template>
                  </p>
                  <!-- Who was really there, across every request for this page. -->
                  <p v-if="identity.verified || identity.spoofed" class="ar-act-split">
                    <button v-if="identity.verified" type="button" class="ar-act-split__n" @click="seeReads('1')">{{ num(identity.verified) }} verified</button>
                    <button v-if="identity.unchecked" type="button" class="ar-act-split__n" @click="seeReads('0')">{{ num(identity.unchecked) }} unchecked</button>
                    <button v-if="identity.spoofed" type="button" class="ar-act-split__n is-bad" @click="seeReads('2')">{{ num(identity.spoofed) }} spoofed<template v-if="identity.spoofedRefused"> ({{ identity.spoofedRefused === identity.spoofed ? 'all' : num(identity.spoofedRefused) }} refused)</template></button>
                  </p>
                  <button v-if="traffic.bots.total || traffic.bots.leftOut || traffic.bots.notReaders" type="button" class="ar-linkbtn ar-linkbtn--go" @click="seeReads('')">See every read, with its time <svg viewBox="0 0 16 16" width="13" height="13" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M6 4l4 4-4 4" /></svg></button>
                </div>
                <div>
                  <h5>Sent by <span class="ar-pin__aud">people</span></h5>
                  <ul v-if="traffic.ai.bySource.length" class="ar-work__tlist">
                    <li v-for="a in traffic.ai.bySource" :key="a.label"><span>{{ a.label }}</span><span class="ar-work__tn">{{ num(a.hits) }}</span></li>
                  </ul>
                  <p v-else class="ar-work__tquiet">No AI assistant has sent anyone here in these days.</p>
                  <!-- What those buyers spent, where the shop records the landing page. -->
                  <p v-if="hasSales" class="ar-work__tquiet ar-work__tsales">
                    They bought
                    <template v-for="(t, i) in data.sales.totals" :key="t.currency"><template v-if="i">, </template><strong>{{ money(t.revenue, t.currency) }}</strong> ({{ t.orders }} {{ t.orders === 1 ? 'order' : 'orders' }})</template>
                    — at least.
                  </p>
                </div>
              </div>
              <p v-if="traffic.matching" class="ar-rep__aside">Traffic logged before this update is still being matched to its pages, so these numbers may still rise.</p>
              <p v-if="traffic.knownSince" class="ar-rep__aside">Bot reads are known page by page only since {{ dayLabel(traffic.knownSince) }}. Earlier reads were logged without their page, so they are not counted here.</p>
            </template>
          </section>

          <!-- SUGGESTIONS: how the page is written. Offered, never a verdict,
               and only when a check asks for something. -->
          <section v-if="suggestions.length" class="ar-rep__sec">
            <h3>Suggestions <span>to make the page easier for search and AI to use</span></h3>
            <ul class="ar-rep__list ar-rep__list--tips">
              <li v-for="a in suggestions" :key="a.id">
                <div>
                  <strong>{{ a.title }}</strong>
                  <span v-if="a.detail">{{ a.detail }}</span>
                </div>
                <a v-if="p.edit && a.target" class="ar-linkbtn" :href="editAt(a)" target="_blank" rel="noopener">Edit</a>
              </li>
            </ul>
            <a v-if="p.edit" class="ar-linkbtn" :href="p.edit" target="_blank" rel="noopener">Edit page</a>
          </section>

          <!-- WHAT AI IS GIVEN when it asks about this page. -->
          <section v-if="p.public" class="ar-rep__sec">
            <h3>What AI Is Given <span>{{ data.aiGets.descriptionOwn ? 'description written by you' : 'description cut from the page' }}</span></h3>
            <p class="ar-rep__quote">
              <template v-if="data.aiGets.description">{{ data.aiGets.description }}</template>
              <template v-else-if="!data.aiGets.descriptionOn">Descriptions for AI are switched off in Settings.</template>
              <template v-else>This page has no description and no text to cut one from.</template>
            </p>
          </section>
        </article>
      </template>
    </template>
  </div>
</template>
