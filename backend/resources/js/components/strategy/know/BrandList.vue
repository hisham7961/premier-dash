<script setup>
/* The brands of the company and what it is to each, where somebody said so. The field is the register: what is searched for and chosen is what is drawn. */
import { computed, useId } from 'vue';
import BrandField from './BrandField.vue';
import DecideChosen from './DecideChosen.vue';
import FilterBar from '../../legal/FilterBar.vue';
import Gripping from '../../layout/Gripping.vue';
import ListNotes from '../../legal/ListNotes.vue';
import NeedsYou from '../../layout/NeedsYou.vue';
import NothingHere from '../NothingHere.vue';
import ResourceState from '../../ResourceState.vue';
import SearchField from '../../legal/SearchField.vue';
import TablePager from '../../TablePager.vue';
import Tile from '../../layout/Tile.vue';
import UiField from '../../UiField.vue';
import UiSelect from '../../UiSelect.vue';
import { countryName } from '../../../lib/countries.js';
import { formatFacts, formatList } from '../../../lib/format.js';
import OpenableLink from '../../legal/OpenableLink.vue';
import { inLocale } from '../../../lib/bilingual.js';
import { isolateFigures } from '../../figureText.js';
import { useChosen, useDecisions } from '../../../composables/useDecisions.js';
import { useI18n } from '../../../i18n/index.js';
import { useKnow } from '../../../composables/useKnow.js';
import { useStrategyList } from '../../../composables/useStrategyList.js';
import { useUsualState } from '../../../composables/useUsualState.js';

/** Whether what narrows the list stands over it. Where it is narrowed already it always does. */
defineProps({ narrows: { type: Boolean, default: true } });
const { t, tn, locale } = useI18n();
const know = useKnow();
const ids = useId();
const list = useStrategyList((ask, params) => ask('/brands', params), ['state', 'q'], { opens: { state: 'all' } });
const { busy, refusals, decide } = useDecisions(() => list.resource.load());
const isNarrowed = computed(() => Object.entries(list.filters.value).some(([key, value]) => value && !(key === 'state' && value === 'all')));
const word = (key, more) => t(`strategy.know.brands.${key}`, more);

const states = computed(() => [{ value: '', label: word('alive') }, ...know.optionsOf('states'), { value: 'all', label: word('all') }]);
const { chosen, isAll, all, tick } = useChosen(() => list.rows.value, (one) => one.state === 'proposed');
const mayDecide = computed(() => know.may.value.profile && list.rows.value.some((one) => one.state === 'proposed'));
const TONES = { proposed: 'warning', confirmed: 'positive' };
/** Most are confirmed: that is said once under the table, and only another state stands beside the name. */
const { isSaid, usual } = useUsualState(() => list.rows.value.map((one) => ({ state: know.nameOf('states', one.state), tone: TONES[one.state] ?? 'neutral' })));
const stateOf = (row) => ({ state: know.nameOf('states', row.state), tone: TONES[row.state] ?? 'neutral' });
const isUnproven = (row) => row.roles.some((one) => !one.is_proven);

const nameOf = (one) => inLocale(one, 'name', locale.value);
const placeOf = (country) => (country ? countryName(country, locale.value) : word('everywhere'));
/** What the company is to it, each role once with every country it holds for. */
const roleOf = (one) => formatFacts([...new Set(one.roles.map(({ role }) => role))].map((role) => `${know.nameOf('roles', role)} (${formatList([...new Set(one.roles.filter((held) => held.role === role).map(({ country }) => placeOf(country)))], locale.value)})`), locale.value) || word('noRole');
const field = computed(() => list.rows.value.map((one) => ({
    id: one.id, name: nameOf(one), to: `/strategy/brands/${one.id}`, role: one.role, roleName: roleOf(one), offers: one.offers, isUnproven: isUnproven(one),
    says: `${tn('strategy.know.brands.offersOf', one.offers)}. ${tn('strategy.know.brands.assetsOf', one.assets)}`, state: isSaid(stateOf(one)) ? stateOf(one) : null, isWaiting: mayDecide.value && one.state === 'proposed',
})));
/** Of a list that is narrowed or has more pages it is not known that a document proves every role. */
const isPart = computed(() => isNarrowed.value || (list.meta.value?.total ?? 0) > list.rows.value.length);
/** What is not settled about them: a role nobody said, and then a role no document proves. */
const open = computed(() => {
    const [unsaid, unproven] = [list.rows.value.filter(({ roles: some }) => some.length === 0), list.rows.value.filter(isUnproven)];
    const asOne = (key, some, kind) => (some.length === 0 ? null : { key, kind, figure: { metric: { state: 'ok', value: some.length }, kind: 'count' }, title: isolateFigures(formatList(some.slice(0, 3).map(nameOf), locale.value)), to: `/strategy/brands/${some[0].id}` });

    return [asOne('unsaid', unsaid, word('roleUnsaid')), asOne('unproven', unproven, word('unproven'))].filter(Boolean);
});
/** Country by country, the whole world last. */
const countries = computed(() => {
    const held = new Map();
    list.rows.value.forEach((one) => one.roles.forEach(({ country }) => held.set(country, [...(held.get(country) ?? []), one])));

    return [...held].sort(([one, some], [other, others]) => (one === null) - (other === null) || others.length - some.length).map(([country, some]) => ({ key: country ?? 'all', name: placeOf(country), brands: [...new Set(some)].map((one) => ({ id: one.id, name: nameOf(one) })) }));
});

defineExpose({ reload: () => list.resource.load() });
</script>

<template>
  <div class="list">
    <FilterBar v-if="narrows || isNarrowed">
      <SearchField :id="`${ids}-q`" :label="word('search')" :model-value="list.filters.value.q" @update:model-value="list.set({ q: $event })" />
      <UiField :label="word('state')" :for-id="`${ids}-state`"><UiSelect :id="`${ids}-state`" :options="states" :model-value="list.filters.value.state" @update:model-value="list.set({ state: $event })" /></UiField>
    </FilterBar>
    <ResourceState :resource="list.resource">
      <NothingHere v-if="list.rows.value.length === 0" :list="list" :none="word('none')" :none-so="word('noneSo')" :opens-with="word('alive')" />
      <Gripping v-else form="step" :rows="[196, 170]" :wide="8">
          <template #lead="{ grips }"><Tile rank="lead" :title="word('field')" :wide="12" :grips="grips"><BrandField :brands="field" :label="word('field')" :unproven="word('unproven')">
            <template #tick="{ brand }"><input type="checkbox" class="tick" :aria-label="`${word('choose')}: ${brand.name}`" :checked="chosen.includes(brand.id)" @change="tick(brand.id, $event.target.checked)" /></template>
          </BrandField><template v-if="usual.length > 0" #foot><ListNotes :notes="usual" /></template></Tile></template>
          <template v-if="!mayDecide" #beside="{ grips }"><NeedsYou :title="word('open')" :items="open.slice(0, 1)" :nothing="isPart ? t('strategy.presence.notAmongThese') : word('allProven')" :grips="grips">
            <template v-if="open.length > 1" #first><p class="also"><b>{{ open[1].kind }}</b><OpenableLink :to="open[1].to">{{ open[1].title }}</OpenableLink></p></template>
          </NeedsYou></template>
          <template v-else #beside><DecideChosen :is-part="list.meta.value?.last_page > 1" :count="chosen.length" :waiting="list.rows.value.filter((one) => one.state === 'proposed').length" :is-all="isAll" :busy="busy" :refusals="refusals" @all="all" @confirm="decide('/brands', chosen, 'confirm', { is_public: $event })" @refuse="decide('/brands', chosen, 'refuse')" /></template>
          <Tile :title="word('where')" :wide="12"><ul class="where"><li v-for="one in countries" :key="one.key"><b>{{ one.name }}</b><span><RouterLink v-for="brand in one.brands" :key="brand.id" :to="`/strategy/brands/${brand.id}`"><bdi>{{ brand.name }}</bdi></RouterLink></span></li></ul></Tile>
        </Gripping>
      <TablePager v-if="list.meta.value?.last_page > 1" :meta="list.meta.value" :per-page-options="[list.meta.value.per_page]" @page="list.set({ page: $event })" />
    </ResourceState>
  </div>
</template>

<style scoped>
.list { display: grid; gap: var(--space-3); min-width: 0; }
.tick { width: 18px; height: 18px; accent-color: var(--bone); }
.also { display: grid; gap: var(--space-1); margin: 0; padding-block-start: var(--space-3); border-block-start: 1px solid currentColor; font-size: var(--type-1); line-height: var(--leading-head); }
.also b { font-size: var(--type-2); font-weight: var(--weight-name); }
.where { display: grid; gap: var(--space-3); margin: 0; padding: 0; list-style: none; font-size: var(--type-1); line-height: var(--leading-head); }
.where li { display: grid; grid-template-columns: minmax(0, 7rem) minmax(0, 1fr); gap: var(--space-3); }
.where b { font-size: var(--type-2); font-weight: var(--weight-name); }
.where span { display: grid; gap: var(--space-1); min-width: 0; }
.where a { min-block-size: 28px; overflow-wrap: anywhere; color: var(--text-2); text-decoration: none; }
.where a:hover { text-decoration: underline; }
</style>
