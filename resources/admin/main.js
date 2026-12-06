import { createApp } from 'vue';
import App from './App.vue';
import { tip } from './js/tip.js';
import Brief from './components/Brief.vue';
import InlineAlert from './components/InlineAlert.vue';
import Short from './components/Short.vue';
import { initTheme } from './js/theme.js';
import { bindRatingLink } from './js/ratingLink.js';
import { createApi } from './js/api.js';
import './css/app.css';
import './css/integrations.css'; // the Integrations screen — same tokens, split by size
import './css/schemes.css'; // per-admin-color-scheme dark palettes — bundled after app.css

const mount = document.getElementById('agentimus-app');

// Resolve light/dark/system before the app mounts, so the first paint is
// already in the right mode — no flash of the wrong theme.
initTheme();

if (mount) {
  // Data injected by wp_localize_script (Admin::bootstrap_data()).
  const boot = window.AgentimusData || {};
  const app = createApp(App, { boot });
  app.directive('tip', tip); // v-tip="…" — the custom tooltip, replacing native title="…".
  app.component('Brief', Brief);
app.component('InlineAlert', InlineAlert);
app.component('Short', Short); // <Brief short="…">full text</Brief> — a switch's one-line hint, the rest behind an ⓘ.
  app.mount(mount);
  const ratingApi = createApi(boot);
  bindRatingLink(document, (answer) => ratingApi.reviewAck(answer));
}
