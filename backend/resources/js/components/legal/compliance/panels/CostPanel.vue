<script setup>
/*
 * What legal work cost, what is owed for it, and what the recorded months say about the next ones.
 *
 * Spent, owed and forecast are three different kinds of figure. They stand beside one another and are
 * added to nothing. What was spent leads, over what it was spent for; what is owed stands beside it and the forecast under that.
 * The budget of the year and every cost that was written down follow.
 */
import { isolateFigures } from '../../../figureText.js';
import { computed, ref, watch } from 'vue';
import CostBudget from './CostBudget.vue';
import DataTable from '../../../DataTable.vue';
import DotCount from '../../../layout/DotCount.vue';
import FigureText from '../../../ui/FigureText.vue';
import Gripping from '../../../layout/Gripping.vue';
import MoneyText from '../../../MoneyText.vue';
import ResourceState from '../../../ResourceState.vue';
import Sheet from '../../../layout/Sheet.vue';
import StateBlock from '../../../StateBlock.vue';
import TablePager from '../../../TablePager.vue';
import Tile from '../../../layout/Tile.vue';
import UiButton from '../../../UiButton.vue';
import MethodsTried from './MethodsTried.vue';
import { compliance as api } from '../../../../api/endpoints.js';
import { useEntityResource } from '../../../../composables/useLegalScope.js';
import { useAuthStore } from '../../../../stores/auth.js';
import { useI18n } from '../../../../i18n/index.js';
import { pagerOf, said, together, wordFor } from '../../../../lib/compliance.js';
import { costFields, costHeld, costPayload } from '../../../../lib/complianceForms.js';
import { formatDate, formatNumber } from '../../../../lib/format.js';

const props = defineProps({
    entity: { type: Number, required: true },
    actions: { type: Object, required: true },
    version: { type: Number, default: 0 },
});

const { t, locale } = useI18n();
const auth = useAuthStore();

const page = ref(1);
const perPage = ref(50);
watch([() => props.entity, perPage], () => { page.value = 1; });

const costs = useEntityResource((entity, signal) => api.costs(entity, signal), () => props.version);
const entries = useEntityResource((entity, signal) => api.costEntries(entity, { page: page.value, per_page: perPage.value }, signal), () => [props.version, page.value, perPage.value].join());
const rows = computed(() => entries.data.value?.data ?? []);
const meta = computed(() => entries.data.value?.meta ?? {});

const columns = computed(() => [
    { key: 'category', label: t('legal.compliance.cost.category'), primary: true },
    { key: 'on_date', label: t('legal.compliance.cost.when') },
    { key: 'about', label: t('legal.compliance.cost.about') },
    { key: 'amount', label: t('legal.compliance.cost.amount'), numeric: true },
    ...(props.actions.mayWrite.value ? [{ key: 'do', label: t('legal.compliance.actions') }] : []),
]);
const sums = computed(() => costs.data.value.data);
/** What it was spent for: how many costs of each kind, the most first. */
const kinds = computed(() => Object.entries(sums.value.incurred.meta?.rows_by_category ?? {}).sort((a, b) => b[1] - a[1])
    .map(([key, n]) => ({ key, n, name: wordFor(meta.value.categories ?? [], key, locale.value) })));
const mostOfKind = computed(() => Math.max(1, ...kinds.value.map(({ n }) => n)));
const about = (row) => together([
    said(row, locale.value, 'description'),
    row.obligation && said(row.obligation, locale.value, 'title'),
    row.legal_case && (row.legal_case.withheld ? t('legal.compliance.cost.caseWithheld') : said(row.legal_case, locale.value, 'title')),
    row.fine_of && (row.fine_of.withheld ? t('legal.compliance.cost.fineWithheld') : t('legal.compliance.cost.fineOf', { risk: said(row.fine_of, locale.value, 'title') })),
], locale.value);

/** What was paid for, in the words it was written down with, or its kind where nobody wrote any. */
const nameOf = (row) => said(row, locale.value, 'description') || wordFor(meta.value.categories ?? [], row.category, locale.value);
const write = (row = null) => props.actions.ask({
    title: t(row ? 'legal.compliance.cost.revise' : 'legal.compliance.cost.add'),
    about: row && nameOf(row),
    fields: costFields(t, meta.value),
    held: row ? costHeld(row) : [],
    save: (values) => (row ? api.reviseCost(props.entity, row.id, costPayload(values)) : api.addCost(props.entity, costPayload(values))),
});
const remove = (row) => props.actions.ask({
    title: t('legal.compliance.cost.remove'),
    about: nameOf(row),
    note: t('legal.compliance.cost.removeNote'),
    fields: [],
    save: () => api.removeCost(props.entity, row.id),
    saveLabel: t('legal.compliance.cost.remove'),
    danger: true,
});
</script>

<template>
  <ResourceState :resource="costs" :rows="3">
    <StateBlock v-if="sums.currency === null" state="empty" :title="t('legal.compliance.cost.noCurrency')" :body="said(costs.data.value.meta, locale, 'reason')" />
    <Gripping v-else form="step" :wide="7" :rows="[130, 130]">
      <template #lead="{ grips }">
        <Tile rank="lead" :title="t('legal.compliance.cost.incurred')" :wide="12" :grips="grips">
          <p class="figure"><FigureText :metric="sums.incurred" kind="money" reason /></p>
          <p class="line">{{ t('legal.compliance.cost.since', { date: formatDate(sums.window.from, locale) }) }}</p>
          <p class="line">{{ t('legal.compliance.cost.apart') }}</p>
          <ul v-if="kinds.length > 0 && meta.categories" class="kinds">
            <li v-for="kind in kinds" :key="kind.key"><span>{{ kind.name }}</span><DotCount :count="kind.n" :of="mostOfKind" hue="sky" /><span class="num">{{ formatNumber(kind.n, { locale }) }}</span></li>
          </ul>
        </Tile>
      </template>
      <template #beside="{ grips }">
        <Tile hue="amber" :title="t('legal.compliance.cost.committed')" :grips="grips"><p class="next"><FigureText :metric="sums.committed" kind="money" reason /></p></Tile>
      </template>
      <Tile :title="t('legal.compliance.cost.ahead')">
        <p class="line">{{ isolateFigures(t('legal.compliance.cost.forecast', { months: costs.data.value.meta.horizon_months })) }}</p>
        <p class="next" :class="{ 'next--word': sums.forecast.state !== 'ok' }"><FigureText :metric="sums.forecast" kind="money" reason /></p>
        <MethodsTried :metric="sums.forecast" />
      </Tile>
    </Gripping>
  </ResourceState>

  <CostBudget v-if="auth.can('targets.view') && auth.can('finance.view_expenses')" :entity="entity" :actions="actions" :version="version" />

  <Sheet :title="t('legal.compliance.cost.entries')">
    <template v-if="actions.mayWrite.value && entries.state.value === 'ready'" #acts><UiButton size="sm" @click="write()">{{ t('legal.compliance.cost.add') }}</UiButton></template>
    <ResourceState :resource="entries" :rows="4">
      <DataTable :columns="columns" :rows="rows" :empty-text="t('legal.compliance.cost.none')">
        <template #cell-category="{ row }">
          {{ wordFor(meta.categories, row.category, locale) }}
          <span class="quiet">{{ wordFor(meta.states, row.state, locale) }}</span>
        </template>
        <template #cell-on_date="{ value }">{{ formatDate(value, locale) }}</template>
        <template #cell-about="{ row }">
          <bdi v-if="about(row)">{{ about(row) }}</bdi>
          <span v-if="row.reference" class="quiet mono"><bdi>{{ row.reference }}</bdi></span>
        </template>
        <template #cell-amount="{ row }"><MoneyText :value="row.amount" :currency="row.currency" /></template>
        <template #cell-do="{ row }">
          <span class="do">
            <UiButton size="sm" variant="ghost" @click="write(row)">{{ t('legal.compliance.revise') }}</UiButton>
            <UiButton size="sm" variant="ghost" @click="remove(row)">{{ t('legal.compliance.remove') }}</UiButton>
          </span>
        </template>
      </DataTable>
      <TablePager v-if="(meta.pages ?? 1) > 1" :meta="pagerOf(meta)" @page="page = $event" @per-page="perPage = $event" />
    </ResourceState>
  </Sheet>
</template>

<style scoped>
.figure { margin: 0; font-size: var(--type-6); line-height: var(--leading-tight); font-weight: var(--weight-lead); color: var(--text); }
.next { margin: 0; font-size: var(--type-5); line-height: var(--leading-head); font-weight: var(--weight-lead); color: var(--text); }
.next--word { font-size: var(--type-1); line-height: var(--leading-read); font-weight: var(--weight-text); color: var(--text-2); }
.line { margin: 0; font-size: var(--type-1); line-height: var(--leading-read); color: var(--text-2); }
.kinds { display: grid; gap: var(--space-2); margin: auto 0 0; padding: var(--space-5) 0 0; list-style: none; font-size: var(--type-1); color: var(--text); }
.kinds li { display: grid; grid-template-columns: minmax(6rem, 11rem) minmax(0, 1fr) auto; align-items: center; gap: var(--space-4); }
.quiet { display: block; font-size: var(--type-1); font-weight: var(--weight-text); color: var(--text-2); }
.do { display: inline-flex; gap: var(--space-1); }
</style>
