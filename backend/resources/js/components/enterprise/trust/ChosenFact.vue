<script setup>
/*
 * One kind of data beside the threads of all of them: what counts for it and what could, how that choice stands and on which days, and the step to
 * another one. On lime for whoever may ask for a change now; where nobody may, or no source tells of it, the piece only says so.
 */
import { computed } from 'vue';
import ApprovalsLink from '../ApprovalsLink.vue';
import Tile from '../../layout/Tile.vue';
import UiButton from '../../UiButton.vue';
import { isolateFigures } from '../../figureText.js';
import { named } from '../../../lib/enterprise/named.js';
import { onSignal } from '../../../lib/signal.js';
import { sentenceOf } from '../../../lib/strategy/words.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({
    fact: { type: Object, required: true },
    /** The words of the days a choice holds on, or null for all of them. */
    daysOf: { type: Function, required: true },
    grips: { type: Object, default: () => ({}) },
});
defineEmits(['change']);
const { t, locale } = useI18n();
const word = (key, values) => t(`enterprise.trust.${key}`, values);
const say = (one) => sentenceOf(one, locale.value);
const name = computed(() => say(props.fact.title));
const mayChange = computed(() => props.fact.may_propose && props.fact.is_told);
const counted = computed(() => new Set((props.fact.now?.origins ?? []).map(({ value }) => value)));
/** What counts first; what is no choice any more and still counts stands with it. */
const sources = computed(() => [...(props.fact.now?.origins ?? []), ...props.fact.choices.filter(({ value }) => !counted.value.has(value))].map((one) => ({ key: one.value, name: say(one.title), counts: counted.value.has(one.value) })));
const waits = computed(() => props.fact.history.some(({ state }) => state === 'proposed'));
/** The days ahead or behind on which somebody else counts. */
const others = computed(() => (props.fact.days.length < 2 ? [] : props.fact.days.map((one, nth) => ({ key: nth, days: props.daysOf(one), who: one.origins.map(({ title }) => named(say(title))).join(locale.value === 'ar' ? '، ' : ', ') || word('nobody') })).filter(({ days }) => days)));
</script>

<template>
  <Tile v-bind="onSignal(mayChange)" class="fact" :title="word('whoseCount')" :wide="12" :grips="grips">
    <p class="fact__name">{{ isolateFigures(name) }}</p>
    <p v-if="fact.is_told && fact.now" class="fact__stands">{{ say(fact.now.standing) }}</p>
    <p v-if="fact.now?.is_approved && daysOf(fact.now)">{{ isolateFigures(daysOf(fact.now)) }}</p>
    <p v-if="!fact.is_told">{{ word('notTold') }}</p>
    <p v-if="sources.length === 0" class="fact__quiet">{{ word('nobodyChose') }}</p>
    <ul v-else :aria-label="word('sourcesOf')"><li v-for="one in sources" :key="one.key" :class="{ 'is-counted': one.counts }"><i aria-hidden="true" /><span><bdi>{{ one.name }}</bdi><span v-if="one.counts" class="sr-only">, {{ word('countsHere') }}</span><span v-else class="fact__quiet">{{ word('countsNot') }}</span></span></li></ul>
    <dl v-if="others.length > 0"><dt>{{ word('onWhichDays') }}</dt><dd v-for="one in others" :key="one.key">{{ isolateFigures(one.days) }}: {{ isolateFigures(one.who) }}</dd></dl>
    <p v-if="waits" class="fact__waits">{{ word('waitsElsewhere') }}</p>
    <div v-if="mayChange" class="fact__acts"><ApprovalsLink v-if="waits" act /><UiButton :variant="waits ? 'secondary' : 'primary'" @click="$emit('change', fact)">{{ word('change') }}</UiButton></div>
  </Tile>
</template>

<style scoped>
.fact { scroll-margin-block-start: 128px; }
.fact p { margin: 0; font-size: var(--type-2); line-height: var(--leading-body); overflow-wrap: anywhere; }
.fact p.fact__name { margin-block: var(--space-3) var(--space-1); font-size: var(--type-5); font-weight: var(--weight-lead); line-height: var(--leading-head); }
.fact p.fact__stands { font-weight: var(--weight-name); }
.fact p.fact__waits { margin-block-start: var(--space-4); font-weight: var(--weight-name); }
.fact .fact__quiet { font-size: var(--type-1); font-weight: var(--weight-text); }
.fact ul { display: grid; gap: var(--space-3); margin: var(--space-5) 0 0; padding: 0; list-style: none; }
.fact li { display: grid; grid-template-columns: 18px minmax(0, 1fr); gap: var(--space-2); font-size: var(--type-2); line-height: var(--leading-body); overflow-wrap: anywhere; }
.fact li > span { display: grid; justify-items: start; }
.fact li.is-counted { font-weight: var(--weight-name); }
.fact li i { box-sizing: border-box; inline-size: 14px; block-size: 14px; margin-block-start: var(--space-1); border: 2px dashed currentcolor; border-radius: var(--corner-pill); }
.fact li.is-counted i { border: 0; background: currentcolor; }
.fact dl { margin: var(--space-4) 0 0; font-size: var(--type-1); line-height: var(--leading-body); }
.fact dt { font-weight: var(--weight-name); }
.fact dd { margin: 0; }
.fact__acts { display: flex; flex-wrap: wrap; gap: var(--space-2); margin-block-start: var(--space-5); }
</style>
