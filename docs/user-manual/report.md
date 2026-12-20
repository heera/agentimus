---
title: Report
parent: User Manual
nav_order: 3.2
---

## What the Report screen answers

Every other screen answers *"how is this part of my site doing?"*. The **Report** screen answers a different question: **what happened here between two dates?**

You reach it under **More → Traffic → Report**. Pick a window at the top — **Today**, **Yesterday**, **7 Days**, **30 Days**, or **Pick Dates** for any two days you like — and the whole page re-reads for that window:

- **Requests** — how many requests assistants, crawlers and scripts made to your site, and who made the most. The busiest five are named and the rest share one **All others** row, so the rows add up to the total. Your site's own requests to itself are left out, as they are in the Request Log.
- **Visits from AI** — how many people arrived from an AI answer, and which assistant sent them.
- **What acted here** — how many things a connected AI assistant did on your site.
- **In search** — clicks and impressions from the engines you have connected.
- **Citations** — whether a citation check ran in that window, and what it found.
- **Readiness score** — where your site stands.
- **One thing worth doing** — the single most valuable open item, with the button that opens it.

Every block ends in the link that opens the screen owning that detail, so the Report never becomes a second version of a screen you already have.

---

## It is the same reading as your weekly email

The Report screen and the [weekly email digest](weekly-digest.html) are built by the same code, asking the same producers. They cannot tell you two different things, because there is only one of them counting. The email is that reading posted to you once a week; this screen is the same reading, for any window, on demand.

---

## Each block says how fresh it can be

This is the part that makes the page trustworthy. A date does not mean the same thing to every number, so each block states what it can know:

| Freshness line | What it means |
|---|---|
| **live · to this minute** | Your own log answers the window exactly. Reads, visits and assistant actions are all live. |
| **reported a day or more behind** | Google and Bing publish their search data days late. The block names the newest day each engine has actually published rather than printing a zero — a zero here would read as "nobody searched", when it means "not reported yet". |
| **as of now** | Your score and the top fix describe the site as it stands, not as it stood on a date. They read the same whichever days you pick, and say so. |

---

## Your dashboard opens with today

The same reading for the day you are in sits at the top of the **Dashboard**, above the cards: how many requests came in, how many people arrived from an AI answer, what assistants did, each against yesterday, and one sentence naming who. **See any range →** opens the full Report screen.

Only the numbers that can honestly mean *today* appear there. Your score and the top fix are not among them — they read the same all week, so they stay where they already live: the score in the rail beside the card, the fix on [Findings](findings.html).

---

## Days here follow your site's timezone

A day starts at midnight in **your site's timezone** (**Settings → General → Timezone**) — here, in the Request Log, on the dashboard, in the weekly email and in what connected assistants are told. If that setting is wrong, correct it there and the request counts follow at once.

If your own clock is on another date than your site — you are travelling, or the site is still on WordPress's default of UTC — the window says **"site day"** next to the date, and hovering it explains why.

Two things keep their own days:

- **Google and Bing** date their own numbers.
- **Visits from AI counted before version 1.64.6** were filed under UTC days. Only a count per day is stored, with no time, so those days cannot be moved. They age out with your retention setting. Requests by AI crawlers carry their exact time, so their older days are right.

---

## A window where nothing happened

On a small site, most single days are quiet, and the page says so in a sentence rather than printing a column of zeros for you to read and discard. That is the ordinary answer, not a fault — widen the window to 7 or 30 days to see the shape of things.
