<script setup>
/* What came of a remedy: the figure before and after, and what else happened in the same days, so that it is not all put down to the work. */
import { computed } from 'vue';
import FigureValue from '../../FigureValue.vue';
import RowList from '../../legal/RowList.vue';
import StatusChip from '../../StatusChip.vue';
import { changeOf, incidentAt, nameOf, OUTCOME_TONES } from '../../../lib/strategy/guard.js';
import { formatDate } from '../../../lib/format.js';
import { isolateFigures } from '../../figureText.js';
import { sentenceOf } from '../../../lib/strategy/words.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({ result: { type: Object, required: true }, measure: { type: Object, default: null } });
const { t, locale } = useI18n();
const word = (key) => t(`strategy.guard.work.${key}`);
const change = computed(() => {
    const told = changeOf(props.result.change, props.result.in_points, locale.value);
    if (told === null) return t('strategy.parts.notKnown');

    return props.result.in_points ? t('strategy.guard.incident.points', { value: told }) : told;
});
const beside = computed(() => props.result.beside.map((one, index) => ({
    key: index, name: isolateFigures(sentenceOf(one.title, locale.value)), to: one.incident_id && one.kind === 'incident' ? incidentAt(one.incident_id) : null, about: [formatDate(one.on, locale.value)],
})));
</script>

<template>
  <div class="came">
    <p class="came__head"><strong>{{ word('result') }}</strong><StatusChip :tone="OUTCOME_TONES[result.outcome]" :label="sentenceOf(result.outcome_said, locale)" /><span v-if="measure">{{ nameOf(measure, locale) }}</span></p>
    <dl>
      <div><dt>{{ word('before') }}</dt><dd><FigureValue :metric="result.before" :kind="measure?.kind ?? 'money'" /></dd></div>
      <div><dt>{{ word('after') }}</dt><dd><FigureValue :metric="result.after" :kind="measure?.kind ?? 'money'" /></dd></div>
      <div><dt>{{ word('change') }}</dt><dd>{{ isolateFigures(change) }}</dd></div>
    </dl>
    <template v-if="beside.length > 0">
      <p class="came__beside"><strong>{{ word('beside') }}</strong> {{ word('besideNote') }}</p>
      <RowList :rows="beside" />
    </template>
  </div>
</template>

<style scoped>
.came { display: grid; gap: var(--space-2); padding-block-start: var(--space-3); border-block-start: 1px solid var(--border); }
.came p { margin: 0; font-size: var(--type-1); line-height: var(--leading-body); }
.came__head { display: flex; flex-wrap: wrap; align-items: center; gap: var(--space-2) var(--space-3); }
.came__head span:last-child:not(.chip), .came__beside { color: var(--text-muted); }
.came__beside strong { color: var(--text); font-weight: 500; }
.came dl { display: grid; grid-template-columns: repeat(auto-fit, minmax(9rem, 1fr)); gap: var(--space-2) var(--space-5); margin: 0; }
.came dt { font-size: var(--type-1); color: var(--text-muted); }
.came dd { margin: var(--space-1) 0 0; font-size: var(--type-2); font-weight: 500; font-variant-numeric: tabular-nums; }
</style>
