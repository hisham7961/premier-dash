<script setup>
/*
 * Payments (T3 register) — money that actually moved.
 *
 * The question: what came in, what went out, and what has not been matched to anything?
 *
 * That last is what the register leads with. A payment Odoo has not matched against an invoice is money whose home
 * nobody has found, and the server counts them under the filter it already takes.
 *
 * The one thing this screen must not do is quietly disagree with the bank. Transfers between the business's own
 * accounts are not receipts from anybody and are left out by default, so the register's note says so and the switch
 * brings them back; payments Odoo never classified either way are counted in the note rather than dropped in silence.
 *
 * Every amount is in the currency the payment was made in. There is deliberately no converted figure beside it: the
 * mirror holds none for a payment, and the converted collections total lives on the Finance screen, computed by the
 * shared engine.
 *
 * A row opens beside the list and stands in the address (`?open=`). `/payments/:id` draws the same record.
 */
import { computed, onMounted, watch } from 'vue';
import NothingFound from '../components/records/NothingFound.vue';
import RecordAway from '../components/records/RecordAway.vue';
import PageBody from '../components/PageBody.vue';
import PageHeader from '../components/PageHeader.vue';
import FilterBar from '../components/legal/FilterBar.vue';
import UiField from '../components/UiField.vue';
import UiInput from '../components/UiInput.vue';
import UiSelect from '../components/UiSelect.vue';
import UiSwitch from '../components/UiSwitch.vue';
import FigureText from '../components/ui/FigureText.vue';
import ListAndReading from '../components/layout/ListAndReading.vue';
import Register from '../components/layout/Register.vue';
import RowLine from '../components/layout/RowLine.vue';
import PaymentRecord from '../components/records/PaymentRecord.vue';
import Counted from '../components/records/Counted.vue';
import SortField from '../components/SortField.vue';
import HeadFigure from '../components/records/HeadFigure.vue';
import Tiny from '../components/marks/Tiny.vue';
import StateBlock from '../components/StateBlock.vue';
import TablePager from '../components/TablePager.vue';
import CompanyChip from '../components/CompanyChip.vue';
import { analytics, intelligence, records } from '../api/endpoints.js';
import { useResource } from '../composables/useResource.js';
import { useComing } from '../composables/useComing.js';
import { useListQuery } from '../composables/useListQuery.js';
import { useOpened } from '../composables/useOpened.js';
import { shortOf } from '../composables/usePanel.js';
import { useCounts } from '../composables/useCounts.js';
import { useCompanyChips } from '../composables/companyChips.js';
import { useAuthStore } from '../stores/auth.js';
import { useFilterStore } from '../stores/filters.js';
import { useI18n } from '../i18n/index.js';
import { formatDate } from '../lib/format.js';
import { moneyDecimals } from '../lib/money.js';
import { basesOf } from '../lib/untold.js';

const auth = useAuthStore();
const { t, tn, locale } = useI18n();
const filters = useFilterStore();

const switchedOn = (value) => value === '1' || value === 1 || value === true;

const { query, params, setPage, setPerPage, setSort, setFilter, isNarrowed, letAll } = useListQuery({
    defaults: { sort: 'date', direction: 'desc' },
    aside: ['open'],
    onChange: () => load(),
});

const { data, state, load, blocked } = useResource((signal) => {
    const sent = params();
    // The server takes repeated `state[]`; the picker holds one at a time.
    if (sent.state) sent.state = [sent.state];
    return records.payments(sent, signal);
});

const rows = computed(() => data.value?.data ?? []);
const meta = computed(() => data.value?.meta ?? null);

/* How many are still unmatched: the same address under the filter it already takes, asked for one row so only its count comes back. */
const loose = useResource((signal) => records.payments({ reconciled: 0, per_page: 1 }, signal));
const looseCount = computed(() => loose.data.value?.meta?.total ?? null);

/*
 * What came in and what went out, each with the endpoint's own count, and only the directions this reader may see are asked for.
 */
const WAYS = [['inbound', 'azure', 'finance.view_receivables'], ['outbound', 'coral', 'finance.view_payables']].filter(([, , right]) => auth.can(right));
const ways = useCounts(records.payments, Object.fromEntries(WAYS.map(([way]) => [way, { payment_type: way }])));
const groups = computed(() => WAYS.filter(([way]) => ways.counts.value[way] !== null).map(([way, hue]) => ({
    key: way, hue, name: t(`payments.${way}`), held: ways.counts.value[way],
})));
const type = computed({ get: () => query.payment_type ?? null, set: (way) => setFilter('payment_type', way) });
/* This year, as the reader has set the companies, the currency and the taxes: the engine is asked with the presentation of the taxes as well. */
const thisYear = () => ({ ...filters.analyticsQuery, range: 'this_year' });
const cash = useResource((signal) => analytics.finance(thisYear(), signal));
const collected = computed(() => cash.data.value?.data?.cash?.collections ?? null);
/* The same receipts month by month, from the panel that holds them. A reader who may not see it has the figure alone. */
const byMonth = useResource((signal) => intelligence.panel('collection_trend', { ...thisYear(), grain: 'month' }, signal));
const months = computed(() => [...(byMonth.data.value?.data?.rows ?? [])].filter(({ bucket }) => bucket).sort((a, b) => a.bucket.localeCompare(b.bucket))
    .map(({ bucket, metrics }) => ({ short: shortOf(bucket, 'month', locale.value), value: ['ok', 'estimated'].includes(metrics.collections?.state) ? metrics.collections.value : null })));

/* The server writes these sentences in both languages; show the reader's own. */
const note = (key) => computed(() => (locale.value === 'ar' ? meta.value?.[`${key}_ar`] : meta.value?.[key]));
const scopeNote = note('scope_note');
const amountsNote = note('amounts_note');

/*
 * Payments Odoo never classified either way. The server withholds them from a list headed "payments" unless transfers
 * are asked for, which is the safe direction — an unclassified payment cannot be added into collections — but a list
 * that simply came back shorter would disagree with the bank statement for a reason nothing on screen explained.
 */
const unclassified = computed(() => meta.value?.unclassified_transfers ?? 0);
const unclassifiedNote = computed(() => (unclassified.value === 0
    ? null
    : tn(switchedOn(query.include_internal_transfers) ? 'payments.unclassifiedShown' : 'payments.unclassifiedWithheld', unclassified.value)));

const notes = computed(() => [unclassifiedNote.value, scopeNote.value, amountsNote.value, ...basesOf([{ name: t('records.collectedThisYear'), metric: collected.value }], { t, locale: locale.value }).map(({ why, names }) => `${names[0]}: ${why}`)]);

/*
 * Note 6's company label. Money received is the figure the owner checks first and the one that most needs an owner: a
 * payment of the same amount from the same counterparty can land in either of two of his companies.
 */
const { showCompanyChips } = useCompanyChips();

/*
 * The narrowings worth a press, each one a filter the endpoint already takes.
 *
 * Direction is asked once, in the bar, and not here. The two are different questions and a reader narrowing by one
 * means to keep the other: "show me what came in" and "show me what nobody has matched" are a pair somebody asks
 * together, and a lens row holds one answer at a time. So the lens says only whether the payment was matched, and it
 * leaves `payment_type` where the reader put it — pressing the unmatched count in the lead no longer silently widens
 * the register back to both directions.
 */
const LENSES = computed(() => [
    { key: 'all', set: { reconciled: null } },
    { key: 'unmatched', set: { reconciled: 0 } },
]);

const asText = (value) => (value === null || value === undefined || value === '' ? null : String(value));
const on = computed(() => LENSES.value.find((lens) => Object.entries(lens.set)
    .every(([key, value]) => asText(query[key]) === asText(value)))?.key ?? null);

const lenses = computed(() => LENSES.value.map((lens) => ({ key: lens.key, label: t(`payments.lenses.${lens.key}`), held: null })));

function choose(key) {
    const lens = LENSES.value.find((one) => one.key === key);
    if (!lens) return;
    Object.entries(lens.set).forEach(([field, value]) => setFilter(field, value));
}

const typeOptions = computed(() => {
    const options = [];
    if (auth.can('finance.view_receivables')) options.push({ value: 'inbound', label: t('payments.inbound') });
    if (auth.can('finance.view_payables')) options.push({ value: 'outbound', label: t('payments.outbound') });
    // "All" only means something when there is more than one kind to choose between.
    return options.length > 1 ? [{ value: '', label: t('payments.allTypes') }, ...options] : options;
});

/** The orders the endpoint takes. The rows are lines, so what was a heading to press stands in the bar. */
const sorts = computed(() => [
    { key: 'date', label: t('payments.date') },
    { key: 'amount', label: t('payments.amount') },
    { key: 'partner', label: t('payments.partner'), first: 'asc' },
    { key: 'number', label: t('payments.number') },
]);

const stateOptions = computed(() => [
    { value: '', label: t('payments.settledOnly') },
    ...['draft', 'in_process', 'paid', 'reconciled', 'posted', 'cancel', 'rejected'].map((key) => ({ value: key, label: t(`payments.states.${key}`, {}, key) })),
]);

/*
 * Which way the money went, and what is not ordinary about it. Where both ways are on the page every row says its own;
 * where all of them go one way the count over the list has said it. The server sends a magnitude either way and
 * nothing here turns it into a signed figure. A transfer between the business's own accounts, or one Odoo
 * never classified, is worth its word too, because it changes what the amount means.
 *
 * Both stand at the end of the row's second line rather than after the reference, where a long reference and a date
 * had already filled the line and pushed the word onto a third.
 */
const goesOneWay = computed(() => (Boolean(query.payment_type) || WAYS.length === 1 || WAYS.some(([way]) => ways.counts.value[way] === 0)) && rows.value.length > 1 && rows.value.every((row) => row.payment_type === rows.value[0].payment_type));
const standingOf = (row) => [
    goesOneWay.value ? null : { word: t(row.payment_type === 'inbound' ? 'payments.inbound' : 'payments.outbound'), hue: row.payment_type === 'inbound' ? 'azure' : 'coral' },
    row.is_internal_transfer ? { word: t('payments.transfer'), rests: true } : null,
    row.is_internal_transfer === null ? t('payments.transferUnknown') : null,
].filter(Boolean);

/** Whether Odoo has matched it, in a word with a short bar before it. */
/** Nearly every payment is matched, so the one that is not says so. */
const goneOf = (row) => (row.is_reconciled ? [] : [{ word: t('payments.unmatched'), at: 'none', waits: true }]);

const isComing = useComing({ data, state }, cash, loose, ways, byMonth);

const opened = useOpened('open', (id) => records.payment(id));
const payment = computed(() => opened.data.value?.data ?? null);

onMounted(() => {
    load();
    loose.load();
    ways.load();
    cash.load();
    byMonth.load();
});
watch(() => filters.analyticsQuery, () => { ways.load(); cash.load(); byMonth.load(); }, { deep: true });
</script>

<template>
    <PageBody>
        <PageHeader :title="t('payments.title')" />


        <Register
            :label="t('payments.title')"
            :noun="t('payments.title')"
            :held="meta?.total ?? null"
            :notes="notes"
            :exception="{ key: 'unmatched', label: t('payments.unmatched'), held: looseCount, lens: 'unmatched' }"
            :lenses="lenses"
            :on="on"
            opening="blocks"
            second-hue="azure"
            :coming="isComing"
            :stands="222"
            @lens="choose"
        >
            <template v-if="groups.length" #drawing><Counted v-model="type" :label="t('records.inAndOut')" :parts="groups" :picks="groups.length > 1" /></template>
            <template v-if="collected" #second><HeadFigure :label="t('records.collectedThisYear')" :metric="collected"><div v-if="months.length > 1" class="months"><Tiny :values="months.map(({ value }) => value)" hue="chalk" :height="52" /><p><span>{{ months[0].short }}</span><span>{{ months.at(-1).short }}</span></p></div></HeadFigure></template>
            <template #bar>
                <FilterBar>
                    <UiField :label="t('app.search')">
                        <UiInput :model-value="query.search ?? ''" :placeholder="t('app.search')" type="search" @update:model-value="setFilter('search', $event)" />
                    </UiField>
                    <UiField v-if="typeOptions.length > 1" :label="t('payments.kind')">
                        <UiSelect :model-value="query.payment_type ?? ''" :options="typeOptions" @update:model-value="setFilter('payment_type', $event)" />
                    </UiField>
                    <UiField :label="t('payments.state')">
                        <UiSelect :model-value="query.state ?? ''" :options="stateOptions" @update:model-value="setFilter('state', $event)" />
                    </UiField>
                    <SortField :sort="query.sort" :direction="query.direction" :fields="sorts" @sort="setSort" />
                    <UiSwitch
                        :model-value="switchedOn(query.include_internal_transfers)"
                        :label="t('payments.includeTransfers')"
                        @update:model-value="setFilter('include_internal_transfers', $event ? 1 : null)"
                    />
                </FilterBar>
            </template>

            <ListAndReading
                v-model:chosen="opened.open.value"
                :items="blocked ? [] : rows"
                :label="t('payments.title')"
                :name-of="(row) => row.number"
                @reading="opened.reads"
            >
                <template #item="{ item }">
                    <RowLine
                        :name="item.partner?.name ?? '—'"
                        :name-label="t('payments.partner')"
                        :mark="item.number"
                        :when="formatDate(item.date, locale)"
                        :day="item.date"
                        :gone="goneOf(item)"
                        :hue="item.payment_type === 'inbound' ? 'azure' : 'coral'"
                        :standing="standingOf(item)"
                        :figure-label="t('payments.amount')"
                    >
                        <FigureText :value="item.amount" :currency="item.currency" :decimals="moneyDecimals(item.currency_decimals)" />
                        <template #under>
                            <CompanyChip v-if="showCompanyChips" :company-id="item.company_id" size="sm" :labelled="false" />
                        </template>
                    </RowLine>
                </template>

                <template #nothing>
                    <StateBlock v-if="blocked" :state="state" @retry="load" />
                    <StateBlock v-else-if="state === 'loading'" state="loading" :rows="6" />
                    <NothingFound v-else :narrowed="isNarrowed" :nothing="t('payments.empty')" @all="letAll" />
                </template>

                <template #reading="{ item }">
                    <RecordAway v-if="opened.blocked.value" kind="payment" :state="opened.state.value" :error="opened.error.value" :list="t('payments.title')" @retry="opened.load" @back="opened.open.value = null" />
                    <StateBlock v-else-if="!payment || String(payment.id) !== String(item.id)" state="loading" :rows="5" />
                    <PaymentRecord v-else :payment="payment" in-list />
                </template>

                <template #foot><TablePager :meta="meta" @page="setPage" @per-page="setPerPage" /></template>
            </ListAndReading>
        </Register>
    </PageBody>
</template>

<style scoped>
/* The year month by month under its sum. Time runs as in every drawing, the last month on the right. */
.months { display: grid; gap: var(--space-1); margin-block-start: var(--space-3); }
.months p { direction: ltr; display: flex; justify-content: space-between; margin: 0; font-size: var(--type-0); color: var(--text-2); }
</style>
