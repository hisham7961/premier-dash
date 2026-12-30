<script setup>
/* Things a market asks of a product, a line each: what it is, what was found, and somebody to see to it where it is open. */
import { computed } from 'vue';
import StatusChip from '../../StatusChip.vue';
import UiButton from '../../UiButton.vue';
import { isolateFigures } from '../../figureText.js';
import { asWork } from './marketAsks.js';
import { calledBy } from '../../../lib/bilingual.js';
import { theUsual } from '../../../lib/sameForAll.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({
    /** From `theAsks()`. */
    rows: { type: Array, required: true },
    acts: { type: Object, required: true },
    opening: { type: String, default: null },
    /** They stand on the lime, where the first of them is the step to take. */
    onSignal: { type: Boolean, default: false },
    /** Two beside each other, where they have a whole piece to themselves. */
    paired: { type: Boolean, default: false },
});
const near = defineModel('near', { type: Number, default: null });
const { t } = useI18n();
/** What most of them share says the key over them, so a word beside one is the word of one that differs. */
const usual = computed(() => theUsual(props.rows.map(({ code }) => code)));
</script>

<template>
  <ul class="asks" :class="{ 'asks--paired': paired }">
    <li v-for="(row, i) in rows" :key="row.key" :class="{ 'is-near': near === row.key }" @pointerenter="near = row.key" @pointerleave="near = null">
      <p class="asks__name"><b>{{ row.name }}</b> <span v-if="row.about">{{ isolateFigures(row.about) }}</span> <StatusChip v-if="row.code !== usual && rows.length > 1" :tone="row.tone" :label="row.state" /></p>
      <p class="asks__says">{{ isolateFigures(row.says) }}</p>
      <UiButton
        v-if="acts.mayAssign && row.part !== 'settled'" size="sm" class="asks__act" :variant="onSignal && i === 0 ? 'primary' : 'secondary'" :loading="opening === `asked-${row.key}`"
        :aria-label="calledBy(t('legal.products.file.assign'), row.name)" @click="acts.assign(asWork(row), `asked-${row.key}`)"
      >{{ t('legal.products.file.assign') }}</UiButton>
    </li>
  </ul>
</template>

<style scoped>
.asks { container-type: inline-size; display: grid; gap: var(--space-4); margin: 0; padding: 0; list-style: none; }
.asks li { display: grid; grid-template-columns: minmax(0, 1fr) auto; align-items: center; gap: 0 var(--space-4); }
.asks p { margin: 0; overflow-wrap: anywhere; }
.asks__name { display: flex; flex-wrap: wrap; align-items: baseline; gap: 0 var(--space-3); font-size: var(--type-2); }
.asks__name b { font-weight: var(--weight-name); }
.asks__name span, .asks__says { font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-2); }
.asks__says { grid-column: 1; }
.asks__act { grid-area: 1 / 2 / span 2; }
.asks li.is-near .asks__name b { text-decoration: underline; text-decoration-color: var(--text-3); text-underline-offset: var(--space-1); }
@container (max-width: 400px) { .asks__act { grid-area: auto / 1; justify-self: start; margin-block-start: var(--space-2); } }
@media (min-width: 1100px) { .asks--paired { grid-template-columns: repeat(2, minmax(0, 1fr)); gap: var(--space-5) var(--space-7); } }
</style>
