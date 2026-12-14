<script>
/**
 * A switch's explanation, made short. The owner reads one plain line; the
 * full explanation (the slot — the exact text that used to sit under the
 * switch) waits behind an ⓘ, shown in the shared v-tip bubble on hover or
 * keyboard focus. Nothing is cut: screen readers still read the whole text,
 * because the slot stays in the page, only visually hidden.
 *
 * Why (12-06 UI review): 34 of 51 switches in Settings carried 20–113 words
 * each, so finding one switch meant reading a wall of text. His bubble rule
 * applies: the ⓘ glyph alone is the hover target (never the text), with
 * tabindex for the keyboard and cursor:help.
 *
 * A link that must stay clickable ("View the file") goes in the `after`
 * slot: shown after the ⓘ, never hidden.
 *
 * ⚠️ The ⓘ sits INSIDE the switch's <label>: a click on it must not flip the
 * switch, hence @click.prevent.
 */
export default {
  name: 'Brief',
  props: {
    // The one line always shown. Plain words, one sentence.
    short: { type: String, required: true },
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
  <small class="ar-brief">{{ short }}<span
      v-if="full && full !== short"
      v-tip="full"
      class="ar-brief__i"
      tabindex="0"
      role="img"
      aria-label="More about this"
      @click.prevent.stop
    ><svg viewBox="0 0 16 16" width="12" height="12" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" aria-hidden="true"><circle cx="8" cy="8" r="6.4" /><path d="M8 7.4v3.2" /><path d="M8 5.1v.1" /></svg></span><template v-if="$slots.after">{{ ' ' }}<slot name="after" /></template><span ref="full" class="ar-brief__full"><slot /></span></small>
</template>
