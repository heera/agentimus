// What "Let Agentimus handle SEO" will and won't do beside Yoast SEO or Rank
// Math, one row per tag (his ask, 12-08: show what it can and can't, with a
// short reason). Shown under the switch and in its confirm dialog.
//
// ⛔ A row follows Agentimus's own switches: with the SEO plugin's copy muted
// (SeoTakeover), a switch that is off here means the page has NONE of that
// tag — so it is a warning, never a quiet yes.
//
// status: 'yes' = Agentimus prints it; 'warn' = Agentimus would, but one of
// its own switches is off; 'no' = Agentimus can't take it over.

/**
 * @param {string} name     The SEO plugin's name ("Yoast SEO").
 * @param {object} settings The saved Agentimus settings.
 * @returns {{key:string,label:string,status:'yes'|'warn'|'no',note:string}[]}
 */
export function takeoverPlan(name, settings) {
  const s = settings || {};
  const description = s.enable_ai_description && s.ai_description_meta_tag;
  return [
    {
      key: 'titles',
      label: 'Titles',
      status: 'yes',
      note: s.enable_seo_titles ? 'Your SEO title, or the post title.' : 'The post title. The per-page SEO title is off.',
    },
    {
      key: 'description',
      label: 'Descriptions',
      status: description ? 'yes' : 'warn',
      note: description
        ? 'Each page’s AI description.'
        : `Pages would have no description. Turn on ${s.enable_ai_description ? '“Set the page meta description too”' : 'AI Description'}.`,
    },
    {
      key: 'cards',
      label: 'Share cards',
      status: s.enable_social_cards ? 'yes' : 'warn',
      note: s.enable_social_cards ? 'Title, description and image for shared links.' : 'Pages would have no share cards. Turn on Social share cards.',
    },
    {
      key: 'canonical',
      label: 'Canonical links',
      status: s.enable_canonicals ? 'yes' : 'warn',
      note: s.enable_canonicals ? 'Every page’s one true address.' : 'Single pages only. Turn on Canonical links for the front page and archives.',
    },
    {
      key: 'schema',
      label: 'Structured data',
      status: s.enable_schema ? 'yes' : 'warn',
      note: s.enable_schema ? 'Who you are and what each page is.' : 'Pages would have none. Turn on “Rich data for search”.',
    },
    {
      key: 'sitemap',
      label: 'Sitemap',
      status: 'no',
      note: `Stays with ${name}. It gives other plugins no way to turn its sitemap off, so Agentimus doesn’t add a second one.`,
    },
  ];
}

/**
 * Whether "Let Agentimus handle SEO" is in force: switched on AND the owner's
 * yes was given beside every SEO plugin active now. A plugin installed later
 * is never taken over on an old yes (SeoContext::approved_for()).
 *
 * @param {object} seo      SeoContext::resolve() payload ({ active_ids }).
 * @param {object} settings The saved Agentimus settings.
 * @returns {boolean}
 */
export function takeoverApproved(seo, settings) {
  const s = settings || {};
  const active = (seo && seo.active_ids) || [];
  if (!s.seo_takeover || !active.length) return false;
  const ok = String(s.seo_takeover_for || '').split(',').map((x) => x.trim());
  return active.every((id) => ok.includes(id));
}
