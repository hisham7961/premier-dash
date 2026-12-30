<script setup>
/* One case as its two sides on one scale: the difference leads, what was expected and what was seen run from the middle outward, and what is missing is hatched. */
import { computed } from 'vue';
import Facing from '../../marks/Facing.vue';
import SideLine from './SideLine.vue';
import ViewFigure from '../ViewFigure.vue';
import { formatDate } from '../../../lib/format.js';
import { isolateFigures } from '../../figureText.js';
import { sentenceOf } from '../../../lib/strategy/words.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({
    one: { type: Object, required: true },
    /** Nothing at all is tied to what it is about. */
    untied: Boolean,
});
const { t, tn, locale } = useI18n();
const word = (key, values) => t(`enterprise.ties.${key}`, values);
const say = (said) => sentenceOf(said, locale.value);
const gap = computed(() => ({ explained: 'aqua', settled: 'teal', accepted: 'teal' })[props.one.state.key] ?? 'coral');
/** What it is about with its own amount, where that is not the one a side says already. */
const about = computed(() => {
    const { side, expected, observed } = props.one;

    return side && { ...side, amount: [expected, observed].some((one) => one?.value === side.amount?.value) ? null : side.amount };
});
</script>

<template>
  <div class="gap">
    <p class="gap__sum"><ViewFigure :metric="one.difference" :signed="Number(one.difference?.value) !== 0" /></p>
    <p class="gap__why">{{ say(one.reason.title) }}</p>
    <Facing class="gap__drawn" :one="one.expected?.value ?? null" :other="one.observed?.value ?? null" :gap="gap" />
    <dl class="gap__sides">
      <div v-for="side in ['expected', 'observed']" :key="side"><dt>{{ word(side) }}</dt><dd><ViewFigure v-if="one[side]" :metric="one[side]" /><template v-else>{{ word('none') }}</template></dd></div>
    </dl>
    <dl v-if="one.parts.length > 0" class="gap__parts"><div v-for="part in one.parts" :key="part.key"><dt>{{ say(part.title) }}</dt><dd><ViewFigure :metric="part.amount" signed /></dd></div></dl>
    <SideLine v-if="about" class="gap__about" :side="about" />
    <p v-if="untied" class="gap__note">{{ word('nothingTied') }}</p>
    <p class="gap__note">
      {{ isolateFigures(tn('enterprise.ties.openSince', one.days)) }}
      <template v-if="one.due_on">{{ word('dueOn', { day: formatDate(one.due_on, locale) }) }}</template>
      {{ word(one.tolerance_version ? 'toleratedBy' : 'tolerated', { version: one.tolerance_version }) }} <ViewFigure :metric="one.tolerance" />
    </p>
    <div v-if="one.rests.length > 0" class="gap__rests"><h3 class="sr-only">{{ word('rests') }}</h3><p v-for="rest in one.rests" :key="rest.key">{{ isolateFigures(say(rest)) }}</p></div>
  </div>
</template>

<style scoped>
/* Beside a long decision the drawing takes the room that is left, up to twice its height, and the rest stands at the foot. */
.tile__body > .gap { display: flex; flex: 1 1 auto; flex-direction: column; margin-block-start: var(--space-3); }
.gap p { margin: 0; }
.gap .gap__sum { font-size: var(--type-6); font-weight: var(--weight-lead); line-height: var(--leading-tight); }
.gap .gap__why { margin-block-start: var(--space-1); font-size: var(--type-2); color: var(--text-2); }
.gap__drawn { --facing: auto; flex: 1 1 auto; min-block-size: 88px; max-block-size: 176px; margin-block-start: var(--space-5); }
.gap dl { margin: 0; }
.gap dt { font-size: var(--type-1); color: var(--text-2); }
.gap dd { margin: 0; font-weight: var(--weight-figure); }
.gap__sides { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: var(--space-1); }
.gap__sides div { padding-block-start: var(--space-3); }
.gap__sides div:first-child { text-align: end; padding-inline-end: var(--space-3); }
.gap__sides div:last-child { padding-inline-start: var(--space-3); }
.gap__sides dd { font-size: var(--type-4); }
.gap .gap__parts { display: flex; flex-wrap: wrap; gap: var(--space-2) var(--space-6); margin-block-start: var(--space-4); }
.gap__about { margin-block-start: var(--space-5); padding-block-start: var(--space-4); border-block-start: 1px solid var(--line); }
.gap .gap__note { margin-block-start: var(--space-3); font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-2); }
.gap__rests { display: flex; flex-wrap: wrap; align-items: baseline; gap: var(--space-1) var(--space-6); margin-block-start: auto; padding-block-start: var(--space-4); font-size: var(--type-2); line-height: var(--leading-body); }
@media (max-width: 640px) { .gap .gap__drawn { flex: none; block-size: 56px; min-block-size: 0; } .gap__sides dd { font-size: var(--type-3); } .gap .gap__sum { font-size: var(--type-5); } }
</style>
