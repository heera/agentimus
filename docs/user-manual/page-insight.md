---
title: Page Insight
parent: User Manual
nav_order: 3.3
---

## What Page Insight answers

Every other screen is about the whole site. **Page Insight** is about **one page**: how it is doing out on the internet, for search engines, for AI assistants and for the people they send.

It is a report, not a score. Each line is something measured — or it says plainly that it was not measured — and nothing is added up into a grade.

---

## Opening it

- **More → Traffic → Page Insight**, then pick a page. The picker searches page titles and addresses as you type; you can paste a full address too.
- **Insight** under a post's title in WordPress's own Posts and Pages lists.
- **Insight** beside a page in the **Request Log**, and beside a listed page on the **Bing** and **Google** cards.
- **Open Page Insight** at the foot of the Agentimus box in the post editor (published pages).
- A **finding** about one page — for example from the nightly key-page check — opens that page's Insight.

---

## What it shows

From the top:

- **Issues** — what is wrong out on the internet right now, if anything: the page answers an error, Google keeps it out of its index, a noindex is on it.
- **Search Engines** — whether the page opens, whether Google has it indexed, whether Bing flags it, and where it ranks in each engine. Each engine speaks for itself, over its own dates; their numbers are never added together.
- **Searches This Page Ranks For** — the searches each engine reported for this page.
- **AI Assistants** — whether its Markdown copy opens for AI, how many AI bots read it, how many people AI assistants sent, and whether it was cited in the AI answers your citation checks asked.
- **Who Came** — bot reads and readers from AI over the last days, with how many of those bots were checked and proven real, never checked, or proven fake. On a WooCommerce shop it also says what the buyers AI sent to this page spent.
- **Suggestions** — content changes that make the page easier for search and AI to use. They are suggestions, not failures.
- **What AI Is Given** — the description AI assistants receive for this page, and whether you wrote it or it was cut from the page.

---

## Check Now

Page Insight keeps what your site answered for a few minutes, so opening it is quick. **Check Now** asks again: your site for the page and its Markdown copy, and — when they are connected — Google and Bing. A Google check uses one of your daily Google inspections; the button says so.

If Bing answers with an error of its own and no reason, Page Insight says that it was Bing and to try again in a few minutes. That is not a fault on your site.

---

## Edit, at the right place

**Edit** beside a suggestion opens the post editor **at that item**: the matching row in the Readability tab, the description field, or "This page is for". Agentimus opens the box, tab or sidebar it sits in and briefly rings it.

---

## Checked every night

Agentimus looks at your **key pages** every night the way an AI gets them: your homepage, your busiest pages, and any page you choose. Page Insight says whether this page is one of them, why, and when it was last checked.

- **Check it every night** / **Always check it** adds this page by hand (up to 20 pages), so it stays watched even when it is not among the busiest.
- **Stop checking it** removes a page you added.

The nightly check looks for four things:

| Found | When it clears |
|---|---|
| The page answers an error, or redirects off your site | As soon as the page answers again |
| Its Markdown copy answers an error (only where a copy should exist) | As soon as the copy answers again |
| The JSON-LD that was there last time is gone | When it returns — or after 14 days, as the new normal |
| A noindex appeared, or robots.txt now blocks a crawler that sends readers (Bingbot, Googlebot, OAI-SearchBot, PerplexityBot) | When it is lifted — or after 14 days, as the new normal |

The last two can be on purpose, so they count only as a **change** since the last check, and stop being reported after 14 days. Blocking a training crawler such as GPTBot is your choice and is never reported. If your site does not answer the check at all, nothing is reported either way: "could not ask" is never called broken, and never called fixed.

A problem appears in **Findings**, and your connected services (Telegram, Slack, Discord, …) get it through the "new finding" alert.

---

## For AI assistants

A connected assistant reads the same report with `read-page-insight`, including whether the page is checked every night and what the last check found, and can add or remove a page with `watch-page`.
