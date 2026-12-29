<script setup>
/* What could be done about it, doing nothing first, each with what speaks against it and how one would see that it worked. Choosing one opens a task and changes nothing by itself. */
import { computed } from 'vue';
import CenterRegion from '../CenterRegion.vue';
import DecisionBar from '../DecisionBar.vue';
import { isolateFigures } from '../../figureText.js';
import { sentenceOf } from '../../../lib/strategy/words.js';
import { useAuthStore } from '../../../stores/auth.js';
import { useI18n } from '../../../i18n/index.js';
import { useStrategyApi } from '../../../composables/useStrategyView.js';

const props = defineProps({
    responses: { type: Array, required: true },
    /** `{ change: 3 }` or `{ outlook: 3 }` */
    about: { type: Object, required: true },
    suppose: { type: Object, default: null },
});
/** `chosen`: with the answer that is on record now. */
defineEmits(['chosen']);
const { t, locale } = useI18n();
const auth = useAuthStore();
const center = useStrategyApi();
const word = (key) => t(`strategy.rivals.answers.${key}`);
const METRICS = ['revenue', 'gross_profit', 'margin_percent', 'qty_ordered', 'recurring_revenue'];
const factsOf = (one) => ['downside', 'success'].map((key) => ({ key, label: word(key), value: sentenceOf(one[key], locale.value) })).filter(({ value }) => value);
const metrics = computed(() => METRICS.map((value) => ({ value, label: word(`metrics.${value}`) })));
const actsOn = (one) => (!auth.can('strategy.prepare') ? [] : [{
    key: one.key, label: word('choose'), title: sentenceOf(one.title, locale.value), body: word('chooseNote'), action: word('choose'), said: word('chosen'),
    fields: [
        { key: 'because', type: 'long', label: word('because'), required: true },
        { key: 'success', type: 'long', label: word('success'), hint: sentenceOf(one.success, locale.value) },
        { key: 'metric', type: 'choice', label: word('metric'), hint: word('metricHint'), options: metrics.value, start: one.metric ?? '' },
        { key: 'review_on', type: 'date', label: word('reviewOn'), required: true, hint: word('reviewOnHint') },
    ],
}]);
const act = (chosen, body) => center.post('/rival-responses', { ...props.about, chosen, ...body, ...(props.suppose ? { suppose: [{ volume: 0, price: 0 }, { volume: Number(props.suppose.volume), price: Number(props.suppose.price ?? 0) }] } : {}) });
</script>

<template>
  <CenterRegion :title="word('title')" :subtitle="word('note')">
    <ol class="choices">
      <li v-for="one in responses" :key="one.key">
        <h3>{{ sentenceOf(one.title, locale) }}</h3>
        <p>{{ sentenceOf(one.what, locale) }}</p>
        <dl><div v-for="fact in factsOf(one)" :key="fact.key"><dt>{{ fact.label }}</dt><dd>{{ isolateFigures(fact.value) }}</dd></div></dl>
        <DecisionBar :acts="actsOn(one)" :act="act" @done="(answer) => $emit('chosen', answer.data)" />
      </li>
    </ol>
  </CenterRegion>
</template>

<style scoped>
.choices { display: grid; gap: var(--space-2); margin: 0; padding: 0; list-style: none; }
.choices li { display: flex; flex-direction: column; gap: var(--space-2); padding: var(--space-4) var(--space-5); border-radius: var(--corner-inner); background: var(--up); }
.choices li > :last-child { margin-block-start: auto; }
.choices h3 { margin: 0; font-size: var(--type-3); line-height: var(--leading-head); font-weight: var(--weight-name); }
.choices p { margin: 0; font-size: var(--type-2); line-height: var(--leading-body); }
.choices dl { display: grid; gap: var(--space-2); margin: 0; font-size: var(--type-1); line-height: var(--leading-body); }
.choices dt { color: var(--text-3); }
.choices dd { margin: 0; }
@media (min-width: 720px) { .choices { grid-template-columns: repeat(2, minmax(0, 1fr)); } }
@media (min-width: 1200px) { .choices { grid-template-columns: repeat(6, minmax(0, 1fr)); } .choices li { grid-column: span 2; } .choices li:nth-last-child(2):nth-child(3n + 1), .choices li:nth-last-child(1):nth-child(3n + 2) { grid-column: span 3; } }
</style>
