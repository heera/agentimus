# Asset-generation sources (dev only)

Scripts and fixtures used to regenerate the WordPress.org **listing assets** in
`../../.wordpress-org/` (the icon, banner and screenshots shown on the plugin
page). This whole `.dev/` directory is excluded from the published plugin via
`.distignore`, so nothing here ships to users — it lives in the repo only so the
listing assets stay reproducible and in one place.

The listing images themselves live in `../../.wordpress-org/`:
`icon-128x128.png` / `icon-256x256.png` / `icon-512x512.png`,
`banner-772x250.png` / `banner-1544x500.png`, and
`screenshot-1.png` … `screenshot-15.png`. Those are what CI publishes to SVN.

## Regenerate the screenshots

`listing-screenshots.cjs` takes all 15 from the local site and frames them. How
to run it is at the top of the file. It writes to a folder outside the plugin;
look at every picture, then copy them into `../../.wordpress-org/`.

Two rules, because of how WordPress.org enlarges a screenshot. It puts the
caption under the picture and shrinks the picture until the caption fits (a tall
one to 28% of its size, a wide one to 50%):

- **Every picture is 16:9** (2560x1440), one readable part of a screen. Never a
  full-page capture.
- **Every caption in `readme.txt` is one line**, about 115 characters at most.

`render-screenshots.mjs`, `editor-screenshot.mjs`, `harness.html` and `data.js`
are the older scripts. They make tall pictures and are no longer used.

## Regenerate the banner
`banner.html` rendered headless at 1544×500, then downscaled to 772×250 → the two
`banner-*.png`.

## Author-local helpers (optional)
`dump_bootstrap.php` (dump the live `Admin::bootstrap_data()` to seed `data.js`),
`gen_activity.py` (build a sample activity payload), `trim.py` (crop trailing
background), `enrich_identity.php` / `restore_identity.php` (temporarily fill the
local identity for a *live* capture, then revert).
