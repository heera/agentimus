=== Agentimus – AI SEO, llms.txt & MCP for AI Agents ===
Contributors: heera
Tags: ai-agents, mcp, agent-readiness, llms-txt, ai-seo
Requires at least: 6.0
Tested up to: 7.2
Requires PHP: 7.4
Stable tag: 1.64.8
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Make your site agent-ready: AI SEO (AEO/GEO), llms.txt & bot control — be found, read & cited by AI — and write, edit & publish via MCP.

== Description ==

Agentimus is an all-in-one AI SEO plugin for the age of AI agents — AEO (Answer Engine Optimization) and GEO (Generative Engine Optimization) in one place. It does two things.

**It makes your site legible and citable.** It helps AI assistants like ChatGPT, Claude and Perplexity find your site, read it correctly and cite it in your own words — and shows you which AI bots are visiting. **You don't need to understand AI or web standards:** a setup wizard walks you through it in about a minute, then it runs on its own.

**And it lets the AI tools you already use operate your site.** Turn on the built-in Model Context Protocol (MCP) server and Claude Code, Claude Desktop, Cursor or Codex can read your reports and — at the level you choose — **draft, edit and publish posts**. It is all off by default. Prefer wp-admin? A built-in **writing assistant** drafts and revises posts there.

By default it makes no outbound requests, collects no analytics and logs no IP addresses — everything runs on your own site. Three optional features change that only when you switch them on: **Citation checks**, **Verify bot identities** and **Store IP addresses**, each disclosed in full under *External services*.

**📖 Full documentation** — a plain-English manual and developer reference, step-by-step guides for every feature: https://heera.github.io/agentimus/

**One screen that says what needs you**

* **Findings** — everything open across your site in one ranked list: pages losing a click they already earn, and anything the setup checks caught — ordered by what each costs you, every row carrying the button that lands on the fix. The nav count only measures work you can act on.
* **Your Content** — one row per post, page or product: what it is found for, whether it answers that, and anything else it needs. Set aside anything never meant to be quoted and it stays listed, not silently dropped.

**With an SEO plugin — or instead of one**

* **No SEO plugin? You don't need one.** Agentimus covers the search basics: per-page SEO titles, social share cards (Open Graph), canonical links, meta descriptions, and an XML sitemap carrying the last-changed dates core's own leaves out.
* **Already running Yoast, Rank Math, SEOPress, AIOSEO or The SEO Framework?** It steps aside on every overlapping surface — titles, cards, schema, sitemap — so no tag prints twice. Beside Yoast or Rank Math, you can let Agentimus handle SEO.

**Operate your site from your AI agent (MCP) — opt-in**

* **A Model Context Protocol server on your own site** — one switch runs an MCP server at `/wp-json/agentimus/v1/mcp`; the library ships with the plugin, nothing extra to install.
* **Connect by approving, not by pasting keys** — a short wizard, then the assistant asks *you* on your own site: **Allow**, or **Allow Less**. Each connection has its own access, **Pause** and **Disconnect**. OAuth 2.1 with PKCE, no third party; a **shared token** covers clients that can't ask.
* **Read your site's data** — score, AI traffic, request log, Site Health, updates, comments, page previews — and your llms.txt, discovery and agent card as readable **resources**.
* **Draft, edit and publish posts — at the level you choose** — at **Write**, an agent can create and edit posts and pages fully dressed (categories, tags, featured image, AI topics and descriptions), apply Readiness fixes, organise terms and media, and trash or restore posts. An extra, **Publish without your review**, lets it publish and schedule; otherwise it leaves drafts.
* **Your rules, other plugins' abilities** — agents read your saved **skills** first. Other plugins' abilities run only once you turn them on.
* **Safe by construction** — every write runs as the signed-in user and shows in **AI Access → History**. Below Write, write tools do not exist. Plugin files, users, keys and the site address stay off limits; scripts are refused; nothing is deleted for good.

**Write with AI in wp-admin — the built-in assistant (opt-in)**

* **Idea → article in the editor** — the **Ask AI** bar sits at the bottom of the post: describe what you want, shape the outline it puts in the post, then **Generate Article**. A length you name is kept, and it names no company you did not. Nothing is saved until you save, and it never publishes.
* **Ask AI — a block, a selection, or the whole post** — rewrite the block you're in, change several with one instruction, or ask for a change to the whole post. Answers land in the post, each with an Undo. Blocks that need no change are never touched.
* **Images where you write** — alt-filled placeholders in drafts, **Generate image from the alt text** on every image block, a **Featured image (AI)** panel — or pick from your library. Runs on WordPress's built-in AI Client (7.0+); Agentimus never sees your key, and every AI button hides until a provider is set up.

**Tell your team — and announce what you publish**

* **Reports where you already look (opt-in)** — send Agentimus's reports to Telegram, Slack, Discord, a Google Sheet or any address of your own. Choose the moments that matter: a new finding, an unfamiliar bot, the weekly digest. Every service stays yours, and nothing is sent until you switch it on.
* **Announce a new post (opt-in)** — Agentimus offers the words for X and LinkedIn; you approve them or edit them first. Each connection is an app you own, so the post comes from you, not from us.

**Control — who may use your content**

* **robots.txt content-signals + AI-training blocklist** — declare your content-usage policy and block model-training crawlers (GPTBot, CCBot, ClaudeBot, Google-Extended, Bytespider, …) by name, while leaving read/cite bots free.
* **Block scanners & scrapers (opt-in hard block)** — robots rules are a polite request; this enforces them, returning 403 to the user-agents on your denylist. Your **always-allowed** list is never blocked: pre-trust well-known assistants with one click, search engines are recognised automatically, and SSL renewals stay reachable.
* **Exposure controls (opt-in, all OFF by default)** — switches that close what stock WordPress reveals to anonymous crawlers: username enumeration, author archives, the WordPress version, the auto-generated `<head>` discovery links, and XML-RPC. Signed-in admins and the block editor are never affected. Exposure hygiene, not a firewall.

**Visibility — who is reading you**

* **Report** — what AI did on your site between any two dates: reads, visits from AI answers, and where you stand.
* **Agent activity log** — which AI crawlers and agents actually fetch your content and endpoints (GPTBot, Claude, Perplexity, Googlebot, …), recorded first-party, with no IP logging by default.
* **Activity to review** — a nav-bar queue surfaces clients worth a second look, with one-click **Block** or **Allow**. Nothing is blocked unless you say so.
* **Request Log** — every recorded request, one row each — or grouped into visits, so an assistant answering a question stands apart from a crawl. Filter by client, endpoint, network, user-agent and date.
* **Agent Access** — who *authenticates and acts*: assistants approved, keys created or revoked, abilities run, requests refused. A record, not a guard — it names the key, never the person.
* **Traffic from AI** — the real visitors an AI assistant sent you, day by day, by assistant and landing page — aggregate counts only, never a row for one person, no IP. An opt-in **CDN mode** keeps counts accurate behind a cache.
* **Sales from AI** — on a WooCommerce or FluentCart shop, what the buyers AI assistants sent spent, by assistant and landing page, read from where the shop already records each buyer came from. No tracking of its own.
* **Edge traffic (Cloudflare, opt-in)** — what Cloudflare answered or blocked before your server saw the request: cache hits and edge blocks no server-side log can see. It warns when the edge disagrees with your policy.
* **You decide how long it's kept** — retention, nightly auto-delete and a hard size cap, so the log never outgrows your host.
* **Citation checks (opt-in)** — track **each brand, product or person you choose** across ChatGPT, Perplexity, Gemini and Claude: whether it is **mentioned, linked, and how it ranks against rivals**. Off by default; **bring your own API key** (the one feature that makes an outbound request — see *External services*).

**Classic search, measured — Bing & Google (opt-in)**

* **Search Performance & Opportunities** — connect Bing Webmaster Tools and/or Google Search Console (a key held on your own server, no third-party proxy) and see what people searched, how often you appeared, and which pages sit one improvement from page one. Every number is the engine's own, never estimated; probe traffic is named, not blended in.
* **In the index — Google's and Bing's** — whether the indexes behind AI Overviews, Gemini, ChatGPT search and Copilot hold your pages: the whole site in rotation, every verdict in the engine's own words, problems grouped with deep links to the fix, any page re-checked live — plus week-on-week trend, Google Discover, and your registered sitemap's health.

**Content — clean, machine-readable output**

* **Markdown delivery** — request any page as clean markdown by appending `.md` to its URL. An `Accept: text/markdown` mode also exists for sites with no CDN or page cache in front; it is off by default.
* **/llms.txt** & **/llms-full.txt** — an [llmstxt.org](https://llmstxt.org) index of your pages, topics and recent posts, plus a full-text edition an agent ingests in one request.
* **JSON-LD** — WebSite + Person/Organization, plus BlogPosting, BreadcrumbList and lists on posts. **Defers to Yoast, Rank Math, SEOPress, AIOSEO and The SEO Framework**, so never duplicate schema.
* **Topics for AI** — say what each post is about in plain words; they become the JSON-LD `keywords` and a line in the page's `.md`. Type your own or fill them from tags and categories. Nothing shows on the page.
* **AI description** — a one-line summary per post; it becomes the JSON-LD `description`, the lead of its `.md`, and its `<meta name="description">` unless an SEO plugin owns it. Blank uses the excerpt; a sub-switch keeps it out of your `<head>`.
* **XML sitemap** — with no SEO plugin, Agentimus serves your sitemap at `/wp-sitemap.xml` and advertises it in robots.txt and llms.txt; with one, it links theirs.
* **Change feed** — `/agentimus-changes.json` lists added, updated and removed pages (with `?since=`), so an assistant re-checks only what changed.

**Identity & contact**

* **Author / site identity** — a profile sentence, expertise topics, linked profiles (`sameAs`) and the software you made feed llms.txt and JSON-LD — the highest-signal lines for agent retrieval.
* **security.txt** — optionally publish an RFC 9116 disclosure contact at `/.well-known/security.txt`.

**Readiness report**

* A one-screen score of how machine-readable your site is, with a plain-English checklist of what's enabled and what's still missing.
* **See what AI reads** — the exact JSON-LD *and* Markdown an AI agent receives for the site or any page, then copy it. It shows what would ship even when the feature is off, and a matching preview sits in the post editor.
* **Readability tips** — as you write, a panel flags what makes a page hard to read, section and quote: thin content, missing headings, no opening summary, a nav-heavy page, images without alt text. Editor-only — nothing shows to visitors.

**Machine discovery (forward-looking)**

The conventions the agent ecosystem is converging on, with identity, capabilities and APIs in one predictable place:

* **/.well-known/discovery.json** — an owner-curated document describing the site's identity, capabilities, APIs and agent cards. Other plugins declare themselves through one hook.
* **/.well-known/agent-card.json** and **/.well-known/mcp.json** — an A2A agent card and an MCP manifest, generated for you.
* **Standards-aligned `.well-known` endpoints** — an RFC 9727 `api-catalog`, plus — *only when the capability exists* — an MCP server card and an Agent Skills index. **Response signing** (RFC 9421 / Web Bot Auth) uses an Ed25519 key that never leaves your server.
* **WordPress Abilities API** — the same read-only tools are registered as abilities, each gated by the capability of its screen, so WordPress's built-in AI can read them. An off-by-default switch adds the write abilities.
* **Zero-config auto-discovery** — reads your REST namespaces, public post types and the Abilities API, so a site is described even when no plugin declares itself. The **Discovery Hub** shows what an agent sees.

**Why it's useful**

Most tools cover one slice — an llms.txt file, a bot blocker, or structured data — and count bots by name. Agentimus checks who is really there, shows each request and page, records what was refused, and tells you what's still missing.

== Installation ==

1. Upload the `agentimus` folder to `/wp-content/plugins/`, or install via Plugins → Add New.
2. Activate the plugin.
3. A setup wizard opens automatically on your first visit to the admin and walks you through your identity and content choices in about a minute. After that everything runs on its own — open **Agentimus** any time to review the readiness report or adjust settings.

== Frequently Asked Questions ==

= Where is the documentation? =

The full documentation — a plain-English user manual and a developer reference — is at https://heera.github.io/agentimus/. It has step-by-step guides for every feature, plus the hooks, filters and endpoints for developers.

= Do I need to be technical to use this? =

No. A setup wizard opens automatically the first time you visit the admin and walks you through everything in about a minute — you write a sentence about who you are and tick what AI assistants may read. Everything else runs on its own, and you can change any of it later.

= What does Agentimus change on my site? Will my visitors notice? =

Nothing your visitors see changes — there's no new front-end script, style or layout. Behind the scenes it publishes machine-readable files and signals (like llms.txt and a discovery document) that only AI assistants and crawlers read. It also stands down automatically next to SEO plugins, so it won't duplicate or fight your existing setup.

= What's the quickest way to set this up for my site? =

Activate Agentimus and run the one-minute setup wizard — that covers most sites. Then, depending on what you do:

* **Consultant, freelancer or personal brand:** fill in your Identity — your name, a one-sentence bio, your expertise topics, and links to your other profiles. That's the highest-signal information an AI assistant uses to describe and cite you correctly.
* **Business or agency:** set the entity type to Organization, list the services you offer, and add a contact email so an agent can point enquiries the right way.
* **Blog or publisher:** the defaults are already right — your posts and pages flow into llms.txt automatically. Just add a profile sentence so an assistant knows whose site it is.

Whatever your case, the Readiness report always tells you the single next thing worth improving.

= Does Agentimus make external requests or send my data anywhere? =

By default, no — Agentimus makes no outbound HTTP requests out of the box, sends nothing to any external service, collects no analytics or telemetry, and stores the agent-activity log in your own database with no IP addresses. (One opt-in setting, *Store IP addresses for flagged clients*, can store IPs locally for flagged crawlers only — off by default; see *External services*.) Two opt-in features go outbound. **Verify bot identities** makes DNS lookups and downloads, once a day, the crawler-IP lists that bot operators publish (Google, OpenAI, Perplexity, …) so impostors can be caught; when a request arrives carrying a Web Bot Auth signature, it also fetches that operator's public key file so the signature can be checked on your own server. Only those public files are fetched, and nothing about your site is sent. **The other is the optional citation checks feature:** if you enable it and add your own API key, Agentimus queries the AI provider(s) you chose (OpenAI, Perplexity, Gemini and/or Anthropic) to check whether they mention and cite you — only for the engines you turn on, and only when a check runs (on demand or on your schedule). Your keys stay on your server and nothing else is sent anywhere. See *External services* for the full disclosure. The discovery document includes a `$schema` value that *identifies* the document format (the same way a schema.org URL identifies a vocabulary); it is a label in the output, never fetched. The one place a request is made is the optional "Test the Live Site" self-check on the readiness report — and that runs in *your browser*, fetching your own public URLs only when you click it; the server itself still makes no request.

= Do I need an SEO plugin alongside Agentimus? =

No. With no SEO plugin installed, Agentimus covers the search essentials itself: per-page SEO titles (an "SEO title" field in the editor), Open Graph/X share cards, canonical links, meta descriptions, and an XML sitemap with last-changed dates. Each has its own switch under Settings → Search & Sharing → Search basics. If you install an SEO plugin later, Agentimus notices on the next page load and steps aside on everything the plugin owns — your per-page values are kept, and everything returns if that plugin leaves.

= Does this conflict with my SEO plugin? =

No. When Yoast, Rank Math, SEOPress, AIOSEO or The SEO Framework is active, Agentimus stands down on every overlapping surface — JSON-LD, SEO titles, share cards, canonicals, meta descriptions and the sitemap — automatically, so nothing is ever emitted twice. Beside Yoast or Rank Math you can choose the reverse: Agentimus prints those tags and switches theirs off. The AI-facing endpoints (llms.txt, markdown twins, the discovery documents) don't overlap with SEO plugins and keep working the same either way.

= My robots.txt rules aren't showing. =

If a static `robots.txt` file exists at your site root, or your CDN serves its own, it overrides WordPress's virtual robots.txt. The readiness report flags this. Remove the static file to let Agentimus manage the rules.

= An SEO audit tool says my robots.txt is invalid. =

Some audit tools flag the `Content-Signal:` line Agentimus adds. The line is valid: the robots.txt standard (RFC 9309) tells parsers to ignore any field they don't recognise, so every crawler still reads the rest of your file exactly as written. The tool is behind the standard, not your site. Nothing to fix.

= I turned something on but nothing seems to happen — is it broken? =

Almost always it's working — here's how to confirm. The generated AI files are cached for up to an hour, so a change may not show instantly: open the file directly (for example `yoursite.com/llms.txt`) and refresh. The Readiness report's **Test the Live Site** button fetches your real URLs from your browser and shows exactly what an agent receives — including anything your CDN is caching. If a file still isn't appearing, check that a static file or your CDN isn't overriding it (the report flags a static robots.txt, for instance).

= How do I tell AI not to train on my content? =

Set **Allow AI training** to off under Settings → Bots → Crawler Policy. That one switch publishes your choice in three places at once, so a crawler that ignores one still sees the others:

1. **robots.txt** — a `Content-Signal: … ai-train=no` line (advisory).
2. **A response header** on your pages — `tdm-reservation: 1` (the W3C TDM Reservation Protocol), which reaches bots that never read robots.txt.
3. **An opt-out file** at `/.well-known/tdmrep.json` — the recognized, machine-readable reservation, relevant under EU text-and-data-mining rules.

The header and file are on by default and can be toggled per channel under "Published beyond robots.txt". You can optionally also send the non-standard `X-Robots-Tag: noai, noimageai` (off by default, honored by some platforms) and link an AI-usage policy URL.

**Important — these are signals, not a wall.** robots.txt, the header and tdmrep.json are standardized *requests* that compliant crawlers honor; they do not forcibly stop a bot. To actually refuse a crawler with a `403`, add it to the crawler list or use scanner blocking (Crawler policy → Block specific crawlers / Block scanners), which Agentimus enforces at its generated endpoints.

= Can I block only specific AI bots? =

Yes — list them under **Block specific crawlers**. That writes a per-name `Disallow: /` to robots.txt for each. The `/.well-known/tdmrep.json` opt-out file and the `tdm-reservation` header are **site-wide** — the standard has no per-bot dial — so per-bot blocking lives in robots.txt (and in scanner blocking for a hard 403), while the file and header carry your overall site-wide choice. (Those site-wide signals are published only when you block AI training; an open site publishes none.)

= Which AI agents are allowed by default? =

Out of the box Agentimus blocks nothing — it's a discovery layer, so every agent is served until you turn on the optional scanner blocking. Even then, an **always-allowed** list keeps trusted clients flowing: the major search engines (Googlebot, Bingbot, DuckDuckBot, Applebot, Yandex) are recognised automatically and never blocked or flagged, and the *AI access* tab shows them read-only so you know exactly what's trusted. You can add well-known AI assistants and answer engines (ChatGPT, Claude, Perplexity, …) with one click, or mark any client **Allow** from the activity review queue. Training crawlers (GPTBot, ClaudeBot, …) are deliberately not on the trust list — those belong to your separate AI-training choice, so trusting them here wouldn't quietly undo an opt-out you may have set.

= Can I see if AI is sending me visitors? =

Yes — the dashboard's "Traffic from AI" card counts real people who landed on your site from an AI assistant (ChatGPT, Perplexity, Gemini, …), detected from the visit's referrer and the `utm_source` tag some AI tools add to their links. It's the mirror of the activity log: that shows bots *reading* your content; this shows AI *bringing you readers*, with a by-source and top-landing-pages breakdown. Like the rest of the log it's first-party and aggregate-only — no IP, no per-visitor records, nothing sent anywhere. Some readers from AI can't be detected (stripped referrers, Google's AI Overviews, cached pages), so read the figure as a floor: at least this many.

= Will Agentimus get my site mentioned by ChatGPT or improve my AI rankings? =

Honestly: it helps with one half of that, not the other. Agentimus makes your site **discoverable and correctly understood** — when an AI assistant looks at your site, it can find your content, read a clean version, and describe you accurately. That is what the plugin controls, and it does it well. But whether an AI **spontaneously mentions you** when someone asks a broad question ("best resources for X") is a matter of **authority and reputation** — earned over time through genuinely notable content that others reference. No plugin, llms.txt, or schema can manufacture that, and any tool promising "instant AI visibility" is overselling. Agentimus makes sure that when authority does bring an agent to your door, nothing is lost in translation.

= Will it slow my site down? =

No. The text endpoints are cached and CDN-friendly; there is no front-end JavaScript or CSS for your visitors (the optional, off-by-default WebMCP bridge adds a tiny script only when you enable it, and it stays inert in browsers without the API). The admin app loads only on the plugin's own screen.

= Does it expose anything private, or let agents change my site? =

No. Agentimus only describes what your site already makes public; it grants no new access. Removing or suppressing an item changes what is *advertised*, not what is reachable — the underlying endpoints behave exactly as before, behind their own authentication.

= Does Agentimus run an MCP server? =

Yes — as an opt-in, on WordPress 6.9 or newer. Turn on the MCP server under **AI Access → Connections** and the AI assistants you already use can talk to your site over the Model Context Protocol and run the same permission-checked tools your admin AI gets — the read-only ones (the ranked findings list, readiness, the pages worth fixing and what each is flagged for, a page’s stored body, the categories and tags your site already uses, the people-vs-machines audience, AI traffic, the request log, edge traffic, search performance and opportunities, Google index answers, bot identification, per-page readability, internal-link suggestions, media search and previews), plus the write tools if you separately allow those (see the next question). It also offers your site's own documents to be *read* rather than run — llms.txt, llms-full.txt, discovery.json and your agent card are listed as MCP resources, so an assistant attaches them the way it attaches a file, and one you have switched off is never offered. Connecting is usually one approval: give the assistant your server address and it asks you for permission on a page served by your own site, where you choose read-only or read-and-write. Claude, ChatGPT and Cursor work this way today (ChatGPT behind its Developer-mode switch); Codex cannot ask, so it takes a shared token you create on the card and send as a Bearer header. A WordPress application password still works too, for one key per tool tied to a specific user. Nothing becomes public — every request signs in, each tool keeps the same permission checks as the admin screens, and every call is recorded under **More → AI Access → History**. Off by default, and everything needed ships with the plugin.

= Can an AI agent write to my site? =

Only if you say so. You choose what agents may do, one level at a time: **Read** changes nothing, and **Write** adds the write tools: draft and edit posts and pages complete with categories, tags and a featured image (searched from your media library by title or alt text, or imported from a URL), change one passage of a page rather than replacing it, describe an image for screen readers and image search — the one in your library, or one sitting inside a page, which is a different fix because the page keeps its own copy of the words — set their AI topics and descriptions, and apply Readiness fixes (a fixed list of safe switches that can only turn documented features on, never loosen a protection). It can also organise categories, tags and media, and move one post at a time to the trash or back, never permanently. Even then, agents can't publish: they leave drafts and pending posts for your review, unless you tick the extra **Publish without your review**. Writes are held to the site’s own quality bar too: the write tools show agents the same readability rules the in-admin assistant drafts to, and every create or update returns the post’s AI-readability grade. Every write runs as the signed-in user — an agent can never do more than that user could in the editor: filing under existing categories, creating new ones, and uploading images each follow that user's own permissions — and every call is recorded under **More → AI Access → History**, attributed to the key that made it.

= Can AI help me write the description, topics and fixes? =

Yes, if you're on WordPress 7.0 and have set up an AI provider under Settings → Connectors. Then **Draft with AI** appears on the AI description field, **Suggest with AI** on the Topics field, and **Fix with AI** on any Readability row that needs work. Agentimus asks *your* AI through WordPress's shared connectors — it never sees or stores your API key, and nothing is sent anywhere if you haven't set a provider up (the buttons simply don't appear). Every suggestion arrives as ordinary editable text in the field: you read it, change it, and save the post yourself. Nothing is written for you.

= Can AI write a whole post for me? =

Yes — the writing assistant is the **Ask AI** bar at the bottom of the block editor. Describe the post, shape the outline it puts in the post, then press **Generate Article**: it writes the title, body, AI description and topics with suggested categories and tags, straight into the post. A length you name is kept, and it names no real company or product you did not. Image placeholders arrive with their alt text ready — fill them from your library, or generate them with AI. The same bar revises: select one block or several, or select nothing to change the whole post, and every answer has an Undo. It needs agents set to **Write** and an AI provider under Settings → Connectors, and it never saves or publishes for you.

= Do citation checks use the AI provider I set up in WordPress? =

No — it needs its own API keys, and that's on purpose. A visibility check is graded on the **sources each engine cited**, and WordPress's shared connectors hand back only the answer text; the list of cited sources is dropped before Agentimus could read it. Reading those sources means talking to each engine's own API, so citation checks keep their own keys (Settings → Reports & Data). They stay on your server and are used for nothing else.

= How do I make my plugin appear in the discovery document? =

Add a single optional action — no dependency, no library. If Agentimus isn't installed the hook simply never fires:

`add_action( 'wpdiscovery_register', function ( $registry ) {`
`    $registry->register( array( 'id' => 'acme', 'title' => 'Acme', 'type' => 'commerce' ) );`
`} );`

Agentimus also fires the product-aliased `agentimus_register`; you may hook either. See `examples/integrate-your-plugin.php` for the full resource schema (capabilities, endpoints, auth, agent cards, MCP tools).

= Which hooks can my plugin use? =

Registration is a single action, but Agentimus exposes more for deeper integrations, grouped by stability:

* **Stable** — frozen at WP_Discovery spec 1.0; build on these: the `wpdiscovery_register` action with its `$registry->register()` / `add_well_known()` API, plus `agentimus_entity_types` and the `agentimus_cache_flushed` action.
* **Extension** — supported output-shaping filters (signatures may evolve between releases): tune the discovery document, MCP/agent surfaces, llms.txt, schema.org, sitemap, REST discovery and security.txt — e.g. `agentimus_envelope`, `agentimus_documents`, `agentimus_mcp`, `agentimus_agent_skills`, `agentimus_well_known_routed`, `agentimus_post_types`, `agentimus_sitemap_exclude_ids`, `agentimus_security_txt`.
* **Internal** — advanced site-owner tuning (Guard, Classifier, Activity, Settings); not a third-party integration surface.

Every hook, with its signature and tier, is catalogued in `examples/all-hooks-reference.php`.

= Is the discovery format an open standard I can read? =

Yes. The discovery document implements the **WP_Discovery Protocol**, an openly-licensed (CC BY 4.0) specification — not a format private to this plugin. Read the spec, the 1.0 JSON Schema and worked examples at https://heera.github.io/wp-discovery-protocol/ (source and conformance tests: https://github.com/heera/wp-discovery-protocol). Agentimus is its reference implementation.

= Does Agentimus store IP addresses? =

Not by default. The agent-activity log records who fetched your endpoints and pages with no IP addresses at all. One opt-in setting — *Store IP addresses for flagged clients* — records the IP only of clients flagged as impersonating or spoofed crawlers (never ordinary traffic), so you can block them at your host or CDN. When on, those IPs are personal data: stored on your own site only, kept for a short retention period, cleared when you clear the activity log, and deleted if you turn the setting back off. Nothing is ever sent off your server. If you enable it, disclose it in your privacy policy (Agentimus adds suggested text at Settings → Privacy).

= Is the admin interface built from source I can inspect? =

Yes — there is no minified-only code. Everything in `assets/` is built from source shipped beside it in `resources/`: the admin interface from Vue 3 source with Vite, and the three small front-end scripts from `resources/public/` with esbuild. `vite.config.js` and `package.json` ship too, and all of it also lives in the public repository at https://github.com/heera/agentimus . Run `npm install && npm run build` to regenerate the whole of `assets/` from source.

== Screenshots ==

1. Dashboard — it opens with today: how many requests came in, who arrived from an AI answer, and what connected assistants did, each against yesterday, and one sentence naming who did it. Then your AEO/GEO score across five plain rungs (Findable, Readable, Trusted, Optimized, Mentioned) with the one next step worth taking, and what your site runs: every system's standing in four panels — how AI assistants reach you, what your site tells the engines, what search shows, what your writing holds — each led by one number that links to its full screen. Beneath them, the two audiences counted apart — the people who came to read, and the machines that fetched — then a first-party log of which AI agents and crawlers reached each endpoint, who reads you most, and the real visitors AI assistants sent. Every day bar opens that day's full report.
2. Visibility → In the index — whether the engines' indexes actually hold your pages, Bing's and Google's on one screen. Bing is the index ChatGPT search and Copilot read today: how much of your site it holds, how cleanly its crawler gets in, and a live question you can ask about any single page. Google's is walked in rotation and re-checked daily — healthy pages stay a count, while anything that needs a look earns a row in Google's own words, each with a link straight to that URL in Search Console.
3. Visibility → Search — what people searched, how often you appeared, how often those results were clicked, and the pages that earned them; every number the engine's own. Connect both Google and Bing and a switch appears, because the two count different searchers and are never merged. Directly beneath it, Search Opportunities turns those same numbers into a worklist: pages sitting just off page one, and pages on page one being scrolled past, each wired to the exact field that fixes it. It also names the searches several of your pages are splitting between them — the clicks divide, so each ranks lower than one page would — with the page that earns the click stated, and one decision on every other.
4. Readiness report — a plain-English pass/warn/fail checklist of what's enabled and what's still missing, grouped by rung, each row carrying its own fix in the site's own words. Buttons at the top preview your site the way an agent sees it, re-run every check live, and scan for files that shouldn't be public. Beneath the checklist your content is summarised rather than listed: how many pieces are graded, how many carry something worth fixing, and which issue is the most common — with a way in page by page, a way in by issue, and the set-aside list of everything you have deliberately left out of the score.
5. Settings → Bots — crawler policy and bot identity: declare your content-usage signals, block scanners and scrapers by name, turn away spoofed traffic, and verify bots against what each operator publishes: reverse DNS for the search engines, published IP ranges for GPTBot and PerplexityBot. The verified-bots registry is yours to edit.
6. Traffic → Request Log — every visit a machine made to your site, in one table you can search and filter: which crawler or AI assistant it was, what it fetched — your own pages included, not just the AI files — and whether it was served or turned away. Search by any word, or narrow by client, address, verification verdict, signature, network, User-Agent or date; nothing changes until you click Apply filters. A Status column carries one honest mark per request — verified, signed, spoofed, forged, refused or unchecked. Your readers are never logged here.
7. AI Access → Connections — one choice runs a Model Context Protocol server on your own site. Your server address leads: give it to an assistant and it asks you for approval — no keys to paste — and every approved assistant is listed with its access, when it was last seen, and its own Change access, Pause and Disconnect. Above it, the access choice: Off, Read or Write, with extras such as publishing without your review, and an optional limit on calls per minute.
8. Settings → Reports & Data — the data sources: the outside services Agentimus reads from, all optional, each with one key held on your own server and no third-party proxy: Cloudflare for what the edge answered or blocked before your server saw it (and, with an optional extra permission, clearing its cache when you publish), Google Search Console for classic search and index coverage — with Analytics alongside it, on that same key, if you want visitor numbers too — and Bing Webmaster Tools, which can also announce every change you publish through IndexNow. Numbers land in your own database, so your history outlives each service's own reporting window.
9. Settings → Reports & Data → Citation Checks — the opt-in check that asks ChatGPT, Perplexity, Gemini and Claude whether they mention and link each brand, product or person you track. Name the thing, say what kind of thing it is, name the rivals it competes with, and write the questions a real person would type — or have them suggested. Then switch on the assistants that should answer them: each runs on your own API key, kept on your own server and used for nothing but your checks, because a citation check is graded on the sources an assistant actually cited and WordPress's shared connector hands back the answer text without them. Choose how often the checks run and how long the history is kept. Results land on the tab beside this one: seen-in-answers and linked-your-site rates, rank against each item's own rivals, and question-by-question answers with the sources each engine cited.
10. Discovery — everything your site offers AI assistants, in one place and in plain words: the things assistants can read, the things they can do, and what each of those rows actually allows. Tabs beside it hold the capabilities, the MCP connection, and every well-known document your site serves with its live status and one line saying what it is for — so none of it is a filename you have to go and look up. Any registration problem is listed with a plain-English fix.
11. The writing assistant — the Ask AI bar in the block editor: describe what you are writing (a post, a page, or one of your own content types — a page gets no invented sections and no tags), then draft it straight away or shape the outline in the post first and press Generate Article. Nothing is saved until you save, and it never publishes.
12. In the post editor — the "Agentimus" box, Readability tab: a per-page pass/warn check of what makes the page hard to read, section and quote — for AI assistants, for search engines and for people alike — enough substance, an opening summary, specifics and cited sources, section headings and their order, quotable passages, reading ease, prose vs links, image alt text, video and audio, the featured image and whether it is described, and freshness. The rows an AI can draft a fix for — a thin page, a missing opening summary, an over-long block — carry a "Fix with AI" button once you have set a provider up in WordPress. Two more tabs sit alongside it: JSON-LD and Share.
13. Findings — one front door for everything open across your site, ranked by what each one costs: pages losing a click they already earn, and anything the setup checks caught. Every row says what to do and carries the button that lands on the fix. Beneath it, your content one row at a time — what each page is found for, whether it answers that, and anything else it needs. It covers every kind of content you publish, and the line above the list says which kinds are being checked.
14. Integrations → Services — where Agentimus sends its reports. A new finding, a caught impostor, the weekly digest and three more moments can go to Telegram, Slack, Discord, a Google Sheet, or any address of your own as signed JSON. Each service is one you own — your bot, your channel, your sheet — and every connection is tested before it is saved, so a card never claims to be connected when nothing would arrive. All of it is off until you switch it on.
15. Traffic → Report — what AI did on your site between any two dates. How many requests came in and who made them, how many people arrived from an AI answer and from where, what assistants did here, where you stand in search, your score, and the one thing worth doing. Today, yesterday, seven days, thirty, or two dates from a calendar. Every block says how fresh it can be: your own log answers any window to the minute, while Google and Bing publish days behind and name the newest day they have rather than printing a zero that would read as "nobody searched". Your dashboard opens with the same reading for today.

== External services ==

Agentimus makes no outbound requests by default: no remote scripts, fonts or analytics, and the agent-activity log stays in your own database with no IP addresses. (IP storage is optional, off by default — see the FAQ.)

**Every outbound feature is opt-in and off by default.**

**Data sources & IndexNow:** connecting Cloudflare, Google Search Console or Bing Webmaster Tools polls that service with your own key. An optional switch adds names of clients you block to a Cloudflare rule. The optional IndexNow switch announces changed and removed URLs to search engines via api.indexnow.org (https://www.indexnow.org/) — only the changed URL list is sent.

**Verify bot identities** makes DNS lookups and, once a day, downloads the IP-range files bot operators publish to verify their crawlers (Google, Microsoft, DuckDuckGo, Apple, OpenAI, Perplexity — or a URL you add yourself). Only those files are fetched; nothing about your site is sent.

The same setting verifies **Web Bot Auth** signatures — the standard where an AI agent signs its request cryptographically. To check one, Agentimus fetches (and caches) the signing operator's **public key directory** at `/.well-known/http-message-signatures-directory`, only when a signed request arrives, and sends nothing about your site with it. Operators publishing one today:

* **OpenAI** — https://chatgpt.com/.well-known/http-message-signatures-directory · https://openai.com/policies/terms-of-use · https://openai.com/policies/privacy-policy
* **Google** — https://agent.bot.goog/.well-known/http-message-signatures-directory · https://policies.google.com/terms · https://policies.google.com/privacy

**Citation checks:** when you enable them and add your own API key for a provider, Agentimus sends the prompts you configured to that provider to check whether it mentions and cites your site — only for the engines you turn on, and only when a check runs. Your keys are stored on your own site and used solely for these calls. The providers, with their terms and privacy policies:

* **OpenAI (ChatGPT)** — https://openai.com/policies/terms-of-use · https://openai.com/policies/privacy-policy
* **Perplexity** — https://www.perplexity.ai/hub/legal/terms-of-service · https://www.perplexity.ai/hub/legal/privacy-policy
* **Google (Gemini)** — https://ai.google.dev/gemini-api/terms · https://policies.google.com/privacy
* **Anthropic (Claude)** — https://www.anthropic.com/legal/consumer-terms · https://www.anthropic.com/legal/privacy

URL-like strings in the plugin's output are labels, not requests — the discovery documents' `$schema` value names the format (never fetched), and the `example.com` URLs in `examples/` are documentation placeholders.

== Changelog ==

= 1.64.8 =
* New: Dashboard numbers open the list behind them. Today, 7 Days and 30 Days open the Request Log on those days, Clients opens Top Clients, a client in Recent Requests opens all of its requests, and each row of What Your Site Runs opens its setting or screen. A number opens only a list that shows the same number, and a zero is never a link.
* New: the Request Log's Verification filter has "Served (not refused)", the requests the Dashboard counts. Connected agents can ask for the same with read-request-log.
* Changed: "AI reads" is now "requests" on the Today card, the Report screen and the weekly email, because the count includes scripts and browsers too.
* Changed: Settings buttons on the Reports & Data tab sit on the right again, Send A Test Email moved to the right, the Security Contact row fills the width, and the citation keys table lines its column names up with its columns.
* Changed: a new header mark and a new WordPress.org banner.

= 1.64.7 =
* Security: the page where you approve an AI assistant's connection can no longer be shown inside another site. Any security policy your site already sends stays on that page.
* Security: the keys and addresses you save for Telegram, X, LinkedIn, Slack, Discord and your own webhook are stored encrypted. Ones saved before keep working and are encrypted the next time you save them.
* Security: renewing a connected app's access now needs that app's own id.
* Fixed: Page Insight counted an AI answer that cited any page of your site as citing the page you opened. It now counts only answers that name that page.
* Fixed: Sales from AI missed the page a buyer landed on when it was not among your busiest pages.
* Fixed: on a large site the nightly key-page check could stop before the end. It now saves as it goes and finishes in a second run.
* Fixed: your sitemap and llms.txt listed WooCommerce cart, checkout and account pages, and pages Yoast or Rank Math mark noindex. They are left out now.
* Fixed: moving a robots.txt rule from one bot's group to another was not reported as a change.
* Fixed: autosaves and revisions emptied the page cache, two long addresses could share one row in the list of sites that sent readers, and uninstalling left the 1.64 caches behind.
* Changed: Esc closes only the dialog on top, Tab stays inside it, and closing it puts you back where you were. A screen left open after your login check expires renews it once instead of failing.
* Changed: the remaining buttons, the Ask AI suggestions and the Google and Bing group names read in Title Case.

= 1.64.6 =
* Changed: every day now starts at midnight in your site's timezone (Settings → General), not in UTC: the Request Log, Report, dashboard, visits from AI, weekly email and what connected agents read. Dates and times on the Agentimus screens follow the same clock. Google and Bing keep their own days, and visits from AI counted before this version stay on UTC days.
* Changed: your site's own requests no longer count as reads on the dashboard, in the Report or in the weekly email, so some numbers may be lower than before.
* Changed: the count under the Request Log says what it counts and for which days, such as "277 requests · December 17, 2026".
* Fixed: the rows under AI Reads in the Report add up to the total. Everyone past the top five shows as "All others".
* Fixed: By Page in the Request Log could say visits to your pages were not being recorded when they were.

= 1.64.5 =
* New: the Request Log keeps the Accept header each request sent. A row whose visitor asked for markdown gets an "md" mark beside its user-agent, and the hover says whether it put markdown ahead of HTML. Connected agents read the same from read-request-log.
* Changed: every button reads in Title Case, on every screen, in the editor and on the approval page.
* Fixed: an empty filtered list says how to see everything again, and the Request Log's Verification, Signature and Network filters say what they mean.

= 1.64.4 =
* Fixed: on the Google card, a page your site redirects on purpose to a working page no longer sits under Needs a look as "Not on Google". It moves to a quiet "Sent elsewhere on purpose" fold, outside the count and off the daily problem list. A redirect that lands on a broken page stays a problem.
* Fixed: a redirected page names where your site really sends it, a "#section" included. Google's own record drops it, so /terms → /#terms read as "the homepage".

= 1.64.3 =
* New: in the Request Log, By Client and By Page sort by every column, over the whole list rather than the page on screen. Agents can sort and page both views too.
* Changed: one name for one thing on every screen. The Request Log tabs read Every Request, By Client and By Page; the list of bots that read a page is called Bots, and the people AI sent are Readers from AI everywhere. WordPress's AI screen is named as WordPress names it: Settings → Connectors.
* Fixed: a tooltip appears only when its text is cut off, and shows that same text in full. "Ago" times no longer round up, so 46 hours reads "1d ago".
* Fixed: on the Google card, "Open in Search Console" no longer runs under the status chip.
* Fixed: the About page and the user manual name today's screens and settings, and describe Page Insight, Sales from AI and the nightly key-page check.

= 1.64.2 =
* Fixed: a few sentences ran into each other, among them Page Insight's "ago.Check Now", the Findings list and the Request Log.
* Fixed: What's New, the review card and "Worth a look next" stay open when closing them could not be saved, and say why, instead of coming back on the next page load.

= 1.64.1 =
* New: Page Insight's Choose a Page lists every published post, page and product, 20 to a screen. Every column sorts the whole list, so From AI brings up the pages AI assistants sent readers to, and two filters narrow it by type or by traffic.
* Fixed: the Request Log shows each date in full on a laptop-width window, keeps Insight on one line beside the page name, and ends a long client name with "…".
* Fixed: on a phone, Request Log and Recent Requests cards lead with the client again, and the address no longer carries an unexplained icon.

= 1.64.0 =
* New: Page Insight, under More. Pick any post, page or product and read how it is doing out on the internet, on one sheet with no score: whether it opens, whether Google holds it and Bing flags it, its rank and searches in each engine (never added together), its AI copy, bot reads, people AI sent and citations, who came, and suggestions for the content. Check Now asks your site and the connected engines again. Open it from "Insight" under a post's title in the Posts list, beside a page in the Request Log and on the Bing and Google cards, or from the foot of the Agentimus box in the editor.
* New: Sales from AI. On a WooCommerce (8.5 or later) or FluentCart shop, the Visitors screen shows what the people AI assistants sent spent, by assistant and, on WooCommerce, by the page they landed on. It reads where the shop already records each buyer came from, with no tracking of its own. Paid orders only, refunds taken off, never added across currencies, and read as a minimum. The same figures appear in the Report, in the weekly email when there was a sale, in Page Insight, and to agents as `read-ai-sales`.
* New: key pages are checked every night the way an AI gets them: your homepage, your 10 busiest pages, and up to 20 pages you add from Page Insight. A page that stops opening or whose Markdown copy fails is a finding at once. Structured data that vanished, a new noindex, or robots.txt newly blocking a crawler that sends readers is a finding as a change, and accepted as the new normal after 14 days. Agents can add a page with `watch-page`.
* New: the Bing card names the pages behind its error count, in folds by reason, and asks each one what it answers today: a page that works again, a redirect (followed to where it lands) and a page removed on purpose (410) sit outside the count.
* New: Top Clients says how many of each client's requests were proven real, never checked or proven fake, and each number opens the Request Log on exactly those requests. Agents read the same split from `read-audience`.
* New: Visitors says when a page cache in front of the site is hiding visits from AI.
* New: Edit beside a Page Insight suggestion opens the editor at that item, and FluentCart's own product data now names the page it sits on.
* Removed: the Plugins tab under Integrations, which described WooCommerce and the Fluent plugins to AI on their behalf. Shop products are still offered to AI as content, and any plugin can still describe itself through the WP_Discovery hook.
* Fixed: Bing's own errors read in plain words, such as a refused key or a problem on Bing's side.

= 1.63.0 =
* New: the writing assistant now lives in the post editor. An "Ask AI" bar sits at the bottom of the post: describe what you want and it writes into the post you are looking at. On an empty post it drafts the whole thing, or puts an outline in the post for you to shape before you press Generate Article. With blocks selected it changes those; with nothing selected, the whole post. Every answer has an Undo.
* New: a length you name is kept. Ask for "within 700 words" and the finished article, headings included, stays within it.
* New: Check It Over. After an article is written, one click reads it through and fixes repeats, things that disagree, gaps and double endings.
* Changed: longer articles are written part by part, in order, each part having read what came before, so sections follow on instead of repeating each other.
* Changed: the assistant names a real company, product or person only if you named them. New tags and categories it suggests are created when you save, not before.
* Changed: the bar can be dragged anywhere and stays there. Its switch is in the editor's top bar.
* Removed: the writing button and drawer on Agentimus's own screens. Writing happens in the editor now.
* Fixed: writing could fail with "model is no longer available" when a provider listed a retired model first. Agentimus now asks for a current one (developers: the `agentimus_ai_text_models` filter).
* Fixed: sections that came back cut off mid-sentence are retried, and saving About You shows "Settings saved."

= 1.62.0 =
* New: "Let Agentimus handle SEO", in Settings → Search & Sharing → Search Basics. With Yoast SEO or Rank Math active, Agentimus can print your titles, descriptions, share cards, canonical links and structured data, and switch those plugins' copies off through their own hooks. They keep running for everything else, including their sitemap. A list under the switch says what Agentimus will and won't take over, and turning it on or off asks first.
* Changed: the switch is offered only where Agentimus can take over all of those tags. Beside any other SEO plugin, Agentimus steps aside as before and says why. Your yes covers only the SEO plugins active when you gave it; one installed later is left alone until you choose again.
* Changed: What's New shows every release since you last closed it, newest first, so a skipped update's news isn't lost. A long gap shows the newest releases and points to the changelog for the rest.
* New: the dashboard's day report names each page an AI read, with a link, instead of "Page (HTML)".
* Fixed: the / search now finds Discovery's switches, "Never list tools that change something" and each "List … in your public file".

= 1.61.0 =
* New: a search box at the top of every Agentimus screen. Press / and type to find a screen, a card or a switch. Enter opens what you picked; a switch changes only when you click it, and Undo puts it back.
* Changed: Agentimus is easier to find your way around. Screens that belong together share one entry in the More menu, with tabs at the top. Each screen and card starts with one plain line; the longer explanation is behind an ⓘ.
* Changed: Settings has six tabs, each for one question: About You, What AI Can Read, Search & Sharing, Bots, Reports & Data and Advanced. About You uses plain words, with one Save at the end.
* Changed: connecting AI apps moved from Settings to AI Access → Connections, beside History, Abilities and Skills. The card is now called Connect AI Apps. Nothing about your connections changes.
* Changed: citation setup moved to Settings → Reports & Data → Citation Checks. Visibility → Citations now shows only the results.
* Changed: Readiness shows every group on one page, problems first. Each check says Needs fixing, Worth doing or Done. Pages you set aside are one list, under Your Content → Set Aside.
* Changed: Integrations has one row of tabs: Services, Sharing, Plugins and Announcements.
* New: a search box in the Request Log. Type a client, an address or part of a user agent; every word must match. Agents can search the log the same way.
* Changed: the Request Log shows every filter in two even rows. Picks wait until you click Apply filters, and Clear empties them. Calls your site makes to itself are hidden unless you choose to see them.
* Changed: on Connections, "last action" counts only tools an app ran, and each app's "last seen" counts any contact, sign-ins included. Both used to say "last used" or "last call" and seemed to disagree.
* Changed: Discovery calls each thing by one name: jobs, and Capabilities. "Never publish jobs that change something" is now "Never list jobs that change something". It works as before.
* Changed: History names each action in plain words. On Abilities, an ability whose plugin never said whether it changes anything is marked "Not marked".
* Changed: Crawler Policy warns you when "Show in search engines" is off.
* New: an agent tool, read-scheduled-tasks. It lists your site's overdue scheduled tasks, oldest first, with a plain way to fix them that needs no server access.
* Fixed: a failed citation run said "never measured" and showed 0%. It now says the run failed, and a run with no answers shows no percentage.
* Fixed: an error from Bing or Google now says in plain words what went wrong, with a link to replace the key. Bing no longer shows empty number tiles under "No numbers yet".
* Fixed: on the Google index card, a Re-check made while a check was already running could be lost. A page that came back kept "never visited" though Google had visited it. The card now lists only this site's posts and pages.
* Fixed: a notice sent 10 minutes or more late now says when it happened.
* Fixed: on narrower screens — a tablet, or a laptop window beside the score panel — the header, tabs, tables and forms now fit. The header keeps one row on tablets and two on phones; tabs stay on one line; long titles no longer squeeze into a column one letter wide.

= 1.60.0 =
* New: "Leave out of the sitemap" in the editor's Search & AI box. Tick it for a page that redirects somewhere else or isn't meant for search, such as a thank-you page. The page stays published; the sitemap stops listing it, so Search Console stops reporting "Page with redirect" for it. The box shows it when Agentimus or WordPress serves your sitemap; with an SEO plugin, use that plugin's own setting.
* New: a Readiness check, "Sitemap lists only real pages". With Search Console connected, it names each page your sitemap still lists that Google found redirecting or missing, and links to the first one.
* New for developers: the `agentimus_sitemap_exclude_ids` filter lets a theme or plugin leave its own pages out of the sitemap, without a tick.
* Fixed: a sitemap change made in the same second the sitemap was built could leave the old copy in place until it expired.

= 1.59.1 =
* New: "See what it allows" beside the Read and Write levels on the MCP Server card. It opens the list of what an assistant can do at that level, in plain groups, so you can check before you choose. Extras that are off say so.
* Changed: the MCP Server card is laid out again. The status sits beside the card's title; the level, extras and call limit come first; then your server address; then your connected assistants, each with its access as a coloured word (green writes, plain reads, amber paused) and buttons that line up on every row. "Show the tool list before sign-in" now sits under the level choice it depends on. The card fits narrow screens.
* Changed: the More menu is grouped. Settings comes first, then Traffic, Agents and Site, then help.
* Fixed: ChatGPT showed a broken image and "Website: Unavailable" for your connector. Your server now sends your site's address and its Site Icon when an assistant connects. With no Site Icon set, no image is sent.

= 1.59.0 =
* Changed: connected AI assistants now see four tools instead of about sixty. find-tools lists everything a connection can use, one line each, with your skills; tool-info gives one tool's full rules and inputs; run-read-tool and run-write-tool run them. The tool list an assistant reads before every task drops from about 226 KB to 5 KB, which leaves it more room for the task itself. Because changes have a tool of their own, an assistant app can let reads run freely and still ask you before each change. Access is unchanged: each tool keeps its own checks, your level and each connection's boxes. Apps that remember the old tool names can still call them. A task now takes one or two more calls, so a per-minute call limit is reached a little sooner.
* Changed: other plugins' abilities you turned on are found with find-tools and run like any other tool, instead of through list-plugins, list-plugin-abilities and run-ability.
* Changed: the public tool list, your mcp.json and the server card name the same four tools.
* Changed: the note your server sends an assistant when it connects now links to the user manual, so it can answer questions about Agentimus's settings.
* Fixed: a skill's "when to use it" reached agents cut at 120 characters, though you can write 300. They now get all of it.

= 1.58.0 =
* New: lists that AI assistants can read. On a post that lists things, such as ten perfumes, the editor's JSON-LD tab now has a List section. Agentimus ticks the headings that look like the items; check them, choose what they are (things, organizations, places or people) and save. The structured data then names each item, with a link to its spot on the page and to the page its heading links to. Nothing is published until you save, and an item whose heading is later removed is left out. Products and recipes are not offered as types: search engines expect a price, rating or image for those.
* New: three agent tools. read-list and save-list do the same for connected assistants, one post at a time: an agent can choose only headings that are on the page, its save gives those headings their jump links as Save list does in the editor (one saved change, kept as a revision), and it is marked as an agent's. find-content finds a published post or page by words in its title, so an agent can get the id these and the other per-post tools need.
* Changed: each post's structured data now has a page entry that ties the article, its breadcrumb and your site together.
* Fixed: shop products, such as FluentCart or WooCommerce products you chose to cover, were described as articles written by you. They now get only the page and breadcrumb entries, so the shop's own product data describes them. On a WooCommerce product Agentimus also leaves out its breadcrumb, because WooCommerce prints its own.
* Fixed: when a plugin hides a page's title on screen, as FluentCart does on product pages, the structured data gave the page an empty name. It now uses the post's saved title.

= 1.57.3 =
* New: a split search between pages you mean to keep separate, such as a budget list and a premium list that both show for the bare phrase, can be marked "Different on purpose". It stops being a finding, the pages and their numbers stay as they are, and it comes back if another page joins the split. The groups are listed under Kept apart, with Undo. AI agents get the same choice as the keep-pages-apart tool.
* Changed: Never publish jobs that change something now also keeps Agentimus's own tools that change something off the public tool list. Signed-in assistants still see every tool they may run.
* Fixed: allowing a crawler also let in anyone using its name. With Verify bot identities and Auto-deny spoofed crawlers on, a visit that claims a crawler you allowed but fails that crawler's identity check is now refused, the same as a fake of a crawler you never allowed. The real crawler still gets in, a check that can't decide still serves the visit, and allowed names that can't be checked work as before.
* Fixed: the Abilities screen listed WordPress's own abilities under the name "core", on a card titled for plugins. They are now named WordPress, and the card says it covers WordPress and plugins.
* Fixed: with the public tool list on, Discovery still said your public file listed no tools because every job needs a sign-in. It now shows the tools your files name, and says only running one needs a sign-in. WordPress's own jobs are named WordPress there too.
* Fixed: saving Settings from a page opened earlier could undo a page set aside, a search set aside or pages kept apart. Those lists now change only through their own buttons.

= 1.57.2 =
* Fixed: IndexNow told search engines about a page only when the post itself was saved. A description, search title or cover image changed on its own, new alt text on a cover image, or an edited category or tag changed what search engines read without telling them. Each now announces its page: for alt text, every published post that uses the image as its cover. Drafts still send nothing.
* Fixed: the change feed could list your homepage as deleted. Permanently deleting a draft that was never published recorded it at the site's home address, or at a leftover "__trashed" address. Only posts that were live are listed as deleted now, and the wrong entries already stored stop showing at once.

= 1.57.1 =
* Fixed: when the same pages split more than one search, such as a word and its plural, Findings showed an identical row for each search. They are now one finding that lists every search. Searches are still listed as the search engine reported them.

= 1.57.0 =
* New: Connect an assistant, a four-step guide on the MCP Server card. Pick your app, follow its steps, approve, and the guide moves on by itself once the app has signed in.
* New: each connection has its own access. Allow gives everything your settings allow agents; Allow less lets you untick what it should not do. Change access on each row changes it later. Existing connections keep what they had.
* New: Pause and Resume on each connection. A paused assistant keeps its key, but every call is refused until you resume it, with no new approval.
* New: an optional limit on calls per minute for each connection, off by default. Over it, the assistant is told how long to wait.
* New: skills, under More → AI Access → Skills. A skill is your steps for a job, in plain text. Agents are told to read the skills that fit before a task. A skill an agent saves waits off until you turn it on, and an agent can never change yours.
* New: other plugins' abilities, under More → AI Access → Abilities. Turn them on one by one; every ability starts off, new ones too. At the Read level only read-only abilities run.
* New: four read tools for agents: the site's basic facts, Site Health, waiting updates, and comments (no email or IP address).
* New: agents and MCP directories can see your tool list before they connect. Using a tool still needs your approval or a key. Turn it off at the top of the MCP Server card.
* Security: during every agent call, some things stay off whatever the login: editing plugin or theme files, WordPress updates, users and application passwords, the site address, secret keys and admin email, and turning off or deleting Agentimus. Agents may install plugins and themes only from WordPress.org.
* Security: with the tool list shown before sign-in, the write tools carried your content guidelines to anyone. Your guidelines and skills now reach only a signed-in agent.
* Fixed: on a site whose security header limits where forms may send the browser, approving an assistant never finished. It now does.
* Fixed: an assistant you disconnected could never ask to connect again, though the dialog said it could. It now can.
* Fixed: on sites with WordPress's plain permalinks, the approval page showed the home page, so no assistant could connect, and screens with filters, such as the Request Log, said "No route was found". Both work now.
* Fixed: deleting the plugin now also removes saved skills, the Abilities switches, and a few settings and scheduled jobs that earlier versions left behind.

= 1.56.0 =
* New: agents can see what is not live. A new tool lists drafts, pending, scheduled and trashed items.
* New: agents can schedule a post. Send a go-live time when creating or updating it. This needs the extra "Publish without your review", because nobody checks the post at that moment. A live post can't be scheduled, because that would take it offline.
* New: agents can create, rename, describe and move categories and tags. Renaming keeps the address. They can't delete or merge terms, and a name already in use is refused.
* New: agents can add an image to the media library from a URL, and edit an item's title, caption and description. Only JPG, PNG, GIF and WebP within your upload limit. SVG is refused because it can carry a script.
* New: agents can move a post or page to the trash and restore it, one at a time. Trash is limited to 10 an hour across the site, and never the homepage or blog page. Nothing is deleted for good, and a restored item comes back as a draft.
* Changed: the MCP Server card now asks one question, "What can agents do on this site?": Off, Read or Write, plus three extras. Choosing Write adds the new tools above. If your agents could already write, nothing changes until you pick a level, and the card shows this as "Older setup".
* Changed: risky choices now ask first: allowing publishing, turning agents off, and moving to Read when extras are on.
* Changed: clicking the rating stars in the footer now ends the rating ask, and the footer then says "Thank you for using Agentimus."
* Fixed: when an agent published a scheduled post, the post stayed scheduled. It now goes live.

= 1.55.0 =
* New: block bots at Cloudflare, off by default. Agentimus's own block covers only your AI files. With this switch on and the Zone WAF: Edit permission on your token, blocking from the review queue also adds the client to one Cloudflare rule, which challenges it on every page. It uses one of your custom rules and never changes your others.
* New: a name goes to Cloudflare only after checks, because a user agent alone proves little. It must be the client's own product name, and the rule must catch nothing else in your log or at Cloudflare. Your own services, search engines and clients you allowed are refused, and the screen says why. The rule skips bots Cloudflare has verified and always lets through robots.txt and certificate checks.
* New: Client Decisions shows where each blocked client stands, and blocks earlier ones at Cloudflare one at a time or all that pass. Nothing is sent by itself. Unblocking removes a client from both places; turning the switch off, disconnecting or deleting the plugin removes the rule.
* Fixed: a confirmation asked from inside another dialog now opens on top of it.

The most recent releases are listed here, back to 1.55.0. Every earlier one, back to 1.22.0, is kept in the full history in the same detail: https://github.com/heera/agentimus/blob/main/CHANGELOG.md

== Upgrade Notice ==

= 1.64.8 =
Dashboard numbers open the list behind them, showing the same number. "AI reads" is now "requests", because it counts scripts and browsers too.

= 1.64.7 =
Security fixes for the connection approval page and the keys you save for Slack, Discord, Telegram and others. Page Insight and Sales from AI count correctly.

= 1.64.6 =
Days follow your site's timezone everywhere, and your site's own requests are no longer counted as reads.

= 1.64.5 =
See which visitors ask for markdown in the Request Log, and every button in Title Case.

= 1.64.4 =
Pages your site redirects on purpose leave the Google card's Needs a look list.

= 1.64.3 =
Sort By Client and By Page by any column, one name for one thing on every screen, and small fixes.

= 1.64.2 =
Small fixes: sentences that ran together, and cards that came back after you closed them.

= 1.64.1 =
Page Insight lists every page and sorts by any column. The Request Log fits narrow windows and phones again.

= 1.64.0 =
Page Insight reports on any one page, shops see sales from AI, and key pages are checked every night. The Plugins tab under Integrations is gone.

= 1.63.0 =
The writing assistant moved into the post editor: an Ask AI bar writes, outlines and revises right in the post, keeps to the length you ask for, and can check its own article over. The writing button on Agentimus's screens is gone.

= 1.62.0 =
With Yoast SEO or Rank Math active, you can let Agentimus handle SEO and see exactly what it takes over. What's New now shows every release since you last looked.

= 1.61.0 =
Agentimus is easier to find your way around: press / to search it. Connecting AI apps moved to AI Access → Connections; citation setup moved to Settings → Reports & Data.

= 1.60.0 =
Leave a page out of the sitemap with one tick, and see which listed pages Google found redirecting or missing.

= 1.59.1 =
See what each access level lets an assistant do, on a tidier MCP Server card. ChatGPT now shows your site's icon and address.

= 1.59.0 =
Connected AI assistants now see four tools that find and run all the others, instead of about sixty. Reconnect an assistant to get the new list; old tool names keep working.

= 1.58.0 =
Confirm the list on a post that lists things (JSON-LD → List in the editor) so AI assistants can read each item. Shop products are no longer described as articles.

= 1.57.3 =
Mark pages that are different on purpose so their shared search stops being a finding. A fake crawler using a name you allowed is now refused. With Never publish jobs that change something on, your public tool list now names only the tools that read.

= 1.57.2 =
IndexNow also announces description, title, cover-image, alt-text and category changes. The change feed no longer lists your homepage as deleted.

= 1.57.1 =
Findings shows the same pages splitting several searches once, not once per search.

= 1.57.0 =
A step-by-step guide to connect an assistant, access per connection, Pause, skills and other plugins' abilities. Firm limits on every agent call. Existing connections keep what they had.

= 1.56.0 =
Agents can now schedule posts, organise terms and media, and trash or restore posts. One simple choice sets what they may do. Nothing changes until you pick a level.

= 1.55.0 =
Block bots at Cloudflare from the review queue, with safety checks first. Off by default; nothing is sent until you turn it on.

= 1.54.1 =
The Reset All dialog now says that your keys and connections stay. Nothing else changes.

= 1.54.0 =
Security: agents can no longer store scripts in your pages, even as an administrator. Two new switches, both off, let agents change settings and refresh data.

= 1.53.7 =
The Machines number on the Dashboard says what it holds: pages and agent files, shown apart. No breaking changes.

= 1.53.6 =
Sites in a subfolder and on plain permalinks get working AI files and links. Citation runs stop asking an engine that refused your key. The score's Cited rung is now called Mentioned. Developers: the agentimus_agent_skills filter takes Agent Skills discovery entries. No other breaking changes.

= 1.53.5 =
One busy crawler no longer fills Recent Requests, and scanner probes no longer read as Cloudflare blocking AI crawlers. No breaking changes.

= 1.53.4 =
Security fix: a connection key or an approved assistant's access token was honoured outside the REST API when the address named the MCP endpoint. Real crawlers behind a non-Cloudflare proxy are no longer flagged as impostors. No breaking changes.

= 1.53.3 =
Singular and plural words, like "perfume" and "perfumes", now count as the same word. No breaking changes.

= 1.53.2 =
Pages with hyphenated words or version numbers are no longer marked as missing them, and the page-one finding names what is left to do. No breaking changes.

= 1.53.1 =
Classic-editor posts are no longer marked as missing words they contain. No breaking changes.

= 1.53.0 =
Shows each page's traffic in Your Content, adds a By page view to the Request Log and a Readers From AI column to your posts list. No breaking changes.

= 1.52.1 =
discovery.json now declares wire-format 1.1 and passes the protocol's schema. No breaking changes.

= 1.52.0 =
Adds a Projects list for the software you made, and a Visits view in the Request Log. No breaking changes.

= 1.51.9 =
The Cloudflare warning no longer counts scanners that use an AI crawler's name to look for secret files. Adds one column to the edge table. No breaking changes.

= 1.51.8 =
On sites with plain permalinks, tag and category pages are named correctly instead of "Homepage". No breaking changes.

= 1.51.7 =
The Request Log names the page each crawler read. Adds one column to the log table. No breaking changes.

= 1.51.6 =
Tag and category pages in your search results are named, and a tag page that splits a search with a post it lists is no longer treated as the answer. No breaking changes.

= 1.51.5 =
The Cloudflare training notice counts only pages actually served to training crawlers you have not allowed, not robots.txt reads or requests your server refused. No breaking changes.

= 1.51.4 =
Cloudflare warnings about an AI company step down once every blocked request is proven to be an impostor, leave out crawlers you block on purpose, and say how many blocks fell in the last day. No breaking changes.

= 1.51.3 =
A real search crawler is no longer flagged as a fake when its address is on its operator's own published list, and a fake crawler no longer borrows the real crawler's traffic to top the review queue. No breaking changes.

= 1.51.2 =
The Google Index card files a page your own site redirects under "Sent elsewhere by this site" instead of blaming Google for the address, and the Google Index tool answers "not checked yet" for a brand-new page instead of failing. Share cards name your connected X account. No breaking changes.

= 1.51.1 =
Security fix: a connection key or an approved assistant's access token was accepted on two neighbouring admin routes, where a read-only key could mint itself a write key. Every plugin credential is now honoured at the MCP endpoint alone and refused anywhere else. Update now if the MCP server is on. No breaking changes.

= 1.51.0 =
Every long list turns with one numbered pager — seven steady slots, nothing shifts under your pointer — and the Request Log's refresh no longer resets you to page one. One language for links: quiet underlines in sentences, chevrons for in-app jumps, a soft highlight for buttons that act in place. Descriptions end on whole sentences everywhere they are served, and editing a category or tag now clears its archive page at your CDN. No breaking changes.

= 1.50.1 =
The Findings screen drops its "Put this away" link — it only moved a suggestion into a fold on the same screen, and only some rows had it. Every finding now stays in its list, and anything you had put away comes back. The Dashboard's Today card moves down beside the full-width cards it belongs with, with the four small tiles leading the page. No breaking changes.

= 1.50.0 =
You can now write your own robots.txt rules from the Crawler Policy card — appended to the generated file, never replacing it, with a live view of the real file and a reset that is just clearing the box. The review bell's cards say why a visitor is unchecked, and every recommendation names the kind of action it asks for before you read a word. Fixes: the panel no longer advises turning on a setting that is already on, and a real-but-unrecognised signature no longer displays as a full pass. No breaking changes.

= 1.49.0 =
A warning that your CDN is blocking an AI company is now verified before it may keep saying so: the blocked traffic's addresses are checked against what the company publishes, and when it all proves to be impostors wearing the company's name, the warning stands down to a note that your edge is doing its job. Found live the day it was built: a scanner wearing OpenAI's crawler name, a thousand blocked requests a day, and the real OpenAI never visiting. No breaking changes.

= 1.48.0 =
The Request Log now records what crawlers read on your pages, not only which AI files they fetched — so an AI reading every article on your site is no longer invisible. Only machines are recorded; your readers are never logged there. A conflict between your CDN and your own AI policy now reaches the Findings list, dated, instead of waiting on one screen for you to find it — and that list no longer says "nothing is blocking AI assistants" when all it checked was this plugin's own setup. A post's structured data now carries its featured image. No breaking changes.

= 1.47.0 =
If your site is not written in the Latin alphabet, Agentimus has been telling you every page answers nothing — a search it could not read came out as a page that failed. That is fixed, and those pages ask nothing of you now. You can also set a search aside instead of the page it landed on, for the times a reported search was never a question your site should answer. Your site re-reads its pages once after updating, so a finding that was true all along may appear. No breaking changes.

= 1.46.0 =
A connected assistant can now maintain a site rather than only rewrite it: read a page, change one passage, and describe pictures that have none. Two alt-text faults are fixed — the tool that describes a picture used to refuse the exact pages the checks flagged, and an empty description on a captioned picture now counts as a gap. Your site re-reads its pages once after updating, so a finding that was true all along may appear. No breaking changes.

= 1.45.0 =
Two readings that could be quietly wrong are fixed. A page could be listed as not answering a search it is no longer found for; those pages are read again now when their search changes. And a day Bing reported nothing about was drawn as a fall to zero pages in the index — those days now show as a gap that says so, and the index figure above the chart can no longer read zero because Bing stayed quiet. No breaking changes.

= 1.44.0 =
A new Report screen under More says what AI did on your site between any two dates, and the dashboard now opens with today. Citation sources name the site that was actually cited instead of Google's redirect, so "linked your site" is a real reading at last — it may go up on your first run without anything changing on your site. You can also click a verdict and read the whole answer. A heading that was invisible on dark admin schemes is readable again. No breaking changes.

= 1.43.0 =
The Google index check no longer restarts itself after finishing, and Cancel really stops it now. Publishing also clears your listing pages from Cloudflare — the page your articles are listed on, category and tag pages, your feed and your sitemap. Links on the dashboard no longer look identical to status text. A connected assistant can see the clients waiting on a verdict and answer them.

= 1.42.0 =
Your dashboard no longer shows Agentimus's internal names for the files AI assistants fetch, and the sidebar's two lists say what they hold. Plugin cards and open Discovery addresses are now links you can follow. A connected assistant can read your announcement ledger and see what you are connected to — without ever being handed an address or a key. Also fixes a case where another plugin's runtime change could be saved into your own settings. No breaking changes.

= 1.41.0 =
Agentimus keeps its own colour on WordPress 7.1's default admin scheme — 1.40.0 turned its charts, links and numbers black there. A connected AI assistant can now set a page aside as one you never meant to be quoted, one page at a time, and can filter your request log by several crawlers at once. Titles you type yourself are no longer recapitalised. No breaking changes.

= 1.40.1 =
Fixed a bug regarding the request log as a connected AI assistant reads it: 1.40.0's new sorting added two fields the assistant-facing tool had not been told about, so it refused its own reply and an assistant got an error instead of your log. Nothing you see in the browser was affected. No breaking changes.

= 1.40.0 =
Fixed bugs regarding the impostor count and the dashboard's drill-downs: your site could report "0 caught faking an identity" while it was catching and refusing them, and clicking a number opened an unfiltered list. Two Light-scheme faults are fixed too — an accent colour nothing could read, and a row that vanished when you hovered it. The Request Log's filters now take several values at once and every column sorts. No breaking changes.

= 1.39.0 =
Your content now gets read even if your host never runs WordPress's scheduled jobs — many never do, and nothing used to say so. Working through one issue now opens every page that check flags rather than six of them, and a page you fix says so instead of vanishing from the list. Several counts that disagreed from one screen to the next read the same measure now, so a few of your numbers will move once. No breaking changes.

= 1.38.0 =
Your content is read again after this update — a verdict now records which checks made it, so expect your counts to move once: pages that read as clear were answered by checks the plugin no longer runs. Your lists stay on screen, marked, while that happens, and a page you half-fix no longer vanishes from Optimize Your Content. The featured-image check now reads a page you actually serve. Connected assistants gain three tools: the pages worth fixing, your real categories and tags, and the two fields behind a search result. No breaking changes.

= 1.37.0 =
Your Optimized score now reads your whole site, not its 25 most recent edits — on most sites the number will move, and more pages will be listed as worth fixing. Two new checks can add warnings too: alt text that is only a file name, and a featured image with no description. Nothing broke; nothing was looking at any of it before. Also: reports to Telegram, Slack, Discord, Sheets or your own address; announcing to X and LinkedIn; your plugins described to AI assistants; the editor's AI Readability panel is now Readability. No breaking changes.

= 1.36.0 =
Findings — one front door for everything open across your site, ranked by what each thing costs you, every row carrying the button that lands on the fix. Light and dark, hand-tuned and keyed to your admin colour scheme, following your device unless you say otherwise. Search Opportunities moves under the search report it reads from, on Visibility → Search, and Readiness keeps a pointer to it. Bing gains a daily traffic series and a live per-page question; Analytics can ride the Search Console key you already connected. Every data screen re-reads when you come back to it. No breaking changes.

= 1.35.0 =
Ask AI in the post editor — one block, a selection, or the whole post as a list of proposed edits you accept one at a time. The writing assistant now writes pages and custom types as pages, not as articles. In Google's Index gains a live Re-check for a single page and a Cancel for a running check. Your llms.txt, discovery and agent-card documents are offered to connected assistants as readable resources, and an agent can search your media library. One change to know about: editing an existing post inside the assistant's drawer is gone — revision happens in the editor now. No content is affected.

= 1.34.0 =
IndexNow announcements the moment you publish (off by default), Cloudflare cache purge on publish and on demand (one optional token permission), and an In Google's Index card that reports the whole site rather than a watchlist — pages Google left out are re-checked daily until they get in, and it says so when they do. Plus Bing's own record of your sitemap, and every search card can now be set aside, even the homepage. No breaking changes.

= 1.33.0 =
Classic search, measured: Search Performance and Opportunities for Bing and Google, an In Google's Index card with whole-site coverage and page lookup, a Cloudflare edge view, and a setup wizard. The sitemap returns to WordPress's standard /wp-sitemap.xml — old addresses redirect, so registrations heal on their own. No breaking changes.

= 1.32.0 =
Connect an AI assistant by approving it, not by pasting keys: give it your MCP address and it asks you for permission on your own site, where you choose read-only or read-and-write. Each assistant gets its own key and its own Disconnect. Plus a shared token for clients that can't ask, honest reporting when another plugin serves your llms.txt, and a robots.txt change watch. No breaking changes — existing keys keep working.

= 1.31.0 =
Share drafts written from the post (six networks, editor-only, nothing auto-posted) and an "Ask AI about this post" row whose assistant visits show in your own request log — both with an off switch. Plus consistent loading screens and an MCP request-log fix. No breaking changes.

= 1.30.0 =
Agents that cryptographically sign their requests (Google's agent, OpenAI) are now verified on your own server — forgeries flagged, unsigned crawlers never penalised. Plus internal-link suggestions in the editor, refused impostors on the record, and a clearer Request Log. No breaking changes.

= 1.29.0 =
Agentimus now covers the search basics — titles, share cards, canonicals, sitemap — when no SEO plugin is active, and keeps deferring when one is. Plus: pick the weekly email’s day and time.

= 1.28.0 =
A short weekly email about what AI did on your site — quiet weeks send nothing, one-click stop inside every email — and the review queue’s count now shows on the admin menu from every screen.

= 1.27.1 =
Small ordering fix on the new review-ask endpoint (deny before validate). No security impact, no breaking changes.

= 1.27.0 =
A quiet, one-time review ask that never nags (and retires the footer's rating line once answered), a first-run finish that shows what just went live, and standard auth vocabulary on the MCP server card. No breaking changes.

= 1.26.0 =
Fairer AI-readability grading — no more penalty for your topic’s vocabulary or your code samples — and AI agents now draft to your readability rules, graded on every write.

= 1.25.0 =
Write with AI without leaving wp-admin: a built-in assistant drafts new posts (outline first, preview always, never publishes), revises existing ones without touching their status, and generates images right in the editor. Plus plain-language AI errors and a self-updating Cited rung. No breaking changes.

= 1.24.0 =
Bot verification grows: bots are also checked against their operator's published IP ranges (GPTBot, PerplexityBot, …), the verified list is now yours to edit, and with blocking on a proven impostor is refused — not just flagged. Plus a clearer review queue and a phone-friendly admin. No breaking changes.

= 1.23.0 =
Agent-access alerts now fire on every visit, Markdown output is ready for WordPress 7.1's new blocks, and your Content Guidelines steer every AI draft — in the editor and over MCP. No breaking changes.

= 1.22.2 =
Polish and fixes: clicking a Discovery tile now lands the section in view, the MCP settings card no longer logs a 401 in the browser console, the Discovery layout is tidier, and AI Visibility explains why it uses its own keys. No breaking changes.

= 1.22.1 =
New opt-in write tier: connected AI tools can draft, edit and fully dress posts — categories, tags, featured image — and, behind a separate third switch, publish. Off by default, permission-checked per key, every write audited. Plus: the MCP card now connects your AI tool for you, and the score card counts what's left to fix.

= 1.22.0 =
One switch now runs an MCP server on your own site — AI tools like Claude Code can use Agentimus's read-only tools, authenticated, permission-checked and fully audited. Off by default. Also: Agent access rows now name the user and key behind every event, and the dashboard's 7/30-day counters count whole calendar days, so they no longer appear to lose hits.

