<script setup>
/*
 * Cases whose amounts stand on both sides of each other, a line for the two: what is expected, the amount once, and what was seen. They are
 * laid together because the amounts are the same, and stay two cases until somebody ties them.
 */
import { ref } from 'vue';
import OpenableLink from '../../legal/OpenableLink.vue';
import Stretch from '../../marks/Stretch.vue';
import UiButton from '../../UiButton.vue';
import ViewFigure from '../ViewFigure.vue';
import { asWritten, inOneLine } from '../../../lib/bilingual.js';
import { useI18n } from '../../../i18n/index.js';

defineProps({ pairs: { type: Array, required: true }, to: { type: Function, required: true }, nameOf: { type: Function, required: true } });
const near = defineModel('near', { type: Array, default: () => [] });
const { t, tn, locale } = useI18n();
const word = (key, values) => t(`enterprise.ties.${key}`, values);
const MOST = 4;
const all = ref(false);
const SIDES = ['expected', 'seen'];
const under = (one) => inOneLine([asWritten(one.about.place), tn('enterprise.ties.days', one.days)], locale.value);
const leave = () => { near.value = []; };
/** Both stand out in the drawing above while one of the two is looked at. */
const pointedAt = ({ expected, seen }) => { const point = () => { near.value = [expected.id, seen.id]; }; return { pointerenter: point, focusin: point, pointerleave: leave, focusout: leave }; };
</script>

<template>
  <section class="facings" :aria-label="word('bothSides')">
    <header><h3>{{ word('bothSides') }}</h3><p>{{ word('notClaimed') }}</p></header>
    <ul>
      <li v-for="pair in all ? pairs : pairs.slice(0, MOST)" :key="pair.expected.id" v-on="pointedAt(pair)">
        <div v-for="side in SIDES" :key="side" :class="`is-${side}`">
          <span class="sr-only">{{ word(side === 'seen' ? 'observed' : 'expected') }}</span>
          <OpenableLink :to="to(pair[side])"><bdi>{{ nameOf(pair[side]) }}</bdi></OpenableLink>
          <span>{{ under(pair[side]) }}</span>
        </div>
        <div class="facings__sum">
          <strong><ViewFigure :metric="{ ...pair.expected.difference, value: String(pair.expected.difference.value).replace(/^-/, '') }" /></strong>
          <span class="facings__band" aria-hidden="true"><Stretch hue="coral" :round="4" /><Stretch hue="azure" :round="4" /></span>
        </div>
      </li>
    </ul>
    <UiButton v-if="pairs.length > MOST" size="sm" variant="ghost" @click="all = !all">{{ all ? word('showFewer') : word('showMore', { n: pairs.length - MOST }) }}</UiButton>
  </section>
</template>

<style scoped>
.facings { padding: var(--space-5); border-radius: var(--corner-tile); background: var(--table-ground, var(--tile)); }
header { display: grid; gap: var(--space-1); margin-block-end: var(--space-3); }
h3, header p { margin: 0; }
h3 { font-size: var(--type-2); font-weight: var(--weight-name); }
header p { font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-2); }
ul { margin: 0; padding: 0; list-style: none; }
li { display: grid; grid-template-columns: minmax(0, 1fr) 260px minmax(0, 1fr); grid-template-areas: 'expected sum seen'; align-items: center; gap: var(--space-1) var(--space-5); padding-block: var(--space-3); border-block-start: 1px solid var(--line); font-size: var(--type-1); line-height: var(--leading-body); }
.is-expected { grid-area: expected; }
.is-seen { grid-area: seen; }
.is-expected, .is-seen { display: grid; justify-items: start; color: var(--text-2); overflow-wrap: anywhere; }
li a { display: inline-flex; align-items: center; min-block-size: 32px; font-size: var(--type-2); font-weight: var(--weight-name); color: var(--text); text-decoration-line: underline; text-decoration-color: var(--line); text-underline-offset: 4px; }
.facings__sum { grid-area: sum; display: grid; gap: var(--space-1); text-align: center; }
.facings__sum strong { font-size: var(--type-3); font-weight: var(--weight-figure); }
.facings__band { display: grid; grid-template-columns: 1fr 1fr; gap: var(--space-1); block-size: 10px; }
.facings__band > * { block-size: 10px; }
@media (max-width: 760px) {
    .facings { padding: var(--space-4); }
    li { grid-template-columns: repeat(2, minmax(0, 1fr)); grid-template-areas: 'sum sum' 'expected seen'; gap: var(--space-2) var(--space-4); padding-block: var(--space-4); }
    .is-seen { justify-items: end; text-align: end; }
}
</style>
