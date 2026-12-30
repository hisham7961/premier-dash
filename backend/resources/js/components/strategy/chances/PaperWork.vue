<script setup>
/* What a way takes besides money: capacity, tax, law, the steps with who sees to each, the risks, when to stop, and by what the outcome is measured. */
import { computed } from 'vue';
import CenterRegion from '../CenterRegion.vue';
import DataTable from '../../DataTable.vue';
import EvidenceList from '../EvidenceList.vue';
import LawCard from '../LawCard.vue';
import NothingYet from '../../legal/NothingYet.vue';
import RowList from '../../legal/RowList.vue';
import SaidLines from '../SaidLines.vue';
import StatusChip from '../../StatusChip.vue';
import { asWritten } from '../../../lib/bilingual.js';
import { countryName } from '../../../lib/countries.js';
import { formatDate, formatDateRange } from '../../../lib/format.js';
import { isolateFigures } from '../../figureText.js';
import { measuredOf, nameOf } from '../../../lib/strategy/chances.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({ shown: { type: Object, required: true } });
const { t, tn, locale } = useI18n();
const word = (key, values) => t(`strategy.chances.paper.${key}`, values);
const content = computed(() => props.shown.content);
const columnsOf = (part, keys) => keys.map(([key, more]) => ({ key, label: word(`${part}.${key}`), ...more }));

const ENOUGH = { true: ['positive', 'enough'], false: ['danger', 'short'], null: ['neutral', 'notKnown'] };
const capacity = computed(() => (content.value.capacity ?? []).map((one, id) => ({ id, what: one.what, needs: one.needs ?? t('strategy.parts.notKnown'), has: one.has ?? t('strategy.parts.notKnown'), enough: ENOUGH[String(one.is_enough ?? null)] })));
const steps = computed(() => (content.value.roadmap ?? []).map((one, id) => ({
    id, what: one.what, days: formatDateRange(one.starts_on, one.ends_on, locale.value), who: nameOf(props.shown.people, Number(one.person_id)) ?? word('roadmap.nobody'), done: one.done_when,
})));
const LEVELS = { high: 'danger', medium: 'warning', low: 'neutral' };
const risks = computed(() => (content.value.risks ?? []).map((one, key) => ({ key, name: one.what, state: t(`strategy.chances.says.risk.${one.level}`), tone: LEVELS[one.level], about: [one.answer ? word('answer', { what: asWritten(one.answer) }) : word('noAnswer')] })));
const measures = computed(() => (content.value.measures ?? []).map((one) => ({
    key: one.key, name: one.name,
    about: [
        tn(`strategy.chances.work.${one.metric ? 'byItself' : 'byHand'}`, Number(one.over_days)),
        ...one.checkpoints.map((point) => word('checkpoint', { day: formatDate(point.on, locale.value), expected: measuredOf(point.expected, one.currency, locale.value), low: measuredOf(point.low, one.currency, locale.value), high: measuredOf(point.high, one.currency, locale.value) })),
    ],
})));
const tax = computed(() => content.value.tax ?? null);
const law = computed(() => props.shown.law);
</script>

<template>
  <CenterRegion :title="word('capacity.title')">
    <DataTable v-if="capacity.length > 0" :columns="columnsOf('capacity', [['what', { primary: true, prose: true }], ['needs', { prose: true }], ['has', { prose: true }], ['enough']])" :rows="capacity"><template #cell-enough="{ row }"><StatusChip :tone="row.enough[0]" :label="word(`capacity.${row.enough[1]}`)" /></template></DataTable>
    <NothingYet v-else :text="word('capacity.none')" />
  </CenterRegion>

  <CenterRegion :title="word('law')" :subtitle="word('lawNote')">
    <NothingYet v-if="law.withheld" :text="word('lawWithheld')" />
    <LawCard v-else :standing="law" :title="law.country ? t('strategy.chances.basis.lawOf', { country: countryName(law.country, locale) }) : null" />
    <div class="tax">
      <h3>{{ word('tax') }}</h3>
      <template v-if="tax"><StatusChip :tone="tax.is_settled ? 'positive' : 'warning'" :label="word(tax.is_settled ? 'taxSettled' : tax.is_settled === false ? 'taxOpen' : 'taxUnknown')" /><p><bdi>{{ tax.text }}</bdi></p></template>
      <p v-else>{{ word('noTax') }}</p>
    </div>
  </CenterRegion>

  <CenterRegion :title="word('roadmap.title')">
    <DataTable v-if="steps.length > 0" :columns="columnsOf('roadmap', [['what', { primary: true, prose: true }], ['days'], ['who'], ['done', { prose: true }]])" :rows="steps" />
    <NothingYet v-else :text="word('roadmap.none')" />
  </CenterRegion>

  <CenterRegion :title="word('risks')">
    <RowList v-if="risks.length > 0" :rows="risks" /><NothingYet v-else :text="word('noRisks')" />
    <SaidLines v-if="content.stops?.length > 0" class="stops" :said="content.stops" :title="word('stops')" /><p v-else class="stops note">{{ isolateFigures(word('noStops')) }}</p>
  </CenterRegion>

  <CenterRegion :title="word('measures')" :subtitle="word('measuresNote')"><RowList v-if="measures.length > 0" :rows="measures" /><NothingYet v-else :text="word('noMeasures')" /></CenterRegion>
  <CenterRegion framed :title="word('evidence')"><EvidenceList class="inside" :evidence="shown.evidence" /></CenterRegion>
</template>

<style scoped>
.inside { padding: var(--space-4) var(--space-5); }
@media (max-width: 640px) { .inside { padding: var(--space-1) var(--space-4) var(--space-2); } }
.tax { display: grid; justify-items: start; gap: var(--space-2); margin-block-start: var(--space-4); }
.tax h3 { margin: 0; font-size: var(--type-2); font-weight: 500; }
.tax p, .note { margin: 0; max-width: 46rem; font-size: var(--type-1); line-height: var(--leading-body); }
.note { color: var(--text-3); }
.stops { margin-block-start: var(--space-3); }
</style>
