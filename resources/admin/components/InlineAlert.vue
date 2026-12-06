<script>
/**
 * An inline message on a screen or card: Element Plus's closable alert (his
 * call 12-06), coloured from Agentimus's own palette so it follows light,
 * dark and every admin colour scheme.
 *
 *   <InlineAlert type="error" :text="error" />
 *   <InlineAlert type="warning">Rich text, <a href="…">a link</a>.</InlineAlert>
 *
 * type: 'error' (red — something failed), 'warning' (amber — needs a look),
 * 'info', 'success'. Element Plus calls the red one "error"; it is the danger
 * colour.
 *
 * Closing hides it until the message CHANGES: the alert is keyed by its text,
 * so a new failure always shows, even after the last one was closed.
 *
 * Field-level validation under an input ("That key is taken") stays a hint
 * line, not a box — an alert there is heavier than the mistake.
 */
import { ElAlert } from 'element-plus/es/components/alert/index.mjs';
import 'element-plus/theme-chalk/el-alert.css';

export default {
  name: 'InlineAlert',
  components: { ElAlert },
  props: {
    type: { type: String, default: 'error' },
    // Plain text. Or use the default slot for text with links.
    text: { type: String, default: '' },
    // Optional bold first line; the text or slot then sits under it.
    title: { type: String, default: '' },
    closable: { type: Boolean, default: true },
  },
  computed: {
    // Remount on a new message, so closing one never hides the next.
    key() {
      return this.type + '|' + this.title + '|' + (this.text || (this.$slots.default ? 'slot' : ''));
    },
  },
};
</script>

<template>
  <div v-if="text || title || $slots.default" class="ar-alert" :class="'is-' + type">
    <ElAlert :key="key" :type="type" :closable="closable" show-icon :role="type === 'error' || type === 'warning' ? 'alert' : 'status'">
      <template v-if="title" #title><strong class="ar-alert__title">{{ title }}</strong></template>
      <template v-if="title" #default><div class="ar-alert__text"><slot>{{ text }}</slot></div></template>
      <template v-else #title><span class="ar-alert__text"><slot>{{ text }}</slot></span></template>
    </ElAlert>
  </div>
</template>
