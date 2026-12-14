---
title: MCP server
parent: User Manual
nav_order: 16
---

## What this is, in plain words

AI assistants — Claude on the web, in the desktop app or in the terminal, Cursor, ChatGPT, the Codex CLI and others — can work on your site for you. The **MCP server** is how they talk to it. MCP (Model Context Protocol) is simply the common language these tools speak.

Open **More → AI Access → Connections** and, under **What agents can do**, choose **Read** or **Write**. An AI tool you connect can *ask your site questions* and get live answers: "How AI-ready is this site?", "Which AI crawlers visited this week?", "Is this bot really Googlebot?", "How readable is this page for AI?". The same twenty read-only reports you see in the Agentimus admin — the ranked findings list, readiness, the pages worth fixing and what each is flagged for, your site's own categories and tags, your audience of people and machines, AI traffic, search performance, the request log, bot identification, internal-link suggestions, and the page/schema/Markdown previews — become questions an AI assistant can ask on your behalf.

And if you choose to — at the Write level, which you choose — the same connection can *act* for you too: draft and edit posts, organise categories, tags and media, trash or restore a post, and apply Readiness fixes. That's covered in [Letting agents write](#letting-agents-write-optional) below.

Everything needed ships with the plugin. There is nothing else to install, no account to create, and no third-party service in the middle — the AI tool talks directly to your own site.

## What it can and cannot do

**Can:** read the Agentimus reports listed above. At Write (below), also the write tools — and nothing else.

**Cannot:** act anonymously. While the server is on, one thing is public: the tool list, which is the four tools an assistant uses to find and run the others, so an agent or an MCP directory can see what the server does before connecting. While *Never publish jobs that change something* is on (Discovery), it leaves out the one that runs changes. Using a tool still needs your approval or a key. To keep the list private, turn off *Show the tool list before sign-in*, just under the level choice on the MCP Server card. And below Write, it cannot write, change, delete or publish anything: every tool it gets is read-only, and the write tools don't merely refuse — they don't exist.

A key can be read-only on its own, too. An assistant connected with a read-only key is offered the read tools and nothing else; a read-and-write key is offered all of them. The limit is checked on the server whatever the key claims, so hiding the write tools does not add safety — it saves the assistant from finding the wall by walking into it.

Three locks stand between the internet and those reports:

1. **Your switch.** Off by default. While it's off, the server doesn't exist — the address returns "not found" and the MCP machinery isn't even loaded.
2. **A key.** Every request must arrive with one, and there are three kinds: an assistant you **approved** (it gets its own key), the **shared connection token**, or an **application password**. No key, no answer. Setting each one up is covered under [Connecting an AI assistant](#connecting-an-ai-assistant).
3. **Permissions, per question.** Each tool checks the signed-in user's permissions exactly like the admin screen it comes from. A subscriber-level login can connect, but every report politely refuses it — only users who could see the screen can ask the question.

And one camera: every call an AI tool makes is recorded under **More → AI Access → History**, with the user and the door it came through — *via Claude's connection* for an assistant you approved, *via connection token* for the shared token, or the application password's own name.

## What agents can do

One choice on the card sets this, under **What agents can do**. Each level includes the one above it.

| Level | What agents can do |
|---|---|
| **Off** | The MCP server doesn't run. This is the default. |
| **Read** | See your site's data and reports. They can't change anything. |
| **Write** | Everything in Read, plus write drafts, edit existing posts and pages, set AI descriptions and topics, apply Readiness fixes, list drafts, pending, scheduled and trashed items, organise categories, tags and media, and trash or restore a post. |

Beside **Read** and **Write**, **See what it allows** opens a list of everything that level lets agents read and change, in groups, without choosing it. The list comes from the same place the plugin checks permissions, so it always matches what agents can really do. It is the most any connection gets; **Change access** on a connection gives it less.

Three **extras** sit below it, and need Write: **Publish without your review**, **Change Agentimus settings** and **Refresh data and purge the cache**.

The form saves as soon as you choose, so three moves ask first: ticking **Publish without your review**, choosing **Off**, and choosing **Read** when an extra is ticked, because that turns the extras off.

A site that allowed writing before this choice existed keeps exactly what it had, shown as **Older setup** in the list, until you pick a level. Choosing **Write** adds the newer tools for terms, media and the trash.

## Letting agents write (optional)

Below Write, the write tools don't exist on any surface. At Write they appear, including:

- **Create a post or page** — a complete draft in one call: title, body, categories, tags, a featured image (from your media library, or imported from an image URL), plus its AI description and Topics for AI.
- **Update a post or page** — only the fields the agent passes change; everything else is left alone. Body edits keep a normal revision on posts and pages.
- **Set a page's AI description** and **Set a page's Topics for AI** — small, targeted follow-ups to the readability report, no need to resend the content.
- **List what isn't live** — drafts, pending, scheduled and trashed items, so an agent can find what it scheduled or what's waiting.
- **Schedule a post** — set a go-live time when creating or updating. This also needs **Publish without your review**, and the time needs its UTC offset. A live post can't be scheduled, because that would take it offline.
- **Create, rename or describe a category or tag** — renaming keeps the slug, so the address still works. It can't delete or merge terms, and a name already in use is refused.
- **Add an image from a URL, or edit an item's title, caption and description** — JPG, PNG, GIF or WebP within your upload limit. SVG stays out because it can carry a script. It can't replace or delete the file.
- **Move a post or page to the trash, or restore it** — one at a time, 10 an hour across the site, never the homepage or blog page, and never permanently. A restored item comes back as a draft.
- **Apply a readiness fix** — enacts a Readiness check's own remediation, from a fixed list of safe switches. It can only turn documented features *on*; it will never loosen a protection, make a hidden site public, or touch anything the fix text doesn't name. Fixes that need your words or your judgement come back honestly as "that's the owner's call".

The rules that travel with every write:

- **Drafts first.** A new post arrives as a draft (or pending). Publishing needs the extra **Publish without your review**, and even then the signed-in user's own publish permission. Below it, agents can prepare; only you can go live.
- **Edits to already-published posts go live on save** — same as you editing in wp-admin, and deliberately so: "fix the weak opening on my published article" is the whole point. The agent needs edit permission on that exact post, and body changes keep a revision to roll back to.
- **No scripts, under any login.** An assistant can't store a script, an event handler, a `javascript:` link, an iframe, a style element or SVG, even when it signs in as an administrator. The write is refused and nothing is saved. Markup you added yourself stays on the page. To show a video or post, the assistant uses its URL in an embed block. This covers the Agentimus tools only: an application password can still reach WordPress's own REST API.
- **Settings are an extra.** **Change Agentimus settings** covers this plugin only, never WordPress's own settings. It lets an assistant turn on or off what your site publishes for AI, edit your public identity, and add citation products and questions. Each new question makes later citation runs use more of your AI credit. It can't reach connections, keys, the access choice, blocking, logs or email, and any such request is refused whole. It can't remove a product or question, or start a run. Every change shows its before and after in Agent Access, with long values cut short, and there's a limit of 20 changing calls an hour per connection.
- **So is upkeep.** **Refresh data and purge the cache** lets an assistant fetch fresh numbers from Cloudflare, Bing, Google Search Console and Google Analytics. This uses your API limits, so each connection can do it 4 times an hour per source, and it never runs a Google index sweep. It can also empty your whole Cloudflare cache, twice an hour across all assistants, and your site may be slower until the cache rebuilds.
- **The agent is never more powerful than its user.** Filing under existing categories, inventing new ones, and importing images each follow the signed-in user's own WordPress permissions — an author-level key can't do what an author can't.
- **Some things are never allowed, at any level.** Even signed in as an administrator, an assistant can't edit plugin or theme files, create, edit or delete users, make application passwords, or change the site address, secret keys, admin email, sign-up settings or what agents may do in Agentimus. It can install plugins and themes from WordPress.org only, turn plugins on and off, switch themes, and update and delete plugins and themes, but it can never turn off or delete Agentimus. Tools other plugins add to the Agentimus server follow the same rules. This covers the MCP address only: an application password can still reach WordPress's own REST API.
- **Everything is on the record.** Every write lands under **More → AI Access → History**, attributed to the user and the door it came through.
- **Writes draft to the site's own quality bar.** The create/update tools show the agent the same readability rules the in-admin assistant writes to — paragraph length, plain wording, real inline sources — and every write's response includes the post's AI-readability grade (the pass/warn tally plus the rows needing attention), so the agent can fix its draft without a second call.

A practical tip that follows from all this: give the agent a key whose user matches the trust you're extending. An approved assistant and the shared connection token both act as the administrator who set them up, so they can do everything an administrator can — including applying Readiness fixes, which change plugin settings and therefore need an administrator. An application password can belong to any user, so it is the way to hand an assistant less: an editor-level user for content work.

## Connecting an AI assistant

Everything starts from one line on the settings card, under **Your server address**:

```
https://your-site.com/wp-json/agentimus/v1/mcp
```

The card shows yours under **Your server address**, with a **Copy** button. Beside the card's title, a status line says whether the server is answering right now and when an assistant last called, with a link to every call in Agent Access. The transport is **Streamable HTTP** — MCP's plain web-request flavour. Everything else is about how the assistant proves who it is.

There are three ways to do that. Try them in this order:

1. **Approval.** You give the assistant the address and nothing else. It asks *you* for permission on a page on your own site, and you decide what it may do. Best for anything that supports it.
2. **A shared connection token.** One secret you create and paste in. For assistants that cannot ask for approval — Codex is one of them today.
3. **An application password.** The original path, still fully supported. Best when you want one revocable key per tool, tied to a specific WordPress user.

Whichever you use, the assistant appears under **Connected assistants** on the card, and every call it makes shows in **More → AI Access → History**.

### Connect an assistant, step by step

**Connect an assistant**, beside **Connected assistants**, walks you through it in four steps:

1. **Your app.** Pick Claude, Claude Code, ChatGPT, Cursor, VS Code or something else.
2. **Add it.** Your server address and that app's own steps, each with a **Copy** button. Press **I've added it**.
3. **Approve.** Approve the app on the page it opens. The wizard checks every few seconds and moves on once the app has signed in, not just once you clicked Allow. Only a connection approved after you opened the wizard counts, so an assistant you connected earlier can't stand in for this one. After 10 minutes it stops and offers **Check again**.
4. **Done.** The app's name, what it may do, a **Change access** button and a first question to ask it.

The wizard only shows steps and reads your connections; you can close it at any point. An app you approve later still appears under Connected assistants. It appears once you choose Read or Write above. The first-run setup also ends with an offer to connect one.

### Approval — the assistant asks, you decide

1. Copy your server address and give it to the assistant. There is nothing to paste back.
2. The assistant reads your site, introduces itself, and sends your browser to `https://your-site.com/agentimus/connect` — a page on your own site. If you are not signed in to WordPress, it asks you to sign in first.
3. The page names what the assistant **calls itself** and the address it will **return to**. Both are worth a look. If this is not something you started, close the tab.
4. Press **Allow** to give it everything your settings let agents do. It follows your settings from then on, so turning on an extra later needs no new approval. To give it less, open **Allow less**: every box is ticked, so untick what it should not do, then press **Allow only these**. Reading is always included. An assistant that asked only to read gets reading, whatever you tick.
5. The page says it is returning you to the assistant, and moves on by itself (or press **Continue**). It works even when your site's security header limits where its forms may send you.
6. The assistant now appears under **Connected assistants**, with what it may do, a **Change access** button and its own **Disconnect** button. Disconnecting one leaves the others working. A row reading **never signed in** was approved, but the assistant never came back to finish; it holds no key, so disconnect it and connect again.

### What one connection may do

Each connection, an approved assistant or the shared token, has its own access. **Change access** on its row picks one of two:

- **Everything**: all that your settings allow agents. When you change those settings, it follows.
- **Only some things**: reading, plus the boxes you tick: *Write and edit posts*, *Publish*, *Manage terms, media and the trash*, *Sort the review lists*, *Change Agentimus settings*, *Refresh data and purge the cache*. With nothing ticked it is read-only.

Your settings above stay the limit either way: a box can't open what the level or an extra keeps off. Publishing needs both the *Publish* box and *Publish without your review*. An assistant only sees the tools its access opens. Only you, signed in to WordPress, can change a connection's access: an assistant can't, and neither can an application password. Application passwords are not connections here; they follow your settings.

Only an administrator can approve a connection, and the connection acts as the account that approved it.

Underneath, this is OAuth 2.1 with PKCE and dynamic client registration — the standard assistants already speak. It all runs on your own site: nothing is brokered by us or anyone else. The keys an assistant receives last one hour and it renews them quietly in the background; a connection left unused for 30 days asks for your approval again.

Confirmed working: Claude Desktop, Claude on claude.ai, and Cursor.

### Four tools, not sixty

An assistant's tool list is part of what it reads before it does anything, so a long list costs it room to think on every task. Your site lists four tools, and every other tool is reached through them:

- **find-tools**: every tool this connection can use, one line each, marked *read* or *write*, plus your skills. It can search, for example *"alt text"*.
- **tool-info**: one tool's full description and inputs. The rules for using a tool live here.
- **run-read-tool**: runs a tool that only reads.
- **run-write-tool**: runs a tool that changes something. Because changes have a tool of their own, an assistant app can let reads run freely and still ask you before every change.

Nothing about access changes: each tool keeps its own checks, your level, and each connection's boxes. An assistant that remembers the old tool names can still call them.

### Other plugins' abilities

WordPress itself and plugins such as WooCommerce, FluentCRM or FluentCart offer abilities to AI assistants. WordPress's own are listed under **WordPress**. An assistant connected to Agentimus finds the ones you turned on with **find-tools**, marked with their plugin, and runs them like any other tool.

You decide which ones, under **More → AI Access → Abilities**:

- **Every ability starts off**, new ones too. An assistant can't see or run one until you turn it on. *Turn all on* does a whole plugin at once.
- Each shows **Read**, **Write** or **Delete**, as the plugin declares it. At the **Read** level only abilities the plugin marks as reading can run; the others need **Write**, and the screen says so.
- It runs as the signed-in user, with the plugin's own permission checks, inside the limits every agent call has.
- A connection needs the **Use other plugins' abilities** box. Everything includes it.
- Only abilities the plugin offers to remote callers are listed. What an ability returns is the plugin's text, and the assistant is told to treat it as data.
- Only you, signed in to WordPress, can turn abilities on or off: not an assistant, and not an application password.
### Skills: your rules for every agent

A skill is one of your rules, or your way of doing a task, written down once so every agent follows it without being told again. For example: *"Publishing a post: add a featured image, pick one category, set an AI description."* Your writing voice stays in WordPress's content guidelines, which the write tools already carry.

Agents see your skills in the first answer **find-tools** gives, and open one with **get-skill**. Two more cues make that likely: the note your site sends an assistant when it connects says to check for saved skills, and the tools that write posts name the skills that are on, so the assistant sees them as it writes. A site with no skills sends neither list. Only a signed-in assistant sees your skills' names, as with your content guidelines: a stranger reading the tool list never does. Manage them under **More → AI Access → Skills**:

- **A skill you write is on as soon as you save it.** Turn it off, edit it or delete it any time.
- **An agent can save one too**, with **save-skill**, usually when you ask it to remember something. ⛔ It waits **off**, at the top of the screen under *Waiting for you*, until you turn it on. An agent that changes its own skill turns it off again. A saved skill steers every agent after it, so one planted by something an agent read never takes effect with nobody looking.
- An agent can never change a skill you wrote, turn one off or delete one. Saving needs the **Write** level and the connection's **Save skills** box. Reading skills needs neither.
- Skills are plain text, at most 50, stored privately in WordPress with their revisions. Only you, signed in to WordPress, can use the Skills screen.

### Facts about the site

Five tools that only read, so they work at the **Read** level and need no box:

- **site-info**: the site's name, tagline, address, WordPress and PHP versions, language, timezone and active theme. Never your admin email.
- **site-health**: WordPress's own Site Health checks, critical first, in plain words. Only the checks that answer at once: one that would make the site call itself is skipped and named. The full report stays under **Tools → Site Health**.
- **list-updates**: plugins, themes and WordPress versions with an update waiting, from WordPress's last check. Nothing is fetched and nothing is updated.
- **read-scheduled-tasks**: WordPress's scheduled tasks that are overdue, oldest first, with how late each is and whether it is one of Agentimus's. WordPress runs these tasks only when a visit reaches it, so on cached or shared hosting they can wait for days: queued notices, update checks and the daily Google and Bing checks with them. The answer says what to do, including the fix that needs no server access (a free outside cron service calling your `wp-cron.php`). A task's settings are never shown.
- **list-comments**: approved, waiting or spam comments, 20 a page, optionally for one post. No email or IP address, and the assistant is told the text is the visitor's, not an instruction. It only reads: approving, replying and deleting are not offered.

WordPress's own permissions still decide: Site Health needs the user's right to view it, updates the right to update, and waiting or spam comments the right to moderate.

### The shared connection token — for assistants that cannot ask

Some assistants have no way to ask for approval. Give those one secret instead. On the card, open the **Shared token** fold:

1. Choose **Read only** or **Read and write**. The second is offered only at the **Write** level. Read and write starts as **Everything**; **Change access** on its row narrows it later.
2. Press **Create connection token**.
3. Copy it now. It is shown **once** — Agentimus stores only a SHA-256 fingerprint of it, so it can never show it again.
4. In the assistant, send it as a header:

```
Authorization: Bearer agmcp_...
```

A site has one shared token at a time. **Rotate Token** gives you a fresh secret and cuts off every assistant holding the old one; **Revoke Token** cuts them all off with nothing to replace it. The token acts as the WordPress user who created it, and shows as a single row named **Shared token** under **Connected assistants**. If you lose it, rotate — there is nothing to recover.

### Application passwords — one key per tool

The per-tool path, unchanged, in its own **Application passwords** fold on the card. This is HTTP Basic: your WordPress username plus an **application password** (Users → Profile → Application Passwords), sent as `Authorization: Basic <encoded-login>`, where `<encoded-login>` is base64 of `username:app-password`. The card computes it for you; in a terminal, `printf '%s' 'USERNAME:APP-PASSWORD' | base64` does the same. (Paste the app password with or without its spaces — WordPress ignores them either way.)

The fold walks four steps: **Pick your AI tool**, **Give it a key** (press **Create key**, or paste one you saved), **Copy the setup**, and **Check it works**. That last button, **Test the connection**, makes the very calls your AI tool will make — sign-in, the MCP handshake, listing the tools — and shows a verdict for each, so "server problem" and "wrong key" stop looking identical.

Name each key after the tool it's for — "Claude Code", "Cursor" — one key per tool, so you can revoke one later without touching the others.

**Worth knowing:** an application password isn't scoped to this server — it signs in as that user across your site's whole REST API. That's how WordPress works, not something Agentimus can change. So: one password per tool, and for an extra margin, a dedicated user with only the permissions the tool needs. Approved connections and the shared token behave differently here: both are honoured **only** on the MCP address, and nowhere else in WordPress.

## Setting up your assistant

The card has step-by-step instructions for one assistant at a time, under **Setting up an assistant**. The same steps are below.

### Claude — web, desktop and mobile

Settings → Connectors → Add custom connector. Paste your server address. Claude opens the approval page on your site; approve, and Claude appears under **Connected assistants**.

Claude Desktop no longer needs the `mcp-remote` bridge. It speaks HTTP directly and asks for your approval itself.

### Claude Code

```
claude mcp add --transport http agentimus https://your-site.com/wp-json/agentimus/v1/mcp
```

Then start Claude Code. It sends you to the approval page on your site the first time it needs the server. Add `--scope user` to connect the server in every folder, not just the current one.

### Cursor

Settings → MCP → add a server with the address above and **no key**. Then ask Cursor something about your site: it shows an **Authenticate** button that opens the approval page. Approve, and Cursor is connected.

To wire it by hand instead, save this as `.cursor/mcp.json` in your project — or `~/.cursor/mcp.json` for all projects:

```json
{
  "mcpServers": {
    "agentimus": {
      "url": "https://your-site.com/wp-json/agentimus/v1/mcp"
    }
  }
}
```

Needs a recent Cursor — older versions ignore MCP install links and show nothing at all.

### ChatGPT and Codex

ChatGPT — on the web and in the desktop app — uses the approval flow, behind one switch (verified July 2026):

1. In ChatGPT: **Settings → Security → Developer mode**, on. This is what unlocks custom connectors; ChatGPT pauses its memory feature while it is on.
2. **Plugins → the "+" button**: paste your server address, keep Authentication on **OAuth**, tick the acknowledgement, and **Create**.
3. Press **Sign in with Agentimus** — ChatGPT sends you to the consent page on your own site. Approve, and it appears under Connected assistants.

Two things to know. ChatGPT insists on the exact discovery address the standard derives from your server URL, which this plugin serves — but if your site sits behind **Cloudflare**, the free plan's *Bot Fight Mode* blocks ChatGPT's calls with a 403 before they reach your site, and it has to be off for the connection (and every later tool call) to work. Anthropic's fetchers are on Cloudflare's verified-bots list; OpenAI's are not.

Codex cannot ask for approval. Give it the shared connection token instead:

Codex — the CLI, the IDE extension, and Codex inside the ChatGPT desktop app — shares one configuration file, so a single entry covers all three. Add this to `~/.codex/config.toml`, then restart it (inside a session, `/mcp` shows whether it connected):

```toml
[mcp_servers.agentimus]
url = "https://your-site.com/wp-json/agentimus/v1/mcp"
http_headers = { "Authorization" = "Bearer agmcp_..." }
```

### Anything else

Any MCP client that speaks Streamable HTTP connects with the address above. If it can ask for approval, it sends you to the consent page and needs nothing else. If it cannot, create a shared connection token and let it send `Authorization: Bearer agmcp_...`. The card also carries ready-made steps for **VS Code** (Command Palette → MCP: Add Server → HTTP → paste the address).

A tool that can only launch local (stdio) servers needs a bridge:

```
npx -y mcp-remote https://your-site.com/wp-json/agentimus/v1/mcp \
  --header "Authorization: Bearer agmcp_..."
```

Once connected, ask the tool something: *"What's my site's AI readiness score, and what should I fix first?"* Then open **More → AI Access → History** and watch the calls appear, each naming the door it came through.

## Turning it off

Flip the switch off and save. The endpoint stops existing immediately — every connected AI tool is cut off mid-conversation, not politely phased out. Nothing lingers.

To cut off one assistant while leaving the server up for the others:

- **Pause** beside an assistant (or the shared token) stops it for now: every call it makes is refused with "paused by the site owner", but it stays connected. **Resume** lets it work again with no new approval.
- **Disconnect** beside an approved assistant, under **Connected assistants**, ends that connection alone. The assistant can connect again later; it asks for your approval like the first time.
- **Revoke Token** ends every assistant holding the shared connection token, all at once. **Rotate Token** does the same and hands you a fresh secret.
- Revoking an application password (Users → Profile) ends that one tool.

### Limiting how often an assistant calls

**Calls per minute, per connection**, under *What agents can do*, caps how many calls each connected assistant, the shared token and each application password may make in a minute. It is off by default. Choose 30, 60, 120 or 300 if a busy assistant slows your site. Over the limit, the assistant is told how many seconds to wait until the next minute. Only you can change it; an agent can't.

## What about other plugins' MCP servers?

Some plugins (WooCommerce, for example) can run MCP servers of their own, with their own tools. Agentimus's switch controls **only Agentimus's server** — it neither enables nor prevents anyone else's:

- Our switch off + Woo's on → Woo's server runs, ours doesn't.
- Each server exposes only its own tools. An AI tool connected to ours cannot reach Woo's tools through us, and vice versa — and whichever door a request comes through, every tool still checks its own permissions.
- Your site's public `/.well-known/mcp.json` file honestly advertises every MCP server it can see running — Agentimus's and others' — with their tool names, so agents can discover what your site offers. Advertising is metadata only; calling anything still requires a key.
- The MCP library also offers a generic "run any registered ability" server. Agentimus keeps that **switched off** when it's the one loading the library — you opted into a named set of tools, not an everything-endpoint.

## If connecting fails

- **A browser window opens on your own site, asking you to approve?** That is the approval flow working, not an error. Check the name and the return address on the page, then approve.
- **The assistant says "auth unsupported", or offers no way to sign in?** It cannot do the approval flow. Create a shared connection token and give it the `Authorization: Bearer` header instead.
- **The approval page says the request is not valid?** The assistant sent something the server won't accept — an unknown client, a return address it never registered, or a request without PKCE. Ask the assistant to start the connection again; the codes it uses last only 60 seconds.
- **The approval page returns "not found"?** Agents are set to **Off** — the page only exists while the server does. If it's set to anything else, re-save **Settings → Permalinks** once so WordPress picks up the address.
- **"Only an administrator can connect an assistant to this site"?** Approving needs an administrator account. Sign in as one and start the connection again.
- **Your address starts with `http://`?** Many AI clients refuse insecure connections to anything but your own machine. That is fine for local development; a live site needs HTTPS.
- **Application password: 401 even though the password is right?** Check the *username* first — it must be the WordPress login name of the user the password belongs to. WordPress silently ignores a sign-in for a username that doesn't exist, which looks identical to a server problem. The **Test the connection** button in the **Application passwords** fold runs the same calls your AI tool makes and tells you which step failed.
- **The switch does nothing?** The MCP server needs WordPress 6.9 or newer (it's built on the WordPress Abilities API). The settings card tells you if that's the issue.
- **Behind a very aggressive proxy or firewall**, the `Authorization` header can occasionally be stripped before reaching WordPress — which breaks all three sign-in methods, since each rides that header. Test with a wrong password for a *known-good* username: if you get an "incorrect password" error, the header arrives fine and the problem is elsewhere.
