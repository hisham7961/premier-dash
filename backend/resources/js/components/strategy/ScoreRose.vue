<script setup>
/*
 * A score as a leading piece: what it came to in the middle, and round it a petal for each part, as wide as the part counts and as long as it
 * stands. The names of the parts stand beside it with their figures. A part nobody knows is hatched and says why; a score that cannot be worked
 * out keeps its parts and says what is missing.
 *
 *     <ScoreRose :title :score="{ value, coverage, parts: [{ key, weight, value, missing }], blockers, why_none }" :name-of :confidence :notes :grips />
 *
 * `more` of a part (slot, `{ part }`) is what it rests on.
 */
import { computed, ref } from 'vue';
import ConfidenceNote from './ConfidenceNote.vue';
import Rose from '../current/Rose.vue';
import Tile from '../layout/Tile.vue';
import { isolateFigures } from '../figureText.js';
import { pointsOf, sentenceOf, sentencesOf, shareOf } from '../../lib/strategy/words.js';
import { useI18n } from '../../i18n/index.js';

const props = defineProps({
    title: { type: String, required: true },
    period: { type: String, default: null },
    /** Null where nothing was ever worked out: `none` is said instead. */
    score: { type: Object, default: null },
    none: { type: String, default: null },
    nameOf: { type: Function, required: true },
    confidence: { type: Object, default: null },
    /** Sentences under it. */
    notes: { type: Array, default: () => [] },
    grips: { type: Object, default: null },
    size: { type: Number, default: 248 },
});
const { t, locale } = useI18n();
const HUES = ['teal', 'violet', 'azure', 'amber', 'orchid', 'sky', 'coral'];
const near = ref(null);
/** What a part counts for, of all the parts: the weights of a score need not come to a hundred. */
const whole = computed(() => (props.score?.parts ?? []).reduce((sum, { weight }) => sum + Number(weight), 0) || 100);
const parts = computed(() => (props.score?.parts ?? []).map((part, n) => ({ ...part, name: props.nameOf(part.key), hue: HUES[n % HUES.length], says: part.value === null ? sentenceOf(part.missing, locale.value) : pointsOf(part.value, locale.value), counts: pointsOf(String(Math.round((Number(part.weight) / whole.value) * 100)), locale.value) })));
const said = computed(() => [
    props.score?.value === null ? sentenceOf(props.score.why_none, locale.value) : `${t('strategy.parts.coverage.says', { share: shareOf(props.score?.coverage, locale.value) })}.`,
    props.score?.value !== null && parts.value.some(({ value }) => value === null) ? t('strategy.parts.score.note') : null, ...props.notes,
].filter(Boolean).join(' '));
const blockers = computed(() => sentencesOf(props.score?.blockers ?? [], locale.value));
</script>

<template>
  <Tile rank="lead" :title="title" :period="period" :wide="12" :grips="grips">
    <template v-if="$slots.acts" #acts><slot name="acts" /></template>
    <div v-if="score" class="score">
      <Rose v-model:near="near" :label="title" :parts="parts" :hues="HUES" :size="size"><template v-if="score.value !== null"><b class="num score__value">{{ pointsOf(score.value, locale) }}</b><small>{{ t('strategy.parts.score.value') }}</small></template><small v-else>{{ t('strategy.parts.score.notKnown') }}</small></Rose>
      <ul class="score__parts">
        <li v-for="part in parts" :key="part.key" :class="[`hue-${part.hue}`, { 'is-unknown': part.value === null, 'is-near': near === part.key }]" @pointerenter="near = part.key" @pointerleave="near = null">
          <i aria-hidden="true" /><div><span>{{ part.name }}</span><small>{{ isolateFigures(t('strategy.parts.score.counts', { n: part.counts })) }}<template v-if="part.value === null && !$slots.part">. {{ part.says }}</template></small><slot name="part" :part="part" /></div><b v-if="part.value !== null" class="num">{{ part.says }}</b>
        </li>
      </ul>
    </div>
    <p v-else class="score__none">{{ none }}</p>
    <template v-if="score" #foot>
      <p v-for="one in blockers" :key="one" class="score__stops"><b>{{ t('strategy.parts.score.blockers') }}:</b> {{ isolateFigures(one) }}</p>
      <p class="score__note">{{ isolateFigures(said) }}</p>
      <ConfidenceNote v-if="confidence" :confidence="confidence" />
      <slot />
    </template>
  </Tile>
</template>

<style scoped>
.score { display: flex; flex-wrap: wrap; align-items: center; justify-content: center; gap: var(--space-5) var(--space-6); margin-block: auto; }
.score__value { font-size: var(--type-5); font-weight: var(--weight-lead); }
.score small { font-size: var(--type-0); color: var(--text-3); }
.score__parts { flex: 1 1 15rem; display: grid; gap: var(--space-3); margin: 0; padding: 0; list-style: none; }
.score__parts li { display: grid; grid-template-columns: 14px minmax(0, 1fr) auto; align-items: center; gap: var(--space-3); font-size: var(--type-2); line-height: var(--leading-head); }
.score__parts i { inline-size: 14px; block-size: 14px; border-radius: var(--corner-mark); background: var(--hue); }
.score__parts .is-unknown { color: var(--text-2); }
.score__parts .is-unknown i { background: repeating-linear-gradient(135deg, var(--text-3) 0 1.5px, transparent 1.5px 4px); }
.score__parts li > div > span { font-weight: var(--weight-word); }
.score__parts small { display: block; }
.score__parts b { font-size: var(--type-3); font-weight: var(--weight-figure); }
.score__parts .is-near > div > span { text-decoration: underline; }
.score__none { margin: auto 0; max-width: 34rem; font-size: var(--type-2); line-height: var(--leading-body); color: var(--text-2); }
.score__note, .score__stops { margin: 0; max-width: 46rem; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-3); }
.score__stops { color: var(--text); }
.score__stops b { font-weight: var(--weight-name); }
</style>
