<script setup>
/* Letters, a row each: what it is about, when it has to be answered, and where it stands. */
import { computed } from 'vue';
import { useRoute } from 'vue-router';
import DataTable from '../../DataTable.vue';
import OpenableName from '../../OpenableName.vue';
import StatusChip from '../../StatusChip.vue';
import { answerBy, inLanguage, nameOf, subjectOf } from '../../../lib/legalWords.js';
import { companyOf, withCompany } from '../../../lib/everyCompany.js';
import { formatDate, formatList } from '../../../lib/format.js';
import { isolateFigures } from '../../figureText.js';
import { SEVERITY_TONES } from './letterTones.js';
import { useLegalVocabulary } from '../../../stores/legalVocabulary.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({
    rows: { type: Array, required: true },
    /** The letters are of several companies, so each row names its own. */
    several: { type: Boolean, default: false },
});

const { t, tn, locale } = useI18n();
const words = useLegalVocabulary();
const route = useRoute();

const columns = computed(() => withCompany([
    { key: 'subject', label: t('legal.letter.column.subject'), primary: true, prose: true },
    { key: 'deadline', label: t('legal.letter.column.deadline') },
    { key: 'severity', label: t('legal.letter.column.severity') },
    { key: 'state', label: t('legal.letter.column.state') },
], props.several, t('legal.frame.company')));

const open = (row) => (row.withheld
    ? route.fullPath
    : { name: 'legal.letter', params: { letter: row.id }, query: { entity: row.legal_entity_id } });

const kindOf = (row) => words.label('letters', 'classification_labels', row.classification);
const answer = (row) => answerBy(row.deadline, { t, tn });
/** Our own letters wait for nobody, and one answered or closed has stopped waiting. */
const settled = (row) => ['not_ours', 'closed', 'answered'].includes(row.deadline?.position);
const foundIn = (row) => t('legal.document.matched', {
    places: formatList(row.matched_in.map((place) => t(`legal.letter.matchedIn.${place}`)), locale.value),
});
</script>

<template>
  <DataTable :columns="columns" :rows="rows" :row-to="open">
    <template #cell-subject="{ row }">
      <p v-if="row.withheld" class="withheld">{{ inLanguage(locale, row.reason, row.reason_ar) }}</p>
      <template v-else>
        <OpenableName :to="open(row)" class="name" @click.stop>
          <bdi v-if="subjectOf(row, locale)">{{ subjectOf(row, locale) }}</bdi>
          <template v-else>{{ t('legal.letter.subjectWithheld') }}</template>
        </OpenableName>
        <div class="about">
          <div v-if="row.direction === 'outgoing'">{{ t('legal.letter.direction.outgoing') }}</div>
          <div>{{ kindOf(row) }}</div>
          <div v-if="row.authority"><bdi>{{ nameOf(row.authority, locale) }}</bdi></div>
          <div v-if="row.authority_reference && !row.masked"><bdi>{{ row.authority_reference }}</bdi></div>
        </div>
        <div v-if="row.matched_in?.length" class="about">{{ foundIn(row) }}</div>
      </template>
    </template>

    <template #cell-company="{ row }"><bdi>{{ companyOf(row, locale) }}</bdi></template>

    <template #cell-deadline="{ row }">
      <div v-if="!row.withheld && !settled(row)" class="stack">
        <div v-if="row.deadline.on" class="figures">{{ isolateFigures(formatDate(row.deadline.on, locale)) }}</div>
        <div class="figures quiet" :class="answer(row).tone ? `tone--${answer(row).tone}` : null">{{ isolateFigures(answer(row).text) }}</div>
      </div>
      <span v-else class="quiet usual">{{ row.withheld ? '' : answer(row).text }}</span>
    </template>

    <template #cell-severity="{ row }">
      <StatusChip v-if="row.severity && !settled(row)" :tone="SEVERITY_TONES[row.severity]" :label="words.label('letters', 'severity_labels', row.severity)" />
      <span v-else class="quiet usual" aria-hidden="true">{{ row.withheld ? '' : '—' }}</span>
    </template>

    <template #cell-state="{ row }">
      <span v-if="!row.withheld">{{ words.label('letters', 'state_labels', row.state) }}</span>
      <span v-else class="usual" />
    </template>
  </DataTable>
</template>

<style scoped>
.name { font-weight: var(--weight-word); color: var(--text); text-decoration: none; }
.name:hover { text-decoration: underline; }
.about {
    display: flex;
    flex-wrap: wrap;
    gap: 0 var(--space-3);
    margin-block-start: var(--space-1);
    font-size: var(--type-1);
    font-weight: 400;
    line-height: var(--leading-body);
    color: var(--text-muted);
}
.withheld { margin: 0; font-size: var(--type-1); font-weight: 400; color: var(--text-muted); }
.stack { display: grid; justify-items: start; gap: var(--space-1); }
.quiet { color: var(--text-muted); }
.tone--danger { font-weight: var(--weight-word); color: var(--danger-text); }
.tone--warning { font-weight: var(--weight-word); color: var(--warning-text); }
@media (max-width: 640px) {
    .stack { justify-items: end; text-align: end; }
    :deep(td:has(.usual)) { display: none; }
}
</style>
