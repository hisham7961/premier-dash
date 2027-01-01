<script setup>
/*
 * What each company the reader may open owes on each tax for one filing period. The one that wants its money first leads, with its day;
 * under it how many each company has, and then the taxes of each company in the order of their days, in the currency of the books they are
 * kept in, each opening that company's ledger on those books. What has neither a day nor an amount is named in one line.
 *
 * No line is added to another. They are owed by different companies to different authorities, and some are in different currencies.
 */
import { computed } from 'vue';
import DaysAway from '../DaysAway.vue';
import EachCompany from '../EachCompany.vue';
import FigureText from '../../ui/FigureText.vue';
import LeadArea from '../../layout/LeadArea.vue';
import ListNotes from '../ListNotes.vue';
import NothingYet from '../NothingYet.vue';
import ResourceState from '../../ResourceState.vue';
import RowLine from '../../layout/RowLine.vue';
import Sheet from '../../layout/Sheet.vue';
import TablePager from '../../TablePager.vue';
import Tile from '../../layout/Tile.vue';
import { asWritten, inLocale } from '../../../lib/bilingual.js';
import { companyOf } from '../../../lib/everyCompany.js';
import { filingPeriodLabel } from '../../../lib/filingPeriods.js';
import { formatDate, formatList } from '../../../lib/format.js';
import { bookKey } from '../../../lib/legalEntities.js';
import { isAvailable } from '../../../lib/metric.js';
import { decimalSign } from '../../../lib/money.js';
import { useFilingPeriod } from '../../../composables/useLegalScope.js';
import { onSignal } from '../../../lib/signal.js';
import { useFilterStore } from '../../../stores/filters.js';
import { useAuthStore } from '../../../stores/auth.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({
    /** What `useLegalList` gave the page. */
    list: { type: Object, required: true },
});

const { t, locale } = useI18n();
const auth = useAuthStore();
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

/** Something may still be left of it: an amount is known to be, or nobody can say. */
const isOpen = (row) => owes(row) || !isAvailable(row.outstanding);
/** Of the rows in sight, the one whose day comes first and of which something may be left. */
const first = computed(() => rows.value.filter((row) => isOpen(row) && row.due_on).toSorted((a, b) => a.due_on.localeCompare(b.due_on))[0] ?? null);
const kindsDiffer = computed(() => new Set(rows.value.map(({ kind }) => kind?.key)).size > 1);
/** What every balance in sight comes from, said once where it is the same. */
const sameKind = computed(() => (!kindsDiffer.value && rows.value[0]?.kind ? t('legal.frame.everyRow', { state: inLocale(rows.value[0].kind, 'label', locale.value) }) : null));
/** Of whom it is, and of which books where they have another name. */
const whose = (row) => [companyOf(row, locale.value), row.company.id !== null && row.company.name !== row.legal_entity && asWritten(row.company.name)].filter(Boolean).join(comma.value);
/** The company whose day comes first is first. Under each its taxes in the order of their days, and at the end the ones that have neither a day nor an amount. */
const groups = computed(() => [...Map.groupBy(rows.value, whose)].map(([name, all]) => {
    const isBare = (row) => !row.due_on && !isAvailable(row.outstanding) && !isAvailable(row.due);

    return { name, known: all.filter((row) => !isBare(row)).toSorted((a, b) => (a.due_on ?? '9').localeCompare(b.due_on ?? '9')), bare: all.filter(isBare) };
}).toSorted((a, b) => Number(b.known.length > 0) - Number(a.known.length > 0) || (a.known[0]?.due_on ?? '9').localeCompare(b.known[0]?.due_on ?? '9')));
/** What came to it and what was paid, where somebody knows: the figure at the end of the row is what is left. */
/** With nothing paid, what is due is what is left, which the row says already. */
const parts = (row) => [['due', row.due], ['paid', row.paid]].filter(([key, metric]) => isAvailable(metric) && !(key === 'due' && !isAvailable(row.paid) && metric.value === row.outstanding.value)).map(([key, metric]) => ({ key, label: word(key), metric }));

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
    <LeadArea v-if="first" class="soonest" :label="first.name" :period="filingPeriodLabel(period, t)" :statement="formatDate(first.due_on, locale)" :finding="companyOf(first, locale)">
      <p class="countdown"><DaysAway :on="first.due_on" /></p>
      <template #beside>
        <Tile class="soonest__left" v-bind="onSignal(auth.can('tax.prepare_calculations'))" :title="word('outstanding')">
          <p class="left"><FigureText :metric="first.outstanding" reason /></p>
          <p class="act"><router-link :to="only(first)" class="go" @click="goTo(first)">{{ word('openLedger') }}</router-link></p>
        </Tile>
      </template>
    </LeadArea>
    <EachCompany :meta="meta" :address="list.address" :figures="each" />
    <Sheet :title="word('title')" :notes="[t('legal.taxLedger.each.note')]">
      <div v-if="rows.length > 0" class="all">
        <section v-for="group in groups" :key="group.name" class="whose">
          <h3 class="whose__name"><bdi>{{ group.name }}</bdi></h3>
          <div class="whose__taxes">
            <ul v-if="group.known.length > 0" class="taxes">
              <li v-for="row in group.known" :key="row.id">
                <router-link :to="only(row)" class="tax" @click="goTo(row)">
                  <RowLine :name="row.name" :day="row.due_on" :when="row.due_on ? formatDate(row.due_on, locale) : word('noDay')" :also="kindsDiffer && row.kind ? inLocale(row.kind, 'label', locale) : null" :figure-label="word('outstanding')">
                    <FigureText :metric="row.outstanding" />
                    <template #under>
                      <span v-for="part in parts(row)" :key="part.key">{{ part.label }} <FigureText :metric="part.metric" /></span>
                      <span v-if="row.paid.reason === 'nobody_recorded_it'">{{ word('paid') }}: {{ word('nonePaid') }}</span>
                      <DaysAway v-if="isOpen(row) && row.due_on" class="soon" :on="row.due_on" />
                    </template>
                  </RowLine>
                </router-link>
              </li>
            </ul>
            <p v-if="group.bare.length > 0" class="dayless"><span>{{ word('noDay') }}{{ comma }}{{ t('legal.taxLedger.each.notKnown') }}</span> <router-link v-for="row in group.bare" :key="row.id" :to="only(row)" @click="goTo(row)">{{ row.name }}</router-link></p>
          </div>
        </section>
      </div>
      <NothingYet v-else :text="t('legal.taxLedger.each.none')" />
      <TablePager v-if="meta?.last_page > 1" :meta="meta" @page="list.set({ page: $event })" @per-page="list.set({ per_page: $event })" />
    </Sheet>
    <ListNotes :notes="[sameKind, ...notes, t('legal.taxLedger.each.oneByOne')]" />
  </ResourceState>
</template>

<style scoped>
.read-on { max-width: 62ch; margin: 0; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-2); }
.soonest :deep(.area__figure--words) { font-size: var(--figure-large); font-weight: var(--weight-lead); }
.soonest .soonest__left { flex: 1 1 auto; }
.countdown { margin: 0; font-size: var(--type-2); }
.countdown > * { font-size: inherit; }
.taxes .soon { font-size: inherit; }
.left { margin: 0; font-size: var(--figure-middle); font-weight: var(--weight-lead); line-height: var(--leading-head); }
.act { margin: auto 0 0; padding-block-start: var(--space-3); font-size: var(--type-1); }
.go { font-weight: var(--weight-name); color: inherit; }
.all { display: grid; gap: var(--space-6); padding: var(--space-2) var(--table-inset) var(--space-4); container-type: inline-size; }
.whose { display: grid; align-items: start; gap: var(--space-2) var(--space-6); min-width: 0; }
.whose__name { margin: 0; font-size: var(--type-2); font-weight: var(--weight-name); line-height: var(--leading-head); }
.whose__taxes { display: grid; gap: var(--space-3); min-width: 0; }
.taxes { margin: 0; padding: 0; list-style: none; }
.tax { display: block; padding: var(--space-2) var(--space-3); margin-inline: calc(-1 * var(--space-3)); border-radius: var(--corner-inner); color: var(--text); text-decoration: none; }
.tax:hover { background: var(--up); }
.dayless { display: flex; flex-wrap: wrap; gap: var(--space-1) var(--space-4); margin: 0; font-size: var(--type-1); line-height: var(--leading-body); }
.dayless span { color: var(--text-3); }
.dayless a { color: var(--text); font-weight: var(--weight-word); text-decoration: none; }
.dayless a:hover { text-decoration: underline; }
@container (min-width: 760px) { .whose { grid-template-columns: minmax(0, 4fr) minmax(0, 8fr); } }
</style>
