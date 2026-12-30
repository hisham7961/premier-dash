<script setup>
/*
 * The case to look at first, beside the drawing of them all: where one amount is expected on one side and stands on the other the two are named
 * together, without a claim that they are one. Otherwise the first case of the list, with why it is open.
 */
import { computed } from 'vue';
import Tile from '../../layout/Tile.vue';
import UiButton from '../../UiButton.vue';
import ViewFigure from '../ViewFigure.vue';
import { formatDate } from '../../../lib/format.js';
import { asWritten, inOneLine } from '../../../lib/bilingual.js';
import { onSignal } from '../../../lib/signal.js';
import { sentenceOf } from '../../../lib/strategy/words.js';
import { useI18n } from '../../../i18n/index.js';
import { useOpenable } from '../../../composables/useOpenable.js';

const props = defineProps({
    /** `{ expected, seen }`, or null where no amount stands on both sides. */
    pair: { type: Object, default: null },
    first: { type: Object, default: null },
    mayDecide: Boolean,
    to: { type: Function, required: true },
    nameOf: { type: Function, required: true },
    grips: { type: Object, default: () => ({}) },
});
const { t, tn, locale } = useI18n();
const word = (key, values) => t(`enterprise.ties.${key}`, values);
const say = (one) => sentenceOf(one, locale.value);
const one = computed(() => props.pair?.expected ?? props.first);
const opens = useOpenable();
const way = computed(() => opens(props.to(one.value)));
const sides = computed(() => (props.pair ? [{ key: 'expected', of: props.pair.expected }, { key: 'observed', of: props.pair.seen }] : [{ key: null, of: props.first }]).map((side) => ({ ...side,
    under: inOneLine([say(side.of.about.kind?.title), asWritten(side.of.about.place), side.of.about.key && side.of.about.day && formatDate(side.of.about.day, locale.value)], locale.value) })));
/** One case with both sides says what each of them holds. */
const both = computed(() => (props.pair || !one.value.expected || !one.value.observed ? [] : [['expected', one.value.expected], ['observed', one.value.observed]]));
</script>

<template>
  <Tile v-bind="onSignal(mayDecide && way !== null)" class="first" :title="word('lookFirst')" :wide="12" :grips="grips">
    <p class="first__sum"><ViewFigure :metric="one.difference" :signed="!pair" /></p>
    <p class="first__says">{{ pair ? word('bothSides') : say(one.reason.title) }}</p>
    <ul>
      <li v-for="[side, amount] in both" :key="side"><span class="first__side">{{ word(side) }}</span><strong><ViewFigure :metric="amount" /></strong></li>
      <li v-for="side in sides" :key="side.key ?? 'one'"><span v-if="side.key" class="first__side">{{ word(side.key) }}</span><strong><bdi>{{ nameOf(side.of) }}</bdi></strong><span>{{ side.under }}</span></li>
    </ul>
    <div v-if="way" class="first__acts"><UiButton :variant="mayDecide ? 'primary' : 'secondary'" :to="way">{{ word('openCase') }}</UiButton></div>
    <p class="first__more">{{ tn('enterprise.ties.openSince', one.days) }}</p>
  </Tile>
</template>

<style scoped>
.first p { margin: 0; }
.first p.first__sum { margin-block-start: var(--space-3); font-size: var(--type-5); font-weight: var(--weight-figure); line-height: var(--leading-tight); }
.first__says { font-size: var(--type-2); font-weight: var(--weight-name); line-height: var(--leading-body); }
ul { display: grid; gap: var(--space-3); margin: var(--space-4) 0 0; padding: 0; list-style: none; font-size: var(--type-1); line-height: var(--leading-body); }
li { display: grid; padding-inline-start: var(--space-3); border-inline-start: 3px solid var(--on); overflow-wrap: anywhere; }
li strong { font-size: var(--type-2); font-weight: var(--weight-name); }
.first__acts { margin-block-start: var(--space-4); }
.first p.first__more { margin-block-start: var(--space-3); font-size: var(--type-1); line-height: var(--leading-body); }
</style>
