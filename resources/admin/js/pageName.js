// How a logged page read is named on screen: the Request Log and the dashboard's
// day report share these, so a page reads the same in both.

// A long title cut by HAND, not by CSS: an ellipsis can only cut between
// whole glyphs, so the leftover width (a space, half a "W") opened a gap
// between "…" and the ↗. The full title rides in the hover bubble.
export function shortTitle(t) {
  return t.length > 24 ? `${t.slice(0, 23).trimEnd()}…` : t;
}

// A stored path is percent-encoded ("/%e0%a6%95/"); show what the owner typed.
export function readablePath(path) {
  try {
    return decodeURIComponent(path);
  } catch (e) {
    return path;
  }
}
