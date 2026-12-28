<script setup>
/*
 * Who may do what in the center for this company, as each right would be asked of them now. It is given and taken where
 * people are administered.
 *
 * Twenty of twenty-six rights are held by the same people, so the same seven names were written out twenty-six times, two
 * lines deep, and the six rights that fewer or other people hold — the only reading on the page worth stopping at — were
 * buried in the repetition. The people who hold a right unless a row says otherwise are named once over the table, and a
 * row prints its own names only where they differ. Not a name is lost: a row that says no more than the line is still
 * read out whole. What a right means is the reading under its name rather than a second column of prose.
 */
import { computed } from 'vue';
import DataTable from '../../../components/DataTable.vue';
import EnterprisePage from '../../../components/enterprise/EnterprisePage.vue';
import LeadArea from '../../../components/layout/LeadArea.vue';
import NoteLine from '../../../components/ui/NoteLine.vue';
import OpenableLink from '../../../components/legal/OpenableLink.vue';
import ResourceState from '../../../components/ResourceState.vue';
import Sheet from '../../../components/layout/Sheet.vue';
import SheetPart from '../../../components/layout/SheetPart.vue';
import StatusChip from '../../../components/StatusChip.vue';
import { asWritten, inLocale } from '../../../lib/bilingual.js';
import { formatList, formatNumber } from '../../../lib/format.js';
import { inLanguage } from '../../../lib/legalWords.js';
import { isUsual, sameForAll } from '../../../lib/sameForAll.js';
import { isolateFigures } from '../../../components/figureText.js';
import { useEnterpriseResource } from '../../../composables/useEnterpriseView.js';
import { useEnterpriseStore } from '../../../stores/enterprise.js';
import { useI18n } from '../../../i18n/index.js';

const { t, locale } = useI18n();
const word = (key, values) => t(`enterprise.center.holders.${key}`, values);
const store = useEnterpriseStore();
const holders = useEnterpriseResource((ask) => ask('/holders'));
const names = (people) => formatList(people.map((one) => (one.is_from_outside ? `${asWritten(one.name)} (${word('outside')})` : asWritten(one.name))), locale.value);
const n = (value) => formatNumber(value, { locale: locale.value });

const owners = computed(() => holders.data.value?.data?.owners ?? []);
const rights = computed(() => (holders.data.value?.data?.rights ?? []).map((one) => ({
    ...one,
    id: one.key,
    who: one.people.length > 0 ? names(one.people) : word('nobody'),
    says: inLanguage(locale.value, one.says, one.says_ar),
})));
/** Everybody who holds at least one right here, each counted once: how wide the center is open, in one figure. */
const everybody = computed(() => new Set(rights.value.flatMap(({ people }) => people.map(({ id }) => id))));
const sensitive = computed(() => rights.value.filter(({ is_sensitive: it }) => it).length);

const COLUMNS = [{ key: 'name', label: word('right') }, { key: 'who', label: word('people') }];
const grid = computed(() => sameForAll(COLUMNS, rights.value, {
    of: (row, key) => row[key] ?? null,
    said: (column, value, isUsualOne) => t(isUsualOne ? 'enterprise.ground.usualRow' : 'enterprise.ground.everyRow', { label: column.label, value }),
}));
const isQuiet = (row) => isUsual(row.who, grid.value.usual.who);
const hasWho = computed(() => grid.value.columns.some(({ key }) => key === 'who'));
/*
 * Over the table: that the owners hold every right -- which is why the owners' names lead this page and not a list of
 * what each may do -- and then whatever else every row says. Said once here, not on 26 rows.
 */
const forAll = computed(() => [
    ...(owners.value.length > 0 ? [word('ownersSay')] : []),
    ...grid.value.forAll,
].map((one) => isolateFigures(one)));
const differ = computed(() => rights.value.filter((one) => !isQuiet(one)).length);

const finding = computed(() => (rights.value.length === 0 ? null : word('found', { people: n(everybody.value.size), rights: n(rights.value.length) })));
const facts = computed(() => [
    { key: 'owners', label: word('owners'), text: names(owners.value) },
    ...(differ.value > 0 ? [{ key: 'differ', label: word('differFact'), metric: { state: 'ok', value: differ.value }, kind: 'count' }] : []),
    ...(sensitive.value > 0 ? [{ key: 'sensitive', label: word('sensitive'), metric: { state: 'ok', value: sensitive.value }, kind: 'count' }] : []),
]);

const columns = computed(() => [
    { key: 'name', width: hasWho.value ? '52%' : '100%', label: word('right'), primary: true },
    ...(hasWho.value ? [{ key: 'who', width: '48%', label: word('people'), nothing: (row) => isQuiet(row) }] : []),
]);
</script>

<template>
  <EnterprisePage :title="t('enterprise.center.pages.holders')" :subtitle="word('subtitle', { company: asWritten(inLocale(store.company, 'name', locale)) })">
    <template #actions><OpenableLink class="to" to="/admin/permissions">{{ word('open') }}</OpenableLink></template>
    <ResourceState :resource="holders" :rows="10">
      <LeadArea v-if="rights.length > 0" :label="word('peopleFact')" :metric="{ state: 'ok', value: everybody.size }" kind="count" :facts="facts" :finding="finding" />
      <Sheet :title="word('right')" :notes="forAll">
        <SheetPart flush>
          <DataTable :columns="columns" :rows="rights">
            <template #cell-name="{ row }">
              <span class="name">{{ inLanguage(locale, row.name, row.name_ar) }}</span>
              <StatusChip v-if="row.is_sensitive" tone="warning" :label="word('sensitive')" />
              <NoteLine v-if="row.says" class="says" :notes="[row.says]" />
            </template>
            <!--
                Where a right is held by the people the line over the table names, it is not written out again. It is
                still read out, so that whoever hears the page hears every right with its holders.
            -->
            <template #cell-who="{ row }"><span :class="isQuiet(row) ? 'asUsual' : row.people.length === 0 ? 'none' : null">{{ row.who }}</span></template>
          </DataTable>
        </SheetPart>
      </Sheet>
    </ResourceState>
  </EnterprisePage>
</template>

<style scoped>
/* The sentence that explains the figure stands under it as a reading, never as the heading (SYSTEM, 28 December). */
.to { font-size: var(--type-1); font-weight: 500; color: var(--brand-ink); }
.name { font-weight: 500; }
/* A reading under a name keeps to the width a sentence wants, so that it cannot widen the table past its sheet. */
.says { max-inline-size: 64ch; margin-block-start: var(--space-1); font-size: var(--type-0); color: var(--text-muted); }
.none { color: var(--text-muted); }
/* Said once over the table, so here it is for the ear alone. */
.asUsual { position: absolute; overflow: hidden; width: 1px; height: 1px; clip-path: inset(50%); }
</style>
