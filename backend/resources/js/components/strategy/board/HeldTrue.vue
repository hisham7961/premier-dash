<script setup>
/*
 * How often each part of the centre was right: a ball for each time, full where it held, hatched where it did not, a ring where neither can be
 * said. A part that has no balls yet says why in its place.
 *
 *     <HeldTrue :parts="[{ key, name, to, value, why, counts: [{ key, name, count }] }]" />
 */
import { computed } from 'vue';
import OpenableName from '../../OpenableName.vue';
import { formatNumber } from '../../../lib/format.js';
import { isolateFigures } from '../../figureText.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({ parts: { type: Array, required: true } });
const { locale } = useI18n();
const MARKS = { within: 'held', right: 'held', reached: 'held', useful: 'held', outside: 'missed', false_alarm: 'missed', wrong: 'missed', missed: 'missed', worse: 'missed' };
const MOST = 24;
const drawn = computed(() => props.parts.map((one) => ({ ...one, counts: one.counts.map((each) => ({ ...each, mark: MARKS[each.key] ?? 'other', n: formatNumber(each.count, { locale: locale.value }), balls: Math.min(MOST, each.count) })) })));
</script>

<template>
  <ul class="held">
    <li v-for="one in drawn" :key="one.key">
      <h3 v-if="one.name"><OpenableName :to="one.to">{{ isolateFigures(one.name) }}</OpenableName></h3>
      <span v-if="one.counts.some(({ count }) => count > 0)" class="held__balls" aria-hidden="true"><template v-for="each in one.counts" :key="each.key"><i v-for="n in each.balls" :key="n" :class="`is-${each.mark}`" /></template></span>
      <p v-if="one.value" class="held__value num">{{ one.value }}</p>
      <p v-if="one.counts.some(({ count }) => count > 0)" class="held__counts"><span v-for="each in one.counts" :key="each.key"><b class="num">{{ each.n }}</b> {{ each.name }}</span></p>
      <p v-if="one.why">{{ isolateFigures(one.why) }}</p>
    </li>
  </ul>
</template>

<style scoped>
.held { display: grid; grid-template-columns: repeat(auto-fit, minmax(min(100%, 15rem), 1fr)); gap: var(--space-5); margin: 0; padding: 0; list-style: none; }
.held li { display: grid; align-content: start; gap: var(--space-3); min-width: 0; }
.held h3 { margin: 0; font-size: var(--type-2); font-weight: var(--weight-name); line-height: var(--leading-head); }
.held p { margin: 0; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-3); }
.held .held__value { font-size: var(--type-4); font-weight: var(--weight-lead); line-height: var(--leading-tight); color: var(--text); }
.held__balls { display: flex; flex-wrap: wrap; gap: var(--space-1); }
.held__balls i { inline-size: 30px; block-size: 30px; border-radius: var(--corner-pill); }
.held .is-held { background: radial-gradient(circle at 35% 30%, var(--teal-lit), var(--teal-deep)); }
.held .is-missed { background: repeating-linear-gradient(135deg, var(--coral-hue) 0 3px, transparent 3px 7px); box-shadow: inset 0 0 0 3px var(--coral-hue); }
.held .is-other { box-shadow: inset 0 0 0 3px var(--rest-lit); }
.held .held__counts { display: grid; gap: 2px; color: var(--text-2); }
.held__counts b { font-size: var(--type-2); font-weight: var(--weight-lead); color: var(--text); }
</style>
