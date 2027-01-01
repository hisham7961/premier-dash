<script setup>
/*
 * What a scenario comes to, as the one piece the page leads with: the figure or the sentence, and under it the drawing that
 * belongs to such an answer.
 *
 * An amount is laid out as what it is made of or what is taken from it, each bar beginning where the one it follows ends
 * (`barsOf`), hatched because none of it has happened. An answer that is a number of duties is laid out as those duties, a
 * bead each: solid where it would apply, hatched where nobody knows yet, a ring where it would not.
 */
import { computed, ref } from 'vue';
import FigureText from '../../ui/FigureText.vue';
import NoteLine from '../../ui/NoteLine.vue';
import StatusChip from '../../StatusChip.vue';
import Stretch from '../../marks/Stretch.vue';
import Tile from '../../layout/Tile.vue';
import { isolateFigures } from '../../figureText.js';
import { formatNumber } from '../../../lib/format.js';
import { inLanguage, nameIn } from '../../../lib/legalRisk.js';
import { isAvailable, isRange, unavailableText } from '../../../lib/metric.js';
import { barsOf, dutiesDrawn } from '../../../lib/scenarioDrawing.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({
    answer: { type: Object, required: true },
    catalogue: { type: Object, required: true },
    reader: { type: Object, required: true },
    /** What is said under the figure. */
    also: { type: Array, default: () => [] },
    grips: { type: Object, default: () => ({}) },
});

const { t, locale } = useI18n();
const words = (row, key) => inLanguage(locale.value, row[key], row[`${key}_ar`]);
const lead = computed(() => props.answer.headline);
const isFigure = computed(() => isAvailable(lead.value.figure) || isRange(lead.value.figure));

const bars = computed(() => barsOf(props.answer, props.reader));
const HUES = ['sky', 'azure', 'violet', 'teal'];
const duties = computed(() => (bars.value.length > 0 ? [] : dutiesDrawn(props.answer, props.catalogue, props.reader)));
const looks = computed(() => ['yes', 'unknown', 'no'].filter((look) => duties.value.some(({ beads }) => beads.some((one) => one.look === look))));
const near = ref(null);
const whyNot = (figure) => unavailableText(figure, t, locale.value);
/** What is missing for the reason the headline gives is not said again beside it. */
const beside = computed(() => (bars.value.length > 0 ? [] : lead.value.beside.filter(({ figure }) => figure?.state !== 'unavailable' || whyNot(figure) !== whyNot(lead.value.figure))));
</script>

<template>
  <Tile rank="lead" class="answer" :title="words(lead, 'label')" :wide="12" :grips="grips">
    <div class="answer__top">
      <p class="answer__says big" :class="{ 'answer__says--figure': isFigure }">
        <template v-if="words(lead, 'statement')">{{ isolateFigures(words(lead, 'statement')) }}</template>
        <FigureText v-else :metric="lead.figure" reason />
      </p>
      <p v-for="line in also" :key="line" class="answer__also">{{ isolateFigures(line) }}</p>
      <dl v-if="beside.length > 0" class="answer__beside">
        <div v-for="(one, at) in beside" :key="at"><dt>{{ words(one, 'label') }}</dt><dd class="big"><FigureText :metric="one.figure" reason /></dd></div>
      </dl>
    </div>

    <ul v-if="bars.length > 0" class="bars">
      <li v-for="(bar, at) in bars" :key="bar.key">
        <p class="bars__name">{{ isolateFigures(nameIn(bar.name)) }}<span v-if="bar.note">{{ isolateFigures(bar.note) }}</span></p>
        <p v-if="!bar.isLead" class="bars__figure big"><FigureText :metric="bar.metric" /></p>
        <span class="bars__way" aria-hidden="true"><Stretch :look="bar.isKnown ? 'full' : 'open'" :hue="HUES[at % HUES.length]" :round="14" :style="{ insetInlineStart: `${bar.from * 100}%`, inlineSize: `${Math.max(bar.size * 100, 0.6)}%` }" /></span>
      </li>
    </ul>

    <div v-else-if="duties.length > 0" class="duties" @pointerleave="near = null">
      <div v-for="row in duties" :key="row.key" class="duties__row">
        <p class="duties__name">{{ row.name }}</p>
        <ul class="duties__beads" :aria-label="row.name">
          <li v-for="bead in row.beads" :key="bead.key" class="bead" :class="[`bead--${bead.look}`, { hatched: bead.look === 'unknown', 'is-aside': near && near.key !== bead.key }]" @pointerenter="near = bead"><span class="sr-only">{{ nameIn(bead.name) }}: {{ bead.says }}</span></li>
        </ul>
        <b class="duties__count num" aria-hidden="true">{{ formatNumber(row.beads.length, { locale }) }}</b>
      </div>
      <p class="duties__key" aria-hidden="true">
        <template v-if="near"><b>{{ nameIn(near.name) }}</b><span>{{ near.says }}</span></template>
        <template v-else><span v-for="look in looks" :key="look"><i class="bead" :class="[`bead--${look}`, { hatched: look === 'unknown' }]" />{{ t(`legal.scenario.applies.${look}`) }}</span></template>
      </p>
    </div>

    <template #foot>
      <div class="answer__foot"><StatusChip tone="info" :label="t('legal.scenario.simulated')" /><NoteLine :notes="[t('legal.scenario.supposedNote')]" /></div>
    </template>
  </Tile>
</template>

<style scoped>
.answer { container-type: inline-size; }
.answer :deep(.tile__body) { gap: var(--space-5); }
.answer__says { max-width: 24ch; margin: 0; font-size: var(--type-5); font-weight: var(--weight-lead); line-height: var(--leading-head); overflow-wrap: anywhere; }
.answer__says--figure { max-width: none; }
@container (min-width: 480px) { .answer__says--figure { font-size: var(--type-7); line-height: var(--leading-tight); } }
.answer__also { max-width: 52ch; margin: var(--space-2) 0 0; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-2); }
.answer__beside { display: flex; flex-wrap: wrap; gap: var(--space-3) var(--space-6); margin: var(--space-4) 0 0; }
.answer__beside dt { font-size: var(--type-1); color: var(--text-2); }
/* Why it is not known is a sentence, and read as one. */
.answer__beside :deep(.fig__none) { max-width: 36ch; font-size: var(--type-1); }
.answer__beside dd { margin: var(--space-1) 0 0; font-size: var(--type-4); font-weight: var(--weight-figure); }
.answer__foot { display: flex; flex-wrap: wrap; align-items: center; gap: var(--space-1) var(--space-3); }

/* Under each other and as wide as the piece, so that where one ends and the next begins is read down the page. */
.answer :deep(.tile__body > :is(.bars, .duties)) { flex: 1 1 auto; }
.bars { display: flex; flex-direction: column; justify-content: flex-end; gap: var(--space-4); margin: 0; padding: 0; list-style: none; }
.bars li { flex: 0 1 132px; display: grid; grid-template-columns: minmax(0, 1fr) auto; grid-template-rows: auto minmax(44px, 1fr); align-items: end; gap: var(--space-1) var(--space-4); }
.bars p { margin: 0; }
.bars__name { font-size: var(--type-2); line-height: var(--leading-head); }
.bars__name span { margin-inline-start: var(--space-2); font-size: var(--type-1); color: var(--text-2); }
.bars__figure { font-size: var(--type-3); font-weight: var(--weight-figure); }
.bars__way { position: relative; grid-column: 1 / -1; block-size: 100%; border-radius: var(--corner-small); background: var(--groove); overflow: hidden; }
.bars__way > * { position: absolute; inset-block: 0; block-size: 100%; }

.duties { --hue: var(--sky); display: flex; flex-direction: column; justify-content: space-evenly; gap: var(--space-3); }
.duties__row { display: grid; grid-template-columns: minmax(7rem, 1fr) minmax(0, 3.4fr) auto; align-items: center; gap: var(--space-1) var(--space-4); }
.duties__name { margin: 0; font-size: var(--type-1); line-height: var(--leading-head); color: var(--text-2); }
.duties__beads { display: flex; flex-wrap: wrap; gap: var(--space-2); margin: 0; padding: 0; list-style: none; }
.duties__count { font-size: var(--type-4); font-weight: var(--weight-figure); }
.bead { inline-size: 26px; block-size: 26px; border-radius: var(--corner-pill); transition: opacity var(--time-quick); }
.bead--yes { background-color: var(--sky); }
.bead--unknown { --hatch-line: var(--amber-lit); }
.bead--no { box-shadow: inset 0 0 0 2px var(--hatch); }
.bead.is-aside { opacity: 0.35; }
.duties__key { display: flex; flex-wrap: wrap; gap: var(--space-1) var(--space-4); min-block-size: 24px; margin: var(--space-2) 0 0; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-2); }
.duties__key span { display: inline-flex; align-items: center; gap: var(--space-2); }
.duties__key b { font-weight: var(--weight-name); color: var(--text); }
.duties__key .bead { inline-size: 14px; block-size: 14px; }
@container (max-width: 480px) {
    .bars li { flex-basis: auto; grid-template-rows: auto 44px; }
    .duties__row { grid-template-columns: minmax(0, 1fr) auto; }
    .duties__name { grid-column: 1 / -1; }
    .bead { inline-size: 22px; block-size: 22px; }
}
</style>
