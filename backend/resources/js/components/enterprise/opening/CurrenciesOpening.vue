<script setup>
/*
 * The same figures in several currencies: each stands by itself and none is added to another. Where a second figure is a part of the
 * first, what is late of what is due, it is a band in the length of the first; two that stand against each other are two bars. Each
 * currency has a scale of its own.
 */
import { computed, useId } from 'vue';
import BigFigure from './BigFigure.vue';
import ChangeBadge from '../../ChangeBadge.vue';
import Gripping from '../../layout/Gripping.vue';
import OpeningNeeds from './OpeningNeeds.vue';
import OpenableName from '../../OpenableName.vue';
import Tile from '../../layout/Tile.vue';
import WhyMissing from '../WhyMissing.vue';
import { isolateFigures } from '../../figureText.js';
import { lengthOf, placeOf } from '../../../lib/enterprise/figures.js';
import { sentenceOf } from '../../../lib/strategy/words.js';
import { useI18n } from '../../../i18n/index.js';
import { useTiles } from '../../../composables/useTiles.js';

const props = defineProps({ opening: { type: Object, required: true } });
const { t, locale } = useI18n();
const { read } = useTiles();
const heading = useId();
const all = computed(() => props.opening.currencies.map(({ currency, title = null, tiles }) => {
    const [first, part = null] = tiles.map(read);

    return { currency, title: title === null ? null : sentenceOf(title, locale.value), first, part, long: part ? lengthOf(part.value, placeOf(first.value)) : null, longest: Math.max(placeOf(first.value) ?? 0, placeOf(part?.value) ?? 0) };
}));
const isPaired = computed(() => all.value.some(({ part }) => part !== null));
/** Two or three figures with nothing to be drawn between them leave half the page free: what waits grips into them. */
const isBeside = computed(() => !isPaired.value && all.value.length < 4 && Boolean(props.opening.needs));
/** What is said of all of them together: no part of theirs follows under this to say it. */
const says = computed(() => sentenceOf(props.opening.figures.says, locale.value));
</script>

<template>
  <section class="currencies" :aria-labelledby="heading">
    <h2 :id="heading" class="sr-only">{{ sentenceOf(opening.figures.title, locale) }}</h2>
    <Gripping :form="isBeside ? 'step' : 'plain'" :wide="7" :rows="[220]">
      <template #lead="{ grips }">
        <Tile :rank="isPaired ? 'lead' : null" :hue="isPaired ? null : 'azure'" :title="t('enterprise.ground.eachCurrency')" :wide="12" :grips="grips">
          <div class="currencies__all" :class="{ 'currencies__all--many': all.length > 3 }">
            <dl v-for="one in all" :key="one.currency" class="currencies__one">
              <dt v-if="one.title" class="big currencies__name">{{ one.title }}</dt>
              <dt><OpenableName :to="one.first.link">{{ one.first.label }}</OpenableName></dt>
              <dd class="big currencies__figure"><BigFigure :metric="one.first.value" /></dd>
              <dd v-if="one.first.before || one.first.moved" class="currencies__before"><ChangeBadge v-if="one.first.moved" :percent="one.first.change" :said="one.first.moved" :favourable="one.first.welcome" :unjudged="one.first.welcome === null" /><span v-if="one.first.before" class="figures">{{ one.first.before }}</span></dd>
              <dd v-if="one.first.note" class="currencies__note">{{ isolateFigures(one.first.note) }}</dd>
              <template v-if="one.part">
                <dd v-if="one.title || opening.isApart" class="currencies__two" aria-hidden="true"><i class="hue-azure" :style="{ inlineSize: `${lengthOf(one.first.value, one.longest)}%` }" /><i class="hue-coral" :style="{ inlineSize: `${lengthOf(one.part.value, one.longest)}%` }" /></dd>
                <dd v-else class="currencies__band" aria-hidden="true"><i :style="{ inlineSize: `${Math.min(100, one.long ?? 0)}%` }" /></dd>
                <dt class="hue-coral currencies__part"><i aria-hidden="true" /><OpenableName :to="one.part.link">{{ one.part.label }}</OpenableName></dt>
                <dd class="big currencies__second"><BigFigure :metric="one.part.value" /></dd>
                <dd v-if="one.part.before || one.part.moved" class="currencies__before"><ChangeBadge v-if="one.part.moved" :percent="one.part.change" :said="one.part.moved" :favourable="one.part.welcome" :unjudged="one.part.welcome === null" /><span v-if="one.part.before" class="figures">{{ one.part.before }}</span></dd>
                <dd v-if="one.part.note" class="currencies__note">{{ isolateFigures(one.part.note) }}</dd>
              </template>
            </dl>
          </div>
          <p v-if="says" class="currencies__note">{{ isolateFigures(says) }}</p>
        </Tile>
      </template>
      <template v-if="isBeside" #beside="{ grips }"><OpeningNeeds :block="opening.needs" :grips="grips" /></template>
    </Gripping>
    <OpeningNeeds v-if="opening.needs && !isBeside" :block="opening.needs" />
    <WhyMissing :figures="opening.figures.tiles.map(read).map(({ label, value }) => ({ label, metric: value }))" />
  </section>
</template>

<style scoped>
.currencies { display: grid; grid-template-columns: minmax(0, 1fr); gap: var(--space-2); }
.currencies__all { display: grid; grid-template-columns: repeat(auto-fit, minmax(min(100%, 280px), 1fr)); gap: var(--space-6) var(--space-7); padding-block-start: var(--space-3); }
.currencies__one { container-type: inline-size; margin: 0; }
.currencies dt { font-size: var(--type-1); line-height: var(--leading-head); }
.currencies dd { margin: var(--space-2) 0 0; }
.currencies__figure { font-size: var(--type-5); font-weight: var(--weight-lead); line-height: var(--leading-tight); }
/* Four and more keep to one line, so that no two of them seem to belong together. */
@media (min-width: 1000px) { .currencies__all--many { grid-template-columns: repeat(auto-fit, minmax(0, 1fr)); grid-auto-flow: column; grid-auto-columns: minmax(0, 1fr); gap: var(--space-5); } .currencies__all--many .currencies__figure { font-size: var(--type-4); } }
@container (min-width: 380px) { .currencies__figure { font-size: var(--type-6); } }
.currencies .currencies__name { margin-block-end: var(--space-3); color: var(--text-2); font-size: var(--type-3); }
.currencies__note { font-size: var(--type-0); line-height: var(--leading-body); }
.currencies__before { display: flex; flex-wrap: wrap; align-items: center; gap: var(--space-1) var(--space-2); margin: 0; font-size: var(--type-0); color: var(--text-2); }
.currencies__band { block-size: 56px; overflow: hidden; border-radius: var(--corner-inner); background: repeating-linear-gradient(135deg, var(--ring-rest) 0 2px, transparent 2px 7px); }
.currencies dd.currencies__band { margin-block: var(--space-4) var(--space-3); }
.currencies__band i { display: block; block-size: 100%; min-inline-size: 6px; border-radius: var(--corner-inner); background: var(--coral-hue); }
.currencies__two { display: grid; gap: var(--space-1); }
.currencies dd.currencies__two { margin-block: var(--space-4) var(--space-3); }
.currencies__two i { block-size: 26px; min-inline-size: 6px; border-radius: var(--corner-inner); background: var(--hue); }
.currencies__part { display: flex; align-items: center; gap: var(--space-2); }
.currencies__part > i { inline-size: 10px; block-size: 10px; border-radius: var(--corner-mark); background: var(--hue); }
.currencies__second { font-size: var(--figure-middle); }
</style>
