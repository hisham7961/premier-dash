<script setup>
/*
 * What each company has in a list read over every one of them: a line a company with its own counts,
 * its name opening its own list and each count the lines it counted there.
 *
 * A company that has none of what is counted takes no row: they are named together beneath, each still opening its own list.
 *
 * Under each count a line says how long it is beside the longest of its own column: one company against another, never one count
 * against another count. A count that is nought in every line takes no column and is said once under them.
 *
 * There is no line for all of them together. Each answers for itself, and what one has is no part of
 * what another has. A company this part of the center is turned off for is left out and said to be.
 */
import { computed } from 'vue';
import DataTable from '../DataTable.vue';
import ListNotes from './ListNotes.vue';
import NoneIn from './NoneIn.vue';
import Sheet from '../layout/Sheet.vue';
import Tile from '../layout/Tile.vue';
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
    /** It is what the page is about, on the piece that leads. */
    leads: { type: Boolean, default: false },
});

const { t, tn, locale } = useI18n();

const companies = computed(() => props.meta?.companies ?? []);
const rows = computed(() => companies.value.map((company) => ({
    id: company.legal_entity_id,
    name: companyOf(company, locale.value),
    ...Object.fromEntries(props.figures.map(({ key, of }) => [key, of ? of(company.counts) : company.counts[key]])),
})));

const hasNone = (row) => props.figures.every(({ key }) => row[key] === 0);
const having = computed(() => rows.value.filter((row) => !hasNone(row)));
const without = computed(() => rows.value.filter(hasNone));
const isNowhere = ({ key }) => having.value.every((row) => row[key] === 0);
const columns = computed(() => [
    { key: 'name', label: t('legal.frame.company'), primary: true },
    ...props.figures.filter((figure) => !isNowhere(figure)).map(({ key, label }) => ({ key, label, numeric: true })),
]);
const nowhere = computed(() => (having.value.length > 0 ? props.figures.filter(isNowhere).map(({ label }) => t('legal.frame.sameForAll', { name: label, value: formatNumber(0, { locale: locale.value }) })) : []));

const most = computed(() => Object.fromEntries(props.figures.map(({ key }) => [key, Math.max(1, ...having.value.map((row) => (Number.isInteger(row[key]) ? row[key] : 0)))])));
const HUES = { danger: 'coral', warning: 'amber' };

const only = (row, query) => props.address({ entity: row.id, ...query }, { alone: true });
const counted = (value) => (Number.isInteger(value) ? formatNumber(value, { locale: locale.value }) : null);
const notes = computed(() => {
    const off = props.meta?.turned_off_for ?? 0;

    return off > 0 ? [tn('legal.frame.turnedOffFor', off)] : [];
});
</script>

<template>
  <div v-if="rows.length > 0 || notes.length > 0">
    <component :is="leads ? Tile : Sheet" v-if="rows.length > 0" v-bind="leads ? { rank: 'lead', wide: 12 } : { notes: [t('legal.frame.eachCompanyNote')] }" :title="t('legal.frame.eachCompany')">
      <p v-if="leads" class="quiet each">{{ t('legal.frame.eachCompanyNote') }}</p>
      <DataTable v-if="having.length > 0" :columns="columns" :rows="having">
        <template #cell-name="{ row }"><router-link :to="only(row)" class="name"><bdi>{{ row.name }}</bdi></router-link></template>
        <template v-for="figure in figures" :key="figure.key" #[`cell-${figure.key}`]="{ row, value }">
          <span v-if="counted(value) === null" class="quiet">{{ t('legal.frame.notCounted') }}</span>
          <router-link v-else-if="value > 0 && figure.opens" :to="only(row, figure.opens)" class="count" :class="figure.tone ? `count--${figure.tone}` : null">{{ counted(value) }}</router-link>
          <span v-else :class="value > 0 ? ['count', figure.tone ? `count--${figure.tone}` : null] : 'quiet'">{{ counted(value) }}</span>
          <!-- A line says how one company stands to the next: of one alone it says nothing. -->
          <i v-if="value > 0 && having.length > 1" class="long" aria-hidden="true"><i :class="`hue-${HUES[figure.tone] ?? 'sky'}`" :style="{ inlineSize: `${(value / most[figure.key]) * 100}%` }" /></i>
        </template>
      </DataTable>
      <p v-if="nowhere.length > 0" class="quiet each each--under"><template v-for="(one, index) in nowhere" :key="one">{{ index > 0 ? ' ' : '' }}{{ one }}</template></p>
      <NoneIn :label="t('legal.frame.noneIn')" :rows="without.map((row) => ({ key: row.id, name: row.name, to: only(row) }))" />
    </component>
    <ListNotes :notes="notes" />
  </div>
</template>

<style scoped>
.name { font-weight: var(--weight-name); color: var(--text); text-decoration: none; }
.name:hover { text-decoration: underline; }
.count { font-weight: var(--weight-name); color: var(--text); }
.count--danger { color: var(--critical); }
.count--warning { color: var(--watch); }
.quiet { color: var(--text-2); }
.each { margin: 0 0 var(--space-3); font-size: var(--type-1); line-height: var(--leading-read); }
.each--under { margin: var(--space-3) 0 0; padding-inline: var(--table-inset, 0); }
.long { display: block; inline-size: 100%; min-inline-size: 4rem; block-size: var(--space-2); margin-block-start: var(--space-1); }
.long i { display: block; block-size: 100%; margin-inline-start: auto; border-radius: var(--corner-mark); background: var(--hue); }
</style>
