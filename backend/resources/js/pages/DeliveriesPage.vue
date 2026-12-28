<script setup>
/*
 * Deliveries, receipts and internal transfers (T3 register).
 *
 * The question: what should have moved, and what has not?
 *
 * So the register leads with how many movements are late — the server's own count under the filter it already takes.
 * A picking has two dates and they answer different questions: the date it was meant to happen, which is the only one
 * a pending movement has, and the date it actually did, which is null until then. Which of them the period and the
 * sort apply to stays the reader's choice, and the server's sentence about that choice stands with the list, because
 * "this month's deliveries" means two different lists depending on it.
 *
 * Nothing on a movement is money, so the row carries no figure rather than an invented one. Lateness is a word, not a
 * red row: a printed export has no colour.
 *
 * A row opens beside the list and stands in the address (`?open=`). `/deliveries/:id` draws the same record.
 */
import { computed, onMounted } from 'vue';
import NothingFound from '../components/records/NothingFound.vue';
import PageBody from '../components/PageBody.vue';
import PageHeader from '../components/PageHeader.vue';
import FilterBar from '../components/legal/FilterBar.vue';
import UiField from '../components/UiField.vue';
import UiInput from '../components/UiInput.vue';
import UiSelect from '../components/UiSelect.vue';
import ListAndReading from '../components/layout/ListAndReading.vue';
import Register from '../components/layout/Register.vue';
import RowLine from '../components/layout/RowLine.vue';
import DeliveryRecord from '../components/records/DeliveryRecord.vue';
import Beads from '../components/records/Beads.vue';
import HeadFigure from '../components/records/HeadFigure.vue';
import StateBlock from '../components/StateBlock.vue';
import SortField from '../components/SortField.vue';
import TablePager from '../components/TablePager.vue';
import CompanyChip from '../components/CompanyChip.vue';
import { records } from '../api/endpoints.js';
import { useResource } from '../composables/useResource.js';
import { useListQuery } from '../composables/useListQuery.js';
import { useOpened } from '../composables/useOpened.js';
import { useCounts } from '../composables/useCounts.js';
import { useCompanyChips } from '../composables/companyChips.js';
import { useAuthStore } from '../stores/auth.js';
import { useI18n } from '../i18n/index.js';
import { formatDate } from '../lib/format.js';

const auth = useAuthStore();
const { t, tn, locale } = useI18n();

const { query, params, setPage, setPerPage, setSort, setFilter, isNarrowed, letAll } = useListQuery({
    defaults: { sort: 'scheduled', direction: 'desc' },
    aside: ['open'],
    onChange: () => load(),
});

const { data, state, load, blocked } = useResource((signal) => {
    const sent = params();
    // The server takes repeated `state[]`; the picker holds one at a time.
    if (sent.state) sent.state = [sent.state];
    return records.deliveries(sent, signal);
});

const rows = computed(() => data.value?.data ?? []);
const meta = computed(() => data.value?.meta ?? null);

/* How many are late: the same address under the filter it already takes, asked for one row so only its count comes back. */
const late = useResource((signal) => records.deliveries({ late: 1, per_page: 1 }, signal));
const lateCount = computed(() => late.data.value?.meta?.total ?? null);

/*
 * What moves, by which way it goes, one bead for a movement, and among them the late ones. Only the ways this reader may see are asked for,
 * and every count is the endpoint's own.
 */
const WAYS = [['outgoing', 'teal', 'sales.view'], ['incoming', 'amber', 'purchases.view'], ['internal', 'graphite', 'inventory.view']].filter(([, , right]) => auth.can(right));
const ways = useCounts(records.deliveries, { done: { state: ['done'] }, ...Object.fromEntries(WAYS.flatMap(([way]) => [[way, { kind: way }], [`${way}Late`, { kind: way, late: 1 }]])) });
const groups = computed(() => WAYS.filter(([way]) => ways.counts.value[way] !== null).map(([way, hue]) => ({
    key: way, hue, name: t(`deliveries.kinds.${way}`), held: ways.counts.value[way],
    part: { held: ways.counts.value[`${way}Late`], hue: 'coral', name: t('deliveries.late') },
})));
const kind = computed({ get: () => query.kind ?? null, set: (way) => setFilter('kind', way) });

const basisNote = computed(() => (locale.value === 'ar' ? meta.value?.date_basis_note_ar : meta.value?.date_basis_note));
const notes = computed(() => [basisNote.value ?? null]);

/*
 * Note 6's company label. A shipment list mixes deliveries out and receipts in, and a warehouse belongs to a company:
 * "where is this going from" has no answer on a row that does not name the company whose stock is moving.
 */
const { showCompanyChips } = useCompanyChips();

/*
 * The narrowings worth a press. The two by direction are only offered where the reader's role opens that direction at
 * all, which is the same rule the kind picker keeps.
 */
const LENSES = computed(() => [
    { key: 'all', set: { late: null, kind: null } },
    { key: 'late', set: { late: 1, kind: null } },
    ...(auth.can('sales.view') ? [{ key: 'out', set: { late: null, kind: 'outgoing' } }] : []),
    ...(auth.can('purchases.view') ? [{ key: 'inbound', set: { late: null, kind: 'incoming' } }] : []),
]);

const asText = (value) => (value === null || value === undefined || value === '' ? null : String(value));
const on = computed(() => LENSES.value.find((lens) => Object.entries(lens.set)
    .every(([key, value]) => asText(query[key]) === asText(value)))?.key ?? null);

const lenses = computed(() => LENSES.value.map((lens) => ({ key: lens.key, label: t(`deliveries.lenses.${lens.key}`), held: null })));

function choose(key) {
    const lens = LENSES.value.find((one) => one.key === key);
    if (!lens) return;
    Object.entries(lens.set).forEach(([field, value]) => setFilter(field, value));
}

const kindOptions = computed(() => {
    const options = [];
    if (auth.can('sales.view')) options.push({ value: 'outgoing', label: t('deliveries.kinds.outgoing') });
    if (auth.can('purchases.view')) options.push({ value: 'incoming', label: t('deliveries.kinds.incoming') });
    if (auth.can('inventory.view')) options.push({ value: 'internal', label: t('deliveries.kinds.internal') });
    return options.length > 1 ? [{ value: '', label: t('deliveries.allKinds') }, ...options] : options;
});

/** The orders the endpoint takes. The rows are lines, so what was a heading to press stands in the bar. */
const sorts = computed(() => [
    { key: 'scheduled', label: t('deliveries.scheduled') },
    { key: 'completed', label: t('deliveries.completed') },
    { key: 'partner', label: t('deliveries.partner'), first: 'asc' },
    { key: 'number', label: t('deliveries.number') },
    { key: 'state', label: t('deliveries.state') },
]);

const stateOptions = computed(() => [
    { value: '', label: t('deliveries.allStates') },
    ...['draft', 'waiting', 'confirmed', 'assigned', 'done', 'cancel'].map((key) => ({ value: key, label: t(`deliveries.states.${key}`, {}, key) })),
]);

const basisOptions = computed(() => [
    { value: 'scheduled', label: t('deliveries.bySchedule') },
    { value: 'completed', label: t('deliveries.byCompletion') },
]);

/*
 * What is not ordinary about a row: how late it is, in the server's own count of days, or the state where it is not
 * one a movement passes through on its way. A movement that is simply booked and on time says nothing.
 */
const standingOf = (row) => {
    if (row.is_late) return [tn('deliveries.daysLate', row.days_late ?? 0)];
    if (['cancel', 'draft'].includes(row.state)) return [{ word: t(`deliveries.states.${row.state}`, {}, row.state), rests: true }];
    return [];
};

const opened = useOpened('open', (id) => records.delivery(id));
const shipment = computed(() => opened.data.value?.data ?? null);

onMounted(() => {
    load();
    late.load();
    ways.load();
});
</script>

<template>
    <PageBody>
        <PageHeader :title="t('deliveries.title')" />

        <StateBlock v-if="blocked" :state="state" page @retry="load" />

        <Register
            v-else
            :label="t('deliveries.title')"
            :noun="t('deliveries.title')"
            :held="meta?.total ?? null"
            :notes="notes"
            :exception="{ key: 'late', label: t('deliveries.late'), held: lateCount, lens: 'late' }"
            :lenses="lenses"
            :on="on"
            :drawn="t('records.whatMoves')"
            @lens="choose"
        >
            <template v-if="groups.length" #drawing><Beads v-model="kind" :label="t('records.whatMoves')" :groups="groups" :deep="7" :picks="groups.length > 1" :each="(n) => t('records.eachBead', { n })" /></template>
            <template v-if="groups.length && ways.counts.value.done !== null" #second><HeadFigure :label="t('deliveries.states.done')" :metric="{ state: 'ok', value: ways.counts.value.done }" kind="count" /></template>
            <template #bar>
                <FilterBar>
                    <UiField :label="t('app.search')">
                        <UiInput :model-value="query.search ?? ''" :placeholder="t('app.search')" type="search" @update:model-value="setFilter('search', $event)" />
                    </UiField>
                    <UiField v-if="kindOptions.length" :label="t('deliveries.kind')">
                        <UiSelect :model-value="query.kind ?? ''" :options="kindOptions" @update:model-value="setFilter('kind', $event)" />
                    </UiField>
                    <UiField :label="t('deliveries.state')">
                        <UiSelect :model-value="query.state ?? ''" :options="stateOptions" @update:model-value="setFilter('state', $event)" />
                    </UiField>
                    <UiField :label="t('orders.date')">
                        <UiSelect :model-value="query.date_basis ?? 'scheduled'" :options="basisOptions" @update:model-value="setFilter('date_basis', $event)" />
                    </UiField>
                    <SortField :sort="query.sort" :direction="query.direction" :fields="sorts" @sort="setSort" />
                </FilterBar>
            </template>

            <ListAndReading
                v-model:chosen="opened.open.value"
                :items="rows"
                :label="t('deliveries.title')"
                :name-of="(row) => row.number"
                @reading="opened.reads"
            >
                <template #item="{ item }">
                    <RowLine
                        :name="item.partner?.name ?? '—'"
                        :name-label="t('deliveries.partner')"
                        :mark="item.number"
                        :when="item.scheduled_at ? formatDate(item.scheduled_at, locale) : null"
                        :day="item.scheduled_at"
                        :gone="[{ done: 'done', cancel: 'off' }[item.state] ?? 'none']"
                        :gone-said="t(`deliveries.states.${item.state}`, {}, item.state ?? '')"
                        :hue="item.is_late ? 'coral' : 'teal'"
                        :standing="standingOf(item)"
                    >
                        <template #under>
                            <span class="kind">{{ t(`deliveries.kinds.${item.kind}`, {}, item.kind) }}</span>
                            <CompanyChip v-if="showCompanyChips" :company-id="item.company_id" size="sm" :labelled="false" />
                        </template>
                    </RowLine>
                </template>

                <template #nothing>
                    <StateBlock v-if="state === 'loading'" state="loading" :rows="6" />
                    <NothingFound v-else :narrowed="isNarrowed" :nothing="t('deliveries.empty')" @all="letAll" />
                </template>

                <template #reading="{ item }">
                    <StateBlock v-if="opened.blocked.value" :state="opened.error.value?.status === 404 ? 'missing' : opened.state.value" @retry="opened.load" />
                    <StateBlock v-else-if="!shipment || String(shipment.id) !== String(item.id)" state="loading" :rows="5" />
                    <DeliveryRecord v-else :shipment="shipment" in-list />
                </template>

                <template #foot><TablePager :meta="meta" @page="setPage" @per-page="setPerPage" /></template>
            </ListAndReading>
        </Register>
    </PageBody>
</template>

<style scoped>
.kind { color: var(--text-3); }
</style>
