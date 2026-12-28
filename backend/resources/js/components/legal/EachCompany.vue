<script setup>
/*
 * What each company has in a list read over every one of them: a line a company with its own counts,
 * its name opening its own list and each count the lines it counted there.
 *
 * A company that has none of what is counted takes no row: they are named together beneath, each still opening its own list.
 *
 * There is no line for all of them together. Each answers for itself, and what one has is no part of
 * what another has. A company this part of the center is turned off for is left out and said to be.
 */
import { computed } from 'vue';
import DataTable from '../DataTable.vue';
import ListNotes from './ListNotes.vue';
import PageSection from '../PageSection.vue';
import { companyOf } from '../../lib/everyCompany.js';
import { formatNumber } from '../../lib/format.js';
import { useI18n } from '../../i18n/index.js';

const props = defineProps({
    /** What came with the list, or with the question the counts are of: `companies` and `turned_off_for`. */
    meta: { type: Object, default: null },
    /** `address` of the page's `useLegalList`, or whatever makes one of what narrows the page. */
    address: { type: Function, required: true },
    /**
     * What is counted for each: `{ key, label, opens?, tone?, of? }`. `key` is the server's name for
     * it, `opens` the filters that show what it counted, `tone` is `danger` or `warning` for a count
     * that wants attention when it is not nought, and `of` reads one that is not a bare number.
     */
    figures: { type: Array, required: true },
});

const { t, tn, locale } = useI18n();

const companies = computed(() => props.meta?.companies ?? []);
const columns = computed(() => [
    { key: 'name', label: t('legal.frame.company'), primary: true },
    ...props.figures.map(({ key, label }) => ({ key, label, numeric: true })),
]);
const rows = computed(() => companies.value.map((company) => ({
    id: company.legal_entity_id,
    name: companyOf(company, locale.value),
    ...Object.fromEntries(props.figures.map(({ key, of }) => [key, of ? of(company.counts) : company.counts[key]])),
})));

const hasNone = (row) => props.figures.every(({ key }) => row[key] === 0);
const having = computed(() => rows.value.filter((row) => !hasNone(row)));
const without = computed(() => rows.value.filter(hasNone));

const only = (row, query) => props.address({ entity: row.id, ...query }, { alone: true });
const counted = (value) => (Number.isInteger(value) ? formatNumber(value, { locale: locale.value }) : null);
const notes = computed(() => {
    const off = props.meta?.turned_off_for ?? 0;

    return off > 0 ? [tn('legal.frame.turnedOffFor', off)] : [];
});
</script>

<template>
  <div v-if="rows.length > 0 || notes.length > 0">
    <PageSection v-if="rows.length > 0" :title="t('legal.frame.eachCompany')" :subtitle="t('legal.frame.eachCompanyNote')" framed>
      <DataTable v-if="having.length > 0" :columns="columns" :rows="having">
        <template #cell-name="{ row }"><router-link :to="only(row)" class="name"><bdi>{{ row.name }}</bdi></router-link></template>
        <template v-for="figure in figures" :key="figure.key" #[`cell-${figure.key}`]="{ row, value }">
          <span v-if="counted(value) === null" class="quiet">{{ t('legal.frame.notCounted') }}</span>
          <router-link v-else-if="value > 0 && figure.opens" :to="only(row, figure.opens)" class="count" :class="figure.tone ? `count--${figure.tone}` : null">{{ counted(value) }}</router-link>
          <span v-else :class="value > 0 ? ['count', figure.tone ? `count--${figure.tone}` : null] : 'quiet'">{{ counted(value) }}</span>
        </template>
      </DataTable>
      <p v-if="without.length > 0" class="none">
        <span>{{ t('legal.frame.noneIn') }}</span>
        <router-link v-for="row in without" :key="row.id" :to="only(row)"><bdi>{{ row.name }}</bdi></router-link>
      </p>
    </PageSection>
    <ListNotes :notes="notes" />
  </div>
</template>

<style scoped>
.name { font-weight: 500; color: var(--text); text-decoration: none; }
.name:hover { text-decoration: underline; }
.count { font-weight: 500; color: var(--text); }
.count--danger { color: var(--critical); }
.count--warning { color: var(--watch); }
.quiet { color: var(--text-3); }
.none {
    display: flex;
    flex-wrap: wrap;
    gap: var(--space-1) var(--space-4);
    margin: 0;
    padding: var(--space-3) var(--table-inset, var(--space-5)) var(--space-4);
    font-size: var(--type-1);
    line-height: var(--leading-body);
    color: var(--text-3);
}
</style>
