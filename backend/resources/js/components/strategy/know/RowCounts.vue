<script setup>
/*
 * What the rows of a brought table would be, as one bar with its words under it: new, different, known already and wrong ones.
 *
 *     <RowCounts :counts="{ new: 3, differs: 1, known: 12, problem: 0 }" />
 */
import { computed } from 'vue';
import { formatNumber } from '../../../lib/format.js';
import { useI18n } from '../../../i18n/index.js';
import { useKnow } from '../../../composables/useKnow.js';

const props = defineProps({ counts: { type: Object, required: true } });
const { locale } = useI18n();
const know = useKnow();
const parts = computed(() => ['new', 'differs', 'known', 'problem'].filter((key) => props.counts[key] > 0).map((key) => ({ key, held: props.counts[key], name: know.nameOf('row_states', key) })));
</script>

<template>
  <div v-if="parts.length > 0" class="counts">
    <p class="counts__bar" aria-hidden="true"><i v-for="one in parts" :key="one.key" :class="`is-${one.key}`" :style="{ flexGrow: one.held }" /></p>
    <p class="counts__says"><span v-for="one in parts" :key="one.key"><i :class="`is-${one.key}`" aria-hidden="true" /><b class="num">{{ formatNumber(one.held, { locale }) }}</b> {{ one.name }}</span></p>
  </div>
</template>

<style scoped>
.counts { display: grid; gap: var(--space-2); inline-size: 100%; min-width: 0; }
.counts p { display: flex; margin: 0; }
.counts__bar { gap: var(--space-1); block-size: 26px; }
.counts__bar i { flex: 1 1 0; min-inline-size: 10px; border-radius: var(--corner-mark); }
.counts__says { flex-wrap: wrap; gap: var(--space-1) var(--space-4); font-size: var(--type-1); line-height: var(--leading-head); color: var(--text-2); }
.counts__says span { display: inline-flex; align-items: center; gap: var(--space-1); }
.counts__says b { font-weight: var(--weight-figure); color: var(--text); }
.counts__says i { inline-size: 12px; block-size: 12px; border-radius: var(--corner-mark); }
.counts .is-new { background: var(--teal-hue); }
.counts .is-differs { background: var(--amber-hue); }
.counts .is-known { background: var(--rest-lit); }
.counts .is-problem { background: repeating-linear-gradient(135deg, var(--coral-hue) 0 3px, transparent 3px 6px); box-shadow: inset 0 0 0 1.5px var(--coral-hue); }
</style>
