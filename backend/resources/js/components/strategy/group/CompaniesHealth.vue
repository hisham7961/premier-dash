<script setup>
/*
 * How healthy each company is: a half ring for each of two, a bar of a hundred for each of more, and in a hand. What it reached is full. Each is reckoned by the measure of its
 * own kind of business, which stands under it, so two that stand beside each other are never put in an order.
 */
import { computed } from 'vue';
import Dial from '../../marks/Dial.vue';
import OpenableName from '../../OpenableName.vue';
import { formatDate } from '../../../lib/format.js';
import { isolateFigures } from '../../figureText.js';
import { pageOf } from '../../../lib/strategy/group.js';
import { pointsOf, sentenceOf, shareOf } from '../../../lib/strategy/words.js';
import { useI18n } from '../../../i18n/index.js';
import { useNarrow } from '../../../composables/useNarrow.js';

const props = defineProps({
    /** As `healthsOf` gives them. */
    healths: { type: Array, required: true },
    /** What a company is called. */
    called: { type: Function, required: true },
    /** The companies that are only planned. */
    planned: { type: Array, default: () => [] },
});
const { t, locale } = useI18n();
const word = (key, values) => t(`strategy.group.stand.${key}`, values);
const SIZE = 370;
const narrow = useNarrow('row');
const isRows = computed(() => narrow.value || props.healths.length > 2);
/** The server names the kind of business in brackets after the name of the figure. */
const kindOf = (title) => /\(([^()]+)\)\s*$/.exec(sentenceOf(title, locale.value) ?? '')?.[1] ?? null;
const all = computed(() => props.healths.map((one) => ({
    id: one.id, name: props.called(one.id), isPlanned: props.planned.includes(one.id), kind: one.isKnown ? kindOf(one.title) : null,
    value: one.isKnown ? one.fact.value : null, said: one.isKnown ? pointsOf(one.fact.value, locale.value) : null,
    to: one.fact?.link ? pageOf(one.fact.link, one.id) : null,
    why: one.isKnown ? null : sentenceOf(one.why, locale.value) ?? t('strategy.parts.notKnown'),
    about: one.isKnown ? [
        sentenceOf(one.fact.why_none, locale.value),
        one.fact.coverage !== null && Number(one.fact.coverage) < 100 ? t('strategy.parts.coverage.says', { share: shareOf(one.fact.coverage, locale.value) }) : null,
        one.fact.as_of ? t('strategy.group.lines.asOf', { day: formatDate(one.fact.as_of, locale.value) }) : null,
    ].filter(Boolean) : [],
})));
</script>

<template>
  <ul class="healths" :class="{ 'healths--rows': isRows }">
    <li v-for="one in all" :key="one.id">
      <h3><OpenableName :to="pageOf('/strategy/knowledge', one.id)"><bdi>{{ one.name }}</bdi></OpenableName><small v-if="one.isPlanned">{{ t('strategy.group.lines.isPlanned') }}</small></h3>
      <template v-if="isRows">
        <OpenableName v-if="one.said !== null" :to="one.to" class="healths__value"><b>{{ isolateFigures(one.said) }}</b></OpenableName>
        <span class="healths__bar" aria-hidden="true"><i v-if="one.value !== null" :style="{ inlineSize: `${Math.min(100, Math.max(0, Number(one.value)))}%` }" /></span>
      </template>
      <Dial v-else :value="one.value" hue="teal" :size="SIZE" :thick="44" :label="isolateFigures(one.said === null ? word('noHealth', { company: one.name }) : word('healthOf', { company: one.name, value: one.said }))">
        <OpenableName v-if="one.said !== null" :to="one.to" class="healths__value"><b>{{ isolateFigures(one.said) }}</b></OpenableName>
      </Dial>
      <div class="healths__about">
        <p v-if="one.why" class="healths__kind"><OpenableName :to="one.to">{{ isolateFigures(one.why) }}</OpenableName></p>
        <p v-if="one.kind" class="healths__kind">{{ one.kind }}</p>
        <p v-for="line in one.about" :key="line">{{ isolateFigures(line) }}</p>
      </div>
    </li>
  </ul>
</template>

<style scoped>
.healths { display: grid; grid-auto-flow: column; grid-auto-columns: minmax(0, 1fr); align-content: center; gap: var(--space-5); block-size: 100%; margin: 0; padding: 0; list-style: none; }
.healths li { display: grid; align-content: start; justify-items: center; gap: var(--space-1); min-width: 0; text-align: center; }
.healths h3 { display: grid; align-content: end; min-block-size: 2.6em; max-inline-size: 24ch; margin: 0 0 var(--space-3); font-size: var(--type-3); font-weight: var(--weight-name); line-height: var(--leading-head); overflow-wrap: anywhere; }
.healths h3 small { font-size: var(--type-1); font-weight: var(--weight-text); color: var(--text-3); }
.healths p { margin: 0; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-3); }
.healths__about { margin-block-start: var(--space-2); }
.healths .healths__kind { font-size: var(--type-2); color: var(--text-2); }
.healths__value b { font-size: var(--type-7); font-weight: var(--weight-lead); line-height: var(--leading-tight); }
.healths--rows { grid-auto-flow: row; gap: var(--space-6); }
.healths--rows li { grid-template-columns: minmax(0, 1fr) auto; align-items: end; justify-items: start; gap: var(--space-1) var(--space-4); text-align: start; }
.healths--rows h3 { min-block-size: 0; max-inline-size: none; margin: 0; }
.healths--rows .healths__value b { font-size: var(--type-6); }
.healths__bar { grid-column: 1 / -1; display: block; inline-size: 100%; block-size: 24px; border-radius: var(--corner-pill); background: color-mix(in srgb, var(--ring-rest) 55%, transparent); }
.healths__bar i { display: block; min-inline-size: 12px; block-size: 100%; border-radius: var(--corner-pill); background: linear-gradient(to right, var(--teal-deep), var(--teal-lit)); }
[dir='rtl'] .healths__bar i { background: linear-gradient(to left, var(--teal-deep), var(--teal-lit)); }
.healths--rows .healths__about { grid-column: 1 / -1; display: flex; flex-wrap: wrap; align-items: baseline; gap: 0 var(--space-4); margin: 0; }
</style>
