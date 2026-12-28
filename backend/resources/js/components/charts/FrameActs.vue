<script setup>
/* What may be done with a drawing: lay the period before over it, open the records behind it, read it as a table. */
import { computed } from 'vue';
import { useOpening } from './pointer.js';
import { useI18n } from '../../i18n/index.js';

const props = defineProps({
    canCompare: { type: Boolean, default: false },
    records: { type: [String, Object], default: null },
    hasTable: { type: Boolean, default: false },
});
const compare = defineModel('compare', { type: Boolean, default: false });
const table = defineModel('table', { type: Boolean, default: false });
const { t } = useI18n();
const { opens } = useOpening();
const recordsAt = computed(() => opens(props.records));
</script>

<template>
  <div class="acts">
    <button v-if="canCompare && !table" type="button" class="acts__one" :aria-pressed="compare" @click="compare = !compare">{{ t('chart.kit.compare') }}</button>
    <router-link v-if="recordsAt" :to="recordsAt" class="acts__one">{{ t('chart.kit.records') }}</router-link>
    <button v-if="hasTable" type="button" class="acts__one acts__one--mark" :aria-pressed="table" :aria-label="t('chart.kit.asTable')" :title="t(table ? 'chart.kit.asPicture' : 'chart.kit.asTable')" @click="table = !table">
      <svg viewBox="0 0 20 20" width="18" height="18" aria-hidden="true"><path v-if="!table" d="M3 4.5h14v11H3zM3 8.5h14M3 12h14M8 8.5v7" /><path v-else d="M4 16.5v-6M10 16.5v-12M16 16.5v-9" /></svg>
    </button>
  </div>
</template>

<style scoped>
.acts { display: flex; flex-wrap: wrap; align-items: center; justify-content: flex-end; min-inline-size: 0; gap: var(--space-1); margin-inline: auto -7px; }
.acts__one { display: inline-flex; align-items: center; justify-content: center; min-block-size: 32px; padding: 0 10px; border: 0; border-radius: var(--corner-pill); background: none; color: var(--text-2); font: inherit; font-size: var(--type-0); cursor: pointer; transition: background-color var(--time-quick), color var(--time-quick); }
a.acts__one { text-decoration: underline; text-underline-offset: 4px; }
.acts__one--mark { inline-size: 32px; padding: 0; color: var(--text-3); }
.acts svg { fill: none; stroke: currentColor; stroke-width: 1.5; stroke-linecap: round; stroke-linejoin: round; }
.acts__one[aria-pressed='true'] { background: var(--bone); color: var(--on-bone); }
.acts__one:focus-visible { outline: 2px solid var(--signal-ink); outline-offset: 2px; }
@media (hover: hover) { .acts__one:not([aria-pressed='true']):hover { background: var(--up); color: var(--text); } }
@media (pointer: coarse) { .acts__one { min-block-size: 44px; } .acts__one--mark { inline-size: 44px; } }
@media print { .acts { display: none; } }
</style>
