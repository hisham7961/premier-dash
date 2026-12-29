<script setup>
/* The addresses, accounts, names and words of the company: narrowed in the address, side by side by what is asked for. */
import { computed, useId } from 'vue';
import AssetBoard from './AssetBoard.vue';
import DataTable from '../../DataTable.vue';
import DecideChosen from './DecideChosen.vue';
import FilterBar from '../../legal/FilterBar.vue';
import Gripping from '../../layout/Gripping.vue';
import ListNotes from '../../legal/ListNotes.vue';
import NeedsYou from '../../layout/NeedsYou.vue';
import NothingHere from '../NothingHere.vue';
import ResourceState from '../../ResourceState.vue';
import SearchField from '../../legal/SearchField.vue';
import StatusChip from '../../StatusChip.vue';
import TablePager from '../../TablePager.vue';
import Tile from '../../layout/Tile.vue';
import UiField from '../../UiField.vue';
import UiSelect from '../../UiSelect.vue';
import { countryName, languageName, languageOptions } from '../../../lib/countries.js';
import { formatDate, formatFacts, formatNumber } from '../../../lib/format.js';
import { groupsOf, shortAddress } from '../../../lib/strategy/know.js';
import { inLocale } from '../../../lib/bilingual.js';
import { isolateFigures } from '../../figureText.js';
import { useChosen, useDecisions } from '../../../composables/useDecisions.js';
import { useI18n } from '../../../i18n/index.js';
import { useKnow, useOpened } from '../../../composables/useKnow.js';
import { useStrategyList } from '../../../composables/useStrategyList.js';
import { useUsualState } from '../../../composables/useUsualState.js';

const { t, locale } = useI18n();
const know = useKnow();
const ids = useId();
const opened = useOpened('asset');
const list = useStrategyList((ask, params) => ask('/assets', params), ['state', 'q', 'kind', 'role', 'language', 'audience', 'by'], { opens: { state: 'all' } });
const { busy, refusals, decide } = useDecisions(() => list.resource.load());
const word = (key, more) => t(`strategy.know.assets.${key}`, more);

const any = (key) => ({ value: '', label: word(key) });
const states = computed(() => [any('alive'), ...know.optionsOf('states'), { value: 'all', label: word('all') }]);
const BY = ['brand', 'activity', 'role', 'country', 'language', 'audience'];
const filters = computed(() => [
    { key: 'state', label: word('state'), options: states.value },
    { key: 'by', label: word('by'), options: [any('noGroups'), ...BY.map((value) => ({ value, label: word(`groups.${value}`) }))] },
]);
const more = computed(() => [
    { key: 'kind', label: word('kind'), options: [any('everyKind'), ...know.optionsOf('asset_kinds')] },
    { key: 'role', label: word('role'), options: [any('everyRole'), ...know.optionsOf('asset_roles')] },
    { key: 'language', label: word('language'), options: [any('everyLanguage'), ...languageOptions(locale.value)] },
    { key: 'audience', label: word('audience'), options: [any('everyAudience'), ...know.optionsOf('audiences')] },
]);
// What they are put side by side by leaves none of them out.
const shownBy = { ...list, isNarrowed: computed(() => Object.entries(list.filters.value).some(([name, value]) => value && name !== 'by')) };

const { chosen, isAll, all, tick } = useChosen(() => list.rows.value, (one) => one.state === 'proposed');
const mayDecide = computed(() => know.may.value.assets && list.rows.value.some((one) => one.state === 'proposed'));

/** What a group is called: the thing its rows have in common, or that none of them says it. */
function called({ key, rows }) {
    const by = list.filters.value.by;
    if (key === null) return word('groupless', { by: word(`groups.${by}`) });

    return { brand: () => inLocale(rows[0].brand, 'name', locale.value), activity: () => know.nameOf('activities', key), role: () => know.nameOf('asset_roles', key), country: () => countryName(key, locale.value), language: () => languageName(key, locale.value), audience: () => know.nameOf('audiences', key) }[by]();
}
const groups = computed(() => (list.filters.value.by ? groupsOf(list.rows.value, list.filters.value.by).map((group) => ({ ...group, name: called(group) })) : [{ key: null, name: null, rows: list.rows.value }]));

const columns = computed(() => [
    ...(mayDecide.value ? [{ key: 'chosen', label: word('choose'), pick: true, width: '64px' }] : []),
    { key: 'address', label: word('address'), primary: true, prose: true }, { key: 'brand', label: word('groups.brand'), nothing: (row) => !row.brand },
    { key: 'ours', label: word('ours'), nothing: (row) => ours(row) === null }, { key: 'look', label: word('look'), nothing: isWords },
]);
const TONES = { proposed: 'warning', confirmed: 'positive' };
/** Most are confirmed: that is said once under the table, and only another state stands beside the name. */
const { isSaid, usual } = useUsualState(() => list.rows.value.map((one) => ({ state: know.nameOf('states', one.state), tone: TONES[one.state] ?? 'neutral' })));
const stateOf = (row) => ({ state: know.nameOf('states', row.state), tone: TONES[row.state] ?? 'neutral' });
/** A name and a word to search by are no place: nobody owns them and nothing is read there. */
const isWords = (row) => ['alias', 'keyword'].includes(row.kind);
const ours = (row) => (isWords(row) ? null : row.role === 'reseller' ? word('ofReseller') : word(row.is_supported ? 'supported' : 'ownWord'));
const looked = (row) => (isWords(row) ? '—' : row.looked_at ? formatFacts([know.nameOf('look_states', row.look_state), formatDate(row.looked_at, locale.value)], locale.value) : word('neverLooked'));
const place = (row) => formatFacts([know.nameOf('asset_kinds', row.kind), row.address ? inLocale(row, 'name', locale.value) : null, row.country ? countryName(row.country, locale.value) : null, row.language ? languageName(row.language, locale.value) : null], locale.value);

const FAMILIES = { accounts: ['instagram', 'facebook', 'tiktok', 'snapchat', 'youtube', 'x', 'linkedin'], names: ['alias', 'keyword'] };
const familyOf = ({ kind }) => Object.keys(FAMILIES).find((key) => FAMILIES[key].includes(kind)) ?? 'places';
const lookOf = (row) => (isWords(row) ? 'word' : ['read', 'unchanged'].includes(row.look_state) ? 'read' : ['gone', 'failed'].includes(row.look_state) ? 'gone' : row.look_state ? 'held' : 'never');
const board = computed(() => ['places', 'accounts', 'names'].map((key) => {
    const items = list.rows.value.filter((one) => familyOf(one) === key);

    return { key, name: word(`families.${key}`), held: formatNumber(items.length, { locale: locale.value }), items: items.map((one) => ({ id: one.id, name: one.address ? shortAddress(one.address) : inLocale(one, 'name', locale.value), to: opened.at(one.id), look: lookOf(one), says: isWords(one) ? know.nameOf('asset_kinds', one.kind) : formatFacts([know.nameOf('asset_kinds', one.kind), looked(one)], locale.value) })) };
}).filter(({ items }) => items.length > 0));
/** A place of ours nobody can open is what a visitor meets first. */
const lost = computed(() => list.rows.value.filter((one) => one.state === 'confirmed' && lookOf(one) === 'gone').map((one) => ({ key: one.id, kind: know.nameOf('look_states', one.look_state), title: one.address ? shortAddress(one.address) : inLocale(one, 'name', locale.value), when: one.looked_at ? formatDate(one.looked_at, locale.value) : null, to: opened.at(one.id) })));
const whose = computed(() => {
    const real = list.rows.value.filter((one) => !isWords(one));

    return ['supported', 'ownWord', 'ofReseller'].map((key) => ({ key, name: word(key), held: real.filter((one) => ours(one) === word(key)).length })).filter(({ held }) => held > 0);
});
const most = computed(() => Math.max(1, ...whose.value.map(({ held }) => held)));

defineExpose({ reload: () => list.resource.load() });
</script>

<template>
  <div class="list">
    <Gripping v-if="board.length > 0" form="step" :rows="[190, 130]" :wide="8">
      <template #lead="{ grips }"><Tile rank="lead" :title="word('board')" :wide="12" :grips="grips"><AssetBoard :groups="board" :label="word('board')" /></Tile></template>
      <template v-if="mayDecide" #beside><DecideChosen :count="chosen.length" :waiting="list.rows.value.filter((one) => one.state === 'proposed').length" :is-all="isAll" :busy="busy" :refusals="refusals" @all="all" @confirm="decide('/assets', chosen, 'confirm', { is_public: $event })" @refuse="decide('/assets', chosen, 'refuse')" /></template>
      <template v-else #beside="{ grips }"><NeedsYou :title="word('lost')" :items="lost.slice(0, 1)" :nothing="word('noneLost')" :grips="grips" /></template>
      <Tile :title="word('ours')" :wide="12">
        <ul class="whose"><li v-for="one in whose" :key="one.key" :class="`is-${one.key}`"><b class="num">{{ formatNumber(one.held, { locale }) }}</b><span>{{ one.name }}<i :style="{ inlineSize: `${(one.held / most) * 100}%` }" aria-hidden="true" /></span></li></ul>
        <template #foot><p class="more">{{ word('noPassword') }}</p></template>
      </Tile>
    </Gripping>
    <FilterBar :hidden="more.filter(({ key }) => list.filters.value[key]).length">
      <SearchField :id="`${ids}-q`" :label="word('search')" :model-value="list.filters.value.q" @update:model-value="list.set({ q: $event })" />
      <UiField v-for="one in filters" :key="one.key" :label="one.label" :for-id="`${ids}-${one.key}`"><UiSelect :id="`${ids}-${one.key}`" :options="one.options" :model-value="list.filters.value[one.key]" @update:model-value="list.set({ [one.key]: $event })" /></UiField>
      <template #more>
        <UiField v-for="one in more" :key="one.key" :label="one.label" :for-id="`${ids}-${one.key}`"><UiSelect :id="`${ids}-${one.key}`" :options="one.options" :model-value="list.filters.value[one.key]" @update:model-value="list.set({ [one.key]: $event })" /></UiField>
      </template>
    </FilterBar>
    <ResourceState :resource="list.resource">
      <NothingHere v-if="list.rows.value.length === 0" :list="shownBy" :none="word('none')" :none-so="word('noneSo')" :opens-with="word('alive')" />
      <template v-else>
        <section v-for="group in groups" :key="group.key ?? 'none'" class="group">
          <h3 v-if="group.name"><bdi>{{ group.name }}</bdi></h3>
          <DataTable framed :columns="columns" :rows="group.rows" :row-to="(row) => opened.at(row.id)">
            <template #cell-chosen="{ row }"><input v-if="row.state === 'proposed'" type="checkbox" class="tick" :aria-label="`${word('choose')}: ${row.address ?? inLocale(row, 'name', locale)}`" :checked="chosen.includes(row.id)" @click.stop @change="tick(row.id, $event.target.checked)" /></template>
            <template #cell-address="{ row }">
              <router-link class="name" :to="opened.at(row.id)" @click.stop><bdi>{{ row.address ? shortAddress(row.address) : inLocale(row, 'name', locale) }}</bdi></router-link><StatusChip v-if="isSaid(stateOf(row))" class="how" :tone="stateOf(row).tone" :label="stateOf(row).state" />
              <span class="more">{{ isolateFigures(place(row)) }}</span>
            </template>
            <template #cell-brand="{ row }"><bdi>{{ row.brand ? inLocale(row.brand, 'name', locale) : '—' }}</bdi></template>
            <template #cell-ours="{ row }">{{ ours(row) ?? '—' }}</template>
            <template #cell-look="{ row }">{{ isolateFigures(looked(row)) }}</template>
          </DataTable>
        </section>
        <ListNotes v-if="usual.length > 0" :notes="usual" />
      </template>
      <TablePager v-if="list.meta.value?.last_page > 1" :meta="list.meta.value" :per-page-options="[list.meta.value.per_page]" @page="list.set({ page: $event })" />
    </ResourceState>
  </div>
</template>

<style scoped>
.list { display: grid; gap: var(--space-3); min-width: 0; }
.tick { width: 18px; height: 18px; accent-color: var(--bone); }
.name { font-weight: 500; color: var(--text); overflow-wrap: anywhere; }
.more { display: block; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-3); }
.group + .group { margin-block-start: var(--space-4); }
.group h3 { margin: 0 0 var(--space-2); font-size: var(--type-2); font-weight: 500; color: var(--text); }
.how { margin-inline-start: var(--space-2); }
.whose { display: grid; gap: var(--space-3); margin: 0; padding: 0; list-style: none; font-size: var(--type-1); line-height: var(--leading-head); }
.whose li { display: grid; grid-template-columns: 2.5rem minmax(0, 1fr); align-items: center; gap: var(--space-2); }
.whose b { font-size: var(--type-4); font-weight: var(--weight-lead); }
.whose i { display: block; block-size: 10px; margin-block-start: var(--space-1); border-radius: var(--corner-mark); background: var(--teal-hue); }
.whose .is-ownWord i { background: repeating-linear-gradient(135deg, var(--teal-hue) 0 2px, transparent 2px 6px); }
.whose .is-ofReseller i { background: var(--rest-lit); }
</style>
