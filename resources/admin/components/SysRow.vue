<script>
/** One row of What Your Site Runs: a name, its status, and (with `to`) a way to the place behind it. */
export default {
  name: 'SysRow',
  props: { label: { type: String, required: true }, to: { type: Object, default: null } },
  emits: ['go'],
};
</script>

<template>
  <li>
    <component :is="to ? 'button' : 'div'" :type="to ? 'button' : null" class="ar-sys__row" :class="{ 'is-go': to }" @click="to && $emit('go', to)">
      <span class="ar-sys__row-l">{{ label }}</span>
      <span class="ar-sys__row-s"><slot /></span>
    </component>
  </li>
</template>
