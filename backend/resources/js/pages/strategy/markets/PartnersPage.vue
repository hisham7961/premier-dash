<script setup>
/*
 * Who could supply, make, distribute or sell with the company, as far as the public or somebody of the company told: each on the thread of the
 * country it works in, at the place it could take. The first that is only suggested waits beside it for a word. Nobody is written to from here.
 */
import { computed } from 'vue';
import { useRouter } from 'vue-router';
import CenterRegion from '../../../components/strategy/CenterRegion.vue';
import DataTable from '../../../components/DataTable.vue';
import DecisionBar from '../../../components/strategy/DecisionBar.vue';
import FilterBar from '../../../components/legal/FilterBar.vue';
import FoldedPart from '../../../components/legal/FoldedPart.vue';
import Gripping from '../../../components/layout/Gripping.vue';
import LegalDialog from '../../../components/legal/LegalDialog.vue';
import ListNotes from '../../../components/legal/ListNotes.vue';
import NothingYet from '../../../components/legal/NothingYet.vue';
import OpenableLink from '../../../components/legal/OpenableLink.vue';
import OpenableName from '../../../components/OpenableName.vue';
import PartnerThreads from '../../../components/strategy/markets/PartnerThreads.vue';
import ResourceState from '../../../components/ResourceState.vue';
import RowList from '../../../components/legal/RowList.vue';
import SaidLines from '../../../components/strategy/SaidLines.vue';
import ScoreBar from '../../../components/strategy/ScoreBar.vue';
import SearchField from '../../../components/legal/SearchField.vue';
import StatusChip from '../../../components/StatusChip.vue';
import StrategyPage from '../../../components/strategy/StrategyPage.vue';
import TablePager from '../../../components/TablePager.vue';
import Tile from '../../../components/layout/Tile.vue';
import UiButton from '../../../components/UiButton.vue';
import UiField from '../../../components/UiField.vue';
import UiSelect from '../../../components/UiSelect.vue';
import { countryOptions } from '../../../lib/countries.js';
import { decisionBody, decisionsOn, inShort, isStillMeant, rolesOf } from '../../../lib/strategy/partners.js';
import { formatList, formatNumber } from '../../../lib/format.js';
import { inLocale, runs } from '../../../lib/bilingual.js';
import { isolateFigures } from '../../../components/figureText.js';
import { labelOf, pagerOf, STATE_TONES } from '../../../lib/strategy/markets.js';
import { onSignal } from '../../../lib/signal.js';
import { pointsOf, sentencesOf, shareOf } from '../../../lib/strategy/words.js';
import { useAuthStore } from '../../../stores/auth.js';
import { useDialog } from '../../../composables/useDialog.js';
import { useI18n } from '../../../i18n/index.js';
import { useMarketChoices, useMarketForms } from '../../../composables/useMarketForms.js';
import { useStrategyApi } from '../../../composables/useStrategyView.js';
import { useStrategyList } from '../../../composables/useStrategyList.js';
import { useUsualState } from '../../../composables/useUsualState.js';

const { t, locale } = useI18n();
const auth = useAuthStore();
const router = useRouter();
const center = useStrategyApi();
const choices = useMarketChoices();
const forms = useMarketForms(choices);
const count = (value) => formatNumber(value, { locale: locale.value });
const word = (key, values) => t(`strategy.markets.partners.${key}`, values);
const mayJudge = computed(() => auth.can('strategy.evaluate_sources'));

// `works_in` is the country in the address: the frame has a filter of its own by the name of `country`.
const list = useStrategyList((ask, { works_in: country, ...params }) => ask('/partners', { ...params, ...(country ? { country } : {}) }), ['words', 'role', 'state', 'works_in']);
const { resource, meta, rows, filters, set, clear, isNarrowed } = list;
const dialog = useDialog((made) => (made?.data?.id ? router.push(`/strategy/partners/${made.data.id}`) : resource.load()));
const link = (one) => `/strategy/partners/${one.id}`;
const nameOf = (one) => inLocale(one, 'name', locale.value);
const why = (one) => sentencesOf(rolesOf(one).flatMap((role) => role.why ?? []), locale.value);
const any = computed(() => ({ value: '', label: t('strategy.markets.any') }));
const pager = computed(() => pagerOf(meta.value, 25));

const meant = computed(() => rows.value.filter(isStillMeant));
const suggested = computed(() => rows.value.filter(({ state }) => state.value === 'suggested'));
const first = computed(() => suggested.value[0] ?? null);
/** So many wait beside the first before the rest of them are a list of their own. */
const MOST = 3;
const others = computed(() => suggested.value.slice(1).map((one) => ({ key: one.id, one, name: nameOf(one), to: link(one), about: [inShort(one, locale.value), ...why(one).slice(0, 1)] })));
const keepsOrNot = (one) => decisionsOn(one, { t, locale: locale.value }).filter(({ key }) => key !== 'exclude').map((act) => ({ ...act, main: false }));
/** Asked for by their state they are the list. Otherwise they are folded beneath it. */
const aside = computed(() => (filters.value.state ? [] : rows.value.filter((one) => !isStillMeant(one)).map((one) => ({ key: one.id, name: nameOf(one), to: link(one), quote: one.decided_because, about: [inShort(one, locale.value)], state: labelOf(one.state, locale.value), tone: STATE_TONES[one.state.value] }))));

const columns = computed(() => [
    { key: 'name', label: t('strategy.markets.form.partnerName'), primary: true, prose: true }, { key: 'fit', label: word('fit') }, { key: 'state', label: t('strategy.markets.entries.state') },
]);
const listed = computed(() => (filters.value.state ? rows.value : meant.value).map((row) => ({ ...row, because: why(row)[0] ?? null, stands: { state: labelOf(row.state, locale.value), tone: STATE_TONES[row.state.value] } })));
const { isSaid, usual } = useUsualState(() => listed.value.map(({ stands }) => stands));
const notes = computed(() => [word('bar', { parts: formatList(['place', 'range', 'settled'].map((part) => t(`strategy.markets.partner.parts.${part}`)), locale.value) }), ...usual.value]);

const decide = (one) => (key, body) => center.post(`/partners/${one.id}/decision`, decisionBody(key, body));
const add = () => dialog.ask(forms.namePartner((body) => center.post('/partners', body)), 'add');
</script>

<template>
  <StrategyPage :title="t('strategy.markets.pages.partners')" :subtitle="word('subtitle')">
    <template #ways>
      <OpenableLink class="way" to="/strategy/research">{{ word('toResearch') }}</OpenableLink>
    </template>
    <template #actions>
      <UiButton v-if="mayJudge" variant="primary" :loading="dialog.opening.value === 'add'" :disabled="choices.resource.data.value === null" @click="add">{{ word('name') }}</UiButton>
    </template>
    <FilterBar>
      <SearchField id="partners-words" :label="word('search')" :model-value="filters.words" @update:model-value="set({ words: $event })" />
      <UiField :label="t('strategy.markets.form.role')" for-id="partners-role"><UiSelect id="partners-role" :options="[any, ...choices.options('roles')]" :model-value="filters.role" @update:model-value="set({ role: $event })" /></UiField>
      <UiField :label="t('strategy.markets.entries.state')" for-id="partners-state"><UiSelect id="partners-state" :options="[any, ...choices.options('partner_states')]" :model-value="filters.state" @update:model-value="set({ state: $event })" /></UiField>
      <UiField :label="t('strategy.markets.form.worksIn')" for-id="partners-country"><UiSelect id="partners-country" :options="[any, ...countryOptions(locale)]" :model-value="filters.works_in" @update:model-value="set({ works_in: $event })" /></UiField>
    </FilterBar>
    <ResourceState :resource="resource" :rows="8">
      <template v-if="rows.length > 0">
        <Gripping v-if="meant.length > 1" :form="first ? 'step' : 'plain'" :wide="8" :rows="[230, 110]">
          <template #lead="{ grips }">
            <Tile rank="lead" :title="word('threads')" :wide="12" :grips="grips"><PartnerThreads :rows="meant" :roles="choices.options('roles')" :says-none="!isNarrowed && pager === null" /></Tile>
          </template>
          <template v-if="first" #beside="{ grips }">
            <Tile v-bind="onSignal(mayJudge)" :title="word('suggested')" :period="pager ? null : count(suggested.length)" :wide="12" :grips="grips">
              <div class="first">
                <p class="first__name"><OpenableName :to="link(first)"><bdi>{{ nameOf(first) }}</bdi></OpenableName></p>
                <p>{{ inShort(first, locale) }}</p>
                <SaidLines v-if="why(first).length > 0" :said="why(first)" />
                <DecisionBar v-if="mayJudge" class="first__acts" :acts="decisionsOn(first, { t, locale })" :act="decide(first)" @done="resource.load()" />
              </div>
            </Tile>
          </template>
          <Tile v-if="others.length > 0" :title="word('alsoSuggested')" :wide="12">
            <RowList :rows="others.slice(0, MOST)" bare><template v-if="mayJudge" #acts="{ row }"><DecisionBar :acts="keepsOrNot(row.one)" :act="decide(row.one)" @done="resource.load()" /></template></RowList>
            <template v-if="others.length > MOST && !filters.state" #foot><UiButton size="sm" variant="ghost" @click="set({ state: 'suggested' })">{{ pager ? t('strategy.markets.showAll') : word('allSuggested', { n: count(suggested.length) }) }}</UiButton></template>
          </Tile>
        </Gripping>
        <CenterRegion v-if="listed.length > 0" :title="word('title')" :subtitle="word('note')">
          <DataTable :columns="columns" :rows="listed" :row-to="link">
            <template #cell-name="{ row }">
              <span class="party">
                <OpenableName :to="link(row)"><bdi>{{ nameOf(row) }}</bdi></OpenableName>
                <small>{{ inShort(row, locale) }}<template v-if="row.is_a_competitor_too"> · <b>{{ word('competitorToo') }}</b></template></small>
                <small v-if="row.because" class="party__why"><bdi :dir="runs(row.because, locale)">{{ isolateFigures(row.because) }}</bdi></small>
              </span>
            </template>
            <template #cell-fit="{ row }">
              <span class="fit">
                <b v-if="pointsOf(row.fit?.value, locale)">{{ isolateFigures(t('strategy.parts.score.of', { value: pointsOf(row.fit.value, locale) })) }}</b>
                <span v-if="!pointsOf(row.fit?.value, locale) || shareOf(row.fit?.coverage, locale)">{{ isolateFigures(row.fit ? word('knownOf', { share: shareOf(row.fit.coverage, locale) }) : t('strategy.markets.ranking.noScore')) }}</span>
                <ScoreBar :parts="row.fit?.parts ?? []" hue="teal" small />
              </span>
            </template>
            <template #cell-state="{ row }"><StatusChip v-if="isSaid(row.stands)" :tone="row.stands.tone" :label="row.stands.state" /><span v-else class="sr-only">{{ row.stands.state }}</span></template>
          </DataTable>
          <ListNotes :notes="notes" />
        </CenterRegion>
        <div v-if="aside.length > 0 || pager" class="after">
          <FoldedPart v-if="aside.length > 0" :label="word('aside', { n: count(aside.length) })"><RowList :rows="aside" /></FoldedPart>
          <TablePager v-if="pager" :meta="pager" :per-page-options="[25]" @page="set({ page: $event })" />
        </div>
      </template>
      <NothingYet v-else :text="isNarrowed ? t('strategy.parts.region.narrowed') : word('none')">
        <UiButton v-if="isNarrowed" size="sm" @click="clear()">{{ t('strategy.markets.showAll') }}</UiButton>
        <OpenableLink v-else class="way" to="/strategy/research">{{ word('toResearch') }}</OpenableLink>
      </NothingYet>
    </ResourceState>
    <LegalDialog :dialog="dialog" />
  </StrategyPage>
</template>

<style scoped>
.way { display: inline-flex; align-items: center; min-height: 40px; font-size: var(--type-1); font-weight: 500; color: var(--text); }
.party { display: grid; justify-items: start; gap: var(--space-1); min-width: 0; font-size: var(--type-3); font-weight: var(--weight-name); overflow-wrap: anywhere; }
.party small { font-size: var(--type-1); font-weight: 400; line-height: var(--leading-body); color: var(--text-2); }
.party b { font-weight: var(--weight-name); color: var(--warning-text); }
.party .party__why { max-width: 60ch; color: var(--text-3); }
.fit { display: grid; justify-items: start; gap: var(--space-2); min-width: 0; font-size: var(--type-1); color: var(--text-3); }
.fit b { font-size: var(--type-3); font-weight: var(--weight-figure); color: var(--text); }
.first { display: grid; justify-items: start; gap: var(--space-2); }
.first p { margin: 0; font-size: var(--type-1); line-height: var(--leading-body); }
.first .first__name { font-size: var(--type-4); font-weight: var(--weight-lead); line-height: var(--leading-head); overflow-wrap: anywhere; }
.first__acts { margin-block-start: var(--space-3); }
.after { display: grid; grid-template-columns: minmax(0, 1fr); gap: var(--space-2); padding-inline: var(--space-5); }
</style>
