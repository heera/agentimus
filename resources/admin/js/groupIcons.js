// One outline icon per tab-group headline (the serif caption under a tab strip) —
// shared by the Settings groups and the Visibility views. Inline SVG (WP.org: no
// external assets), 24px grid, bold 2px stroke so the mark carries the headline's
// weight. Static strings rendered via v-html; nothing user-supplied passes through.
const OPEN = '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">';

const GROUP_ICONS = {
  // Settings groups
  identity: OPEN + '<circle cx="12" cy="8" r="3.6"/><path d="M4.8 20.2c0-3.8 3.3-6 7.2-6s7.2 2.2 7.2 6"/></svg>',
  discovery: OPEN + '<circle cx="12" cy="12" r="8.6"/><polygon points="15.5 8.5 13.7 13.7 8.5 15.5 10.3 10.3"/></svg>',
  access: OPEN + '<path d="M11 4.2l1.6 4.4 4.4 1.6-4.4 1.6L11 16.2 9.4 11.8 5 10.2l4.4-1.6L11 4.2z"/><path d="M18.3 15.7v4M16.3 17.7h4"/></svg>',
  exposure: OPEN + '<path d="M12 3.4l6.8 2.7v5c0 4.6-3.2 7.9-6.8 9.3-3.6-1.4-6.8-4.7-6.8-9.3v-5z"/></svg>',
  sources: OPEN + '<path d="M18 10h-1.26A8 8 0 1 0 9 20h9a5 5 0 0 0 0-10z"/></svg>',
  // The 12-06 regroup's new keys. read = an open book; search = a magnifier
  // over a page; bots = the old access spark; apps = a plug; reports = a
  // bar chart in a frame.
  read: OPEN + '<path d="M12 6.5c-2-1.6-4.8-2.1-7.8-1.6v12.6c3-.5 5.8 0 7.8 1.6 2-1.6 4.8-2.1 7.8-1.6V4.9c-3-.5-5.8 0-7.8 1.6z"/><path d="M12 6.5v12.6"/></svg>',
  search: OPEN + '<circle cx="10.8" cy="10.8" r="6"/><path d="M15.2 15.2l4.6 4.6"/></svg>',
  bots: OPEN + '<path d="M11 4.2l1.6 4.4 4.4 1.6-4.4 1.6L11 16.2 9.4 11.8 5 10.2l4.4-1.6L11 4.2z"/><path d="M18.3 15.7v4M16.3 17.7h4"/></svg>',
  apps: OPEN + '<path d="M9 3.8v4.4M15 3.8v4.4"/><path d="M6.4 8.2h11.2v3.4a5.6 5.6 0 0 1-11.2 0z"/><path d="M12 17.2v3"/></svg>',
  reports: OPEN + '<rect x="4" y="4" width="16" height="16" rx="2"/><path d="M8.5 16v-4M12 16V8M15.5 16v-6"/></svg>',
  advanced: OPEN + '<path d="M4.2 7.5h8M17.8 7.5h2M4.2 16.5h2M11.8 16.5h8"/><circle cx="14.8" cy="7.5" r="2.3"/><circle cx="8.2" cy="16.5" r="2.3"/></svg>',
  // Visibility views
  results: OPEN + '<path d="M4.5 19.5h15"/><path d="M7.5 15.5v-5M12 15.5v-9M16.5 15.5v-3"/></svg>',
  // Citations — a quotation mark: an AI answer naming this site in its own words.
  citations: OPEN + '<path d="M5 13.5a3.2 3.2 0 1 0 3.2 3.2C8.2 12.4 6.8 8.9 4.4 6.8"/><path d="M14.3 13.5a3.2 3.2 0 1 0 3.2 3.2c0-4.3-1.4-7.8-3.8-9.9"/></svg>',
  settings: OPEN + '<path d="M4.2 7.5h8M17.8 7.5h2M4.2 16.5h2M11.8 16.5h8"/><circle cx="14.8" cy="7.5" r="2.3"/><circle cx="8.2" cy="16.5" r="2.3"/></svg>',
};

// The dashboard's summary tiles — same 24px grid and stroke voice, one mark per
// count: layers (providers/sources), a bolt (capabilities), code brackets (APIs),
// a wrench (tools).
const TILE_ICONS = {
  providers: OPEN + '<path d="M12 3.6l8 4-8 4-8-4z"/><path d="M4 12l8 4 8-4"/><path d="M4 16.4l8 4 8-4"/></svg>',
  capabilities: OPEN + '<path d="M12.9 3.4L6 13h4.4l-1.3 7.6L16 11h-4.4z"/></svg>',
  apis: OPEN + '<path d="M8.3 7.5L3.8 12l4.5 4.5M15.7 7.5l4.5 4.5-4.5 4.5"/></svg>',
  tools: OPEN + '<path d="M19.9 6.8a4.6 4.6 0 0 1-6 4.5l-6.6 6.6a2.1 2.1 0 0 1-3-3l6.6-6.6a4.6 4.6 0 0 1 6-6l-2.8 2.8 2.5 2.5z"/></svg>',
};

// The top bar's screens — one compact mark per tab, same grid and stroke. The
// sliders and compass are deliberately the SAME marks as their Settings-group
// cousins: one concept, one symbol, wherever it appears.
const NAV_ICONS = {
  // Page Insight — a page under a magnifier: one item, looked at closely.
  page: OPEN + '<path d="M13.2 3.6H6.4v16.8h4.2"/><path d="M13.2 3.6l4.4 4.4v2.4"/><circle cx="15.4" cy="15.6" r="3.2"/><path d="M17.8 18l2.4 2.4"/></svg>',
  dashboard: OPEN + '<rect x="4" y="4" width="6.8" height="6.8" rx="1.6"/><rect x="13.2" y="4" width="6.8" height="6.8" rx="1.6"/><rect x="4" y="13.2" width="6.8" height="6.8" rx="1.6"/><rect x="13.2" y="13.2" width="6.8" height="6.8" rx="1.6"/></svg>',
  settings: GROUP_ICONS.settings,
  readiness: OPEN + '<circle cx="12" cy="12" r="8.6"/><path d="M8.4 12.5l2.4 2.4 4.8-5.2"/></svg>',
  discovery: GROUP_ICONS.discovery,
  // Findings — a flag: each row is something the plugin flagged for a look.
  // Not the old checklist (that mark said "things to DO"; half the list is
  // things FOUND — an opportunity is not a chore), and not a magnifier, which
  // reads as search everywhere and Search is now a named view next door.
  findings: OPEN + '<path d="M5.5 20.6V4"/><path d="M5.5 4.9c4.7-2.3 8.4 2.2 13.1 0v8.7c-4.7 2.2-8.4-2.3-13.1 0"/></svg>',
  more: OPEN + '<circle cx="5.2" cy="12" r="1.7"/><circle cx="12" cy="12" r="1.7"/><circle cx="18.8" cy="12" r="1.7"/></svg>',
};

export function groupIcon(key) {
  return GROUP_ICONS[key] || '';
}

export function navIcon(key) {
  return NAV_ICONS[key] || '';
}

export function tileIcon(key) {
  return TILE_ICONS[key] || '';
}
