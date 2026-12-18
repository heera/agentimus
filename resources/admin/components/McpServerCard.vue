<script>
/**
 * The MCP server card — the experimental Model Context Protocol endpoint: the
 * master on/off toggle, the connection token (mint, rotate, revoke), the
 * connected-agents list (OAuth grants), the per-client setup helper (snippet,
 * deeplinks, connection test), and the live status probe. Lifted whole out of
 * SettingsForm — it is one interconnected unit (the client picker drives the
 * snippet drives the copy actions; the password drives the test; the token
 * drives the connections), so it owns all of its own MCP and OAuth-grant state.
 *
 * It two-way-binds the shared access settings (one choice over them: js/agentLevel.js)
 * through the `settings` prop, and watches `busy` — a save finishing is
 * the moment the toggle actually takes effect, so it re-reads the saved state
 * and re-probes then. `active` mirrors the panel being shown (reveal plus
 * window-focus re-fetch of the token's live metadata). No emits: errors inline.
 */
import { confirm } from '../js/confirm.js';
import { formatDate, formatTime } from '../js/wpDate.js';
import { copyText } from '../js/clipboard.js';
import { bindDocEsc } from '../js/docEsc.js';
import { connectionAccessLabel } from '../js/connectionAccess.js';
import { judgeInitialize } from '../js/mcpTest.js';
import { LEVELS, levelOf, chooseLevel, customNote, publishWarning } from '../js/agentLevel.js';
import { recipeFor } from '../js/connectWizard.js';
import AppLink from './AppLink.vue';
import ConnectWizard from './ConnectWizard.vue';
import SelectMenu from './SelectMenu.vue';

export default {
  name: 'McpServerCard',
  components: { AppLink, ConnectWizard, SelectMenu },
  props: {
    settings: { type: Object, required: true },
    mcpServer: { type: Object, default: () => ({}) },
    api: { type: Object, default: null },
    active: { type: Boolean, default: false },
    busy: { type: Boolean, default: false },
  },
  data() {
    return {
      mcpCopied: false,
      // The full rule behind each Extras/Limits row's ⓘ; the row itself shows one short line.
      extraWhy: {
        publish: 'Publish and schedule posts, with nobody checking them when they go live. The signed-in user still needs permission to publish.',
        settings: 'Only this plugin’s settings: what this site publishes for AI, your public identity, and adding citation products and questions. Never WordPress’s own settings, or connections, keys, this choice, blocking, logs or email, and it can’t remove a product or question. Every change appears in History.',
        maintenance: 'Fetch fresh numbers from Cloudflare, Bing and Google, 4 times an hour per source for each connection. Never a Google index sweep. Empty your whole Cloudflare cache, twice an hour across all assistants; your site may be slower until it rebuilds.',
        limit: 'For each connected assistant, the shared token and each application password. Over it, the assistant is told to wait until the next minute. Useful when a busy assistant slows your site.',
      },
      // The connection token (the primary connect path). `mcpTokenPlain` holds the
      // plaintext for THIS page life only — the server keeps a fingerprint and can
      // never show it again, so a reload legitimately loses it.
      mcpToken: null,
      mcpTokenPlain: '',
      mcpTokenScope: 'read',
      mcpTokenBusy: false,
      mcpTokenError: '',
      mcpTokenCopied: false,
      // Connected agents — the OAuth grants the owner approved on the consent
      // page. Each carries its own scope and its own revoke.
      oauthGrants: [],
      oauthBusy: '',
      oauthError: '',
      // The row whose Pause or Resume is saving, by id.
      pauseBusy: '',
      // Change access: the boxes the site offers (from /oauth/grants) and the
      // connection being edited, as { kind, id, name, preset, boxes }.
      accessChoices: [],
      // What every connection may read (/oauth/grants `reads`), for "See what this allows".
      accessReads: [],
      allowsOpen: false,
      // Which level's list the dialog shows: the row whose link was pressed.
      allowsLevel: 'write',
      accessEdit: null,
      accessBusy: false,
      accessError: '',
      // The live last-call fact from /mcp-status; overrides the page-load copy.
      mcpLiveLastCall: null,
      // The connect wizard (ConnectWizard.vue), opened from Connected assistants.
      connectOpen: false,
      // Which assistant's setup steps the help fold is showing.
      mcpSetupPick: 'claude',
      mcpRecipeCopied: false,
      mcpCardCopied: '',
      // The MCP connect helper. The pasted/minted application password lives ONLY
      // in this component's state — never saved, never sent anywhere except into
      // the config text the user copies. Navigating away forgets it.
      mcpClient: 'claude-desktop',
      mcpKeyName: 'Claude Desktop', // follows the picker until the user edits it
      mcpKeyNameTouched: false,
      mcpPassword: '',
      mcpKeyCreating: false,
      mcpKeyError: '',
      mcpKeyWarn: '', // the duplicate-name case — a warning with a way out, not a failure
      mcpKeyWarnOpen: false, // the "?" dialog carrying that warning's full story
      mcpScopeOpen: false, // the "?" dialog behind the key-scope fact in the step head
      mcpKeyCreated: '', // name of the key just minted — powers the "shown once" note
      mcpKeyCopied: false,
      mcpSnippetCopied: false,
      mcpSnippetOpen: false, // the raw config, collapsed by default — most people just copy
      // The live status probe. 'checking' until the browser has asked the endpoint;
      // the saved-state snapshot is what separates "off until you save" from "down".
      mcpProbe: 'checking',
      mcpSavedEnabled: false,
      mcpTestRunning: false,
      mcpTestChecks: [],
    };
  },
  computed: {
    agentLevels() {
      return LEVELS;
    },
    agentLevel() {
      return levelOf(this.settings);
    },
    // The per-connection call limit: off by default (his call 11-25).
    callLimitOptions() {
      return [
        { value: 0, label: 'No limit' },
        { value: 30, label: '30 a minute' },
        { value: 60, label: '60 a minute' },
        { value: 120, label: '120 a minute' },
        { value: 300, label: '300 a minute' },
      ];
    },
    agentCustomNote() {
      return customNote(this.settings);
    },
    agentCanWrite() {
      return !!(this.settings.enable_mcp_server && this.settings.enable_agent_writes);
    },
    mcpConnectCards() {
      const url = (this.mcpServer && this.mcpServer.endpoint) || '';
      const tok = this.mcpTokenPlain;
      const auth = tok ? `Authorization: Bearer ${tok}` : 'Authorization: Bearer <TOKEN>';
      return [
        {
          key: 'claude-code',
          label: 'Claude Code',
          kind: 'Terminal',
          steps: ['Copy the command.', 'Run it in your terminal. Done.'],
          copy: `claude mcp add --transport http agentimus ${url} --header "${auth}"`,
        },
        {
          key: 'claude-desktop',
          label: 'Claude Desktop',
          kind: 'App',
          steps: ['Settings → Connectors → Add custom connector.', 'Paste the address, then add the token when asked.'],
          copy: url,
        },
        {
          key: 'cursor',
          label: 'Cursor',
          kind: 'Editor',
          steps: ['Click the button — Cursor opens, already filled in.', 'Confirm the install inside Cursor.'],
          deeplink: this.cursorDeeplink,
          deeplinkLabel: 'Add to Cursor',
          note: 'Needs a recent Cursor — old versions ignore the button and show nothing.',
        },
        {
          key: 'vscode',
          label: 'VS Code',
          kind: 'Editor',
          steps: ['Click the button — VS Code opens, already filled in.', 'Confirm the install inside VS Code.'],
          deeplink: this.vscodeDeeplink,
          deeplinkLabel: 'Add to VS Code',
        },
        {
          key: 'claude-ai',
          label: 'Claude on claude.ai',
          kind: 'Web · Mobile',
          soon: 'Coming next: connect with a one-time approval — no token to paste.',
        },
        {
          key: 'chatgpt',
          label: 'ChatGPT',
          kind: 'Web',
          soon: 'Coming next: connect with a one-time approval — no token to paste.',
        },
        {
          key: 'other',
          label: 'Any MCP client',
          kind: 'Generic',
          steps: ['Server address: the line below.', `Send the token as ${auth}`],
          copy: url,
        },
      ];
    },
    // One line per assistant that can reach this site — OAuth grants first
    // (each its own identity), then the shared token as one row. The card's
    // whole point: every key that opens the door is listed in ONE place, with
    // the same exit next to it.
    accessOpen() {
      return !!this.accessEdit;
    },
    mcpConnections() {
      const rows = this.oauthGrants.map((g) => ({
        kind: 'grant',
        id: g.clientId,
        name: g.name,
        host: g.host,
        when: this.grantWhen(g),
        live: !!g.lastUsed,
        scope: g.scope,
        access: g.access,
        paused: !!g.paused,
        grant: g,
      }));
      if (this.mcpToken) {
        rows.push({
          kind: 'token',
          id: 'shared-token',
          name: 'Shared Token',
          host: 'any assistant holding it',
          when: this.mcpTokenLastUsedText
            ? `Created ${this.mcpTokenCreatedText} · ${this.mcpTokenLastUsedText.replace(/^Last seen /, 'last seen ')}`
            : `Created ${this.mcpTokenCreatedText} · not used yet`,
          live: !!(this.mcpToken && this.mcpToken.last_used_at),
          scope: this.mcpToken.scope,
          access: this.mcpToken.access,
          paused: !!this.mcpToken.paused,
        });
      }
      return rows;
    },
    // "Running · 15 tools · last call 2 minutes ago" — the three status facts
    // that used to be spread over a strip, a paragraph and a hint.
    mcpToolCount() {
      const n = this.mcpServer && this.mcpServer.toolCount;
      return Number.isFinite(n) && n > 0 ? n : 0;
    },
    // The setup recipe for the assistant picked in the help fold. Most entries
    // are now "paste the address" — that is what OAuth bought us — so the
    // token only appears where a client genuinely can't ask for approval.
    mcpRecipe() {
      const url = (this.mcpServer && this.mcpServer.endpoint) || '';
      return recipeFor(this.mcpSetupPick, url, this.mcpTokenPlain);
    },
    // Cursor takes base64-encoded JSON; VS Code takes URL-encoded JSON. Both
    // carry the header so the client arrives already authenticated.
    mcpDeeplinkConfig() {
      return {
        type: 'http',
        url: (this.mcpServer && this.mcpServer.endpoint) || '',
        headers: { Authorization: `Bearer ${this.mcpTokenPlain}` },
      };
    },
    cursorDeeplink() {
      if (!this.mcpTokenPlain) return '';
      const json = JSON.stringify(this.mcpDeeplinkConfig);
      let b64;
      try {
        b64 = btoa(json);
      } catch (e) {
        b64 = btoa(unescape(encodeURIComponent(json)));
      }
      return `cursor://anysphere.cursor-deeplink/mcp/install?name=agentimus&config=${encodeURIComponent(b64)}`;
    },
    vscodeDeeplink() {
      if (!this.mcpTokenPlain) return '';
      const cfg = encodeURIComponent(JSON.stringify({ name: 'agentimus', ...this.mcpDeeplinkConfig }));
      return `vscode:mcp/install?${cfg}`;
    },
    // "Read and write" can only be offered when the write tier is actually on —
    // the token is a door key, the settings are the walls.
    mcpWritesAvailable() {
      return !!this.settings.enable_agent_writes;
    },
    mcpTokenCreatedText() {
      if (!this.mcpToken) return '';
      return formatDate(new Date(this.mcpToken.created_at * 1000));
    },
    // The line ThinkRank can't print: our own request log knows who called last.
    mcpTokenLastUsedText() {
      if (!this.mcpToken || !this.mcpToken.last_used_at) return '';
      const who = (this.mcpToken.last_used_ua || '').trim();
      const when = this.relTime(new Date(this.mcpToken.last_used_at * 1000).toISOString());
      return who ? `Last seen ${when} by ${who}` : `Last seen ${when}`;
    },
    mcpClients() {
      // Desktop-app agents lead (most Agentimus owners aren't coders), the
      // developer CLIs follow. Code editors (Cursor, VS Code, Windsurf) are
      // deliberately not featured — their users are served by "Other tools",
      // and the manual keeps per-editor recipes. keyName is the suggested
      // application-password name where the tab label is too compound for one.
      return [
        { key: 'claude-desktop', label: 'Claude Desktop' },
        { key: 'codex', label: 'ChatGPT / Codex', keyName: 'Codex' },
        { key: 'claude-code', label: 'Claude Code' },
        { key: 'other', label: 'Other Tools' },
      ];
    },
    mcpAppPw() {
      return (this.mcpServer && this.mcpServer.appPasswords) || {};
    },
    mcpUsername() {
      return (this.mcpServer && this.mcpServer.username) || 'YOUR-USERNAME';
    },
    // WordPress shows application passwords as "xxxx xxxx xxxx …" and ignores the
    // spaces when checking them — strip them so the header is canonical.
    mcpPasswordClean() {
      return (this.mcpPassword || '').replace(/\s+/g, '');
    },
    // "Basic <this>" — base64 of user:password, computed locally. btoa() rejects
    // characters above U+00FF (a non-ASCII username), so fall back through a
    // UTF-8 byte encoding, which is what the server decodes anyway.
    mcpAuthB64() {
      if (!this.mcpPasswordClean) return '';
      const raw = `${this.mcpUsername}:${this.mcpPasswordClean}`;
      try {
        return btoa(raw);
      } catch (e) {
        return btoa(unescape(encodeURIComponent(raw)));
      }
    },
    // The placeholder keeps an uncredentialed snippet honest: it's visibly not a
    // value, and the nudge under the box says how to fill it.
    mcpAuthShown() {
      return this.mcpAuthB64 || '<KEY>';
    },
    mcpSnippet() {
      const url = (this.mcpServer && this.mcpServer.endpoint) || '';
      const auth = this.mcpAuthShown;
      switch (this.mcpClient) {
        case 'claude-code':
          return `claude mcp add --transport http agentimus ${url} \\\n  --header "Authorization: Basic ${auth}"`;
        case 'claude-desktop':
          // Desktop's connector UI can't send a login header (OAuth only), so this
          // rides the mcp-remote bridge. The header value goes through env with NO
          // space after the colon in args — Claude Desktop on Windows mangles
          // spaces inside args (documented mcp-remote workaround); env is safe.
          return [
            '{',
            '  "mcpServers": {',
            '    "agentimus": {',
            '      "command": "npx",',
            '      "args": [',
            '        "-y", "mcp-remote",',
            `        "${url}",`,
            '        "--header", "Authorization:${AGENTIMUS_AUTH}"',
            '      ],',
            `      "env": { "AGENTIMUS_AUTH": "Basic ${auth}" }`,
            '    }',
            '  }',
            '}',
          ].join('\n');
        case 'codex':
          return `[mcp_servers.agentimus]\nurl = "${url}"\nhttp_headers = { "Authorization" = "Basic ${auth}" }`;
        default:
          return [
            'Transport   Streamable HTTP (MCP)',
            `URL         ${url}`,
            'Auth        HTTP Basic — WordPress username + application password',
            `Header      Authorization: Basic ${auth}`,
            '',
            'Tool only speaks stdio? Bridge it:',
            `  npx -y mcp-remote ${url} --header "Authorization: Basic ${auth}"`,
          ].join('\n');
      }
    },
    // Plain-HTTP endpoints trip two different wires — most MCP clients refuse
    // insecure remote hosts, and WordPress won't issue application passwords
    // without TLS off a local machine — so say it once, up front.
    mcpEndpointInsecure() {
      return /^http:\/\//i.test((this.mcpServer && this.mcpServer.endpoint) || '');
    },
    // Generic on purpose: the active tab already names the tool, and the step
    // head says "Copy the setup" — repeating the client name here was noise.
    mcpCopyLabel() {
      return this.mcpClient === 'other' ? 'Copy the connection facts' : 'Copy the setup';
    },
    // What the status strip shows. 'unsaved' wins over the probe: the switch only
    // takes effect on save, and claiming "running"/"down" before that would lie
    // in one direction or the other.
    mcpStatus() {
      if (this.settings && this.settings.enable_mcp_server && !this.mcpSavedEnabled) return 'unsaved';
      return this.mcpProbe;
    },
    // The same fact, shortened for the status rail: the rail is scanned, not
    // read, so it carries when and who — the full sentence lives in the log.
    mcpRailCallText() {
      const l = this.mcpLiveLastCall || (this.mcpServer && this.mcpServer.lastToolCall);
      if (!l || !l.known) return '';
      if (!l.call) return 'no action run yet';
      const who = l.call.key ? ` by ${l.call.key}` : '';
      // "last action", not "last call" (12-06): the rows below say "last seen",
      // which counts any contact; this counts only a tool actually run.
      return `last action ${this.relTime(l.call.at)}${who}`;
    },
    // Where the config goes and what to do next — the part each tool does differently.
    mcpSnippetHint() {
      switch (this.mcpClient) {
        case 'claude-code':
          return 'Run this in a terminal. Add --scope user to connect it in every folder, not just the current one.';
        case 'claude-desktop':
          return 'Add this to claude_desktop_config.json (Claude Desktop → Settings → Developer → Edit Config), merge into "mcpServers" if the file already has servers, and restart the app. Needs Node.js — Desktop can’t send a login header itself, so the small mcp-remote bridge carries it.';
        case 'codex':
          return 'Add this to ~/.codex/config.toml — the one file covers the Codex CLI, the IDE extension, and Codex in the ChatGPT desktop app (needs a recent Codex; older versions had no HTTP server support). Inside a session, /mcp shows whether it connected.';
        default:
          return 'Any MCP client that speaks Streamable HTTP and can send a header connects with these facts; the bridge line covers tools that only launch local (stdio) servers.';
      }
    },
  },
  watch: {
    // A finished save is the moment the MCP switch actually takes effect — refresh
    // the saved-state snapshot and re-probe, so the status line follows reality.
    busy(now, was) {
      if (was && !now) {
        this.mcpSavedEnabled = !!(this.settings && this.settings.enable_mcp_server);
        if (this.mcpSavedEnabled) {
          this.probeMcpStatus();
          this.loadMcpToken();
          this.loadOauthGrants();
        }
      }
    },
    // Same catch-up rule as the Agent Access screen: arriving at Settings re-reads
    // the token's metadata, so "Not used yet" / "Last used…" tells today's truth,
    // not the page-load's. (The plaintext is untouched — it only exists at creation.)
    active(on) {
      if (!on || !this.mcpSavedEnabled) return;
      this.loadMcpToken();
      this.loadOauthGrants(); // A connect approved in another tab shows up on arrival.
    },
    // Turning the write tier off must not leave a "read and write" choice
    // selected — the walls moved, so the key's request follows them down.
    'settings.enable_agent_writes'(on) {
      if (!on && 'write' === this.mcpTokenScope) this.mcpTokenScope = 'read';
    },
    // A different key invalidates any test verdict on screen.
    mcpPassword() {
      this.mcpTestChecks = [];
    },
    // Doc-level Esc for the duplicate-name explainer, same convention as every
    // dialog here — a panel-scoped handler dies as soon as focus leaves it.
    mcpKeyWarnOpen(open) {
      if (this._unEscTaken) this._unEscTaken();
      this._unEscTaken = open ? bindDocEsc(() => { this.mcpKeyWarnOpen = false; }, () => this.$refs.keyWarnPanel) : null;
    },
    mcpScopeOpen(open) {
      if (this._unEscScope) this._unEscScope();
      this._unEscScope = open ? bindDocEsc(() => { this.mcpScopeOpen = false; }, () => this.$refs.scopePanel) : null;
    },
    allowsOpen(open) {
      if (this._unEscAllows) this._unEscAllows();
      this._unEscAllows = open ? bindDocEsc(() => { this.allowsOpen = false; }, () => this.$refs.allowsPanel) : null;
      if (open) this.$nextTick(() => { if (this.$refs.allowsPanel) this.$refs.allowsPanel.focus(); });
    },
    accessOpen(open) {
      if (this._unEscAccess) this._unEscAccess();
      this._unEscAccess = open ? bindDocEsc(() => { this.accessEdit = null; }, () => this.$refs.accessPanel) : null;
    },
  },
  mounted() {
    window.addEventListener('focus', this.onWindowFocus);
    document.addEventListener('visibilitychange', this.onWindowFocus);
    window.addEventListener('agentimus:connect-assistant', this.openConnect);
    this.mcpSavedEnabled = !!(this.settings && this.settings.enable_mcp_server);
    if (this.mcpSavedEnabled) {
      this.probeMcpStatus();
      this.loadMcpToken();
      this.loadOauthGrants();
    }
  },
  beforeUnmount() {
    window.removeEventListener('focus', this.onWindowFocus);
    document.removeEventListener('visibilitychange', this.onWindowFocus);
    window.removeEventListener('agentimus:connect-assistant', this.openConnect);
    if (this._unEscTaken) this._unEscTaken();
    if (this._unEscScope) this._unEscScope();
    if (this._unEscAllows) this._unEscAllows();
    if (this._unEscAccess) this._unEscAccess();
  },
  methods: {
    // Not v-model: the form saves on change, so a click has to pass the confirmation
    // first. The browser has already moved the dot, so it is put back on a cancel.
    // Same reason: ticking Publish asks first, and a cancel puts the box back.
    async setAgentPublish(event) {
      const wants = !!event.target.checked;
      if (wants && !(await confirm(publishWarning()))) {
        event.target.checked = false;
        return;
      }
      this.settings.agent_writes_publish = wants;
    },
    async chooseAgentLevel(level) {
      await chooseLevel(this.settings, level, confirm);
      await this.$nextTick();
      // A ref, not $el: this component has several roots, so $el is not the card.
      this.$refs.agentLevelList.querySelectorAll('input[name="ar-agent-level"]').forEach((radio) => {
        radio.checked = radio.value === this.agentLevel;
      });
    },
    async copyPlainText(text) {
      return copyText(text);
    },
    async copyMcpEndpoint() {
      if (!(await this.copyPlainText((this.mcpServer && this.mcpServer.endpoint) || ''))) return;
      this.mcpCopied = true;
      clearTimeout(this._mcpCopyTimer);
      this._mcpCopyTimer = setTimeout(() => { this.mcpCopied = false; }, 2000);
    },
    /* ---- connected agents (OAuth grants) -------------------------------- */
    // "See what this allows": both lists come from ConnectionAccess on the server,
    // the same source the permission checks use, so the list can't drift.
    openAllows(level) {
      this.allowsLevel = level;
      this.allowsOpen = true;
      if (!this.accessReads.length) this.loadOauthGrants();
    },
    // The three write boxes that are also Extras: on only when their switch is.
    extraOn(key) {
      const map = { publish: 'agent_writes_publish', settings: 'agent_writes_settings', maintenance: 'agent_writes_maintenance' };
      return map[key] ? !!this.settings[map[key]] : null;
    },
    async loadOauthGrants() {
      try {
        const res = await this.api.getOauthGrants();
        this.oauthGrants = (res && res.grants) || [];
        this.accessChoices = (res && res.choices) || [];
        this.accessReads = (res && res.reads) || [];
      } catch (e) {
        this.oauthGrants = [];
      }
    },
    /* ---- the connect wizard ------------------------------------------------ */
    // Opens only while the server runs: with it off there is no address to
    // give an app, and the card's own note says what to choose first.
    async openConnect() {
      if (!this.mcpSavedEnabled) return;
      // The wizard's snapshot is the list as it stands NOW, so read it fresh.
      await this.loadOauthGrants();
      this.connectOpen = true;
    },
    onConnected(res) {
      this.oauthGrants = (res && res.grants) || this.oauthGrants;
    },
    // Done's Change access: the card's own dialog, on the new connection.
    connectChangeAccess(g) {
      this.connectOpen = false;
      this.openAccess({ kind: 'grant', id: g.clientId, name: g.name, scope: g.scope, access: g.access });
    },
    /* ---- change one connection's access ----------------------------------- */
    accessLabel(c) {
      return connectionAccessLabel(c.access, c.scope, this.accessChoices.length);
    },
    openAccess(c) {
      const access = c.access || { preset: c.scope === 'write' ? 'everything' : 'some', boxes: [] };
      this.accessError = '';
      this.accessEdit = {
        kind: c.kind,
        id: c.id,
        name: c.name,
        preset: access.preset,
        // Opening Only some things from Everything starts with every box ticked.
        boxes: access.preset === 'everything' ? this.accessChoices.map((b) => b.key) : [...access.boxes],
      };
    },
    async saveAccess() {
      const edit = this.accessEdit;
      if (!edit || this.accessBusy) return;
      this.accessBusy = true;
      this.accessError = '';
      try {
        const access = { preset: edit.preset, boxes: edit.preset === 'some' ? edit.boxes : [] };
        const res = await this.api.changeConnectionAccess(edit.kind, edit.kind === 'grant' ? edit.id : '', access);
        if (edit.kind === 'token') {
          this.mcpToken = (res && res.token) || this.mcpToken;
        } else {
          this.oauthGrants = (res && res.grants) || this.oauthGrants;
        }
        this.accessEdit = null;
      } catch (e) {
        this.accessError = e.message || 'Could not change this connection’s access.';
      } finally {
        this.accessBusy = false;
      }
    },
    // Pause keeps the keys and refuses every call; Resume needs no new
    // approval. Reversible, so no dialog: the row says what it is at once.
    async togglePause(c) {
      if (this.pauseBusy) return;
      this.pauseBusy = c.id;
      this.oauthError = '';
      try {
        const res = await this.api.changeConnectionPause(c.kind, c.kind === 'grant' ? c.id : '', !c.paused);
        if (c.kind === 'token') {
          this.mcpToken = (res && res.token) || this.mcpToken;
        } else {
          this.oauthGrants = (res && res.grants) || this.oauthGrants;
        }
      } catch (e) {
        this.oauthError = e.message || (c.paused ? 'Could not resume that connection.' : 'Could not pause that connection.');
      } finally {
        this.pauseBusy = '';
      }
    },
    // One assistant out, the others untouched — the reason per-agent grants
    // exist at all. Same danger dialog as the token's kill switch.
    async confirmRevokeGrant(grant) {
      const ok = await confirm({
        title: `Disconnect ${grant.name}?`,
        message: `${grant.name} loses access right away. Every other connected assistant keeps working. It can connect again by asking for your approval.`,
        confirmLabel: 'Disconnect',
        cancelLabel: 'Cancel',
        tone: 'danger',
      });
      if (ok) this.revokeOauthGrant(grant);
    },
    async revokeOauthGrant(grant) {
      if (this.oauthBusy) return;
      this.oauthBusy = grant.clientId;
      this.oauthError = '';
      try {
        const res = await this.api.revokeOauthGrant(grant.clientId);
        this.oauthGrants = (res && res.grants) || [];
      } catch (e) {
        this.oauthError = e.message || 'Could not disconnect that assistant.';
      } finally {
        this.oauthBusy = '';
      }
    },
    // "Approved today · last used 2 minutes ago" — one line, two facts, and it
    // says "not used yet" rather than inventing a time.
    grantWhen(grant) {
      const approved = `Approved ${formatDate(new Date(grant.approved * 1000))}`;
      // 0: approved, but the app never came back with its code (its hand-back
      // failed), so nothing can sign in with this row. null: not recorded.
      if (!grant.lastUsed && grant.signedIn === 0) return `${approved} · never signed in`;
      if (!grant.lastUsed) return `${approved} · not used yet`;
      return `${approved} · last seen ${this.relTime(new Date(grant.lastUsed * 1000).toISOString())}`;
    },

    /* ---- connection token ---------------------------------------------- */
    async loadMcpToken() {
      try {
        const res = await this.api.getMcpToken();
        this.mcpToken = (res && res.token) || null;
        if (this.mcpToken) this.mcpTokenScope = this.mcpToken.scope;
      } catch (e) {
        this.mcpToken = null;
      }
    },
    // Create or rotate — the same act. Rotating ends every current connection,
    // so the button that calls this says so.
    async createMcpToken() {
      if (this.mcpTokenBusy) return;
      this.mcpTokenBusy = true;
      this.mcpTokenError = '';
      try {
        const res = await this.api.createMcpToken(this.mcpTokenScope);
        this.mcpTokenPlain = (res && res.plaintext) || '';
        this.mcpToken = (res && res.token) || null;
      } catch (e) {
        if (e && e.uncertain) {
          // The server may have minted (and, on a rotate, swapped in) a token
          // whose one-time value never reached us. Say so, and re-read what
          // the site holds now instead of showing the old token as current.
          this.mcpTokenError = 'Your site’s answer couldn’t be read, so the token may have been created without being shown. If it was, connected assistants now need a new one: create it again to see it.';
          this.loadMcpToken();
        } else {
          this.mcpTokenError = e.message || 'Could not create the token.';
        }
      } finally {
        this.mcpTokenBusy = false;
      }
    },
    // Rotation is as final as disconnection for every currently connected
    // assistant, so it earns the same dialog — and the warning lives THERE,
    // not in a hint line beside the button.
    async confirmRotateMcpToken() {
      const ok = await confirm({
        title: 'Rotate the Connection Token?',
        message: 'Rotating ends every current connection at once. Assistants can only reconnect with the new token.',
        confirmLabel: 'Rotate Token',
        cancelLabel: 'Cancel',
        tone: 'danger',
      });
      if (ok) this.createMcpToken();
    },
    // The kill switch goes through the shared danger dialog — a quiet inline
    // confirm proved missable in the very first review walk.
    async confirmRevokeMcpToken() {
      const ok = await confirm({
        title: 'Disconnect Every Assistant?',
        message: 'The connection token stops working right away. Every assistant using it loses access until you create a new token.',
        confirmLabel: 'Disconnect Everything',
        cancelLabel: 'Cancel',
        tone: 'danger',
      });
      if (ok) this.revokeMcpToken();
    },
    async revokeMcpToken() {
      if (this.mcpTokenBusy) return;
      this.mcpTokenBusy = true;
      this.mcpTokenError = '';
      try {
        await this.api.revokeMcpToken();
        this.mcpToken = null;
        this.mcpTokenPlain = '';
      } catch (e) {
        this.mcpTokenError = e.message || 'Could not disconnect.';
      } finally {
        this.mcpTokenBusy = false;
      }
    },
    async copyMcpTokenPlain() {
      if (!(await this.copyPlainText(this.mcpTokenPlain))) return;
      this.mcpTokenCopied = true;
      clearTimeout(this._mcpTokenCopyTimer);
      this._mcpTokenCopyTimer = setTimeout(() => { this.mcpTokenCopied = false; }, 2000);
    },
    async copyMcpRecipe() {
      if (!(await this.copyPlainText(this.mcpRecipe.copy || ''))) return;
      this.mcpRecipeCopied = true;
      clearTimeout(this._mcpRecipeTimer);
      this._mcpRecipeTimer = setTimeout(() => { this.mcpRecipeCopied = false; }, 2000);
    },
    async copyMcpCard(card) {
      if (!card.copy || !(await this.copyPlainText(card.copy))) return;
      this.mcpCardCopied = card.key;
      clearTimeout(this._mcpCardCopyTimer);
      this._mcpCardCopyTimer = setTimeout(() => { this.mcpCardCopied = ''; }, 2000);
    },
    async copyMcpSnippet() {
      if (!(await this.copyPlainText(this.mcpSnippet))) return;
      this.mcpSnippetCopied = true;
      clearTimeout(this._mcpSnippetCopyTimer);
      this._mcpSnippetCopyTimer = setTimeout(() => { this.mcpSnippetCopied = false; }, 2000);
    },
    // Copies the key exactly as the field shows it (spaces and all) — that's the
    // form WordPress displays, and it signs in either way.
    async copyMcpKey() {
      if (!(await this.copyPlainText(this.mcpPassword))) return;
      this.mcpKeyCopied = true;
      clearTimeout(this._mcpKeyCopyTimer);
      this._mcpKeyCopyTimer = setTimeout(() => { this.mcpKeyCopied = false; }, 2000);
    },
    onMcpKeyNameInput() {
      this.mcpKeyNameTouched = true;
      // The warning names a specific name; typing moved on from it.
      this.mcpKeyWarn = '';
      this.mcpKeyWarnOpen = false;
    },
    pickMcpClient(key) {
      this.mcpClient = key;
      // The key-name suggestion follows the picker (one key per tool, named after
      // it, so revoking one later is unambiguous) — but never over a user's edit.
      if (!this.mcpKeyNameTouched) {
        const c = this.mcpClients.find((x) => x.key === key);
        this.mcpKeyName = c && key !== 'other' ? (c.keyName || c.label) : 'AI tool';
        this.mcpKeyWarn = ''; // the warning names a specific name; it moved on
        this.mcpKeyWarnOpen = false;
      }
    },
    // "2 hours ago" for the status strip — coarse on purpose; the precise
    // timestamp lives one click away in Agent access.
    relTime(iso) {
      const t = Date.parse(iso || '');
      if (!t) return 'recently';
      const s = Math.max(0, (Date.now() - t) / 1000);
      if (s < 90) return 'just now';
      if (s < 3600) return `${Math.round(s / 60)} minutes ago`;
      if (s < 172800) { const h = Math.round(s / 3600); return h === 1 ? '1 hour ago' : `${h} hours ago`; }
      const d = Math.round(s / 86400);
      return d < 30 ? `${d} days ago` : formatDate(new Date(t));
    },
    // Is the server actually answering? Asked over an AUTHENTICATED admin route
    // (agentimus/v1/mcp-status) rather than an unauthenticated GET to the MCP endpoint
    // itself: the endpoint correctly answers 401 to a credential-less request, which
    // the browser logs as a red console error on every admin load. The status route
    // reports the same liveness (is our MCP route registered?) server-side, with a
    // clean 200 via the nonce — so the console stays quiet.
    // Approving happens in ANOTHER window — the assistant's app, or a consent tab.
    // So the moment this window gets focus back is exactly the moment the card is
    // most likely to be lying. Cheaper and calmer than polling: no timers, no
    // requests while the owner is elsewhere.
    onWindowFocus() {
      if (document.hidden || !this.active || !this.mcpSavedEnabled) return;
      this.probeMcpStatus();
      this.loadOauthGrants();
      this.loadMcpToken();
    },
    async probeMcpStatus() {
      this.mcpProbe = 'checking';
      try {
        const res = await this.api.getMcpStatus();
        this.mcpProbe = res && res.running ? 'running' : 'unreachable';
        // The probe carries the live last-call fact too, so the status rail
        // stops quoting whatever was true when the page loaded.
        if (res && res.lastToolCall) this.mcpLiveLastCall = res.lastToolCall;
      } catch (e) {
        this.mcpProbe = 'unreachable';
      }
    },
    // The proof step: the exact calls an AI client makes — initialize, then
    // tools/list on the returned session — with the key from step 2 and no
    // cookies, so a pass means the server AND the credential both work.
    async runMcpTest() {
      if (this.mcpTestRunning || !this.mcpAuthB64) return;
      this.mcpTestRunning = true;
      const checks = [];
      this.mcpTestChecks = checks;
      const url = (this.mcpServer && this.mcpServer.endpoint) || '';
      const headers = {
        'Content-Type': 'application/json',
        Accept: 'application/json, text/event-stream',
        Authorization: `Basic ${this.mcpAuthB64}`,
      };
      const rpc = (id, method, params) => JSON.stringify({ jsonrpc: '2.0', id, method, params });
      try {
        let res = null;
        try {
          res = await fetch(url, {
            method: 'POST', credentials: 'omit', headers,
            body: rpc(1, 'initialize', {
              protocolVersion: '2025-03-26',
              capabilities: {},
              clientInfo: { name: 'agentimus-settings-test', version: '1' },
            }),
          });
        } catch (e) {
          checks.push({ state: 'fail', label: 'Server reachable', note: 'the request never got an answer — is the site reachable from this browser?' });
          return;
        }
        let init = null;
        try { init = await res.json(); } catch (e) { /* judged below */ }
        const verdict = judgeInitialize(
          { status: res.status, ok: res.ok, redirected: res.redirected, contentType: res.headers.get('Content-Type') || '' },
          init,
          this.mcpUsername,
        );
        checks.push(...verdict.checks);
        if (!verdict.proceed) return;
        let list = null;
        try {
          list = await fetch(url, {
            method: 'POST', credentials: 'omit',
            headers: {
              ...headers,
              'Mcp-Session-Id': res.headers.get('Mcp-Session-Id') || '',
              'MCP-Protocol-Version': init.result.protocolVersion || '2025-03-26',
            },
            body: rpc(2, 'tools/list', {}),
          });
        } catch (e) { /* judged below */ }
        let tools = null;
        if (list && list.ok) {
          try { tools = (await list.json()).result.tools; } catch (e) { /* judged below */ }
        }
        if (Array.isArray(tools) && tools.some((t) => t && /find-tools$/.test(t.name || ''))) {
          // Since 12-01 the list is the four tools that find and run the rest.
          checks.push({ state: 'ok', label: 'Tools listed — find-tools reaches every tool this user can use' });
        } else if (Array.isArray(tools)) {
          checks.push({ state: 'ok', label: `Tools listed — ${tools.length} available to this user` });
        } else {
          checks.push({ state: 'fail', label: 'Tools listed', note: list ? `unexpected answer (HTTP ${list.status})` : 'the request never got an answer' });
        }
      } finally {
        this.mcpTestRunning = false;
      }
    },
    // Mint an application password for the signed-in user via core's own REST
    // endpoint. Core returns the plaintext exactly once — it flows straight into
    // the config below and nowhere else.
    async createMcpKey() {
      if (this.mcpKeyCreating || !this.api) return;
      const name = (this.mcpKeyName || '').trim() || 'AI tool';
      this.mcpKeyCreating = true;
      this.mcpKeyError = '';
      this.mcpKeyWarn = '';
      try {
        // Core's REST endpoint accepts duplicate names without complaint, so a
        // double-click would silently mint two identical-looking keys — and the
        // first one lives on, orphaned but valid. Check by name first and say
        // what to do instead.
        const existing = await this.api.listAppPasswords(this.mcpAppPw.endpoint).catch(() => null);
        if (Array.isArray(existing)
          && existing.some((k) => (k.name || '').toLowerCase() === name.toLowerCase())) {
          this.mcpKeyWarn = `A key named “${name}” already exists (see Users → Profile → Application Passwords). Pick a different name, or revoke the old one first — creating a second key with the same name would leave the old one live and the two indistinguishable.`;
          return;
        }
        const res = await this.api.createAppPassword(this.mcpAppPw.endpoint, name);
        this.mcpPassword = (res && res.password) || '';
        this.mcpKeyCreated = (res && res.name) || name;
        if (!this.mcpPassword) {
          // A 2xx without the one-time password would leave a key the user can
          // never use — name that plainly instead of showing an empty config.
          this.mcpKeyCreated = '';
          this.mcpKeyError = 'The key was created but WordPress didn’t return it — revoke it under Users → Profile and try again there.';
        }
      } catch (e) {
        // Core's own message is the honest one here — e.g. a permissions refusal,
        // or application passwords having been switched off since page load.
        this.mcpKeyError = e && e.uncertain
          // A key may exist that was never shown — say where to find it.
          ? 'Your site’s answer couldn’t be read, so the key may have been created without being shown. Check Users → Profile → Application Passwords, revoke it there if it is listed, and try again.'
          : (e && e.message ? e.message : 'Could not create the key.');
      } finally {
        this.mcpKeyCreating = false;
      }
    },
  },
};
</script>

<template>
      <section id="ar-sec-mcp" class="ar-card">
        <!-- Head: the title, and once the server is on, whether it answers. The
             status sits here so the owner sees it before any setting. -->
        <div class="ar-mcpc-head">
          <!-- Plain name first (12-06): "MCP" is the standard's name, behind the ⓘ. -->
          <h2 class="ar-card__title">Connect AI Apps <span v-tip="'Apps like ChatGPT and Claude connect through MCP (Model Context Protocol), the standard AI assistants use to work with websites. This is your site’s MCP server.'" class="ar-brief__i" tabindex="0" role="img" aria-label="About MCP"><svg viewBox="0 0 16 16" width="12" height="12" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" aria-hidden="true"><circle cx="8" cy="8" r="6.4" /><path d="M8 7.4v3.2" /><path d="M8 5.1v.1" /></svg></span> <span class="ar-card__tag">Experimental</span></h2>
          <div v-if="settings.enable_mcp_server" class="ar-mcp-rail ar-mcpc-status" :data-state="mcpStatus" role="status">
            <span class="ar-mcp-rail__dot" aria-hidden="true"></span>
            <strong v-if="mcpStatus === 'running'">Running</strong>
            <strong v-else-if="mcpStatus === 'unsaved'">Turns on when you save</strong>
            <strong v-else-if="mcpStatus === 'unreachable'">Not answering</strong>
            <strong v-else>Checking…</strong>
            <template v-if="mcpRailCallText">
              <span class="ar-mcp-rail__sep" aria-hidden="true">·</span><span class="ar-mcpc-status__call">{{ mcpRailCallText }}</span>
            </template>
            <a class="ar-linkbtn ar-linkbtn--go" href="#agent-access">See Every Call <svg viewBox="0 0 16 16" width="13" height="13" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M6 4l4 4-4 4" /></svg></a>
          </div>
        </div>
        <!-- Says what the page line and the tab line do not (12-06: all three
             said "connect AI apps"): a connected app acts as you, within a level. -->
        <Short class="ar-card__lead" short="A connected app acts as your WordPress user, and only as far as the level below allows.">
          Lets AI assistants you already use — Claude, Cursor, ChatGPT and others — use this
          site’s tools over the <strong>Model Context Protocol</strong>. Most of them ask you
          for approval and you say yes. The ones that cannot ask use a token instead. Either
          way, a connected assistant acts as your WordPress user. It can only do what that user
          could do on these screens, and you choose below how far it goes.
          <template v-if="settings.enable_mcp_server && settings.mcp_public_tool_list">Only the list of tools is public, so agents can see what this site offers before they connect.</template>
          <template v-else>Nothing becomes public.</template>
        </Short>

        <p v-if="mcpServer.abilitiesAvailable === false" class="ar-field__hint">
          Needs WordPress 6.9 or newer (the Abilities API). The choice below won’t do anything on
          this site yet.
        </p>
        <p v-else-if="mcpServer.adapterAvailable === false" class="ar-field__hint">
          Development checkout — the bundled MCP library is missing. Run <code>composer install</code>
          in the plugin folder.
        </p>
        <InlineAlert v-if="settings.enable_mcp_server && mcpStatus === 'unreachable'" type="warning">
          The address returned “not found”. Re-save the settings; if it persists, something in
          front of the site may be caching REST responses.
        </InlineAlert>


        <!-- One question over the stored switches: see js/agentLevel.js. Off means the
             write tools don't exist on any surface, so "Read" stays literally true. -->
        <section class="ar-mcpc-sec ar-level" aria-labelledby="ar-mcpc-level-title">
          <h3 id="ar-mcpc-level-title" class="ar-mcpc-sec__title">What Agents Can Do</h3>
          <p class="ar-mcpc-sec__lead">Each level includes the one above it. An agent acts as the person who connected it, and can never do more than that person can.</p>
          <!-- The choice, in one box. Each option says what it allows and what it
               doesn't (his call 12-02): no separate limit line. -->
          <div class="ar-level__box">
            <div ref="agentLevelList" class="ar-level__list" role="radiogroup" aria-label="What can agents do on this site?">
              <!-- Each level can show its own list without being chosen (his ask 12-02).
                   The button sits beside the label, never inside it: a button inside a
                   label is invalid, and a click there would also pick the level. -->
              <div v-for="level in agentLevels" :key="level.key" class="ar-level__item">
                <label
                  :id="level.anchor"
                  class="ar-level__row"
                  :class="{ 'is-sel': agentLevel === level.key, 'has-see': level.key !== 'off' }"
                >
                  <input type="radio" name="ar-agent-level" :value="level.key" :checked="agentLevel === level.key" @change="chooseAgentLevel(level.key)" />
                  <strong>{{ level.name }}</strong>
                  <span>{{ level.gives }}</span>
                </label>
                <button
                  v-if="level.key !== 'off'"
                  type="button"
                  class="ar-linkbtn ar-level__see"
                  aria-haspopup="dialog"
                  :aria-label="'See what ' + level.name + ' allows'"
                  @click="openAllows(level.key)"
                >See What It Allows</button>
              </div>
              <div v-if="agentLevel === 'custom'" class="ar-level__row ar-level__row--custom is-sel">
                <input type="radio" name="ar-agent-level" checked disabled aria-label="Older setup" />
                <strong>Older setup</strong>
                <span>{{ agentCustomNote }}</span>
              </div>
            </div>
          </div>
          <!-- The public tool list sits right under the level choice: it only works
               while the level is Read or Write, and it lists what that level allows
               (his call 12-02; before, it sat at the top, above the choice it depends on).
               On by default (his call 11-22): strangers and MCP directories see the
               tool list, never a tool. -->
          <div class="ar-xlist ar-mcp-public-box">
            <div id="ar-feat-mcp_public_tool_list" class="ar-toggle ar-toggle--nested ar-xrow ar-mcp-public" :inert="!settings.enable_mcp_server">
              <input id="ar-xin-public" v-model="settings.mcp_public_tool_list" type="checkbox" />
              <label for="ar-xin-public" class="ar-toggle__track ar-xrow__switch" aria-hidden="true"></label>
              <span class="ar-xrow__head"><label for="ar-xin-public"><strong>Show the tool list before sign-in</strong></label></span>
              <small class="ar-xrow__desc">Agents and MCP directories can see, before they connect, the four tools an assistant uses to find and run Agentimus’s tools. Using any tool still needs your approval or a token. The list matches the level you choose below. While “Never list tools that change something” is on (Discovery), it leaves out the one that runs changes.<template v-if="!settings.enable_mcp_server"> Takes effect once you choose Read or Write.</template></small>
            </div>
          </div>
          <!-- One box, like the level choice above: each row a name and one short
               line on the left, its control on the right; the full rule behind
               the ⓘ (his pick 12-02). The input comes first in each row so the
               switch's :checked selector and the tab order both work. -->
          <div class="ar-level__extras" :inert="!agentCanWrite">
            <h4 class="ar-level__extras-title">Extras<span v-if="!agentCanWrite"> · need Write</span></h4>
            <div class="ar-xlist">
              <div id="ar-feat-agent_writes_publish" class="ar-toggle ar-toggle--nested ar-xrow">
                <input id="ar-xin-publish" type="checkbox" :checked="!!settings.agent_writes_publish" @change="setAgentPublish($event)" />
                <label for="ar-xin-publish" class="ar-toggle__track ar-xrow__switch" aria-hidden="true"></label>
                <span class="ar-xrow__head"><label for="ar-xin-publish"><strong>Publish without your review</strong></label><svg class="ar-rev-vwhy ar-xrow__why" v-tip="extraWhy.publish" tabindex="0" role="img" :aria-label="extraWhy.publish" viewBox="0 0 16 16" width="12" height="12" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" aria-hidden="false"><circle cx="8" cy="8" r="6.4" /><path d="M8 7.4v3.2" /><path d="M8 5.1v.1" /></svg></span>
                <small class="ar-xrow__desc">Posts go live with nobody checking them.</small>
              </div>
              <div id="ar-feat-agent_writes_settings" class="ar-toggle ar-toggle--nested ar-xrow">
                <input id="ar-xin-settings" v-model="settings.agent_writes_settings" type="checkbox" />
                <label for="ar-xin-settings" class="ar-toggle__track ar-xrow__switch" aria-hidden="true"></label>
                <span class="ar-xrow__head"><label for="ar-xin-settings"><strong>Change Agentimus settings</strong></label><svg class="ar-rev-vwhy ar-xrow__why" v-tip="extraWhy.settings" tabindex="0" role="img" :aria-label="extraWhy.settings" viewBox="0 0 16 16" width="12" height="12" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" aria-hidden="false"><circle cx="8" cy="8" r="6.4" /><path d="M8 7.4v3.2" /><path d="M8 5.1v.1" /></svg></span>
                <small class="ar-xrow__desc">Only this plugin’s settings. Each change shows in History.</small>
              </div>
              <div id="ar-feat-agent_writes_maintenance" class="ar-toggle ar-toggle--nested ar-xrow">
                <input id="ar-xin-maintenance" v-model="settings.agent_writes_maintenance" type="checkbox" />
                <label for="ar-xin-maintenance" class="ar-toggle__track ar-xrow__switch" aria-hidden="true"></label>
                <span class="ar-xrow__head"><label for="ar-xin-maintenance"><strong>Refresh data and purge the cache</strong></label><svg class="ar-rev-vwhy ar-xrow__why" v-tip="extraWhy.maintenance" tabindex="0" role="img" :aria-label="extraWhy.maintenance" viewBox="0 0 16 16" width="12" height="12" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" aria-hidden="false"><circle cx="8" cy="8" r="6.4" /><path d="M8 7.4v3.2" /><path d="M8 5.1v.1" /></svg></span>
                <small class="ar-xrow__desc">Fresh numbers from Cloudflare, Bing and Google, and an empty Cloudflare cache.</small>
              </div>
            </div>
          </div>
          <!-- Rests, dimmed, while the level is Off: there is no connection to count. -->
          <div class="ar-level__extras ar-level__limits" :inert="!settings.enable_mcp_server">
            <h4 class="ar-level__extras-title">Limits</h4>
            <div class="ar-xlist">
              <div id="ar-feat-mcp_call_limit" class="ar-xrow ar-xrow--select">
                <span class="ar-xrow__head"><strong>Calls per minute, per connection</strong><svg class="ar-rev-vwhy ar-xrow__why" v-tip="extraWhy.limit" tabindex="0" role="img" :aria-label="extraWhy.limit" viewBox="0 0 16 16" width="12" height="12" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" aria-hidden="false"><circle cx="8" cy="8" r="6.4" /><path d="M8 7.4v3.2" /><path d="M8 5.1v.1" /></svg></span>
                <small class="ar-xrow__desc">Over it, the assistant waits for the next minute.</small>
                <SelectMenu class="ar-xrow__ctrl" v-model="settings.mcp_call_limit" :options="callLimitOptions" aria-label="Calls per minute, per connection" />
              </div>
            </div>
          </div>
        </section>

        <!-- The off-state must narrate the order, or an arriving link ("allow
             writing", "approve ChatGPT") strands the reader in front of greyed
             switches and an invisible connect block. -->
        <p v-if="!settings.enable_mcp_server" class="ar-card__note ar-card__note--wide">
          Everything here is off right now. The order is: choose Read or higher above and save.
          Your connect address and setup steps then appear on this card. Assistants like ChatGPT
          and Claude can now ask for your approval, and each one you approve is listed here.
          Choose Write if you want them drafting.
        </p>

        <div v-show="settings.enable_mcp_server" class="ar-mcp-connect">
          <!-- The address is the setup now: an assistant that can ask for approval
               needs nothing else from this screen. -->
          <section class="ar-mcpc-sec ar-mcp-addr" aria-labelledby="ar-mcpc-addr-title">
            <h3 id="ar-mcpc-addr-title" class="ar-mcpc-sec__title">Your Server Address</h3>
            <div class="ar-mcp-addr__row">
              <code class="ar-mcp-addr__url">{{ mcpServer.endpoint }}</code>
              <button type="button" class="ar-btn ar-btn--ghost ar-btn--small ar-btn--reserve" data-reserve="Copied" @click="copyMcpEndpoint">
                <span>{{ mcpCopied ? 'Copied' : 'Copy' }}</span>
              </button>
            </div>
            <p class="ar-field__hint ar-mcp-addr__hint">
              Give this to an assistant and it asks you for approval — nothing to paste back.
              Assistants that can’t do that need a token instead; see <em>Setting up an assistant</em> below.
            </p>
            <p v-if="mcpEndpointInsecure" class="ar-field__hint">
              The address is plain <code>http://</code> — many AI clients refuse insecure
              connections to anything but a local machine. Fine for local development; a live
              site needs HTTPS.
            </p>
          </section>

          <!-- The roster: every key that can reach this site, in one place, each
               with the same exit beside it. -->
          <section class="ar-mcpc-sec ar-mcp-roster" aria-labelledby="ar-mcpc-roster-title">
            <!-- Title and its note on the left, the button on the right: the note
                 wraps in its own column and never runs under the button. -->
            <div class="ar-mcpc-sec__head">
              <div class="ar-mcpc-sec__intro">
                <h3 id="ar-mcpc-roster-title" class="ar-mcpc-sec__title">
                  Connected assistants
                  <span class="ar-mcp-roster__count" :class="{ 'is-zero': !mcpConnections.length }">{{ mcpConnections.length }}</span>
                </h3>
                <p v-if="mcpConnections.length" class="ar-field__hint ar-mcpc-sec__lead">
                  The assistants you approved, plus the shared token. Pause stops one for now and
                  keeps it connected; Disconnect ends it. Either leaves the others working.
                  Application passwords have their own section below.
                </p>
              </div>
              <button type="button" class="ar-btn ar-mcp-roster__add" @click="openConnect">Connect an Assistant</button>
            </div>

            <ul v-if="mcpConnections.length" class="ar-grants">
              <li v-for="c in mcpConnections" :key="c.id" class="ar-grant">
                <span class="ar-grant__dot" :class="{ 'is-idle': !c.live, 'is-paused': c.paused }" aria-hidden="true"></span>
                <span class="ar-grant__who">
                  <span class="ar-grant__name">
                    <strong>{{ c.name }}</strong>
                    <span class="ar-grant__host">{{ c.host ? c.host + ' · ' : '' }}{{ c.kind === 'token' ? 'token' : 'approval' }}</span>
                  </span>
                  <small><span
                    class="ar-grant__scope"
                    :class="{ 'is-write': c.scope === 'write' && !c.paused, 'is-token': c.kind === 'token' && !c.paused, 'is-paused': c.paused }"
                  >{{ c.paused ? 'Paused' : accessLabel(c) }}</span><span class="ar-grant__sep" aria-hidden="true"> · </span>{{ c.when }}</small>
                </span>
                <span class="ar-grant__acts">
                  <button
                    type="button"
                    class="ar-btn ar-btn--ghost ar-btn--small"
                    :aria-label="'Change access for ' + c.name"
                    @click="openAccess(c)"
                  >Change Access</button>
                  <button
                    type="button"
                    class="ar-btn ar-btn--ghost ar-btn--small ar-grant__pause"
                    :aria-label="(c.paused ? 'Resume ' : 'Pause ') + c.name"
                    :disabled="pauseBusy === c.id"
                    @click="togglePause(c)"
                  >{{ pauseBusy === c.id ? (c.paused ? 'Resuming…' : 'Pausing…') : (c.paused ? 'Resume' : 'Pause') }}</button>
                  <button
                    v-if="c.kind === 'grant'"
                    type="button"
                    class="ar-btn ar-btn--danger ar-btn--small ar-btn--reserve ar-grant__end"
                    data-reserve="Disconnecting…"
                    :aria-label="'Disconnect ' + c.name"
                    :disabled="oauthBusy === c.id"
                    @click="confirmRevokeGrant(c.grant)"
                  ><span>{{ oauthBusy === c.id ? 'Disconnecting…' : 'Disconnect' }}</span></button>
                  <button
                    v-else
                    type="button"
                    class="ar-btn ar-btn--danger ar-btn--small ar-grant__end"
                    aria-label="Revoke the shared token"
                    :disabled="mcpTokenBusy"
                    @click="confirmRevokeMcpToken"
                  >Revoke</button>
                </span>
              </li>
            </ul>

            <p v-else class="ar-mcp-roster__empty">
              <strong>No assistant is connected yet.</strong>
              Click <em>Connect an Assistant</em> for steps, or give one the address above: it asks for your approval, then appears here.
            </p>

            <p v-if="oauthError" class="ar-field__hint ar-mcp-key__err" role="alert">{{ oauthError }}</p>
            <p v-if="mcpToken" class="ar-field__hint ar-mcp-roster__note">
              <em>Revoke</em> ends every connection using the shared token at once. To swap
              it for a fresh secret instead, rotate it in the <em>Shared token</em> section below.
            </p>
          </section>

          <!-- Setup help: folded, and only ever shows the steps for the ONE
               assistant you picked. The owner never learns our taxonomy. -->
          <details class="ar-mcp-adv">
            <summary>Setting up an assistant <span class="ar-mcp-adv__aside">— pick yours for exact steps</span></summary>
            <div class="ar-mcp-picker" role="group" aria-label="Your assistant">
              <button
                v-for="p in [
                  { key: 'claude', label: 'Claude', kind: 'web · desktop · mobile' },
                  { key: 'claude-code', label: 'Claude Code', kind: 'terminal' },
                  { key: 'cursor', label: 'Cursor', kind: 'editor' },
                  { key: 'vscode', label: 'VS Code', kind: 'editor' },
                  { key: 'chatgpt', label: 'ChatGPT', kind: 'web · desktop · Codex' },
                  { key: 'other', label: 'Something else', kind: 'any MCP client' },
                ]"
                :key="p.key"
                type="button"
                class="ar-mcp-pick"
                :class="{ 'is-on': mcpSetupPick === p.key }"
                :aria-pressed="mcpSetupPick === p.key"
                @click="mcpSetupPick = p.key"
              >{{ p.label }}<small>{{ p.kind }}</small></button>
            </div>
            <div class="ar-mcp-recipe">
              <p class="ar-mcp-eyebrow">{{ mcpRecipe.title }}</p>
              <ol class="ar-mcp-recipe__steps">
                <li v-for="(s, i) in mcpRecipe.steps" :key="i">{{ s }}</li>
              </ol>
              <div v-if="mcpRecipe.copy" class="ar-mcp-addr__row">
                <code class="ar-mcp-addr__url">{{ mcpRecipe.copy }}</code>
                <button type="button" class="ar-btn ar-btn--ghost ar-btn--small" @click="copyMcpRecipe">
                  {{ mcpRecipeCopied ? 'Copied' : 'Copy' }}
                </button>
              </div>
              <p v-if="mcpRecipe.note" class="ar-field__hint">{{ mcpRecipe.note }}</p>
            </div>
          </details>

          <!-- Fallbacks for assistants that can't ask for approval themselves. -->
          <details class="ar-mcp-adv">
            <summary>Shared token <span class="ar-mcp-adv__aside">— for assistants that can’t ask for approval</span></summary>
            <div class="ar-mcp-step ar-mcp-token">
            <p class="ar-field__hint ar-mcp-token__lead">
              A <strong>shared token</strong> is one secret any assistant can hold. Use it when an
              assistant can’t ask for your approval itself.
            </p>

            <!-- No token yet: choose what it may do, then create it. -->
            <template v-if="!mcpToken">
              <div class="ar-mcp-scopes" role="radiogroup" aria-label="What the assistant may do">
                <label class="ar-mcp-scope-opt" :class="{ 'is-sel': mcpTokenScope === 'read' }">
                  <input v-model="mcpTokenScope" type="radio" value="read" name="ar-mcp-scope" />
                  <span class="ar-mcp-scope-opt__body">
                    <strong>Read only</strong>
                    <small>The assistant can look things up. It can never change anything.</small>
                  </span>
                </label>
                <label
                  class="ar-mcp-scope-opt"
                  :class="{ 'is-sel': mcpTokenScope === 'write', 'is-off': !mcpWritesAvailable }"
                >
                  <input v-model="mcpTokenScope" type="radio" value="write" name="ar-mcp-scope" :disabled="!mcpWritesAvailable" />
                  <span class="ar-mcp-scope-opt__body">
                    <strong>Read and write</strong>
                    <small v-if="mcpWritesAvailable">Can also write, organise and trash — always within the choice above.</small>
                    <small v-else>Choose Write above to offer this.</small>
                  </span>
                </label>
              </div>
              <div class="ar-mcp-token__actions">
                <button type="button" class="ar-btn" :disabled="mcpTokenBusy" @click="createMcpToken">
                  {{ mcpTokenBusy ? 'Creating…' : 'Create Connection Token' }}
                </button>
              </div>
            </template>

            <!-- Just created: the one and only sighting of the secret. -->
            <div v-if="mcpTokenPlain" class="ar-mcp-token__once">
              <div class="ar-mcp-token__row">
                <code class="ar-mcp-token__value">{{ mcpTokenPlain }}</code>
                <button type="button" class="button button-small" @click="copyMcpTokenPlain">
                  {{ mcpTokenCopied ? 'Copied' : 'Copy' }}
                </button>
              </div>
              <p class="ar-field__hint">
                <strong>Shown once.</strong> Copy it now — Agentimus keeps only a fingerprint, so it
                cannot show it again. Lost it? Rotate and get a new one.
              </p>
            </div>

            <!-- A token exists: it has its row in the roster above, so this is
                 only the two dangerous buttons. -->
            <template v-if="mcpToken">
              <p class="ar-field__hint">
                A shared token is active — see it in <strong>Connected assistants</strong> above.
                Rotating gives you a fresh secret and ends every connection using the old one.
              </p>
              <div class="ar-mcp-token__actions">
                <button type="button" class="ar-btn ar-btn--ghost" :disabled="mcpTokenBusy" @click="confirmRotateMcpToken">Rotate Token</button>
                <button type="button" class="ar-btn ar-btn--danger" :disabled="mcpTokenBusy" @click="confirmRevokeMcpToken">Revoke Token</button>
              </div>
            </template>
            <p v-if="mcpTokenError" class="ar-field__hint ar-mcp-key__err" role="alert">{{ mcpTokenError }}</p>
            <p v-if="mcpToken && !mcpTokenPlain" class="ar-field__hint">
              Setup lines that need the secret itself can only show it at creation.
              Rotate for a fresh one — every connection using the old token ends when you do.
            </p>
            <div v-if="mcpTokenPlain" class="ar-mcp-cards">
              <div v-for="card in mcpConnectCards.filter((c) => c.deeplink)" :key="card.key" class="ar-mcp-card">
                <h4 class="ar-mcp-card__title">{{ card.label }} <span class="ar-mcp-card__kind">one-click, with this token</span></h4>
                <div class="ar-mcp-card__copyrow">
                  <a class="ar-btn ar-btn--ghost ar-mcp-card__deeplink" :href="card.deeplink">{{ card.deeplinkLabel }}</a>
                </div>
              </div>
            </div>
          </div>

          </details>

          <!-- The per-client path: one application password per tool, for owners
               who want to revoke tools individually. Its own fold — it carries a
               four-step setup, and burying that under a shared summary made one
               fold look like two features wearing the same coat. -->
          <details class="ar-mcp-adv">
            <summary>Application passwords <span class="ar-mcp-adv__aside">— one key per assistant</span></summary>
          <div class="ar-mcp-step ar-mcp-apppw">
            <p class="ar-field__hint">
              A separate WordPress application password per assistant. More to manage, but you can
              revoke one assistant without disturbing the others.
            </p>

            <div class="ar-mcp-step">
              <p class="ar-mcp-step__head"><span class="ar-mcp-step__n" aria-hidden="true">1</span>Pick your AI tool</p>
              <div class="ar-rev-tabs ar-mcp-tabs" role="tablist" aria-label="AI tool">
                <button
                  v-for="c in mcpClients"
                  :key="c.key"
                  type="button"
                  class="ar-rev-tab"
                  :class="{ 'is-active': mcpClient === c.key }"
                  role="tab"
                  :aria-selected="mcpClient === c.key"
                  @click="pickMcpClient(c.key)"
                >{{ c.label }}</button>
              </div>
            </div>

          <div class="ar-mcp-step">
            <p class="ar-mcp-step__head">
              <span class="ar-mcp-step__n" aria-hidden="true">2</span>Give it a key
              <span v-if="mcpAppPw.available" class="ar-mcp-scope">
                — signs in as <strong>{{ mcpUsername }}</strong>, whole REST API
                <button
                  type="button"
                  class="ar-mcp-key__whybtn ar-mcp-key__whybtn--info"
                  aria-label="What that means, and how to stay safe"
                  v-tip="`What that means, and how to stay safe`"
                  @click="mcpScopeOpen = true"
                >?</button>
              </span>
            </p>
            <div v-if="mcpAppPw.available" class="ar-mcp-key">
              <div class="ar-mcp-key__paths">
                <!-- The normal path: mint a fresh key. The name is REQUIRED and
                     belongs to WordPress's password record — it's how Agent
                     access attributes calls and how you revoke just this tool. -->
                <div class="ar-mcp-key__path">
                  <p class="ar-mcp-key__pathlabel">
                    Create a fresh key
                    <span v-if="mcpKeyWarn" class="ar-mcp-key__taken" role="alert">
                      That Name Is Taken.
                      <button
                        type="button"
                        class="ar-mcp-key__whybtn"
                        aria-label="Why, and what to do"
                        v-tip="`Why, and what to do`"
                        @click="mcpKeyWarnOpen = true"
                      >?</button>
                    </span>
                  </p>
                  <div class="ar-mcp-key__row">
                    <input
                      v-model="mcpKeyName"
                      type="text"
                      class="ar-input ar-mcp-key__name"
                      aria-label="Name for the new key (required)"
                      placeholder="Name, e.g. Claude Code"
                      @input="onMcpKeyNameInput"
                    />
                    <button
                      type="button"
                      class="ar-btn ar-mcp-key__create"
                      :disabled="mcpKeyCreating || !mcpKeyName.trim()"
                      v-tip="mcpKeyName.trim() ? '' : 'Give the key a name first'"
                      @click="createMcpKey"
                    >{{ mcpKeyCreating ? 'Creating…' : 'Create Key' }}</button>
                  </div>
                  <p class="ar-field__hint">
                    Makes a new application password with this name — the name is how you’ll
                    spot the tool in <strong>AI Access → History</strong>, and revoke it alone later.
                  </p>
                </div>
                <!-- The rare path: a password saved at creation time (WordPress
                     never shows one again). The name field doesn't apply here. -->
                <div class="ar-mcp-key__path">
                  <p class="ar-mcp-key__pathlabel">Or paste one you saved</p>
                  <div class="ar-mcp-key__row">
                    <span class="ar-mcp-key__pastewrap">
                      <input
                        v-model="mcpPassword"
                        type="text"
                        class="ar-input ar-mcp-key__paste"
                        placeholder="xxxx xxxx xxxx xxxx xxxx xxxx"
                        autocomplete="off"
                        spellcheck="false"
                        aria-label="Existing application password"
                      />
                      <button
                        v-if="mcpPassword"
                        type="button"
                        class="ar-mcp-key__copy"
                        :class="{ 'is-copied': mcpKeyCopied }"
                        :aria-label="mcpKeyCopied ? 'Copied' : 'Copy the key'"
                        v-tip="mcpKeyCopied ? 'Copied' : 'Copy the key'"
                        @click="copyMcpKey"
                      >
                        <svg v-if="!mcpKeyCopied" viewBox="0 0 24 24" width="14" height="14" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="9" y="9" width="11" height="11" rx="2" /><path d="M6 15H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h8a2 2 0 0 1 2 2v1" /></svg>
                        <svg v-else viewBox="0 0 24 24" width="14" height="14" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M4 12.5 9.5 18 20 6.5" /></svg>
                      </button>
                    </span>
                  </div>
                  <p class="ar-field__hint">
                    WordPress shows a password only at the moment it is created. If you kept one —
                    in a password manager, usually — paste it here and the setup below completes
                    at once. It keeps the name it was created under, so the name field on the
                    left does not apply to it.
                  </p>
                </div>
              </div>
              <p v-if="mcpKeyError" class="ar-field__hint ar-mcp-key__err" role="alert">{{ mcpKeyError }}</p>
              <p v-else-if="mcpKeyCreated" class="ar-field__hint" role="status">
                Key “{{ mcpKeyCreated }}” created for <strong>{{ mcpUsername }}</strong> and filled
                into the setup below — copy it now, this is the only time your site shows it.
                Nothing is stored in this page or the plugin.
              </p>
            </div>
            <p v-else class="ar-field__hint">
              This site cannot issue <strong>application passwords</strong>. WordPress turns them off
              on sites without HTTPS, and some security plugins disable them. Without them, AI tools
              have no way to sign in here, so connecting will not work until that changes.
            </p>
          </div>

          <!-- ③ the setup, one button. The raw config stays a click away rather
               than dominating the card — most people just paste it on. -->
          <div class="ar-mcp-step">
            <p class="ar-mcp-step__head"><span class="ar-mcp-step__n" aria-hidden="true">3</span>Copy the setup</p>
            <div class="ar-mcp-copyrow">
              <button
                type="button"
                class="ar-btn ar-mcp-copybtn"
                :disabled="!mcpAuthB64"
                v-tip="mcpAuthB64 ? '' : 'Create or paste a key in step 2 first'"
                @click="copyMcpSnippet"
              >
                {{ mcpSnippetCopied ? 'Copied ✓' : mcpCopyLabel }}
              </button>
              <button type="button" class="ar-linkbtn ar-linkbtn--act" @click="mcpSnippetOpen = !mcpSnippetOpen">
                {{ mcpSnippetOpen ? 'Hide the Configuration ▴' : 'Show What This Copies ▾' }}
              </button>
            </div>
            <p v-if="!mcpAuthB64 && mcpAppPw.available" class="ar-field__hint">
              Unlocks when step 2 has a key — everything else is already written with your
              site’s real values. (The preview shows a <code>&lt;KEY&gt;</code> placeholder
              where the key will go.)
            </p>
            <p v-else class="ar-field__hint">{{ mcpSnippetHint }}</p>
            <div v-show="mcpSnippetOpen" class="ar-mcp-snippet">
              <pre class="ar-about-snippet ar-mcp-snippet__code"><code>{{ mcpSnippet }}</code></pre>
              <button type="button" class="button button-small ar-mcp-snippet__copy" @click="copyMcpSnippet">
                {{ mcpSnippetCopied ? 'Copied' : 'Copy' }}
              </button>
            </div>
          </div>

          <!-- ④ proof. The same call the AI tool will make, from this browser,
               cookie-free — so a pass means the server and the key both work. -->
          <div class="ar-mcp-step">
            <p class="ar-mcp-step__head"><span class="ar-mcp-step__n" aria-hidden="true">4</span>Check it works</p>
            <div class="ar-mcp-test">
              <button
                type="button"
                class="ar-btn ar-btn--ghost"
                :disabled="mcpTestRunning || !mcpAuthB64"
                v-tip="mcpAuthB64 ? '' : 'Create or paste a key in step 2 first'"
                @click="runMcpTest"
              >{{ mcpTestRunning ? 'Testing…' : 'Test the Connection' }}</button>
            </div>
            <ul v-if="mcpTestChecks.length" class="ar-mcp-test__list" role="status">
              <li v-for="(c, i) in mcpTestChecks" :key="i" :data-state="c.state">
                <span class="ar-mcp-test__mark" aria-hidden="true">{{ c.state === 'ok' ? '✓' : '✕' }}</span>
                {{ c.label }}<template v-if="c.note"> — {{ c.note }}</template>
              </li>
            </ul>
            <p v-if="mcpTestChecks.length && !mcpTestRunning" class="ar-field__hint">
              This tests the server and the key from your browser — the same call your AI tool
              makes. What it can’t see is the tool’s own side: the config file and a restart.
              Every real call lands under <AppLink to="#agent-access">AI Access → History</AppLink>, attributed to
              the user and key it signed in with.
            </p>
          </div>
          </div>
          </details>

          <!-- The raw facts, for the 1% who need them. -->
          <details class="ar-mcp-adv">
            <summary>Advanced <span class="ar-mcp-adv__aside">— transport &amp; sign-in</span></summary>
            <p class="ar-field__hint">
              Transport: <strong>Streamable HTTP</strong> (MCP). Sign-in, in the order the server
              tries them: an <strong>approved connection</strong> (OAuth 2.1 with PKCE), the
              <strong>shared token</strong> as a Bearer header, or an
              <strong>application password</strong> over HTTP Basic. A stdio-only tool needs a
              bridge — see the setup steps for “Something else”.
            </p>
          </details>
        </div>
      </section>

    <ConnectWizard
      v-if="connectOpen"
      :api="api"
      :endpoint="mcpServer.endpoint || ''"
      :token="mcpTokenPlain"
      :grants="oauthGrants"
      :access-choice-count="accessChoices.length"
      @close="connectOpen = false"
      @connected="onConnected"
      @change-access="connectChangeAccess"
    />

    <!-- The key-scope explainer — the step-2 head states the fact, this carries
         what it means and how to stay safe. -->
    <!-- "See what this allows": a dialog, because the full list is long (his call 12-02). -->
    <Teleport to="body">
      <transition name="ar-modal">
        <div v-if="allowsOpen" class="ar-modal" @click.self="allowsOpen = false">
          <div
            ref="allowsPanel"
            class="ar-modal__panel ar-allows-modal"
            role="dialog"
            aria-modal="true"
            aria-labelledby="ar-allows-title"
            tabindex="-1"
          >
            <div class="ar-modal__head">
              <h2 id="ar-allows-title" class="ar-modal__title">What {{ allowsLevel === 'read' ? 'Read' : 'Write' }} Allows</h2>
              <p class="ar-modal__lead"><template v-if="allowsLevel === 'write'">Everything in Read, plus the changes below. </template>This is the most any connection gets. <em>Change Access</em> on a connection gives it less.</p>
            </div>
            <div class="ar-allows-modal__body">
            <p v-if="!accessReads.length" class="ar-field__hint">Loading…</p>
            <template v-else>
              <p class="ar-allows__head">Agents can read</p>
              <ul class="ar-allows__items">
                <li v-for="g in accessReads" :key="g.key"><strong>{{ g.label }}</strong><span>{{ g.about }}</span></li>
              </ul>
              <template v-if="allowsLevel !== 'read'">
                <p class="ar-allows__head">And change</p>
                <ul class="ar-allows__items">
                  <li v-for="b in accessChoices" :key="b.key" :class="{ 'is-off': extraOn(b.key) === false }">
                    <strong>{{ b.label }}</strong><span>{{ b.about }}</span>
                    <em v-if="extraOn(b.key) === false" class="ar-allows__tag">Off · turn on in Extras</em>
                  </li>
                </ul>
              </template>
            </template>
            </div>
            <div class="ar-modal__actions">
              <button type="button" class="ar-btn ar-btn--ghost" @click="allowsOpen = false">Close</button>
            </div>
          </div>
        </div>
      </transition>
    </Teleport>
    <Teleport to="body">
      <transition name="ar-modal">
        <div v-if="mcpScopeOpen" class="ar-modal" @click.self="mcpScopeOpen = false">
          <div
            ref="scopePanel"
            class="ar-modal__panel ar-modal__panel--confirm"
            role="dialog"
            aria-modal="true"
            aria-labelledby="ar-mcp-scope-title"
            tabindex="-1"
          >
            <div class="ar-modal__head">
              <h2 id="ar-mcp-scope-title" class="ar-modal__title">One Key, the Whole REST API</h2>
              <p class="ar-modal__lead">
                An application password signs in as <strong>{{ mcpUsername }}</strong> everywhere
                WordPress’s REST API goes — it isn’t scoped to this server. That’s how WordPress
                works, not something Agentimus can change.
              </p>
              <p class="ar-modal__lead">
                So: give each AI tool its own key, named after it — then you can revoke one tool
                without touching the others, under <strong>Users → Profile → Application
                Passwords</strong>. For extra margin, create a dedicated user with only the
                permissions the tool needs, and mint the tool’s key signed in as that user.
              </p>
            </div>
            <div class="ar-modal__actions">
              <button type="button" class="ar-btn ar-btn--ghost" @click="mcpScopeOpen = false">Close</button>
            </div>
          </div>
        </div>
      </transition>
    </Teleport>

    <!-- Change access: Everything, or the boxes ticked. The site's switches stay
         the ceiling either way, and only this screen can change it. -->
    <Teleport to="body">
      <transition name="ar-modal">
        <div v-if="accessEdit" class="ar-modal" @click.self="accessEdit = null">
          <div
            ref="accessPanel"
            class="ar-modal__panel ar-modal__panel--confirm"
            role="dialog"
            aria-modal="true"
            aria-labelledby="ar-access-title"
            tabindex="-1"
          >
            <div class="ar-modal__head">
              <h2 id="ar-access-title" class="ar-modal__title">What {{ accessEdit.name }} May Do</h2>
              <p class="ar-modal__lead">
                Always within what your settings above let agents do. It can always read.
              </p>
            </div>
            <!-- The boxes scroll; Save and Cancel stay in view on a short screen. -->
            <div class="ar-modal__body">
              <div class="ar-modal__scroll">
                <div class="ar-access" role="radiogroup" aria-label="Access">
                  <label class="ar-mcp-scope-opt" :class="{ 'is-sel': accessEdit.preset === 'everything' }">
                    <input v-model="accessEdit.preset" type="radio" value="everything" name="ar-access-preset" />
                    <span class="ar-mcp-scope-opt__body">
                      <strong>Everything</strong>
                      <small>All that your settings allow agents, and it follows when you change them.</small>
                    </span>
                  </label>
                  <label class="ar-mcp-scope-opt" :class="{ 'is-sel': accessEdit.preset === 'some' }">
                    <input v-model="accessEdit.preset" type="radio" value="some" name="ar-access-preset" />
                    <span class="ar-mcp-scope-opt__body">
                      <strong>Only some things</strong>
                      <small>Reading, plus the boxes you tick.</small>
                    </span>
                  </label>
                  <div v-if="accessEdit.preset === 'some'" class="ar-access__boxes">
                    <label v-for="b in accessChoices" :key="b.key" class="ar-access__box">
                      <input v-model="accessEdit.boxes" type="checkbox" :value="b.key" />
                      <span><strong>{{ b.label }}</strong><small>{{ b.about }}</small></span>
                    </label>
                  </div>
                </div>
                <p v-if="accessError" class="ar-field__hint ar-mcp-key__err" role="alert">{{ accessError }}</p>
              </div>
            </div>
            <div class="ar-modal__actions">
              <button type="button" class="ar-btn ar-btn--ghost" @click="accessEdit = null">Cancel</button>
              <button type="button" class="ar-btn" :disabled="accessBusy" @click="saveAccess">
                {{ accessBusy ? 'Saving…' : 'Save' }}
              </button>
            </div>
          </div>
        </div>
      </transition>
    </Teleport>

    <!-- The duplicate-key-name explainer — the inline flag says what, this says why
         and what to do. Small confirm-size shell, doc-level Esc like every dialog. -->
    <Teleport to="body">
      <transition name="ar-modal">
        <div v-if="mcpKeyWarnOpen" class="ar-modal" @click.self="mcpKeyWarnOpen = false">
          <div
            ref="keyWarnPanel"
            class="ar-modal__panel ar-modal__panel--confirm"
            role="dialog"
            aria-modal="true"
            aria-labelledby="ar-mcp-taken-title"
            tabindex="-1"
          >
            <div class="ar-modal__head">
              <h2 id="ar-mcp-taken-title" class="ar-modal__title">That Name Is Taken</h2>
              <p class="ar-modal__lead">{{ mcpKeyWarn }}</p>
            </div>
            <div class="ar-modal__actions">
              <button type="button" class="ar-btn ar-btn--ghost" @click="mcpKeyWarnOpen = false">Close</button>
            </div>
          </div>
        </div>
      </transition>
    </Teleport>
</template>
