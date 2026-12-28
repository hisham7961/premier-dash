<script setup>
/*
 * How a site answers and how long its pages take. Both come from our own visits: nothing is claimed of the
 * hours between them, and a measurement of ours is not what a visitor waits.
 */
import { computed } from 'vue';
import CenterRegion from '../CenterRegion.vue';
import DataTable from '../../DataTable.vue';
import FactList from '../../legal/FactList.vue';
import FoldedPart from '../../legal/FoldedPart.vue';
import LeadFigure from '../../LeadFigure.vue';
import RowList from '../../legal/RowList.vue';
import SaidLines from '../SaidLines.vue';
import { dayOf, percentOf, waitOf, weightOf } from '../../../lib/strategy/presence.js';
import { formatDateTime, formatNumber } from '../../../lib/format.js';
import { sentenceOf } from '../../../lib/strategy/words.js';
import { useI18n } from '../../../i18n/index.js';

/** `GET /presence/sites/{place}`. */
const props = defineProps({ site: { type: Object, required: true } });
const { t, tn, locale } = useI18n();
const word = (key, values) => t(`strategy.presence.site.${key}`, values);
const count = (n) => formatNumber(n, { locale: locale.value });
const at = (value) => (value ? formatDateTime(value, locale.value) : null);

const answers = computed(() => props.site.availability);
const speed = computed(() => props.site.speed);
const standing = computed(() => [
    { key: 'visits', label: word('visits'), value: answers.value.visits > 0 ? count(answers.value.visits) : null },
    { key: 'unknown', label: word('unknown'), value: answers.value.not_known > 0 ? count(answers.value.not_known) : null },
    { key: 'shut', label: word('shutOut'), value: answers.value.shut_out > 0 ? count(answers.value.shut_out) : null },
    { key: 'last', label: word('lastVisit'), value: at(props.site.tried_at), sentence: true },
    { key: 'certificate', label: word('certificate'), value: dayOf(props.site.certificate_until, locale.value) ?? t('strategy.presence.notKnown'), sentence: true },
    { key: 'walked', label: word('walked'), value: props.site.walked_at ? at(props.site.walked_at) : word('noPages'), sentence: true, note: props.site.walked_at ? tn(`strategy.presence.home.${props.site.is_walk_whole ? 'whole' : 'partly'}`, props.site.pages_read) : null },
]);
const failures = computed(() => (answers.value.last_failures ?? []).map((one) => ({ key: one.at, name: at(one.at), about: [sentenceOf(one.reason, locale.value)] })));
const columns = computed(() => ['day', 'visits', 'answers', 'unknown'].map((key) => ({ key, label: { day: word('day'), visits: word('visits'), answers: t('strategy.presence.home.answers'), unknown: word('unknown') }[key], numeric: key !== 'day', primary: key === 'day' })));
const days = computed(() => [...(answers.value.days ?? [])].reverse().map((one) => ({ ...one, id: one.on })));
const timed = computed(() => [
    { key: 'slowest', label: word('slowest'), value: waitOf(speed.value.slowest_ms, t, locale.value), sentence: true },
    { key: 'size', label: word('size'), value: weightOf(speed.value.middle_bytes, t, locale.value), sentence: true },
    { key: 'pages', label: word('pagesTimed'), value: count(speed.value.pages) },
    { key: 'on', label: word('measured'), value: dayOf(speed.value.on, locale.value), sentence: true },
    { key: 'from', label: word('measuredFrom'), value: speed.value.from ?? word('noPlace'), sentence: true },
]);
</script>

<template>
  <div class="halves">
    <CenterRegion :title="word('answers')">
      <div class="part">
        <LeadFigure v-if="answers.percent !== null" :label="word('answered')" :statement="percentOf(answers.percent, locale)" />
        <SaidLines :said="answers.said" />
        <FactList :facts="standing" />
        <template v-if="failures.length > 0"><h3>{{ word('failures') }}</h3><RowList :rows="failures" /></template>
        <FoldedPart v-if="days.length > 0" :label="word('days')">
          <DataTable :columns="columns" :rows="days">
            <template #cell-day="{ row }">{{ dayOf(row.on, locale) }}</template>
            <template #cell-visits="{ row }">{{ count(row.visits) }}</template>
            <template #cell-answers="{ row }">{{ count(row.answered) }}</template>
            <template #cell-unknown="{ row }">{{ count(row.not_known) }}</template>
          </DataTable>
        </FoldedPart>
      </div>
    </CenterRegion>
    <CenterRegion :title="word('speed')" :subtitle="word('speedSubtitle')">
      <div class="part">
        <template v-if="speed.middle_ms !== null">
          <LeadFigure :label="word('middle')" :statement="waitOf(speed.middle_ms, t, locale)" />
          <SaidLines :said="speed.said" />
          <FactList :facts="timed" />
        </template>
        <SaidLines v-else :said="speed.said" />
      </div>
    </CenterRegion>
  </div>
</template>

<style scoped>
.halves { display: grid; grid-template-columns: repeat(auto-fit, minmax(min(100%, 24rem), 1fr)); gap: var(--space-5); align-items: start; min-width: 0; }
.part { display: grid; gap: var(--space-3); min-width: 0; }
.part h3 { margin: var(--space-2) 0 0; font-size: var(--type-2); font-weight: 500; color: var(--text); }
</style>
