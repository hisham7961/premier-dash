<script setup>
/*
 * A legal entity's past periods, each against the approved rules of its own dates: a tax, or what the
 * law of each year asked for.
 *
 * Not the checks on the books, and kept apart from them: those ask whether a company's records agree
 * with each other, and this asks what the law said a past period should have come to.
 */
import { computed, ref } from 'vue';
import { useRouter } from 'vue-router';
import DataTable from '../../DataTable.vue';
import ExplainNotes from '../../ExplainNotes.vue';
import LeadFigure from '../../LeadFigure.vue';
import PageSection from '../../PageSection.vue';
import ResourceState from '../../ResourceState.vue';
import StartComparison from './StartComparison.vue';
import UiButton from '../../UiButton.vue';
import { audit as api } from '../../../api/endpoints.js';
import { isolateFigures } from '../../figureText.js';
import { useBooksOf } from '../../../composables/useBooks.js';
import { useEntityResource } from '../../../composables/useLegalScope.js';
import { useI18n } from '../../../i18n/index.js';
import { formatDate, formatDateRange, formatDateTime, formatNumber } from '../../../lib/format.js';
import { counted, inLanguage, notComparedLine } from '../../../lib/legalAudit.js';

const { t, tn, locale } = useI18n();
const router = useRouter();
const { address } = useBooksOf();
const comparisons = useEntityResource((entity, signal) => api.comparisons(entity, signal));

const meta = computed(() => comparisons.data.value?.meta ?? {});
const number = (value) => formatNumber(value, { locale: locale.value });
const range = ({ scope }) => isolateFigures(formatDateRange(scope.from, scope.to, locale.value));

const rows = computed(() => (comparisons.data.value?.data ?? []).map((run) => ({
    ...run,
    compared: run.period_counts.examined,
    notCompared: run.period_counts.not_checked,
    notReached: run.period_counts.not_attempted,
})));
const latest = computed(() => rows.value[0] ?? null);

const columns = computed(() => [
    { key: 'subject', label: t('legal.audit.law.what'), primary: true },
    { key: 'range', label: t('legal.audit.law.range') },
    { key: 'by', label: t('legal.audit.law.frequency') },
    { key: 'compared', label: t('legal.audit.law.compared'), numeric: true },
    { key: 'notCompared', label: t('legal.audit.law.notCompared'), numeric: true },
    ...(rows.value.some((run) => run.notReached > 0) ? [{ key: 'notReached', label: t('legal.audit.col.notReached'), numeric: true }] : []),
    { key: 'opened', label: t('legal.audit.law.opened') },
]);

const scope = computed(() => (latest.value === null ? [] : [
    t(`legal.audit.law.subject.${latest.value.subject}`),
    t(`legal.audit.law.by.${latest.value.period_frequency}`),
    latest.value.formation_on_record === null
        ? t('legal.audit.law.noFormation')
        : t('legal.audit.law.formation', { date: formatDate(latest.value.formation_on_record, locale.value) }),
    latest.value.earliest_mirrored_document === null
        ? t('legal.audit.years.noRecord')
        : t('legal.audit.years.earliest', { date: formatDate(latest.value.earliest_mirrored_document, locale.value) }),
].map(isolateFigures)));

const short = computed(() => (latest.value === null ? null : notComparedLine(latest.value.period_counts, { tn, locale: locale.value })));

const page = (run, more = {}) => ({ name: 'legal.audit.comparison', params: { run: run.id }, query: { ...address.value, ...more } });

const asking = ref(false);
</script>

<template>
  <ResourceState :resource="comparisons" :rows="5">
    <LeadFigure
      :label="t('legal.audit.law.lead')"
      :metric="counted(latest?.compared ?? 0)"
      kind="count"
      :statement="latest === null ? t('legal.audit.law.never') : null"
    >
      <template #answer>
        <p v-if="short" class="said">{{ isolateFigures(short) }}</p>
        <p class="said">{{ t(latest === null ? 'legal.audit.law.neverBody' : 'legal.audit.law.leadNote') }}</p>
        <UiButton v-if="meta.may?.run" class="act" :variant="latest === null ? 'primary' : 'secondary'" @click="asking = true">
          {{ t('legal.audit.law.compare') }}
        </UiButton>
      </template>
      <template v-if="latest !== null" #default>
        <p class="days figures">{{ range(latest) }}</p>
        <ul class="lines figures">
          <li v-for="line in scope" :key="line">{{ line }}</li>
        </ul>
      </template>
    </LeadFigure>

    <p class="standing">{{ t('legal.audit.notAnOpinion') }}</p>

    <PageSection v-if="rows.length > 0" :title="t('legal.audit.law.runs')" framed>
      <DataTable :columns="columns" :rows="rows" :row-to="page">
        <template #cell-subject="{ row }">
          <router-link :to="page(row)" class="subject" @click.stop>{{ t(`legal.audit.law.subject.${row.subject}`) }}</router-link>
        </template>
        <template #cell-range="{ row }"><span class="figures">{{ range(row) }}</span></template>
        <template #cell-by="{ row }">{{ t(`legal.audit.law.by.${row.period_frequency}`) }}</template>
        <template #cell-compared="{ value }">{{ number(value) }}</template>
        <template #cell-notCompared="{ value }">{{ number(value) }}</template>
        <template #cell-notReached="{ value }">{{ number(value) }}</template>
        <template #cell-opened="{ row }"><span class="figures">{{ isolateFigures(formatDateTime(row.opened_at, locale)) }}</span></template>
      </DataTable>
    </PageSection>

    <ExplainNotes
      :title="t('legal.audit.about')"
      :notes="[
        inLanguage(locale, meta.law_in_force_note, meta.law_in_force_note_ar),
        inLanguage(locale, meta.not_an_audit_opinion, meta.not_an_audit_opinion_ar),
        inLanguage(locale, meta.source_is_read_only, meta.source_is_read_only_ar),
      ]"
    />

    <StartComparison :open="asking" @close="asking = false" @begun="router.push(page($event, { going: 1 }))" />
  </ResourceState>
</template>

<style scoped>
.said { margin: var(--space-2) 0 0; max-width: 60ch; font-size: var(--type-2); line-height: var(--leading-body); color: var(--text-muted); }
.act { margin-block-start: var(--space-3); }
.days { margin: 0 0 var(--space-1); font-size: var(--type-2); font-weight: 500; color: var(--text); }
.lines { margin: 0; padding: 0; list-style: none; }
.standing { margin: 0; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-muted); }
.subject { font-weight: 500; color: var(--text); }
.subject:hover { color: var(--brand-ink); }
</style>
