<script setup>
/*
 * Every provider that is known here: what it can tell, what it asks of the owner, how far its connection is proven, and
 * what can be brought by file instead.
 *
 * The register answers before it lists. How far a connection is proven says the same thing on four rows out of five, and
 * what can come by file instead is empty on four out of five; said on every row, the two took a third of the width to
 * repeat themselves seventy times, and the rows that differ — the ones that cannot be connected at all — were the hardest
 * of all to find. So the usual reading is said once over the table and only a row that differs carries a word; what comes
 * by file instead and why a provider cannot be connected stand as the reading under its name; and the seven areas are
 * parts of one sheet rather than seven framed boxes. Nothing is dropped: every provider, every dataset, every state,
 * every cost and both ways out.
 */
import { computed } from 'vue';
import { useRoute, useRouter } from 'vue-router';
import DataTable from '../../../components/DataTable.vue';
import EnterprisePage from '../../../components/enterprise/EnterprisePage.vue';
import FilterBar from '../../../components/legal/FilterBar.vue';
import LeadArea from '../../../components/layout/LeadArea.vue';
import NoteLine from '../../../components/ui/NoteLine.vue';
import OpenableLink from '../../../components/legal/OpenableLink.vue';
import ResourceState from '../../../components/ResourceState.vue';
import SearchField from '../../../components/legal/SearchField.vue';
import Sheet from '../../../components/layout/Sheet.vue';
import SheetPart from '../../../components/layout/SheetPart.vue';
import StateBlock from '../../../components/StateBlock.vue';
import StatusChip from '../../../components/StatusChip.vue';
import UiButton from '../../../components/UiButton.vue';
import UiField from '../../../components/UiField.vue';
import UiSelect from '../../../components/UiSelect.vue';
import { CONNECTOR } from '../../../lib/enterprise/connecting.js';
import { formatNumber } from '../../../lib/format.js';
import { inLanguage } from '../../../lib/legalWords.js';
import { isUsual, sameForAll } from '../../../lib/sameForAll.js';
import { isolateFigures } from '../../../components/figureText.js';
import { useEnterpriseResource } from '../../../composables/useEnterpriseView.js';
import { useI18n } from '../../../i18n/index.js';

const { t, tn, locale } = useI18n();
const word = (key, values) => t(`enterprise.center.catalogue.${key}`, values);
const route = useRoute();
const router = useRouter();
const named = (one) => inLanguage(locale.value, one.name, one.name_ar);
const list = (all) => all.join(locale.value === 'ar' ? '، ' : ', ');
const counted = (n) => ({ state: 'ok', value: n });
/*
 * What a provider tells, in a cell: the first of its datasets by name and the rest counted. A provider that tells nine
 * things wrapped its cell to three lines and made every row of the register as tall as the tallest; the whole list, with
 * what each dataset holds and how far back it goes, stands on the page of the provider, which is where a reader who cares
 * about it is going.
 */
const NAMED = 2;
const fewOf = (all) => (all.length <= NAMED ? list(all) : tn('enterprise.ground.andMore', all.length - NAMED, { names: list(all.slice(0, NAMED)), count: formatNumber(all.length - NAMED, { locale: locale.value }) }));

const known = useEnterpriseResource(async (ask) => {
    const [connectors, accounts] = await Promise.all([ask('/connectors'), ask('/accounts')]);

    return { connectors: connectors.data, accounts: accounts.data };
});
const AREAS = ['commerce', 'marketing', 'payments', 'banking', 'logistics', 'technology', 'own'];
const area = computed(() => (AREAS.includes(route.query.area) ? route.query.area : ''));
const search = computed(() => String(route.query.search ?? ''));
const set = (changes) => router.replace({ query: Object.fromEntries(Object.entries({ ...route.query, ...changes }).filter(([, value]) => value)) });
const areas = computed(() => [{ value: '', label: word('everyArea') }, ...AREAS.map((value) => ({ value, label: word(`areas.${value}`) }))]);

const live = computed(() => (known.data.value?.accounts ?? []).filter(({ state }) => !['disconnected', 'retired'].includes(state)));
const accountsOf = (one) => live.value.filter(({ provider }) => provider.key === one.key).length;
const fits = (one) => {
    const typed = search.value.trim().toLocaleLowerCase();

    return typed === '' || [one.name, one.name_ar, one.key, ...one.datasets.flatMap((it) => [it.name, it.name_ar])].some((text) => text.toLocaleLowerCase().includes(typed));
};
/** The register as rows, before it is cut into areas: what repeats itself is weighed over the whole of it, not area by area. */
const all = computed(() => (known.data.value?.connectors ?? []).map((one) => ({
    ...one,
    id: one.key,
    accounts: accountsOf(one),
    tells: one.datasets.length === 0 ? null : fewOf(one.datasets.map(named)),
    asks: one.signs_in === null ? null : one.has_consent ? word('consent') : word(`signs.${one.signs_in}`),
    proven: inLanguage(locale.value, one.state_label, one.state_label_ar),
    file: one.by_file_named.length === 0 ? null : list(one.by_file_named.map(named)),
    why: isolateFigures(inLanguage(locale.value, one.why, one.why_ar) ?? '') || null,
})));
const shown = computed(() => all.value.filter((one) => fits(one) && (area.value === '' || area.value === one.area)));
const groups = computed(() => AREAS.filter((key) => area.value === '' || area.value === key)
    .map((key) => ({ key, rows: shown.value.filter((one) => one.area === key) }))
    .filter(({ rows }) => rows.length > 0));

/*
 * What the whole register says once, so that the rows which differ are the loud ones. How far a connection is proven is
 * the reading that repeats itself; it keeps its column, because the rows that differ are what a reader comes here for.
 */
const COLUMNS = [{ key: 'name', label: word('provider') }, { key: 'proven', label: word('proven') }];
const grid = computed(() => sameForAll(COLUMNS, shown.value, {
    of: (row, key) => row[key] ?? null,
    said: (column, value, isUsualOne) => t(isUsualOne ? 'enterprise.ground.usualRow' : 'enterprise.ground.everyRow', { label: column.label, value }),
}));
const isQuiet = (row) => isUsual(row.proven, grid.value.usual.proven);
const forAll = computed(() => grid.value.forAll.map((one) => isolateFigures(one)));
const hasProven = computed(() => grid.value.columns.some(({ key }) => key === 'proven'));

/** What the page answers before it lists: how much of what is known can be connected at all, and how much is read already. */
const canBeConnected = computed(() => all.value.filter(({ can_be_connected: can }) => can).length);
const finding = computed(() => (all.value.length === 0 ? null
    : word('found', { can: formatNumber(canBeConnected.value, { locale: locale.value }), all: formatNumber(all.value.length, { locale: locale.value }) })));
const facts = computed(() => [
    { key: 'accounts', label: word('accountsFact'), metric: counted(live.value.length), kind: 'count' },
    { key: 'cannot', label: word('cannot'), metric: counted(all.value.length - canBeConnected.value), kind: 'count' },
    { key: 'file', label: word('byFile'), metric: counted(all.value.filter(({ file }) => file !== null).length), kind: 'count' },
]);

/*
 * A sentence is not a column, and nor is it a cell. What comes by file instead is empty on four rows of five; the reason
 * a provider cannot be connected runs to two hundred letters on the one row in five that has one; and what asking costs
 * at the provider is a sentence that made its row four times as tall as the rows above it. All three are the reading
 * under the provider's name, one line with the rest a press away, and none of them is shortened.
 */
const notesOf = (row) => [
    row.file === null ? null : `${word('byFile')}: ${row.file}`,
    row.costs ? isolateFigures(inLanguage(locale.value, row.costs.en, row.costs.ar)) : null,
    row.why,
].filter(Boolean);
const columns = computed(() => [
    { key: 'name', width: '24%', label: word('provider'), primary: true },
    { key: 'tells', width: '38%', label: word('tells'), nothing: (row) => row.tells === null },
    { key: 'asks', width: '20%', label: word('asks'), nothing: (row) => row.asks === null },
    ...(hasProven.value ? [{ key: 'proven', width: '16%', label: word('proven'), nothing: (row) => isQuiet(row) }] : []),
]);
</script>

<template>
  <EnterprisePage :title="t('enterprise.center.pages.catalogue')" :subtitle="word('subtitle')">
    <ResourceState :resource="known" :rows="10">
      <LeadArea v-if="all.length > 0" :label="word('leadLabel')" :metric="counted(all.length)" kind="count" :facts="facts">
        <template #change><p class="reads">{{ finding }}</p></template>
      </LeadArea>
      <FilterBar>
        <SearchField id="catalogue-search" :model-value="search" :label="word('search')" :placeholder="word('searchHint')" @update:model-value="set({ search: $event })" />
        <UiField :label="word('area')" for-id="catalogue-area"><UiSelect id="catalogue-area" :model-value="area" :options="areas" @update:model-value="set({ area: $event })" /></UiField>
      </FilterBar>
      <StateBlock v-if="groups.length === 0" state="empty" :title="word('noneFits')">
        <UiButton size="sm" @click="set({ search: '', area: '' })">{{ word('showAll') }}</UiButton>
      </StateBlock>
      <Sheet v-else :title="word('everyProvider')" :notes="forAll">
        <SheetPart v-for="group in groups" :key="group.key" :title="word(`areas.${group.key}`)" flush>
          <DataTable :columns="columns" :rows="group.rows" row-key="key" :row-to="(row) => ({ path: `/enterprise/integrations/catalogue/${row.key}`, query: route.query.entity ? { entity: route.query.entity } : {} })">
            <template #cell-name="{ row }">
              <bdi class="name">{{ named(row) }}</bdi>
              <span v-if="row.accounts > 0" class="line quiet">{{ isolateFigures(tn('enterprise.center.catalogue.connected', row.accounts, { n: formatNumber(row.accounts, { locale }) })) }}</span>
              <NoteLine v-if="notesOf(row).length > 0" class="reading" :notes="notesOf(row)" />
            </template>
            <template #cell-tells="{ row }"><span class="line">{{ row.tells }}</span></template>
            <template #cell-asks="{ row }">{{ row.asks }}</template>
            <!--
                Where a row says no more than the line over the table, it is not printed again. It is still read out, so
                that whoever hears the page hears every row whole and never an empty cell.
            -->
            <template #cell-proven="{ row }">
              <span v-if="isQuiet(row)" class="asUsual">{{ row.proven }}</span>
              <StatusChip v-else :tone="CONNECTOR[row.state] ?? 'neutral'" :label="row.proven" />
            </template>
          </DataTable>
        </SheetPart>
        <template #foot>
          <div class="else">
            <p><OpenableLink to="/enterprise/integrations/files">{{ word('file') }}</OpenableLink> {{ word('fileSays') }}</p>
            <p><OpenableLink to="/enterprise/connectors/written">{{ word('written') }}</OpenableLink> {{ word('writtenSays') }}</p>
          </div>
        </template>
      </Sheet>
    </ResourceState>
  </EnterprisePage>
</template>

<style scoped>
/* The sentence that explains the figure stands under it as a reading, never as the heading (SYSTEM, 28 December). */
.reads { margin: 0; max-inline-size: 60ch; color: var(--text-3); font-size: var(--type-1); line-height: var(--leading-body); }
.name { font-weight: 500; }
.line { display: block; font-size: var(--type-1); line-height: var(--leading-body); }
.quiet { color: var(--text-muted); }
/* A reading under a name keeps to the width a sentence wants, so that it cannot widen the table past its sheet. */
.reading { max-inline-size: 48ch; margin-block-start: var(--space-1); font-size: var(--type-0); color: var(--text-muted); }
/* Said once over the table, so here it is for the ear alone. */
.asUsual { position: absolute; overflow: hidden; width: 1px; height: 1px; clip-path: inset(50%); }
.else { display: grid; gap: var(--space-2); font-size: var(--type-1); line-height: var(--leading-body); }
.else p { margin: 0; }
.else a { display: block; font-weight: 500; color: var(--brand-ink); text-decoration-line: underline; }
</style>
