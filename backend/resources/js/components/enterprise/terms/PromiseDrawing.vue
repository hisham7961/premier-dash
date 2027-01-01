<script setup>
/*
 * A promise as its kind has it. Steps are columns, full as far as was counted and hatched where nobody has come yet; days are a dot each, those
 * that earn something for paying early set apart; a least is a bar of what was counted towards it; what grows with every week is a stair up to
 * its cap; what lies between a least and a most is a bar from the one to the other with the amount marked on it; a share of the time or of an
 * amount is so many of a hundred. A kind that is a word alone has no drawing (`hasDrawing`).
 */
import { computed } from 'vue';
import DotCount from '../../layout/DotCount.vue';
import Hundred from '../../marks/Hundred.vue';
import Stretch from '../../marks/Stretch.vue';
import { drawingOf } from '../../../lib/enterprise/promises.js';
import { useTermSays } from '../../../lib/enterprise/termSays.js';

const props = defineProps({
    term: { type: Object, required: true },
    /** What was counted in the days that run now, where the server reckons it. */
    period: { type: Object, default: null },
    /** `violet` for what comes in, `coral` for what goes out, or the ink of the block it stands on. */
    hue: { type: String, default: 'violet' },
    inked: { type: Boolean, default: false },
});
const { word, share, reached, gives, lasts } = useTermSays();
const its = computed(() => drawingOf(props.term, props.period));
const label = computed(() => props.term.body.percent ? share(props.term.body.percent) : '');
</script>

<template>
  <div v-if="its" class="promise" :class="[`promise--${its.form}`, inked ? 'is-inked' : `hue-${hue}`]">
    <ol v-if="its.form === 'steps'" :style="{ '--n': its.steps.length }">
      <li v-for="(one, at) in its.steps" :key="at" :style="{ '--high': `${one.high}%` }">
        <div class="promise__stand">
          <p class="promise__gives num">{{ gives(term, one.step) }}</p>
          <span v-if="inked" class="promise__ink" aria-hidden="true" /><Stretch v-else class="promise__column" :look="one.isReached ? 'full' : 'open'" :hue="hue" :round="8" />
        </div>
        <p class="promise__from">{{ word(one.step.is_over ? 'above' : 'fromStep', { from: `\u2068${reached(term, one.step.from)}\u2069` }) }}</p>
      </li>
    </ol>
    <div v-else-if="its.form === 'grows'" class="promise__grows" aria-hidden="true"><span v-for="(high, at) in its.heights" :key="at" :class="{ 'is-cap': at === its.heights.length - 1 }" :style="{ blockSize: `${high}%` }" /></div>
    <template v-else-if="its.form === 'days'">
      <span class="promise__dots" role="img" :aria-label="lasts(term.body.days)"><i v-for="n in its.days" :key="n" :class="{ 'is-early': n <= its.early }" /></span>
      <p v-if="its.early" class="promise__key"><i class="is-early" aria-hidden="true" />{{ word('early', { percent: share(term.body.early_percent), days: lasts(term.body.early_days) }) }}</p>
    </template>
    <div v-else-if="its.form === 'least'" class="promise__least" aria-hidden="true"><Stretch v-if="its.share > 0" :hue="hue" :style="{ flex: `0 0 ${its.share}%` }" /><Stretch v-if="its.share < 100" look="open" :hue="hue" /></div>
    <div v-else-if="its.form === 'between'" class="promise__between" aria-hidden="true">
      <span class="promise__under" :style="{ inlineSize: `${its.from}%` }" /><span class="promise__band" /><i v-if="its.at !== null" :style="{ insetInlineStart: `${its.at}%` }" />
    </div>
    <Hundred v-else-if="its.form === 'share'" :value="its.value" :label="label" :hue="inked ? 'chalk' : hue" :across="25" />
    <DotCount v-else-if="its.form === 'count'" :count="its.count" :hue="hue" />
  </div>
</template>

<style scoped>
.promise { inline-size: 100%; }
.promise p { margin: 0; }
.promise ol { display: grid; grid-template-rows: minmax(0, 1fr) auto; grid-template-columns: repeat(var(--n), minmax(0, 1fr)); column-gap: var(--space-2); block-size: var(--promise, 210px); margin: 0; padding: 0; list-style: none; }
/* All columns stand on one ground, however many lines the words under them take. */
.promise li { display: grid; grid-template-rows: subgrid; grid-row: span 2; min-inline-size: 0; }
.promise__stand { display: flex; flex-direction: column; justify-content: flex-end; min-block-size: 0; }
.promise__column, .promise__ink { flex: 0 1 var(--high); min-block-size: 10px; inline-size: 100%; }
.promise__ink { background: currentcolor; border-radius: var(--corner-mark); opacity: .85; }
.promise .promise__gives { margin-block-end: var(--space-1); font-size: var(--type-3); font-weight: var(--weight-figure); line-height: var(--leading-head); }
.promise .promise__from { margin-block-start: var(--space-2); font-size: var(--type-1); line-height: var(--leading-head); color: var(--text-2); }
.is-inked .promise .promise__from { color: inherit; }
.promise__grows { display: flex; align-items: flex-end; gap: var(--space-1); block-size: 150px; }
.promise__grows span { flex: 1 1 0; min-block-size: 4px; background: var(--hue, currentcolor); border-radius: var(--corner-mark); opacity: .7; }
.promise__grows .is-cap { opacity: 1; }
.promise__dots { display: grid; grid-template-columns: repeat(auto-fill, minmax(26px, 1fr)); gap: var(--space-2); }
.promise__dots i { aspect-ratio: 1; background: var(--hue, currentcolor); border-radius: 50%; opacity: .4; }
.promise__dots .is-early, .promise__key i { background: var(--hue, currentcolor); opacity: 1; }
.promise__key { display: flex; align-items: center; gap: var(--space-2); font-size: var(--type-1); color: var(--text-2); }
.promise .promise__key { margin-block-start: var(--space-4); }
.promise__key i { inline-size: 12px; block-size: 12px; border-radius: 50%; }
.promise__least { display: flex; gap: var(--space-1); block-size: 72px; }
.promise__between { position: relative; display: flex; gap: var(--space-1); block-size: 72px; }
.promise__between span { background: var(--hue, currentcolor); border-radius: var(--corner-mark); }
.promise__under { flex: none; opacity: .25; }
.promise__band { flex: 1 1 0; }
.promise__between i { position: absolute; inset-block: calc(-1 * var(--space-2)); inline-size: 4px; background: var(--text); border-radius: var(--corner-mark); }
</style>
