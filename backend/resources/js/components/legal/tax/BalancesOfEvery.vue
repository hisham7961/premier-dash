<script setup>
/*
 * What each company the reader may open owes on each tax for one filing period. The one that wants its money first leads, with its day;
 * under it how many each company has, and then every tax by itself, in the currency of the books it is kept in, opening that company's
 * ledger on those books.
 *
 * No line is added to another. They are owed by different companies to different authorities, and some are in different currencies.
 */
import { computed } from 'vue';
import DataTable from '../../DataTable.vue';
import DaysAway from '../DaysAway.vue';
import EachCompany from '../EachCompany.vue';
import FigureText from '../../ui/FigureText.vue';
import LeadArea from '../../layout/LeadArea.vue';
import ListNotes from '../ListNotes.vue';
import NothingYet from '../NothingYet.vue';
import ResourceState from '../../ResourceState.vue';
import Sheet from '../../layout/Sheet.vue';
import TablePager from '../../TablePager.vue';
import Tile from '../../layout/Tile.vue';
import { asWritten, inLocale } from '../../../lib/bilingual.js';
import { companyOf, withCompany } from '../../../lib/everyCompany.js';
import { filingPeriodLabel } from '../../../lib/filingPeriods.js';
import { formatDate, formatList } from '../../../lib/format.js';
import { bookKey } from '../../../lib/legalEntities.js';
import { isAvailable } from '../../../lib/metric.js';
import { decimalSign } from '../../../lib/money.js';
import { useFilingPeriod } from '../../../composables/useLegalScope.js';
import { useFilterStore } from '../../../stores/filters.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({
    /** What `useLegalList` gave the page. */
    list: { type: Object, required: true },
});

const { t, locale } = useI18n();
const filters = useFilterStore();
const { period } = useFilingPeriod();
const word = (key) => t(`legal.taxLedger.balances.${key}`);

const meta = computed(() => props.list.meta.value);
const comma = computed(() => (locale.value === 'ar' ? '، ' : ', '));
const owes = (row) => isAvailable(row.outstanding) && decimalSign(row.outstanding.value) > 0;
const rows = computed(() => props.list.rows.value.map((row) => ({
    ...row,
    id: [row.legal_entity_id, row.company.id, row.place.id, row.tax, row.period.from, row.period.to].join(' '),
    name: [inLocale(row, 'label', locale.value), inLocale(row.place, 'name', locale.value)].join(comma.value),
    due_on: row.owed_on ?? row.due_on,
})));
const only = (row) => props.list.address({ entity: row.legal_entity_id }, { alone: true });
const goTo = (row) => filters.setBooksCompany(bookKey(row.company.id));

/** Of the rows in sight, the one whose day comes first and that is still owed. */
const first = computed(() => rows.value.filter((row) => owes(row) && row.due_on).toSorted((a, b) => a.due_on.localeCompare(b.due_on))[0] ?? null);
const kindsDiffer = computed(() => new Set(rows.value.map(({ kind }) => kind?.key)).size > 1);

const columns = computed(() => withCompany([
    { key: 'name', label: word('tax'), primary: true, prose: true },
    { key: 'due_on', label: word('dueOn'), nowrap: true },
    { key: 'due', label: word('due'), numeric: true },
    { key: 'paid', label: word('paid'), numeric: true },
    { key: 'outstanding', label: word('outstanding'), numeric: true },
], true, t('legal.frame.company')));
const each = computed(() => [
    { key: 'owed', label: t('legal.taxLedger.each.owed'), tone: 'warning' },
    { key: 'late', label: t('legal.taxLedger.each.late'), tone: 'danger' },
    { key: 'not_known', label: t('legal.taxLedger.each.notKnown') },
]);

/** The day it is read on, where one was chosen. A company whose day it still is there is read as it stands now. */
const readOn = computed(() => {
    const day = props.list.view.value.as_of;

    if (!day || !meta.value) return null;

    return meta.value.companies.some(({ counts }) => counts.as_of !== null)
        ? t('legal.taxLedger.asOf.title', { on: formatDate(day, locale.value) })
        : t('legal.taxLedger.asOf.notYet');
});

/** The companies some of whose answer is missing, or whose register was put to rest. */
const named = (which) => (meta.value?.companies ?? []).filter(({ counts }) => which(counts)).map((company) => asWritten(companyOf(company, locale.value)));
const notes = computed(() => [
    ['booksClosed', named(({ books_closed: closed }) => closed > 0)],
    ['noBooks', named(({ books, books_closed: closed }) => books === 0 && closed === 0)],
    ['off', named(({ register_is_on: on }) => on === false)],
].filter(([, names]) => names.length > 0).map(([key, names]) => t(`legal.taxLedger.each.${key}`, { companies: formatList(names, locale.value) })));
</script>

<template>
  <ResourceState :resource="list.resource" :rows="6">
    <p v-if="readOn" class="read-on" role="status">{{ readOn }}</p>
    <LeadArea v-if="first" :label="first.name" :period="filingPeriodLabel(period, t)" :metric="first.outstanding" :finding="companyOf(first, locale)">
      <template #beside>
        <Tile rank="signal" :title="word('dueOn')">
          <p class="day">{{ formatDate(first.due_on, locale) }}</p>
          <p class="says"><DaysAway :on="first.due_on" /></p>
          <p class="says"><router-link :to="only(first)" class="go" @click="goTo(first)">{{ word('openLedger') }}</router-link></p>
        </Tile>
      </template>
    </LeadArea>
    <EachCompany :meta="meta" :address="list.address" :figures="each" />
    <Sheet :title="word('title')" :notes="[t('legal.taxLedger.each.note')]">
      <DataTable v-if="rows.length > 0" :columns="columns" :rows="rows">
        <template #cell-company="{ row }">
          <bdi>{{ companyOf(row, locale) }}</bdi>
          <span v-if="row.company.id !== null && row.company.name !== row.legal_entity" class="under"><bdi>{{ row.company.name }}</bdi></span>
        </template>
        <template #cell-name="{ row }">
          <router-link :to="only(row)" class="tax" @click="goTo(row)">{{ row.name }}</router-link>
          <span v-if="kindsDiffer && row.kind" class="under">{{ inLocale(row.kind, 'label', locale) }}</span>
        </template>
        <template #cell-due_on="{ row }">
          <template v-if="row.due_on"><span class="figures">{{ formatDate(row.due_on, locale) }}</span> <DaysAway v-if="owes(row)" class="under" :on="row.due_on" /></template>
          <span v-else class="quiet">{{ word('noDay') }}</span>
        </template>
        <template #cell-due="{ value }"><FigureText :metric="value" /></template>
        <template #cell-paid="{ value }">
          <span v-if="value.reason === 'nobody_recorded_it'" class="quiet">{{ word('nonePaid') }}</span>
          <FigureText v-else :metric="value" />
        </template>
        <template #cell-outstanding="{ row }"><strong v-if="owes(row)"><FigureText :metric="row.outstanding" /></strong><FigureText v-else :metric="row.outstanding" /></template>
      </DataTable>
      <NothingYet v-else :text="t('legal.taxLedger.each.none')" />
      <TablePager v-if="meta?.last_page > 1" :meta="meta" @page="list.set({ page: $event })" @per-page="list.set({ per_page: $event })" />
    </Sheet>
    <ListNotes :notes="[...notes, t('legal.taxLedger.each.oneByOne')]" />
  </ResourceState>
</template>

<style scoped>
.read-on { max-width: 62ch; margin: 0; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-2); }
.day { margin: 0; font-size: var(--figure-large); font-weight: var(--weight-lead); line-height: var(--leading-tight); }
.says { margin: var(--space-2) 0 0; font-size: var(--type-1); }
.go { font-weight: var(--weight-name); color: inherit; }
.tax { font-weight: var(--weight-name); color: var(--text); text-decoration: none; }
.tax:hover { text-decoration: underline; }
.under { display: block; font-size: var(--type-1); line-height: var(--leading-body); }
span.under:not(.away), .quiet { color: var(--text-2); }
</style>
