<script setup>
/*
 * The markets a company looks at, by the region they belong to: first what the center suggests and why, then
 * those that are followed, and at the end those somebody set aside. What is not known of one is told as a gap.
 */
import { computed } from 'vue';
import CenterRegion from '../../../components/strategy/CenterRegion.vue';
import DataTable from '../../../components/DataTable.vue';
import FilterBar from '../../../components/legal/FilterBar.vue';
import FirstFew from '../../../components/FirstFew.vue';
import FoldedPart from '../../../components/legal/FoldedPart.vue';
import LegalDialog from '../../../components/legal/LegalDialog.vue';
import NothingYet from '../../../components/legal/NothingYet.vue';
import OpenableLink from '../../../components/legal/OpenableLink.vue';
import OpenableName from '../../../components/OpenableName.vue';
import RefusalNote from '../../../components/legal/RefusalNote.vue';
import RowList from '../../../components/legal/RowList.vue';
import SearchField from '../../../components/legal/SearchField.vue';
import StrategyPage from '../../../components/strategy/StrategyPage.vue';
import TablePager from '../../../components/TablePager.vue';
import UiButton from '../../../components/UiButton.vue';
import UiField from '../../../components/UiField.vue';
import UiSelect from '../../../components/UiSelect.vue';
import { asWritten, inLocale } from '../../../lib/bilingual.js';
import { formatFacts, formatList, formatNumber } from '../../../lib/format.js';
import { isolateFigures } from '../../../components/figureText.js';
import { labelOf, pagerOf } from '../../../lib/strategy/markets.js';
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

/** Followed ones under their region; a segment and an online market belong to none. */
const groups = computed(() => {
    const all = new Map();
    for (const one of rows.value.filter(({ state }) => state.value === 'followed')) {
        const region = one.place?.region;
        const key = region?.code ?? (one.place ? 'none' : 'apart');
        if (!all.has(key)) all.set(key, { key, name: region ? inLocale(region, 'name', locale.value) : word(one.place ? 'noRegion' : 'apart'), rows: [] });
        all.get(key).rows.push(one);
    }

    return [...all.values()].sort((one, other) => (one.key === 'apart') - (other.key === 'apart') || (one.key === 'none') - (other.key === 'none'));
});
const columns = computed(() => [
    { key: 'name', label: t('strategy.markets.ranking.market'), primary: true, prose: true }, { key: 'relation', label: t('strategy.markets.ranking.relation'), prose: true },
    { key: 'facts', label: word('facts'), numeric: true }, { key: 'gaps', label: t('strategy.markets.pages.gaps'), numeric: true },
]);
const about = (one) => formatFacts([labelOf(one.kind, locale.value), one.parent ? word('within', { name: asWritten(nameOf(one.parent)) }) : null, one.buyers ? labelOf(one.buyers, locale.value) : null, one.is_left_out_by_the_profile ? word('leftOut') : one.left_out.length > 0 ? word('leftOutIn', { places: formatList(one.left_out.map(nameOf), locale.value) }) : null], locale.value);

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
    <template #actions>
      <OpenableLink class="way" to="/strategy/expansion">{{ word('compare') }}</OpenableLink>
      <UiButton v-if="mayFollow" variant="primary" :loading="dialog.opening.value === 'add'" :disabled="choices.resource.data.value === null" @click="add">{{ word('add') }}</UiButton>
    </template>
    <FilterBar :hidden="narrowed">
      <SearchField id="markets-words" :label="word('search')" :model-value="filters.words" @update:model-value="set({ words: $event })" />
      <UiField :label="t('strategy.markets.ranking.relation')" for-id="markets-relation"><UiSelect id="markets-relation" :options="[any, ...choices.options('relations')]" :model-value="filters.relation" @update:model-value="set({ relation: $event })" /></UiField>
      <UiField :label="t('strategy.markets.entries.state')" for-id="markets-state"><UiSelect id="markets-state" :options="[any, ...choices.options('states')]" :model-value="filters.state" @update:model-value="set({ state: $event })" /></UiField>
      <template #more><UiField v-for="one in more" :key="one.name" :label="one.label" :for-id="`markets-${one.name}`"><UiSelect :id="`markets-${one.name}`" :options="one.options" :model-value="filters[one.name]" @update:model-value="set({ [one.name]: $event })" /></UiField></template>
    </FilterBar>
    <RefusalNote :reasons="refusals" />

    <CenterRegion v-if="suggested.length > 0" :title="word('suggested')" :subtitle="word('suggestedNote')">
      <FirstFew v-slot="{ rows: few }" :rows="suggested" :most="5">
        <RowList :rows="few">
          <template v-if="mayFollow" #acts="{ row }">
            <UiButton size="sm" :disabled="busy" :aria-label="`${t('strategy.markets.market.follow')}: ${row.name}`" @click="follow(row.one)">{{ t('strategy.markets.market.follow') }}</UiButton>
            <UiButton size="sm" variant="ghost" :disabled="busy" :aria-label="`${t('strategy.markets.market.setAside')}: ${row.name}`" @click="leave(row.one)">{{ t('strategy.markets.market.setAside') }}</UiButton>
          </template>
        </RowList>
      </FirstFew>
    </CenterRegion>

    <CenterRegion :title="word('followed')" :subtitle="meta?.official_is_off_because ? word('officialOff') : null" :resource="resource" :withheld="(answer) => answer.meta.withheld">
      <div v-if="groups.length > 0" class="regions">
        <section v-for="group in groups" :key="group.key">
          <h3><bdi>{{ group.name }}</bdi></h3><p class="regions__held">{{ isolateFigures(tn('strategy.markets.list.count', group.rows.length)) }}</p>
          <DataTable :columns="columns" :rows="group.rows" :row-to="link">
            <template #cell-name="{ row }"><span class="market"><OpenableName :to="link(row)"><bdi>{{ nameOf(row) }}</bdi></OpenableName><small>{{ isolateFigures(about(row)) }}</small></span></template>
            <template #cell-relation="{ row }">{{ labelOf(row.relation, locale) }}</template>
            <template #cell-facts="{ row }"><span v-if="row.facts > 0" class="num">{{ count(row.facts) }}</span><span v-else class="none">{{ word('noFacts') }}</span></template>
            <template #cell-gaps="{ row }"><span class="num">{{ count(row.gaps) }}</span></template>
          </DataTable>
        </section>
      </div>
      <NothingYet v-else :text="isNarrowed ? t('strategy.parts.region.narrowed') : word('none')"><UiButton v-if="isNarrowed" size="sm" @click="clear()">{{ t('strategy.markets.showAll') }}</UiButton></NothingYet>
      <FoldedPart v-if="setAside.length > 0" :label="tn('strategy.markets.list.setAside', setAside.length)"><RowList :rows="setAside" /></FoldedPart>
      <FoldedPart v-if="gone.length > 0" :label="tn('strategy.markets.list.gone', gone.length)"><RowList :rows="gone" /></FoldedPart>
      <TablePager v-if="pager" :meta="pager" :per-page-options="[50]" @page="set({ page: $event })" />
    </CenterRegion>
    <LegalDialog :dialog="dialog" />
  </StrategyPage>
</template>

<style scoped>
.way { display: inline-flex; align-items: center; min-height: 40px; font-size: var(--type-1); font-weight: 500; color: var(--text); }
.regions { display: grid; grid-template-columns: minmax(0, 1fr); gap: var(--space-4); }
.regions h3 { margin: 0; font-size: var(--type-2); font-weight: 500; }
.regions .regions__held { margin: 0 0 var(--space-2); font-size: var(--type-1); font-weight: 400; color: var(--text-3); }
.market { display: grid; justify-items: start; gap: var(--space-1); min-width: 0; font-weight: 500; overflow-wrap: anywhere; }
.market small { font-size: var(--type-1); font-weight: 400; line-height: var(--leading-body); color: var(--text-3); }
.none { color: var(--text-3); }
</style>
