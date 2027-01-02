<script setup>
/*
 * The addresses, accounts, names and words of the company. The doors over the list say where nobody comes in; in the list each stands with what
 * it is and what the last visit found, and whose it is only where that is not what most of them are. They stand by their nature, or side by side by what
 * is asked for in the bar.
 */
import { computed, useId } from 'vue';
import AssetBoard from './AssetBoard.vue';
import DecideChosen from './DecideChosen.vue';
import FilterBar from '../../legal/FilterBar.vue';
import Gripping from '../../layout/Gripping.vue';
import ListNotes from '../../legal/ListNotes.vue';
import NeedsYou from '../../layout/NeedsYou.vue';
import PageComing from '../../layout/PageComing.vue';
import NothingHere from '../NothingHere.vue';
import ResourceState from '../../ResourceState.vue';
import SearchField from '../../legal/SearchField.vue';
import StatusChip from '../../StatusChip.vue';
import TablePager from '../../TablePager.vue';
import Tile from '../../layout/Tile.vue';
import UiField from '../../UiField.vue';
import UiSelect from '../../UiSelect.vue';
import VisitMark from '../../marks/VisitMark.vue';
import { RouterLink } from 'vue-router';
import { countryName, languageName, languageOptions } from '../../../lib/countries.js';
import { formatDate, formatFacts, formatNumber } from '../../../lib/format.js';
import { groupsOf, shortAddress } from '../../../lib/strategy/know.js';
import { inLocale } from '../../../lib/bilingual.js';
import { isolateFigures } from '../../figureText.js';
import { useComing } from '../../../composables/useComing.js';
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
const isComing = useComing(list.resource);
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
const TONES = { proposed: 'warning', confirmed: 'positive' };
/** Most are confirmed: that is said once under the table, and only another state stands beside the name. */
const { isSaid, usual } = useUsualState(() => list.rows.value.map((one) => ({ state: know.nameOf('states', one.state), tone: TONES[one.state] ?? 'neutral' })));
const stateOf = (row) => ({ state: know.nameOf('states', row.state), tone: TONES[row.state] ?? 'neutral' });
/** A name and a word to search by are no place: nobody owns them and nothing is read there. */
const isWords = (row) => ['alias', 'keyword'].includes(row.kind);
const ours = (row) => (isWords(row) ? null : row.role === 'reseller' ? word('ofReseller') : word(row.is_supported ? 'supported' : 'ownWord'));
const looked = (row) => (isWords(row) ? null : row.looked_at ? formatFacts([know.nameOf('look_states', row.look_state), formatDate(row.looked_at, locale.value)], locale.value) : word('neverLooked'));
const place = (row) => formatFacts([know.nameOf('asset_kinds', row.kind), row.address ? inLocale(row, 'name', locale.value) : null, row.brand ? inLocale(row.brand, 'name', locale.value) : null, row.country ? countryName(row.country, locale.value) : null, row.language ? languageName(row.language, locale.value) : null], locale.value);

const FAMILIES = { accounts: ['instagram', 'facebook', 'tiktok', 'snapchat', 'youtube', 'x', 'linkedin'], names: ['alias', 'keyword'] };
const familyOf = ({ kind }) => Object.keys(FAMILIES).find((key) => FAMILIES[key].includes(kind)) ?? 'places';
const lookOf = (row) => (isWords(row) ? 'word' : ['read', 'unchanged'].includes(row.look_state) ? 'read' : ['gone', 'failed'].includes(row.look_state) ? 'gone' : row.look_state ? 'held' : 'never');
const nameOf = (one) => (one.address ? shortAddress(one.address) : inLocale(one, 'name', locale.value));
const board = computed(() => ['places', 'accounts'].map((key) => ({ key, name: word(`families.${key}`), items: list.rows.value.filter((one) => familyOf(one) === key).map((one) => ({ id: one.id, name: nameOf(one), to: opened.at(one.id), look: lookOf(one), says: formatFacts([know.nameOf('asset_kinds', one.kind), looked(one)], locale.value) })) })).filter(({ items }) => items.length > 0));
/** How many of them the last visit read; a list of several pages has no such figure, because only one page of it is here. */
const read = computed(() => { const all = board.value.flatMap(({ items }) => items); return { n: all.filter(({ look }) => look === 'read').length, all: all.length, isWhole: !(list.meta.value?.last_page > 1) }; });
const inPlace = computed(() => (list.filters.value.by
    ? groupsOf(list.rows.value, list.filters.value.by).map((group) => ({ ...group, name: called(group) }))
    : ['places', 'accounts', 'names'].map((key) => ({ key, name: word(`families.${key}`), rows: list.rows.value.filter((one) => familyOf(one) === key) })).filter(({ rows }) => rows.length > 0)));
/** A place of ours nobody can open is what a visitor meets first. */
const lost = computed(() => list.rows.value.filter((one) => one.state === 'confirmed' && lookOf(one) === 'gone').map((one) => ({ key: one.id, kind: know.nameOf('look_states', one.look_state), title: nameOf(one), when: one.looked_at ? formatDate(one.looked_at, locale.value) : null, to: opened.at(one.id) })));
/** That every place could be opened is said of all of them, and not of what a filter or one page leaves. */
const noneLost = computed(() => (read.value.isWhole && !shownBy.isNarrowed.value ? word('noneLost') : t('strategy.presence.notAmongThese')));
const whose = computed(() => {
    const real = list.rows.value.filter((one) => !isWords(one));

    return ['supported', 'ownWord', 'ofReseller'].map((key) => ({ key, name: word(key), held: real.filter((one) => ours(one) === word(key)).length })).filter(({ held }) => held > 0);
});
/** Whose most of them are is said over the list; a row says it where it is another. */
const usualOurs = computed(() => [...whose.value].sort((one, other) => other.held - one.held)[0]?.name ?? null);
const most = computed(() => Math.max(1, ...whose.value.map(({ held }) => held)));

/** Whether the piece that leads stands there, or is on its way: what begins an asset stands in it on a phone. */
defineExpose({ reload: () => list.resource.load(), leads: computed(() => board.value.length > 0 || isComing.value) });
</script>

<template>
  <div class="list">
    <Gripping v-if="board.length > 0" form="step" :rows="[190, 130]" :wide="8">
      <template #lead="{ grips }"><Tile rank="lead" :title="word('board')" :wide="12" :grips="grips"><template v-if="$slots.act" #acts><slot name="act" /></template>
        <p v-if="read.isWhole" class="read"><b class="num">{{ formatNumber(read.n, { locale }) }}</b> <span>{{ isolateFigures(t('strategy.know.assets.read', { all: formatNumber(read.all, { locale }) })) }}</span></p>
        <AssetBoard :groups="board" :label="word('board')" /></Tile></template>
      <template v-if="mayDecide" #beside><DecideChosen :is-part="list.meta.value?.last_page > 1" :count="chosen.length" :waiting="list.rows.value.filter((one) => one.state === 'proposed').length" :is-all="isAll" :busy="busy" :refusals="refusals" @all="all" @confirm="decide('/assets', chosen, 'confirm', { is_public: $event })" @refuse="decide('/assets', chosen, 'refuse')" /></template>
      <template v-else #beside="{ grips }"><NeedsYou :title="word('lost')" :items="lost.slice(0, 1)" :nothing="noneLost" :unsure="noneLost !== word('noneLost')" :grips="grips">
        <template v-if="lost.length > 1" #first><ul class="also"><li v-for="one in lost.slice(1, 4)" :key="one.key"><RouterLink :to="one.to"><bdi>{{ one.title }}</bdi></RouterLink><small>{{ isolateFigures(formatFacts([one.kind, one.when], locale)) }}</small></li></ul></template>
      </NeedsYou></template>
      <Tile :title="word('ours')" :wide="12">
        <ul class="whose"><li v-for="one in whose" :key="one.key" :class="`is-${one.key}`"><b class="num">{{ formatNumber(one.held, { locale }) }}</b><span>{{ one.name }}<i :style="{ inlineSize: `${(one.held / most) * 100}%` }" aria-hidden="true" /></span></li></ul>
        <template #foot><p class="more">{{ word('noPassword') }}</p></template>
      </Tile>
    </Gripping>
    <PageComing v-else-if="isComing" state="loading" form="lead" :rows="[439]" />
    <!-- Names and words to search by have no door to stand over them: what was proposed of them is decided here. -->
    <DecideChosen v-if="board.length === 0 && mayDecide" :is-part="list.meta.value?.last_page > 1" :count="chosen.length" :waiting="list.rows.value.filter((one) => one.state === 'proposed').length" :is-all="isAll" :busy="busy" :refusals="refusals" @all="all" @confirm="decide('/assets', chosen, 'confirm', { is_public: $event })" @refuse="decide('/assets', chosen, 'refuse')" />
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
        <div class="ground">
          <section v-for="group in inPlace" :key="group.key ?? 'none'" class="group">
            <h3 v-if="group.name"><bdi>{{ group.name }}</bdi> <span class="num">{{ formatNumber(group.rows.length, { locale }) }}</span></h3>
            <ul>
              <li v-for="row in group.rows" :key="row.id">
                <input v-if="mayDecide && row.state === 'proposed'" type="checkbox" class="tick" :aria-label="`${word('choose')}: ${nameOf(row)}`" :checked="chosen.includes(row.id)" @change="tick(row.id, $event.target.checked)" />
                <VisitMark v-else :look="lookOf(row)" />
                <span class="one"><RouterLink :to="opened.at(row.id)"><bdi>{{ nameOf(row) }}</bdi></RouterLink><StatusChip v-if="isSaid(stateOf(row))" :tone="stateOf(row).tone" :label="stateOf(row).state" /><small>{{ isolateFigures(place(row)) }}</small><small v-if="looked(row)" class="one__look">{{ isolateFigures(looked(row)) }}</small><small v-if="ours(row) && ours(row) !== usualOurs">{{ ours(row) }}</small></span>
              </li>
            </ul>
          </section>
        </div>
        <ListNotes v-if="usual.length > 0" :notes="usual" />
      </template>
      <TablePager v-if="list.meta.value?.last_page > 1" :meta="list.meta.value" :per-page-options="[list.meta.value.per_page]" @page="list.set({ page: $event })" />
    </ResourceState>
    <p v-if="board.length === 0 && !isComing" class="more">{{ word('noPassword') }}</p>
  </div>
</template>

<style scoped>
.list { display: grid; gap: var(--space-3); min-width: 0; }
.read { display: flex; flex-wrap: wrap; align-items: baseline; gap: 0 var(--space-3); margin: 0 0 var(--space-4); font-size: var(--type-3); font-weight: var(--weight-word); line-height: var(--leading-head); }
.read b { font-size: var(--type-7); font-weight: var(--weight-lead); line-height: var(--leading-tight); }
.ground { display: grid; gap: var(--space-5); padding: var(--space-5); border-radius: var(--corner-tile); background: var(--tile); }
.group + .group { padding-block-start: var(--space-4); border-block-start: 1px solid var(--line); }
.group h3 { margin: 0 0 var(--space-3); font-size: var(--type-2); font-weight: var(--weight-name); }
.group h3 span { color: var(--text-3); font-weight: var(--weight-text); }
.group ul { display: grid; grid-template-columns: repeat(auto-fill, minmax(min(100%, 19rem), 1fr)); gap: var(--space-4) var(--space-5); margin: 0; padding: 0; list-style: none; }
.group li { display: grid; grid-template-columns: 22px minmax(0, 1fr); gap: var(--space-3); }
.tick { width: 18px; height: 18px; margin: 0; accent-color: var(--bone); }
.one { min-width: 0; font-size: var(--type-1); line-height: var(--leading-head); }
.one a { margin-inline-end: var(--space-2); font-size: var(--type-2); font-weight: var(--weight-word); color: var(--text); text-decoration: none; overflow-wrap: anywhere; }
.one a:hover { text-decoration: underline; }
.one small { display: block; font-size: var(--type-1); color: var(--text-3); }
.one .one__look { color: var(--text-2); }
.also { display: grid; gap: var(--space-2); margin: 0; padding: 0; list-style: none; font-size: var(--type-2); line-height: var(--leading-head); }
.also a { font-weight: var(--weight-name); color: inherit; text-decoration: none; overflow-wrap: anywhere; }
.also a:hover { text-decoration: underline; }
.also small { display: block; font-size: var(--type-1); }
.more { display: block; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-3); }
.whose { display: grid; gap: var(--space-3); margin: 0; padding: 0; list-style: none; font-size: var(--type-1); line-height: var(--leading-head); }
.whose li { display: grid; grid-template-columns: 2.5rem minmax(0, 1fr); align-items: center; gap: var(--space-2); }
.whose b { font-size: var(--type-4); font-weight: var(--weight-lead); }
.whose i { display: block; block-size: 10px; margin-block-start: var(--space-1); border-radius: var(--corner-mark); background: var(--teal-hue); }
.whose .is-ownWord i { background: repeating-linear-gradient(135deg, var(--teal-hue) 0 2px, transparent 2px 6px); }
.whose .is-ofReseller i { background: var(--rest-lit); }
</style>
