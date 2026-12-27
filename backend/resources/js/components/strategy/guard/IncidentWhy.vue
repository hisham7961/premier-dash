<script setup>
/*
 * What moved in the same days, for the finding, against it, or as another explanation. The sentence that
 * together is not because stands with it always, and a figure that is not known is told as that. One
 * that is no figure, like a feast in these days, is a sentence and has nothing beside it.
 */
import { computed } from 'vue';
import CenterRegion from '../CenterRegion.vue';
import DataTable from '../../DataTable.vue';
import FigureValue from '../../FigureValue.vue';
import StatusChip from '../../StatusChip.vue';
import { changeOf, CLUE_TONES, spanOf } from '../../../lib/strategy/guard.js';
import { isolateFigures } from '../../figureText.js';
import { sentenceOf } from '../../../lib/strategy/words.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({ diagnosis: { type: Object, required: true } });
const { t, tn, locale } = useI18n();
const word = (key, values) => t(`strategy.guard.incident.${key}`, values);
const said = (one) => sentenceOf(one, locale.value);

const columns = computed(() => [
    { key: 'clue', label: word('clue'), primary: true, prose: true }, { key: 'role', label: word('role') },
    ...['now', 'before', 'change'].map((key) => ({ key, label: word(key), numeric: true, sentence: key === 'change' })),
]);
const rows = computed(() => props.diagnosis.clues.map((one) => {
    const change = changeOf(one.change, one.in_points, locale.value);

    return { id: one.key, one, clue: said(one.name), said: said(one.said), role: said(one.role_said), change: one.is_sentence ? '' : change === null ? t('strategy.parts.notKnown') : one.in_points ? word('points', { value: change }) : change };
}));
const days = computed(() => {
    const one = props.diagnosis.clues.find((clue) => !clue.is_sentence);

    return one ? word('cluesDays', { now: spanOf(one.days, locale.value), before: spanOf(one.days_before, locale.value) }) : null;
});
</script>

<template>
  <CenterRegion framed :title="word('why')" :subtitle="days ? `${said(diagnosis.note)} ${days}` : said(diagnosis.note)" :is-empty="() => rows.length === 0" :empty="word('whyNone')">
    <DataTable :columns="columns" :rows="rows">
      <template #cell-clue="{ row }"><span class="clue"><strong>{{ row.clue }}</strong><span v-if="row.said">{{ row.said }}</span></span></template>
      <template #cell-role="{ row }"><StatusChip :tone="CLUE_TONES[row.one.role]" :label="row.role" /></template>
      <template #cell-now="{ row }"><FigureValue v-if="!row.one.is_sentence" :metric="row.one.now" :kind="row.one.kind" /></template>
      <template #cell-before="{ row }"><FigureValue v-if="!row.one.is_sentence" :metric="row.one.before" :kind="row.one.kind" /></template>
      <template #cell-change="{ row }">{{ isolateFigures(row.change) }}</template>
    </DataTable>
    <p v-if="diagnosis.withheld > 0" class="withheld">{{ tn('strategy.guard.incident.whyWithheld', diagnosis.withheld) }}</p>
  </CenterRegion>
</template>

<style scoped>
.clue { display: flex; flex-direction: column; gap: var(--space-1); }
.clue span, .withheld { font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-muted); }
.withheld { margin: 0; padding: var(--space-3) var(--space-4); }
</style>
