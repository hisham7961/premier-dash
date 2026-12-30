<script setup>
/*
 * What the office paid for in one month, call by call: a row says for what and who asked for it, and its bar what it came to beside the
 * dearest one in view, hatched while nobody has billed it. Who was paid, what it took and its receipt open under it. An amount that nobody
 * has priced takes its bill in its row.
 */
import { computed } from 'vue';
import CostLine from '../../../components/workforce/cost/CostLine.vue';
import CostTabs from '../../../components/workforce/cost/CostTabs.vue';
import FilterBar from '../../../components/legal/FilterBar.vue';
import LegalDialog from '../../../components/legal/LegalDialog.vue';
import LineRows from '../../../components/workforce/shared/LineRows.vue';
import MonthPicker from '../../../components/workforce/cost/MonthPicker.vue';
import NothingYet from '../../../components/legal/NothingYet.vue';
import Register from '../../../components/layout/Register.vue';
import ResourceState from '../../../components/ResourceState.vue';
import TablePager from '../../../components/TablePager.vue';
import UiButton from '../../../components/UiButton.vue';
import UiField from '../../../components/UiField.vue';
import UiSelect from '../../../components/UiSelect.vue';
import WorkforcePage from '../../../components/workforce/WorkforcePage.vue';
import { WAYS, calledIn, digitsFor, written } from '../../../lib/workforce/cost.js';
import { theUsual } from '../../../lib/sameForAll.js';
import { useDialog } from '../../../composables/useDialog.js';
import { useI18n } from '../../../i18n/index.js';
import { useWorkforceApi } from '../../../composables/useWorkforceView.js';
import { useComing } from '../../../composables/useComing.js';
import { useWorkforceList } from '../../../composables/useWorkforceList.js';

const { t, locale } = useI18n();
const api = useWorkforceApi();
const say = (key, words) => t(`workforce.cost.lines.${key}`, words);

/** The department, the kind of work and the others stand under a name of the page: the first two are words of the frame. */
const NARROWS = WAYS.map((what) => `of_${what}`);
const list = useWorkforceList((ask, params) => ask('/costs/entries', Object.fromEntries(Object.entries(params).map(([name, value]) => [name.replace(/^of_/, ''), value]))), ['month', 'state', ...NARROWS]);
const isComing = useComing(list.resource);
const mayBill = computed(() => list.meta.value?.may.includes('bill') ?? false);
const mayBillLess = computed(() => list.meta.value?.may.includes('bill_less') ?? false);

const narrowed = computed(() => (list.meta.value?.narrowed ?? []).map(({ what, of, ...names }) => say('only', { what: t(`workforce.cost.ways.${what}`), name: calledIn({ of, ...names }, what, t, locale.value) })));
const states = computed(() => [{ value: '', label: say('anyState') }, ...['charged', 'estimated', 'held'].map((value) => ({ value, label: t(`workforce.cost.lines.states.${value}`) }))]);

const digits = computed(() => digitsFor(list.rows.value.map(({ amount }) => amount)));
/** The dearest call in view is the whole of the measure. */
const most = computed(() => Math.max(0, ...list.rows.value.map(({ amount }) => Number(amount))));
/** Whom nearly all of them were paid to is said once under the list. */
const usual = computed(() => (list.rows.value.length < 4 ? null : theUsual(list.rows.value.map(({ provider, model }) => JSON.stringify([provider?.id ?? null, model?.id ?? null])))));
const isUsual = (row) => usual.value != null && JSON.stringify([row.provider?.id ?? null, row.model?.id ?? null]) === usual.value;
const paidTo = (row) => [calledIn({ of: row.provider?.id ?? null, ...row.provider }, 'provider', t, locale.value), row.model && calledIn({ of: row.model.id, ...row.model }, 'model', t, locale.value)].filter(Boolean).join(' · ');
const usualSaid = computed(() => { const one = list.rows.value.find(isUsual); return one ? say('usual', { name: paidTo(one) }) : null; });

const dialog = useDialog(() => list.resource.load());
const bill = (row) => dialog.ask({
    title: say('billTitle'), about: row.order ? calledIn({ of: row.order.id, name: row.order.name, name_ar: row.order.name_ar }, 'order', t, locale.value) : t('workforce.cost.none.order'), body: [say(row.billed_at ? 'mendBody' : 'billBody'), mayBillLess.value ? null : say('less')].filter(Boolean).join(' '), action: say('billAct'), said: say('billed'),
    fields: [{ key: 'amount', type: 'number', label: say('billAmount'), hint: `${say(`states.${row.state}`)}: ${written(row.expected ?? row.amount, 'USD', locale.value, digits.value)}`, required: true }, { key: 'receipt', type: 'text', label: say('billReceipt'), required: true }],
    send: (body) => api.put(`/costs/entries/${row.id}/bill`, body),
});
</script>

<template>
  <WorkforcePage :title="t('workforce.cost.pages.lines')" :subtitle="say('subtitle')">
    <MonthPicker v-if="list.meta.value || isComing" bar :period="list.meta.value?.period ?? null" @choose="(month) => list.set({ month })" />
    <CostTabs />
    <Register :label="t('workforce.cost.pages.lines')" :noun="say('noun')" :held="list.meta.value?.total ?? null" opening="band">
      <template #bar>
        <FilterBar>
          <UiField :label="say('state')" for-id="line-state"><UiSelect id="line-state" :model-value="list.filters.value.state" :options="states" @update:model-value="(state) => list.set({ state })" /></UiField>
        </FilterBar>
      </template>
      <p v-if="narrowed.length > 0" class="only">
        <span v-for="line in narrowed" :key="line">{{ line }}</span>
        <UiButton size="sm" @click="list.set(Object.fromEntries(NARROWS.map((name) => [name, ''])))">{{ say('all') }}</UiButton>
      </p>
      <ResourceState :resource="list.resource" :rows="8">
        <NothingYet v-if="list.rows.value.length === 0" :text="say('none')" />
        <template v-else>
          <LineRows :label="t('workforce.cost.pages.lines')">
            <CostLine v-for="row in list.rows.value" :key="row.id" :row="row" :most="most" :digits="digits" :paid="paidTo(row)" :is-usual="isUsual(row)" :may-bill="mayBill" @bill="bill(row)" />
          </LineRows>
          <p class="note">{{ [usualSaid, say('hatched')].filter(Boolean).join(' ') }}</p>
        </template>
      </ResourceState>
      <template v-if="list.meta.value?.total > 25" #foot><TablePager :meta="list.meta.value" @page="(page) => list.set({ page })" @per-page="(size) => list.set({ per_page: size })" /></template>
    </Register>
    <LegalDialog :dialog="dialog" />
  </WorkforcePage>
</template>

<style scoped>
.only { display: flex; flex-wrap: wrap; align-items: center; gap: var(--space-2) var(--space-3); margin: 0; font-size: var(--type-1); line-height: var(--leading-body); }
.note { margin: var(--space-3) 0 0; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-3); }
</style>
