/**
 * Thin REST helper. Uses the WordPress REST nonce; no extra dependency.
 */
/**
 * The base address plus a route. ⛔ With plain permalinks the base is
 * "…/index.php?rest_route=/agentimus/v1", so a route's own "?" must become
 * "&": a second "?" made WordPress answer "No route was found" for every
 * screen that filters (found 2026-11-25 on a fresh install's Request Log).
 */
export function joinUrl(base, path) {
  const p = String(path || '');
  const q = p.indexOf('?');
  if (q === -1 || base.indexOf('?') === -1) return `${base}${p}`;
  return `${base}${p.slice(0, q)}&${p.slice(q + 1)}`;
}

// One renewal at a time per boot object, shared by every api made from it:
// calls that fail together wait on the same fresh nonce.
const renewals = new WeakMap();

// The REST nonce is copied into the page once and dies after a day (or when
// the login cookie is renewed). WordPress hands a logged-in user a fresh one
// at admin-ajax.php?action=rest-nonce (core since 5.3); logged out, it answers
// "0". Resolves the new nonce, or '' when none could be had.
function renewNonce(boot) {
  if (renewals.has(boot)) return renewals.get(boot);
  const w = 'undefined' !== typeof window ? window : {};
  const ajax = boot.ajaxUrl || w.ajaxurl || '';
  const job = (async () => {
    if (!ajax) return '';
    try {
      const res = await fetch(`${ajax}${ajax.indexOf('?') === -1 ? '?' : '&'}action=rest-nonce`, { credentials: 'same-origin' });
      const text = res.ok ? (await res.text()).trim() : '';
      return /^[0-9a-f]{10}$/i.test(text) ? text : '';
    } catch (e) {
      return '';
    }
  })();
  renewals.set(boot, job);
  job.then((fresh) => {
    renewals.delete(boot);
    if (fresh) boot.nonce = fresh;
  });
  return job;
}

export function createApi(boot) {
  const base = (boot.restUrl || '').replace(/\/$/, '');
  // Read per call: a renewed nonce lands on `boot` and every api sees it.
  const headers = () => ({
    'Content-Type': 'application/json',
    'X-WP-Nonce': boot.nonce || '',
  });

  // ⛔⛔ Every failure says what happened in plain words, never the browser's.
  // 2026-10-22: another plugin's fatal error made every call answer 200 with
  // an EMPTY body, and the screen showed "Failed to execute 'json' on
  // 'Response': Unexpected end of JSON input". Each error carries:
  //   status    — the HTTP status (0 when nothing answered), so callers can
  //               react to CLASSES of failure (a 404 = the route is gone)
  //               without matching message text;
  //   kind      — 'network' | 'nonce' | 'http' | 'not_json';
  //   uncertain — a WRITE whose answer could not be read: the server may well
  //               have done it, so a caller must not roll the screen back as
  //               if it had refused.
  // A message is shown as text, so markup in it would print as tags.
  function stripTags(message) {
    return String(message).replace(/<[^>]*>/g, '').replace(/\s+/g, ' ').trim();
  }

  function fail(message, status, kind, uncertain = false) {
    const err = new Error(message);
    err.status = status;
    err.kind = kind;
    err.uncertain = uncertain;
    return err;
  }

  async function requestUrl(url, options = {}, renewed = false) {
    const write = !!options.method && 'GET' !== String(options.method).toUpperCase();
    let res;
    try {
      res = await fetch(url, {
        credentials: 'same-origin',
        headers: headers(),
        ...options,
      });
    } catch (e) {
      throw fail(
        write
          ? 'Couldn’t reach your site, so this change may not have been saved. Check your connection and try again.'
          : 'Couldn’t reach your site. Check your connection and try again.',
        0,
        'network',
        write,
      );
    }

    // Read once, parse once: a body can only be consumed one way.
    const text = await res.text();
    let body;
    let parsed = false;
    try {
      body = JSON.parse(text);
      parsed = true;
    } catch (e) {
      /* named below */
    }

    if (!res.ok) {
      if (parsed && body && 'rest_cookie_invalid_nonce' === body.code) {
        // Still logged in, only the page's nonce is old: renew it and try
        // once more. A nonce failure never ran the request, so a retry
        // cannot do a write twice.
        if (!renewed && (await renewNonce(boot))) return requestUrl(url, options, true);
        throw fail('Your sign-in on this page has expired. Reload the page (you may need to log in again).', res.status, 'nonce');
      }
      // A PHP fatal: WordPress answers 500 with its "critical error" page as
      // the message — HTML (found 2026-12-06, the screen printed the tags).
      // Say it plainly instead; the site's error log names the plugin.
      if (parsed && body && 'internal_server_error' === body.code) {
        throw fail(
          'Your site hit a PHP error while answering (HTTP ' + res.status + ') — often another plugin failing. '
            + 'Reload to try again. If it keeps happening, your site’s error log names the plugin.'
            + (write ? ' This change may not have been saved.' : ''),
          res.status,
          'http',
          write,
        );
      }
      if (parsed && body && body.message) {
        throw fail(stripTags(body.message), res.status, 'http');
      }
      // An HTML error page: a fatal error, a proxy, a firewall. Name the
      // status and the usual cause; nothing here was done on purpose.
      throw fail(
        `Your site returned an error (HTTP ${res.status}) — often another plugin failing. Reload to check what happened.`,
        res.status,
        'http',
        write,
      );
    }
    if (!parsed) {
      // A 2xx that isn't JSON: empty, or something printed into the reply.
      throw fail(
        'Your site answered, but not with anything Agentimus can read — usually another plugin or a PHP error printed into the reply.'
          + (write ? ' The change may or may not have been saved; reload to see what’s stored.' : ''),
        res.status,
        'not_json',
        write,
      );
    }
    return body;
  }

  const request = (path, options = {}) => requestUrl(joinUrl(base, path), options);
  return {
    saveSettings: (settings) =>
      request('/settings', { method: 'POST', body: JSON.stringify({ settings }) }),
    resetSettings: () => request('/settings/reset', { method: 'POST' }),
    // Set aside (ignored=true) or restore (false) a page from citability grading.
    // Returns the recomputed score so the worklist, set-aside list, and counts refresh.
    ignoreOptimize: (post, ignored) =>
      request('/optimize/ignore', { method: 'POST', body: JSON.stringify({ post, ignored }) }),
    // Set aside every page a content check flags — the full sampled set, not just
    // the rows the worklist happens to show. Same recomputed-score response.
    ignoreOptimizeIssue: (issue) =>
      request('/optimize/ignore-issue', { method: 'POST', body: JSON.stringify({ issue }) }),
    // Empty the set-aside list: every parked page returns to grading.
    restoreAllOptimize: () => request('/optimize/restore-all', { method: 'POST' }),
    // `payload` carries the skip-path `{ seed: true }` — the server then fills
    // empty identity fields from what the site already says about itself.
    completeOnboarding: (payload) =>
      request('/onboarding', { method: 'POST', body: JSON.stringify(payload || {}) }),
    getReadiness: () => request('/readiness'),
    // Today's list, re-read after the owner acts on something (a Block, an
    // Ignore, a settings save) so the front door catches up without a reload.
    getFindings: () => request('/findings'),
    // "Seen it." Retires the resolved notice early — it expires on its own
    // after a week, which is right for a win nobody read and a week too long
    // for one they have. Answers with the refreshed payload.
    markFindingsSeen: () => request('/findings/seen', { method: 'POST' }),
    // The per-item content worklist. Fetched on demand, never in the boot
    // payload: each row parses a page.
    // The list is ranked and paged on the server now: it covers every published
    // page, not the thirty one request could afford to read, so the tab and the
    // page number have to travel with the ask.
    // `issue` narrows the same list to one check's pages — the by-issue card's
    // "Show me all 60". Empty means the whole bucket.
    getWorklist: (filter = 'fixable', page = 1, issue = '', sort = '') =>
      request(
        `/worklist?filter=${encodeURIComponent(filter)}&page=${Number(page) || 1}`
          + (issue ? `&issue=${encodeURIComponent(issue)}` : '')
          + (sort ? `&sort=${encodeURIComponent(sort)}` : '')
      ),
    // One post's traffic in full — the opened Your Content row.
    getPostTraffic: (post) => request(`/post-traffic?post=${Number(post) || 0}`),
    // Page Insight: one page in full, and the picker that finds one.
    getPageInsight: (post, fresh = false) => request(`/page-insight?post=${Number(post) || 0}${fresh ? '&fresh=1' : ''}`),
    findPageInsight: (q = '', opts = {}) => {
      const args = new URLSearchParams({ q });
      ['sort', 'dir', 'type', 'has', 'page'].forEach((k) => {
        if (opts[k]) args.set(k, String(opts[k]));
      });
      return request(`/page-insight/find?${args.toString()}`);
    },
    // Pin a page for the nightly key-page check, or unpin it.
    setPageWatch: (post, on) => request('/page-insight/watch', { method: 'POST', body: JSON.stringify({ post: Number(post) || 0, on: !!on }) }),
    getWorklistRows: (ids) => request(`/worklist/rows?ids=${ids.map(Number).join(',')}`),
    // { id: modified } as the screen last saw it → rebuilt rows for whatever
    // has changed since, and nothing when nothing has.
    worklistChanged: (seen) => request('/worklist/changed', { method: 'POST', body: JSON.stringify({ seen }) }),
    getScore: () => request('/score'),
    // JSON-LD preview: the site graph (post omitted / 0) or a chosen post's graph.
    getSchemaPreview: (post = 0) => request(`/preview/schema?post=${encodeURIComponent(post || 0)}`),
    // Markdown preview: the .md twin of a page/post (per-page; site has none).
    getMarkdownPreview: (post = 0) => request(`/preview/markdown?post=${encodeURIComponent(post || 0)}`),
    // Preview targets grouped by post type. `type` + `offset` fetch one group's
    // next batch (the "Load more" button); omit them for the initial, all-types load.
    getSchemaTargets: (search = '', type = '', offset = 0) =>
      request(
        `/preview/targets?search=${encodeURIComponent(search || '')}`
        + `&type=${encodeURIComponent(type || '')}&offset=${Math.max(0, offset | 0)}`,
      ),
    getDiscoveryHub: () => request('/discovery/hub'),
    // MCP-server liveness for the settings card — authenticated, so no unauthenticated
    // probe of the auth-gated MCP endpoint (which logged a console 401). Returns { running }.
    getMcpStatus: () => request('/mcp-status'),
    // The connection token: status is metadata only; create returns the plaintext
    // exactly once (the server keeps a fingerprint), and delete disconnects every client.
    getMcpToken: () => request('/mcp-token'),
    createMcpToken: (scope) =>
      request('/mcp-token', { method: 'POST', body: JSON.stringify({ scope }) }),
    revokeMcpToken: () => request('/mcp-token', { method: 'DELETE' }),
    // Connected agents: one row per OAuth grant the owner approved on the
    // consent page. Revoking cuts off exactly one assistant.
    getOauthGrants: () => request('/oauth/grants'),
    revokeOauthGrant: (clientId) =>
      request('/oauth/grants', { method: 'DELETE', body: JSON.stringify({ clientId }) }),
    // Other plugins' abilities: every one with its switch, and turning some on or off.
    getAbilities: () => request('/abilities'),
    setAbilities: (names, on) =>
      request('/abilities', { method: 'PUT', body: JSON.stringify({ names, on }) }),
    // Saved skills: the owner's rules that every agent reads before a task.
    getSkills: () => request('/skills'),
    createSkill: (body) => request('/skills', { method: 'POST', body: JSON.stringify(body) }),
    updateSkill: (id, body) => request(`/skills/${id}`, { method: 'PUT', body: JSON.stringify(body) }),
    setSkillOn: (id, on) => request(`/skills/${id}`, { method: 'PUT', body: JSON.stringify({ on }) }),
    deleteSkill: (id) => request(`/skills/${id}`, { method: 'DELETE' }),
    // Change ONE connection's access (an approved assistant, or the shared token).
    changeConnectionAccess: (kind, clientId, access) =>
      request('/connection-access', { method: 'PUT', body: JSON.stringify({ kind, clientId, access }) }),
    // Pause or resume ONE connection (an approved assistant, or the shared token).
    changeConnectionPause: (kind, clientId, paused) =>
      request('/connection-pause', { method: 'PUT', body: JSON.stringify({ kind, clientId, paused }) }),
    getActivity: () => request('/activity'),
    getActivityDay: (date) => request(`/activity/day?date=${encodeURIComponent(date)}`),
    // The AI-traffic screen's own report: a day range (bounded by retention, not the
    // dashboard's 30-day window), optionally narrowed to one assistant and/or a path prefix.
    getAiTraffic: (params = {}) => request(`/activity/ai-traffic?${new URLSearchParams(params)}`),
    getAiTrafficFacets: () => request('/activity/ai-traffic/facets'),
    // What the people AI sent spent in the shop, over the same days.
    getAiSales: (params = {}) => request(`/activity/ai-sales?${new URLSearchParams(params)}`),
    // One day of AI-referral drill-down (source → page). Fetched on expand, never bundled
    // into the main /activity payload — a busy day holds far more pairings than are shown.
    getAiTrafficDay: (date, params = {}) =>
      request(`/activity/ai-day?${new URLSearchParams({ date, ...params })}`),
    // Filtered, keyset-paged request log. Empty filters are omitted rather than sent
    // blank — the server treats an absent param and an empty one alike, but a clean
    // query string keeps the request readable in the browser's network panel.
    getActivityLog: (params = {}) => {
      const qs = Object.entries(params)
        // ⛔ An empty ARRAY is as absent as an empty string — a multi-pick filter
        // with nothing ticked must not send `agent=`, which reads on the wire
        // like a filter for the empty string.
        .filter(([, v]) => (Array.isArray(v) ? v.length > 0 : v !== '' && v !== null && v !== undefined))
        .map(([k, v]) => `${encodeURIComponent(k)}=${encodeURIComponent(Array.isArray(v) ? v.join(',') : v)}`)
        .join('&');
      return request(`/activity/log${qs ? `?${qs}` : ''}`);
    },
    // The distinct clients / endpoints / networks seen in the retained window, so the
    // filters can be dropdowns rather than "type the crawler's exact name".
    getActivityLogFacets: () => request('/activity/log/facets'),
    clearActivity: () => request('/activity', { method: 'DELETE' }),
    blockAgent: (payload) =>
      request('/activity/block', { method: 'POST', body: JSON.stringify(payload) }),
    allowAgent: (payload) =>
      request('/activity/allow', { method: 'POST', body: JSON.stringify(payload) }),
    dismissAgent: (payload) =>
      request('/activity/dismiss', { method: 'POST', body: JSON.stringify(payload) }),
    // Admin "Re-check": run reverse-DNS live now on a flagged client's captured IP(s) ({ ua }).
    // Returns { status, verdict?, perIp?, message?, activity }.
    reverifyBot: (payload) =>
      request('/activity/reverify', { method: 'POST', body: JSON.stringify(payload) }),
    // "Check an IP" tool: engine-agnostic reverse-DNS identity of any address ({ ip }).
    // Returns { ip, host, engine, verdict, slow }.
    checkIp: (ip) =>
      request('/activity/check-ip', { method: 'POST', body: JSON.stringify({ ip }) }),
    // The Verified-bots add form: fetch a candidate IP-ranges URL server-side and
    // confirm it parses as a real range file before the entry is accepted.
    probeRanges: (url) =>
      request('/verifier/probe-ranges', { method: 'POST', body: JSON.stringify({ url }) }),
    // Dismiss the once-per-release "What's new" card.
    markWhatsNewSeen: () => request('/whatsnew-seen', { method: 'POST' }),
    markNextStepsSeen: () => request('/nextsteps-seen', { method: 'POST' }),
    // Answer the review ask: 'review' / 'done' close it for good, 'later' snoozes a month.
    reviewAck: (answer) => request('/review-ack', { method: 'POST', body: JSON.stringify({ answer }) }),

    // One weekly-digest email, right now, to the SAVED recipient — the settings
    // button's proof that the site can actually send mail.
    sendTestDigest: () => request('/digest/test', { method: 'POST' }),
    // The writing assistant. EVERY generating call carries the type, because the
    // type decides the shape the server writes in — an article gets an outline,
    // image slots and taxonomies; a page gets none of them and is told to stop
    // when it's done. A call that forgets to send it silently gets an article,
    // which is the failure worth designing against, so it rides in every
    // signature rather than being looked up somewhere central.
    // What the drawer can write RIGHT NOW. Re-read on open, because the boot
    // payload froze this at page load and a content type ticked in Settings
    // would not appear until a reload.
    assistantState: () => request('/assistant/state'),
    assistantOutline: (prompt, type) =>
      request('/assistant/outline', { method: 'POST', body: JSON.stringify({ prompt, type }) }),
    // …then one structured generation, optionally gated by that approved
    // outline as a contract (writes nothing either way)…
    assistantCompose: (prompt, outline, type) =>
      request('/assistant/compose', {
        method: 'POST',
        body: JSON.stringify(outline ? { prompt, outline, type } : { prompt, type }),
      }),
    // …or the staged pipeline: the CLIENT is the parallelism — it fires one
    // request per part (intro, each outline section, closing) plus one small
    // dressing call, all at once, and assembles them in outline order…
    assistantComposeSection: (prompt, outline, part, index = -1, type) =>
      request('/assistant/compose-section', {
        method: 'POST',
        body: JSON.stringify({ prompt, outline, part, index, type }),
      }),
    assistantComposeMeta: (prompt, outline, type) =>
      request('/assistant/compose-meta', { method: 'POST', body: JSON.stringify({ prompt, outline, type }) }),
    // …one image for one slot, on one explicit click (scene-describe → render →
    // media-library import)…
    assistantGenerateImage: (alt, title) =>
      request('/assistant/generate-image', { method: 'POST', body: JSON.stringify({ alt, title }) }),
    // …a targeted revision of the held draft ("add a section on caching")…
    assistantRefine: (draft, instruction, type) =>
      request('/assistant/refine', { method: 'POST', body: JSON.stringify({ draft, instruction, type }) }),
    // …and the explicit materialise step (drafts/pending only, never publish).
    assistantCreate: (payload) =>
      request('/assistant/create', { method: 'POST', body: JSON.stringify(payload) }),
    // The picker: search what the owner has already written, so a row can open
    // it in the block editor. Read-only — revising something that exists happens
    // there, through the editor's own Ask AI panel, not in the drawer. Filterable
    // by type; an empty filter means every agent-visible type.
    assistantPosts: (q, type) =>
      request(
        '/assistant/posts?q=' + encodeURIComponent(q || '') +
        (type ? '&type=' + encodeURIComponent(type) : '')
      ),
    // The full changelog for the in-admin dialog — parsed from the bundled readme,
    // no outbound call.
    getChangelog: () => request('/changelog'),
    // Short-lived token the readiness live checks carry (X-Agentimus-Selfcheck) so the
    // owner's own anonymous verification fetches stay out of the visit log.
    mintSelfcheckToken: () => request('/activity/selfcheck-token', { method: 'POST' }),
    // The client manager (Settings → AI access): every standing decision in one payload
    // — { blocked: [{token, at, known}], allowed: [...], ignored: [{key, label, at, hits}] }.
    // The two mutators return the same refreshed payload.
    getClients: () => request('/activity/clients'),
    undismissClient: (key) =>
      request('/activity/undismiss', { method: 'POST', body: JSON.stringify({ key }) }),
    removeClientToken: (token, list) =>
      request('/activity/client-remove', { method: 'POST', body: JSON.stringify({ token, list }) }),

    // Integrations: one status read (service configs sans credentials, event
    // catalog, provider presence), and one action door — { service?: webhook |
    // telegram, action: connect | save | disconnect | regenerate }; no service
    // named means the webhook. Its connect and regenerate answer with `secret`
    // exactly once; no other response ever carries a credential (Telegram's
    // token is pasted in and never echoed back).
    getIntegrations: () => request('/integrations'),
    actIntegrations: (payload) =>
      request('/integrations', { method: 'POST', body: JSON.stringify(payload) }),

    // Announcements: one paged read of the ledger (promises first), and one
    // action door — { action: cancel | retry | remove, id, page } — that
    // answers with the same page re-read.
    getAnnouncements: (page = 1) => request(`/announcements?page=${page}`),
    actAnnouncements: (payload) =>
      request('/announcements', { method: 'POST', body: JSON.stringify(payload) }),

    // Agent access: who authenticated to, and acted on, the machine surface. The payload
    // carries its own coverage verdict (see AgentAccess\Events::ability_coverage) because
    // what this screen can HONESTLY see differs per site — an empty feed is not the same
    // fact as "we cannot see anything here", and the UI must never conflate them.
    // Cursor walk, same shape as the request log: `before` is the opaque "last_at~id" cursor of the
    // last row on the page you're leaving. Page numbers would be a lie on a log that grows under you.
    getAgentAccess: (offset = 0) => request(`/agent-access${offset ? `?offset=${encodeURIComponent(offset)}` : ''}`),
    markAgentAccessSeen: () => request('/agent-access/seen', { method: 'POST' }),
    clearAgentAccess: () => request('/agent-access', { method: 'DELETE' }),

    // The signed-in user's existing application passwords (names and metadata
    // only — core never returns the secrets). Powers the duplicate-name guard.
    listAppPasswords: (endpoint) => requestUrl(endpoint),
    // Mint an application password for the signed-in user via core's own
    // endpoint (absolute URL — it lives in wp/v2, not our namespace; the same
    // wp_rest nonce authenticates it). Core returns the plaintext `password`
    // exactly once, in this response — it is never retrievable again.
    createAppPassword: (endpoint, name) =>
      requestUrl(endpoint, { method: 'POST', body: JSON.stringify({ name }) }),

    // Cloudflare edge data source. The token goes IN through connect and never
    // comes back in any response; status/summary report metadata and numbers only.
    getCloudflareStatus: () => request('/cloudflare'),
    getEdgeBlocks: () => request('/cloudflare/edge-block'),
    addEdgeBlock: (token, force = false) =>
      request('/cloudflare/edge-block', { method: 'POST', body: JSON.stringify({ token, force }) }),
    addEdgeBlocks: (tokens) =>
      request('/cloudflare/edge-block/bulk', { method: 'POST', body: JSON.stringify({ tokens }) }),
    connectCloudflare: (token) =>
      request('/cloudflare', { method: 'POST', body: JSON.stringify({ token }) }),
    disconnectCloudflare: () => request('/cloudflare', { method: 'DELETE' }),
    getCloudflareSummary: (days = 7) => request(`/cloudflare/summary?days=${Math.max(1, days | 0)}`),
    // Fetch now: one inline poll, then the fresh summary in the same response.
    refreshCloudflareSummary: (days = 7) =>
      request(`/cloudflare/refresh?days=${Math.max(1, days | 0)}`, { method: 'POST' }),
    // Purge everything Cloudflare holds for the zone — needs the token to
    // carry the optional Cache Purge permission; a refusal comes back in words.
    purgeCloudflareCache: () => request('/cloudflare/purge', { method: 'POST' }),
    // Hide one conflict pin; it returns only if the conflict ends and recurs.
    dismissCloudflareConflict: (id) =>
      request('/cloudflare/dismiss', { method: 'POST', body: JSON.stringify({ id }) }),
    // Bring a hidden pin back — managed from Settings → Data sources.
    undismissCloudflareConflict: (id) =>
      request(`/cloudflare/dismiss?id=${encodeURIComponent(id)}`, { method: 'DELETE' }),

    // Bing search data source.
    getBingStatus: () => request('/bing'),
    saveBingCode: (code) => request('/bing/code', { method: 'POST', body: JSON.stringify({ code }) }),
    connectBing: (key) => request('/bing', { method: 'POST', body: JSON.stringify({ key }) }),
    disconnectBing: () => request('/bing', { method: 'DELETE' }),
    getGoogleStatus: () => request('/google'),
    connectGoogle: (keyJson) => request('/google', { method: 'POST', body: JSON.stringify({ key_json: keyJson }) }),
    disconnectGoogle: () => request('/google', { method: 'DELETE' }),
    // GA4 is its own grant on the same key: connecting it says nothing about
    // Search Console, and turning it off leaves Search Console untouched.
    connectGoogleAnalytics: (property) => request('/google/analytics', { method: 'POST', body: JSON.stringify({ property }) }),
    disconnectGoogleAnalytics: () => request('/google/analytics', { method: 'DELETE' }),
    refreshGoogleAnalytics: () => request('/google/analytics/refresh', { method: 'POST' }),
    getSearchOpportunities: (source) => request('/search/opportunities' + (source ? `?source=${encodeURIComponent(source)}` : '')),
    getSearchPerformance: (source) => request('/search/performance' + (source ? `?source=${encodeURIComponent(source)}` : '')),
    // Set aside (ignored=true) or restore (false) a page from the SEARCH worklist —
    // its own list, separate from the citability one. `ident` is { post: id } for
    // mapped pages or { url } for pages with no post behind them (the homepage on
    // some sites, an archive). Returns the refreshed report.
    ignoreSearch: (ident, ignored) =>
      request('/search/ignore', { method: 'POST', body: JSON.stringify({ ...ident, ignored }) }),
    // Set aside (dismissed=true) or restore (false) a SEARCH — the string, not a
    // page. The other three ledgers all excuse a page from a kind of work; this
    // excuses a question from being asked of any page, for when the reported
    // search is the problem and setting aside the page it landed on would
    // silence good writing. Returns the refreshed report.
    dismissSearch: (query, dismissed) =>
      request('/search/dismiss', { method: 'POST', body: JSON.stringify({ query, dismissed }) }),
    // Keep a GROUP of pages apart on purpose (apart=true) or undo it (false): a
    // split search between exactly these pages stops being a finding. `urls`
    // are the pages' addresses. Returns the refreshed report.
    keepApart: (urls, apart) =>
      request('/search/apart', { method: 'POST', body: JSON.stringify({ urls, apart }) }),
    getBingSummary: (days = 30) => request(`/bing/summary?days=${Math.max(1, days | 0)}`),
    // Ask Bing about ONE page, live — the Bing twin of Google's per-URL Re-check.
    checkBingUrl: (url) => request('/bing/url-check', { method: 'POST', body: JSON.stringify({ url }) }),
    // Refresh: one inline poll, then the fresh summary in the same response.
    refreshBingSummary: (days = 30) =>
      request(`/bing/refresh?days=${Math.max(1, days | 0)}`, { method: 'POST' }),
    // Ask Search Console again, now. The performance numbers are then re-read
    // through getSearchPerformance — this only makes them fresh first.
    refreshGoogleSearch: () => request('/google/refresh', { method: 'POST' }),
    // The Google index watch: stored answers, and an inline "Check now" sweep.
    getGoogleIndex: () => request('/google/index'),
    refreshGoogleIndex: () => request('/google/index', { method: 'POST' }),
    // Stop the run. The queue lives on the server, so the stop has to as well:
    // a cancel that only ended this tab's loop left the continuation event to
    // finish the run anyway.
    cancelGoogleIndex: () => request('/google/index/cancel', { method: 'POST' }),
    lookupGoogleIndex: (url) => request(`/google/index/lookup?url=${encodeURIComponent(url)}`),
    googleIndexProblems: (state, page) => request(`/google/index/problems?state=${encodeURIComponent(state)}&page=${Math.max(1, Number(page) || 1)}`),
    // ONE live inspection, on an explicit click — spends one of the day's 2,000.
    // Answers with the fresh row AND the whole refreshed view, because a single
    // verdict moves the site counts and can empty a problem group.
    checkGoogleIndexUrl: (url) =>
      request('/google/index/check', { method: 'POST', body: JSON.stringify({ url }) }),
    // Remembers that the owner opened a row in Search Console. Writes nothing to
    // Google and asks it nothing — Google keeps no memory of "indexing
    // requested", so our record of the click is the only honest one there is.
    markGoogleIndexOpened: (url) =>
      request('/google/index/opened', { method: 'POST', body: JSON.stringify({ url }) }),

    // Citation checks (the Visibility screen's Citations tenant).
    getVisibilityConfig: () => request('/visibility/config'),
    saveVisibilityConfig: (config) =>
      request('/visibility/config', { method: 'POST', body: JSON.stringify(config) }),
    // The Report screen — one window's worth of what AI did here, from the same
    // producers the weekly email reads.
    // Called with no dates for "today" — the server owns which day that is,
    // because the rows are counted in the site's days and the browser's clock may not be.
    // `live: true` asks for the slice that can change minute to minute — reads,
    // visits, impostors, assistant actions — and skips the score, search and
    // citation work behind the rest. Same collector, same window: it is what the
    // dashboard's Today line polls, so it can never drift from the full screen.
    getReport: ({ from, to, live } = {}) => {
      const params = [];
      if (from && to) params.push(`from=${encodeURIComponent(from)}`, `to=${encodeURIComponent(to)}`);
      if (live) params.push('live=1');
      return request(params.length ? `/report?${params.join('&')}` : '/report');
    },
    getVisibilityDashboard: () => request('/visibility/dashboard'),
    // One stored check in full — asked for only when someone opens it, so the
    // dashboard read stays a summary.
    getVisibilityAnswer: (id) => request(`/visibility/answer/${encodeURIComponent(id)}`),
    runVisibility: () => request('/visibility/run', { method: 'POST' }),
    testVisibilityKey: (payload) =>
      request('/visibility/test', { method: 'POST', body: JSON.stringify(payload) }),
    revealVisibilityKey: (payload) =>
      request('/visibility/reveal-key', { method: 'POST', body: JSON.stringify(payload) }),
    clearVisibilityData: () => request('/visibility/clear', { method: 'POST' }),
    suggestVisibility: (payload) =>
      request('/visibility/suggest', { method: 'POST', body: JSON.stringify(payload) }),
    suggestVisibilityAi: (payload) =>
      request('/visibility/suggest-ai', { method: 'POST', body: JSON.stringify(payload) }),
  };
}
