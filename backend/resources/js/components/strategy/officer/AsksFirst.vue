<script setup>
/* What the adviser asks for a yes before it goes on: each piece of work with its day, and allowing or leaving it where it stands. On lime for whoever may answer. */
import { computed } from 'vue';
import FoldedPart from '../../legal/FoldedPart.vue';
import RefusalNote from '../../legal/RefusalNote.vue';
import Tile from '../../layout/Tile.vue';
import UiButton from '../../UiButton.vue';
import { formatDate, formatNumber } from '../../../lib/format.js';
import { sentenceOf } from '../../../lib/strategy/words.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({
    steps: { type: Array, required: true },
    mayAnswer: { type: Boolean, default: false },
    /** The step an answer is on its way for. */
    busy: { type: Number, default: null },
    refusals: { type: Array, default: () => [] },
    grips: { type: Object, default: () => ({}) },
});
defineEmits(['answer']);

/** So many are answered in the first window; the others open under them. */
const FIRST = 6;
const { t, locale } = useI18n();
const word = (key, values) => t(`strategy.cso.officer.day.${key}`, values);
const rows = computed(() => props.steps.map((step) => ({ step, name: sentenceOf(step.work, locale.value), due: word('due', { day: formatDate(step.due_on, locale.value) }), why: sentenceOf(step.why, locale.value), withheld: step.withheld ? word('withheld') : null })));
/** Where all of them are due on one day it is said once, under them. */
const parts = computed(() => [{ key: 'first', rows: rows.value.slice(0, FIRST) }, { key: 'rest', rows: rows.value.slice(FIRST) }].filter((part) => part.rows.length > 0));
</script>

<template>
  <Tile :rank="mayAnswer ? 'signal' : null" :hue="mayAnswer ? null : 'amber'" :title="t('strategy.cso.officer.mandate.forAYes')" :wide="5" :grips="grips">
    <template #acts><strong class="asks__many num">{{ formatNumber(steps.length, { locale }) }}</strong></template>
    <RefusalNote :reasons="refusals" />
    <component :is="part.key === 'rest' ? FoldedPart : 'div'" v-for="part in parts" :key="part.key" v-bind="part.key === 'rest' ? { label: `${word('moreAsks')} (${formatNumber(part.rows.length, { locale })})` } : {}">
      <ul class="asks">
        <li v-for="one in part.rows" :key="one.step.id">
          <p><strong>{{ one.name }}</strong><small>{{ one.due }}<template v-if="one.why"><br>{{ one.why }}</template><template v-if="one.withheld"><br>{{ one.withheld }}</template></small></p>
          <div v-if="mayAnswer" class="asks__acts">
            <UiButton size="sm" variant="primary" :aria-label="`${word('yes')}: ${one.name}`" :loading="busy === one.step.id" :disabled="busy !== null" @click="$emit('answer', one.step, true)">{{ word('yes') }}</UiButton>
            <UiButton size="sm" variant="ghost" :aria-label="`${word('no')}: ${one.name}`" :disabled="busy !== null" @click="$emit('answer', one.step, false)">{{ word('no') }}</UiButton>
          </div>
        </li>
      </ul>
    </component>
  </Tile>
</template>

<style scoped>
.asks { display: grid; margin: 0; padding: 0; list-style: none; }
.asks li { display: flex; align-items: center; justify-content: space-between; gap: var(--space-2) var(--space-3); min-block-size: 52px; }
.asks p { min-width: 0; margin: 0; font-size: var(--type-1); line-height: var(--leading-head); }
.asks strong { display: block; font-size: var(--type-2); font-weight: var(--weight-name); }
.asks small { font-size: var(--type-0); }
.asks__acts { display: flex; flex: none; gap: var(--space-1); }
.asks__many { font-size: var(--type-4); font-weight: var(--weight-figure); }
/* In a hand the work has the line, and its day stands under it beside the two answers. */
@media (max-width: 600px) {
    .asks li { display: grid; grid-template-columns: minmax(0, 1fr) auto; padding-block: var(--space-2); }
    .asks p { display: contents; }
    .asks strong { grid-column: 1 / -1; line-height: var(--leading-head); }
}
</style>
