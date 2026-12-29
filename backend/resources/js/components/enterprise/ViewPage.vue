<script setup>
/*
 * One view: what it is asked, how far its answer can be believed, and its parts in the order the server gives them.
 *
 * Every state is told apart: being read, nothing there, nothing that fits what is chosen, never connected, partly
 * there, old, closed to this reader as a whole or in part, not there for them, off, and failed. What there is to choose
 * stays above every one of them. A figure that is missing is never a nought.
 */
import { computed, ref } from 'vue';
import AboutView from './AboutView.vue';
import CoverageLine from './CoverageLine.vue';
import InBar from '../frame/InBar.vue';
import NoteLine from '../ui/NoteLine.vue';
import ResourceState from '../ResourceState.vue';
import SplitView from './SplitView.vue';
import StateBlock from '../StateBlock.vue';
import UiButton from '../UiButton.vue';
import ViewBlock from './ViewBlock.vue';
import ViewFile from './ViewFile.vue';
import ViewFilters from './ViewFilters.vue';
import { isolateFigures } from '../figureText.js';
import { holdsNothing } from '../../lib/enterprise/blocks.js';
import { sentenceOf, sentencesOf } from '../../lib/strategy/words.js';
import { useI18n } from '../../i18n/index.js';
import { useRoomFor } from '../../composables/useRoomFor.js';
import { useViewQuestion } from '../../composables/useViewQuestion.js';

const props = defineProps({
    /** The key of the view, `commerce.orders`. */
    view: { type: String, required: true },
    /** Whose it is, as the server takes it: `3`, `3,5` or `all`. */
    companies: { type: String, default: null },
    /** What the area is there for, said with what the page is asked. */
    asks: { type: String, default: null },
    /** There is a row over the page with a place at its end: what explains stands there, and not over the first figure. */
    beside: Boolean,
});
const { t, locale } = useI18n();
const question = useViewQuestion(() => props.view, () => props.companies);
const { resource, known } = question;
const told = computed(() => resource.data.value?.data ?? null);
const said = (one) => isolateFigures(sentenceOf(one, locale.value));

/** Why nothing can be said, in the words of the sources that are missing. */
const missing = computed(() => sentencesOf((told.value?.coverage ?? []).map(({ why }) => why), locale.value));

/** What the address asks for and this view does not have is taken out of it, once the server said so. */
const isRefused = computed(() => resource.error.value?.status === 422);
/** A record of others and one that is no more are told alike. */
const isNotHere = computed(() => resource.error.value?.status === 404);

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
const SPLIT = 'tower.today';
const split = computed(() => {
    const part = (key, kind) => blocks.value.find((block) => block.key === key && block.kind === kind && (block.rows ?? block.sentences).length > 0) ?? null;
    if (props.view !== SPLIT || part('now', 'table') === null) return null;

    return { now: part('now', 'table'), waits: part('waits', 'table'), said: part('sources', 'said') };
});
const under = computed(() => (split.value === null ? blocks.value : blocks.value.filter((block) => block !== split.value.now && block !== split.value.said)));
const hasFile = computed(() => told.value.view.is_exported && !['empty', 'unavailable', 'withheld'].includes(told.value.state));

/**
 * The parts of the answer, in the server's order, two to a row where both are short.
 *
 * Stacked, a view of five short parts filled three screens: a row of figures, three rows of what waits, one sentence
 * about the sources, four rows of work, each with a full width of the page it had no use for. Two short neighbours now
 * share a row and are read in the order they were given, across and then down; anything that wants the width -- a
 * register, a drawing, a table that is paged -- keeps it and stands alone.
 */
const SHORT_AT_MOST = 5;
const isShort = (block) => block.kind === 'said'
    || (block.kind === 'figures' && block.tiles.length <= SHORT_AT_MOST)
    || (block.kind === 'table' && (block.pages ?? 1) <= 1 && block.rows.length <= SHORT_AT_MOST);
/** @returns {object[][]} each row of the answer: one part, or two that are short. */
const inRows = computed(() => {
    const rows = [];
    for (let at = 0; at < under.value.length; at += 1) {
        const [here, next] = [under.value[at], under.value[at + 1]];
        if (next !== undefined && isShort(here) && isShort(next)) {
            rows.push([here, next]);
            at += 1;
        } else rows.push([here]);
    }

    return rows;
});
</script>

<template>
  <div ref="host" class="view">
    <!--
        What the view is asked is one line, the rest a press away, and it stands with the choices rather than over them:
        a paragraph of prose above the first figure pushed every answer of this centre out of the first screen.
    -->
    <Teleport v-if="known && beside" defer to="#view-acts"><AboutView :notes="[asks, said(known.view.about)]" /></Teleport>
    <NoteLine v-else-if="known" class="view__about" :notes="[said(known.view.about)]" />
    <ViewFilters v-if="known" :beside="beside" :question="question" :view="known.view" :choices="known.choices" :folded="isNarrow" />
    <ResourceState v-if="!isRefused && !isNotHere" :resource="resource" :rows="6">
      <div v-if="told" class="view__answer">
        <!-- How far the answer can be believed is the state of the data, which has its own place in the command bar. -->
        <InBar place="state"><CoverageLine :told="told" /></InBar>
        <StateBlock v-if="told.state === 'empty'" state="empty" :title="t(question.isNarrowed.value ? 'enterprise.ground.nothingFits' : 'enterprise.ground.nothingThere')" :body="t(question.isNarrowed.value ? 'enterprise.ground.nothingFitsBody' : 'enterprise.ground.nothingThereBody')" :retryable="false">
          <UiButton v-if="question.isNarrowed.value" size="sm" @click="question.widen()">{{ t('enterprise.ground.widen') }}</UiButton>
        </StateBlock>
        <StateBlock v-else-if="told.state === 'withheld'" state="forbidden" :title="t('enterprise.ground.allWithheld')" :body="t('enterprise.ground.allWithheldBody')" :retryable="false" />
        <StateBlock v-else-if="told.state === 'unavailable' && question.isNarrowed.value" state="unknown" :title="t('enterprise.ground.nothingCame')" :body="isolateFigures(missing.join(' '))" :retryable="false">
          <UiButton size="sm" @click="question.widen()">{{ t('enterprise.ground.widen') }}</UiButton>
        </StateBlock>
        <StateBlock v-else-if="told.state === 'unavailable'" state="unknown" :title="t('enterprise.ground.notConnected')" :body="isolateFigures(missing.join(' ')) || t('enterprise.ground.notConnectedBody')" :retryable="false" />
        <SplitView v-if="split" v-bind="split" :tight="isTight" />
        <div v-for="row in inRows" :key="row[0].key" class="view__row" :class="{ 'view__row--pair': row.length > 1 }">
          <ViewBlock v-for="block in row" :key="block.key" :block="block" :companies="told.asked.companies" />
        </div>
        <p v-if="told.withheld.length > 0" class="view__withheld">{{ t('enterprise.ground.withheld') }} <span v-for="one in told.withheld" :key="one.text">{{ said(one) }}</span></p>
        <!-- Taking the answer away is a way out of the page, so it stands at its foot and not over its first figure. -->
        <ViewFile v-if="hasFile" :told="told" :asked="question.asked.value" />
      </div>
    </ResourceState>
    <StateBlock v-else-if="isNotHere" state="missing" :title="t(question.isNarrowed.value ? 'enterprise.ground.choiceNotHere' : 'enterprise.ground.pageNotHere')" :body="t(question.isNarrowed.value ? 'enterprise.ground.choiceNotHereBody' : 'enterprise.ground.pageNotHereBody')" :retryable="false">
      <UiButton v-if="question.isNarrowed.value" size="sm" @click="question.widen()">{{ t('enterprise.ground.widen') }}</UiButton>
      <UiButton v-else size="sm" @click="question.leave()">{{ t('enterprise.ground.toTheArea') }}</UiButton>
    </StateBlock>
    <StateBlock v-else state="error" :title="t('enterprise.ground.refused')" :body="t('enterprise.ground.refusedBody')" :retryable="false">
      <UiButton size="sm" @click="question.beginAgain()">{{ t('enterprise.ground.beginAgain') }}</UiButton>
    </StateBlock>
  </div>
</template>

<style scoped>
.view { display: grid; grid-template-columns: minmax(0, 1fr); gap: var(--space-4); }
.view__answer { display: grid; grid-template-columns: minmax(0, 1fr); gap: var(--space-5); }
.view__row { display: grid; grid-template-columns: minmax(0, 1fr); gap: var(--space-5); }
/* Two short parts read as one screen, the first of the two the wider. */
@media (min-width: 60rem) { .view__row--pair { grid-template-columns: minmax(0, 7fr) minmax(0, 6fr); align-items: start; } }
.view__about { color: var(--text-muted); }
.view__withheld { margin: 0; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-muted); }
.view__withheld span + span::before { content: ', '; }
:dir(rtl) .view__withheld span + span::before { content: '، '; }
</style>
