<script setup>
/*
 * What the office paid for in one month, call by call: the days of the month lead, each call on its day and as high as what it came to,
 * with those nobody has billed beside them. Under each day stand its calls, a row for what and by whom; who was paid, what it took and its receipt open under it.
 * An amount that nobody has priced takes its bill in its row.
 */
import { computed, ref } from 'vue';
import CallsOfMonth from '../../../components/workforce/cost/CallsOfMonth.vue';
import CostLine from '../../../components/workforce/cost/CostLine.vue';
import CostTabs from '../../../components/workforce/cost/CostTabs.vue';
import DaysOfCalls from '../../../components/workforce/cost/DaysOfCalls.vue';
import FilterBar from '../../../components/legal/FilterBar.vue';
import LegalDialog from '../../../components/legal/LegalDialog.vue';
import MonthPicker from '../../../components/workforce/cost/MonthPicker.vue';
import NothingYet from '../../../components/legal/NothingYet.vue';
import Register from '../../../components/layout/Register.vue';
import ResourceState from '../../../components/ResourceState.vue';
import TablePager from '../../../components/TablePager.vue';
import UiButton from '../../../components/UiButton.vue';
import UiField from '../../../components/UiField.vue';
import UiSelect from '../../../components/UiSelect.vue';
import WorkforcePage from '../../../components/workforce/WorkforcePage.vue';
import { comma, inOneLine } from '../../../lib/bilingual.js';
import { WAYS, calledIn, digitsFor, monthsOf, written } from '../../../lib/workforce/cost.js';
import { formatBucket, formatDateTime } from '../../../lib/format.js';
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
/** Whom nearly all of them were paid to is said once under the list. */
const usual = computed(() => (list.rows.value.length < 4 ? null : theUsual(list.rows.value.map(({ provider, model }) => JSON.stringify([provider?.id ?? null, model?.id ?? null])))));
const isUsual = (row) => usual.value != null && JSON.stringify([row.provider?.id ?? null, row.model?.id ?? null]) === usual.value;
const paidTo = (row) => [calledIn({ of: row.provider?.id ?? null, ...row.provider }, 'provider', t, locale.value), row.model && calledIn({ of: row.model.id, ...row.model }, 'model', t, locale.value)].filter(Boolean).join(comma(locale.value));
const usualSaid = computed(() => { const one = list.rows.value.find(isUsual); return one ? say('usual', { name: paidTo(one) }) : null; });
/** So is the kind of research. */
const usualSource = computed(() => (list.rows.value.length < 4 ? null : theUsual(list.rows.value.map(({ source }) => source?.id ?? null)) ?? null));
const sourceSaid = computed(() => { const one = usualSource.value === null ? null : list.rows.value.find(({ source }) => source?.id === usualSource.value); return one ? say('usualSource', { name: calledIn({ of: one.source.id, ...one.source }, 'source', t, locale.value) }) : null; });

const near = ref([]);
const nameOf = (row) => (row.order ? calledIn({ of: row.order.id, name: row.order.name, name_ar: row.order.name_ar }, 'order', t, locale.value) : t('workforce.cost.none.order'));
const period = computed(() => list.meta.value?.period ?? null);
const isNarrowed = computed(() => narrowed.value.length > 0 || Boolean(list.filters.value.state));
/** The month before the one in view, where the office paid for anything by then: a new month begins with nothing in it. */
const before = computed(() => { const months = period.value ? monthsOf(period.value) : []; const at = months.indexOf(period.value?.month); return at < 0 ? null : months[at + 1] ?? null; });
/** How many have no bill is known where all of the month is in view. */
const open = computed(() => {
    if (isComing.value && !list.filters.value.state) return { key: 'open', label: say('open'), held: null };
    if (list.filters.value.state || !((list.meta.value?.last_page ?? 2) <= 1)) return null;
    const ones = list.rows.value.filter(({ takes_a_bill: takes, billed_at: billed }) => takes && !billed);

    return ones.length === 0 ? null : { key: 'open', label: say('open'), held: ones.length, lens: 'estimated', hue: mayBill.value ? undefined : 'amber', first: { name: nameOf(ones.at(-1)), note: null } };
});

const dialog = useDialog(() => list.resource.load());
const bill = (row) => dialog.ask({
    title: say('billTitle'), about: nameOf(row), note: inOneLine([row.deployment && calledIn({ of: row.deployment.id, ...row.deployment }, 'deployment', t, locale.value), formatDateTime(row.at, locale.value, period.value.zone)], locale.value), body: [say(row.billed_at ? 'mendBody' : 'billBody'), mayBillLess.value ? null : say('less')].filter(Boolean).join(' '), action: say('billAct'), said: say('billed'),
    fields: [{ key: 'amount', type: 'number', label: say('billAmount'), hint: `${say(`states.${row.state}`)}: ${written(row.expected ?? row.amount, 'USD', locale.value, digits.value)}`, required: true }, { key: 'receipt', type: 'text', label: say('billReceipt'), required: true }],
    send: (body) => api.put(`/costs/entries/${row.id}/bill`, body),
});
</script>

<template>
  <WorkforcePage parted :title="t('workforce.cost.pages.lines')" :subtitle="say('subtitle')">
    <MonthPicker v-if="list.meta.value || isComing" bar :period="list.meta.value?.period ?? null" @choose="(month) => list.set({ month })" />
    <CostTabs />
    <Register :label="t('workforce.cost.pages.lines')" :noun="say('noun')" :held="list.meta.value?.total ?? null" opening="beside" :coming="isComing" :stands="230" :exception="open" @lens="(state) => list.set({ state })">
      <template v-if="period && list.rows.value.length > 0" #drawing><CallsOfMonth v-model:near="near" :rows="list.rows.value" :period="period" :named="nameOf" :total="list.meta.value?.total ?? null" /></template>
      <template v-if="isComing || list.resource.data.value === null || list.rows.value.length > 0 || list.filters.value.state" #bar>
        <FilterBar>
          <UiField :label="say('state')" for-id="line-state"><UiSelect id="line-state" :model-value="list.filters.value.state" :options="states" @update:model-value="(state) => list.set({ state })" /></UiField>
        </FilterBar>
      </template>
      <p v-if="narrowed.length > 0" class="only">
        <span v-for="line in narrowed" :key="line">{{ line }}</span>
        <UiButton size="sm" @click="list.set(Object.fromEntries(NARROWS.map((name) => [name, ''])))">{{ say('all') }}</UiButton>
      </p>
      <ResourceState :resource="list.resource" :rows="8">
        <NothingYet v-if="list.rows.value.length === 0" :text="say(isNarrowed ? 'noneSuch' : 'none')" :means="isNarrowed || before ? null : say('willStand')"><UiButton v-if="before && !isNarrowed" @click="list.set({ month: before })">{{ say('show', { month: formatBucket(`${before}-01`, 'month', locale, { long: true }) }) }}</UiButton></NothingYet>
        <template v-else>
          <DaysOfCalls v-slot="{ row }" :rows="list.rows.value" :period="period" :near="near">
            <CostLine :row="row" :zone="period.zone" :digits="digits" :paid="paidTo(row)" :is-usual="isUsual(row)" :is-usual-source="usualSource !== null && row.source?.id === usualSource" :class="{ 'is-near': near.includes(row.id) }" @mouseenter="near = [row.id]" @mouseleave="near = []" :may-bill="mayBill" @bill="bill(row)" />
          </DaysOfCalls>
          <p v-if="usualSaid || sourceSaid" class="note">{{ [usualSaid, sourceSaid].filter(Boolean).join(' ') }}</p>
        </template>
      </ResourceState>
      <template v-if="list.meta.value?.total > 25" #foot><TablePager :meta="list.meta.value" @page="(page) => list.set({ page })" @per-page="(size) => list.set({ per_page: size })" /></template>
    </Register>
    <LegalDialog :dialog="dialog" />
  </WorkforcePage>
</template>

<style scoped>
.only { display: flex; flex-wrap: wrap; align-items: center; gap: var(--space-2) var(--space-3); margin: 0; padding: var(--space-4) var(--table-inset) 0; font-size: var(--type-1); line-height: var(--leading-body); }
.is-near { background: var(--up); border-radius: var(--corner-inner); }
.note { margin: 0; padding: var(--space-3) var(--table-inset) var(--space-4); font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-3); }
</style>
