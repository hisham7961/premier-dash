<script setup>
/*
 * The figures of a view: the most telling one large, and the rest as lines under it.
 *
 * It was a band of equal boxes, which gives a reader no rank and makes every area of this centre open the same way —
 * five or six cards of the same size, the same corner and the same rule round each. The server already says which
 * figure is the most telling by putting it first; so that one leads, at the size of a page's figure, and every other
 * is a line of name, figure and movement in a third of the room. Not one figure, movement, note, course or way on is
 * dropped: what a box carried, its line carries.
 */
import { computed } from 'vue';
import ChangeBadge from '../../ChangeBadge.vue';
import OpenableName from '../../OpenableName.vue';
import Sparkline from '../../Sparkline.vue';
import ViewFigure from '../ViewFigure.vue';
import WhyMissing from '../WhyMissing.vue';
import { isolateFigures } from '../../figureText.js';
import { isAvailable, isRange } from '../../../lib/metric.js';
import { isWelcome, longestPiece, written } from '../../../lib/enterprise/figures.js';
import { sentenceOf } from '../../../lib/strategy/words.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({ block: { type: Object, required: true } });
const { t, tn, locale } = useI18n();

const reader = computed(() => ({ t, tn, locale: locale.value }));
const all = computed(() => props.block.tiles.map((tile) => ({
    ...tile,
    signs: longestPiece(tile.value, reader.value),
    label: sentenceOf(tile.title, locale.value),
    note: sentenceOf(tile.says, locale.value),
    isNone: !isAvailable(tile.value) && !isRange(tile.value),
    before: isAvailable(tile.before) ? t('enterprise.ground.before', { value: written(tile.before, reader.value) }) : null,
    /** A movement can be an amount or a number of things as well as a share. */
    moved: isAvailable(tile.change) ? written(tile.change, reader.value, { signed: true }) : null,
    welcome: isWelcome(tile.change, tile.is_more_better),
    hasCourse: tile.course.filter((value) => value !== null).length > 1,
})));
/** The first is the one the server put first, and it leads wherever there is more than one. */
const lead = computed(() => (all.value.length > 1 ? all.value[0] : null));
const rest = computed(() => (lead.value ? all.value.slice(1) : all.value));
</script>

<template>
  <div class="figures-of">
    <div v-if="lead" class="lead" :class="{ 'lead--leads': lead.link }">
      <p class="lead__label"><OpenableName :to="lead.link" class="lead__link">{{ lead.label }}</OpenableName></p>
      <p class="lead__value" :class="{ 'lead__value--none': lead.isNone }" :style="{ '--signs': Math.max(1, lead.signs) }"><ViewFigure :metric="lead.value" /></p>
      <p v-if="lead.before || lead.moved" class="lead__before">
        <ChangeBadge v-if="lead.moved" :percent="lead.change" :said="lead.moved" :favourable="lead.welcome" :unjudged="lead.welcome === null" />
        <span v-if="lead.before" class="figures">{{ lead.before }}</span>
      </p>
      <p v-if="lead.note" class="lead__note">{{ isolateFigures(lead.note) }}</p>
      <div v-if="lead.hasCourse" class="lead__course"><Sparkline :values="lead.course" :width="200" :height="36" :label="t('enterprise.ground.course', { title: lead.label })" /></div>
    </div>

    <dl v-if="rest.length > 0" class="rest">
      <div v-for="one in rest" :key="one.key" class="rest__one" :class="{ 'rest__one--leads': one.link }">
        <dt class="rest__name">
          <OpenableName :to="one.link" class="rest__link">{{ one.label }}</OpenableName>
          <span v-if="one.note" class="rest__note">{{ isolateFigures(one.note) }}</span>
        </dt>
        <!--
            The figure follows its name here and is placed at the end of the line by the grid, so that whoever hears
            the page hears "Contribution, 4.95%, up 0.51 points" while whoever sees it reads the figures down one column.
        -->
        <dd class="rest__value" :class="{ 'rest__value--none': one.isNone }"><ViewFigure :metric="one.value" /></dd>
        <dd class="rest__moved">
          <ChangeBadge v-if="one.moved" :percent="one.change" :said="one.moved" :favourable="one.welcome" :unjudged="one.welcome === null" />
          <span v-if="one.before" class="figures rest__beforeWord">{{ one.before }}</span>
        </dd>
        <dd class="rest__course"><Sparkline v-if="one.hasCourse" :values="one.course" :width="92" :height="22" :label="t('enterprise.ground.course', { title: one.label })" /></dd>
      </div>
    </dl>

    <WhyMissing class="figures-of__why" :figures="all.map(({ label, value }) => ({ label, metric: value }))" />
  </div>
</template>

<style scoped>
.figures-of { container-type: inline-size; overflow: hidden; background: var(--surface); border-radius: var(--radius-lg); }

.lead { position: relative; padding: var(--space-5) var(--space-4) var(--space-4); }
.lead__label { margin: 0; font-size: var(--type-1); line-height: var(--leading-head); font-weight: 500; color: var(--text-muted); }
.lead__link { color: inherit; text-decoration: none; }
a.lead__link::after { content: ''; position: absolute; inset: 0; }
a.lead__link:focus-visible { outline: none; }
a.lead__link:focus-visible::after { outline: 2px solid var(--signal-ink); outline-offset: -3px; border-radius: var(--radius-sm); }
.lead--leads:has(a:hover) { background: var(--surface-sunken); }
.lead__value {
    --fits: calc((100cqi - 34px) / (var(--signs) * 0.62));
    margin: var(--space-1) 0 0; font-size: min(var(--type-5), 13cqi, var(--fits)); line-height: var(--leading-head); font-weight: 300; color: var(--text); font-variant-numeric: tabular-nums; overflow-wrap: normal;
}
.lead .lead__value--none { font-size: var(--type-2); line-height: var(--leading-read); font-weight: 400; color: var(--text-muted); }
.lead__before { display: flex; flex-wrap: wrap; align-items: center; gap: var(--space-1) var(--space-2); margin: var(--space-2) 0 0; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-muted); }
.lead__note { max-width: 68ch; margin: var(--space-1) 0 0; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-muted); }
.lead__course { margin-block-start: var(--space-3); line-height: 0; }

/* Name, course, movement and figure on one line; the figures keep one column, so their points stand under each other. */
.rest { margin: 0; border-block-start: 1px solid var(--border); }
.rest__one {
    position: relative; display: grid; align-items: baseline; gap: 0 var(--space-3);
    grid-template-columns: minmax(0, 1fr) auto auto minmax(5rem, auto);
    grid-template-areas: 'name course moved value';
    padding: var(--space-3) var(--space-4);
}
.rest__name { grid-area: name; }
.rest__course { grid-area: course; }
.rest__moved { grid-area: moved; }
.rest__value { grid-area: value; }
.rest__one + .rest__one { border-block-start: 1px solid var(--border); }
.rest__one--leads:has(a:hover) { background: var(--surface-sunken); }
.rest__name { min-width: 0; font-size: var(--type-1); line-height: var(--leading-head); color: var(--text); }
.rest__link { color: inherit; text-decoration: none; }
a.rest__link::after { content: ''; position: absolute; inset: 0; }
a.rest__link:focus-visible { outline: none; }
a.rest__link:focus-visible::after { outline: 2px solid var(--signal-ink); outline-offset: -3px; border-radius: var(--radius-sm); }
.rest__note { display: block; margin-block-start: var(--space-1); font-size: var(--type-0); line-height: var(--leading-body); color: var(--text-muted); }
.rest__course { margin: 0; line-height: 0; }
.rest__moved { display: flex; flex-wrap: wrap; align-items: baseline; justify-content: flex-end; gap: var(--space-1) var(--space-2); margin: 0; font-size: var(--type-0); color: var(--text-muted); }
.rest__value { margin: 0; font-size: var(--type-2); font-weight: 400; color: var(--text); font-variant-numeric: tabular-nums; text-align: end; }
.rest .rest__value--none { font-size: var(--type-1); font-weight: 400; color: var(--text-muted); }

.figures-of__why { padding: var(--space-3) var(--space-4); background: var(--surface-sunken); border-block-start: 1px solid var(--border); }

/* Where the room runs out, the course and what went before step out of the line and under the name. */
@container (max-width: 33rem) {
    .rest__one { grid-template-columns: minmax(0, 1fr) auto; grid-template-areas: 'name value' 'course moved'; }
    .rest__beforeWord { display: none; }
}
</style>
