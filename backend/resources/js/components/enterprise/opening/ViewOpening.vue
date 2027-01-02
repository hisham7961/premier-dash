<script setup>
/*
 * The first window of a view: the figure that answers it, drawn from what makes it up; what asks for somebody on the one block of
 * lime, gripping into it; one or two others in the colour of their matter; and the rest of the figures in a strip.
 *
 * What stands where is decided by `lib/enterprise/composition.js`. Every figure, note, movement and way the server sent is here once.
 */
import { computed, useId } from 'vue';
import BigFigure from './BigFigure.vue';
import ChangeBadge from '../../ChangeBadge.vue';
import FactStrip from './FactStrip.vue';
import FigureTile from './FigureTile.vue';
import Gripping from '../../layout/Gripping.vue';
import OpenableName from '../../OpenableName.vue';
import OpeningDrawing from './OpeningDrawing.vue';
import OpeningNeeds from './OpeningNeeds.vue';
import Tile from '../../layout/Tile.vue';
import Tiny from '../../marks/Tiny.vue';
import TurnBands from './TurnBands.vue';
import WhyMissing from '../WhyMissing.vue';
import { isolateFigures } from '../../figureText.js';
import { placeOf, unitOf } from '../../../lib/enterprise/figures.js';
import { hueOfFigure } from '../../../lib/enterprise/matters.js';
import { areAllEstimates } from '../../../lib/enterprise/composition.js';
import { sentenceOf } from '../../../lib/strategy/words.js';
import { useI18n } from '../../../i18n/index.js';
import { useTiles } from '../../../composables/useTiles.js';

const props = defineProps({ opening: { type: Object, required: true } });
const { t, locale } = useI18n();
const { read } = useTiles();
const heading = useId();

const lead = computed(() => read(props.opening.lead));
/** Whatever has a picture of its own stands first, in the tallest block: a figure alone would leave the most of it empty. */
const isDrawn = ({ hasCourse, value }) => hasCourse || (unitOf(value) === 'percent' && placeOf(value) >= 0 && placeOf(value) <= 100) || (unitOf(value) === 'count' && placeOf(value) > 0 && placeOf(value) <= 400);
const beside = computed(() => props.opening.beside.map(read).sort((one, other) => Number(isDrawn(other)) - Number(isDrawn(one))));
const signal = computed(() => (props.opening.signal ? read(props.opening.signal) : null));
const turn = computed(() => { const { turn: own } = props.opening; return own ? { to: read(own.to), plus: own.plus.map(read), less: own.less.map(read) } : null; });
const figure = computed(() => (props.opening.figure ? read(props.opening.figure) : null));
const strip = computed(() => props.opening.strip.map(read));
/** One figure alone with nothing to be drawn would be a third of the page in one colour: beside a drawing it is told on the piece that leads, and so is a share beside the steps of a sum, which want the width. */
const lone = computed(() => {
    const [one] = beside.value;

    return props.opening.drawing && beside.value.length === 1 && !asks.value && turn.value === null && strip.value.length < 3 && !one.hasCourse && (props.opening.drawing.kind === 'steps' || !['count', 'percent'].includes(unitOf(one.value))) ? one : null;
});
/** Beside a tall picture more of what waits is named at once. */
const most = computed(() => (props.opening.drawing?.kind !== 'cut' && Math.max(props.opening.drawing?.tiles?.length ?? 0, props.opening.drawing?.block?.bars?.length ?? 0, props.opening.drawing?.most ?? 0) > 4 ? 6 : 3));
/** One or two that are over stand beside the figure that leads; three and more have a strip of their own. */
const facts = computed(() => [...(lone.value ? [lone.value] : []), ...(strip.value.length < 3 ? strip.value : [])]);
const inStrip = computed(() => (strip.value.length < 3 ? [] : strip.value));
const asks = computed(() => props.opening.needs !== null || signal.value !== null);
const first = computed(() => (asks.value || lone.value || turn.value ? null : beside.value[0] ?? null));
const others = computed(() => (lone.value ? [] : asks.value || turn.value ? beside.value : beside.value.slice(1)));
/** What lies within the figure of a block. */
const partOf = ({ key }) => { const part = props.opening.beside.find((one) => one.key === key)?.part; return part ? { tile: read(part.tile), share: part.share } : null; };
/** One figure with nothing drawn needs no half of the height: the others under it take what is free. */
const isLow = computed(() => fills.value && first.value !== null && !isDrawn(first.value) && partOf(first.value) === null && inStrip.value.filter(({ value }) => placeOf(value) !== null).length > 2);
const all = computed(() => [lead.value, ...props.opening.figures.tiles.filter(({ key }) => key !== lead.value.key).map(read)]);
/** Where every figure is an estimate the word stands once. */
const areEstimates = computed(() => areAllEstimates(all.value.map(({ value }) => value)));
const hue = computed(() => hueOfFigure(lead.value.key));
const says = computed(() => sentenceOf(props.opening.figures.says, locale.value));
/** Two sentences one after the other, each with its end. */
const notes = computed(() => [lead.value.note, says.value].filter(Boolean).map((one, at, all) => (at < all.length - 1 && /[^.!?؟:]$/.test(one) ? `${one}.` : one)).join(' '));
const isAlone = computed(() => !asks.value && turn.value === null && (beside.value.length === 0 || lone.value !== null));
/** Under a block that stands beside the lead by itself the strip has its place. */
const fills = computed(() => props.opening.drawing !== null && inStrip.value.length > 0 && inStrip.value.length <= 6 && others.value.length === 0 && !isAlone.value);
/** One sentence alone does not fill a piece as tall as a drawing: it lies across the page under the lead, which takes the width. */
const isBand = computed(() => {
    const needs = props.opening.needs;

    return needs !== null && figure.value === null && (needs.sentences ?? needs.rows ?? needs.leads).length === 1 && needs.kind !== 'rows' && others.value.length === 0 && !fills.value;
});
const stands = computed(() => !isAlone.value && !isBand.value);
/** A round drawing on a piece as wide as the page stands beside its figure: under it, half of the piece would be bare. */
const isRound = computed(() => !stands.value && props.opening.drawing?.kind === 'rose');
const form = computed(() => (stands.value ? 'step' : 'plain'));
</script>

<template>
  <section class="opening" :class="{ 'says-once': areEstimates }" :aria-labelledby="heading">
    <h2 :id="heading" class="sr-only">{{ sentenceOf(opening.figures.title, locale) }}</h2>
    <Gripping :form="form" :wide="opening.drawing || !opening.needs ? 7 : 5" :rows="isLow ? [172, 196] : opening.drawing || opening.needs ? [216, 196] : [140, 124]" :class="{ 'opening--low': isLow }">
      <template #lead="{ grips }">
        <Tile rank="lead" :title="lead.label" :to="lead.link" :wide="12" :grips="grips" :class="['opening__lead', { 'opening__lead--bare': !opening.drawing }]">
          <div class="opening__whole" :class="{ 'opening__whole--beside': isRound }">
          <div class="opening__top">
            <div class="opening__answer">
              <p class="opening__figure big" :class="{ 'opening__figure--long': lead.signs > 11, 'opening__figure--between': lead.value?.state === 'range' }"><BigFigure :metric="lead.value" /></p>
              <p v-if="lead.before || lead.moved" class="opening__before"><ChangeBadge v-if="lead.moved" :percent="lead.change" :said="lead.moved" :favourable="lead.welcome" :unjudged="lead.welcome === null" /><span v-if="lead.before" class="figures">{{ lead.before }}</span></p>
              <p v-if="lead.note || says" class="opening__note">{{ isolateFigures(notes) }}</p>
            </div>
            <dl v-if="facts.length > 0" class="opening__facts">
              <div v-for="one in facts" :key="one.key"><dt><OpenableName :to="one.link">{{ one.label }}</OpenableName></dt><dd class="big"><BigFigure :metric="one.value" /></dd><dd v-if="one.moved || one.before || one.note" class="opening__small"><ChangeBadge v-if="one.moved" :percent="one.change" :said="one.moved" :favourable="one.welcome" :unjudged="one.welcome === null" />{{ [one.before, one.note].filter(Boolean).join(' ') }}</dd><dd v-if="one.hasCourse" class="opening__course"><Tiny :values="one.course" hue="teal" :height="28" :label="t('enterprise.ground.course', { title: one.label })" /></dd></div>
            </dl>
          </div>
          <OpeningDrawing v-if="opening.drawing" class="opening__drawing area__drawing" :drawing="opening.drawing" :lead="lead" :hue="hue" :is-tall="(opening.needs?.sentences ?? opening.needs?.rows ?? []).length > 3" />
          </div>
        </Tile>
      </template>
      <template v-if="stands" #beside="{ grips }">
        <OpeningNeeds v-if="opening.needs" :block="opening.needs" :figure="figure" :most="most" :grips="grips" />
        <FigureTile v-else-if="signal" :tile="signal" rank="signal" :grips="grips" />
        <Tile v-else-if="turn" hue="sky" :title="turn.to.label" :wide="12" :grips="grips" class="opening__turn">
          <p class="big opening__out"><BigFigure :metric="turn.to.value" /></p>
          <p v-if="turn.to.note" class="opening__turned">{{ isolateFigures(turn.to.note) }}</p>
          <TurnBands :turn="turn" />
        </Tile>
        <FigureTile v-else :tile="first" :part="partOf(first)" :grips="grips" />
      </template>
      <template v-if="others.length > 0 || fills" #default>
        <FigureTile v-for="one in others" :key="one.key" :tile="one" :part="partOf(one)" />
        <FactStrip v-if="fills" :facts="inStrip" narrow />
      </template>
    </Gripping>

    <OpeningNeeds v-if="isBand" :block="opening.needs" class="opening__band" />
    <FactStrip v-if="!fills && inStrip.length > 0" :facts="inStrip" />
    <div class="opening__why"><p v-if="areEstimates">{{ t('enterprise.ground.allEstimated') }}</p><WhyMissing :figures="all.map(({ label, value }) => ({ label, metric: value }))" /></div>
  </section>
</template>

<style scoped>
.opening { display: grid; grid-template-columns: minmax(0, 1fr); gap: var(--space-2); }
/* What is free goes to the figures under a block that has nothing to draw. */
.opening > .opening--low.is-gripping { grid-template-rows: auto minmax(var(--row-2), 1fr); }
.opening > .opening--low.is-gripping > :deep(.gripping__beside) { min-block-size: var(--row-1); }
/* How wide a piece asks to be is for a grid of twelve. */
.opening > .opening__band { grid-column: auto; }
.opening__lead { container-type: inline-size; }
/* Nothing is drawn for this reader or these days: the figure stands at the foot of a lower piece. */
.opening__lead--bare .opening__top { margin-block-start: auto; }
.opening__whole { display: contents; }
@container (min-width: 900px) {
    .opening__whole--beside { display: grid; grid-template-columns: minmax(0, 1fr) minmax(0, 2fr); align-items: center; gap: var(--space-8); }
    .opening__whole--beside .opening__drawing { margin: 0; padding: 0; }
}
.opening__top { display: flex; flex-wrap: wrap; align-items: flex-start; justify-content: space-between; gap: var(--space-4) var(--space-6); }
.opening__answer { flex: 1 0 auto; max-inline-size: 100%; }
.opening__figure { margin: 0; font-size: var(--type-5); font-weight: var(--weight-lead); line-height: var(--leading-tight); white-space: nowrap; }
/* From one figure to another is two of them, and the line may end between them. */
.opening__figure--between { white-space: normal; text-wrap: balance; }
@container (min-width: 480px) { .opening__figure { font-size: var(--type-6); } }
@container (min-width: 700px) { .opening__figure { font-size: var(--type-7); } .opening__figure--long { font-size: var(--type-6); } }
.opening__before { display: flex; flex-wrap: wrap; align-items: center; gap: var(--space-1) var(--space-3); margin: var(--space-2) 0 0; color: var(--text-3); font-size: var(--type-1); }
.opening__note { max-inline-size: 52ch; margin: var(--space-2) 0 0; color: var(--text-3); font-size: var(--type-1); line-height: var(--leading-body); }
.opening__facts { display: flex; flex-wrap: wrap; gap: var(--space-4) var(--space-6); margin: 0; }
/* Clear of the tongue over it. */
.is-gripping.gripping--step .opening__facts { margin-block-start: var(--space-6); }
.opening .opening__figure--between { font-size: var(--type-5); line-height: var(--leading-head); }
.opening__facts > div { max-inline-size: 220px; }
.opening__facts dt { color: var(--text-2); font-size: var(--type-1); }
.opening__facts dd { margin: var(--space-1) 0 0; font-size: var(--type-4); }
.opening__facts .opening__course { inline-size: 160px; max-inline-size: 100%; margin-block-start: var(--space-3); }
.opening__facts .opening__small, .opening__small { margin: var(--space-1) 0 0; color: var(--text-3); font-size: var(--type-0); line-height: var(--leading-body); }
.opening__drawing { margin-block-start: auto; padding-block-start: var(--space-5); }
.opening__drawing:has(.long, .drawn__each--tall, .grows, .standing) { flex: 1 1 auto; }
.opening__facts :deep(a) { color: inherit; text-decoration-color: var(--edge); text-underline-offset: 0.3em; }
.opening__out { margin: 0; font-size: var(--type-6); font-weight: var(--weight-lead); line-height: var(--leading-tight); }
.opening__turned { margin: var(--space-1) 0 0; font-size: var(--type-1); line-height: var(--leading-body); }
.opening__turn :deep(.turn) { margin-block-start: auto; padding-block-start: var(--space-5); }
.opening__why { display: flex; flex-wrap: wrap; gap: 0 var(--space-3); color: var(--text-3); font-size: var(--type-1); }
.opening__why:not(:has(*)) { display: none; }
.opening__why p { margin: 0; line-height: var(--leading-body); }
.opening__why > :deep(.note-line) { flex: 1 1 320px; }
</style>
