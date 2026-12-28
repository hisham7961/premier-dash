<script setup>
/* Where two sides of the money do not agree, the largest differences first. */
import { computed, ref } from 'vue';
import { useRoute } from 'vue-router';
import CaseTable from '../../../components/enterprise/ties/CaseTable.vue';
import EnterprisePage from '../../../components/enterprise/EnterprisePage.vue';
import FilterBar from '../../../components/legal/FilterBar.vue';
import NothingYet from '../../../components/legal/NothingYet.vue';
import OpenableLink from '../../../components/legal/OpenableLink.vue';
import ResourceState from '../../../components/ResourceState.vue';
import TablePager from '../../../components/TablePager.vue';
import UiButton from '../../../components/UiButton.vue';
import UiField from '../../../components/UiField.vue';
import UiSelect from '../../../components/UiSelect.vue';
import ViewFigure from '../../../components/enterprise/ViewFigure.vue';
import { entityOf } from '../../../lib/enterprise/money.js';
import { formatNumber } from '../../../lib/format.js';
import { listOver } from '../../../composables/centerList.js';
import { sentenceOf } from '../../../lib/strategy/words.js';
import { useEnterpriseApi, useEnterpriseResource, useEnterpriseView } from '../../../composables/useEnterpriseView.js';
import { useI18n } from '../../../i18n/index.js';
import { useAuthStore } from '../../../stores/auth.js';
import { useUiStore } from '../../../stores/ui.js';

const { t, tn, locale } = useI18n();
const route = useRoute();
const word = (key, values) => t(`enterprise.ties.${key}`, values);
const api = useEnterpriseApi();
const list = listOver(useEnterpriseView, useEnterpriseResource)((ask, { per_page: size, ...own }) => ask('/cases', { ...own, ...(size ? { size } : {}) }), ['kind', 'state', 'currency', 'sort']);
const { rows, meta, filters, set } = list;

const kinds = computed(() => [{ value: '', label: word('everyKind') }, ...(meta.value?.kinds ?? []).filter(({ key, count }) => count > 0 || key === filters.value.kind)
    .map(({ key, title, count }) => ({ value: key, label: `${sentenceOf(title, locale.value)} (${formatNumber(count, { locale: locale.value })})` }))]);
const states = computed(() => (meta.value?.states ?? []).map(({ key, title }) => ({ value: key === 'unsettled' ? '' : key, label: sentenceOf(title, locale.value) })));
const currencies = computed(() => [{ value: '', label: word('anyCurrency') }, ...[...new Set([filters.value.currency, ...(meta.value?.open ?? []).map(({ amount }) => amount.currency)].filter(Boolean))].sort().map((value) => ({ value, label: value }))]);
const sorts = computed(() => ['', 'age', 'moved'].map((value) => ({ value, label: word(`sorts.${value || 'amount'}`) })));
const pages = computed(() => (meta.value && meta.value.total > 25 ? { ...meta.value, per_page: 25 } : null));
const mayDecide = computed(() => useAuthStore().can('enterprise.reconcile'));
const looking = ref(false);
async function look() {
    looking.value = true;
    try {
        await api.post('/cases/look');
        useUiStore().toast(word('looking'), 'success');
    } catch {
        useUiStore().toast(word('lookFailed'), 'danger');
    } finally {
        looking.value = false;
    }
}
</script>

<template>
  <EnterprisePage :title="t('enterprise.ties.pages.cases')" :subtitle="word('subtitle')">
    <template v-if="mayDecide" #actions><UiButton variant="secondary" :loading="looking" @click="look">{{ word('look') }}</UiButton></template>
    <dl v-if="meta && meta.open.length > 0" class="open">
      <div v-for="one in meta.open" :key="one.amount.currency ?? 'pieces'"><dt>{{ tn('enterprise.ties.openCases', one.count) }}</dt><dd><ViewFigure :metric="one.amount" /></dd></div>
      <div v-if="meta.explained > 0"><dt>{{ word('onItsWay') }}</dt><dd>{{ formatNumber(meta.explained, { locale }) }}</dd></div>
    </dl>
    <FilterBar>
      <UiField :label="word('kind')" for-id="cases-kind"><UiSelect id="cases-kind" :model-value="filters.kind" :options="kinds" @update:model-value="set({ kind: $event })" /></UiField>
      <UiField :label="word('state')" for-id="cases-state"><UiSelect id="cases-state" :model-value="filters.state" :options="states" @update:model-value="set({ state: $event })" /></UiField>
      <UiField :label="word('currency')" for-id="cases-currency"><UiSelect id="cases-currency" :model-value="filters.currency" :options="currencies" @update:model-value="set({ currency: $event })" /></UiField>
      <UiField :label="word('sort')" for-id="cases-sort"><UiSelect id="cases-sort" :model-value="filters.sort" :options="sorts" @update:model-value="set({ sort: $event })" /></UiField>
    </FilterBar>
    <ResourceState :resource="list.resource" :rows="6">
      <NothingYet v-if="rows.length === 0" :text="word(list.isNarrowed.value ? 'noneFits' : 'noCases')"><UiButton v-if="list.isNarrowed.value" size="sm" @click="list.clear()">{{ word('showAll') }}</UiButton></NothingYet>
      <template v-else>
        <CaseTable :cases="rows" :order="filters.sort" />
        <TablePager v-if="pages" :meta="pages" :per-page-options="[25, 50]" @page="(page) => set({ page })" @per-page="(size) => set({ per_page: size })" />
        <p class="note">{{ word('order') }}</p>
      </template>
    </ResourceState>
    <p class="ways">
      <OpenableLink :to="{ path: '/enterprise/money', query: entityOf(route) }">{{ word('follow') }}</OpenableLink>
      <OpenableLink :to="{ path: '/enterprise/cases/tolerances', query: entityOf(route) }">{{ word('pages.tolerances') }}</OpenableLink>
    </p>
  </EnterprisePage>
</template>

<style scoped>
.open { display: flex; flex-wrap: wrap; gap: var(--space-2) var(--space-6); margin: 0 0 var(--space-4); }
.open dt { font-size: var(--type-1); color: var(--text-muted); }
.open dd { margin: 0; font-size: var(--type-4); font-weight: 500; }
.note { margin: var(--space-3) 0 0; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-muted); }
.ways { display: flex; flex-wrap: wrap; gap: var(--space-1) var(--space-5); margin: var(--space-3) 0 0; }
.ways a { display: inline-flex; align-items: center; min-height: 40px; color: var(--brand-ink); text-decoration-line: underline; font-weight: 500; }
</style>
