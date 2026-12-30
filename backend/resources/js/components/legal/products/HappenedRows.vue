<script setup>
/* What went wrong with a product, a line each: its number, what it is, its day and where it stands. A line leads to its record. */
import OpenableName from '../../OpenableName.vue';
import StatusChip from '../../StatusChip.vue';
import { formatDate } from '../../../lib/format.js';
import { useI18n } from '../../../i18n/index.js';

defineProps({
    /** `{ key, to, reference, says, on, state, tone }` */
    rows: { type: Array, required: true },
    label: { type: String, required: true },
    /** They stand on a block of their matter, whose colour says already that they are open. */
    onBlock: { type: Boolean, default: false },
});
const { locale } = useI18n();
</script>

<template>
  <ul class="went" :aria-label="label">
    <li v-for="row in rows" :key="row.key">
      <OpenableName :to="row.to" class="went__says"><bdi>{{ row.says }}</bdi></OpenableName>
      <span v-if="onBlock" class="went__state">{{ row.state }}</span>
      <StatusChip v-else class="went__state" :tone="row.tone" :label="row.state" />
      <span class="went__under"><bdi>{{ row.reference }}</bdi> <span>{{ formatDate(row.on, locale) }}</span></span>
    </li>
  </ul>
</template>

<style scoped>
.went { display: grid; gap: var(--space-3); margin: 0; padding: 0; list-style: none; }
.went li { display: grid; grid-template-columns: minmax(0, 1fr) auto; align-items: baseline; gap: 0 var(--space-4); }
.went__says { font-size: var(--type-2); font-weight: var(--weight-name); color: inherit; text-decoration: none; overflow-wrap: anywhere; }
.went__says:hover { text-decoration: underline; text-underline-offset: 3px; }
.went__state { font-size: var(--type-1); }
.went__under { display: flex; flex-wrap: wrap; gap: 0 var(--space-3); grid-column: 1 / -1; font-size: var(--type-1); line-height: var(--leading-body); }
</style>
