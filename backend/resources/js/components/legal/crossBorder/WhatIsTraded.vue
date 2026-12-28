<script setup>
/*
 * What this entity sold and bought over the same days: goods, services, subscriptions, imports,
 * purchases whose tax it owes itself, orders and expenses, and its sales by category of products.
 *
 * They are the figures a rule is told. It asks for them by itself, because more than a dozen are read
 * for it and the first figure of the page does not wait for them. Where nobody said what some lines
 * were a figure is a span, and under its name stands what would settle it.
 */
import { computed } from 'vue';
import DataTable from '../../DataTable.vue';
import ExplainNotes from '../../ExplainNotes.vue';
import FigureValue from '../../FigureValue.vue';
import ListNotes from '../ListNotes.vue';
import NothingYet from '../NothingYet.vue';
import PageSection from '../../PageSection.vue';
import ResourceState from '../../ResourceState.vue';
import { crossBorder as api } from '../../../api/endpoints.js';
import { useEntityResource, useFilingPeriod } from '../../../composables/useLegalScope.js';
import { useOpenable } from '../../../composables/useOpenable.js';
import { useI18n } from '../../../i18n/index.js';
import { isolateFigures } from '../../figureText.js';
import { categoryRows, tradedNotes, whyNothingIsTraded } from '../../../lib/dealings.js';
import { inLocale, saidIn } from '../../../lib/bilingual.js';
import { isAvailable, isRange } from '../../../lib/metric.js';
import { wayOut } from '../../../lib/legalDuty.js';

const props = defineProps({
    /** One company's books, or null for all of the entity's. */
    company: { type: [String, Number], default: null },
});

const { t, tn, locale } = useI18n();
const say = computed(() => ({ t, tn, locale: locale.value }));
const opens = useOpenable();
const { period } = useFilingPeriod();
const traded = useEntityResource(
    (entity, signal) => api.traded(entity, { from: period.value.from, to: period.value.to, company: props.company ?? undefined }, signal),
    () => `${period.value.key} ${props.company ?? ''}`,
);

const data = computed(() => traded.data.value?.data ?? { sold: [], bought: [], categories: { is_open: false, rows: [] } });
const lines = computed(() => [...data.value.sold, ...data.value.bought]);
const nothing = computed(() => whyNothingIsTraded(lines.value, say.value));
const answered = computed(() => traded.data.value !== null && ['ready', 'loading'].includes(traded.state.value));

const sides = computed(() => ['sold', 'bought'].map((side) => ({
    side, lines: data.value[side].filter((line) => line.is_open), notes: tradedNotes(data.value[side], say.value),
})));
const categories = computed(() => categoryRows(data.value.categories, say.value));
const byCategory = computed(() => data.value.categories.is_open && !data.value.categories.why);

const columnsFor = (first) => [
    { key: 'called', label: t(`legal.crossBorder.traded.${first}`), primary: true },
    { key: 'amount', label: t('legal.crossBorder.traded.amount'), numeric: true, sentence: true },
];

/** Why there may be more of it, and what would settle that. Why there is none at all stands under the table. */
const doubt = (row) => [isAvailable(row.amount) || isRange(row.amount) ? saidIn(row.because, locale.value) : null, saidIn(row.to_do, locale.value)]
    .filter(Boolean).join(' ');
const wayTo = (row) => (row.to_do?.path && opens(row.to_do.path) ? row.to_do.path : null);

const explained = computed(() => [
    inLocale(traded.data.value?.meta, 'note', locale.value),
    ...lines.value.filter((line) => line.is_open && !line.is_part && line.source)
        .map((line) => t('legal.crossBorder.traded.about', { name: saidIn(line.called, locale.value), what: saidIn(line.source, locale.value) })),
]);
</script>

<template>
  <PageSection v-if="!answered || nothing" :title="t('legal.crossBorder.traded.title')">
    <ResourceState :resource="traded" :rows="8"><NothingYet :text="nothing" /></ResourceState>
  </PageSection>
  <template v-else>
    <PageSection v-for="{ side, lines: open, notes } in sides" :key="side" :title="t(`legal.crossBorder.traded.${side}`)" :framed="open.length > 0">
      <DataTable v-if="open.length > 0" :columns="columnsFor('what')" :rows="open" row-key="key">
        <template #cell-called="{ row }">
          <span class="line" :class="{ 'line--part': row.is_part }">{{ saidIn(row.called, locale) }}</span>
          <span v-if="doubt(row)" class="under">{{ isolateFigures(doubt(row)) }}</span>
          <router-link v-if="wayTo(row)" :to="wayTo(row)" class="way">{{ wayOut(wayTo(row), t) }}</router-link>
        </template>
        <template #cell-amount="{ row }">
          <FigureValue :metric="row.amount" :kind="row.is_number ? 'count' : 'money'" />
          <span v-if="row.at_least && isAvailable(row.amount)" class="under">{{ t('legal.crossBorder.dealing.atLeast') }}</span>
        </template>
      </DataTable>
      <ListNotes :notes="notes" />
    </PageSection>

    <PageSection v-if="byCategory" :title="t('legal.crossBorder.traded.byCategory')" :framed="categories.length > 0">
      <DataTable v-if="categories.length > 0" :columns="columnsFor('category')" :rows="categories">
        <template #cell-called="{ row }">
          <bdi class="line">{{ saidIn(row.called, locale) }}</bdi>
          <span v-if="row.to_do" class="under">{{ saidIn(row.to_do, locale) }}</span>
        </template>
        <template #cell-amount="{ row }"><FigureValue :metric="row.amount" /></template>
      </DataTable>
      <NothingYet v-else :text="t('legal.crossBorder.traded.nothingSold')" />
      <ListNotes :notes="tradedNotes(categories, say)" />
    </PageSection>

    <ExplainNotes :notes="explained" />
  </template>
</template>

<style scoped>
.line { color: var(--text); font-weight: 500; }
.line--part { font-weight: 400; padding-inline-start: var(--space-4); }
.under { display: block; max-width: 40rem; font-size: var(--type-0); line-height: var(--leading-body); color: var(--text-muted); white-space: normal; }
.way { display: inline-block; font-size: var(--type-0); line-height: var(--leading-body); font-weight: 500; color: var(--brand-ink); text-decoration-line: underline; }
</style>
