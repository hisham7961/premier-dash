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
import RecordAway from '../components/records/RecordAway.vue';
import NoteLine from '../components/ui/NoteLine.vue';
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
import { useComing } from '../composables/useComing.js';
import { useListQuery } from '../composables/useListQuery.js';
import { useOpened } from '../composables/useOpened.js';
import { useCounts } from '../composables/useCounts.js';
import { useCompanyChips } from '../composables/companyChips.js';
import { useAuthStore } from '../stores/auth.js';
import { useNarrow } from '../composables/useNarrow.js';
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
/* A list that did not come leaves what it is narrowed by where it stands: the narrowing may be what it failed over. */
const isShut = computed(() => ['forbidden', 'off'].includes(state.value));
const meta = computed(() => data.value?.meta ?? null);

/* How many are late: the same address under the filter it already takes, asked for one row so only its count comes back. */
const late = useResource((signal) => records.deliveries({ late: 1, per_page: 1, sort: 'scheduled', direction: 'asc' }, signal));
const lateCount = computed(() => late.data.value?.meta?.total ?? null);
/** The one that has been late longest comes with their count. */
const longest = computed(() => { const row = late.data.value?.data?.[0]; return row ? { name: row.partner?.name ?? row.number, note: tn('deliveries.daysLate', row.days_late ?? 0) } : null; });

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
    // The signal names the one that has been late longest, and pressed it opens the list on it.
    if (key === 'late') setSort({ sort: 'scheduled', direction: 'asc' });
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
 * What is not ordinary about a row: how late it is, in the server's own count of days. A movement that is simply booked and on time says
 * only where it stands.
 */
const standingOf = (row) => {
    if (row.is_late) return [{ word: tn('deliveries.daysLate', row.days_late ?? 0), hue: 'coral' }];
    return [];
};

/** Where it stands: Odoo's own word, with a short bar before it. */
const goneOf = (row) => (row.state ? [{ word: t(`deliveries.states.${row.state}`, {}, row.state), at: { done: 'done', assigned: 'part', cancel: 'off' }[row.state] ?? 'none', hue: row.state === 'done' ? 'teal' : 'amber' }] : []);

/** The leaf of a row is the day the list is sorted by; where that is the day it was carried out, the day it was booked for stands in words. */
const byDone = computed(() => query.sort === 'completed');
const leafOf = (row) => (byDone.value ? row.completed_at : row.scheduled_at);
const isComing = useComing(ways, late);
/** The beads narrow the list by the way it goes; where they do not stand, the bar offers it by name. */
const isNarrow = useNarrow();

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

        <StateBlock v-if="isShut" :state="state" page @retry="load" />

        <Register
            v-else
            :label="t('deliveries.title')"
            :noun="t('deliveries.title')"
            :held="meta?.total ?? null"
            :exception="{ key: 'late', label: t('deliveries.late'), held: lateCount, lens: 'late', first: longest }"
            :lenses="lenses"
            :on="on"
            :coming="isComing"
            :drawn="t('records.whatMoves')"
            @lens="choose"
        >
            <template v-if="groups.length" #drawing><Beads v-model="kind" :label="t('records.whatMoves')" :groups="groups" :deep="7" :picks="groups.length > 1" :each="(n) => tn('records.eachBead', n)" /></template>
            <template v-if="groups.length && ways.counts.value.done !== null" #second><HeadFigure :label="t('deliveries.states.done')" :metric="{ state: 'ok', value: ways.counts.value.done }" kind="count" /></template>
            <template #bar>
                <FilterBar>
                    <UiField :label="t('app.search')">
                        <UiInput :model-value="query.search ?? ''" :placeholder="t('app.search')" type="search" @update:model-value="setFilter('search', $event)" />
                    </UiField>
                    <UiField v-if="kindOptions.length && (isNarrow || groups.length < 2 || meta?.total === 0)" :label="t('deliveries.kind')">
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
                :items="blocked ? [] : rows"
                :label="t('deliveries.title')"
                :name-of="(row) => row.number"
                @reading="opened.reads"
            >
                <template #item="{ item }">
                    <RowLine
                        :name="item.partner?.name ?? '—'"
                        :name-label="t('deliveries.partner')"
                        :mark="item.number"
                        :when="leafOf(item) ? formatDate(leafOf(item), locale) : null"
                        :day="leafOf(item)"
                        :also="byDone && item.scheduled_at ? t('deliveries.scheduledOn', { when: formatDate(item.scheduled_at, locale) }) : null"
                        :gone="goneOf(item)"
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
                    <StateBlock v-else-if="blocked" :state="state" @retry="load" />
                    <NothingFound v-else :narrowed="isNarrowed" :nothing="t('deliveries.empty')" @all="letAll" />
                </template>

                <template #reading="{ item }">
                    <RecordAway v-if="opened.blocked.value" kind="delivery" :state="opened.state.value" :error="opened.error.value" :list="t('deliveries.title')" @retry="opened.load" @back="opened.open.value = null" />
                    <StateBlock v-else-if="!shipment || String(shipment.id) !== String(item.id)" state="loading" :rows="5" />
                    <DeliveryRecord v-else :shipment="shipment" in-list />
                </template>

                <template #foot><TablePager :meta="meta" @page="setPage" @per-page="setPerPage" /><NoteLine class="under" :notes="notes" /></template>
            </ListAndReading>
        </Register>
    </PageBody>
</template>

<style scoped>
.kind { color: var(--text-3); }
.under { padding-inline: var(--space-3); }
</style>
