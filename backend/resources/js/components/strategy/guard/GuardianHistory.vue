<script setup>
/* The changes that were asked for, how the guardian was set before, and its earlier looks. */
import { computed } from 'vue';
import CenterRegion from '../CenterRegion.vue';
import DataTable from '../../DataTable.vue';
import DecisionBar from '../DecisionBar.vue';
import FoldedPart from '../../legal/FoldedPart.vue';
import RowList from '../../legal/RowList.vue';
import { formatDateTime } from '../../../lib/format.js';
import { isolateFigures } from '../../figureText.js';
import { PROPOSAL_TONES, spanOf } from '../../../lib/strategy/guard.js';
import { sentenceOf, sentencesOf } from '../../../lib/strategy/words.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({ guardian: { type: Object, required: true } });
const emit = defineEmits(['done']);
const { t, tn, locale } = useI18n();
const word = (key, values) => t(`strategy.guard.guardian.${key}`, values);
const at = (value) => formatDateTime(value, locale.value);
const who = (one) => isolateFigures(t(`strategy.guard.incident.${one.by ? 'by' : 'byCenter'}`, { name: one.by, at: at(one.at) }));

const asked = computed(() => props.guardian.proposals.filter(({ state }) => state !== 'suggested').map((one) => ({
    key: one.id, one, name: sentencesOf(one.changes, locale.value).join('. '), about: [who(one)], quote: one.because, state: one.state === 'proposed' ? null : sentenceOf(one.state_said, locale.value), tone: PROPOSAL_TONES[one.state],
})));
const versions = computed(() => props.guardian.versions.map((one) => ({ key: one.version, name: sentencesOf(one.changes, locale.value).join('. '), about: [who(one)], quote: one.because })));
const columns = computed(() => [{ key: 'run', label: word('run'), primary: true }, { key: 'why', label: word('why') }, { key: 'days', label: word('looked') }, { key: 'counted', label: word('counted') }, { key: 'state', label: word('state') }]);
const runs = computed(() => props.guardian.runs.map((one) => ({
    id: one.id, run: at(one.started_at), why: sentenceOf(one.because_said, locale.value), days: spanOf(one.days, locale.value), counted: one.counts.withheld > 0 ? word('countedWithheld') : tn('strategy.guard.guardian.countedOf', one.counts.found ?? 0), state: sentenceOf(one.state_said, locale.value),
})));
</script>

<template>
  <CenterRegion v-if="asked.length > 0" :title="word('asked')">
    <RowList :rows="asked">
      <template #acts="{ row }"><DecisionBar v-if="row.one.state === 'proposed'" :act="() => null" :approval="{ id: row.one.approval_id, status: 'pending', may_decide: false }" @done="emit('done')" /></template>
    </RowList>
  </CenterRegion>
  <FoldedPart :label="word('runs')" :says="runs.length === 0 ? word('noRuns') : tn('strategy.guard.guardian.runsKept', runs.length)"><DataTable :columns="columns" :rows="runs" :state="runs.length === 0 ? 'empty' : 'ready'" :empty-text="word('noRuns')" :most="10" /></FoldedPart>
  <FoldedPart v-if="versions.length > 0" :label="word('versions')" :says="tn('strategy.guard.guardian.versionsKept', versions.length)"><RowList bare :rows="versions" /></FoldedPart>
</template>
