<script>
import { edgeBlockNotice } from './js/edgeBlockWords.js';
import { createApi } from './js/api.js';
import { takeoverApproved } from './js/seoTakeoverPlan.js';
import { navIcon } from './js/groupIcons.js';
import { tipGuard } from './js/tipGuard.js';
import { setTheme, resolvedTheme } from './js/theme.js';
import { edgeBadge } from './js/edgeBadge.js';
import ScoreRail from './components/ScoreRail.vue';
import SettingsForm from './components/SettingsForm.vue';
import ReadinessPanel from './components/ReadinessPanel.vue';
import DiscoveryHub from './components/DiscoveryHub.vue';
import ActivityPanel from './components/ActivityPanel.vue';
import AudiencePanel from './components/AudiencePanel.vue';
import SurfaceTiles from './components/SurfaceTiles.vue';
import SiteSystems from './components/SiteSystems.vue';
import WhatsNew from './components/WhatsNew.vue';
import ReviewAsk from './components/ReviewAsk.vue';
import AskBox from './components/AskBox.vue';
import AiTrafficPanel from './components/AiTrafficPanel.vue';
import PageInsight from './components/PageInsight.vue';
import RequestLog from './components/RequestLog.vue';
import EdgePanel from './components/EdgePanel.vue';
import BingPanel from './components/BingPanel.vue';
import GoogleIndexPanel from './components/GoogleIndexPanel.vue';
import SearchPerformance from './components/SearchPerformance.vue';
import SearchOpportunities from './components/SearchOpportunities.vue';
import AgentAccess from './components/AgentAccess.vue';
import AbilitiesPanel from './components/AbilitiesPanel.vue';
import SkillsPanel from './components/SkillsPanel.vue';
import IntegrationsPanel from './components/integrations/IntegrationsPanel.vue';
import AnnouncementsPanel from './components/integrations/AnnouncementsPanel.vue';
import ReviewMenu from './components/ReviewMenu.vue';
import OnboardingWizard from './components/OnboardingWizard.vue';
import AboutPanel from './components/AboutPanel.vue';
import ConfirmDialog from './components/ConfirmDialog.vue';
import VisibilityPanel from './components/VisibilityPanel.vue';
import ReportPanel from './components/ReportPanel.vue';
import TodayLine from './components/TodayLine.vue';
import TodayPanel from './components/TodayPanel.vue';
import ContentWorklist from './components/ContentWorklist.vue';
import CheckScopePanel from './components/CheckScopePanel.vue';
import SupportDialog from './components/SupportDialog.vue';
import { noteOpener } from './js/docEsc.js';

// Live updates: poll the same /activity endpoint the Refresh button uses, on a
// gentle interval. Polling (not SSE/WebSockets) on purpose — it works on any
// shared host without holding a PHP-FPM worker open per admin tab.
const ACTIVITY_POLL_MS = 15000;
// The identity lists that save on their own card's button, and the fields of a row.
const IDENTITY_LISTS = {
  services: ['name', 'description', 'url'],
  projects: ['name', 'description', 'url', 'repo', 'download', 'version'],
};
// Per-admin viewing preference (their own browser), not a site setting — it only
// governs how often this screen re-fetches, never what the site exposes.
const LIVE_PREF_KEY = 'agentimus:liveUpdates';
// Suspend polling after this long with no interaction — even on a focused tab —
// the way WordPress Heartbeat backs off an idle admin. Resumes on the next move.
const ACTIVITY_IDLE_MS = 5 * 60 * 1000;
// Cheap "is the human still here" signals. Kept in one place so add/remove agree.
const ACTIVITY_EVENTS = ['mousemove', 'keydown', 'wheel', 'pointerdown', 'touchstart'];
// The More menu's resting offset from its trigger: a slight tuck left, so the panel's
// padding lines its labels up under the trigger's text rather than its box.
const MORE_TUCK = -6;
// ...and the breathing room it keeps from the window edge when it has to shift inward.
const MORE_EDGE_GAP = 12;
// Screens get renamed; bookmarks don't. Old hashes keep landing where their
// screen went — silently booting the dashboard instead reads as "my bookmark
// broke". Applied on cold load AND on hashchange, and the tab watcher then
// writes the current name back into the address bar, so the alias heals itself.
const LEGACY_HASHES = { today: 'findings', attention: 'findings', 'ai-traffic': 'visitors', readers: 'visitors' };

export default {
  name: 'AgentimusApp',
  components: { AskBox, ScoreRail, SettingsForm, ReadinessPanel, DiscoveryHub, ActivityPanel, AudiencePanel, PageInsight, SurfaceTiles, SiteSystems, WhatsNew, ReviewAsk, AiTrafficPanel, RequestLog, EdgePanel, BingPanel, GoogleIndexPanel, SearchPerformance, SearchOpportunities, AgentAccess, AbilitiesPanel, SkillsPanel, IntegrationsPanel, AnnouncementsPanel, ReviewMenu, OnboardingWizard, AboutPanel, ConfirmDialog, VisibilityPanel, ReportPanel, TodayLine, TodayPanel, ContentWorklist, CheckScopePanel, SupportDialog },
  // The styled hover bubble (shared with the activity tables) — the score rail's
  // rung and next-step hints use it instead of slow, unthemeable native titles.
  props: {
    boot: { type: Object, required: true },
  },
  data() {
    const rawHash  = (window.location.hash || '').replace(/^#/, '');
    const fromHash = LEGACY_HASHES[rawHash] || rawHash;
    // With the activity log switched off there is nothing to read, so both activity
    // tabs are hidden and their hashes have nowhere to land. This list is what a COLD
    // load validates against — `tabs()` only governs a hashchange — so a screen missing
    // from it silently boots on the dashboard instead.
    const actOn = !!(this.boot.settings && this.boot.settings.enable_activity);
    const activityTabs = ['log', 'visitors'];
    // 'agent-access' and 'visibility' are unconditional: always mounted, so their
    // hashes always have somewhere to land. (Visibility hosts two tenants — the
    // citation checks and AI Search — each gated by its OWN key inside the screen.)
    // Dashboard is where a cold load lands. Findings is reachable — its tab, and
    // #findings — but it is not the default: opening the plugin on a worklist
    // puts a to-do list in front of someone who came to look at something.
    // ⚠️ 'report' belongs here for exactly the reason written above: it is
    // always mounted and always in the menu, but a cold load on #report was
    // dropping onto the dashboard because this list — not tabs() — is what a
    // refresh validates against. His catch, 2026-08-24.
    let startTab = ['findings', 'dashboard', 'report', 'page', ...activityTabs, 'connections', 'agent-access', 'abilities', 'skills', 'integrations', 'announcements', 'visibility', 'settings', 'readiness', 'discovery', 'about'].includes(fromHash) ? fromHash : 'dashboard';
    if (activityTabs.includes(startTab) && !actOn) startTab = 'dashboard';
    return {
      intView: 'services', // Integrations: services | sharing (plugins tab removed 12-14)
      api: createApi(this.boot),
      // Header lifts with a shadow once the page is scrolled; flush at the very top.
      scrolled: false,
      // Restore the tab from the URL hash so a refresh keeps the same page.
      tab: startTab,
      // The screen last opened in each family (Traffic, AI Access, Integrations), so
      // the family's More entry returns you where you were.
      familyLast: {},
      settings: JSON.parse(JSON.stringify(this.boot.settings || {})),
      defaults: this.boot.defaults || {},
      readiness: this.boot.readiness || [],
      aeo: this.boot.score || null,
      // Today's ranked list, shipped with the boot payload so the first screen
      // answers "is anything wrong?" before any request is made.
      findings: this.boot.findings || { findings: [], clear: [], failed: [], counts: {} },
      refreshingFindings: false,
      // The per-item worklist. NOT in the boot payload — every row parses a
      // page — so it is fetched the first time Today is looked at.
      worklist: { items: [], counts: {}, total: 0, page: 1, per: 20, grading: 0, rechecking: 0, noSearchData: 0, searchState: '' },
      // Which tab and page the list is currently showing. Held here, not in the
      // panel, because the panel asks the App to fetch and the two must agree
      // about what was asked for.
      worklistWhere: { filter: 'fixable', page: 1, issue: '', sort: '' },
      worklistPreview: this.boot.worklistPreview || { published: 0, withSearch: 0, setAside: 0, searchState: '' },
      worklistLoaded: false,
      // When the list was read, and whether something has probably changed
      // since. Editing a post happens in ANOTHER tab, so this screen can hold a
      // verdict the author has already fixed and say nothing about it.
      worklistAt: 0,
      worklistStale: false,
      refreshingWorklist: false,
      settingAside: 0,
      // The search mid-flight, so a second click cannot race the reload.
      dismissingSearch: '',
      refreshingReadiness: false,
      discovery: this.boot.discovery || {},
      refreshingDiscovery: false,
      activity: {},
      activityLoaded: false,
      refreshingActivity: false,
      // Unread agent-access events, for the nav badge. Owned here rather than in the panel
      // because the badge must be right on every screen, including before the panel is opened.
      agentAccessUnseen: 0,
      // Opt-in live updates (off by default). Remembered per browser.
      live: (() => {
        try { return window.localStorage.getItem(LIVE_PREF_KEY) === '1'; } catch (e) { return false; }
      })(),
      // ⭐⭐ THE LIVE CLOCK, PUBLISHED. Cards that cannot ride the /activity
      // payload — the Today line reads its own collector — watch this counter
      // instead of starting a timer of their own, so everything on the screen
      // moves on ONE tick. His catch, 2026-08-25: the Today card said 19 AI
      // reads while the auto-refreshing card below it said 21, because only
      // one of them was listening to the clock.
      liveTick: 0,
      blockingNow: null,
      allowingNow: null,
      dismissingNow: null,
      reverifyingNow: null,
      reverifyResult: null, // { ua, status, verdict } — shown inline on the row, not as a toast.
      entityTypes: this.boot.entityTypes || ['Person', 'Organization'],
      // Retention + row-cap choices come from PHP (Settings::RETENTION_CHOICES /
      // MAX_ROWS_CHOICES), so the dropdowns can never offer a value sanitize() rejects.
      retentionChoices: this.boot.retentionChoices || [7, 14, 30, 60, 90, 180, 365],
      maxRowsChoices: this.boot.maxRowsChoices || [10000, 25000, 50000, 100000, 250000],
      categories: this.boot.categories || [],
      postTypes: this.boot.postTypes || [],
      knownTrainers: this.boot.knownTrainers || [],
      knownScanners: this.boot.knownScanners || [],
      knownAllowed: this.boot.knownAllowed || [],
      defaultAllowed: this.boot.defaultAllowed || [],
      verifierBuiltins: this.boot.verifierBuiltins || [],
      seo: this.boot.seo || { mode: 'solo', plugin: null },
      whatsNew: this.boot.whatsNew || { show: false, version: '', items: [] },
      reviewAsk: this.boot.reviewAsk || { show: false, url: '' },
      // The RESOLVED theme ('light' | 'dark') — what the page is showing, so
      // the toggle's icon tracks it even while an untouched setting follows
      // the OS. theme.js owns resolution & storage.
      theme: resolvedTheme(),
      // The Request Log / AI-traffic filter a dashboard row asked for
      // (endpoint/client/source/page drill-downs); seq-stamped so repeat
      // clicks re-apply.
      logPreset: null,
      // { pages: [id], seq } — the subset a finding asked the worklist to show.
      workPick: null,
      // Which check the worklist is narrowed to, if any: { id, label, count }.
      // Null is the whole bucket.
      workIssue: null,
      // The Visibility screen's current view — announced by the panel, so
      // screen-mates can seat themselves on the right one (the two search
      // cards ride the Search view, whose id stays 'performance'; the two
      // index cards ride 'aisearch', which kept its id when it became the
      // In-the-index view). Starts at the panel's own landing view.
      visView: 'performance',
      // What the Search Opportunities card announced about itself ({ show,
      // count, aside }) — handed to Readiness, whose pointer card renders from
      // it. Null until the card's first fetch answers.
      searchOppsPtr: null,
      // Edge conflicts (from EdgePanel's summary fetch), pinned ABOVE the request
      // log: a breakage must be the first thing on that screen, while the edge
      // cards themselves sit below the log they annotate.
      edgeConflicts: [],
      aiPreset: null,
      // Page Insight: the one page being looked at (0 = the picker). Carried
      // in the address as ?insight=ID, so a refresh or a link from the posts
      // list lands on the same page.
      insightPost: Math.max(0, parseInt(new URLSearchParams(window.location.search).get('insight'), 10) || 0),
      webmcpTools: this.boot.webmcpTools || [],
      mcpServer: this.boot.mcpServer || {},
      debug: this.boot.debug || {},
      isLocal: !!this.boot.isLocal,
      restNamespacesDetected: this.boot.restNamespacesDetected || [],
      endpoints: this.boot.endpoints || {},
      // The exposed-files probe list. Seeded from boot but kept as reactive data (not
      // read from the frozen boot prop) so a settings save can refresh it in place —
      // a just-added custom path then scans without a page reload.
      exposedPaths: this.boot.exposedPaths || [],
      llmsFullEstimate: this.boot.llmsFullEstimate || {},
      version: this.boot.version || '',
      protocol: this.boot.protocol || {},
      saving: false,
      resetting: false,
      onboarded: !!this.boot.onboarded,
      // The "More" nav menu (Request log / Visibility / About).
      moreOpen: false,
      // Horizontal offset of the menu from its trigger, in px. Normally a slight tuck to
      // the left (MORE_TUCK); clamped by positionMore() when the trigger sits close enough
      // to the right edge that a left-anchored panel would run off it.
      moreShift: MORE_TUCK,
      showWizard: false,
      wizardCelebrate: false,
      firstRunWizard: false, // sticky "this session is the first run" — see mounted()
      onboarding: false,
      // The post-setup "Worth a look next" dashboard card; flips on the moment
      // onboarding completes in-session, persists via the server option.
      nextSteps: !!(this.boot.nextSteps && this.boot.nextSteps.show),
      profileSaving: false,
      profileSaved: false,
      servicesSaving: false,
      servicesSaved: false,
      projectsSaving: false,
      projectsSaved: false,
      savingSettings: false,
      notices: [],
      ringReady: false,
      savedSnapshot: JSON.stringify(this.boot.settings || {}),
      // What Your Content reads, and the panel behind its gear. Kept in App
      // state rather than read from the frozen boot payload, so a save can
      // update the line under the heading without a page reload.
      checkTypes: Array.isArray(this.boot.checkTypes) ? this.boot.checkTypes : [],
      scopeOpen: false,
      scopeSaving: false,
      // The two doors out, and the release notes on demand. '' = closed.
      supportMode: '',
      whatsNewOpen: false,
      support: this.boot.support || { repo: '', forum: '', kinds: [], facts: '', factsLean: '' },
    };
  },
  computed: {
    // The SAVED write level, for the Abilities screen's "needs Write" note: an
    // unsaved toggle on the settings form does not change what can run.
    savedWrites() {
      try {
        return !!JSON.parse(this.savedSnapshot).enable_agent_writes;
      } catch (e) {
        return false;
      }
    },
    score() {
      if (!this.readiness.length) return { pass: 0, total: 0, pct: 0 };
      // 'off' rows (a switched-off feature's informational shadow) stay out of
      // both sides of the fraction, matching Score::rows_score on the server —
      // "18/20 checks pass" must only count checks that could pass.
      const counted = this.readiness.filter((c) => c.status !== 'off');
      const pass = counted.filter((c) => c.status === 'pass').length;
      const total = counted.length;
      return { pass, total, pct: total ? Math.round((pass / total) * 100) : 0 };
    },
    // Name the current theme and where the click lands. The toggle only ever
    // swaps light and dark; "system" is the silent default until the first
    // click, never a stop of its own.
    themeTip() {
      return this.theme === 'dark' ? 'Theme: Dark. Click for Light.' : 'Theme: Light. Click for Dark.';
    },
    tone() {
      return this.score.pct >= 80 ? 'good' : this.score.pct >= 50 ? 'ok' : 'low';
    },
    // What the browser-side live self-check needs to probe the real endpoints.
    liveConfig() {
      return {
        endpoints: this.endpoints,
        discovery: this.discovery,
        settings: this.settings,
        samplePost: this.boot.samplePost || '',
        exposedPaths: this.exposedPaths,
      };
    },
    // The free-text "profile" block (entity/name/role/about/email) saves explicitly
    // via the Identity card's Save button; everything else autosaves. profileDirty
    // drives that button.
    profileDirty() {
      const saved = JSON.parse(this.savedSnapshot).identity || {};
      const cur = this.settings.identity || {};
      return ['entity_type', 'name', 'role', 'about', 'not_description', 'audience', 'contact_email'].some(
        (k) => (cur[k] || '') !== (saved[k] || ''),
      );
    },
    // Services and projects each have their OWN card and Save button (not autosaved,
    // not part of the profile block).
    servicesDirty() {
      return this.identityListDirty('services');
    },
    projectsDirty() {
      return this.identityListDirty('projects');
    },
    // A signature of every AUTOSAVED field. When it changes we debounce-autosave.
    // Derived (the WHOLE settings object minus the fields that save via the Identity
    // card's own Save button — the profile text block and services) rather than an
    // enumerated allow-list, so a NEW toggle/field autosaves automatically. There is no
    // list to keep in sync, so a new switch can never be silently forgotten. This
    // deliberately mirrors exactly what autosaveInstant() sends.
    instantState() {
      const s = JSON.parse(JSON.stringify(this.settings || {}));
      const id = s.identity || {};
      // These are saved on the Identity card, not on every change, so they must NOT
      // trigger autosave (kept identical to autosaveInstant's exclusion list + services).
      ['entity_type', 'name', 'role', 'about', 'not_description', 'audience', 'contact_email', 'services', 'projects'].forEach(
        (k) => { delete id[k]; },
      );
      s.identity = id;
      return JSON.stringify(s);
    },
    // Whether assistants can reach this site at all — false only when the boot
    // payload says so (.test/localhost/private IP). The score card words its
    // "blocked" state around it: on a local site, an unreachable verdict is the
    // expected state of the world, not an alarm.
    siteIsLocal() {
      return (this.boot.askAi || {}).public === false;
    },
    // Whether WordPress's "Discourage search engines" master switch is off —
    // read from the live readiness rows so a wizard-applied fix updates it.
    blogPublicOk() {
      const r = (this.readiness || []).find((x) => x.id === 'public');
      return !r || r.status !== 'fail';
    },
    // The per-page content worklist behind the Optimized rung (issue → affected pages).
    optimizeWork() {
      return (this.aeo && this.aeo.content) || [];
    },
    // ⛔⛔ HIS CATCH, 2026-08-20: the rug's "N to fix" chip. This SUMMED the
    // issue groups, which is the one thing Score.php says never to do — "the
    // groups overlap, so their sum counts a page once per issue and their
    // maximum counts it once". On wpftest it printed 119 while 100 pages
    // carried a flag and those pages held 152 flags between them: not the
    // pages, not the fixes, but the sum of the groups the card happens to
    // list, which is a number nobody can reconcile with anything on screen.
    // ⭐ It reads the store's own page count now — measured in the same query
    // as the score beside it, so the chip and the Optimize card cannot
    // disagree. THE LAW: two surfaces counting the same thing read ONE count.
    optimizeTotal() {
      return Number((this.aeo && this.aeo.flagged) || 0);
    },
    // Pages the owner set aside as "not cited content" (excluded from grading).
    optimizeIgnored() {
      return (this.aeo && this.aeo.ignored) || [];
    },
    // The Optimized rung opens its section when there's anything to act on — issues to
    // fix, or set-aside pages to review/restore.
    optimizeActionable() {
      return this.optimizeWork.length > 0 || this.optimizeIgnored.length > 0;
    },
    // The screens that live in the bar, at every width (his call: Readiness
    // and Discovery used to fold into More on a narrow admin, and a primary
    // you cannot see is a primary you stop visiting). The row fits where five
    // tabs did not because Settings lives in More, with the meta screens.
    primaryTabs() {
      return [
        { id: 'dashboard', label: 'Dashboard' },
        { id: 'readiness', label: 'Readiness' },
        { id: 'discovery', label: 'Discovery' },
        // Findings graduated from a controls icon to a plain tab (his call),
        // seated last so its count sits beside More — where the eye already
        // checks for the unread dot. Named for its CONTENTS: "Attention" in a
        // row of destination nouns read as a command, and every synonym for
        // attention names the reader's state, not the screen's.
        { id: 'findings', label: 'Findings', count: this.attentionCount, dot: this.findingsDot },
      ];
    },
    // The Findings tab's count — urgent + worth, the same number the
    // screen's headline states. Zero hides the badge entirely: a quiet tab
    // honestly means "nothing needs you", exactly like the bell at rest.
    //
    // Waiting findings are deliberately NOT here. A number in a nav is a
    // promise that doing the work makes it go down, and nothing an owner types
    // clears "ranks 8th" — only a later report does. Counting it left the badge
    // stuck at 1 while the editor told him, on that very page, that his side was
    // done. They get the dot below instead.
    attentionCount() {
      const c = (this.findings && this.findings.counts) || {};
      return (Number(c.urgent) || 0) + (Number(c.worth) || 0);
    },
    // The tab's third weight. One glyph, three states: a number means DO
    // something, a dot means LOOK at something, nothing means clear. The flag
    // itself never changes shape — a nav icon that morphs under you costs more
    // attention than the quiet state it is reporting deserves.
    findingsDot() {
      const c = (this.findings && this.findings.counts) || {};
      const resolved = this.findings && this.findings.resolved;
      if (resolved && resolved.title) return 'news';
      return (Number(c.waiting) || 0) > 0 ? 'waiting' : '';
    },
    // Visibility is always LISTED, even when citation tracking is off — showing it greyed
    // out tells an owner the feature exists and where to turn it on, where hiding it just
    // leaves a hole they never learn about. The request log is different: it's on by default
    // and switching recording off is a deliberate act, so it simply goes.
    // Every screen that lives behind More, flat — the list a #hash is checked
    // against. The MENU groups some of them into families (moreTabs below).
    moreTabs() {
      return [
        // ⭐ Settings FIRST, alone above the groups (his call 12-02, "settings
        // looks lost in the crowd"). Settings moved here from the controls'
        // gear earlier (his call): the right-side icons are stateless ACTIONS,
        // and in the menu a selected state is native grammar.
        { id: 'settings', label: 'Settings' },
        // ⭐ LABELLED GROUPS (his pick 12-02): Traffic = the site being READ;
        // Agents = who acts and what they may use (Abilities and Skills used to
        // trail the traffic screens, where they did not fit); Site = what the
        // site connects to and says. Then help, unlabelled: it only answers
        // a question.
        // ⭐ First in More, and deliberately NOT a fifth top-level tab. The bar
        // names the site's standing jobs; a report is a reading OF them, and
        // the daily glance it exists for already sits on the dashboard as the
        // Today line. A fifth tab would also cost width on every screen — the
        // header wraps to two rows at 1024px and nothing folds into More any
        // more. His question, 2026-08-24: "or should we move it inside More".
        { id: 'report', label: 'Report', divided: true, group: 'Traffic' },
        // Always on: the screen hosts two tenants (citation checks + AI Search),
        // each gated by its own key INSIDE the screen — never by the nav.
        { id: 'visibility', label: 'Visibility' },
        // One page in full. Its own row: it is not a list of traffic, it is
        // everything about a single item, opened from any row that names one.
        { id: 'page', label: 'Page Insight' },
        // Two screens, one switch — but they are NOT the same view of the same thing.
        // The request log is the bot side (one row per fetch, with a clock time); AI
        // traffic is the human side (day totals, no clock time). Keeping them apart is
        // what keeps "agents taking" and "AI giving back" legible in the nav.
        ...(this.settings.enable_activity
          ? [{ id: 'visitors', label: 'Visitors' }, { id: 'log', label: 'Request Log' }]
          : []),
        // Agent access is the ACT side of the same story the two screens above tell about
        // READS, so it sits with them. Always listed (never hidden behind its own setting):
        // the screen's whole job is to be honest about what it can and cannot see, and a
        // missing nav item is the one thing it could never explain.
        // Connect AI apps and choose what they may do — moved here from
        // Settings → AI Apps (12-06, item 9): one home for AI apps.
        { id: 'connections', label: 'Connections', divided: true, group: 'Agents' },
        {
          id: 'agent-access',
          // "History" since 12-06: under the AI Access family, a tab also
          // called "Agent Access" read as the same word twice.
          label: 'History',
          group: 'Agents',
          badge: this.agentAccessUnseen,
        },
        // Which of other plugins' abilities agents may use: the act side's switches.
        { id: 'abilities', label: 'Abilities' },
        // The owner's rules every agent reads before a task.
        { id: 'skills', label: 'Skills' },
        // What the site connects TO — services receiving its reports. It sits under the acting screens: connections are standing
        // arrangements, the noun form of what the screens above show happening.
        // The connections group, set apart by its own rule (his call): the
        // screens above show the site being READ; these two are the site
        // SPEAKING — standing arrangements and the record of what went out.
        { id: 'integrations', label: 'Integrations', divided: true, group: 'Site' },
        // The outgoing record: what announcing has queued, sent, or couldn't.
        // Data lives here, connections live on Integrations — the boundary law.
        { id: 'announcements', label: 'Announcements' },
        { id: 'about', label: 'About Agentimus', divided: true },
        // ⛔ NOT tabs. These three open something over the screen you are on —
        // a reference you glance at and close, or a door out of the app. Giving
        // them tab ids would put a "current page" state on a dialog and leave
        // the nav claiming you were somewhere you had already left.
        { id: 'whatsnew', label: 'What’s New', action: 'whatsnew' },
        { id: 'help', label: 'Get Help', action: 'help', ext: true },
        // ⚠️ id 'report-issue', not 'report': the Report SCREEN owns that id now,
        // and two menu rows sharing one id collide as v-for keys and would make
        // "More" claim you were on the screen while a dialog was open. The
        // ACTION keeps its own name — that is what pick() switches on.
        { id: 'report-issue', label: 'Report an Issue', action: 'report', ext: true },
      ];
    },
    // True when the screen you're on lives inside the menu, so "More" can carry the active
    // underline — otherwise nothing in the bar would show where you are.
    moreActive() {
      return this.moreTabs.some((t) => t.id === this.tab && !t.disabled);
    },
    // ⭐ SCREEN FAMILIES (12-06 UI review: "make it easy like abc"). Screens that
    // answer one question share ONE entry in More, and a small switcher on
    // each of them steps between the siblings. More went from eleven screens
    // to six. Every screen keeps its own id, #hash and links — only the menu
    // groups them.
    families() {
      const screens = (ids) => ids.map((id) => this.moreTabs.find((t) => t.id === id)).filter((t) => t && !t.disabled);
      return [
        { key: 'traffic', label: 'Traffic', description: 'Who came to your site, people and machines.', screens: screens(['visitors', 'log', 'report']) },
        { key: 'agents', label: 'AI Access', description: 'Connect AI apps, choose what they may do, and see what they did.', screens: screens(['connections', 'agent-access', 'abilities', 'skills']) },
        { key: 'site', label: 'Integrations', description: 'What your site connects to, and what it announced.', screens: this.integrationScreens(screens(['integrations', 'announcements'])) },
      ].filter((f) => f.screens.length);
    },
    // Screen id → its family, for the switcher and the menu's active state.
    familyOf() {
      const map = {};
      for (const f of this.families) for (const t of f.screens) map[t.id] = f;
      return map;
    },
    // The switcher shown at the top of a family's screen — only when the
    // family has more than one screen to step between.
    familyNav() {
      const f = this.familyOf[this.tab];
      return f && f.screens.length > 1 ? f : null;
    },
    // The More MENU: one row per family (placed where its first screen was),
    // every other screen as itself. A family row carries the badge of any of
    // its screens, so unread agent-access events still show.
    moreMenu() {
      const out = [];
      const seen = {};
      for (const t of this.moreTabs) {
        const f = this.familyOf[t.id];
        if (!f) {
          out.push(t);
          continue;
        }
        if (seen[f.key]) continue;
        seen[f.key] = true;
        out.push({
          id: 'family-' + f.key,
          label: f.label,
          family: f.key,
          icon: f.screens[0].id,
          // One rule under Settings, none between the families (12-06: a rule
          // on every row made the short menu look busier than the long one).
          divided: !Object.keys(seen).some((k) => k !== f.key),
          badge: f.screens.reduce((n, x) => n + (Number(x.badge) || 0), 0) || 0,
        });
      }
      return out;
    },
    // Every reachable screen — what syncTabFromHash() validates a #hash against. A disabled
    // item is listed but NOT navigable, so #visibility must not resolve while it's off.
    tabs() {
      return [...this.primaryTabs, ...this.moreTabs.filter((t) => !t.disabled)];
    },
    dashSummary() {
      const c = (this.discovery && this.discovery.counts) || {};
      // Same reconciliation as the Discovery hub's tiles: the big number is the
      // registered inventory (matching the provider list the tile links to), and
      // the public/sign-in split rides along for the subline.
      return {
        readiness: this.score,
        tone: this.tone,
        providers: typeof c.resourcesRegistered === 'number' ? c.resourcesRegistered : c.resources || 0,
        providersPublic: typeof c.resourcesRegistered === 'number' ? c.resources || 0 : null,
        capabilities: c.capabilities || 0,
        apis: c.apis || 0,
        apisPublic: typeof c.apisPublic === 'number' ? c.apisPublic : null,
        tools: c.tools || 0,
        toolsPublic: typeof c.toolsPublished === 'number' ? c.toolsPublished : null,
      };
    },
    // A family screen wears its FAMILY's title, like Settings does; the tab
    // bar under it names the screen, and its caption says what that one is.
    pageMeta() {
      const f = this.familyNav;
      if (f) return { title: f.label, description: f.description };
      return this.metaFor(this.tab);
    },
    // The caption under a family's tab bar: what this one screen is.
    familyCaption() {
      if ('integrations' === this.tab) {
        return {
          services: 'Apps that get your reports and alerts.',
          sharing: 'Where your new posts get announced.',
        }[this.intView] || this.metaFor(this.tab).description;
      }
      return this.metaFor(this.tab).description;
    },
    // Every screen the Ask box can open, with the line that says what it is.
    // Who handles SEO, by the switch as saved on this screen: the page-load
    // mode goes stale the moment the owner flips "Let Agentimus handle SEO".
    seoView() {
      if (!this.seo.plugin) return this.seo.mode;
      if (this.seo.can_take_over && takeoverApproved(this.seo, this.settings)) return 'takeover';
      return this.seo.takeover ? 'coexist' : this.seo.mode;
    },
    pluginsUrl() {
      return String(this.boot.pageUrl || '').replace(/admin\.php.*$/, 'plugins.php');
    },
    askScreens() {
      return this.tabs
        .filter((t) => !t.action)
        .map((t) => ({ id: t.id, label: t.label, description: this.metaFor(t.id).description }));
    },
    // (Kept as a computed returning a function so the screen texts stay in one place.)
    metaFor() {
      return (id) => (
        {
          findings: {
            // Named for the screen's CONTENTS (was "Today", then "Attention").
            // His journey to it: nothing here is scoped to a day; and as a bar
            // label "Attention" read as a command — the one word in a row of
            // destination nouns that shouts at the reader. The headline still
            // says "… need your attention"; a sentence earns the word a label
            // could not.
            title: 'Findings',
            // Says what the screen IS, not what it contains — the list under it
            // already names each finding, and a head that summarised them twice
            // would push the first row below the fold for no new information.
            description: 'Everything on your site that needs you, in one list.',
          },
          page: {
            title: 'Page Insight',
            description: 'Everything about one page: who came, what search engines say, and what to fix.',
          },
          report: {
            title: 'Report',
            description: 'What AI did on your site between two dates.',
          },
          dashboard: {
            title: 'Dashboard',
            description: 'Your whole site at a glance: what you publish for AI assistants, and who is reading it.',
          },
          'visitors': {
            // Was "AI Traffic" (read as machines), then "Readers" — which the
            // screen's own stat contradicted: "65% stayed to read" means a third
            // of the "Readers" never read anything. Since GA4 the screen counts
            // the WHOLE audience — visits, time, engines — so it is named for
            // what it counts; "read" survives in the sentences where it is true.
            // The REST paths keep their /activity/ai-traffic spelling on
            // purpose: they are a stable surface, and renaming them would break
            // callers to fix a label.
            title: 'Visitors',
            audience: 'people',
            description: 'People who visited, and how many an AI assistant sent.',
          },
          log: {
            title: 'Request Log',
            audience: 'machines',
            description: 'Every machine that visited, and what it fetched.',
          },
          skills: {
            title: 'Skills',
            audience: 'machines',
            description: 'Your house rules, read by every AI assistant first.',
          },
          abilities: {
            title: 'Abilities',
            audience: 'machines',
            description: 'What AI assistants may use on your site. All start off.',
          },
          'agent-access': {
            title: 'History',
            audience: 'machines',
            description: 'What AI assistants did on your site.',
          },
          connections: {
            title: 'Connections',
            description: 'Your server address, the apps connected to it, and how far each may go.',
          },
          integrations: {
            // HIS pagehead lines, verbatim — the screen's contract with the mock.
            title: 'Integrations',
            description: 'Services Agentimus connects to.',
          },
          announcements: {
            title: 'Announcements',
            description: 'Every post your site sent, will send, or couldn’t.',
          },
          visibility: {
            title: 'Visibility',
            // Names all three QUESTIONS the screen's views answer — and says
            // out loud that the room mixes audiences, because each card names
            // its own. "AI Visibility" over-claimed for the Search view.
            description: 'How you show up in Google, Bing and AI answers.',
          },
          settings: {
            title: 'Settings',
            description: 'What Agentimus publishes about your site, and what it records.',
          },
          readiness: {
            title: 'Readiness',
            description: 'How easily AI can read your site, with a fix for each issue.',
          },
          discovery: {
            title: 'Discovery',
            description: 'Everything your site tells AI assistants, in one file.',
          },
          about: {
            title: 'About Agentimus',
            description: 'What Agentimus does and what it touches.',
          },
        }[id] || { title: '', description: '' }
      );
    },
    discoveryDocs() {
      const e = (this.discovery && this.discovery.endpoints) || {};
      return [
        { label: 'discovery.json', url: e.discovery },
        { label: 'agent-card.json', url: e.agentCard },
        { label: 'mcp.json', url: e.mcp },
        { label: 'mcp/server-card.json', url: e.mcpServerCard },
      ].filter((d) => d.url);
    },
    // Compact validation status for the rail: green when nothing is wrong,
    // otherwise toned by the worst notice level (error → bad, else warn).
    validation() {
      const notices = (this.discovery && this.discovery.notices) || [];
      if (!notices.length) return { ok: true, tone: 'good', count: 0 };
      const tone = notices.some((n) => n.level === 'error') ? 'bad' : 'warn';
      return { ok: false, tone, count: notices.length };
    },
  },
  watch: {
    // Same for the request log and AI traffic: both panels are v-if'd on this setting, so
    // switching recording off while viewing one would unmount it and leave the screen blank.
    'settings.enable_activity'(on) {
      if (!on && (this.tab === 'log' || this.tab === 'visitors')) this.goTo('dashboard');
    },
    // Opening by click or keyboard should put you inside the menu: on the screen you're
    // already on, or the first one you can reach. Escape hands focus back to the trigger
    // (see onMoreKey). Opening by HOVER must not touch focus at all.
    moreOpen(open) {
      if (!open) {
        this._moreFocus = false;
        return;
      }
      // Measured after the panel exists but before the browser paints it, so it never
      // appears at the wrong offset and jumps.
      this.$nextTick(() => {
        this.positionMore();
        if (!this._moreFocus) return;
        const menu = this.$refs.moreMenu;
        if (!menu) return;
        const here = menu.querySelector('.ar__more-item.is-active:not(:disabled)');
        const first = menu.querySelector('.ar__more-item:not(:disabled)');
        if (here || first) (here || first).focus();
      });
    },
    tab(val) {
      // Never leave the More menu hanging open over a screen you've already left — this
      // also covers arriving via Back/Forward or a primary tab, not just picking an item.
      this.moreOpen = false;
      const fam = this.familyOf[val];
      if (fam) this.familyLast = { ...this.familyLast, [fam.key]: val };
      // The Findings screen summarises decisions made elsewhere — the bell, the
      // editor, another tab entirely. Entering it re-reads the findings, the same
      // courtesy the worklist's reconcile gives its rows: one cheap GET, and the
      // card can never keep claiming a queue that has already been emptied.
      if ('findings' === val) this.silentRefreshFindings();
      // The dashboard keeps the freshness contract too: entering it re-reads
      // the activity payload quietly — old tiles hold the screen while the
      // fresh counts land. Activity ONLY: refreshDiscovery() is the Discovery
      // screen's explicit re-scan and announces itself with a toast — calling
      // it here greeted every dashboard visit with "Discovery registry
      // re-scanned." (his catch). The Endpoint Activity card's own Refresh
      // stays the screen's hand-crank; a second one in the pagehead was the
      // same button twice.
      if ('dashboard' === val) this.refreshActivity();
      // Reflect the active tab in the URL hash, PUSHING a history entry so the
      // browser Back/Forward buttons step through the tabs. The guard skips the
      // push when the hash already matches — i.e. when the change itself came from
      // Back/Forward (hashchange → syncTabFromHash) — so there's no loop or dupe.
      if (window.location.hash.replace(/^#/, '') !== val) {
        window.history.pushState(null, '', `#${val}`);
      }
      // A fresh tab should start at the top, not inherit the previous page's scroll —
      // unless a jump-to-section is in flight (goTo owns that scroll for dashboard tiles).
      if (!this._jumpAnchor) {
        window.scrollTo(0, 0);
      }
    },
    instantState() {
      // A reset just replaced the whole settings object; don't autosave that
      // (the server already stored the defaults).
      if (this._skipAutosave) {
        this._skipAutosave = false;
        return;
      }
      // A toggle / selection / chip changed → autosave (debounced), leaving the
      // in-progress profile text untouched (it has its own Save).
      this.queueAutosave();
    },
  },
  mounted() {
    // While the theme still follows the device (no explicit choice yet), an
    // OS flip repaints the page via theme.js — this keeps the toggle's icon
    // in step with it.
    this._themeMedia = window.matchMedia ? window.matchMedia('(prefers-color-scheme: dark)') : null;
    if (this._themeMedia) {
      this._onSchemeFlip = () => { this.theme = resolvedTheme(); };
      if (this._themeMedia.addEventListener) this._themeMedia.addEventListener('change', this._onSchemeFlip);
    }
    // Coming back to this tab is the moment an edit made elsewhere becomes
    // invisible: the list still shows what it read before. Deliberately does
    // NOT re-fetch — thirty rows means thirty pages parsed — it just stops
    // claiming to be current, and offers the one click that makes it so.
    this._onFocus = () => {
      if (!this.worklistLoaded || this.refreshingWorklist) return;
      if (document.hidden) return;
      if (Date.now() - this.worklistAt < 3000) return;
      this.reconcileWorklist();
    };
    window.addEventListener('focus', this._onFocus);
    document.addEventListener('visibilitychange', this._onFocus);

    // `mousedown`, not `click`: the trigger's own click would otherwise fire after this
    // handler had already closed the menu, and it would reopen on every second press.
    document.addEventListener('mousedown', this.onMoreDocDown);
    document.addEventListener('keydown', this.onMoreKey);
    document.addEventListener('visibilitychange', this.onTabVisible);
    window.requestAnimationFrame(() => {
      this.ringReady = true;
    });
    // Make sure the hash reflects the initial tab, and follow back/forward + manual edits.
    if (window.location.hash.replace(/^#/, '') !== this.tab) {
      window.history.replaceState(null, '', `#${this.tab}`);
    }
    window.addEventListener('hashchange', this.syncTabFromHash);
    // A window resized while the menu is open has to re-clamp, or it clips again.
    window.addEventListener('resize', this.onMoreResize);
    // Record the exact switch/card the user just changed so the save lock can scope
    // to it. We read it from the change event's target (capture phase) rather than
    // document.activeElement: a card's hidden checkbox doesn't reliably become the
    // focused element on click, so focus alone misses cards.
    this._onControlChange = (e) => {
      const c = (e.target && e.target.closest) ? e.target.closest('.ar-toggle, .ar-type') : null;
      if (c) this._lastChanged = c;
    };
    document.addEventListener('change', this._onControlChange, true);
    // Header lift: shadow the pinned header once the page scrolls, so content tucks
    // visibly beneath it instead of merging. rAF-throttled + passive so scroll stays smooth.
    this._onScroll = () => {
      if (this._scrollRaf) return;
      this._scrollRaf = window.requestAnimationFrame(() => {
        this._scrollRaf = 0;
        this.scrolled = window.scrollY > 40;
      });
    };
    window.addEventListener('scroll', this._onScroll, { passive: true });
    this._onScroll();
    // Load activity eagerly (not only on the Dashboard): the nav "to review"
    // badge needs the threat data on every tab.
    // refreshActivity() now also carries the Agent access unread count (see syncAgentAccessBadge),
    // so a newly minted application password announces itself in the nav wherever the owner
    // happens to be — on first load, and then live on every poll tick.
    this.refreshActivity();
    // Resume live updates if this admin left them on.
    if (this.live) this.startActivityPolling();
    // First run: greet a new admin with the setup wizard. The flag is sticky for
    // the whole first-run session — `onboarded` flips after the first save, but
    // a Back-from-celebration edit + re-Finish must celebrate again, not close.
    if (!this.onboarded) {
      this.showWizard = true;
      this.firstRunWizard = true;
    }
  },
  beforeUnmount() {
    if (this._themeMedia && this._themeMedia.removeEventListener) this._themeMedia.removeEventListener('change', this._onSchemeFlip);
    window.removeEventListener('focus', this._onFocus);
    document.removeEventListener('visibilitychange', this._onFocus);
    document.removeEventListener('mousedown', this.onMoreDocDown);
    document.removeEventListener('keydown', this.onMoreKey);
    document.removeEventListener('visibilitychange', this.onTabVisible);
    clearTimeout(this._moreOpenTimer);
    clearTimeout(this._moreCloseTimer);
    window.removeEventListener('resize', this.onMoreResize);
    window.removeEventListener('hashchange', this.syncTabFromHash);
    document.removeEventListener('change', this._onControlChange, true);
    window.removeEventListener('scroll', this._onScroll);
    if (this._scrollRaf) window.cancelAnimationFrame(this._scrollRaf);
    this.stopActivityPolling();
  },
  methods: {
    // The Integrations screen's three views become tabs of their own in the
    // family bar, so the screen has ONE row of tabs (12-06, his call).
    integrationScreens(list) {
      const out = [];
      for (const t of list) {
        if ('integrations' !== t.id) { out.push(t); continue; }
        out.push({ ...t, key: 'int-services', sub: 'services', label: 'Services' });
        out.push({ ...t, key: 'int-sharing', sub: 'sharing', label: 'Sharing', icon: 'announcements' });
      }
      return out;
    },
    isFamilyTab(t) {
      return this.tab === t.id && (!t.sub || this.intView === t.sub);
    },
    openFamilyTab(t) {
      if (t.sub) this.intView = t.sub;
      this.tab = t.id;
    },
    navIcon,
    edgeBadge,
    // What a screen reader hears on a tab that carries state. The dot is purely
    // visual, so its meaning has to be spelled out here or the tab announces
    // nothing at all where a sighted user sees a mark.
    tabLabel(t) {
      if (t.count) {
        return `${t.label} — ${t.count} ${t.count === 1 ? 'thing needs' : 'things need'} your attention`;
      }
      if ('news' === t.dot) return `${t.label} — something has improved`;
      if ('waiting' === t.dot) return `${t.label} — nothing to do, waiting on the next report`;
      return null;
    },
    // Dashboard tiles emit { tab, anchor? }. Switch tab, then (once the now-shown
    // tab has laid out) scroll the target section into view so a click lands on
    // the relevant content, not just the top of the page.
    // Swap light and dark. The first click turns the silent follow-the-OS
    // default into an explicit choice; theme.js stores it and stamps
    // <html data-ar-theme>; the local mirror redraws the icon and tip.
    cycleTheme() {
      const next = this.theme === 'dark' ? 'light' : 'dark';
      setTheme(next);
      this.theme = next;
    },
    pickMore(t) {
      // `disabled` already blocks the click, but a keyboard "Enter" on an aria-disabled
      // element still fires in some browsers — refuse it here too.
      if (t.disabled) return;
      // An entry that opens something rather than going somewhere. The menu
      // closes either way, but the tab must not move: these render over
      // whatever screen you were reading.
      if (t.action) {
        this._moreSuppress = true;
        this.moreOpen = false;
        // The menu item is gone once the menu closes: a dialog opened from
        // it gives focus back to the More button.
        if ('whatsnew' === t.action || 'report' === t.action) noteOpener(this.$refs.moreBtn);
        if ('whatsnew' === t.action) this.whatsNewOpen = true;
        // ⛔ NO DIALOG on the way to asking for help. It was there to hand over
        // the setup block, since WordPress.org cannot be pre-filled by anyone —
        // but that put a form in front of the one path that should be fastest,
        // and most people would have clicked past it anyway. The forum's own
        // new-topic page already asks for "your server environment"; what it
        // cannot do is TELL somebody their PHP version, so the copy button moved
        // to About, where that question is answered and where a reply can point.
        if ('help' === t.action) window.open(this.support.forum, '_blank', 'noopener');
        if ('report' === t.action) this.supportMode = 'issue';
        return;
      }
      // The tab watcher closes the menu; setting it here too would be redundant. Suppress
      // hover until the pointer leaves, or the menu we just navigated away from springs
      // straight back open under the cursor.
      this._moreSuppress = true;
      if (t.family) {
        const f = this.families.find((x) => x.key === t.family);
        const last = this.familyLast[t.family];
        this.tab = f.screens.some((x) => x.id === last) ? last : f.screens[0].id;
        return;
      }
      this.tab = t.id;
    },
    // A More-menu mark as an svg string, for the family tab bar's icon slot.
    familyIcon(id) {
      const d = this.moreIcon(id);
      if (!d.length) return '';
      return '<svg viewBox="0 0 16 16" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">'
        + d.map((x) => '<path d="' + x + '"/>').join('') + '</svg>';
    },
    // Whether a More row is the screen you're on — for a family row, any of its screens.
    isMoreCurrent(t) {
      if (t.family) {
        const f = this.familyOf[this.tab];
        return !!f && f.key === t.family;
      }
      return this.tab === t.id;
    },

    /* ---- The More menu: opens on hover, on click, and on Enter ------------------ */

    /**
     * Hover-to-open is for a mouse only. On a touch screen the first tap would both open
     * the menu and count as hovering, so the menu would fight the tap that dismisses it;
     * there, click alone opens it.
     */
    canHoverOpen() {
      return !!(window.matchMedia && window.matchMedia('(hover: hover) and (pointer: fine)').matches);
    },
    openMore(withFocus) {
      // Only a click or a keypress moves focus into the menu. A hover that stole focus
      // would yank the caret out of whatever the user was doing, just for passing by.
      this._moreFocus = withFocus;
      this.moreOpen = true;
    },
    /**
     * Keep the panel inside the window. It hangs off the LEFT of its trigger, and on a
     * narrow admin that trigger sits near the right edge — so the panel ran off the side,
     * where wp-admin's `overflow-x: hidden` on <body> cut it off rather than letting it
     * scroll into view. Slide it inward by as much as it takes, and no more, so it stays
     * under its trigger whenever there is room.
     *
     * Measured against documentElement.clientWidth, NEVER window.innerWidth. The panel
     * mounts at its default offset, and if that overflows, the document grows — and a
     * mobile browser widens the visual viewport to match, so `innerWidth` reports the
     * width the panel just created and we would clamp to the damage instead of preventing
     * it. On a 430px phone that read back as 508px and the menu stayed off-screen.
     * clientWidth is the layout viewport: overflow can't move it (and it excludes the
     * desktop scrollbar, which innerWidth wrongly counts as usable space).
     */
    positionMore() {
      const menu = this.$refs.moreMenu;
      const wrap = this.$refs.moreWrap;
      if (!menu || !wrap) return;
      const viewport = document.documentElement.clientWidth || window.innerWidth;
      const anchor = wrap.getBoundingClientRect().left;
      const room = viewport - MORE_EDGE_GAP - menu.offsetWidth;
      // Offsets are relative to the trigger, so convert both bounds into its coordinates.
      const rightmost = room - anchor;
      const leftmost = MORE_EDGE_GAP - anchor;
      // min() before max(): on a window too narrow for the panel at all, hugging the LEFT
      // edge keeps the labels readable, where hugging the right would hide them.
      this.moreShift = Math.round(Math.max(leftmost, Math.min(MORE_TUCK, rightmost)));
    },
    onMoreResize() {
      if (this.moreOpen) this.positionMore();
    },
    toggleMore() {
      clearTimeout(this._moreOpenTimer);
      clearTimeout(this._moreCloseTimer);
      if (this.moreOpen) {
        this.moreOpen = false;
        // The pointer is still on the trigger, and mouseenter won't fire again — but
        // without this a stray re-enter would reopen what the click just closed.
        this._moreSuppress = true;
      } else {
        this.openMore(true);
      }
    },
    onMoreEnter(ev) {
      if (!this.canHoverOpen()) return;
      // Scrolling can park the pointer on "More" — that's not intent to open a menu.
      if (tipGuard.suppress(ev)) return;
      clearTimeout(this._moreCloseTimer);
      if (this.moreOpen || this._moreSuppress) return;
      // A short intent delay: brushing past "More" on the way to Discovery shouldn't
      // fling a menu open.
      this._moreOpenTimer = setTimeout(() => this.openMore(false), 90);
    },
    onMoreLeave() {
      clearTimeout(this._moreOpenTimer);
      this._moreSuppress = false;
      if (!this.moreOpen || !this.canHoverOpen()) return;
      // Forgive the corner-cut: leaving the panel diagonally, or overshooting it, gets a
      // grace period before it closes. A menu that vanishes mid-reach is worse than one
      // that lingers. A menu opened by click or keyboard stays until Escape or a click out.
      if (this._moreFocus) return;
      this._moreCloseTimer = setTimeout(() => {
        // Someone tabbed into the menu while the pointer wandered off. Don't close a menu
        // the keyboard is standing in.
        const menu = this.$refs.moreMenu;
        if (menu && menu.contains(document.activeElement)) return;
        this.moreOpen = false;
      }, 220);
    },
    /**
     * The 16px line-icon for a menu entry, drawn in the same stroke weight as the chevrons
     * and arrows used everywhere else. Each one says what the screen is ABOUT, not what it
     * looks like: an eye for "are you being seen", a rising line for arriving readers,
     * stacked rules for a log of requests.
     */
    moreIcon(id) {
      return {
        visibility: ['M1.6 8S4 3.9 8 3.9 14.4 8 14.4 8 12 12.1 8 12.1 1.6 8 1.6 8Z', 'M8 9.7a1.7 1.7 0 1 0 0-3.4 1.7 1.7 0 0 0 0 3.4Z'],
        'visitors': ['M2 12.2 6.1 7.9l2.6 2.2 4.6-5.4', 'M10.1 4.4h3.5v3.4'],
        log: ['M3 4.2h10', 'M3 8h10', 'M3 11.8h6'],
        // A key: this screen is about the credentials that reach the machine surface.
        connections: ['M6.6 9.4l2.8-2.8', 'M7.4 4.6l1.2-1.2a2.6 2.6 0 0 1 3.7 3.7l-1.2 1.2', 'M8.6 11.4l-1.2 1.2a2.6 2.6 0 0 1-3.7-3.7l1.2-1.2'],
        'agent-access': ['M9.9 6.1a2.6 2.6 0 1 0 3.7 3.7 2.6 2.6 0 0 0-3.7-3.7Z', 'M9.9 9.8 4 15.7', 'M6.4 13.2l1.6 1.6'],
        // A switch: this screen turns other plugins' abilities on and off.
        abilities: ['M5.2 4.6h5.6a3.4 3.4 0 0 1 0 6.8H5.2a3.4 3.4 0 0 1 0-6.8Z', 'M10.8 9.6a1.6 1.6 0 1 0 0-3.2 1.6 1.6 0 0 0 0 3.2Z'],
        // A note: this screen holds the owner's written rules.
        skills: ['M4 2.4h6l2.6 2.6v8.6H4Z', 'M6.2 7.4h4.2', 'M6.2 10h4.2'],
        // A plug: this screen is about what the site connects to.
        integrations: ['M6 1.8v3.4M10 1.8v3.4', 'M4.6 5.2h6.8v2.4a3.4 3.4 0 0 1-6.8 0Z', 'M8 11v3.2'],
        // A megaphone: this screen is about what the site said out loud.
        announcements: ['M2.6 9.6V6.4l8-3.6v10.4Z', 'M10.6 5.6a3.2 3.2 0 0 1 2.8 2.4', 'M4.8 10l1 3.6'],
        about: ['M8 14.2A6.2 6.2 0 1 0 8 1.8a6.2 6.2 0 0 0 0 12.4Z', 'M8 7.4v3.4', 'M8 5.2h.01'],
        // A star: what changed in this release. Not a bell — nothing here is a
        // notification, and a bell already means the review queue in this app.
        whatsnew: ['M8 1.8 9.7 5.6 13.8 6l-3 2.9.8 4.1L8 11.1 4.4 13l.8-4.1-3-2.9 4.1-.4Z'],
        // A speech bubble: somebody answers you there.
        help: ['M2.5 3.5h11v7.5h-6L4 13.5V11H2.5Z'],
        // ⚠️ KEYED BY THE MENU ROW'S id, AND TWO OF THEM MOVED. 1.44.0 gave the
        // Report SCREEN the id 'report', which this map had been using for
        // "Report an Issue" — so the screen quietly put on a flag meaning "a
        // bug raised for the maintainer", and the issue row, renamed to
        // 'report-issue', matched nothing and rendered an <svg> with no paths:
        // a blank seat in a column where every other row has a mark.
        //
        // A calendar page: the Report screen's whole claim is any two dates.
        report: ['M2.6 3.8h10.8v9.6H2.6Z', 'M2.6 6.6h10.8', 'M5.6 2.4v2.4', 'M10.4 2.4v2.4'],
        // A flag: something raised for the maintainer to look at.
        'report-issue': ['M3.5 13.5v-11', 'M3.5 3h7l-1.4 2.2L10.5 7.5h-7'],
      }[id] || [];
    },
    /**
     * Arrow-key roving focus, which `role="menu"` promises and a bare list of buttons does
     * not deliver. Only enabled items take focus — a greyed-out entry is a signpost, not a
     * stop on the way down.
     */
    onMoreNav(e) {
      const keys = ['ArrowDown', 'ArrowUp', 'Home', 'End'];
      if (!keys.includes(e.key)) return;
      e.preventDefault();
      const items = [...this.$refs.moreMenu.querySelectorAll('.ar__more-item:not(:disabled)')];
      if (!items.length) return;
      const at = items.indexOf(document.activeElement);
      const next = {
        ArrowDown: at < 0 ? 0 : (at + 1) % items.length,
        ArrowUp: at < 0 ? items.length - 1 : (at - 1 + items.length) % items.length,
        Home: 0,
        End: items.length - 1,
      }[e.key];
      items[next].focus();
    },
    // Scoped to the menu's own wrapper, not $el — $el is the whole app, so a click on any
    // tab would count as "inside" and the menu would never close.
    onMoreDocDown(e) {
      if (this.moreOpen && this.$refs.moreWrap && !this.$refs.moreWrap.contains(e.target)) {
        this.moreOpen = false;
      }
    },
    onMoreKey(e) {
      if (this.moreOpen && e.key === 'Escape') {
        this.moreOpen = false;
        const btn = this.$refs.moreWrap && this.$refs.moreWrap.querySelector('.ar__more-btn');
        if (btn) btn.focus();
      }
    },
    // The rail's tooltips position against the CARD, not the viewport: width
    // capped to the card's inside, and the BODY centred on it purely in CSS
    // (translateX(-50%) on the --rail variant) — no width measurement, so no
    // race with Vue's re-render can ever misplace it. The caret sits at the
    // bubble's centre, which is also the centre of these full-width rows.
    // The review queue's footer link. The dialog teleports to <body>, so it opens
    // over whatever tab is active — no need to switch to Settings first.
    openClientManager() {
      if (this.$refs.settingsForm) this.$refs.settingsForm.openClientManager();
    },
    // Search Performance just asked an engine and re-read the answer. The
    // worklist below it is carved from that same snapshot, so it has to read
    // again too — otherwise the two cards sit one above the other quoting
    // different moments, and the lower one's own lead ("the same numbers
    // reported above") stops being true.
    // ⚠️ It reloads with its OWN engine pick, not the one that was polled: the
    // two cards carry separate switches, and a Bing poll must never quietly
    // swing this card over to Bing.
    refreshSearchOpps() {
      if (this.$refs.searchOpps) this.$refs.searchOpps.loadSearch();
    },
    // Fold one edge-conflict pin down to its slim row, or open it back up. The
    // card never leaves the page and the finding never budges (his rule,
    // 2026-08-29: folding a card is tidiness, not a resolution — only the edge
    // changing, or the site's own policy changing, ends the conflict).
    // Optimistic flip; the server records it in the same per-conflict store as
    // before, so the fold survives reloads and prunes itself when the conflict
    // really ends. A failed write un-flips the card — the screen must never
    // keep showing a state the store refused to take.
    toggleEdgeConflict(c) {
      const fold = !c.collapsed;
      const set = (v) => {
        this.edgeConflicts = this.edgeConflicts.map((x) => (x.id === c.id ? { ...x, collapsed: v } : x));
      };
      set(fold);
      if (!this.api) return;
      const call = fold ? this.api.dismissCloudflareConflict(c.id) : this.api.undismissCloudflareConflict(c.id);
      call.catch(() => set(!fold));
    },
    goTo(target) {
      // Navigation unmounts whatever the pointer was over — never strand its tooltip.
      // A new journey ends any anchor-hold from the previous one — two
      // correctors aiming at different targets would fight over the viewport.
      if (this._unHold) this._unHold();
      let { tab, anchor, view, log, ai, pages, open, issue, worklist, post } = typeof target === 'string' ? { tab: target } : target || {};
      // A row that names a page opens that page's Insight.
      if ('page' === tab && post) this.setInsight(post);
      // AI Apps moved from Settings to AI Access → Connections (12-06): every
      // old Settings link to one of its cards or switches lands there.
      if ('settings' === tab && anchor && /^ar-(sec-mcp|sec-agent-access|sec-webmcp|aa-events|feat-enable_webmcp|feat-agent_writes_|feat-mcp_|xin-|mcpc-|mcp-|access-title|allows-title)/.test(anchor)) {
        tab = 'connections';
      }
      // Citation setup is a Settings card now (12-06): every old link to
      // Visibility's citations "settings" view lands on it.
      if ('visibility' === tab && 'settings' === view) {
        tab = 'settings';
        view = '';
        anchor = 'ar-sec-citations';
      }
      // A finding whose answer lives in a dialog opens it on arrival. Scrolling
      // somebody to the card that holds the control and leaving them to find a
      // 28px gear is a button that stops one step short of what it said.
      // ⛔ Named panels only — never an arbitrary component name off the wire.
      if ('checkScope' === open) {
        this.scopeOpen = true;
      }
      // The connect wizard lives in the MCP card, which is always mounted
      // (Settings is v-show); it opens itself only while the server runs.
      if ('connectAssistant' === open) {
        this.$nextTick(() => window.dispatchEvent(new CustomEvent('agentimus:connect-assistant')));
      }
      // Renamed screens keep their old ids working HERE too, not only in the
      // hash: a stale emitter asking for 'today' used to set a tab no panel
      // matches — a blank screen wearing a dead URL.
      tab = LEGACY_HASHES[tab] || tab;
      // Moved sections get the same courtesy as renamed tabs. Search
      // Opportunities lived on Readiness until 1.36; a stale emitter (a
      // long-open tab's cached payload, an old assistant deep link) still
      // asks for it there — reroute to its seat under Search Performance.
      if ('readiness' === tab && 'ar-group-search' === anchor) {
        tab = 'visibility';
        view = view || 'performance';
      }
      // The worklist loads on request, never on page load (every row parses a
      // page) — but a button that says "work through them page by page" IS
      // that request. Landing on the card's ask-first intro after clicking it
      // reads as broken, so the navigation grants the load the intro's own
      // button would have.
      // ⚠️ Not when a specific list was asked for (an issue, or a tab like Set
      // Aside): that load runs below, and two loads racing let the default win.
      if ('findings' === tab && 'ar-work' === anchor && !worklist && !(issue && issue.id) && !this.worklistLoaded && !this.refreshingWorklist) {
        this.loadWorklist();
      }
      // Tell the tab watcher not to snap to the top: we're aiming at a section below.
      this._jumpAnchor = anchor || null;
      // A dashboard row drilling into a report screen carries its filter along.
      if (log) {
        this._logSeq = (this._logSeq || 0) + 1;
        this.logPreset = { ...log, seq: this._logSeq };
      }
      if (ai) {
        this._logSeq = (this._logSeq || 0) + 1;
        this.aiPreset = { ...ai, seq: this._logSeq };
      }
      // A finding handing over the exact pages it counted. Without this the
      // list arrives complete and the reader has to find those pages again,
      // having just been told how many there were.
      if (pages && pages.length) {
        this._logSeq = (this._logSeq || 0) + 1;
        this.workPick = { pages, seq: this._logSeq };
      }
      // A by-issue group handing over its whole set. ⭐ Not a bundle of ids like
      // a finding does: the server narrows the same query, so sixty pages arrive
      // ranked and paged exactly like every other view of this list — a bundle
      // caps at thirty and re-reads every page to build them.
      if (issue && issue.id) {
        this.workIssue = { ...issue };
        this.loadWorklist({ filter: 'fixable', page: 1, issue: issue.id });
      }
      // One of the worklist's own tabs (Readiness's "set aside" count opens
      // Set Aside there — the one list of parked pages, 12-06).
      if (worklist && ['fixable', 'clear', 'setAside'].includes(worklist)) {
        this.workIssue = null;
        this.loadWorklist({ filter: worklist, page: 1, issue: '' });
      }
      if ('integrations' === tab && ['services', 'sharing'].includes(view)) this.intView = view;
      const sameTab = tab && this.tab === tab;
      if (tab) this.tab = tab;
      // Already on that screen? The tab watcher will not fire, so nothing would
      // perform the jump — the button would filter the list below and leave the
      // reader looking at the finding they just clicked.
      if (sameTab && anchor) {
        this.$nextTick(() => {
          this._jumpAnchor = null;
          this.jumpToAnchor(anchor);
        });
      }
      // Deep-link into the Visibility panel's sub-views when asked.
      if ('visibility' === tab && view) {
        this.$nextTick(() => {
          if (this.$refs.visibilityPanel && this.$refs.visibilityPanel.openView) {
            this.$refs.visibilityPanel.openView(view);
          }
        });
      }
      if (!anchor) return;
      // The Settings form is now split into groups shown one at a time; a target
      // may live in a group that isn't active (and is therefore display:none, so
      // scrollIntoView would no-op). Ask the form to surface the right group
      // first — it's harmless for anchors on other tabs.
      if (this.$refs.settingsForm && this.$refs.settingsForm.revealAnchor) {
        this.$refs.settingsForm.revealAnchor(anchor);
      }
      if (this.$refs.discoveryHub && this.$refs.discoveryHub.revealAnchor) {
        this.$refs.discoveryHub.revealAnchor(anchor);
      }
      if (this.$refs.readinessPanel && this.$refs.readinessPanel.revealAnchor) {
        this.$refs.readinessPanel.revealAnchor(anchor);
      }
      this.$nextTick(() => {
        // The watcher has already read the flag by now; clear it so a later plain
        // tab switch still snaps to the top even if the anchor lookup below bails.
        this._jumpAnchor = null;
        this.jumpToAnchor(anchor);
      });
    },
    /**
     * Scroll to a section, waiting for it if it isn't there yet.
     *
     * Some sections only exist once their screen has fetched its data — the
     * search worklist is rendered from a report that arrives after the tab
     * switches. Looking once, on the tick the tab changed, found nothing and
     * left the owner at the top of a long page: the exact "it just goes to the
     * top" bug. So we look again for a short window, then give up quietly.
     *
     * @param {string} anchor DOM id to land on.
     * @param {number} tries  Frames left to wait (~16ms each).
     */
    jumpToAnchor(anchor, tries = 90) {
      const el = document.getElementById(anchor);
      // Two ways to be "not ready", and both looked like success before:
      //   - the element doesn't exist yet — its screen is still fetching the
      //     report it renders from;
      //   - it exists but is still display:none, because the tab it lives on
      //     was switched this same tick. A hidden element's rect is all zeros,
      //     so the scroll target computed to 0 and we "scrolled" to the top —
      //     exactly the "it just goes to the top of Readiness" bug.
      // Wait for a real, laid-out box before measuring anything.
      const ready = el && el.offsetParent !== null && el.getBoundingClientRect().height > 0;
      if (!ready) {
        if (tries > 0) requestAnimationFrame(() => this.jumpToAnchor(anchor, tries - 1));
        return;
      }
      // Reveal the target if it's tucked inside one or more collapsed <details>.
      for (let d = el.closest('details'); d; d = d.parentElement && d.parentElement.closest('details')) {
        d.open = true;
      }
      // Land the target JUST BELOW the sticky header, not at the raw viewport top —
      // otherwise scrollIntoView({block:'start'}) tucks the section's own heading
      // under the pinned header (admin bar + the two header strips). Measure the
      // header's rendered bottom so it's right on desktop AND mobile (where the nav
      // wraps taller). The header sits at the page top whether stuck or not, so its
      // bottom is a stable offset.
      const sticky = document.querySelector('.ar__sticky');
      const gap = (sticky ? sticky.getBoundingClientRect().bottom : 0) + 12;
      const y = el.getBoundingClientRect().top + window.pageYOffset - gap;
      window.scrollTo({ top: Math.max(0, y), behavior: 'smooth' });
      this.flashTarget(el);
      this.holdAnchor(el, gap);
    },
    /**
     * Keep a jumped-to element aligned while its screen settles.
     *
     * Landing is not the end of the journey: a screen-mate ABOVE the target can
     * still be fetching its data when the jump aligns (Search Performance loads
     * on first reveal, and the Search Opportunities card sits under it). When
     * that card fills in, everything below slides down and the reader is left
     * on the wrong rows — an aligned scroll against a layout that no longer
     * exists. So for a short window after the jump, watch the target's document
     * position and re-issue the scroll when it drifts. The reader's own scroll
     * ends the hold immediately — a correction must never fight a person.
     *
     * @param {Element} el  The jumped-to element.
     * @param {number}  gap Viewport offset the jump aligned to (below the sticky header).
     */
    holdAnchor(el, gap) {
      if (this._unHold) this._unHold();
      let stop = false;
      const cancel = () => { stop = true; };
      const evs = ['wheel', 'touchstart', 'keydown'];
      evs.forEach((ev) => window.addEventListener(ev, cancel, { passive: true }));
      const off = () => evs.forEach((ev) => window.removeEventListener(ev, cancel));
      this._unHold = () => { stop = true; off(); };
      const until = Date.now() + 1500;
      // Drift is measured in DOCUMENT position (rect.top + scrollY), which the
      // in-flight smooth scroll doesn't change — so the hold corrects layout
      // shifts without ever fighting the jump's own animation.
      let docTop = el.getBoundingClientRect().top + window.pageYOffset;
      const tick = () => {
        if (stop || Date.now() > until || !document.contains(el)) { off(); return; }
        const now = el.getBoundingClientRect().top + window.pageYOffset;
        if (Math.abs(now - docTop) > 4) {
          docTop = now;
          window.scrollTo({ top: Math.max(0, now - gap), behavior: 'smooth' });
        }
        requestAnimationFrame(tick);
      };
      requestAnimationFrame(tick);
    },
    // Briefly ring a jumped-to element so the eye lands on the exact control to
    // change, and focus it when it's a form field (ready to act). The ring is CSS;
    // reduced-motion users get a static outline instead (see app.css).
    flashTarget(el) {
      el.classList.remove('ar-jump-flash');
      void el.offsetWidth; // restart the animation when re-jumping the same target
      el.classList.add('ar-jump-flash');
      clearTimeout(this._jumpFlash);
      this._jumpFlash = setTimeout(() => el.classList.remove('ar-jump-flash'), 1500);
      const field = el.matches('input, select, textarea')
        ? el
        : el.querySelector('input, select, textarea');
      if (field) {
        try { field.focus({ preventScroll: true }); } catch (e) { field.focus(); }
      }
    },
    // Which page Page Insight shows — kept in the address (?insight=ID) so a
    // refresh stays on it. replaceState: picking a page is not a new screen.
    setInsight(id) {
      this.insightPost = Math.max(0, Number(id) || 0);
      const url = new URL(window.location.href);
      if (this.insightPost) url.searchParams.set('insight', String(this.insightPost));
      else url.searchParams.delete('insight');
      window.history.replaceState(null, '', url.toString());
    },
    syncTabFromHash() {
      const raw = window.location.hash.replace(/^#/, '');
      const h   = LEGACY_HASHES[raw] || raw;
      if (!h || h === this.tab) return;
      if (this.tabs.some((t) => t.id === h)) {
        this.tab = h;
        return;
      }
      // An unreachable hash — a typo, or #visibility while citation tracking is off. We stay
      // where we are, so put the address bar back in step: a URL that names a screen you
      // aren't looking at is worse than no deep link at all. replaceState, not pushState, or
      // Back would bounce straight into the bad hash again.
      window.history.replaceState(null, '', `#${this.tab}`);
    },
    // Persist the free-text profile block (entity/name/role/about/email). Sends the
    // full settings; reflects the sanitized profile back into the live object so the
    // form shows exactly what was stored, then briefly flashes "Saved".
    async saveProfile() {
      if (this.profileSaving || !this.profileDirty) {
        return;
      }
      this.profileSaving = true;
      try {
        const res = await this.api.saveSettings(this.settings);
        // Config-gap findings judge these very settings — catch the badge up quietly.
        this.silentRefreshFindings();
        const savedId = (res.settings && res.settings.identity) || {};
        ['entity_type', 'name', 'role', 'about', 'not_description', 'audience', 'contact_email'].forEach((k) => {
          if (this.settings.identity) this.settings.identity[k] = savedId[k];
        });
        this.savedSnapshot = JSON.stringify(res.settings);
        this.readiness = res.readiness || this.readiness;
        if (res.score) this.aeo = res.score; // Keep the rail card live with the save.
        this.profileSaved = true;
        // The same notice every other settings save shows: the "Saved ✓" beside
        // the button alone was easy to miss (his catch, 12-08).
        this.flash('success', 'Settings saved.', 2500);
        clearTimeout(this._savedTimer);
        this._savedTimer = setTimeout(() => { this.profileSaved = false; }, 2500);
      } catch (e) {
        this.flash('error', e.message);
      } finally {
        this.profileSaving = false;
      }
    },
    // Whether an identity list differs from its saved copy. Compares only named rows
    // so a blank scaffolding row never marks the card dirty — it isn't saved anyway.
    identityListDirty(key) {
      const saved = JSON.parse(this.savedSnapshot).identity || {};
      const cur = this.settings.identity || {};
      const named = (arr) => JSON.stringify(
        (Array.isArray(arr) ? arr : [])
          .filter((row) => row && (row.name || '').trim())
          .map((row) => Object.fromEntries(IDENTITY_LISTS[key].map((f) => [f, (row[f] || '').trim()]))),
      );
      return named(cur[key]) !== named(saved[key]);
    },
    saveServices() {
      return this.saveIdentityList('services');
    },
    saveProjects() {
      return this.saveIdentityList('projects');
    },
    // Persist one identity list (its own card + Save button). Freezes the in-progress
    // profile draft and the OTHER list to their saved values — each owns its own
    // Save — then adopts the stored list back so blank rows the sanitiser dropped
    // disappear.
    async saveIdentityList(key) {
      if (this[`${key}Saving`] || !this.identityListDirty(key)) {
        return;
      }
      this[`${key}Saving`] = true;
      try {
        const savedId = (JSON.parse(this.savedSnapshot).identity) || {};
        const payload = JSON.parse(JSON.stringify(this.settings));
        const frozen = ['entity_type', 'name', 'role', 'about', 'not_description', 'audience', 'contact_email']
          .concat(Object.keys(IDENTITY_LISTS).filter((k) => k !== key));
        frozen.forEach((k) => {
          if (payload.identity) payload.identity[k] = savedId[k];
        });
        const res = await this.api.saveSettings(payload);
        // Config-gap findings judge these very settings — catch the badge up quietly.
        this.silentRefreshFindings();
        const stored = (res.settings && res.settings.identity && Array.isArray(res.settings.identity[key]))
          ? res.settings.identity[key] : [];
        if (this.settings.identity) this.settings.identity[key] = stored;
        this.savedSnapshot = JSON.stringify(res.settings);
        this.readiness = res.readiness || this.readiness;
        if (res.score) this.aeo = res.score; // Keep the rail card live with the save.
        this[`${key}Saved`] = true;
        this.flash('success', 'Settings saved.', 2500);
        clearTimeout(this[`_${key}SavedTimer`]);
        this[`_${key}SavedTimer`] = setTimeout(() => { this[`${key}Saved`] = false; }, 2500);
      } catch (e) {
        this.flash('error', e.message);
      } finally {
        this[`${key}Saving`] = false;
      }
    },
    // Restore factory defaults. Wipes the stored option server-side, then
    // adopts the returned defaults as the new live + saved state so the form
    // reflects them immediately (no reload) and autosave won't fight it.
    async resetSettings() {
      if (this.resetting) return;
      this.resetting = true;
      // Suspend autosave: replacing this.settings changes instantState, which
      // would otherwise queue a redundant save of the defaults we just stored.
      clearTimeout(this._autoTimer);
      try {
        const res = await this.api.resetSettings();
        this._skipAutosave = true;
        this.settings = JSON.parse(JSON.stringify(res.settings || {}));
        this.$nextTick(() => { this._skipAutosave = false; });
        this.savedSnapshot = JSON.stringify(res.settings || {});
        this.readiness = res.readiness || this.readiness;
        if (res.score) this.aeo = res.score; // Keep the rail card live with the save.
        if (Array.isArray(res.exposedPaths)) this.exposedPaths = res.exposedPaths;
        this.flash('success', 'Settings restored to defaults.');
      } catch (e) {
        this.flash('error', e.message);
      } finally {
        this.resetting = false;
      }
    },
    // First-run wizard: persist the captured identity + content choices in one
    // save, adopt the result without re-triggering autosave, then mark onboarding
    // done. Wizard state lives in the child; we only receive the final payload.
    async finishWizard(payload) {
      if (this.onboarding) return;
      const firstRun = this.firstRunWizard; // sticky — survives the onboarded flip after the first save
      this.onboarding = true;
      clearTimeout(this._autoTimer); // the settings swap below must not queue a save
      try {
        const next = JSON.parse(JSON.stringify(this.settings));
        next.identity = next.identity || {};
        next.identity.entity_type = payload.entity_type;
        next.identity.name = payload.name;
        next.identity.about = payload.about;
        next.identity.expertise = payload.expertise;
        next.identity.role = payload.role || '';
        next.identity.audience = payload.audience || '';
        next.identity.same_as = payload.same_as || [];
        next.identity.services = payload.services || [];
        next.post_types = payload.types;
        if (payload.content_signal) next.content_signal = payload.content_signal;
        // The guided search-visibility fix rides the same save; the server flips
        // blog_public first, so the returned readiness/score already show it.
        if (payload.make_public) next.make_public = true;
        const res = await this.api.saveSettings(next);
        // Config-gap findings judge these very settings — catch the badge up quietly.
        this.silentRefreshFindings();
        this._skipAutosave = true;
        this.settings = JSON.parse(JSON.stringify(res.settings || {}));
        this.$nextTick(() => { this._skipAutosave = false; });
        this.savedSnapshot = JSON.stringify(res.settings || {});
        this.readiness = res.readiness || this.readiness;
        if (res.score) this.aeo = res.score; // Keep the rail card live with the save.
        await this.api.completeOnboarding();
        if (firstRun) {
          // First-time setup earns a moment: keep the modal open and let the
          // wizard switch to its celebration view. Reviews just save quietly.
          this.onboarded = true;
          this.wizardCelebrate = true;
          this.nextSteps = true; // the dashboard map behind the modal, ready when it closes
        } else {
          this.onboarded = true;
          this.showWizard = false;
          this.flash('success', 'Changes saved.');
        }
      } catch (e) {
        this.flash('error', e.message);
      } finally {
        this.onboarding = false;
      }
    },
    // Dismiss the celebration (the wizard's "done" view) and close the modal.
    closeWizard() {
      this.showWizard = false;
      this.wizardCelebrate = false;
      this.firstRunWizard = false;
    },
    skipWizard() {
      // Skipping must feel instant: close now and persist the "onboarded" flag
      // in the background. There's no entered data to lose if the write is slow,
      // and awaiting the round-trip made the click look dead (it just dimmed).
      // If the write fails the modal simply reappears next load — self-correcting.
      this.showWizard = false;
      this.onboarded = true;
      this.firstRunWizard = false;
      // Skipping still lands somewhere sane: the server seeds empty identity
      // fields from the site's own facts, so llms.txt opens with a real line.
      this.nextSteps = true;
      this.api.completeOnboarding({ seed: true }).catch((e) => this.flash('error', e.message));
    },
    dismissNextSteps() {
      // Optimistic, and ⛔ a failed write REVERTS with the reason: silently
      // swallowed, the card looked closed and came back next load.
      this.nextSteps = false;
      this.api.markNextStepsSeen().catch((e) => {
        this.nextSteps = true;
        this.flash('error', `Couldn’t close the card: ${(e && e.message) || 'try again.'}`);
      });
    },
    // "Run setup again" from Settings — reopen over the current settings (the
    // child re-seeds itself from them on open). Does not clear the onboarded flag.
    reopenWizard() {
      this.wizardCelebrate = false; // a review never shows the first-run celebration
      this.showWizard = true;
    },
    // Autosave for toggles / selections / chips. A discrete control (a toggle or
    // card — the active element is not a text field) locks the form immediately so
    // it behaves like a button mid-action; a text field stays editable and just
    // debounces, so typing is never interrupted.
    queueAutosave() {
      const ae = (typeof document !== 'undefined') ? document.activeElement : null;
      const typing = !!(ae && ae.matches && ae.matches('input[type="text"], input[type="url"], input[type="number"], input[type="search"], textarea'));
      if (!typing) this.beginBusy(); // lock now for a toggle/card click
      clearTimeout(this._autoTimer);
      this._autoTimer = setTimeout(() => this.autosaveInstant(), typing ? 500 : 60);
    },
    // The busy lock scopes to the single switch/card the user just changed (not
    // the whole panel): we tag that control with `.is-busy` so it dims and ignores
    // clicks like a button mid-action, while its neighbours stay live. A floor of
    // ~360ms keeps a very fast local save from being an imperceptible flicker;
    // a fresh save before that floor cancels the pending release so the lock never
    // drops mid-flight.
    beginBusy() {
      clearTimeout(this._busyTimer);
      if (!this.savingSettings) {
        this.savingSettings = true;
        this._busyStart = Date.now();
      }
      if (!this._busyEls) this._busyEls = [];
      const ae = (typeof document !== 'undefined') ? document.activeElement : null;
      const ctrl = this._lastChanged
        || ((ae && ae.closest) ? ae.closest('.ar-toggle, .ar-type') : null);
      this._lastChanged = null; // consume it so a later text-field save can't reuse it
      if (ctrl && this._busyEls.indexOf(ctrl) === -1) {
        ctrl.setAttribute('data-busy', '');
        this._busyEls.push(ctrl);
      }
    },
    endBusy() {
      const elapsed = Date.now() - (this._busyStart || 0);
      clearTimeout(this._busyTimer);
      this._busyTimer = setTimeout(() => {
        this.savingSettings = false;
        (this._busyEls || []).forEach((el) => el.removeAttribute('data-busy'));
        this._busyEls = [];
      }, Math.max(0, 360 - elapsed));
    },
    // Persists everything EXCEPT the in-progress profile text (frozen to its
    // last-saved value), so composing a profile sentence is never saved until the
    // user clicks Save. On success it never replaces this.settings (that would wipe
    // the draft); on failure it rolls the autosaved fields back to the last good
    // state — keeping the identity draft — so a flipped switch returns to where it
    // was, and surfaces a proper error.
    // Serialize saves behind a promise chain: a quick second toggle on a slow
    // network must not race the first. Out-of-order responses would adopt an OLDER
    // server state as "saved" — and the rollback could revert a change the server
    // actually kept. Each queued save reads the LATEST settings when it runs, so
    // the final response is the one that sets savedSnapshot.
    autosaveInstant() {
      const prev = this._saveChain || Promise.resolve();
      this._saveChain = prev.then(() => this._doAutosave()).catch(() => {});
      return this._saveChain;
    },
    async _doAutosave() {
      const savedId = (JSON.parse(this.savedSnapshot).identity) || {};
      const payload = JSON.parse(JSON.stringify(this.settings));
      ['entity_type', 'name', 'role', 'about', 'not_description', 'audience', 'contact_email'].forEach((k) => {
        if (payload.identity) payload.identity[k] = savedId[k];
      });
      this.beginBusy(); // lock for the round-trip (covers the text-field path too)
      try {
        const res = await this.api.saveSettings(payload);
        // Config-gap findings judge these very settings — catch the badge up quietly.
        this.silentRefreshFindings();
        this.savedSnapshot = JSON.stringify(res.settings);
        this.readiness = res.readiness || this.readiness;
        if (res.score) this.aeo = res.score; // Keep the rail card live with the save.
        // Adopt the server's freshly-expanded exposed-files list so a just-edited
        // custom path is scanned immediately, no reload (see data().exposedPaths).
        if (Array.isArray(res.exposedPaths)) this.exposedPaths = res.exposedPaths;
        this.flash('success', 'Settings saved.', 2500);
        // If the save changed the blocking rules, the dashboard's "blocked" flags
        // are now stale (e.g. a denylist entry was removed) — re-fetch so those
        // rows reappear as actionable without a manual refresh.
        if (this.activityLoaded && this.blockingKeyOf(res.settings) !== this._activityBlockKey) {
          this.refreshActivity();
        }
      } catch (e) {
        // ⛔ A save whose answer couldn't be read may well have landed: rolling
        // the switch back would show the OLD value while the site holds the
        // new one. Leave the screen as the owner set it and say to reload.
        if (e && e.uncertain) {
          this.flash('error', e.message, 12000); // Long enough to read twice.
          return;
        }
        // Roll the autosaved change back to the last saved state, but keep the
        // in-progress identity draft (profile text + services save on their own
        // button, not here) so the failure never discards unsaved typing.
        const reverted = JSON.parse(this.savedSnapshot);
        reverted.identity = this.settings.identity;
        this._skipAutosave = true;
        this.settings = reverted;
        this.$nextTick(() => { this._skipAutosave = false; });
        this.flash('error', (e && e.message) || 'Could not save your changes — your switch was reset.');
      } finally {
        this.endBusy();
      }
    },
    // Re-read Today's list. Loud on failure (unlike the score rail) because this
    // screen IS the answer to "is anything wrong?" — a silent stale list would
    // let an owner believe a finding they just acted on is still open.
    // Read the content worklist. Called by the section itself, not on page
    // load: thirty rows means thirty pages parsed, and an owner who never
    // scrolls that far should never pay for it.
    async loadWorklist(where) {
      const filter = (where && where.filter) || this.worklistWhere.filter;
      const page = (where && where.page) || 1;
      // ⚠️ Carried EXPLICITLY, and cleared by passing an empty string — not by
      // omitting it. A narrowing that survives because nobody mentioned it is
      // how a list ends up showing one check's pages under the whole bucket's
      // chips, which is the contradiction this feature exists to avoid.
      const issue = where && 'issue' in where ? (where.issue || '') : this.worklistWhere.issue || '';
      // The order outlives a tab change and a narrowing: it is how the owner
      // chose to read the list, not part of which list it is.
      const sort = where && 'sort' in where ? (where.sort || '') : this.worklistWhere.sort || '';
      this.refreshingWorklist = true;
      try {
        this.worklist = await this.api.getWorklist(filter, page, issue, sort);
        this.worklistWhere = { filter, page, issue, sort };
        this.worklistLoaded = true;
        this.worklistAt = Date.now();
        this.worklistStale = false;
        // ⚠️⚠️ THIS REQUEST CHANGED THE DATA. Loading the list reads a chunk of
        // pages first, so its counts are newer than the finding sitting above it
        // on the same screen — which is how "69 Posts and Pages are worth
        // fixing" ended up over chips reading 68 (his site, 2026-08-19: a page
        // was re-read between the two and came back clean). Only when the sweep
        // actually did something: a settled site pays for nothing.
        if (Number(this.worklist.swept || 0) > 0) this.silentRefreshFindings();
      } catch (e) {
        this.flash('error', e.message);
      } finally {
        this.refreshingWorklist = false;
      }
    },
    // Save which kinds of content get checked, then re-read the list under the
    // new scope.
    //
    // ⚠️ Sends the WHOLE settings object, like every other save in this app:
    // the endpoint sanitises what it is given and writes the result entire, so a
    // partial body would quietly reset every boolean on the site.
    //
    // The list is reloaded because it is now a list of different things. Leaving
    // the old rows up under a changed scope line is the same species of lie the
    // whole change exists to remove — and the counts beside it would be counting
    // a set the screen is no longer showing.
    async saveCheckScope(off) {
      if (this.scopeSaving) return;
      this.scopeSaving = true;
      try {
        this.settings.check_types_off = off;
        const res = await this.api.saveSettings(this.settings);
        this.savedSnapshot = JSON.stringify(res.settings);
        this.checkTypes = this.checkTypes.map((t) => (
          t.blocked ? t : { ...t, on: !off.includes(t.slug) }
        ));
        this.scopeOpen = false;
        // Readiness and the score both read the grade store over this scope.
        this.readiness = res.readiness || this.readiness;
        if (res.score) this.aeo = res.score;
        this.silentRefreshFindings();
        if (this.worklistLoaded) await this.loadWorklist();
      } catch (e) {
        this.flash('error', e.message);
      } finally {
        this.scopeSaving = false;
      }
    },
    // Ask the database which of the rows on screen describe a post that has
    // been edited since — one indexed query, no page read — and rebuild only
    // those. Editing happens in another tab, so without this the screen shows
    // a verdict the author has already fixed; and re-reading the whole list on
    // every glance back would parse thirty pages to find the one that moved.
    async reconcileWorklist() {
      const items = (this.worklist && this.worklist.items) || [];
      if (!items.length || !this.api) return;

      const seen = {};
      items.forEach((i) => { seen[i.id] = i.modified || ''; });

      try {
        const res = await this.api.worklistChanged(seen);
        const rows = (res && res.rows) || [];
        const gone = (res && res.gone) || [];
        if (!rows.length && !gone.length) {
          this.worklistAt = Date.now(); // Confirmed current; stop asking for a while.
          return;
        }
        const byId = {};
        rows.forEach((r) => { byId[r.id] = r; });
        this.worklist = {
          ...this.worklist,
          items: items
            .filter((i) => gone.indexOf(i.id) === -1)
            .map((i) => byId[i.id] || i),
        };
        this.worklistAt = Date.now();
        // Counts and tab totals are computed over the whole site, so a changed
        // row can move between buckets without them noticing. Say the summary
        // may be behind rather than quietly showing a wrong total.
        this.worklistStale = true;
      } catch (e) {
        // A failed reconcile is not worth a banner; the list is still the last
        // good one, and the next focus tries again.
      }
    },
    // Set aside / bring back one item, through the SAME route the Optimize
    // worklist uses — one decision, one store, honoured in both places.
    async setAsideItem({ id, aside, done }) {
      this.settingAside = id;
      try {
        const res = await this.api.ignoreOptimize(id, aside);
        if (res && res.score) this.aeo = res.score;
        // The row's own state, without re-parsing every page to learn one bit.
        const row = this.worklist.items.find((i) => i.id === id);
        if (row) row.setAside = aside;
        this.moveOneRowBetweenBuckets(row, aside);
        // ⚠️ AND THE FINDING ABOVE IT. This list and the "N Posts and Pages are
        // worth fixing" row share one screen, and the row is built server-side
        // from this very ledger — so setting a page aside left the chips reading
        // one number and the sentence above them another, until the owner
        // happened to leave the tab and come back. One cheap GET, and the whole
        // screen tells one story.
        if (done) done();
        this.silentRefreshFindings();
        this.flash('success', aside ? 'Set aside.' : 'Back in the list.');
      } catch (e) {
        this.flash('error', e.message);
      } finally {
        this.settingAside = 0;
      }
    },
    // Set aside a SEARCH from a worklist row — the other half of what a row can
    // be asking for. set-aside excuses the PAGE; this excuses the QUESTION, and
    // nothing about any page changes.
    //
    // ⛔ THE WHOLE LIST RELOADS, deliberately. A page set aside changes one row,
    // so moveOneRowBetweenBuckets can do the arithmetic locally. A search set
    // aside stops judging every page it touches — on this site one query sat on
    // two different posts — so the counts and the rows both have to come from
    // the server or the chips start describing a list that no longer exists.
    async dismissSearchFromWorklist({ query }) {
      if (!query || this.dismissingSearch) return;
      this.dismissingSearch = query;
      try {
        await this.api.dismissSearch(query, true);
        await this.loadWorklist({ filter: this.worklistWhere.filter, page: this.worklistWhere.page });
        this.silentRefreshFindings();
        this.flash('success', 'Search set aside. No page is judged on it now — put it back on the Search screen.');
      } catch (e) {
        this.flash('error', e.message);
      } finally {
        this.dismissingSearch = '';
      }
    },
    // One row changed bucket, so move ONE from the chip it left to the chip it
    // joined.
    //
    // ⛔⛔ NEVER RE-TALLY THE LOADED ROWS. These chips are site-wide counts the
    // server takes over every published page; `items` is the twenty rows of the
    // page you happen to be on. Recounting them replaced "94 · 18 · 18" with
    // "19 · 0 · 1" the instant anything was set aside — a page's tally wearing
    // the site's label, directly under a finding that still said 93. Caught by
    // clicking Set aside on his own screen, 2026-08-19.
    //
    // The delta is exact and needs no request: the row's flags and coverage say
    // which bucket it was in, and set-aside is the bucket it moves to.
    moveOneRowBetweenBuckets(row, aside) {
      if (!row) return;
      const counts = { ...(this.worklist.counts || {}) };
      const needs = (row.flags && row.flags.length) || (row.coverage && row.coverage.state && 'answered' !== row.coverage.state);
      const from = needs ? 'fixable' : 'clear';
      const down = aside ? from : 'setAside';
      const up = aside ? 'setAside' : from;
      counts[down] = Math.max(0, Number(counts[down] || 0) - 1);
      counts[up] = Number(counts[up] || 0) + 1;
      this.worklist = { ...this.worklist, counts };
    },
    async refreshFindings() {
      this.refreshingFindings = true;
      try {
        this.findings = await this.api.getFindings();
      } catch (e) {
        this.flash('error', e.message);
      } finally {
        this.refreshingFindings = false;
      }
    },
    // Open the drawer, and re-read what it can write on the way in.
    //
    // "Seen it" on the resolved notice. The server answers with the refreshed
    // payload, so the row leaves because the SERVER says it has — never because
    // the screen hid it locally and would show it again on the next reload.
    async dismissResolved() {
      try {
        this.findings = await this.api.markFindingsSeen();
      } catch (e) {
        this.flash('error', e.message);
      }
    },
    // The quiet twin: no busy state, no error toast. For every AUTOMATIC
    // refresh — a bell decision, a settings save, a score move, the live
    // poll — where the Findings badge and card should simply catch up
    // without any control on screen flashing about it. The loud version
    // stays for the one explicit button ("Check again").
    async silentRefreshFindings() {
      if (this._findingsInFlight) return;
      this._findingsInFlight = true;
      try {
        this.findings = await this.api.getFindings();
      } catch (e) {
        /* the next trigger retries; a background miss must not toast */
      } finally {
        this._findingsInFlight = false;
      }
    },
    async refreshReadiness() {
      this.refreshingReadiness = true;
      try {
        this.readiness = await this.api.getReadiness();
        await this.refreshScore(); // the rail is computed from content too — keep it in step.
        this.flash('success', `Readiness re-run — ${this.score.pass}/${this.score.total} checks pass.`);
      } catch (e) {
        this.flash('error', e.message);
      } finally {
        this.refreshingReadiness = false;
      }
    },
    // Re-read the AEO/GEO rail. Quiet by design: it has no spinner and swallows its errors,
    // because it runs on tab focus and must never interrupt what the owner is doing.
    async refreshScore() {
      try {
        const r = await this.api.getScore();
        if (r && r.score) this.aeo = r.score;
        // The rows the score was graded from: a fix made in ANOTHER tab (site
        // icon in the Customizer, Reading settings…) refreshes on return here.
        if (r && r.readiness) this.readiness = r.readiness;
        this._scoreAt = Date.now();
        // Findings are carved from the same material the score just re-read —
        // a set-aside, a fixed page, a reconciled worklist all move both. One
        // quiet re-pull keeps the Findings badge honest with the rail.
        this.silentRefreshFindings();
      } catch (e) {
        // 404 = the route is gone — the plugin was deactivated or removed under
        // this open tab. Stop the quiet focus-refreshes; they can never succeed
        // again and only fill server logs with no-route errors.
        if (e && e.status === 404) this._scoreGone = true;
        /* otherwise leave the last known score in place */
      }
    },
    // Content is edited in the POST EDITOR — i.e. in another tab — so by the time the owner
    // looks back at this one, the score they're reading can be several edits old, still
    // naming a page they already fixed. Re-read it when the tab comes back to the front,
    // throttled so flicking between windows doesn't hammer the endpoint.
    onTabVisible() {
      if (document.visibilityState !== 'visible') return;
      if (this._scoreGone) return; // the plugin vanished under this tab — stop knocking
      if (this._scoreAt && Date.now() - this._scoreAt < 10000) return;
      this.refreshScore();
    },
    async refreshDiscovery() {
      this.refreshingDiscovery = true;
      try {
        this.discovery = await this.api.getDiscoveryHub();
        this.flash('success', 'Discovery registry re-scanned.');
      } catch (e) {
        this.flash('error', e.message);
      } finally {
        this.refreshingDiscovery = false;
      }
    },
    // Refresh is the dashboard's only refresh control, and the score card sits on the same
    // screen — so it refreshes that too. Scoping it strictly to the activity log was
    // technically defensible and practically wrong: people press it expecting the screen to
    // be current, and were left reading a score that named a page they'd already fixed.
    // Every read or write of the activity list takes a ticket; only the
    // newest one may paint. A background poll that left before a Block or an
    // Ignore must not land after it and put the old list back.
    activityTicket() {
      this._activitySeq = (this._activitySeq || 0) + 1;
      return this._activitySeq;
    },
    isLatestActivity(ticket) {
      return ticket === this._activitySeq;
    },
    async refreshActivity() {
      this.refreshingActivity = true;
      const ticket = this.activityTicket();
      // "Refresh" means the SCREEN, not this card — the same reason the score
      // is re-read below. A button that left the line above it reading an older
      // day would be the exact staleness it was pressed to clear.
      this.liveTick += 1;
      try {
        const fresh = await this.api.getActivity();
        if (this.isLatestActivity(ticket)) {
          this.activity = fresh;
          this.syncAgentAccessBadge(fresh);
        }
        this.activityLoaded = true;
        this._activityBlockKey = this.blockingKeyOf(this.settings);
        await this.refreshScore();
      } catch (e) {
        this.flash('error', e.message);
      } finally {
        this.refreshingActivity = false;
      }
    },
    // The unread count rides the /activity payload, which the review bell already polls — so the
    // Agent access badge goes live on exactly the same tick as the bell, at the cost of one COUNT
    // query on a request that was happening anyway. Polling /agent-access instead would mean a
    // second round-trip every 15s that also dragged back up to 100 event rows to render a number.
    //
    // Guarded on `undefined` rather than falsy: a genuine 0 must be able to CLEAR the badge (the
    // owner revoked the key elsewhere, or read the feed in another tab), while an older payload
    // that lacks the field entirely must leave the count alone rather than silently zero it.
    syncAgentAccessBadge(payload) {
      if (payload && payload.agentAccessUnseen !== undefined) {
        this.agentAccessUnseen = payload.agentAccessUnseen || 0;
      }
    },
    // Opt-in live updates. Toggled from the "Activity to review" bell menu; we own
    // the state here because we own the interval. Persisted per browser.
    setLive(on) {
      this.live = !!on;
      try { window.localStorage.setItem(LIVE_PREF_KEY, this.live ? '1' : '0'); } catch (e) { /* private mode */ }
      if (this.live) {
        this.startActivityPolling();
        this.silentRefreshActivity(); // don't make them wait a full tick for the first update
      } else {
        this.stopActivityPolling();
      }
    },
    startActivityPolling() {
      if (this._pollTimer) return; // already running
      this._pollFails = 0;
      this._idle = false;
      this._lastActivity = Date.now();
      this._pollTimer = window.setInterval(this.pollTick, ACTIVITY_POLL_MS);
      // Returning to the tab should feel instant, and we skip ticks while it's
      // hidden, so treat coming back as activity and refresh on the way in.
      this._onVisible = () => {
        if (document.hidden) return;
        this._lastActivity = Date.now();
        this._idle = false;
        if (this.live) this.silentRefreshActivity();
      };
      document.addEventListener('visibilitychange', this._onVisible);
      // Any interaction marks the admin present, and wakes a suspended loop.
      this._onActivity = () => this.noteActivity();
      ACTIVITY_EVENTS.forEach((evt) => window.addEventListener(evt, this._onActivity, { passive: true }));
    },
    stopActivityPolling() {
      if (this._pollTimer) { window.clearInterval(this._pollTimer); this._pollTimer = null; }
      if (this._onVisible) { document.removeEventListener('visibilitychange', this._onVisible); this._onVisible = null; }
      if (this._onActivity) {
        ACTIVITY_EVENTS.forEach((evt) => window.removeEventListener(evt, this._onActivity));
        this._onActivity = null;
      }
      this._idle = false;
    },
    // Record presence. Just a number write on most events (cheap enough to skip
    // throttling); on the idle→active edge it wakes the loop with a fresh pull.
    noteActivity() {
      this._lastActivity = Date.now();
      if (this._idle) {
        this._idle = false;
        if (this.live && !document.hidden) this.silentRefreshActivity();
      }
    },
    pollTick() {
      // Don't poll a backgrounded tab, and never stack a request on top of an
      // in-flight refresh / block / allow.
      if (document.hidden || this.refreshingActivity || this.blockingNow || this.allowingNow || this.dismissingNow || this.reverifyingNow) return;
      // Suspend on a focused-but-idle tab too, the way Heartbeat does — the next
      // interaction resumes via noteActivity(). The interval keeps ticking (a free
      // no-op) so we don't have to tear down and rebuild the timer.
      if (Date.now() - (this._lastActivity || 0) > ACTIVITY_IDLE_MS) { this._idle = true; return; }
      this.silentRefreshActivity();
    },
    // Background refresh: no spinner, no success toast. Compares the "to review"
    // count against what's on screen and nudges only when something NEW shows up.
    async silentRefreshActivity() {
      if (this._silentInFlight) return; // never let two background fetches overlap
      // A Block / Allow / Ignore / Re-check answers with the fresh list
      // itself; a read sent while it saves could come back without it.
      if (this.blockingNow || this.allowingNow || this.dismissingNow || this.reverifyingNow) return;
      this._silentInFlight = true;
      // Published before the fetch, not after it: the cards riding this counter
      // read their own endpoints, and one of them failing must not freeze the
      // others on a stale number.
      this.liveTick += 1;
      const ticket = this.activityTicket();
      let fresh = null;
      try {
        fresh = await this.api.getActivity();
        this._pollFails = 0;
      } catch (e) {
        // A transient blip shouldn't nag; a persistently dead endpoint shouldn't
        // hammer the server forever either — back off after a few failures.
        this._pollFails = (this._pollFails || 0) + 1;
        if (this._pollFails >= 4) {
          // Stopped, so the switch must read off — and say why. The saved
          // choice stays on, so the next page load tries again; the owner
          // can turn it back on from the bell menu now.
          this.stopActivityPolling();
          this.live = false;
          this.flash('error', 'Live updates stopped: your site didn’t answer four times in a row. Turn them back on from the bell menu.', 8000);
        }
      } finally {
        this._silentInFlight = false;
      }
      if (!fresh || !this.isLatestActivity(ticket)) return;
      // No toast on a background refresh — the bell badge is the persistent "to
      // review" signal, and the stat tiles update in place. A popup here would be
      // a redundant, interruptive third notice for the same event.
      this.activity = fresh;
      // The same tick keeps the Findings badge live: both counted controls
      // refresh on one clock, never one badge moving while its neighbour sleeps.
      this.silentRefreshFindings();
      // Live, on the same tick as the review bell: a key minted right now lights the nav up
      // without the owner having to reload the page to find out.
      this.syncAgentAccessBadge(fresh);
      this.activityLoaded = true;
      this._activityBlockKey = this.blockingKeyOf(this.settings);
    },
    async clearActivity() {
      this.activityTicket();
      try {
        this.activity = await this.api.clearActivity();
        this.flash('success', 'Activity log cleared.');
      } catch (e) {
        this.flash('error', e.message);
      }
    },
    async blockAgent(payload) {
      this.blockingNow = payload; // drives the per-row "Blocking…" state.
      this.activityTicket();
      try {
        // Returns { activity, settings }: refreshed stats (the row drops out of the
        // "to review" list) plus the updated settings so the Settings denylist /
        // toggles stay in sync without a reload.
        const res = await this.api.blockAgent(payload);
        this.activity = res.activity || res;
        if (res.settings) this.syncBlockSettings(res.settings);
        this._activityBlockKey = this.blockingKeyOf(this.settings);
        // The Findings card and its badge count this queue — a decision made
        // at the bell must show there without a reload, and quietly.
        this.silentRefreshFindings();
        const edgeNotice = edgeBlockNotice(res.edge);
        if (edgeNotice) this.flash(edgeNotice.type, edgeNotice.text, 8000);
      } catch (e) {
        this.flash('error', e.message);
      } finally {
        this.blockingNow = null;
      }
    },
    // "Allow" / trust a flagged client — same shape as blockAgent; the endpoint adds
    // the derived token to the allowlist and returns refreshed stats + settings.
    async allowAgent(payload) {
      this.allowingNow = payload;
      this.activityTicket();
      try {
        const res = await this.api.allowAgent(payload);
        this.activity = res.activity || res;
        if (res.settings) this.syncBlockSettings(res.settings);
        this._activityBlockKey = this.blockingKeyOf(this.settings);
        this.silentRefreshFindings(); // Same reason as blockAgent: the Findings card counts this queue.
      } catch (e) {
        this.flash('error', e.message);
      } finally {
        this.allowingNow = null;
      }
    },
    // "Ignore" a flagged client — drops it from the review queue without allowing or
    // blocking (no policy change, so no settings to sync). The endpoint returns refreshed
    // stats with the row already gone; it reappears only if the client changes materially.
    async dismissAgent(payload) {
      this.dismissingNow = payload;
      this.activityTicket();
      try {
        this.activity = await this.api.dismissAgent(payload);
        this.silentRefreshFindings(); // Same reason as blockAgent: the Findings card counts this queue.
      } catch (e) {
        this.flash('error', e.message);
      } finally {
        this.dismissingNow = null;
      }
    },
    // "Re-check" a flagged client — run reverse-DNS live now on its captured IP(s) and layer the
    // result over the stored verdict. The endpoint returns refreshed stats (the row updates or
    // clears in place); the outcome shows INLINE on the row (reverifyResult), matching the quiet,
    // no-toast pattern of Block/Allow/Ignore. Only a real failure (network / throttle) toasts.
    async reverifyBot(payload) {
      this.reverifyingNow = payload;
      this.reverifyResult = null; // Clear any prior line while this one runs.
      this.activityTicket();
      try {
        const res = await this.api.reverifyBot(payload);
        this.activity = res.activity || res;
        this.reverifyResult = { ua: payload.ua, status: res.status, verdict: res.verdict };
        this.silentRefreshFindings(); // A re-check can clear a row from the queue the Findings card counts.
      } catch (e) {
        this.flash('error', e.message);
      } finally {
        this.reverifyingNow = null;
      }
    },
    // A fingerprint of the block/allow-relevant settings, to detect when the
    // dashboard's flags have gone stale after a settings change.
    blockingKeyOf(s) {
      s = s || {};
      return JSON.stringify([
        !!s.block_agents, !!s.block_spoofed,
        (s.blocked_agents || []).slice().sort(),
        (s.allowed_agents || []).slice().sort(),
      ]);
    },
    // Reflect a Dashboard block into the live Settings state + saved snapshot, so the
    // Settings tab shows the new denylist entry / armed toggle immediately — without
    // overwriting an unsaved profile draft or tripping the autosave.
    syncBlockSettings(saved) {
      if (!saved) return;
      this._skipAutosave = true; // instantState includes these fields; don't re-save.
      this.settings.blocked_agents = Array.isArray(saved.blocked_agents)
        ? saved.blocked_agents.slice()
        : (this.settings.blocked_agents || []);
      this.settings.allowed_agents = Array.isArray(saved.allowed_agents)
        ? saved.allowed_agents.slice()
        : (this.settings.allowed_agents || []);
      this.settings.block_agents = !!saved.block_agents;
      this.settings.block_spoofed = !!saved.block_spoofed;
      this.$nextTick(() => { this._skipAutosave = false; });
      // Keep only these fields in the saved snapshot in step (so they don't read as
      // unsaved); an unsaved profile draft in identity is left exactly as it was.
      try {
        const snap = JSON.parse(this.savedSnapshot);
        snap.blocked_agents = this.settings.blocked_agents;
        snap.allowed_agents = this.settings.allowed_agents;
        snap.block_agents = this.settings.block_agents;
        snap.block_spoofed = this.settings.block_spoofed;
        this.savedSnapshot = JSON.stringify(snap);
      } catch (e) {
        /* leave the snapshot as-is */
      }
    },
    // Toast stack: each call adds its own toast (saving, saved, error…) that
    // stacks top-right and dismisses on its own timer — so a burst of saves shows
    // a toast each, instead of one notice clobbering the previous.
    flash(type, text, duration = 4000) {
      this._noticeSeq = (this._noticeSeq || 0) + 1;
      const id = this._noticeSeq;
      this.notices.push({ id, type, text });
      if (this.notices.length > 4) this.notices.splice(0, this.notices.length - 4);
      window.setTimeout(() => {
        const i = this.notices.findIndex((n) => n.id === id);
        if (i !== -1) this.notices.splice(i, 1);
      }, duration);
    },
    titleFor(type) {
      return { success: 'Success', error: 'Error', warning: 'Warning', info: 'Heads up' }[type] || 'Notice';
    },
  },
};
</script>

<template>
  <div class="ar">
    <div class="ar__sticky" :class="{ 'is-stuck': scrolled }">
    <header class="ar__bar">
      <!-- The whole masthead — mark, wordmark AND the gold-gem arrow — is one
           REAL hyperlink to the plugin page (href travels from PHP via the
           boot payload, built from the menu SLUG): a full page load like the
           wp-admin sidebar entry, and middle-click / copy-link behave like any
           other link. -->
      <a class="ar__brand" :href="boot.pageUrl" aria-label="Agentimus — plugin page">
        <span class="ar__mark" aria-hidden="true">
          <svg class="ar__logo" viewBox="0 0 24 24" fill="none" stroke-linecap="round" stroke-linejoin="round">
            <path class="ar__logo-line" d="M4.5 20.5 L12 3.5 L19.5 20.5" />
            <path class="ar__logo-accent" d="M8 13.6 H16" />
          </svg>
        </span>
        <span class="ar__brandtext">
          <span class="ar__name">Agentimus</span>
          <span v-if="version" class="ar__ver">Version - {{ version }}</span>
        </span>
        <span class="ar__brandarrow" aria-hidden="true">
          <svg viewBox="0 0 18 44" width="18" height="44" fill="none">
            <path class="ar__sep-chev" d="M3 9.2 L9 22 L3 34.8" />
            <circle class="ar__sep-ring" cx="9" cy="22" r="4.2" />
            <circle class="ar__sep-node" cx="9" cy="22" r="2.4" />
            <path class="ar__sep-wave" d="M14.75 17.18 A7.5 7.5 0 0 1 14.75 26.82" />
          </svg>
        </span>
      </a>

      <!-- Invisible on wide screens (the tab icons carry the bar's ornament now);
           on narrow screens it turns into the full-width flex break that bumps
           the tabs onto their own row below the brand. -->
      <span class="ar__sep" aria-hidden="true"></span>

      <nav class="ar__tabs" role="tablist">
        <button
          v-for="t in primaryTabs"
          :key="t.id"
          class="ar__tab"
          :class="{ 'is-active': tab === t.id }"
          role="tab"
          :aria-selected="tab === t.id"
          :aria-label="tabLabel(t)"
          @click="tab = t.id"
        >
          <span class="ar__tab-ic" aria-hidden="true" v-html="navIcon(t.id)"></span>
          {{ t.label }}
          <!-- Findings' open count — the same number the screen's headline
               states, in the findings' amber (red stays the bell's). Inline in
               the tab, not a corner bubble: a bar tab owns its text line, so
               the count reads as part of the label. Absent at zero — a quiet
               tab honestly means "nothing needs you". -->
          <span v-if="t.count" class="ar__tab-count" aria-hidden="true">{{ t.count }}</span>
          <!-- …and when there is nothing to DO but something to SEE: a page
               whose work is finished and waiting on a report, or one that just
               moved. Never both at once — a count outranks a dot, because work
               outranks news. -->
          <span v-else-if="t.dot" class="ar__tab-dot" :class="'is-' + t.dot" aria-hidden="true"></span>
        </button>
      </nav>

      <!-- The occasional screens. Folding them behind one control keeps the bar short on a
           narrow admin, and lets Visibility appear and disappear without the nav's width
           jumping. It carries the active underline when the screen you're on is inside it,
           so the bar always shows where you are.

           Deliberately a SIBLING of <nav>, not a child: .ar__tabs is an overflow-x scroller
           (so the tabs can scroll on a narrow admin) and an absolutely-positioned menu inside
           it would be clipped by that scroll box. .ar__review solves the same problem the
           same way. It also keeps role="tablist" honest — a menu button is not a tab. -->
      <div
        ref="moreWrap"
        class="ar__more"
        :class="{ 'is-open': moreOpen }"
        @mouseenter="onMoreEnter"
        @mouseleave="onMoreLeave"
      >
        <button
          ref="moreBtn"
          class="ar__tab ar__more-btn"
          :class="{ 'is-active': moreActive }"
          aria-haspopup="menu"
          :aria-expanded="moreOpen ? 'true' : 'false'"
          :aria-label="agentAccessUnseen
            ? `More screens — ${agentAccessUnseen} unread History ${agentAccessUnseen === 1 ? 'event' : 'events'}`
            : 'More screens'"
          @click="toggleMore"
        >
          <span class="ar__tab-ic" aria-hidden="true" v-html="navIcon('more')"></span>
          More
          <!-- A dot, not a number: the count lives on the item inside. All this has to do is
               tell someone there is something in here they haven't read — and it has to do it
               from whichever screen they happen to be on. -->
          <span v-if="agentAccessUnseen" class="ar__more-dot" aria-hidden="true"></span>
          <span class="ar__more-caret" aria-hidden="true">
            <svg viewBox="0 0 12 12" width="9" height="9" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round"><polyline points="2.5 4.5 6 8 9.5 4.5" /></svg>
          </span>
        </button>

        <!-- The trigger is a TAB; this is a MENU. Hence sentence-case sans labels rather
             than the bar's mono eyebrows: a destination has a name you read, not a metadata
             label you scan. The icon column is what a stacked row of tabs could never have. -->
        <div
          v-if="moreOpen"
          ref="moreMenu"
          class="ar__more-menu"
          role="menu"
          :style="{ left: moreShift + 'px' }"
          @keydown="onMoreNav"
        >
          <template v-for="t in moreMenu" :key="t.id">
            <div v-if="t.divided" class="ar__more-sep" role="separator"></div>
            <div v-if="t.group" class="ar__more-group" role="presentation">{{ t.group }}</div>
            <button
              class="ar__more-item"
              :class="{ 'is-active': isMoreCurrent(t), 'is-disabled': t.disabled }"
              role="menuitem"
              :disabled="t.disabled"
              :aria-disabled="t.disabled ? 'true' : null"
              :aria-current="isMoreCurrent(t) ? 'page' : null"
              @click="pickMore(t)"
            >
              <!-- A tab folded out of the bar keeps the mark it had there: the
                   menu's own 16px set doesn't cover the primaries, and a row
                   with a blank where every sibling has an icon reads as broken
                   rather than as a different kind of entry. -->
              <span
                v-if="!moreIcon(t.icon || t.id).length && navIcon(t.icon || t.id)"
                class="ar__more-icon ar__more-icon--nav"
                aria-hidden="true"
                v-html="navIcon(t.icon || t.id)"
              ></span>
              <svg v-else class="ar__more-icon" viewBox="0 0 16 16" width="15" height="15" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                <path v-for="(d, i) in moreIcon(t.icon || t.id)" :key="i" :d="d" />
              </svg>
              <!-- ⭐ The outbound mark on a BUTTON. The app's ↗ comes from
                   a[target="_blank"], which a <button> can never match, so these
                   name the promise themselves with .ar-newtab — the same escape
                   the findings row uses. Without it, two of these rows leave the
                   site with no warning at all. -->
              <span class="ar__more-item-label" :class="{ 'ar-newtab': t.ext }">{{ t.label }}</span>
              <!-- Unread agent-access events. A new application password is the one thing here
                   worth pulling someone's eye across the screen for. -->
              <span v-if="t.badge" class="ar__more-item-badge">{{ t.badge }}</span>
              <!-- Say why it's unreachable, rather than leaving a dead entry to puzzle over. -->
              <span v-if="t.disabled && t.note" class="ar__more-item-note">{{ t.note }}</span>
            </button>
          </template>
        </div>
      </div>

      <!-- The three controls reachable from every screen. Grouped in one element
           with its own gap, rather than left as bar siblings nudged together by
           negative margins: the bar's gap changes with the viewport, so those
           nudges only ever matched at the width they were measured on. -->
      <div class="ar__controls">
      <!-- The Ask box (12-06): search every screen, switch and finding; press /. -->
      <AskBox
        :screens="askScreens"
        :findings="(findings && findings.findings) || []"
        :readiness="readiness || []"
        @navigate="goTo"
      />
      <!-- The theme toggle opens the cluster: sun or moon, always showing
           where a click TAKES you (his call — dark shows the sun). The theme
           follows the device until clicked, and a choice holds only until the
           device itself flips again. A per-browser viewing preference, so it
           lives with the actions, not in Settings. -->
      <button
        type="button"
        class="ar__review-btn ar__theme-btn"
        :aria-label="themeTip"
        @click="cycleTheme"
      >
        <!-- In dark: the sun a click brings. -->
        <svg v-if="theme === 'dark'" viewBox="0 0 24 24" width="15" height="15" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
          <circle cx="12" cy="12" r="4.2" />
          <path d="M12 2.6v2.2M12 19.2v2.2M2.6 12h2.2M19.2 12h2.2M5.4 5.4l1.5 1.5M17.1 17.1l1.5 1.5M18.6 5.4l-1.5 1.5M6.9 17.1l-1.5 1.5" />
        </svg>
        <!-- In light: the moon a click brings. -->
        <svg v-else viewBox="0 0 24 24" width="15" height="15" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
          <path d="M20.6 13.4A8.4 8.4 0 1 1 10.6 3.4a6.8 6.8 0 0 0 10 10Z" />
        </svg>
      </button>
      <!-- Actions only — nothing here is ever "current". The findings screen
           left this cluster for the bar (his call): its count now rides the tab,
           beside More. Settings left it too, for More's meta group — a screen
           among actions wore a selected state its neighbours could never have.
           The writing assistant left for the block editor, where the writing is. -->
      <!-- `enabled` from BOOT settings, not the fetched activity payload: the
           fetched flag arrives a beat after first paint and popped the bell in
           late — a layout shift for a control that is always present when
           logging is on. The count still rides the payload, and a corner
           bubble appearing out of flow shifts nothing. -->
      <ReviewMenu
        :threats="(activity && activity.threats) || {}"
        :enabled="!!settings.enable_activity"
        :seed="Number(boot.reviewCount) || 0"
        :store-ips="!!settings.store_flagged_ips"
        :blocking="blockingNow"
        :allowing="allowingNow"
        :dismissing="dismissingNow"
        :reverifying="reverifyingNow"
        :reverify-result="reverifyResult"
        :live="live"
        :live-interval="15"
        @block="blockAgent"
        @allow="allowAgent"
        @dismiss="dismissAgent"
        @reverify="reverifyBot"
        @set-live="setLive"
        @navigate="goTo"
        @flash="flash"
        @manage="openClientManager"
      />
      <!-- No gear here any more (his call): Settings is a SCREEN, and it
           lives with the other screens in More. This row is actions only —
           nothing in it is ever "current". -->
      </div>
    </header>

    <div class="ar__pagehead">
      <div class="ar__pagehead-text">
        <h1 class="ar__pagehead-title">
          {{ pageMeta.title }}
          <!-- Whose numbers these are. Only on the screens that count ONE
               audience: a screen holding both (Visibility carries citation
               checks AND classic search) gets no badge, because a half-true
               label is worse than none. -->
          <span
            v-if="pageMeta.audience"
            class="ar__pagehead-aud"
            :class="`is-${pageMeta.audience}`"
          >{{ pageMeta.audience === 'people' ? 'Humans' : 'Machines' }}</span>
        </h1>
        <p v-if="pageMeta.description" class="ar__pagehead-desc">{{ pageMeta.description }}</p>
      </div>
      <!-- A slot a panel can teleport its own tools into (the About search lives
           here) — inside the sticky header, so they never scroll away. NOT a
           home for per-screen refresh cranks: the dashboard briefly grew one
           here and it was the Endpoint Activity card's Refresh, twice. -->
      <div id="ar-pagehead-tools" class="ar__pagehead-tools"></div>
    </div>
    </div>

    <Teleport to="body">
      <transition-group tag="div" name="ar-toast" class="ar-toasts" aria-live="polite">
        <div v-for="n in notices" :key="n.id" class="ar-toast" :class="`is-${n.type}`" role="status">
          <span class="ar-toast__bar" aria-hidden="true"></span>
          <div class="ar-toast__body">
            <strong class="ar-toast__title">{{ titleFor(n.type) }}</strong>
            <span v-if="n.text" class="ar-toast__msg">{{ n.text }}</span>
          </div>
        </div>
      </transition-group>
    </Teleport>

    <!-- One app-wide styled confirmation prompt (replaces window.confirm). -->
    <ConfirmDialog />

    <!-- Always mounted (v-show inside), so a composed preview survives Esc/close. -->
    <!-- The types come from the same boot payload the launcher reads, so the
         chooser and the picker's filter can only ever offer what the owner has
         made agent-visible. -->

    <OnboardingWizard
      :open="showWizard"
      :settings="settings"
      :seo="seo"
      :entity-types="entityTypes"
      :post-types="postTypes"
      :saving="onboarding"
      :returning="onboarded && !firstRunWizard"
      :celebrate="wizardCelebrate"
      :links="{ llms: endpoints.llms || '', discovery: (discovery.endpoints || {}).discovery || '' }"
      :score="aeo"
      :ask-ai="boot.askAi || { assistants: [], public: true }"
      :api="api"
      :blog-public="blogPublicOk"
      :suggest="boot.suggest || {}"
      @finish="finishWizard"
      @skip="skipWizard"
      @done="closeWizard"
      @revisit="wizardCelebrate = false"
      @navigate="(t) => { closeWizard(); goTo(t); }"
    />

    <main class="ar__body is-railed">
      <div class="ar__main">
        <!-- A family's screens as in-page tabs — the same bar Settings uses,
             so the two read alike (his call 12-06). -->
        <div v-if="familyNav" class="ar-tabpanel ar-tabpanel--family">
          <nav class="ar-tabpanel__tabs ar-tabpanel__tabs--scroll" :aria-label="familyNav.label">
            <button
              v-for="t in familyNav.screens"
              :key="t.key || t.id"
              type="button"
              class="ar-subnav__item"
              :class="{ 'is-active': isFamilyTab(t) }"
              :aria-current="isFamilyTab(t) ? 'page' : null"
              @click="openFamilyTab(t)"
            ><span class="ar-subnav__icon" aria-hidden="true" v-html="familyIcon(t.icon || t.id)"></span>{{ t.label }}<span v-if="t.badge" class="ar__family-badge">{{ t.badge }}</span></button>
          </nav>
          <p class="ar-tabpanel__caption">{{ familyCaption }}</p>
        </div>
        <!-- AI Access → Connections: the AI Apps cards, owned by SettingsForm
             (its settings and autosave) and shown here through Teleport. -->
        <div v-show="tab === 'connections'" id="ar-connections-host" class="ar-connections"></div>
        <SettingsForm
          v-show="tab === 'settings'"
          :connections-active="tab === 'connections'"
          ref="settingsForm"
          :active="tab === 'settings'"
          :busy="savingSettings"
          :api="api"
          v-model:settings="settings"
          :entity-types="entityTypes"
          :retention-choices="retentionChoices"
          :max-rows-choices="maxRowsChoices"
          :post-types="postTypes"
          :categories="categories"
          :known-trainers="knownTrainers"
          :known-scanners="knownScanners"
          :known-allowed="knownAllowed"
          :verifier-builtins="verifierBuiltins"
          :social-image-url="boot.socialDefaultImageUrl || ''"
          :seo="seo"
          :plugins-url="pluginsUrl"
          :indexnow-key-url="boot.indexnowKeyUrl || ''"
          :admin-email="boot.adminEmail || ''"
          :default-allowed="defaultAllowed"
          :webmcp-tools="webmcpTools"
          :mcp-server="mcpServer"
          :debug="debug"
          :endpoints="endpoints"
          :rest-namespaces-detected="restNamespacesDetected"
          :profile-dirty="profileDirty"
          :profile-saving="profileSaving"
          :profile-saved="profileSaved"
          :services-dirty="servicesDirty"
          :services-saving="servicesSaving"
          :services-saved="servicesSaved"
          :projects-dirty="projectsDirty"
          :projects-saving="projectsSaving"
          :projects-saved="projectsSaved"
          :resetting="resetting"
          :defaults="defaults"
          :llms-full-estimate="llmsFullEstimate"
          @save-profile="saveProfile"
          @save-services="saveServices"
          @save-projects="saveProjects"
          @reset="resetSettings"
          @reopen-wizard="reopenWizard"
          @clients-changed="syncBlockSettings"
          @flash="flash"
          @navigate="goTo"
        />
        <ReadinessPanel
          ref="readinessPanel"
          v-show="tab === 'readiness'"
          :checks="readiness"
          :optimize="optimizeWork"
          :optimize-ignored="optimizeIgnored"
          :optimize-graded="(aeo && aeo.graded) || 0"
          :optimize-flagged="(aeo && aeo.flagged) || 0"
          :optimize-unanswered="(aeo && aeo.unanswered) || 0"
          :cron="(aeo && aeo.cron) || null"
          :optimize-grading="(aeo && aeo.grading) || 0"
          :optimize-rechecking="(aeo && aeo.rechecking) || 0"
          :optimize-scope="(aeo && aeo.scope) || null"
          :refreshing="refreshingReadiness"
          :live-config="liveConfig"
          :is-local="isLocal"
          :search-pointer="searchOppsPtr"
          :api="api"
          @refresh="refreshReadiness"
          @navigate="goTo"
          @flash="flash"
          @score-updated="(s) => { aeo = s; silentRefreshFindings(); }"
        />
        <DiscoveryHub
          ref="discoveryHub"
          v-show="tab === 'discovery'"
          :data="discovery"
          :refreshing="refreshingDiscovery"
          @refresh="refreshDiscovery"
          @navigate="goTo"
          :settings="settings"
          />
        <!-- Findings: the front door. Every open finding, already merged and ranked
             by the server, so the first screen answers the only question anyone
             arrives with. Everything else on this page stays exactly as it is. -->
        <TodayPanel
          v-show="tab === 'findings'"
          :findings="findings"
          :score="aeo"
          :busy="refreshingFindings"
          @navigate="goTo"
          @refresh="refreshFindings"
          @seen="dismissResolved"
        />
        <!-- Today's second half: the same screen, a different question. Site-wide
             findings above; the per-item worklist here. Deliberately NOT its own
             tab — one place to look is the entire point. -->
        <ContentWorklist
          :api="api"
          :pick="workPick"
          :issue="workIssue"
          v-show="tab === 'findings'"
          :data="worklist"
          :preview="worklistPreview"
          :loaded="worklistLoaded"
          :stale="worklistStale"
          :busy="refreshingWorklist"
          :setting-aside="settingAside"
          :check-types="checkTypes"
          @load="loadWorklist"
          @clear-issue="() => { workIssue = null; loadWorklist({ filter: 'fixable', page: 1, issue: '' }); }"
          @set-aside="setAsideItem"
          :dismissing-search="dismissingSearch"
          @dismiss-search="dismissSearchFromWorklist"
          @navigate="goTo"
          @open-scope="scopeOpen = true"
        />
        <WhatsNew
          v-if="whatsNewOpen"
          mode="panel"
          :data="whatsNew"
          :api="api"
          @close="whatsNewOpen = false"
        />
        <SupportDialog
          v-if="supportMode"
          :data="support"
          @close="supportMode = ''"
        />
        <CheckScopePanel
          v-if="scopeOpen"
          :types="checkTypes"
          :busy="scopeSaving"
          @close="scopeOpen = false"
          @save="saveCheckScope"
        />
        <!-- Once-per-release highlights, dashboard only — never a site-wide notice.
             ⭐ FIRST OF THE THREE CARDS (his call, 2026-08-17). It is the only one
             that is PERISHABLE: it wears "just updated", it is about a change that
             happened moments ago, and dismissing it stores the version so it never
             comes back. "Worth a Look Next" below names the same three rooms today
             as it did last month, and stays until dismissed. A card that matters
             only right now outranks a card that matters equally on any day.
             ⛔ No fresh-install conflict to weigh: whats_new() is gated on
             `agentimus_onboarded`, so a new site gets the wizard, never release
             notes ({@see \Agentimus\Admin::whats_new()}). -->
        <WhatsNew
          v-if="whatsNew.show && tab === 'dashboard'"
          :data="whatsNew"
          :api="api"
          @open-panel="whatsNewOpen = true"
          @dismiss="whatsNew.show = false"
        />
        <!-- The post-setup map: the rooms a new owner would otherwise never
             find, in priority order. The owner chooses — nothing navigates
             without their click. Dismiss is for good. -->
        <section v-if="nextSteps && tab === 'dashboard'" class="ar-card ar-next" aria-label="Worth a look next">
          <div class="ar-next__head">
            <div>
              <h2 class="ar-next__title">Worth a Look Next</h2>
              <p class="ar-next__sub">Setup is done. These three rooms are where Agentimus earns its keep — in priority order.</p>
            </div>
            <button type="button" class="ar-linkbtn ar-linkbtn--act" @click="dismissNextSteps">Got It — Hide This</button>
          </div>
          <ol class="ar-next__list">
            <li>
              <span class="ar-next__n" aria-hidden="true">1</span>
              <div class="ar-next__body">
                <strong>Visibility</strong>
                <p>How search treated your pages, what the engines’ indexes hold, and which AI assistants cite you. Connect Bing Webmaster there and the crawl and index numbers come straight from the source.</p>
              </div>
              <button type="button" class="ar-btn ar-btn--ghost ar-btn--small" @click="goTo('visibility')">Open Visibility</button>
            </li>
            <li>
              <span class="ar-next__n" aria-hidden="true">2</span>
              <div class="ar-next__body">
                <strong>Cloudflare</strong>
                <p>If Cloudflare fronts your site, connect it under Settings → Reports &amp; Data — you’ll see which AI crawlers get served, cached, or turned away before your site ever sees them.</p>
              </div>
              <button type="button" class="ar-btn ar-btn--ghost ar-btn--small" @click="goTo({ tab: 'settings', anchor: 'ar-sec-cloudflare' })">Open Reports &amp; Data</button>
            </li>
            <li>
              <span class="ar-next__n" aria-hidden="true">3</span>
              <div class="ar-next__body">
                <strong>Connect an assistant</strong>
                <p>Approve ChatGPT or Claude to work your site over MCP — the connection standard AI assistants use. They can check pages and draft content, with every action recorded in AI Access → History.</p>
              </div>
              <button type="button" class="ar-btn ar-btn--ghost ar-btn--small" @click="goTo({ tab: 'settings', anchor: 'ar-sec-mcp' })">Open MCP Settings</button>
            </li>
          </ol>
        </section>
        <!-- The review ask — the server only sets show once the plugin has
             earned it; every answer dismisses (later for a month, the rest
             for good). -->
        <ReviewAsk
          v-if="reviewAsk.show && tab === 'dashboard'"
          :data="reviewAsk"
          :api="api"
          @dismiss="reviewAsk.show = false"
        />
        <!-- Coexist mode: one quiet line naming the division of labour, so the
             owner of a Yoast/SEOPress/... site never wonders about overlap.
             Informational, mode-driven, no dismissal — it goes away by itself
             when the mode changes. -->
        <!-- "Let Agentimus handle SEO" is on: the SEO plugin's copies are muted
             (SeoTakeover). Follows the switch as saved on this screen, not the
             page-load mode. -->
        <section
          v-if="seoView === 'takeover' && tab === 'dashboard'"
          class="ar-card ar-card--muted"
        >
          <p class="ar-card__lead" style="margin:0">
            <strong>Agentimus handles search SEO on this site</strong> — titles, descriptions, share
            cards, canonical links and structured data. {{ seo.plugin.label }} keeps running for
            everything else, including its sitemap, with its copies of those tags switched off.
          </p>
        </section>
        <section
          v-if="seoView === 'coexist' && tab === 'dashboard'"
          class="ar-card ar-card--muted"
        >
          <p class="ar-card__lead" style="margin:0">
            <strong>{{ seo.plugin ? seo.plugin.label : 'Your SEO plugin' }}</strong> handles search
            SEO on this site — titles, social cards, canonicals, schema. Agentimus stands aside
            there and adds the AI-facing layer it doesn’t: the page guide and plain-text pages
            assistants read, the log of AI requests and identity checks, and your AI-usage signals.
          </p>
        </section>
        <!-- What the site exposes — the first thing on the page, because the
             page's own subtitle asks "what you expose" before "who is reading
             it". Lives here rather than inside ActivityPanel so it can sit
             above the audience card instead of under it. -->
        <SurfaceTiles
          v-show="tab === 'dashboard'"
          :summary="dashSummary"
          @navigate="goTo"
        />
        <!-- What happened TODAY — first of the full-width cards, under the
             tiles. His call 2026-08-30: it used to sit above the tiles, but the
             tile row is a different shape, and splitting the cards with it cut
             the group in two — the small row leads, then every card runs
             consecutively. The cards below say what the site IS — a standing
             description that reads the same all week — and this is the one
             line about the day you are actually in. Only the live numbers
             appear here; anything that cannot honestly mean "today" lives on
             the Report screen, where each block dates itself. -->
        <TodayLine
          v-show="tab === 'dashboard'"
          :api="api"
          :active="tab === 'dashboard'"
          :live="live"
          :tick="liveTick"
          @navigate="goTo"
        />
        <!-- What the site RUNS — the systems roll-up, between "what you expose"
             (the tiles above) and "who is reading it" (the audience below):
             the standing of each subsystem is the second half of the expose
             story. Rides the same activity poll as the audience card; the
             findings/worklist numbers are the boot payload's own, so this card
             and the nav tab can never disagree. -->
        <SiteSystems
          v-show="tab === 'dashboard'"
          :data="activity && activity.systems"
          :loaded="activityLoaded && !!(activity && activity.systems)"
          :findings="findings && findings.counts"
          :worklist="worklistPreview"
          @navigate="goTo"
        />
        <!-- Who reached the site — people and machines, side by side. Sits ABOVE
             Endpoint Activity because it is the frame for everything below it:
             that card counts machines only, and until now nothing on the screen
             said so. Rides the activity payload, so it costs no extra request. -->
        <AudiencePanel
          v-show="tab === 'dashboard'"
          :data="activity && activity.audience"
          :loaded="activityLoaded && !!(activity && activity.audience)"
          @navigate="goTo"
        />
        <ActivityPanel
          v-show="tab === 'dashboard'"
          :data="activity"
          :summary="dashSummary"
          :loaded="activityLoaded"
          :refreshing="refreshingActivity"
          :live="live"
          :api="api"
          @refresh="refreshActivity"
          @clear="clearActivity"
          @navigate="goTo"
          @flash="flash"
        />
        <!-- Visitors. The `audience` block rides the activity payload the dashboard
             already polls, so opening this screen costs no extra request for the
             site totals it now opens with. -->
        <AiTrafficPanel
          v-if="settings.enable_activity"
          v-show="tab === 'visitors'"
          :api="api"
          :active="tab === 'visitors'"
          :log-unknown="!!settings.log_unknown_referrers"
          :preset="aiPreset"
          :audience="activity && activity.audience"
          @navigate="goTo"
          @flash="flash"
          @reload-audience="refreshActivity"
        />
        <!-- id: a finding about the edge sends the owner straight here, so the
             card carrying the evidence is what they land on. -->
        <div v-if="settings.enable_activity && edgeConflicts.length" id="ar-edge-pins" v-show="tab === 'log'" class="ar-edge-pins">
          <!-- A conflict card never leaves this page while the conflict is live —
               its findings row deep-links here, and only the edge changing (or the
               site's own policy changing) ends it. What the owner CAN do is fold
               it: the collapsed pin is a slim one-line row that keeps the level
               colour, the badge and the title, so the fact stays on the page at a
               size the owner chose (his call, 2026-08-29 — no Hide, no vanishing). -->
          <div v-for="c in edgeConflicts" :key="c.id" class="ar-edge-pin" :class="[`ar-edge-pin--${c.level}`, { 'ar-edge-pin--collapsed': c.collapsed }]">
            <!-- ONE head row in both states — a real disclosure: badge, title and
                 chevron are the toggle, no separate Collapse/Show controls. Every
                 piece keeps ONE seat across both states (his call): the external
                 link sits just before the chevron, the chevron holds the far right
                 edge — nothing jumps when the card folds or opens. -->
            <div class="ar-edge-pin__head">
              <button
                type="button"
                class="ar-edge-pin__row"
                :aria-expanded="c.collapsed ? 'false' : 'true'"
                @click="toggleEdgeConflict(c)"
              >
                <span class="ar-edge-pin__badge">{{ edgeBadge(c) }}</span>
                <span class="ar-edge-pin__rowtitle">{{ c.title }}</span>
              </button>
              <!-- ⛔ No "→" in this label: the external-link style already draws
                   the ↗, and two arrows on one link read as a stutter (his catch,
                   2026-08-29). The outbound glyph is the one that carries meaning. -->
              <a class="ar-linkbtn ar-edge-pin__headlink" :href="c.url" target="_blank" rel="noopener">Review in Cloudflare</a>
              <!-- The chevron toggles too, but the ROW button is the one control
                   assistive tech sees — this twin is pointer convenience only
                   (tabindex -1 + aria-hidden keep it out of the tab order and
                   the tree, so there is one toggle, not two). -->
              <button type="button" class="ar-edge-pin__chevbtn" tabindex="-1" aria-hidden="true" @click="toggleEdgeConflict(c)">
                <svg class="ar-edge-pin__chev" :class="{ 'is-open': !c.collapsed }" viewBox="0 0 16 16" width="12" height="12" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M4 6.2 8 10l4-3.8" /></svg>
              </button>
            </div>
            <template v-if="!c.collapsed">
              <p class="ar-edge-pin__body">{{ c.body }}</p>
              <!-- ⭐ WHEN IT STARTED. The body says "in the last 7 days", which is
                   the window it measured, not the age of the problem — and a
                   warning whose age is unknown reads as either brand new or
                   ancient. His catch: "I don't know since when these are there." -->
              <p v-if="c.sinceText" class="ar-edge-pin__since">{{ c.sinceText }}</p>
            </template>
          </div>
        </div>
        <PageInsight
          v-show="tab === 'page'"
          :api="api"
          :active="tab === 'page'"
          :post="insightPost"
          @navigate="goTo"
          @pick="setInsight"
        />
        <RequestLog
          v-if="settings.enable_activity"
          v-show="tab === 'log'"
          :api="api"
          :active="tab === 'log'"
          :preset="logPreset"
          @flash="flash"
          @navigate="goTo"
        />
        <EdgePanel
          v-if="settings.enable_activity"
          v-show="tab === 'log'"
          :api="api"
          :active="tab === 'log'"
          @conflicts="edgeConflicts = $event"
          @navigate="goTo"
        />
        <!-- No v-if: this screen is mounted on every site, however old. Its entire job is to
             say honestly what it can and cannot see here, and it cannot do that if it isn't
             there. `seen` clears the nav badge the moment the owner reads the feed. -->
        <AgentAccess
          v-show="tab === 'agent-access'"
          :api="api"
          :active="tab === 'agent-access'"
          :unread="agentAccessUnseen"
          @seen="agentAccessUnseen = 0"
          @flash="flash"
        />
        <!-- Always mounted, like agent-access: listed unconditionally, fetches on
             first reveal and re-reads on every return. -->
        <AbilitiesPanel
          v-show="tab === 'abilities'"
          :api="api"
          :active="tab === 'abilities'"
          :writes="savedWrites"
          @flash="flash"
        />
        <SkillsPanel
          v-show="tab === 'skills'"
          :api="api"
          :active="tab === 'skills'"
          @flash="flash"
        />
        <!-- Always mounted, like agent-access: the nav lists it unconditionally,
             so its hash always has somewhere to land. Fetches on first reveal
             and re-reads on every return (the freshness rule). -->
        <IntegrationsPanel
          v-show="tab === 'integrations'"
          v-model:view="intView"
          :api="api"
          :active="tab === 'integrations'"
          @flash="flash"
        />
        <!-- The ledger beside it: same always-mounted shape, same freshness rule. -->
        <AnnouncementsPanel
          v-show="tab === 'announcements'"
          :api="api"
          :active="tab === 'announcements'"
          @flash="flash"
        />
        <!-- Always mounted: the screen is a room whose tenants each carry
             their own key. The citations tenant is gated by its toggle
             (checks-on), the index and performance cards by their data-source
             connections — no key opens or closes the room itself. -->
        <!-- Always mounted so its hash always lands, like the screens above.
             Reads on every reveal — a report has to be current when it is
             looked at, not when it was first opened. -->
        <ReportPanel
          :api="api"
          :active="tab === 'report'"
          @navigate="goTo"
        />
        <VisibilityPanel
          v-show="tab === 'visibility'"
          ref="visibilityPanel"
          :api="api"
          :active="tab === 'visibility'"
          :checks-on="!!settings.enable_visibility"
          @flash="flash"
          @measured="refreshScore"
          @view-change="visView = $event"
          @navigate="goTo"
          @enable-checks="settings.enable_visibility = $event"
        />
        <BingPanel
          v-show="tab === 'visibility' && visView === 'aisearch'"
          :api="api"
          :active="tab === 'visibility' && visView === 'aisearch'"
          @navigate="goTo"
        />
        <!-- Google's index answered the only way Google allows: a stated
             watchlist, inspected daily — presence, where Bing's card above
             is volume. -->
        <GoogleIndexPanel
          v-show="tab === 'visibility' && visView === 'aisearch'"
          :api="api"
          :active="tab === 'visibility' && visView === 'aisearch'"
          @navigate="goTo"
        />
        <!-- Classic search's own half: what the engines sent, from the same
             snapshot Readiness carves its worklist out of. -->
        <SearchPerformance
          v-show="tab === 'visibility' && visView === 'performance'"
          :api="api"
          :active="tab === 'visibility' && visView === 'performance'"
          @navigate="goTo"
          @polled="refreshSearchOpps"
        />
        <!-- The worklist carved from that same report, directly below it —
             moved here from Readiness (1.36): how search went, then what to
             do about it, one view. It announces its state up so Readiness's
             pointer card can say what waits here without fetching anything. -->
        <SearchOpportunities
          ref="searchOpps"
          v-show="tab === 'visibility' && visView === 'performance'"
          :api="api"
          :active="tab === 'visibility' && visView === 'performance'"
          :optimize="optimizeWork"
          @flash="flash"
          @state="searchOppsPtr = $event"
        />
        <AboutPanel
          v-show="tab === 'about'"
          :active="tab === 'about'"
          :version="version"
          :protocol="protocol"
          :support="support"
          @navigate="goTo"
        />
      </div>

      <ScoreRail
        :aeo="aeo"
        :site-is-local="siteIsLocal"
        :ring-ready="ringReady"
        :endpoints="endpoints"
        :discovery-docs="discoveryDocs"
        :optimize-total="optimizeTotal"
        :optimize-actionable="optimizeActionable"
        :validation="validation"
        @navigate="goTo"
      />
    </main>

<!-- The rail (score card, endpoint links, registrations) lives in ScoreRail.vue,
         its rung/next-step hover bubble included. -->
  </div>
</template>
