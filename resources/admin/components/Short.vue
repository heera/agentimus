<script>
/**
 * Any paragraph, made short: one plain line on the card, the full text (the
 * slot) behind an ⓘ in the shared v-tip bubble. Brief.vue does this for a
 * switch's hint; this is the same idea for a card's lead or note.
 *
 *   <Short class="ar-card__lead" short="One plain line.">The full paragraph…</Short>
 *
 * Why (12-06 UI review): Visibility's Search tab carried twelve paragraphs of
 * 25–58 words. Nothing is cut: the full text stays in the page for screen
 * readers, only visually hidden, and the ⓘ shows it on hover or focus.
 */
export default {
  name: 'Short',
  props: {
    short: { type: String, required: true },
    tag: { type: String, default: 'p' },
  },
  data() {
    return { full: '' };
  },
  mounted() {
    this.readFull();
  },
  updated() {
    this.readFull();
  },
  methods: {
    readFull() {
      const el = this.$refs.full;
      const text = el ? el.textContent.replace(/\s+/g, ' ').trim() : '';
      if (text !== this.full) this.full = text;
    },
  },
};
</script>

<template>
  <component :is="tag">{{ short }}<span
      v-if="full && full !== short"
      v-tip="full"
      class="ar-brief__i"
      tabindex="0"
      role="img"
      aria-label="More about this"
    ><svg viewBox="0 0 16 16" width="12" height="12" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" aria-hidden="true"><circle cx="8" cy="8" r="6.4" /><path d="M8 7.4v3.2" /><path d="M8 5.1v.1" /></svg></span><template v-if="$slots.after">{{ ' ' }}<slot name="after" /></template><span ref="full" class="ar-brief__full"><slot /></span></component>
</template>
