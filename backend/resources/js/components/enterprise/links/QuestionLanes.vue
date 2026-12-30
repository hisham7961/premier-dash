<script setup>
/*
 * Every open question as two circles on the lane of its kind, as large as the money that hangs on it, those with the most first:
 * where answering is worth most is seen before any row is read. A press brings a question to hand, a lane narrows the rows.
 * What no question is asked about is one line, and a question on another page is a figure at the end of its lane.
 */
import { computed } from 'vue';
import Twins from '../../marks/Twins.vue';
import { asked, hueOfKind } from '../../../lib/enterprise/things.js';
import { formatDecimal } from '../../../lib/money.js';
import { formatNumber } from '../../../lib/format.js';
import { inOneLine } from '../../../lib/bilingual.js';
import { sentenceOf } from '../../../lib/strategy/words.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({
    questions: { type: Array, required: true },
    kinds: { type: Array, required: true },
    /** The kind the rows are narrowed to, the question in hand, and those the list still holds. */
    kind: { type: String, default: '' },
    inHand: { type: [Number, String], default: null },
    held: { type: Array, required: true },
});
const emit = defineEmits(['kind', 'take']);
const { t, locale } = useI18n();
const word = (key, values) => t(`enterprise.links.${key}`, values);
const say = (one) => sentenceOf(one, locale.value);
const n = (value) => formatNumber(value, { locale: locale.value });

const most = computed(() => props.questions.reduce((found, { worth }) => {
    if (worth?.state === 'ok') found.set(worth.currency, Math.max(found.get(worth.currency) ?? 0, Number(worth.value)));

    return found;
}, new Map()));
const sizeOf = ({ worth }) => (worth?.state === 'ok' && most.value.get(worth.currency) > 0 ? Math.round(14 + 42 * Math.sqrt(Number(worth.value) / most.value.get(worth.currency))) : 14);
const lanes = computed(() => props.kinds.filter(({ open, key }) => open > 0 || key === props.kind).map((lane) => {
    const own = props.questions.filter(({ kind }) => kind === lane.key).map((one) => ({ one, size: sizeOf(one), says: inOneLine([asked(one, t, locale.value), one.worth?.state === 'ok' ? `${formatDecimal(one.worth.value, { decimals: one.worth.decimals ?? 2, locale: locale.value })} ${one.worth.currency}` : word('lanes.hollow'), one.against.length > 0 ? word('lanes.against') : null].filter(Boolean), locale.value) }));

    return { ...lane, name: say(lane.title), hue: hueOfKind(lane.key), own, more: Math.max(0, lane.open - own.length), most: Math.max(0, ...own.map(({ one, size }) => (one.worth ? size : 0))) };
}).sort((one, other) => other.most - one.most));
const quiet = computed(() => props.kinds.filter(({ open, key }) => open === 0 && key !== props.kind).map(({ title }) => say(title)));
</script>

<template>
  <ul class="lanes" :aria-label="word('waitingFact')">
    <li v-for="lane in lanes" :key="lane.key" :class="{ 'steps-back': kind !== '' && kind !== lane.key }">
      <button type="button" class="lanes__name" :aria-pressed="kind === lane.key" @click="emit('kind', kind === lane.key ? '' : lane.key)"><span>{{ lane.name }}</span>{{ ' ' }}<b class="num">{{ n(lane.open) }}</b></button>
      <div class="lanes__own">
        <button v-for="{ one, size, says } in lane.own" :key="one.id" type="button" class="lanes__one" :class="{ 'is-in-hand': one.id === inHand, 'steps-back': !held.includes(one.id) }" :aria-pressed="one.id === inHand" :aria-label="says" :title="says" @click="emit('take', one.id)">
          <Twins :sure="one.sureness.key" :size="size" :hue="lane.hue" :against="one.against.length > 0" :unknown="one.worth?.state !== 'ok'" />
        </button>
        <span v-if="lane.more > 0 && lane.own.length > 0" class="lanes__more">{{ word('lanes.more', { n: n(lane.more) }) }}</span>
      </div>
    </li>
  </ul>
  <p v-if="quiet.length > 0" class="lanes__quiet">{{ word('lanes.none', { kinds: inOneLine(quiet, locale) }) }}</p>
</template>

<style scoped>
.lanes { display: grid; margin: 0; padding: 0; list-style: none; }
.lanes > li { display: grid; grid-template-columns: 132px minmax(0, 1fr); align-items: center; gap: var(--space-3); padding-block: var(--space-2); }
.lanes__name { display: flex; align-items: baseline; justify-content: space-between; gap: var(--space-2); min-block-size: 40px; padding: var(--space-2) var(--space-3); margin-inline-start: calc(var(--space-3) * -1); border: 0; border-radius: var(--corner-pill); background: none; color: var(--text); font: inherit; font-size: var(--type-2); text-align: start; cursor: pointer; }
.lanes__name b { font-size: var(--type-3); font-weight: var(--weight-lead); }
.lanes__name:hover, .lanes__name[aria-pressed='true'] { background: var(--up); }
.lanes__own { display: flex; flex-wrap: wrap; align-items: center; gap: var(--space-1) var(--space-2); }
.lanes__one { display: grid; place-items: center; min-inline-size: 40px; min-block-size: 40px; padding: var(--space-1) var(--space-2); border: 0; border-radius: var(--corner-pill); background: none; cursor: pointer; transition: opacity var(--time-quick); }
.lanes__one:hover { background: var(--up); }
.lanes__one.is-in-hand { box-shadow: inset 0 0 0 2px var(--lime-hue); }
.lanes__name:focus-visible, .lanes__one:focus-visible { outline: 2px solid var(--signal-ink); outline-offset: 2px; }
/* The drawing steps back; the name of the lane and its count stay to be read. */
.lanes > .steps-back .lanes__own, .lanes__one.steps-back { opacity: .4; }
.lanes > .steps-back .lanes__one.steps-back { opacity: 1; }
.steps-back .lanes__name, .steps-back .lanes__name b { color: var(--text-3); }
.lanes__more, .lanes__quiet { font-size: var(--type-1); color: var(--text-2); }
.lanes__quiet { margin: var(--space-4) 0 0; }
@media (max-width: 640px) { .lanes > li { grid-template-columns: minmax(0, 1fr); gap: 0; } .lanes__name { justify-content: flex-start; } .lanes__own { gap: 0; margin-inline-start: calc(var(--space-2) * -1); } }
</style>
