<script setup>
/* What a paper comes to: first what it lacks, then whether what was asked of it is met. While something is lacking nothing is recommended. */
import { computed } from 'vue';
import CenterRegion from '../CenterRegion.vue';
import DataTable from '../../DataTable.vue';
import FactList from '../../legal/FactList.vue';
import SaidLines from '../SaidLines.vue';
import StatusChip from '../../StatusChip.vue';
import { comesTo, criterionOf, labelOf, nameOf, REVIEW_TONES, sumOf, VERDICT_TONES, written } from '../../../lib/strategy/chances.js';
import { formatDate } from '../../../lib/format.js';
import { sentenceOf } from '../../../lib/strategy/words.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({ shown: { type: Object, required: true } });
const { t, locale } = useI18n();
const word = (key, values) => t(`strategy.chances.paper.${key}`, values);
const content = computed(() => props.shown.content);
const facts = computed(() => [
    { key: 'needed', label: word('needed'), value: sumOf(props.shown.figures.needed, locale.value) ?? word('notWorkedOut'), note: word('neededNote'), sentence: true },
    { key: 'budget', label: word('budget'), value: sumOf(content.value.budget, locale.value), sentence: true },
    { key: 'responsible', label: word('responsible'), value: written(nameOf(props.shown.people, Number(content.value.responsible_id))), sentence: true },
    { key: 'until', label: word('until'), value: content.value.until ? formatDate(content.value.until, locale.value) : null, sentence: true },
]);
const columns = computed(() => [['measure', { primary: true }], ['asked', { numeric: true, sentence: true }], ['came', { numeric: true }], ['met']].map(([key, more]) => ({ key, label: word(`criteria.${key}`), ...more })));
const currency = computed(() => { const way = content.value.alternatives.find((one) => one.is_chosen); return props.shown.figures.alternatives?.[way?.key]?.currency ?? null; });
const criteria = computed(() => props.shown.criteria.map((one) => ({
    id: one.measure, measure: sentenceOf(one.label, locale.value), asked: criterionOf(one, currency.value, { t, locale: locale.value }), one,
    came: one.came_to === null ? word(one.is_met === null ? 'notWorkedOut' : one.is_met ? 'neverOut' : 'never') : comesTo(one.measure, one.came_to, currency.value, locale.value),
})));
const met = (one) => (one.is_met === null ? ['neutral', word('metUnknown')] : one.is_met ? ['positive', word('isMet')] : ['danger', word('isNotMet')]);
</script>

<template>
  <CenterRegion :title="word('outcome')">
    <div class="outcome">
      <div class="outcome__chips">
        <StatusChip :tone="VERDICT_TONES[shown.verdict.value]" :label="labelOf(shown.verdict, locale)" />
        <StatusChip v-if="shown.review" :tone="REVIEW_TONES[shown.review.value]" :label="labelOf(shown.review, locale)" />
      </div>
      <SaidLines v-if="shown.gaps.rows.length > 0" :said="shown.gaps.rows" :title="word('lacks')" tone="danger" />
      <SaidLines v-if="shown.verdict.because.length > 0" :said="shown.verdict.because" />
      <p class="outcome__summary"><bdi>{{ content.summary }}</bdi></p>
      <FactList :facts="facts" />
      <DataTable v-if="criteria.length > 0" :columns="columns" :rows="criteria"><template #cell-met="{ row }"><StatusChip :tone="met(row.one)[0]" :label="met(row.one)[1]" /></template></DataTable>
      <p class="outcome__note">{{ sentenceOf(shown.about, locale) }}</p>
    </div>
  </CenterRegion>
</template>

<style scoped>
.outcome { display: grid; grid-template-columns: minmax(0, 1fr); gap: var(--space-3); }
.outcome__chips { display: flex; flex-wrap: wrap; gap: var(--space-2); }
.outcome__summary { margin: 0; max-width: 46rem; font-size: var(--type-2); line-height: var(--leading-body); white-space: pre-line; }
.outcome__note { margin: 0; max-width: 46rem; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-muted); }
</style>
