<script>
/**
 * Request log — the per-request view the dashboard's rollups can't give you.
 *
 * The Dashboard answers "who visited, and how much". This answers "what did THIS client
 * actually fetch", by letting the two breakdowns intersect: filter by agent AND endpoint
 * and you get the cross-tab the summary cards structurally cannot show.
 *
 * Paging is numbered (PagerBar): the server counts the whole filtered set, so the strip
 * can say "page 3 of 41" and jump anywhere. Numbered pages drift when a crawler inserts
 * rows mid-walk — the accepted price of every numbered admin list, and the owner's call
 * (2026-08-31) over the cursor walk this screen started with.
 *
 * Visits view groups each visitor's requests while no more than two minutes pass
 * between them: a burst of pages in seconds is an assistant answering a question,
 * a trickle is a crawl. It pages with the same numbered strip as the rows: the
 * server counts every visit, and never splits one across two pages.
 *
 * The footer always states what the view CANNOT show: nothing older than the retention
 * window exists, and a busy site's row cap may have discarded rows inside it. A log that
 * quietly stops short reads as "that's everything".
 */
import { withRetryHint } from '../js/plainError.js';
import SelectMenu from './SelectMenu.vue';
import CardSkeleton from './CardSkeleton.vue';
import PagerBar from './PagerBar.vue';
import { uaTip } from '../js/uaTip.js';
import { surfaceName, isRenamed } from '../js/surfaceNames.js';
import { shortTitle, readablePath } from '../js/pageName.js';
import { formatDay, formatStamp, siteClock, siteToday } from '../js/wpDate.js';

// ⛔ ONE DEFINITION OF "NO FILTERS", because three copies of this literal used to
// drift: a filter added to the initial state but missed in Clear all is one the
// owner can set and cannot unset. A fresh object every call — the lists are
// mutable and must never be shared between the state and a reset.
// `post` has no control of its own: it arrives from Your Content's "See every
// read" and shows as a removable chip naming the page.
const noFilters = () => ({
  from: '', to: '', agent: [], endpoint: [], network: [], ua: '', verdict: [], signer: [], post: '',
  // Typed words, found in the client, address, user agent or network (12-06).
  q: '',
  // '' hides this site's own loopback calls (cron, site health); 'show' lists them.
  self: '',
});
// Whether a filter set narrows anything. An empty LIST is no filter, exactly as
// an empty string is.
const anyFilter = (f) => Object.values(f).some((v) => (Array.isArray(v) ? v.length > 0 : v !== ''));
// The filters whose control is multi-select, so a single value arriving from a
// dashboard drill-down gets wrapped into the list shape the picker expects.
const LIST_FILTERS = ['agent', 'endpoint', 'network', 'verdict', 'signer'];
// Remembers Rows or Visits per browser. A convenience only: storage can be
// blocked, so every read and write is guarded and Rows is the fallback.
const VIEW_KEY = 'agentimus.requestLog.view';
// How many things a visit names in its Read cell; the rest are "+N more", and
// the hover lists every one.
const VISIT_TARGETS = 4;
const savedView = () => {
  try {
    const v = window.localStorage.getItem(VIEW_KEY);
    return 'visits' === v || 'pages' === v ? v : 'rows';
  } catch (e) {
    return 'rows';
  }
};

export default {
  name: 'RequestLog',
  components: { SelectMenu, CardSkeleton, PagerBar },
  mixins: [uaTip],
  props: {
    api: { type: Object, default: null },
    // Rendered with v-show, so it stays mounted across tab switches. Fetch on first reveal.
    active: { type: Boolean, default: false },
    // A drill-down from a dashboard row: filter keys to apply on arrival
    // (plus a seq stamp so repeat clicks on the same row still re-apply).
    preset: { type: Object, default: null },
  },
  emits: ['flash', 'navigate'],
  data() {
    return {
      VISIT_TARGETS,
      // ⭐ The five value filters are LISTS — his call, 2026-08-21. `from`/`to`/`ua`
      // stay single: a date range already IS a range, and `ua` is a prefix match.
      // What the controls show. Nothing is fetched until Apply (12-06 his
      // call): picks wait, so a half-made choice never reloads the table.
      filters: noFilters(),
      // What the table on screen was fetched with.
      appliedFilters: noFilters(),
      // What a link from the Dashboard says this list is, while its filters stand.
      landed: { note: '', filters: '' },
      // The title of the page `filters.post` narrows to, for its chip.
      postTitle: '',
      // Distinct values seen in the retained window; fetched once, alongside the first page.
      facets: { agents: [], endpoints: [], networks: [], signers: [] },
      rows: [],
      total: 0,
      retentionDays: 30,
      verifyOn: false,
      identifyOn: false,
      // Whether the page-view stream is on — the footer says which site it is
      // describing, so an empty log is never read as "nothing came".
      pageViewsOn: false,
      autoPrune: true,
      maxRows: 50000,
      // 25, not 50: the edge cards live below this log now, and a 50-row page
      // pushed them a full screen further away than they need to be.
      perPage: 25,
      // The 1-based page the strip is on. The server takes it as an offset;
      // total ÷ perPage tells the pager how many there are.
      page: 1,
      // ⛔ Every load takes a ticket; only the newest one may write. Two loads
      // can be in flight at once — a drill-down starts a filtered read while the
      // reveal's unfiltered one is still out — and without this the SLOWER
      // response wins whichever it is, which is how a filtered screen ends up
      // showing an unfiltered count.
      reqSeq: 0,
      // Each view keeps its own order; the defaults are the orders each view
      // always had — newest request, newest visit, most-read page.
      sorts: {
        rows: { by: 'at', dir: 'desc' },
        visits: { by: 'last', dir: 'desc' },
        pages: { by: 'bots', dir: 'desc' },
      },
      // 'rows' or 'visits'. Both page by number; `visitTotal` counts visits the
      // way `total` counts requests.
      view: savedView(),
      visits: [],
      visitTotal: 0,
      // The Pages view: one line per post or page, the same reads Your Content counts.
      pageLines: [],
      pageTotal: 0,
      unattributed: 0,
      noAddress: 0,
      pagesKnownSince: '',
      pagesMatching: false,
      pagesRange: { from: '', to: '' },
      gapSeconds: 120,
      // Which visits show their requests, by the visit's id.
      expanded: {},
      loading: false,
      loaded: false,
      error: '',
    };
  },
  computed: {
    sort() {
      return this.sorts[this.view] || this.sorts.rows;
    },
    // By visitor's columns. Addresses sorts by how many different ones a visit read.
    visitColumns() {
      return [
        { key: 'client', label: 'Client' },
        { key: 'requests', label: 'Requests' },
        // ⭐ One word per meaning across all three tabs (his call, 12-15): what was
        // read is an Address in Every request, so here it is Addresses.
        { key: 'read', label: 'Addresses' },
        ...(this.hasNetwork ? [{ key: 'network', label: 'Network' }] : []),
        { key: 'last', label: 'Last request' },
      ];
    },
    // By page's columns. Bots sorts by how many different bots read the page.
    pageColumns() {
      return [
        { key: 'title', label: 'Page' },
        { key: 'bots', label: 'Bot reads' },
        { key: 'ai', label: 'Readers from AI' },
        // ⭐ "Bots", the same word on every screen that lists who read a page
        // (here, Your Content, Page Insight — his call, 12-15). Not "Clients":
        // a client also covers scripts and browsers, which these counts leave
        // out. It pairs with "Bot reads" and "Last bot read" beside it.
        { key: 'readby', label: 'Bots' },
        { key: 'last', label: 'Last bot read' },
      ];
    },
    // Any filter in effect on the table on screen.
    hasFilters() {
      return anyFilter(this.appliedFilters);
    },
    // Gone as soon as the reader filters for themselves: the words would be wrong.
    landingNote() {
      return this.landed.note && 'pages' !== this.view && this.landed.filters === JSON.stringify(this.appliedFilters) ? this.landed.note : '';
    },
    // Picks made but not applied yet.
    dirty() {
      return JSON.stringify(this.filters) !== JSON.stringify(this.appliedFilters);
    },
    // Clear has something to clear: a pick on screen, or a filter in effect.
    canClear() {
      return anyFilter(this.filters) || anyFilter(this.appliedFilters);
    },
    // Only meaningful once "identify every bot" has attributed something. Read from the
    // facets, not the current page — a filtered page can be all-blank while the site does
    // have network data, and the column would vanish mid-session.
    hasNetwork() {
      return this.facets.networks.length > 0;
    },
    // '' is a real option — it clears the filter — so it leads each list. Just "Any": the
    // label above the control already says which field it is, and "Any endpoint" is wide
    // enough to ellipsis inside a 109px trigger.
    agentOptions() {
      return [{ value: '', label: 'Any' }, ...this.facets.agents];
    },
    // ⛔ THE PICKER SAYS WHAT THE TABLE SAYS. The facets arrive as raw keys, and
    // spreading them straight in put `markdown` and `rest:discovery` in the
    // dropdown while the column beside it read "Page markdown (.md)" and
    // "Discovery (REST API)" — two vocabularies for one thing, on one screen.
    // Adding `page` made it plainly wrong rather than merely untidy: "page" reads
    // like a file. The VALUE stays the raw key, because that is what the server
    // matches on; only the label is translated.
    endpointOptions() {
      return [
        { value: '', label: 'Any' },
        ...this.facets.endpoints.map((v) => ({ value: v, label: surfaceName(v) })),
      ];
    },
    networkOptions() {
      return [{ value: '', label: 'Any' }, ...this.facets.networks];
    },
    verdictOptions() {
      return [
        { value: '', label: 'Any' },
        { value: '1', label: 'Verified' },
        { value: '2', label: 'Spoofed' },
        { value: '0', label: 'Unchecked' },
        { value: 'served', label: 'Served (not refused)' },
        { value: 'refused', label: 'Refused (not served)' },
      ];
    },
    // ⭐ "Signed by anyone" leads the list and is not a facet. Almost nothing signs
    // its requests yet, so the signer facet is usually empty — and an owner whose
    // question is "has ANY assistant signed to me?" cannot ask it by picking a name
    // they have never seen. `*` asks it. An empty result is then a real answer, and
    // the control stays on screen to give it.
    signerOptions() {
      return [
        { value: '', label: 'Any' },
        { value: '*', label: 'Signed by anyone' },
        ...this.facets.signers,
      ];
    },
    // Why a row shows a dash. Two honest reasons, and the wording must not imply
    // the client passed anything: most visitors simply have no identity to check.
    nomarkTip() {
      return this.verifyOn
        ? 'No identity check — this client claims no crawler that can be verified (browsers and scripts never do). It was served normally.'
        : 'No identity check — “Verify bot identities” is off, so no client’s claim was checked. Turn it on in Settings → Bots.';
    },
    // Why a row has no network. Two honest cases again: the lookup wasn't run at
    // all, or it ran and couldn't attribute this address to an organisation.
    // What each less obvious filter means, behind the (i) beside its label.
    verificationTip() {
      return 'Whether a bot is who its User-Agent says. A request using the name of a bot that publishes a way to check it (Googlebot, Bingbot, Applebot, DuckDuckBot, PerplexityBot) is checked against that, while “Verify bot identities” is on in Settings → Bots. Every other client stays unchecked.';
    },
    signatureTip() {
      return 'Some AI agents sign each request with a key they publish (Web Bot Auth). A valid signature proves who sent it. Most bots don’t sign yet, so this list is often empty.';
    },
    networkFilterTip() {
      return 'The organisation that owns the address a request came from, such as amazonaws.com. Found only while “Identify every bot by reverse DNS” is on in Settings → Bots.';
    },
    networkTip() {
      return this.identifyOn
        ? 'No network — the lookup couldn’t attribute this visitor to an organisation. Common for home broadband, small hosts and anything behind a privacy proxy.'
        : 'No network — “Identify every bot” is off, so visitors aren’t looked up. Turn it on in Settings → Bots to see which organisation each one belongs to.';
    },
    // What the empty state and the footer test: the list on screen, either kind.
    viewHint() {
      return {
        rows: 'Every Request: each request a crawler or AI assistant made, newest first.',
        visits: 'By Client: each client’s requests grouped together. Several pages read within seconds usually means someone asked an AI a question; one page at a time is a crawl.',
        pages: 'By Page: your posts and pages, the most read first — how often bots read each one, and how many readers AI assistants sent you.',
      }[this.view] || '';
    },
    shown() {
      if ('pages' === this.view) return this.pageLines;
      return 'visits' === this.view ? this.visits : this.rows;
    },
    gapMinutes() {
      return Math.round(this.gapSeconds / 60);
    },
    pageStart() {
      return (this.page - 1) * this.perPage;
    },
    pages() {
      const count = { visits: this.visitTotal, pages: this.pageTotal }[this.view] ?? this.total;
      return Math.max(1, Math.ceil(count / this.perPage));
    },
    pageFrom() {
      return this.shown.length ? this.pageStart + 1 : 0;
    },
    pageTo() {
      return this.pageStart + this.shown.length;
    },
    // The columns, in the order they are drawn. `key` is what the server sorts by.
    columns() {
      // ⭐ `w` is the DECLARED width, and it is why the header stops moving.
      // With table-layout:fixed these are the whole story — the browser never
      // measures the cells — so a sort that brings longer values onto the page
      // cannot re-proportion the table under the pointer. ⛔ User-Agent has no
      // width on purpose: it takes whatever is left, which is the one column
      // that should absorb the slack rather than fight for it.
      return [
        { key: 'client', label: 'Client', w: '18%' },
        { key: 'status', label: 'Status', cls: 'ar-log__statuscol', w: '96px' },
        { key: 'endpoint', label: 'Address', w: '20%' },
        ...(this.hasNetwork ? [{ key: 'network', label: 'Network', w: '14%' }] : []),
        { key: 'ua', label: 'User-Agent' },
        // A fixed width that holds the longest date in full ("September 30,
        // 2026 11:59 pm"): a share of the table clipped it to "4:0…" on a
        // laptop-width window. User-Agent gives up the room.
        { key: 'at', label: 'Requested at', w: '190px' },
      ];
    },
  },
  watch: {
    // The freshness contract: every reveal re-reads the CURRENT page — same
    // filters, same page, exactly what the refresh button beside the title
    // does — so a return between polls never shows a log frozen at the last
    // visit. Deferred a tick so a dashboard drill-down's preset fetch (its
    // watcher fires first and starts a page-one load) is never raced by a
    // stale read: if a load is already in flight, this one stands down.
    active(on) {
      if (!on) return;
      if (!this.loaded) {
        this.load();
        return;
      }
      this.$nextTick(() => {
        if (!this.loading) this.load(this.page);
      });
    },
    // A dashboard row's drill-down: start from clean filters, apply the preset
    // keys, and refetch if the log has already loaded once (first reveal picks
    // the filters up by itself).
    // ⛔ ALWAYS re-reads, never "only if we have loaded once". The active
    // watcher above is declared first and therefore fires first, so on a FIRST
    // visit it had already started an UNFILTERED load by the time these filters
    // arrived — and the old `if (this.loaded)` guard then declined to correct
    // it. His catch, 2026-08-21: "4 caught faking an identity" landed on all 165
    // rows. The ticket in load() makes the superseded read harmless.
    preset(p) {
      if (!p) return;
      const { seq, postTitle, note, ...keys } = p;
      this.postTitle = postTitle || '';
      // ⚠️ A preset is written by whoever links here (a dashboard row sends
      // `{ verdict: '2' }`), so it arrives in the SINGLE shape. Normalise it —
      // otherwise the picker gets a string where it expects a list and shows
      // nothing as ticked while the query is filtered.
      const listed = {};
      Object.keys(keys).forEach((k) => {
        listed[k] = LIST_FILTERS.includes(k) && !Array.isArray(keys[k])
          ? (keys[k] === '' || keys[k] === null || keys[k] === undefined ? [] : [keys[k]])
          : keys[k];
      });
      this.filters = { ...noFilters(), ...listed };
      this.landed = { note: note || '', filters: JSON.stringify(this.filters) };
      // The sender counted requests, so requests are listed, whichever tab was
      // open last. Not saved: the reader's own choice returns next time.
      this.view = 'rows';
      this.apply();
    },
  },
  mounted() {
    if (this.active) this.load();
  },
  methods: {
    withRetryHint,
    surfaceName,
    isRenamed,
    shortTitle,
    readablePath,
    async loadFacets() {
      if (!this.api) return;
      try {
        const f = await this.api.getActivityLogFacets();
        this.facets = {
          agents: f.agents || [],
          endpoints: f.endpoints || [],
          networks: f.networks || [],
          signers: f.signers || [],
        };
      } catch (e) {
        // Non-fatal: the log still lists and pages. The dropdowns just have nothing to
        // offer, so don't surface an error over a working table.
        this.facets = { agents: [], endpoints: [], networks: [], signers: [] };
      }
    },
    setView(view) {
      if (view === this.view) return;
      this.view = view;
      try {
        window.localStorage.setItem(VIEW_KEY, view);
      } catch (e) {
        // Not remembered; the switch still works for this visit.
      }
      this.load(1);
    },
    // Every reader of the log comes through here, so a filter, a pivot or a
    // refresh lands on whichever view is showing.
    load(page = 1) {
      if ('pages' === this.view) return this.loadPages(page);
      return 'visits' === this.view ? this.loadVisits(page) : this.loadRows(page);
    },
    // The log's limits and switches, which every view's answer carries: the notes
    // under the list and the dashes in it speak from these.
    takeSettings(res) {
      this.retentionDays = res.retentionDays || 30;
      this.verifyOn = !!res.verifyOn;
      this.identifyOn = !!res.identifyOn;
      this.pageViewsOn = !!res.pageViewsOn;
      this.autoPrune = res.autoPrune !== false;
      this.maxRows = res.maxRows || 50000;
    },
    // ⭐ Only the dates reach the Pages view — a client or status filter would
    // make a page's line disagree with its Your Content row, so the screen
    // hides those controls here rather than ignore them silently.
    async loadPages(page = 1) {
      if (!this.api) return;
      if (!this.loaded) this.loadFacets();
      this.loading = true;
      this.error = '';
      const seq = ++this.reqSeq;
      try {
        const res = await this.api.getActivityLog({
          from: this.appliedFilters.from,
          to: this.appliedFilters.to,
          group: 'pages',
          offset: (page - 1) * this.perPage,
          per_page: this.perPage,
          orderby: this.sort.by,
          order: this.sort.dir,
        });
        if (seq !== this.reqSeq) return;
        this.pageLines = res.pages || [];
        this.pageTotal = res.pageTotal || 0;
        this.unattributed = res.unattributed || 0;
        this.noAddress = res.noAddress || 0;
        this.pagesKnownSince = res.knownSince || '';
        this.pagesMatching = !!res.matching;
        this.pagesRange = { from: res.from || '', to: res.to || '' };
        this.takeSettings(res);
        this.page = page;
        this.loaded = true;
      } catch (e) {
        if (seq !== this.reqSeq) return;
        this.error = (e && e.message) || 'Unable to load the Request Log.';
        this.pageLines = [];
        this.pageTotal = 0;
      } finally {
        if (seq === this.reqSeq) this.loading = false;
      }
    },
    // A page's line opens its reads: the Rows view, narrowed to that page and to
    // the same dates, so every row behind the number is one scroll away.
    openPage(p) {
      this.filters = { ...noFilters(), from: this.appliedFilters.from, to: this.appliedFilters.to, post: p.postId };
      this.postTitle = p.title;
      this.view = 'rows';
      try {
        window.localStorage.setItem(VIEW_KEY, 'rows');
      } catch (e) {
        // Not remembered; the switch still works for this visit.
      }
      this.apply();
    },
    readByLine(p) {
      const names = (p.readBy || []).map((b) => `${b.label} ${b.hits}`);
      const more = (p.botKinds || 0) - names.length;
      return names.join(', ') + (more > 0 ? `, +${more} more` : '');
    },
    dayText(day) {
      return formatDay(day);
    },
    // The log's days are the site's days. A reader ahead of the site can pick a
    // day it has not reached, and an empty list then looks like nobody came
    // (12-17 at 04:55, when these days still ran on UTC).
    notStarted() {
      const from = this.appliedFilters.from;
      const today = siteToday();
      if (!from || from <= today) return '';
      return `${this.dayText(from)} has not started yet on your site, where it is still ${this.dayText(today)} (Settings → General → Timezone). Pick ${this.dayText(today)} to see the latest requests.`;
    },
    rangeLabel() {
      const { from, to } = this.pagesRange;
      if (!from) return '';
      return from === to ? formatDay(from) : `${formatDay(from)} – ${formatDay(to)}`;
    },
    // The days the applied filter picked, for the count under Every Request.
    filteredDays() {
      const { from, to } = this.appliedFilters;
      if (from && to) return from === to ? formatDay(from) : `${formatDay(from)} – ${formatDay(to)}`;
      if (from) return `since ${formatDay(from)}`;
      return to ? `up to ${formatDay(to)}` : '';
    },
    async loadVisits(page = 1) {
      if (!this.api) return;
      if (!this.loaded) this.loadFacets();
      this.loading = true;
      this.error = '';
      const seq = ++this.reqSeq;
      try {
        const res = await this.api.getActivityLog({
          ...this.appliedFilters,
          group: 'visits',
          offset: (page - 1) * this.perPage,
          per_page: this.perPage,
          orderby: this.sort.by,
          order: this.sort.dir,
        });
        if (seq !== this.reqSeq) return;
        this.visits = res.visits || [];
        this.visitTotal = res.visitTotal || 0;
        this.expanded = {};
        this.total = res.total || 0;
        this.gapSeconds = res.gapSeconds || 120;
        this.takeSettings(res);
        this.page = page;
        this.loaded = true;
      } catch (e) {
        if (seq !== this.reqSeq) return;
        this.error = (e && e.message) || 'Unable to load the Request Log.';
        this.visits = [];
        this.visitTotal = 0;
        this.total = 0;
      } finally {
        if (seq === this.reqSeq) this.loading = false;
      }
    },
    // "5 requests in 40 s" — the shape that tells a question from a crawl.
    visitSize(v) {
      if (v.count === 1) return '1';
      if (v.seconds < 60) return `${v.count} in ${Math.max(1, v.seconds)} s`;
      return `${v.count} in ${Math.round(v.seconds / 60)} min`;
    },
    // The full list on hover — only when the cell hides some of it: names cut
    // off by the column, or more names than the line carries (his catch, 12-14:
    // a tooltip repeating text already in full view is noise).
    readTip(e, v) {
      const names = e.currentTarget.querySelector('.ar-visit__names');
      const clipped = names && names.scrollWidth > names.clientWidth + 1;
      if (clipped || this.visitRead(v, this.VISIT_TARGETS).more) this.showUaTip(e, this.visitRead(v, 0).names, '');
    },
    // What a visit read: the first `limit` names as one line, and how many more
    // there are. `limit` 0 names them all (the hover).
    visitRead(v, limit) {
      const names = this.visitTargets(v).map((r) => (r.path ? r.title || this.readablePath(r.path) : surfaceName(r.endpoint)));
      const shown = limit ? names.slice(0, limit) : names;
      // A sorted visit says how many different addresses it read in all (its
      // rows stop at 50), so "+N more" agrees with the Addresses sort.
      const all = Math.max(names.length, v.read || 0);
      return { names: shown.join(', '), more: all - shown.length };
    },
    // A request's time of day; the visit's own line already carries the date.
    clock(iso) {
      const d = new Date(iso);
      return Number.isNaN(d.getTime()) ? '' : siteClock(d);
    },
    // The distinct things a visit read, in the order it read them (oldest first).
    visitTargets(v) {
      const seen = new Set();
      const out = [];
      [...v.rows].reverse().forEach((r) => {
        const key = r.path || r.endpoint;
        if (seen.has(key)) return;
        seen.add(key);
        out.push(r);
      });
      return out;
    },
    toggleVisit(id) {
      this.expanded = { ...this.expanded, [id]: !this.expanded[id] };
    },
    async loadRows(page = 1) {
      if (!this.api) return;
      if (!this.loaded) this.loadFacets();
      this.loading = true;
      this.error = '';
      const seq = ++this.reqSeq;
      try {
        const res = await this.api.getActivityLog({
          ...this.appliedFilters,
          offset: (page - 1) * this.perPage,
          per_page: this.perPage,
          orderby: this.sort.by,
          order: this.sort.dir,
        });
        // A superseded read must not repaint the screen it lost.
        if (seq !== this.reqSeq) return;
        this.rows = res.rows || [];
        this.total = res.total || 0;
        this.takeSettings(res);
        this.page = page;
        this.loaded = true;
      } catch (e) {
        if (seq !== this.reqSeq) return;
        // A 400 from a malformed date arrives here with the server's own message; show it
        // rather than a generic failure, because it tells the owner exactly what to fix.
        this.error = (e && e.message) || 'Unable to load the Request Log.';
        this.rows = [];
        this.total = 0;
      } finally {
        if (seq === this.reqSeq) this.loading = false;
      }
    },
    // Applies what the controls show and reads page one.
    apply() {
      this.appliedFilters = JSON.parse(JSON.stringify(this.filters));
      this.load(1);
    },
    // ⭐ Clicking a header sorts the WHOLE filtered set, not the page on screen —
    // sorting 50 visible rows while calling it "sorted" is the lie this avoids.
    // Same column toggles direction; a new one starts at its natural end: newest
    // first for a time, A→Z for a name.
    sortBy(key) {
      if (!key) return;
      // A count or a time starts at its big end (most, newest); a name at A.
      const bigFirst = ['at', 'last', 'requests', 'read', 'bots', 'ai', 'readby'].includes(key);
      this.sorts = {
        ...this.sorts,
        [this.view]: this.sort.by === key
          ? { by: key, dir: 'asc' === this.sort.dir ? 'desc' : 'asc' }
          : { by: key, dir: bigFirst ? 'desc' : 'asc' },
      };
      this.load(1);
    },
    sortState(key) {
      if (!key || this.sort.by !== key) return 'none';
      return 'asc' === this.sort.dir ? 'ascending' : 'descending';
    },
    reset() {
      this.filters = noFilters();
      this.postTitle = '';
      this.apply();
    },
    clearPost() {
      this.filters = JSON.parse(JSON.stringify(this.appliedFilters));
      this.filters.post = '';
      this.postTitle = '';
      this.apply();
    },
    goPage(n) {
      this.load(n);
    },
    // Click a cell to pivot the whole log onto that value — the fastest path from
    // "this row looks odd" to "show me everything this client did".
    pivot(key, value) {
      if (!value) return;
      // Clicking a cell REPLACES that control's selection rather than adding to
      // it: "show me everything this client did" is a fresh question, not a
      // widening of the one already on screen.
      // From what is in effect, not from unapplied picks.
      const next = JSON.parse(JSON.stringify(this.appliedFilters));
      next[key] = Array.isArray(next[key]) ? [value] : value;
      this.filters = next;
      this.apply();
    },
    verdictLabel(v) {
      if (v === 1) return 'verified';
      if (v === 2) return 'spoofed';
      return '';
    },
    // ONE mark per row — the row's outcome, not a pile of labels. A refusal
    // outranks everything: whatever the identity story was, "it got nothing" is
    // the fact that matters, and the hover carries the why. Ordinary rows show a
    // dash rather than an empty cell, the same way the Network column already
    // reads when there's nothing to say.
    /**
     * What a row's markdown ask means for a page URL. Equal ranking is the common
     * case and the one an owner misreads: the client asked, but would still get HTML.
     */
    markdownTip(r) {
      if (r.prefersMarkdown) return 'Asked for markdown first. A page URL answers it with markdown only if Accept negotiation is turned on.';
      return 'Accepts markdown, but not ahead of HTML, so a page URL answers it with HTML. The .md address always gives markdown.';
    },
    statusMark(r) {
      if (r.refused) {
        const why = r.signer
          ? `Its signature claimed ${r.signer} and failed the maths.`
          : 'It claimed a crawler its operator’s own check disproved.';
        return {
          text: 'refused',
          cls: 'is-refused',
          tip: `Turned away — refused before anything was served, so it counts toward none of your read totals. ${why}`,
        };
      }
      if (r.verdict === 2) {
        return {
          text: r.signer ? 'forged' : 'spoofed',
          cls: 'is-spoofed' + (r.signer ? ' is-signed' : ''),
          tip: r.signer
            ? `Signature failed — it claimed ${r.signer} but the maths didn’t check out.`
            : 'Failed the identity check — an impostor.',
        };
      }
      if (r.verdict === 1) {
        return {
          text: r.signer ? 'signed' : 'verified',
          cls: 'is-verified' + (r.signer ? ' is-signed' : ''),
          tip: r.signer
            ? `Cryptographically verified — signed by ${r.signer}.`
            : 'Verified — the address really belongs to this operator.',
        };
      }
      // A signature that verified, from an operator this site has no opinion
      // about. The maths is as sound as any row above; what's missing is anyone
      // to vouch for the name behind it — so it says so, and does NOT borrow the
      // verified mark. Calling this "unchecked" would be false: it was checked.
      if (r.signer) {
        return {
          text: 'signed',
          cls: 'is-none is-signed',
          tip: `Signed by ${r.signer}, and the signature checks out — but that's an operator this site doesn't recognise, so it earns no extra trust. Identity, not reputation.`,
        };
      }
      // No verdict is still an ANSWER, so it gets a word like every other row —
      // a dash makes the reader guess, and most rows land here.
      return { text: 'unchecked', cls: 'is-none', tip: this.nomarkTip };
    },
    // The exact moment, in the site's own date/time format. formatStamp takes a
    // DATE, not an ISO string — handing it the string rendered an empty cell.
    stamp(iso) {
      const d = new Date(iso);
      return Number.isNaN(d.getTime()) ? '' : formatStamp(d);
    },
  },
};
</script>

<template>
  <section class="ar-card ar-log">
    <!-- The page header already carries the title and the one-line explanation; repeating
         them here would just be the same sentence twice on one screen. -->
    <div class="ar-card__head ar-card__head--inline">
      <div class="ar-card__titlewrap">
        <h2 class="ar-card__title">Requests</h2>
        <!-- Refreshes THIS page of results, keeping the filters and the page — the same
             "update this card" affordance the readiness report uses beside its own title.
             (The cursor era passed `before` here, a name this template never had, so
             refresh silently reset to the newest page; `page` is real and stays put.) -->
        <button
          type="button"
          class="ar-log__refresh"
          :class="{ 'is-busy': loading }"
          :disabled="loading"
          :aria-label="loading ? 'Reloading the requests…' : 'Reload these requests'"
          @mouseenter="showUaTip($event, loading ? 'Reloading…' : 'Reload these requests', '')"
          @mouseleave="hideUaTip"
          @click="load(page)"
        >
          <svg viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><polyline points="23 4 23 10 17 10" /><polyline points="1 20 1 14 7 14" /><path d="M3.51 9a9 9 0 0 1 14.85-3.36L23 10M1 14l4.64 4.36A9 9 0 0 0 20.49 15" /></svg>
        </button>
      </div>
      <div class="ar-rev-tabs ar-log__view" role="tablist" aria-label="Show the log as">
        <button type="button" class="ar-rev-tab" :class="{ 'is-active': view === 'rows' }" role="tab" :aria-selected="view === 'rows'" @click="setView('rows')">Every Request</button>
        <button type="button" class="ar-rev-tab" :class="{ 'is-active': view === 'visits' }" role="tab" :aria-selected="view === 'visits'" @click="setView('visits')">By Client</button>
        <button type="button" class="ar-rev-tab" :class="{ 'is-active': view === 'pages' }" role="tab" :aria-selected="view === 'pages'" @click="setView('pages')">By Page</button>
      </div>
    </div>
    <!-- ⭐ Each view named as the question it answers, his call 2026-10-19: the tab
         names alone ("Visits", "Pages") meant nothing to someone who is not technical,
         and "visit" also meant HUMANS on the next screen over. -->
    <p class="ar-log__viewhint">{{ viewHint }}</p>

    <!-- Client, endpoint and network are closed sets drawn from the log itself, so they're
         dropdowns: nobody should have to type "Bytespider (ByteDance)" exactly. Only the
         User-Agent is free text, because it's an unbounded string and the match is a prefix. -->
    <!-- By page keeps only the dates, so the box shrinks to one line — From, To,
         Filter — instead of a tall panel with two small fields in it (his catch). -->
    <!-- 12-06 UI review: the questions most visits ask (which client, which
         days) stay in view; the rest wait behind "More filters", which counts
         the ones in use. Results follow the controls — no Filter button. -->
    <!-- 12-06 his call: every filter in view at once, in a grid that never
         moves; picks wait for Apply (Enter in a box applies too). Clear is a
         real button, always in its place, greyed until there is something to
         clear. "Not applied yet" holds its own line so it moves nothing. -->
    <div class="ar-log__filters ar-logf" :class="{ 'is-dates-only': view === 'pages', 'has-network': hasNetwork && view !== 'pages' }">
      <div class="ar-logf__grid">
        <div v-if="view !== 'pages'" class="ar-log__field ar-log__field--q">
          <span class="ar-log__label">Search</span>
          <input v-model.trim="filters.q" class="ar-input" type="search" placeholder="A client, an address or a user agent — e.g. GPTBot or /about" aria-label="Search the log" @keyup.enter="apply" />
        </div>
        <div v-if="view !== 'pages'" class="ar-log__field">
          <span class="ar-log__label">Client</span>
          <SelectMenu v-model="filters.agent" :options="agentOptions" multiple aria-label="Filter by client" />
        </div>
        <div v-if="view !== 'pages'" class="ar-log__field">
          <span class="ar-log__label">Address</span>
          <SelectMenu v-model="filters.endpoint" :options="endpointOptions" multiple mono aria-label="Filter by address" />
        </div>
        <div v-if="view !== 'pages'" class="ar-log__field">
          <span class="ar-log__labelrow"><span class="ar-log__label">Verification</span><span v-tip="verificationTip" class="ar-brief__i" tabindex="0" role="img" aria-label="What this means"><svg viewBox="0 0 16 16" width="11" height="11" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" aria-hidden="true"><circle cx="8" cy="8" r="6.4" /><path d="M8 7.4v3.2" /><path d="M8 5.1v.1" /></svg></span></span>
          <SelectMenu v-model="filters.verdict" :options="verdictOptions" multiple aria-label="Filter by verification" />
        </div>
        <div v-if="view !== 'pages'" class="ar-log__field">
          <span class="ar-log__labelrow"><span class="ar-log__label">Signature</span><span v-tip="signatureTip" class="ar-brief__i" tabindex="0" role="img" aria-label="What this means"><svg viewBox="0 0 16 16" width="11" height="11" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" aria-hidden="true"><circle cx="8" cy="8" r="6.4" /><path d="M8 7.4v3.2" /><path d="M8 5.1v.1" /></svg></span></span>
          <SelectMenu v-model="filters.signer" :options="signerOptions" multiple aria-label="Filter by signature" />
        </div>
        <div v-if="hasNetwork && view !== 'pages'" class="ar-log__field">
          <span class="ar-log__labelrow"><span class="ar-log__label">Network</span><span v-tip="networkFilterTip" class="ar-brief__i" tabindex="0" role="img" aria-label="What this means"><svg viewBox="0 0 16 16" width="11" height="11" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" aria-hidden="true"><circle cx="8" cy="8" r="6.4" /><path d="M8 7.4v3.2" /><path d="M8 5.1v.1" /></svg></span></span>
          <SelectMenu v-model="filters.network" :options="networkOptions" multiple mono aria-label="Filter by network" />
        </div>
        <div v-if="view !== 'pages'" class="ar-log__field ar-log__field--ua">
          <span class="ar-log__label">User-Agent starts with</span>
          <input v-model.trim="filters.ua" class="ar-input" type="text" placeholder="e.g. Mozilla/5.0" aria-label="User-Agent starts with" @keyup.enter="apply" />
        </div>
        <div class="ar-log__field ar-log__field--date">
          <span class="ar-log__label">From</span>
          <input v-model="filters.from" class="ar-input" type="date" aria-label="From date" @keyup.enter="apply" />
        </div>
        <div class="ar-log__field ar-log__field--date">
          <span class="ar-log__label">To</span>
          <input v-model="filters.to" class="ar-input" type="date" aria-label="To date" @keyup.enter="apply" />
        </div>
      </div>
      <div class="ar-logf__foot">
        <label v-if="view !== 'pages'" class="ar-log__self">
          <input type="checkbox" :checked="filters.self === 'show'" @change="filters.self = $event.target.checked ? 'show' : ''" />
          Show this site’s own calls
          <span v-tip="'WordPress calling its own site — scheduled tasks, Site Health. Hidden by default: it is your site, not a visitor.'" class="ar-brief__i" tabindex="0" role="img" aria-label="More about this"><svg viewBox="0 0 16 16" width="12" height="12" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" aria-hidden="true"><circle cx="8" cy="8" r="6.4" /><path d="M8 7.4v3.2" /><path d="M8 5.1v.1" /></svg></span>
        </label>
        <span class="ar-logf__state" role="status">{{ dirty ? 'Not applied yet' : '' }}</span>
        <div class="ar-logf__btns">
          <button type="button" class="ar-btn ar-btn--ghost" :disabled="loading || !canClear" @click="reset">Clear</button>
          <button type="button" class="ar-btn" :disabled="loading || !dirty" @click="apply">Apply Filters</button>
        </div>
      </div>

      <p v-if="appliedFilters.post && view !== 'pages'" class="ar-log__pagechip ar-narrowed">
        <span class="ar-narrowed__text">
          Showing only requests for <b>{{ postTitle || `post #${appliedFilters.post}` }}</b>. This includes proven fakes,
          refused requests, scripts and WordPress sites, which the page's traffic count leaves out.
        </span>
        <button type="button" class="ar-linkbtn ar-linkbtn--act" :disabled="loading" @click="clearPost">Show Every Page</button>
      </p>

    </div>

    <p v-if="landingNote" class="ar-log__landed ar-narrowed" role="status">
      <span class="ar-narrowed__text">{{ landingNote }}</span>
      <button type="button" class="ar-linkbtn ar-linkbtn--act" :disabled="loading" @click="reset">Show Every Request</button>
    </p>

    <InlineAlert v-if="error" type="error" :text="withRetryHint(error)" />

    <!-- First load in flight: the shared skeleton, not a bare "Loading…" — same
         treatment as Endpoint Activity and Agent Access. -->
    <CardSkeleton v-else-if="loading && !shown.length" lead="Loading the Request Log…" />

    <div v-else-if="!shown.length" class="ar-log__empty">
      <template v-if="notStarted()">{{ notStarted() }}</template>
      <template v-else-if="view === 'pages'">No post or page was read by a bot or visited from an AI answer in these days.</template>
      <template v-else-if="hasFilters">Nothing matched those filters.<template v-if="appliedFilters.self !== 'show'"> This site’s own calls are hidden; tick “Show this site’s own calls” to include them.</template> Press Clear to see every request again.</template>
      <template v-else>No requests recorded yet — the first time a crawler or an AI assistant fetches one of your AI files, its visit appears here.</template>
    </div>

    <!-- Pages: one line per post or page, busiest first — the same counts its Your
         Content row shows. A line opens its rows. -->
    <div v-else-if="view === 'pages'" class="ar-act-feedwrap">
      <div class="ar-act-reqs">
        <table class="ar-act-table ar-act-table--cards ar-log__table ar-logpages">
          <colgroup>
            <col />
            <col style="width: 11%" />
            <col style="width: 16%" />
            <col style="width: 26%" />
            <!-- Holds the longest date in full, like Every request's column. -->
            <col style="width: 190px" />
          </colgroup>
          <thead>
            <tr>
              <th
                v-for="c in pageColumns"
                :key="c.label"
                scope="col"
                :class="{ 'is-sortable': c.key, 'is-sorted': c.key && sort.by === c.key }"
                :aria-sort="sortState(c.key)"
              >
                <button v-if="c.key" type="button" class="ar-log__sort" @click="sortBy(c.key)">
                  {{ c.label }}
                  <span class="ar-log__sortmark" aria-hidden="true">
                    <svg width="9" height="12" viewBox="0 0 8 12">
                      <path d="M4 0.6l3.2 4h-6.4z" :class="{ 'is-on': sort.by === c.key && 'asc' === sort.dir }" />
                      <path d="M4 11.4l-3.2-4h6.4z" :class="{ 'is-on': sort.by === c.key && 'desc' === sort.dir }" />
                    </svg>
                  </span>
                </button>
                <template v-else>{{ c.label }}</template>
              </th>
            </tr>
          </thead>
          <tbody>
            <tr v-for="p in pageLines" :key="p.postId">
              <td data-label="Page">
                <!-- The name is in-app (it opens this page's rows); the arrow beside it
                     leaves for the page itself — two handlers, two marks. -->
                <span class="ar-log__pageline">
                  <button
                    type="button"
                    class="ar-log__pivot ar-logpages__name"
                    @mouseenter="shortTitle(p.title || `#${p.postId}`) !== (p.title || `#${p.postId}`) && showUaTip($event, p.title, '')"
                    @mouseleave="hideUaTip"
                    @click="openPage(p)"
                  >{{ shortTitle(p.title || `#${p.postId}`) }}</button>
                  <a v-if="p.url" class="ar-linkbtn ar-logpages__open" :href="p.url" target="_blank" rel="noopener" :aria-label="`Open ${p.title} in a new tab`"></a>
                  <button type="button" class="ar-linkbtn ar-log__insight" @click="$emit('navigate', { tab: 'page', post: p.postId })">Insight</button>
                </span>
              </td>
              <td data-label="Bot reads" class="ar-logpages__n">{{ p.bots.toLocaleString() }}</td>
              <td data-label="Readers from AI" class="ar-logpages__n">{{ p.ai.toLocaleString() }}</td>
              <td data-label="Bots" class="ar-logpages__by">{{ readByLine(p) || '—' }}</td>
              <td
                class="ar-log__seen"
                data-label="Last bot read"
                @mouseenter="p.last && clipTip($event, stamp(p.last))"
                @mouseleave="hideUaTip"
              >{{ p.last ? stamp(p.last) : '—' }}</td>
            </tr>
          </tbody>
        </table>
      </div>
    </div>

    <!-- Visits as a table, in the Rows view's own columns and type: one line per
         visit, what it read as plain text, its requests one click away. -->
    <div v-else-if="view === 'visits'" class="ar-act-feedwrap">
      <div class="ar-act-reqs">
        <table class="ar-act-table ar-act-table--cards ar-log__table ar-visits">
          <colgroup>
            <col style="width: 18%" />
            <col style="width: 13%" />
            <col />
            <col v-if="hasNetwork" style="width: 14%" />
            <col style="width: 190px" />
          </colgroup>
          <thead>
            <tr>
              <th
                v-for="c in visitColumns"
                :key="c.label"
                scope="col"
                :class="{ 'is-sortable': c.key, 'is-sorted': c.key && sort.by === c.key }"
                :aria-sort="sortState(c.key)"
              >
                <button v-if="c.key" type="button" class="ar-log__sort" @click="sortBy(c.key)">
                  {{ c.label }}
                  <span class="ar-log__sortmark" aria-hidden="true">
                    <svg width="9" height="12" viewBox="0 0 8 12">
                      <path d="M4 0.6l3.2 4h-6.4z" :class="{ 'is-on': sort.by === c.key && 'asc' === sort.dir }" />
                      <path d="M4 11.4l-3.2-4h6.4z" :class="{ 'is-on': sort.by === c.key && 'desc' === sort.dir }" />
                    </svg>
                  </span>
                </button>
                <template v-else>{{ c.label }}</template>
              </th>
            </tr>
          </thead>
          <tbody>
            <template v-for="v in visits" :key="v.id">
              <tr :class="{ 'is-open': expanded[v.id] }">
                <td class="ar-act-table__agent" data-label="Client">
                  <button
                    type="button"
                    class="ar-log__pivot"
                    :aria-label="`Show only ${v.agent}`"
                    @mouseenter="showUaTip($event, v.ua || 'Show only this client', v.ua ? 'Click to show only this client' : '')"
                    @mouseleave="hideUaTip"
                    @click="pivot('agent', v.agent)"
                  >{{ v.agent }}</button>
                </td>
                <td data-label="Requests">
                  <button
                    v-if="v.count > 1"
                    type="button"
                    class="ar-visit__toggle"
                    :aria-expanded="!!expanded[v.id]"
                    :aria-label="expanded[v.id] ? 'Hide the requests' : 'Show the requests'"
                    @click="toggleVisit(v.id)"
                  ><svg class="ar-visit__caret" viewBox="0 0 24 24" width="12" height="12" aria-hidden="true"><path d="M9 6l6 6-6 6" /></svg>{{ visitSize(v) }}<template v-if="v.partial">+</template></button>
                  <span v-else>{{ visitSize(v) }}</span>
                </td>
                <td
                  class="ar-visit__read"
                  data-label="Addresses"
                  @mouseenter="readTip($event, v)"
                  @mouseleave="hideUaTip"
                ><div class="ar-visit__readline"><span class="ar-visit__names">{{ visitRead(v, VISIT_TARGETS).names }}</span><span v-if="visitRead(v, VISIT_TARGETS).more" class="ar-visit__more">+{{ visitRead(v, VISIT_TARGETS).more }} more</span></div></td>
                <td v-if="hasNetwork" data-label="Network">
                  <span v-if="v.network" class="ar-act-feed__net">{{ v.network }}</span>
                  <span v-else class="ar-log__mark is-none">unknown</span>
                </td>
                <td
                  class="ar-log__seen"
                  data-label="Last request"
                  @mouseenter="clipTip($event, stamp(v.last))"
                  @mouseleave="hideUaTip"
                >{{ stamp(v.last) }}</td>
              </tr>
              <tr v-if="expanded[v.id]" class="ar-visit__detail">
                <td :colspan="hasNetwork ? 5 : 4">
                  <ol class="ar-visit__rows">
                    <li v-for="(r, i) in v.rows" :key="i">
                      <span class="ar-visit__rowat">{{ clock(r.at) }}</span>
                      <span
                        class="ar-log__mark"
                        :class="statusMark(r).cls"
                        tabindex="0"
                        @mouseenter="showUaTip($event, statusMark(r).tip, '')"
                        @focus="showUaTip($event, statusMark(r).tip, '')"
                        @mouseleave="hideUaTip"
                        @blur="hideUaTip"
                      >{{ statusMark(r).text }}</span>
                      <a
                        v-if="r.path"
                        class="ar-linkbtn ar-log__page"
                        :href="r.path"
                        target="_blank"
                        rel="noopener"
                      ><span class="ar-log__pagename">{{ r.title || readablePath(r.path) }}</span></a>
                      <code v-else class="ar-act-feed__ep">{{ surfaceName(r.endpoint) }}</code>
                    </li>
                    <li v-if="v.count > v.rows.length" class="ar-visit__more">…and {{ v.count - v.rows.length }} more</li>
                  </ol>
                </td>
              </tr>
            </template>
          </tbody>
        </table>
      </div>
    </div>

    <div v-else class="ar-act-feedwrap">
      <div class="ar-act-reqs">
        <table class="ar-act-table ar-act-table--cards ar-log__table">
          <!-- One declaration of the geometry, shared by every row and every
               sort. Without it each page re-measured its own content and the
               header shifted every time the order changed. -->
          <colgroup>
            <col v-for="c in columns" :key="'col-' + c.label" :style="c.w ? { width: c.w } : null" />
          </colgroup>
          <thead>
            <tr>
              <!-- ⭐ Every column sorts, so every header is a button — except
                   Network, which is only present on some sites and carries no
                   server-side order of its own. aria-sort tells a screen reader
                   which one is active and which way. -->
              <th
                v-for="c in columns"
                :key="c.label"
                scope="col"
                :class="[c.cls, { 'is-sortable': c.key, 'is-sorted': c.key && sort.by === c.key }]"
                :aria-sort="sortState(c.key)"
              >
                <button v-if="c.key" type="button" class="ar-log__sort" @click="sortBy(c.key)">
                  {{ c.label }}
                  <!-- ⭐ BOTH ARROWS, ALWAYS — his reference, 2026-08-21. A mark
                       that appears only on the sorted column tells you where you
                       ARE but never that the others can be sorted at all; a
                       stacked pair says "this is a control" at rest, and lights
                       the half that is active. -->
                  <span class="ar-log__sortmark" aria-hidden="true">
                    <svg width="9" height="12" viewBox="0 0 8 12">
                      <path d="M4 0.6l3.2 4h-6.4z" :class="{ 'is-on': sort.by === c.key && 'asc' === sort.dir }" />
                      <path d="M4 11.4l-3.2-4h6.4z" :class="{ 'is-on': sort.by === c.key && 'desc' === sort.dir }" />
                    </svg>
                  </span>
                </button>
                <template v-else>{{ c.label }}</template>
              </th>
            </tr>
          </thead>
          <tbody>
            <tr v-for="(r, i) in rows" :key="i" :class="{ 'is-spoofed': r.verdict === 2, 'is-refused': r.refused }">
              <td class="ar-act-table__agent" data-label="Client">
                <button
                  type="button"
                  class="ar-log__pivot"
                  :aria-label="`Show only ${r.agent}`"
                  @mouseenter="showUaTip($event, 'Show only this client', '')"
                  @mouseleave="hideUaTip"
                  @click="pivot('agent', r.agent)"
                >{{ r.agent }}</button>
              </td>
              <td class="ar-log__statuscol" data-label="Status">
                <svg class="ar-cardico" viewBox="0 0 24 24" aria-hidden="true"><path d="M12 3l7 3v5c0 4.5-3 7.6-7 9-4-1.4-7-4.5-7-9V6z" /></svg>
                <span
                  class="ar-log__mark"
                  :class="statusMark(r).cls"
                  tabindex="0"
                  @mouseenter="showUaTip($event, statusMark(r).tip, '')"
                  @focus="showUaTip($event, statusMark(r).tip, '')"
                  @mouseleave="hideUaTip"
                  @blur="hideUaTip"
                >{{ statusMark(r).text }}</span>
              </td>
              <td data-label="Address">
                <!-- A row that names its page shows the page alone: "Page (HTML)" above
                     it said nothing the link does not. A row WITHOUT a name (recorded
                     before 1.51.7) keeps the chip — the only thing that row can say. -->
                <button
                  v-if="!r.path"
                  type="button"
                  class="ar-log__pivot"
                  :aria-label="`Show only ${surfaceName(r.endpoint)}`"
                  @mouseenter="showUaTip($event, 'Show only this address', '')"
                  @mouseleave="hideUaTip"
                  @click="pivot('endpoint', r.endpoint)"
                ><code class="ar-act-feed__ep" :title="isRenamed(r.endpoint) ? r.endpoint : null">{{ surfaceName(r.endpoint) }}</code></button>
                <!-- One line: the name gives up room (its ellipsis), Insight never
                     wraps under it — a wrapped Insight doubled every page row. -->
                <span v-else class="ar-log__pageline">
                  <a
                    class="ar-linkbtn ar-log__page"
                    :href="r.path"
                    target="_blank"
                    rel="noopener"
                    @mouseenter="showUaTip($event, r.title || readablePath(r.path), `${readablePath(r.path)} · opens in a new tab`)"
                    @mouseleave="hideUaTip"
                  ><span class="ar-log__pagename">{{ shortTitle(r.title || readablePath(r.path)) }}</span></a>
                  <!-- In-app: this page's Page Insight. The name beside it leaves the
                       admin for the page itself — two handlers, two marks. -->
                  <button
                    v-if="r.postId"
                    type="button"
                    class="ar-linkbtn ar-log__insight"
                    @click="$emit('navigate', { tab: 'page', post: r.postId })"
                  >Insight</button>
                </span>
              </td>
              <td v-if="hasNetwork" data-label="Network">
                <svg class="ar-cardico" viewBox="0 0 24 24" aria-hidden="true"><circle cx="12" cy="12" r="8.5" /><path d="M3.5 12h17" /><path d="M12 3.5c2.6 2.5 2.6 14.5 0 17-2.6-2.5-2.6-14.5 0-17z" /></svg>
                <span v-if="r.network" class="ar-act-feed__net">{{ r.network }}</span>
                <!-- A word, not a dash: the reader should never have to interpret
                     punctuation to learn we simply don't know. -->
                <span
                  v-else
                  class="ar-log__mark is-none"
                  @mouseenter="showUaTip($event, networkTip, '')"
                  @mouseleave="hideUaTip"
                >unknown</span>
              </td>
              <td data-label="User-Agent">
                <!-- The request asked for markdown in its Accept header. The bubble
                     says whether it ranked markdown above HTML, the only case a page
                     URL can answer with markdown. -->
                <span
                  v-if="r.asksMarkdown"
                  class="ar-log__mark ar-log__md"
                  :class="{ 'is-prefers': r.prefersMarkdown }"
                  tabindex="0"
                  :aria-label="markdownTip(r)"
                  @mouseenter="showUaTip($event, `Accept: ${r.accept}`, markdownTip(r))"
                  @focus="showUaTip($event, `Accept: ${r.accept}`, markdownTip(r))"
                  @mouseleave="hideUaTip"
                  @blur="hideUaTip"
                >md</span>
                <!-- Truncated in the cell, so the bubble carries the whole string and a
                     click copies it — the same contract as the dashboard's activity feed. -->
                <code
                  v-if="r.ua"
                  class="ar-act-feed__ua is-copyable"
                  :class="{ 'has-md': r.asksMarkdown }"
                  :aria-label="r.ua"
                  @mouseenter="showUaTip($event, r.ua, r.accept ? `Accept: ${r.accept} · click to copy the User-Agent` : 'Click to copy')"
                  @mouseleave="hideUaTip"
                  @click.stop="copyUa(r.ua)"
                >{{ r.ua }}</code>
                <span v-else class="ar-act-table__dash">—</span>
              </td>
              <!-- The column says "at", so it shows the actual moment, in the site's
                   own Settings → General formats. "How recent?" moves to the hover. -->
              <td
                class="ar-log__seen"
                data-label="Requested at"
                @mouseenter="clipTip($event, stamp(r.at))"
                @mouseleave="hideUaTip"
              ><svg class="ar-cardico" viewBox="0 0 24 24" aria-hidden="true"><circle cx="12" cy="12" r="8.5" /><path d="M12 7.5V12l3 2" /></svg>{{ stamp(r.at) }}</td>
            </tr>
          </tbody>
        </table>
      </div>
    </div>

    <div v-if="shown.length" class="ar-log__foot">
      <p class="ar-log__count">
        Showing <strong>{{ pageFrom }}–{{ pageTo }}</strong> of
        <template v-if="view === 'pages'">{{ pageTotal }} {{ pageTotal === 1 ? 'post or page' : 'posts and pages' }}<template v-if="rangeLabel()"> · {{ rangeLabel() }}</template></template>
        <template v-else-if="view === 'visits'">{{ visitTotal }} {{ visitTotal === 1 ? 'group' : 'groups' }} · {{ total }} requests</template>
        <template v-else>{{ total.toLocaleString() }} {{ total === 1 ? 'request' : 'requests' }}<template v-if="filteredDays()"> · {{ filteredDays() }}</template></template>
      </p>
      <PagerBar v-if="pages > 1" :page="page" :pages="pages" :busy="loading" label="Request Log pages" @go="goPage" />
    </div>

    <!-- The rule sits on the <p>, which spans the card, and the prose now spans it too
         (his call, 2026-10-19). ⛔ Never cap the <p> itself: that crops the rule short of the card. -->
    <p v-if="loaded" class="ar-log__note">
      <!-- What a page's line counts, and what it cannot: reads of addresses that
           are not one post have no line, so their number is said here. -->
      <span v-if="view === 'pages'">
        Each line counts the same reads as the page's row in Your Content: bot reads of the page or its
        Markdown copy, leaving out refused requests, proven fakes, scripts and WordPress sites, and the
        readers AI assistants sent you. Click a page to see each read with its time. Only the From and To
        filters apply here; without them, it covers the days named under the list.
        <template v-if="unattributed">{{ ' ' }}{{ unattributed.toLocaleString() }} bot {{ unattributed === 1 ? 'read was' : 'reads were' }} of addresses that are not one page (archives, tag pages, the blog index) and {{ unattributed === 1 ? 'is' : 'are' }} not listed.</template>
        <template v-if="noAddress">{{ ' ' }}{{ noAddress.toLocaleString() }} more {{ noAddress === 1 ? 'was' : 'were' }} logged<template v-if="pagesKnownSince"> before {{ dayText(pagesKnownSince) }}</template> without the page they read, so they can't be placed on any line.</template>
        <template v-if="pagesMatching"> Older traffic is still being matched to its pages, so these numbers may still rise.</template>
      </span>
      <!-- What a visit is, and the one thing it cannot tell apart. -->
      <span v-if="view === 'visits'">
        Each line is one client's requests with no more than {{ gapMinutes }} minutes between them. The log keeps no IP
        addresses, so two people using the same assistant at the same moment from the same network show as one line.
      </span>
      <!-- "older requests are deleted" is only true when auto-delete is on. With it off,
           nothing expires by age and the row cap is the only thing that removes anything. -->
      <span v-if="autoPrune">
        The log keeps the last {{ retentionDays }} days — older requests are deleted, not hidden. If it
        passes {{ maxRows.toLocaleString() }} rows, the oldest are removed early, so the earliest days may be incomplete.
      </span>
      <span v-else>
        Old requests are never deleted by age. The log keeps growing until it reaches
        {{ maxRows.toLocaleString() }} rows, after which the oldest are removed to make room.
      </span>
      <!-- ⭐ Each state names its own limit. "No crawler read this article" is a
           conclusion, and it may be drawn from a question that was never asked
           (the stream is off) or from one your cache answered before WordPress
           heard it. Neither is the same as nobody coming. -->
      <span v-if="pageViewsOn">
        Visits to your pages are recorded too, but only the ones your server actually handles: if a
        page is served from a cache — a CDN, or a caching plugin — WordPress never runs, so that visit
        cannot be counted here.
      </span>
      <span v-else>
        Visits to your pages are <strong>not</strong> being recorded — only the AI files above. Crawlers
        may well be reading your articles; this log isn’t looking. Turn on “Record crawler visits to your
        pages” in Settings → Reports &amp; Data → Visit Log.
      </span>
    </p>

    <!-- Rendered at body level, like the activity feed's: anchored inside the card it would
         be clipped by the table's scroll box. -->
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
  </section>
</template>
