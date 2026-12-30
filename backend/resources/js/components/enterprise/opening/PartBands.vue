<script setup>
/*
 * Rows as bands of the same parts: how many of each in every area, or what each cost takes of a hundred in every store. A part keeps
 * its colour from row to row, its figure stands in it where there is room and in the table under it always; its name, pressed, leaves it alone in its colour. One that nobody knows is
 * named beside its row and never drawn as nothing.
 *
 * `rows`: { key, link, title, whole, parts: [{ key, title, value }] }; `parts` of every row in the one order. With `ofHundred` every
 * band is as long as the others, else as long as it has of the longest.
 */
import { computed, ref } from 'vue';
import OpenableName from '../../OpenableName.vue';
import ViewFigure from '../ViewFigure.vue';
import { isolateFigures } from '../../figureText.js';
import { formatList } from '../../../lib/format.js';
import { placeOf, written } from '../../../lib/enterprise/figures.js';
import { sentenceOf } from '../../../lib/strategy/words.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({
    rows: { type: Array, required: true },
    hues: { type: Array, required: true },
    ofHundred: Boolean,
    /** Rows that share no scale: every band is as long as the others and shows how it is divided. */
    isOwn: Boolean,
    /** The part a reader came for: its figure stands large at the end of the row. */
    asked: { type: String, default: null },
    label: { type: String, required: true },
});
const { t, tn, locale } = useI18n();
const near = ref(null);
const words = (one) => isolateFigures(sentenceOf(one?.said ?? one, locale.value) ?? String(one ?? ''));
const say = (metric) => written(metric, { t, tn, locale: locale.value });
const most = computed(() => Math.max(1, ...props.rows.map(({ parts }) => parts.reduce((sum, { value }) => sum + (placeOf(value) ?? 0), 0))));
const drawn = computed(() => props.rows.map((row) => {
    const sum = parts(row).reduce((all, { place }) => all + place, 0);

    return {
        ...row, name: words(row.title), long: props.ofHundred || props.isOwn ? 100 : (sum / most.value) * 100,
        parts: parts(row).filter(({ place }) => place > 0),
        note: row.note ? words(row.note) : null,
        unknown: row.parts.filter(({ value }) => placeOf(value) === null).map(({ title }) => words(title)),
        end: props.asked ? row.parts.find(({ key }) => key === props.asked)?.value ?? null : row.whole,
    };
}));
/** A figure stands in its part where all of it has room, and is never cut. */
const roomOf = (text) => (text.length > 13 ? 'is-widest' : text.length > 9 ? 'is-wide' : text.length > 5 ? 'is-middling' : null);
function parts(row) { return row.parts.map((one, at) => ({ ...one, hue: props.hues[at % props.hues.length], place: placeOf(one.value) ?? 0 })); }
/** Only what has a length in some row has a colour to be told by. */
const keys = computed(() => (props.rows[0]?.parts ?? []).map(({ key, title }, at) => ({ key, name: words(title), hue: props.hues[at % props.hues.length] })).filter(({ key }) => drawn.value.some((row) => row.parts.some((one) => one.key === key))));
</script>

<template>
  <div class="bands">
    <ul class="bands__keys"><li v-for="one in keys" :key="one.key" :class="`hue-${one.hue}`"><button type="button" :class="{ 'is-quiet': near && near !== one.key }" :aria-pressed="near === one.key ? 'true' : 'false'" @click="near = near === one.key ? null : one.key"><i aria-hidden="true" />{{ one.name }}</button></li></ul>
    <ol class="bands__all" :aria-label="label">
      <li v-for="row in drawn" :key="row.key">
        <p class="bands__name"><OpenableName :to="row.link"><bdi>{{ row.name }}</bdi></OpenableName><span v-if="asked && row.whole" class="bands__whole"><ViewFigure :metric="row.whole" /></span></p>
        <p class="bands__band" :style="{ inlineSize: `${Math.max(4, row.long)}%` }">
          <span v-for="one in row.parts" :key="one.key" class="bands__part" :class="[`hue-${one.hue}`, { 'is-quiet': near && near !== one.key }]" :style="{ flexGrow: one.place, '--on': `var(--${one.hue}-on)`, '--fill': `var(--${one.hue}-${one.hue === 'graphite' ? 'hue' : 'fill'})` }" :title="`${words(one.title)}: ${say(one.value)}`"><span class="sr-only">{{ words(one.title) }}: </span><b class="num" :class="roomOf(say(one.value))">{{ say(one.value) }}</b></span>
        </p>
        <p v-if="row.end" class="bands__end big"><ViewFigure :metric="row.end" /></p>
        <p v-if="row.note" class="bands__none">{{ t('enterprise.ground.notKnownOf', { names: row.note }) }}</p>
        <p v-else-if="row.unknown.length > 0" class="bands__none">{{ t('enterprise.ground.notKnownOf', { names: formatList(row.unknown, locale) }) }}</p>
      </li>
    </ol>
  </div>
</template>

<style scoped>
.bands { display: grid; gap: var(--space-4); container-type: inline-size; }
.bands__keys { display: flex; flex-wrap: wrap; gap: var(--space-1) var(--space-4); margin: 0; padding: 0; list-style: none; color: var(--text-2); font-size: var(--type-1); }
.bands__keys button { display: inline-flex; align-items: center; gap: var(--space-2); min-block-size: 32px; padding: 0; border: 0; background: none; color: inherit; font: inherit; cursor: pointer; }
@media (pointer: coarse) { .bands__keys button { min-block-size: 44px; } }
.bands__keys i { inline-size: 12px; block-size: 12px; border-radius: var(--corner-mark); background: var(--hue); }
.bands__all { display: grid; grid-template-columns: fit-content(32%) minmax(0, 1fr) auto; gap: var(--space-2) var(--space-4); margin: 0; padding: 0; list-style: none; }
.bands__all li { display: grid; grid-column: 1 / -1; grid-template-columns: subgrid; align-items: center; }
.bands__all p { margin: 0; }
.bands__name { font-size: var(--type-1); font-weight: var(--weight-name); line-height: var(--leading-head); overflow-wrap: anywhere; }
.bands__whole { display: block; margin-block-start: var(--space-1); color: var(--text-3); font-size: var(--type-0); font-weight: var(--weight-word); }
.bands__band { display: flex; gap: var(--space-1); block-size: 40px; }
.bands__part { display: grid; flex-basis: 0; min-inline-size: var(--space-1); place-content: center; overflow: hidden; border-radius: var(--corner-mark); background: var(--fill); color: var(--on); container-type: inline-size; transition: opacity var(--time-quick); }
.bands__part:first-child { border-start-start-radius: var(--corner-inner); border-end-start-radius: var(--corner-inner); }
.bands__part:last-child { border-start-end-radius: var(--corner-inner); border-end-end-radius: var(--corner-inner); }
.bands__part b { font-size: var(--type-1); font-weight: var(--weight-figure); white-space: nowrap; }
@container (max-width: 40px) { .bands__part b { position: absolute; overflow: hidden; inline-size: 1px; block-size: 1px; clip-path: inset(50%); } }
@container (max-width: 68px) { .bands__part .is-middling { position: absolute; overflow: hidden; inline-size: 1px; block-size: 1px; clip-path: inset(50%); } }
@container (max-width: 96px) { .bands__part .is-wide { position: absolute; overflow: hidden; inline-size: 1px; block-size: 1px; clip-path: inset(50%); } }
@container (max-width: 132px) { .bands__part .is-widest { position: absolute; overflow: hidden; inline-size: 1px; block-size: 1px; clip-path: inset(50%); } }
/* What steps back keeps its name readable: only its colour fades, and a figure is not written on what is faint. */
.bands__part.is-quiet { opacity: 0.35; }
.bands__part.is-quiet b { visibility: hidden; }
.bands__keys button.is-quiet { opacity: 1; }
.is-quiet i { opacity: 0.35; }
.bands__end { font-size: var(--type-3); font-weight: var(--weight-figure); text-align: var(--side-of-figures); white-space: nowrap; }
.bands__none { grid-column: 2 / -1; color: var(--text-3); font-size: var(--type-0); line-height: var(--leading-body); }
@container (max-width: 560px) {
    .bands__all { grid-template-columns: minmax(0, 1fr) auto; row-gap: var(--space-4); }
    .bands__all li { row-gap: var(--space-2); }
    .bands__band { grid-column: 1 / -1; grid-row: 2; }
    .bands__none { grid-column: 1 / -1; }
}
</style>
