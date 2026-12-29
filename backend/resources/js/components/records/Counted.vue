<script setup>
/*
 * What a list is made of in two or three counts beside each other, each with the mark of its matter: pressed, one of them is what the list
 * is narrowed to, and pressed again it lets go.
 *
 *     <Counted v-model="way" :label="…" :parts="[{ key, name, held, hue }]" picks />
 */
import FigureText from '../ui/FigureText.vue';

defineProps({
    label: { type: String, required: true },
    parts: { type: Array, required: true },
    picks: { type: Boolean, default: false },
});
const chosen = defineModel({ type: String, default: null });
</script>

<template>
  <ul class="counted" :aria-label="label">
    <li v-for="one in parts" :key="one.key" :class="`hue-${one.hue}`">
      <component :is="picks ? 'button' : 'div'" :type="picks ? 'button' : null" class="counted__way" :aria-pressed="picks ? chosen === one.key : null" @click="picks ? chosen = chosen === one.key ? null : one.key : null">
        <i aria-hidden="true" /><strong><FigureText :value="one.held" kind="count" /></strong><span>{{ one.name }}</span>
      </component>
    </li>
  </ul>
</template>

<style scoped>
.counted { display: flex; flex-wrap: wrap; gap: var(--space-2); margin: 0; padding: 0; list-style: none; }
.counted__way { display: flex; align-items: center; gap: var(--space-2); min-block-size: 44px; padding: 0 var(--space-4) 0 var(--space-3); border: 0; border-radius: var(--corner-pill); background: var(--up); color: var(--text-2); font: inherit; font-size: var(--type-1); }
html[dir='rtl'] .counted__way { padding: 0 var(--space-3) 0 var(--space-4); }
button.counted__way { cursor: pointer; }
.counted__way i { inline-size: 14px; block-size: 14px; border-radius: var(--corner-pill); background: var(--hue); }
.counted__way strong { font-size: var(--type-3); font-weight: var(--weight-lead); color: var(--text); }
button.counted__way:not([aria-pressed='true']):hover { color: var(--text); }
.counted__way[aria-pressed='true'], .counted__way[aria-pressed='true'] strong { background: var(--bone); color: var(--on-bone); }
</style>
