---
title: Writing assistant
parent: User Manual
nav_order: 13
---

# The writing assistant

The **writing assistant** lives in the block editor, as one bar at the bottom of the post: **Ask AI**. You describe what you want, and it writes straight into the post you are looking at — a whole article from an idea, a paragraph where your cursor is, or a change to what is already there.

There is no separate screen and no list of proposed edits to work through. What it writes lands in the post, and every answer carries an **Undo** that puts the post back exactly as it was.

It drafts and revises; **it never publishes and never saves**. Nothing is kept until you save the post yourself.

{: .note }
> This is the most complete of Agentimus's three AI writing surfaces: the field helpers ([Write with AI]({% link user-manual/write-with-ai.md %})) draft the AI description and topics; external agents over the [MCP server]({% link user-manual/mcp-server.md %}) work on your site from *outside*; the writing assistant writes *the post itself*, with you, in the editor.

## What you need first

The bar appears in the editor when two things are true:

1. Agents are set to **Write** (More → AI Access → Connections — the same choice that governs MCP writes).
2. An **AI provider** is connected in WordPress (Settings → Connectors, WordPress 7.0+, your own key — Agentimus never sees it).

## One bar, four jobs

The bar reads what you are doing and says so on its label. You never pick a mode.

| Where you are | What the bar does |
| --- | --- |
| An empty post | Writes the whole thing from your description |
| An empty paragraph | **Write here** — writes at that spot |
| One or more blocks selected | Changes those blocks, and only those |
| Nothing selected | Changes the **whole post** |

Close the bar with its ✕, and bring it back with the **Ask AI** button in the editor's top bar (it is also in the ⋮ menu). Drag the bar by the dots at its left edge to put it wherever suits you — it stays there — and double-click the dots to send it back.

## From idea to article

1. **Describe it.** Open a new post and write a brief in your own words — subject, reader, tone, and a length if you want one ("a practical guide to choosing a first teapot, within 700 words"). The more real detail you give, the less it invents. The buttons under the box start you off with a shape that fits what you are writing.
2. **Outline first — or draft it now.** *Draft It Now* writes the post in one go. *Outline First* puts a working title and the section headings into the post, each with a note saying what it will cover.
3. **Shape the outline in the post.** It is ordinary editor content: rename a heading, drag sections into a new order, delete one, add a Heading block for a new one, rewrite the notes. What is in the post when you press the button is what gets written.
4. **Generate Article.** A short article is written in one pass. A longer one is written part by part, in order, and each part is written having read everything before it — so sections follow on from each other, refer back instead of repeating, and keep one voice. Parts appear in the post as they land.
5. **Check It Over** (optional). When the article is written the bar offers a read-through. It reads the whole piece as an editor would and fixes what it finds: a point made twice, things that disagree, a list that leaves something out, two endings, a paragraph that does not follow. It is offered, never run unasked.

The title, AI description, topics, and suggested categories and tags are filled in alongside — each only where you have not already written your own. Tags and categories that already exist are ticked at once; ones that would be new are named in the notice and created only when you save — a post you never save leaves nothing behind.

### Length is respected

Name a length in the brief and the finished article keeps to it — headings included. "Within 1,000 words" means the article, not each section.

### What it will not make up

The assistant names a real company, product or person only if you named them in your brief. Ask "where should I buy one?" and it describes the kinds of place to look; it does not invent a recommendation for a shop.

### When something goes wrong

A part that fails is tried again quietly. If it still fails, the rest of the article is kept, the bar says which parts are missing, and **Try Those Again** writes only those. If the AI provider asks the site to slow down, the bar waits and carries on.

## Changing what is there

- **A block or a selection.** Select one block or several, say what should change — "make this shorter", "turn this into a list" — and the selection is rewritten. Three paragraphs can come back as two.
- **The whole post.** With nothing selected, describe the change — "make it plainer", "add a short FAQ at the end". Only the blocks that need to change are touched; your tables, embeds and images are left alone.
- **Right here.** Put the cursor in an empty paragraph and say what should be written there.

Every change has **Undo** on its notice, and the editor's own undo steps back through it too.

{: .note }
> If your WordPress defines **Content Guidelines**, the assistant follows them automatically — your brief outranks them, and they outrank the neutral default.

{: .note }
> The assistant writes against the same bar the editor's **Readability** panel grades: a liftable opening summary, quotable paragraph lengths, plain sentences. A fresh article should open with those checks green.

## Images: placeholders, then one click each

The assistant plans images but does not paste them into your text sight-unseen. An article arrives with **image placeholders** — empty image blocks, each already carrying alt text that describes what belongs there — placed after the sections they illustrate.

- **Generate image from the alt text** — a button in every image block's toolbar turns its alt text into a generated image, saved to your media library with the alt text kept. Rewrite the alt, generate again.
- **Featured image (AI)** — a panel in the document sidebar drafts a hero image from the post's title.
- **Or use the library** — every placeholder is a normal image block; pick from your media library as always.

{: .warning }
> Image generation needs an **image-capable plan** on your provider. Free tiers often include text but not images — in that case Generate explains the situation in plain words and the library path always works.

## Boundaries worth knowing

- It never publishes and never saves. A published post stays published, a draft stays a draft, and nothing is kept until you save.
- Pages are written as pages: no invented sections, no tags.
- A length is read from a brief written in English ("700 words"). A brief in another language is written without a word limit.
- It works in the block editor. It is not shown in the code editor view.
- Every request runs as *you*, through the same permission checks as everything else in Agentimus.
