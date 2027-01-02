<script setup>
/*
 * The markets a company looks at. Those it follows are lanes, by how it stands to them, with a mark for each thing known of one and each gap
 * found in it; beside them, on the signal, the first the center suggests, with why and the answer it wants. Those set aside are folded.
 */
import { computed } from 'vue';
import CenterRegion from '../../../components/strategy/CenterRegion.vue';
import FilterBar from '../../../components/legal/FilterBar.vue';
import FoldedPart from '../../../components/legal/FoldedPart.vue';
import Gripping from '../../../components/layout/Gripping.vue';
import LegalDialog from '../../../components/legal/LegalDialog.vue';
import MarketLanes from '../../../components/strategy/markets/MarketLanes.vue';
import NothingYet from '../../../components/legal/NothingYet.vue';
import OpenableLink from '../../../components/legal/OpenableLink.vue';
import RefusalNote from '../../../components/legal/RefusalNote.vue';
import ResourceState from '../../../components/ResourceState.vue';
import RowList from '../../../components/legal/RowList.vue';
import SearchField from '../../../components/legal/SearchField.vue';
import StrategyPage from '../../../components/strategy/StrategyPage.vue';
import TablePager from '../../../components/TablePager.vue';
import Tile from '../../../components/layout/Tile.vue';
import UiButton from '../../../components/UiButton.vue';
import UiField from '../../../components/UiField.vue';
import UiSelect from '../../../components/UiSelect.vue';
import { asWritten, inLocale } from '../../../lib/bilingual.js';
import { formatFacts, formatList, formatNumber } from '../../../lib/format.js';
import { isolateFigures } from '../../../components/figureText.js';
import { labelOf, pagerOf } from '../../../lib/strategy/markets.js';
import { onSignal } from '../../../lib/signal.js';
import { sentencesOf } from '../../../lib/strategy/words.js';
import { useAct } from '../../../composables/useAct.js';
import { useAuthStore } from '../../../stores/auth.js';
import { useDialog } from '../../../composables/useDialog.js';
import { useI18n } from '../../../i18n/index.js';
import { useMarketChoices, useMarketForms } from '../../../composables/useMarketForms.js';
import { useRouter } from 'vue-router';
import { useStrategyApi } from '../../../composables/useStrategyView.js';
import { useStrategyList } from '../../../composables/useStrategyList.js';

const { t, tn, locale } = useI18n();
const auth = useAuthStore();
const router = useRouter();
const center = useStrategyApi();
const choices = useMarketChoices();
const forms = useMarketForms(choices);
const { busy, refusals, run } = useAct();
const word = (key, values) => t(`strategy.markets.list.${key}`, values);
const count = (value) => formatNumber(value, { locale: locale.value });
const mayFollow = computed(() => auth.can('strategy.manage_watchlists'));

const list = useStrategyList((ask, params) => ask('/markets', params), ['words', 'state', 'relation', 'kind', 'region', 'buyers', 'model', 'offer']);
const { resource, meta, rows, filters, set, clear, isNarrowed } = list;
const dialog = useDialog((made) => (made?.data?.id ? router.push(`/strategy/markets/${made.data.id}`) : resource.load()));

const nameOf = (one) => inLocale(one, 'name', locale.value);
const link = (one) => `/strategy/markets/${one.id}`;
const suggested = computed(() => rows.value.filter(({ state }) => state.value === 'suggested').map((one) => ({
    key: one.id, one, name: nameOf(one), to: link(one), about: [formatFacts([labelOf(one.kind, locale.value), labelOf(one.relation, locale.value)], locale.value), ...sentencesOf(one.because, locale.value).slice(0, 3)],
})));
const setAside = computed(() => rows.value.filter(({ state }) => state.value === 'set_aside').map((one) => ({ key: one.id, one, name: nameOf(one), to: link(one), quote: one.decided_because, about: [labelOf(one.kind, locale.value)] })));

/** Suggested once, and nothing speaks for them any more. */
const gone = computed(() => rows.value.filter(({ state }) => state.value === 'gone').map((one) => ({ key: one.id, one, name: nameOf(one), to: link(one), about: [labelOf(one.kind, locale.value), ...sentencesOf(one.because, locale.value)] })));

const about = (one) => formatFacts([one.kind.value === 'country' ? null : labelOf(one.kind, locale.value), one.place?.region ? inLocale(one.place.region, 'name', locale.value) : null, one.parent ? word('within', { name: asWritten(nameOf(one.parent)) }) : null, one.buyers ? labelOf(one.buyers, locale.value) : null, one.is_left_out_by_the_profile ? word('leftOut') : one.left_out.length > 0 ? word('leftOutIn', { places: formatList(one.left_out.map(nameOf), locale.value) }) : null], locale.value);
const says = (one) => formatFacts([one.facts > 0 ? tn('strategy.markets.list.known', one.facts) : word('noFacts'), one.gaps > 0 ? tn('strategy.markets.market.gaps', one.gaps) : null], locale.value);
const followed = computed(() => rows.value.filter(({ state }) => state.value === 'followed'));
/** By how the company stands to them, where it sells first; of each kind the best known first. */
const groups = computed(() => [...new Map(followed.value.map(({ relation }) => [relation.value, relation])).values()]
    .sort((one, other) => (other.value === 'present') - (one.value === 'present'))
    .map((relation) => ({ key: relation.value, name: labelOf(relation, locale.value), rows: followed.value.filter((one) => one.relation.value === relation.value).sort((one, other) => other.facts - one.facts || other.gaps - one.gaps).map((one) => ({ id: one.id, to: link(one), name: nameOf(one), about: about(one), facts: one.facts, gaps: one.gaps, says: says(one) })) })));
const first = computed(() => suggested.value[0] ?? null);

const any = computed(() => ({ value: '', label: t('strategy.markets.any') }));
/** The regions of what is shown, and the one chosen, whose name left with the others. */
const regions = computed(() => [...new Map(rows.value.map(({ place }) => place?.region).filter(Boolean).map((one) => [one.code, { value: one.code, label: inLocale(one, 'name', locale.value) }])).values()]);
const narrowed = computed(() => [filters.value.kind, filters.value.region, filters.value.buyers, filters.value.model, filters.value.offer].filter(Boolean).length);
const pager = computed(() => pagerOf(meta.value, 50));

const add = () => dialog.ask(forms.nameMarket((body) => center.post('/markets', body)), 'add');
const follow = async (one) => { if (await run(() => center.post(`/markets/${one.id}/decision`, { decision: 'followed' }))) await resource.load(); };
const leave = (one) => dialog.ask({ title: t('strategy.markets.market.setAsideTitle', { name: nameOf(one) }), action: t('strategy.markets.market.setAside'), said: t('strategy.markets.market.isSetAside'), after: () => resource.load(), fields: [{ key: 'because', type: 'long', label: t('strategy.parts.decision.reason'), required: true }], send: (body) => center.post(`/markets/${one.id}/decision`, { ...body, decision: 'set_aside' }) });
const filterOf = (name, label, options) => ({ name, label, options: [any.value, ...options] });
const more = computed(() => [
    filterOf('kind', t('strategy.markets.form.kind'), choices.options('kinds')), filterOf('region', word('region'), regions.value), filterOf('buyers', t('strategy.markets.form.buyers'), choices.options('buyers', ['consumers', 'businesses'])),
    filterOf('model', t('strategy.markets.form.models'), choices.options('models')), filterOf('offer', t('strategy.markets.form.offer'), choices.offers.value),
]);
</script>

<template>
  <StrategyPage :title="t('strategy.markets.pages.markets')" :subtitle="word('subtitle')">
    <template #ways>
      <OpenableLink class="way" to="/strategy/expansion">{{ word('compare') }}</OpenableLink>
    </template>
    <template #actions>
      <UiButton v-if="mayFollow" variant="primary" :loading="dialog.opening.value === 'add'" :disabled="choices.resource.data.value === null" @click="add">{{ word('add') }}</UiButton>
    </template>
    <FilterBar :hidden="narrowed">
      <SearchField id="markets-words" :label="word('search')" :model-value="filters.words" @update:model-value="set({ words: $event })" />
      <UiField :label="t('strategy.markets.ranking.relation')" for-id="markets-relation"><UiSelect id="markets-relation" :options="[any, ...choices.options('relations')]" :model-value="filters.relation" @update:model-value="set({ relation: $event })" /></UiField>
      <UiField :label="t('strategy.markets.entries.state')" for-id="markets-state"><UiSelect id="markets-state" :options="[any, ...choices.options('states')]" :model-value="filters.state" @update:model-value="set({ state: $event })" /></UiField>
      <template #more><UiField v-for="one in more" :key="one.name" :label="one.label" :for-id="`markets-${one.name}`"><UiSelect :id="`markets-${one.name}`" :options="one.options" :model-value="filters[one.name]" @update:model-value="set({ [one.name]: $event })" /></UiField></template>
    </FilterBar>
    <RefusalNote :reasons="refusals" />

    <ResourceState :resource="resource" :rows="8">
      <Gripping v-if="rows.length > 0" :form="first ? 'step' : 'plain'" :wide="8" :rows="[230, 150]">
        <template #lead="{ grips }">
          <Tile rank="lead" :title="word('followed')" :period="followed.length > 0 && !pager ? tn('strategy.markets.list.count', followed.length) : null" :wide="12" :grips="grips">
            <MarketLanes v-if="groups.length > 0" :groups="groups" />
            <p v-else class="quiet">{{ isNarrowed ? t('strategy.parts.region.narrowed') : word('none') }}</p>
            <UiButton v-if="groups.length === 0 && isNarrowed" class="quiet__all" size="sm" @click="clear()">{{ t('strategy.markets.showAll') }}</UiButton>
            <template v-if="meta?.official_is_off_because || meta?.withheld" #foot><p class="quiet">{{ [meta.official_is_off_because ? word('officialOff') : null, meta.withheld ? t('strategy.parts.region.withheld') : null].filter(Boolean).join(' ') }}</p></template>
          </Tile>
        </template>
        <template v-if="first" #beside="{ grips }">
          <Tile v-bind="onSignal(mayFollow)" :title="word('suggested')" :period="pager ? null : count(suggested.length)" :wide="12" :grips="grips">
            <div class="first">
              <p class="first__name"><OpenableLink :to="first.to"><bdi>{{ first.name }}</bdi></OpenableLink></p>
              <p v-for="line in first.about" :key="line">{{ isolateFigures(line) }}</p>
              <div v-if="mayFollow" class="first__acts">
                <UiButton variant="primary" size="sm" :disabled="busy" :aria-label="`${t('strategy.markets.market.follow')}: ${first.name}`" @click="follow(first.one)">{{ t('strategy.markets.market.follow') }}</UiButton>
                <UiButton size="sm" variant="ghost" :disabled="busy" :aria-label="`${t('strategy.markets.market.setAside')}: ${first.name}`" @click="leave(first.one)">{{ t('strategy.markets.market.setAside') }}</UiButton>
              </div>
              <p class="first__note">{{ word('suggestedNote') }}</p>
            </div>
          </Tile>
        </template>
        <Tile v-if="suggested.length > 1" :title="word('alsoSuggested')" :wide="12">
          <RowList :rows="suggested.slice(1)">
            <template v-if="mayFollow" #acts="{ row }">
              <UiButton size="sm" :disabled="busy" :aria-label="`${t('strategy.markets.market.follow')}: ${row.name}`" @click="follow(row.one)">{{ t('strategy.markets.market.follow') }}</UiButton>
              <UiButton size="sm" variant="ghost" :disabled="busy" :aria-label="`${t('strategy.markets.market.setAside')}: ${row.name}`" @click="leave(row.one)">{{ t('strategy.markets.market.setAside') }}</UiButton>
            </template>
          </RowList>
        </Tile>
      </Gripping>
      <CenterRegion v-else :title="word('followed')">
        <NothingYet :text="isNarrowed ? t('strategy.parts.region.narrowed') : word('none')"><UiButton v-if="isNarrowed" size="sm" @click="clear()">{{ t('strategy.markets.showAll') }}</UiButton></NothingYet>
        <p v-if="meta?.official_is_off_because" class="quiet">{{ word('officialOff') }}</p>
      <p v-if="meta?.withheld" class="quiet">{{ t('strategy.parts.region.withheld') }}</p>
      </CenterRegion>
      <div v-if="setAside.length + gone.length > 0 || pager" class="after">
        <FoldedPart v-if="setAside.length > 0" :label="tn('strategy.markets.list.setAside', setAside.length)"><RowList :rows="setAside" /></FoldedPart>
        <FoldedPart v-if="gone.length > 0" :label="tn('strategy.markets.list.gone', gone.length)"><RowList :rows="gone" /></FoldedPart>
        <TablePager v-if="pager" :meta="pager" :per-page-options="[50]" @page="set({ page: $event })" />
      </div>
    </ResourceState>
    <LegalDialog :dialog="dialog" />
  </StrategyPage>
</template>

<style scoped>
.way { display: inline-flex; align-items: center; min-height: 40px; font-size: var(--type-1); font-weight: 500; color: var(--text); }
.quiet { margin: 0; max-width: 46rem; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-3); }
.first { display: grid; justify-items: start; gap: var(--space-2); }
.first p { margin: 0; font-size: var(--type-1); line-height: var(--leading-body); }
.first .first__name { font-size: var(--type-4); font-weight: var(--weight-lead); line-height: var(--leading-head); overflow-wrap: anywhere; }
.first .first__note { margin-block-start: var(--space-3); }
.first__acts { display: flex; flex-wrap: wrap; gap: var(--space-2); margin-block-start: var(--space-3); }
.after { display: grid; grid-template-columns: minmax(0, 1fr); gap: var(--space-2); padding-inline: var(--space-5); }
</style>
