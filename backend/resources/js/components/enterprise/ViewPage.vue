<script setup>
/*
 * One view: what it is asked, how far its answer can be believed, and its parts in the order the server gives them.
 *
 * Every state is told apart: being read, nothing there, nothing that fits what is chosen, never connected, partly
 * there, old, closed to this reader as a whole or in part, not there for them, off, and failed. What there is to choose
 * stays above every one of them. A figure that is missing is never a nought.
 */
import { computed, provide, ref } from 'vue';
import AboutView from './AboutView.vue';
import CompareHere from './opening/CompareHere.vue';
import CoverageLine from './CoverageLine.vue';
import CurrenciesOpening from './opening/CurrenciesOpening.vue';
import InBar from '../frame/InBar.vue';
import IdeasOpening from './opening/IdeasOpening.vue';
import NoAnswer from './opening/NoAnswer.vue';
import NoteLine from '../ui/NoteLine.vue';
import NoughtsBlock from './blocks/NoughtsBlock.vue';
import RegisterOpening from './opening/RegisterOpening.vue';
import ResourceState from '../ResourceState.vue';
import SaidBlock from './blocks/SaidBlock.vue';
import SplitView from './SplitView.vue';
import TileGrid from '../layout/TileGrid.vue';
import UiButton from '../UiButton.vue';
import UnknownOpening from './opening/UnknownOpening.vue';
import ViewBlock from './ViewBlock.vue';
import Tile from '../layout/Tile.vue';
import ViewFile from './ViewFile.vue';
import ViewFilters from './ViewFilters.vue';
import ViewOpening from './opening/ViewOpening.vue';
import WaitingOpening from './opening/WaitingOpening.vue';
import { OPENINGS } from '../../lib/enterprise/matters.js';
import { asSaid } from '../../lib/enterprise/asSaid.js';
import { composed, inRows, isKnown } from '../../lib/enterprise/composition.js';
import { isolateFigures } from '../figureText.js';
import { formatNumber } from '../../lib/format.js';
import { holdsNothing } from '../../lib/enterprise/blocks.js';
import { sentenceOf, sentencesOf } from '../../lib/strategy/words.js';
import { useI18n } from '../../i18n/index.js';
import { useOpenable } from '../../composables/useOpenable.js';
import { useRoute, useRouter } from 'vue-router';
import { useRoomFor } from '../../composables/useRoomFor.js';
import { useViewQuestion } from '../../composables/useViewQuestion.js';

const props = defineProps({
    /** The key of the view, `commerce.orders`. */
    view: { type: String, required: true },
    /** Whose it is, as the server takes it: `3`, `3,5` or `all`. */
    companies: { type: String, default: null },
    /** What the area as a whole answers, in the server's words: read with what the view is asked. */
    about: { type: String, default: null },
    /** There is a row over the page with a place at its end: what explains stands there, and not over the first figure. */
    beside: Boolean,
});
const { t, tn, locale } = useI18n();
const router = useRouter();
const route = useRoute();
const opens = useOpenable();
const CONNECT = '/enterprise/integrations/catalogue';
const question = useViewQuestion(() => props.view, () => props.companies);
const { resource, known } = question;
/** What a source wrote as a code is read in words. */
const inWords = (code, days) => (days === null ? t(`enterprise.ground.codes.${code}`) : tn(`enterprise.ground.window.${code}`, days, { n: formatNumber(days, { locale: locale.value }) }));
const told = computed(() => { const answer = resource.data.value?.data ?? null; return answer && asSaid(answer, props.view, inWords, (all) => all.join(t('enterprise.ground.apart'))); });
const said = (one) => isolateFigures(sentenceOf(one, locale.value));

/** Why nothing can be said, in the words of the sources that are missing. */
const missing = computed(() => sentencesOf((told.value?.coverage ?? []).map(({ why }) => why), locale.value));

/** What the address asks for and this view does not have is taken out of it, once the server said so. */
const isRefused = computed(() => resource.error.value?.status === 422);
/** A record of others and one that is no more are told alike. */
const isNotHere = computed(() => resource.error.value?.status === 404);

/** Nothing was answered yet. What was, stays in sight while it is asked again. */
const isWaiting = computed(() => told.value === null && ['idle', 'loading'].includes(resource.state.value));

/** Below this a page is read like a list: the figures first, what can be chosen behind one line, and the file of it at its end. */
const host = ref(null);
const isNarrow = useRoomFor(host, 34);
/** Where the page as a whole says that there is nothing, a part with nothing in it would say so again. */
const blocks = computed(() => (['empty', 'unavailable'].includes(told.value.state) ? told.value.blocks.filter((block) => !holdsNothing(block)) : told.value.blocks));
/**
 * What wants a hand is read one at a time: the list and the one that is read, beside it or, where there is less room, over it.
 * The rows are the server's, and nothing of them is left out. What waits keeps its own table under it, whole.
 */
const isTight = useRoomFor(host, 67.5);
provide('enterprise.view', props.view);
/** The orders this view can be put in, as the server lists them: a column is offered as an order only where it is one of them. */
provide('enterprise.sorts', computed(() => known.value?.view?.sorts?.map(({ key }) => key) ?? null));
provide('enterprise.tight', isTight);
provide('enterprise.isOfDays', computed(() => told.value?.view?.is_of_days ?? true));
const SPLIT = 'tower.today';
const split = computed(() => {
    const part = (key, kind) => blocks.value.find((block) => block.key === key && block.kind === kind && (block.rows ?? block.sentences).length > 0) ?? null;
    if (props.view !== SPLIT || part('now', 'table') === null) return null;

    return { now: part('now', 'table'), waits: part('waits', 'table'), said: part('sources', 'said') };
});
const under = computed(() => (split.value === null ? blocks.value.filter((block) => block !== ways.value && block !== only.value) : blocks.value.filter((block) => block !== split.value.now && block !== split.value.said).flatMap((block) => (block === split.value.waits ? afterFirst(block) : [block]))));
/** The first that waits is told whole on the lime: its table begins after it, and is not there where nothing else waits. */
const afterFirst = (block) => (block.rows.length < 2 ? [] : [{ ...block, title: { text: t('enterprise.ground.waitsToo') }, says: null, rows: block.rows.slice(1), all: block.rows.length - 1 }]);
/** What leads the view, and what follows it. */
const set = computed(() => (split.value === null && lone.value === null ? composed(under.value, props.view) : { opening: null, rest: under.value }));
const rows = computed(() => inRows(set.value.rest));
/** None of it is there only where every one of the figures is known. */
const isNoughtKnown = computed(() => set.value.opening.figures.tiles.every(({ value }) => isKnown(value)));
/** The figures the opening tells, for the parts under it; and whose view it is, where it is one company's. */
provide('enterprise.above', computed(() => set.value.opening?.figures?.tiles ?? []));
provide('enterprise.whose', computed(() => (told.value?.asked.companies?.length === 1 ? told.value.asked.companies[0] : null)));
/** Where no opening stands over the parts, the first of them leads; and so does a list one thing is chosen from, however long. */
const LEADS_AT_MOST = 8;
const isFirst = (block) => split.value === null && !isSilent.value && set.value.opening === null && block === rows.value[0]?.[0] && ((block.rows?.length ?? 0) <= LEADS_AT_MOST || OPENINGS[props.view]?.isChosenFrom === true);
/** Where there is no answer, the ways on stand beside why, and not under it. */
const full = computed(() => blocks.value.filter((block) => !holdsNothing(block)));
const isBare = computed(() => split.value === null && full.value.every(({ kind }) => kind === 'leads'));
/** A sentence or two in the place of an answer: what is so is then said large, and not in a line at the head of an empty page. */
const lone = computed(() => {
    const said = full.value.filter(({ kind }) => kind === 'said');
    const spoken = said.find(({ key }) => key === OPENINGS[props.view]?.isSaidFirst);
    if (split.value !== null || spoken) return spoken ?? null;

    return said.length === 1 && full.value.every(({ kind }) => ['said', 'leads'].includes(kind)) ? said[0] : null;
});
/** Where the page says that there is nothing, that it is withheld or that nothing is connected, the sentence follows under that and is not lost with it. */
const only = computed(() => (['empty', 'unavailable', 'withheld'].includes(told.value.state) ? null : lone.value));
/** Nothing is connected besides the books, and yet the view tells something of what there is: that answer leads, and what is not there stands under it on one quiet piece. */
const answers = computed(() => {
    if (told.value.state !== 'unavailable' || question.isNarrowed.value || split.value !== null || lone.value !== null || isBare.value) return false;
    const { opening } = composed(blocks.value.filter(({ kind }) => kind !== 'leads'), props.view);

    return opening !== null && !opening.isUnknown && !opening.isNought;
});
const isSilent = computed(() => !answers.value && (isBare.value || only.value !== null || ['empty', 'unavailable', 'withheld'].includes(told.value.state)));
const ways = computed(() => (isSilent.value ? blocks.value.find(({ kind, leads }) => kind === 'leads' && leads.length > 0) ?? null : null));
/**
 * Where a page is of no days, others cannot help: it says what is not there yet in the server's words, and what it is there for.
 * A page whose things are made somewhere else names the place (`BEGINS`) and leads there whoever may go.
 */
const BEGINS = { 'data.report_made': { says: 'enterprise.ground.reportsBegin', to: '/reports', act: 'enterprise.ground.toReports' }, 'excellence.learned': { to: '/enterprise/excellence', view: 'excellence.improvements', act: 'enterprise.ground.toImprovements' } };
/** Views of several companies: of one they say that alone, and how others are chosen. */
const COMPARES = ['excellence.beside', 'tower.companies'];
const begins = computed(() => BEGINS[props.view] ?? null);
const toBegin = () => router.push(begins.value.view ? { path: begins.value.to, query: { ...route.query, view: begins.value.view } } : begins.value.to);
/** Days change nothing where no goal is in force: the page says that, and not that these days are empty. */
const noGoal = computed(() => told.value.gaps.find(({ key }) => /\.no_target$/.test(key ?? '')) ?? null);
const nothing = computed(() => {
    if (noGoal.value) return { title: said(noGoal.value).replace(/\.+$/, ''), body: said(told.value.view.about) };
    if (told.value.view.is_of_days) return { title: t('enterprise.ground.nothingThere'), body: t('enterprise.ground.nothingThereBody') };
    const none = told.value.gaps.find(({ key }) => /\.none$/.test(key ?? ''));

    return { title: said(none)?.replace(/\.$/, '') ?? t('enterprise.ground.nothingYet'), body: begins.value ? t(begins.value.says) : none ? said(told.value.view.about) : t('enterprise.ground.nothingYetBody') };
});
const hasFile = computed(() => told.value.view.is_exported && !['empty', 'unavailable', 'withheld'].includes(told.value.state));

</script>

<template>
  <div ref="host" class="view">
    <!--
        What the view is asked is one line, the rest a press away, and it stands with the choices rather than over them:
        a paragraph of prose above the first figure pushed every answer of this centre out of the first screen.
    -->
    <template v-if="known && beside">
      <Teleport defer to="#view-acts"><AboutView :notes="[about, said(known.view.about)]" /></Teleport>
      <ViewFilters beside :question="question" :view="known.view" :choices="known.choices" :folded="isNarrow" />
    </template>
    <div v-else-if="known" class="view__ask">
      <NoteLine class="view__about" :notes="[said(known.view.about), about]" />
      <div class="view__choices"><ViewFilters :question="question" :view="known.view" :choices="known.choices" :folded="isNarrow" /></div>
    </div>
    <WaitingOpening v-if="isWaiting" state />
    <ResourceState v-else-if="!isRefused && !isNotHere" :resource="resource" :rows="6">
      <!-- Whatever stands in the place of the answer takes the piece the answer would have led on, and no line at the head of an empty page. -->
      <template #coming="{ state, closed, again }"><WaitingOpening v-if="state === 'loading'" state /><NoAnswer v-else :state="state" v-bind="closed" again @again="again()" /></template>
      <div v-if="told" class="view__answer">
        <!-- How far the answer can be believed is the state of the data, which has its own place in the command bar. -->
        <InBar place="state"><CoverageLine :told="told" /></InBar>
        <NoAnswer v-if="told.state === 'empty'" state="empty" :ways="ways" :title="question.isNarrowed.value ? t('enterprise.ground.nothingFits') : nothing.title" :body="question.isNarrowed.value ? t('enterprise.ground.nothingFitsBody') : nothing.body">
          <UiButton v-if="question.isNarrowed.value" size="sm" variant="primary" @click="question.widen()">{{ t('enterprise.ground.widen') }}</UiButton>
          <UiButton v-else-if="begins && opens(begins.to)" size="sm" variant="primary" @click="toBegin()">{{ t(begins.act) }}</UiButton>
        </NoAnswer>
        <NoAnswer v-else-if="told.state === 'withheld'" state="forbidden" :ways="ways" :title="t('enterprise.ground.allWithheld')" :body="t('enterprise.ground.allWithheldBody')" />
        <NoAnswer v-else-if="told.state === 'unavailable' && question.isNarrowed.value" state="unknown" :ways="ways" :title="t('enterprise.ground.nothingCame')" :body="isolateFigures(missing.join(' '))">
          <UiButton size="sm" variant="primary" @click="question.widen()">{{ t('enterprise.ground.widen') }}</UiButton>
        </NoAnswer>
        <NoAnswer v-else-if="told.state === 'unavailable' && !answers" state="unknown" :ways="ways" :title="t('enterprise.ground.notConnected')" :body="isolateFigures(missing.join(' ')) || t('enterprise.ground.notConnectedBody')">
          <UiButton v-if="opens(CONNECT)" size="sm" variant="primary" @click="router.push(CONNECT)">{{ t('enterprise.center.pages.catalogue') }}</UiButton>
        </NoAnswer>
        <NoAnswer v-else-if="isBare" :state="ways ? 'unknown' : 'empty'" :ways="ways" :title="ways && told.view.is_of_days ? t('enterprise.ground.noneYet') : nothing.title" :body="(noGoal ? '' : isolateFigures(missing.join(' '))) || nothing.body" />
        <NoAnswer v-else-if="only" state="unknown" :ways="ways" :title="sentenceOf(only.title, locale)" :body="said(only.says) ?? (begins ? said(told.method) : null) ?? ''"><SaidBlock :block="only" /><CompareHere v-if="COMPARES.includes(view)" /><UiButton v-if="begins && opens(begins.to)" size="sm" variant="primary" @click="toBegin()">{{ t(begins.act) }}</UiButton></NoAnswer>
        <SplitView v-if="split" v-bind="split" :tight="isTight" />
        <UnknownOpening v-if="set.opening?.isUnknown" :quiet="isSilent" :opening="set.opening" />
        <NoAnswer v-else-if="set.opening?.isNought" state="empty" :title="t(isNoughtKnown ? (told.view.is_of_days ? 'enterprise.ground.noughtInDays' : 'enterprise.ground.noughtNow') : 'enterprise.ground.noughtKnown')" :body="''">
          <NoughtsBlock :block="set.opening.figures" :says="[set.opening.figures.says, ...set.opening.says]" />
        </NoAnswer>
        <CurrenciesOpening v-else-if="set.opening?.currencies" :opening="set.opening" />
        <IdeasOpening v-else-if="set.opening?.ideas" :opening="set.opening" />
        <RegisterOpening v-else-if="set.opening?.register" :opening="set.opening" />
        <ViewOpening v-else-if="set.opening" :opening="set.opening" />
        <Tile v-if="answers" class="view__beside" :title="t('enterprise.ground.notConnected')" :wide="12">
          <template v-if="opens(CONNECT)" #acts><UiButton size="sm" variant="secondary" @click="router.push(CONNECT)">{{ t('enterprise.center.pages.catalogue') }}</UiButton></template>
          <p class="view__besides">{{ isolateFigures(missing.join(' ')) || t('enterprise.ground.notConnectedBody') }}</p>
        </Tile>
        <TileGrid v-if="rows.length > 0">
          <template v-for="row in rows" :key="row[0].key"><ViewBlock v-for="(block, at) in row" :key="block.key" :block="block" :wide="row.length === 1 || (isTight && row.some(({ kind }) => kind === 'table')) ? 12 : at === 0 ? 7 : 5" :companies="told.asked.companies" :leads="isFirst(block)" :is-named="block === set.opening?.register" /></template>
        </TileGrid>
        <p v-if="told.withheld.length > 0" class="view__withheld">{{ t('enterprise.ground.withheld') }} <span v-for="one in told.withheld" :key="one.text">{{ said(one) }}</span></p>
        <!-- Taking the answer away is a way out of the page, so it stands at its foot and not over its first figure. -->
        <ViewFile v-if="hasFile" :told="told" :asked="question.asked.value" />
      </div>
    </ResourceState>
    <NoAnswer v-else-if="isNotHere" state="missing" :title="t(question.isNarrowed.value ? 'enterprise.ground.choiceNotHere' : 'enterprise.ground.pageNotHere')" :body="t(question.isNarrowed.value ? 'enterprise.ground.choiceNotHereBody' : 'enterprise.ground.pageNotHereBody')">
      <UiButton v-if="question.isNarrowed.value" size="sm" @click="question.widen()">{{ t('enterprise.ground.widen') }}</UiButton>
      <UiButton v-else size="sm" @click="question.leave()">{{ t('enterprise.ground.toTheArea') }}</UiButton>
    </NoAnswer>
    <NoAnswer v-else state="error" :title="t('enterprise.ground.refused')" :body="t('enterprise.ground.refusedBody')">
      <UiButton size="sm" @click="question.beginAgain()">{{ t('enterprise.ground.beginAgain') }}</UiButton>
    </NoAnswer>
  </div>
</template>

<style scoped>
.view { display: grid; grid-template-columns: minmax(0, 1fr); gap: var(--space-3); }
.view__answer { display: grid; grid-template-columns: minmax(0, 1fr); gap: var(--space-2); }
/* One piece beside what leads takes both of its rows. */
.view :deep(.is-gripping.gripping--step:not(:has(> .gripping__others)) > .gripping__beside) { grid-row: 1 / 3; }
.view__ask { display: flex; flex-wrap: wrap; align-items: center; justify-content: space-between; gap: var(--space-2) var(--space-4); }
.view__about { flex: 1 1 280px; color: var(--text-3); }
.view__choices { flex: 0 1 auto; min-width: 0; }
.view :deep(.says-once .estimate) { position: absolute; overflow: hidden; inline-size: 1px; block-size: 1px; clip-path: inset(50%); }
.view__answer > .view__beside { grid-column: auto; }
.view__besides { margin: var(--space-1) 0 0; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-2); }
.view__withheld { margin: 0; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-3); }
.view__withheld span + span::before { content: ', '; }
:dir(rtl) .view__withheld span + span::before { content: '، '; }
</style>
