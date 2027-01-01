<script setup>
/*
 * What is followed outside. What moved lately leads, each as the step it took; beside it stands what nobody can open, or what waits to be taken
 * up. Then the lists by name, each with a mark for everything on it, and every change with its filters.
 */
import { computed } from 'vue';
import CenterRegion from '../../../components/strategy/CenterRegion.vue';
import ChangeRows from '../../../components/strategy/look/ChangeRows.vue';
import FigureText from '../../../components/ui/FigureText.vue';
import FilterBar from '../../../components/legal/FilterBar.vue';
import Gripping from '../../../components/layout/Gripping.vue';
import LegalDialog from '../../../components/legal/LegalDialog.vue';
import ListBoard from '../../../components/strategy/look/ListBoard.vue';
import MovedField from '../../../components/strategy/look/MovedField.vue';
import NeedsYou from '../../../components/layout/NeedsYou.vue';
import NothingHere from '../../../components/strategy/NothingHere.vue';
import NothingYet from '../../../components/legal/NothingYet.vue';
import OpenableLink from '../../../components/legal/OpenableLink.vue';
import ResourceState from '../../../components/ResourceState.vue';
import StrategyPage from '../../../components/strategy/StrategyPage.vue';
import TablePager from '../../../components/TablePager.vue';
import Tile from '../../../components/layout/Tile.vue';
import UiButton from '../../../components/UiButton.vue';
import UiField from '../../../components/UiField.vue';
import UiSelect from '../../../components/UiSelect.vue';
import UseScales from '../../../components/strategy/look/UseScales.vue';
import { formatDate, formatList, formatNumber } from '../../../lib/format.js';
import { inLocale } from '../../../lib/bilingual.js';
import { isolateFigures } from '../../../components/figureText.js';
import { moveOf, optionsFrom, standOrder } from '../../../lib/strategy/look.js';
import { said } from '../../../lib/legalDuty.js';
import { useAuthStore } from '../../../stores/auth.js';
import { useDialog } from '../../../composables/useDialog.js';
import { useI18n } from '../../../i18n/index.js';
import { useRouter } from 'vue-router';
import { useStrategyApi, useStrategyResource } from '../../../composables/useStrategyView.js';
import { useStrategyList } from '../../../composables/useStrategyList.js';
import { useWatchForms } from '../../../composables/useWatchForms.js';

const { t, tn, locale } = useI18n();
const auth = useAuthStore();
const center = useStrategyApi();
const router = useRouter();
const word = (key, values) => t(`strategy.look.watch.${key}`, values);
const count = (value) => formatNumber(value, { locale: locale.value });

const lists = useStrategyResource((ask) => ask('/watchlists'));
const meta = computed(() => lists.data.value?.meta ?? null);
const mayWatch = computed(() => auth.can('strategy.manage_watchlists'));
const { listFields, listBody } = useWatchForms(() => (mayWatch.value ? meta.value : null));
const dialog = useDialog((answer) => router.push(`/strategy/watchlists/${answer.data.id}`));
const add = () => dialog.ask(() => ({ title: word('newList'), size: 'lg', action: word('makeList'), said: word('madeList'), fields: listFields.value, send: (body) => center.post('/watchlists', listBody(body)) }));

const all = computed(() => lists.data.value?.data ?? []);
const nameOf = (one) => inLocale(one, 'name', locale.value);
const about = (one) => [said(one.about, locale.value), inLocale(one, 'about_name', locale.value) ?? one.party?.name].filter(Boolean).join(': ');
/** How much of it was read this month, of its own limit where it has one. */
const readOf = (one) => word(one.pages_a_month === null ? 'pagesUsed' : 'pagesOf', { n: count(one.pages_this_month), most: count(one.pages_a_month ?? 0), expected: count(one.pages_expected) });
/** How what is on a list stands, in the order it needs somebody. */
const standsOf = (one) => meta.value.stands.filter(({ code }) => one.stands[code] > 0).sort((some, other) => standOrder(some.code) - standOrder(other.code))
    .map((state) => ({ code: state.code, count: one.stands[state.code], name: t('strategy.look.run.each', { what: said(state, locale.value), n: count(one.stands[state.code]) }) }));
const board = computed(() => all.value.map((one) => ({
    key: one.id, to: `/strategy/watchlists/${one.id}`, name: nameOf(one), rests: one.state.code !== 'watched', stands: standsOf(one),
    lines: [
        [one.state.code === 'watched' ? null : one.paused_because ? word('pausedBecause', { because: one.paused_because }) : said(one.state, locale.value), about(one), one.owner ? word('ownedBy', { name: one.owner.name }) : null, one.changed_at ? word('lastChange', { when: formatDate(one.changed_at, locale.value) }) : null].filter(Boolean).map((line) => line.replace(/\.$/, '')).join('. '),
        one.is_the_centers ? word('suggestedSubtitle') : null,
        one.items === 0 ? word('noItems') : null,
        readOf(one),
    ].filter(Boolean),
})));
const isOn = (one) => one.state.code === 'watched';
/** What asks for somebody: first what is followed and nobody can open, then what is only suggested. */
const waiting = computed(() => ['cannot', 'held', 'suggested'].flatMap((code) => {
    const some = all.value.filter((one) => isOn(one) && one.stands[code] > 0);
    const stand = meta.value?.stands.find((one) => one.code === code);

    return some.length === 0 || !stand ? [] : [{ key: code, kind: said(stand, locale.value), figure: { metric: { state: 'ok', value: some.reduce((sum, one) => sum + one.stands[code], 0) }, kind: 'count' }, title: isolateFigures(formatList(some.slice(0, 3).map(nameOf), locale.value)), to: `/strategy/watchlists/${some[0].id}` }];
}));
const use = computed(() => {
    const some = all.value.filter(isOn);
    const [used, expected] = ['pages_this_month', 'pages_expected'].map((key) => some.reduce((sum, one) => sum + (one[key] ?? 0), 0));

    return [{ key: 'pages', name: word('usedNow'), used, expected, most: null, says: word('expectedAll', { expected: count(expected) }) }];
});

const changes = useStrategyList((ask, params) => ask('/watch-changes', { per_page: 10, ...params }), ['weight', 'watched', 'days'], { under: 'changes', opens: { days: 365 } });
/** What moved in the last year, whatever the list under it is narrowed to. */
const lately = useStrategyResource((ask) => ask('/watch-changes', { per_page: 50, days: 365 }));
/** The latest at each followed thing, so that one restless page does not fill the drawing. */
const moves = computed(() => [...new Map([...(lately.data.value?.data ?? [])].reverse().map((one) => [one.item_id, one])).values()].reverse().slice(0, 4).map((one) => moveOf(one, locale.value)));
const any = computed(() => ({ value: '', label: t('strategy.look.any') }));
const weights = computed(() => [any.value, ...optionsFrom(changes.meta.value?.weights, locale.value)]);
const kinds = computed(() => [any.value, ...optionsFrom(meta.value?.kinds, locale.value)]);
const days = computed(() => [7, 30, 90, 365].map((n) => ({ value: n === 30 ? '' : String(n), label: word('days', { n: count(n) }) })));
</script>

<template>
  <StrategyPage :title="t('strategy.look.pages.watchlists')" :subtitle="word('subtitle')">
    <template #ways>
      <OpenableLink class="way" to="/strategy/coverage">{{ t('strategy.look.pages.coverage') }}</OpenableLink>
    </template>
    <template #actions>
      <UiButton v-if="mayWatch" variant="primary" :disabled="meta === null" @click="add">{{ word('newList') }}</UiButton>
    </template>

    <ResourceState :resource="lists" :rows="6">
      <Gripping v-if="all.length > 0" form="step" :rows="[176, 150]" :wide="8">
        <template #lead="{ grips }"><Tile rank="lead" :title="word('moved')" :wide="12" :grips="grips" :period="word('days', { n: count(365) })" :loading="lately.data.value === null && lately.error.value === null"><MovedField v-if="moves.length > 0" :moves="moves" :label="word('moved')" /><ResourceState v-else-if="lately.data.value === null" :resource="lately" :rows="2" /><p v-else class="calm">{{ word('noChanges') }}</p></Tile></template>
        <template #beside="{ grips }"><NeedsYou :title="word('suggestions')" :items="waiting.slice(0, 1)" :nothing="word('allSeen')" :grips="grips" :more="waiting.length > 0 ? { label: t('strategy.look.pages.coverage'), to: '/strategy/coverage' } : null"><template v-if="waiting.length > 1" #first><ul class="also"><li v-for="one in waiting.slice(1)" :key="one.key"><b class="num"><FigureText :metric="one.figure.metric" kind="count" /></b> <OpenableLink :to="one.to">{{ one.kind }}</OpenableLink></li></ul></template></NeedsYou></template>
        <Tile :title="word('use')" hue="sky" :wide="12"><UseScales :scales="use" /></Tile>
      </Gripping>
      <section class="lists"><h2>{{ word('lists') }}</h2><ListBoard v-if="board.length > 0" :lists="board" /><NothingYet v-if="all.every((one) => one.is_the_centers)" :text="word('noLists')" /></section>
    </ResourceState>

    <!-- Where nothing is followed there is nothing to choose among: the line over this says what comes first. -->
    <CenterRegion v-if="all.length > 0 || (lists.data.value === null && lists.error.value !== null)" :title="word('changes')" :subtitle="word('changesSubtitle')">
      <FilterBar class="filters">
        <UiField :label="word('period')" for-id="changes-days"><UiSelect id="changes-days" :options="days" :model-value="changes.filters.value.days" @update:model-value="changes.set({ days: $event })" /></UiField>
        <UiField :label="word('weight')" for-id="changes-weight"><UiSelect id="changes-weight" :options="weights" :model-value="changes.filters.value.weight" @update:model-value="changes.set({ weight: $event })" /></UiField>
        <UiField :label="t('strategy.look.kind')" for-id="changes-kind"><UiSelect id="changes-kind" :options="kinds" :model-value="changes.filters.value.watched" @update:model-value="changes.set({ watched: $event })" /></UiField>
      </FilterBar>
      <ResourceState :resource="changes.resource">
      <ChangeRows v-if="changes.rows.value.length > 0" :changes="changes.rows.value" />
      <NothingHere v-else :list="changes" :none="word('noChanges')" :opens-with="word('days', { n: count(30) })" />
      <TablePager v-if="changes.meta.value?.last_page > 1" :meta="changes.meta.value" :per-page-options="[changes.meta.value.per_page]" @page="changes.set({ page: $event })" />
      </ResourceState>
    </CenterRegion>
    <LegalDialog :dialog="dialog" />
  </StrategyPage>
</template>

<style scoped>
.filters { margin-block-end: var(--space-3); }
.way { display: inline-flex; align-items: center; min-height: 40px; font-size: var(--type-1); font-weight: var(--weight-word); color: var(--text); }
.calm { margin: auto 0 0; max-inline-size: 26rem; font-size: var(--type-4); font-weight: var(--weight-figure); line-height: var(--leading-head); }
.also { display: grid; gap: var(--space-1); margin: 0; padding: 0; list-style: none; font-size: var(--type-2); }
.also b { font-weight: var(--weight-figure); }
.also a { color: inherit; }
.lists { display: grid; gap: var(--space-3); margin-block-start: var(--space-6); }
.lists h2 { margin: 0; font-size: var(--type-3); font-weight: var(--weight-name); }
</style>
