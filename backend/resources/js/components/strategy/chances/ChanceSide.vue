<script setup>
/*
 * One side of an opportunity as somebody judged it: its name, which is the press that changes it, what was judged, large, and what it stands on
 * where that is not what most of them stand on. A level is drawn on one scale of three; a list has a line for each thing in it.
 */
import { computed } from 'vue';
import { isolateFigures } from '../../figureText.js';
import { runs } from '../../../lib/bilingual.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({
    /** As `sidesOf` reads it. */
    side: { type: Object, required: true },
    mayJudge: { type: Boolean, default: false },
});
defineEmits(['judge']);
const { t, locale } = useI18n();
const word = (key, values) => t(`strategy.chances.says.${key}`, values);
const STEPS = { none: 0, low: 1, partly: 2, medium: 2, high: 3, enough: 3 };
const steps = computed(() => STEPS[props.side.its.level?.value] ?? null);
</script>

<template>
  <div class="side">
    <component :is="mayJudge ? 'button' : 'h3'" class="side__name" :type="mayJudge ? 'button' : null" :aria-label="mayJudge ? word('changeOf', { what: side.name }) : null" @click="mayJudge && $emit('judge', side)">{{ side.name }}</component>
    <p v-if="side.value" class="side__value">{{ isolateFigures(side.value) }}</p>
    <p v-if="side.over" class="side__about">{{ isolateFigures(side.over) }}</p>
    <span v-if="steps !== null" class="side__steps" aria-hidden="true"><i v-for="n in 3" :key="n" :class="{ 'is-on': n <= steps }" /></span>
    <p v-if="side.state" class="side__state">{{ side.state }}</p>
    <blockquote v-if="side.quote" class="side__quote"><bdi :dir="runs(side.quote, locale)">{{ side.quote }}</bdi></blockquote>
    <ul v-if="side.items.length > 0" class="side__items">
      <li v-for="(item, at) in side.items" :key="at"><b v-if="item.level">{{ word(`risk.${item.level}`) }}</b><span><bdi :dir="runs(item.what, locale)">{{ item.what }}</bdi><small v-if="item.answer ?? item.because"><bdi :dir="runs(item.answer ?? item.because, locale)">{{ item.answer ?? item.because }}</bdi></small></span></li>
    </ul>
    <p v-for="line in [side.why, ...side.says].filter(Boolean)" :key="line" class="side__about">{{ isolateFigures(line) }}</p>
  </div>
</template>

<style scoped>
.side { display: grid; grid-template-columns: minmax(0, 1fr); align-content: start; justify-items: start; gap: var(--space-2); }
.side p, .side blockquote { margin: 0; line-height: var(--leading-body); overflow-wrap: anywhere; }
.side__name { margin: 0; padding: 0; min-block-size: 32px;  border: 0; background: none; font: inherit; font-size: var(--type-1); font-weight: var(--weight-name); color: var(--text-2); text-align: start; }
button.side__name { min-block-size: 32px; margin-block: calc(var(--space-1) * -1); cursor: pointer; text-decoration: underline dotted; text-underline-offset: 0.35em; }
button.side__name:hover { color: var(--text); text-decoration-style: solid; }
.side .side__value { font-size: var(--type-4); font-weight: var(--weight-lead); line-height: var(--leading-head); }
.side__steps { display: flex; gap: var(--space-1); inline-size: 100%; max-inline-size: 9rem; }
.side__steps i { flex: 1 1 0; block-size: 8px; border-radius: var(--corner-mark); background: var(--up); }
.side__steps .is-on { background: linear-gradient(var(--teal-lit), var(--teal-hue)); }
.side .side__state { font-size: var(--type-2); font-weight: var(--weight-name); color: var(--amber-ink); }
.side__quote { max-inline-size: 40rem; font-size: var(--type-2); color: var(--text); }
.side__items { display: grid; gap: var(--space-3); margin: 0; padding: 0; list-style: none; font-size: var(--type-2); line-height: var(--leading-body); }
.side__items li { display: flex; flex-wrap: wrap; align-items: baseline; gap: var(--space-1) var(--space-3); }
.side__items b { font-size: var(--type-1); font-weight: var(--weight-name); color: var(--text-2); }
.side__items li > span { flex: 1 1 12rem; min-inline-size: 0; overflow-wrap: anywhere; }
.side__items small { display: block; font-size: var(--type-1); color: var(--text-3); }
.side .side__about { font-size: var(--type-1); color: var(--text-3); }
@media (max-width: 640px) { button.side__name { min-block-size: 44px; margin-block: calc(var(--space-3) * -1); } }
</style>
