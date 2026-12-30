<script setup>
/*
 * The points of an analysis as branches of one stem: a place to either side of it, what bears most on a thicker branch and in larger words. A place
 * nothing was written for keeps its room and says what it lacks; where that is all of them they are named alone, and what they lack is said beside the stem. A point that is pressed is read beside the stem, in a hand under its own words.
 */
import { computed, useId } from 'vue';
import OpensUnder from '../../motion/OpensUnder.vue';
import UiButton from '../../UiButton.vue';
import { hueOf, textOf } from '../../../lib/strategy/analyses.js';
import { isolateFigures } from '../../figureText.js';
import { sentenceOf } from '../../../lib/strategy/words.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({
    analysis: { type: Object, required: true },
    /** The one that is read, by its number. */
    chosen: { type: Number, default: null },
    readsUnder: Boolean,
    /** `(place) => void`, where this reader may write. */
    add: { type: Function, default: null },
});
const emit = defineEmits(['choose']);
const { t, locale } = useI18n();
const id = useId();
const word = (key, values) => t(`strategy.plans.points.${key}`, values);
/** Of the five forces the one between the sellers themselves is the crown of the stem; the rest lie to either side of it. */
const hasCrown = computed(() => props.analysis.kind.value === 'forces');
const sideOf = (index) => (hasCrown.value && index === 0 ? 'crown' : (index - (hasCrown.value ? 1 : 0)) % 2 === 0 ? 'near' : 'far');
const places = computed(() => props.analysis.drawn.places.map((one, index) => ({
    ...one, side: sideOf(index), called: sentenceOf(one.name, locale.value), hue: hueOf(one.key), lacks: sentenceOf(one.missing, locale.value) ?? word('noneHere'),
    points: props.analysis.items.filter(({ place }) => place.value === one.key).map((point) => ({ point, words: textOf(point, locale.value), weighs: point.weight ? word('weighs', { weight: t(`strategy.parts.severity.${point.weight}`) }) : null })),
})));
/** Nothing is written anywhere yet: what every place lacks is said once, by whatever stands beside this. */
const isBare = computed(() => props.analysis.items.length === 0);
const isWeighed = computed(() => new Set(props.analysis.items.map(({ weight }) => weight).filter(Boolean)).size > 1);
</script>

<template>
  <div class="stem">
  <div class="field" :class="{ 'is-bare': isBare }">
    <section v-for="one in places" :key="one.key" :class="['place', `place--${one.side}`]" :style="{ '--hue': `var(--${one.hue}-lit)` }">
      <header>
        <h3>{{ one.called }}</h3>
        <UiButton v-if="add" size="sm" variant="ghost" icon="plus" :aria-label="`${word('add')}: ${one.called}`" @click="add(one.key)" />
      </header>
      <ul v-if="one.points.length > 0">
        <li v-for="{ point, words, weighs } in one.points" :key="point.id" :data-weight="point.weight ?? 'none'" :class="{ 'is-chosen': point.id === chosen }">
          <button type="button" :aria-expanded="readsUnder ? String(point.id === chosen) : null" :aria-controls="readsUnder ? `${id}-${point.id}` : null" :aria-pressed="readsUnder ? null : String(point.id === chosen)" @click="emit('choose', readsUnder && point.id === chosen ? null : point.id)">
            <bdi>{{ isolateFigures(words) }}</bdi><span v-if="weighs" class="sr-only">, {{ weighs }}</span>
          </button>
          <OpensUnder v-if="readsUnder" :id="`${id}-${point.id}`" :open="point.id === chosen"><div class="place__read"><slot /></div></OpensUnder>
        </li>
      </ul>
      <p v-else-if="!isBare">{{ isolateFigures(one.lacks) }}</p>
    </section>
  </div>
  <p v-if="isWeighed" class="field__key">{{ word('byWeight') }}</p>
  </div>
</template>

<style scoped>
.field { --stem: 3px; display: grid; grid-template-columns: minmax(0, 1fr); align-content: stretch; }
/* It takes the height the piece has from its neighbour. */
.stem.stem { display: flex; flex: 1 1 auto; flex-direction: column; }
.stem > .field { flex: 1 1 auto; }
.place { position: relative; min-width: 0; padding-block: var(--space-3) var(--space-5); padding-inline-start: var(--space-6); }
/* The stem, a length of it for every place in the hue of the place. */
.place::before { content: ''; position: absolute; inset-block: 0; inset-inline-start: 0; inline-size: var(--stem); background: var(--hue); }
.place header { display: flex; align-items: center; gap: var(--space-2); min-block-size: 40px; }
.place h3 { margin: 0; font-size: var(--type-2); font-weight: var(--weight-name); line-height: var(--leading-head); color: var(--hue); }
.place > p { margin: 0; max-width: 40ch; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-3); }
.place ul { display: grid; gap: var(--space-2); margin: 0; padding: 0; list-style: none; }
.place li { --branch: 2px; position: relative; font-size: var(--type-2); }
.place li[data-weight='high'] { --branch: 8px; font-size: var(--type-4); }
.place li[data-weight='medium'] { --branch: 5px; font-size: var(--type-3); }
/* Its branch, from the stem to its first line. */
.place li::before { content: ''; position: absolute; inset-block-start: calc(20px - var(--branch) / 2); inset-inline-start: calc(-1 * var(--space-6)); inline-size: calc(var(--space-6) - var(--space-2)); block-size: var(--branch); border-start-end-radius: var(--corner-small); border-end-end-radius: var(--corner-small); background: var(--hue); }
.place li > button { display: block; min-block-size: 40px; padding: var(--space-1) 0; border: 0; background: none; font: inherit; font-weight: var(--weight-name); line-height: var(--leading-head); text-align: start; color: var(--text); overflow-wrap: anywhere; cursor: pointer; }
.place li > button:hover bdi, .place li.is-chosen > button bdi { text-decoration: underline; text-decoration-color: var(--hue); text-decoration-thickness: 2px; text-underline-offset: 0.3em; }
.place__read { padding-block: var(--space-2) var(--space-4); }
/* A place that waits for its first word: its branch is there, and hollow. */
.is-bare .place { padding-block: var(--space-5); }
.is-bare .place h3 { font-size: var(--type-4); color: var(--text); }
.is-bare .place header { position: relative; }
.is-bare .place header::before { content: ''; position: absolute; inset-inline-start: calc(-1 * var(--space-6)); inline-size: calc(var(--space-6) - var(--space-2)); border-block-start: 2px dashed var(--hue); }
.field__key { margin: var(--space-3) 0 0; font-size: var(--type-0); color: var(--text-3); }
@media (min-width: 720px) {
    /* The stem stands in the middle, and what is on its first side leans on it from there. */
    .field { grid-template-columns: repeat(2, minmax(0, 1fr)); grid-auto-rows: minmax(9rem, auto); }
    .place { padding-block: var(--space-2) var(--space-4); }
    .field.is-bare { grid-auto-rows: minmax(6rem, auto); }
    .is-bare .place { align-content: center; display: grid; }
    .place--near { padding-inline: 0 var(--space-6); text-align: end; }
    .place--near::before { inset-inline: auto 0; }
    .place--near header { flex-direction: row-reverse; }
    .place--near > p { margin-inline-start: auto; }
    .place--near li > button { margin-inline-start: auto; text-align: end; }
    .place--near li::before { inset-inline: auto calc(-1 * var(--space-6)); border-radius: 0; border-start-start-radius: var(--corner-small); border-end-start-radius: var(--corner-small); }
    .is-bare .place--near header::before { inset-inline: auto calc(-1 * var(--space-6)); }
    .is-bare .place--crown header::before { content: none; }
    .place--crown { grid-column: 1 / -1; padding-inline: 0; text-align: center; }
    .place--crown::before { inset-block-start: auto; inset-inline: 0; margin-inline: auto; inline-size: 50%; block-size: var(--stem); }
    .place--crown header { justify-content: center; }
    .place--crown > p, .place--crown li > button { margin-inline: auto; text-align: center; }
    .place--crown li::before { content: none; }
}
</style>
