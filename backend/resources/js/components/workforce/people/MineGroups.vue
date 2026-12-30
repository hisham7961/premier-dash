<script setup>
/* What is asked of the reader, a row for each kind with how much of it there is and the faces of whoever waits. Pressed, that kind stands beside and beneath. */
import FigureText from '../../ui/FigureText.vue';
import WhoFace from '../shared/WhoFace.vue';
import { inLocale } from '../../../lib/bilingual.js';
import { useI18n } from '../../../i18n/index.js';

defineProps({
    /** `[{ what, label, label_ar, total, orders }]` */
    groups: { type: Array, required: true },
    label: { type: String, required: true },
});
const chosen = defineModel({ type: String, required: true });
const { locale } = useI18n();
/** Whoever stands behind it, each once. */
const facesOf = ({ orders }) => [...new Map(orders.filter(({ who }) => who).map(({ who }) => [who.id, who])).values()].slice(0, 9);
</script>

<template>
  <ul class="asked" :aria-label="label">
    <li v-for="one in groups" :key="one.what">
      <button type="button" class="asked__one" :class="{ 'is-none': one.total === 0 }" :aria-pressed="chosen === one.what" @click="chosen = one.what">
        <span>{{ inLocale(one, 'label', locale) }}</span>{{ ' ' }}<strong><FigureText :value="one.total" kind="count" /></strong>
        <span v-if="one.total > 0" class="asked__faces" aria-hidden="true"><WhoFace v-for="who in facesOf(one)" :key="who.id" :who="who" :size="44" /></span>
      </button>
    </li>
  </ul>
</template>

<style scoped>
.asked { container: asked / inline-size; display: grid; gap: var(--space-1); margin: 0; padding: 0; list-style: none; }
.asked__one { display: grid; grid-template-columns: minmax(0, 1fr) auto; align-items: center; gap: var(--space-2) var(--space-4); inline-size: 100%; min-block-size: 48px; padding: var(--space-2) var(--space-4); border: 0; border-radius: var(--corner-inner); background: none; color: var(--text); font: inherit; font-size: var(--type-2); line-height: var(--leading-head); font-weight: var(--weight-name); text-align: start; cursor: pointer; }
.asked__one:hover, .asked__one[aria-pressed='true'] { background: var(--rest); }
.asked__one strong { font-size: var(--type-4); font-weight: var(--weight-lead); }
.asked__one:not(.is-none) strong { font-size: var(--type-7); line-height: var(--leading-tight); }
.asked__one:not(.is-none) { padding-block: var(--space-4); }
.is-none { color: var(--text-3); font-weight: var(--weight-text); }
.is-none:hover, .is-none[aria-pressed='true'] { color: var(--text-2); }
.asked__faces { display: flex; flex-wrap: wrap; grid-column: 1 / -1; gap: var(--space-2); }
@container asked (min-width: 600px) {
  .asked__one { grid-template-columns: minmax(0, 1fr) auto minmax(3ch, auto); }
  .asked__one:not(.is-none) { padding-block: var(--space-2); }
  .asked__one strong { grid-column: 3; text-align: end; }
  .asked__faces { grid-area: 1 / 2; }
}
</style>
