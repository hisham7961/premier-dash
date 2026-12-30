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
    /** The change or the outlook in its own words, for the window that asks lies over it. */
    said: { type: String, default: null },
});
/** `chosen`: with the answer that is on record now. */
defineEmits(['chosen']);
const { t, locale } = useI18n();
const auth = useAuthStore();
const center = useStrategyApi();
const word = (key) => t(`strategy.rivals.answers.${key}`);
const METRICS = ['revenue', 'gross_profit', 'margin_percent', 'qty_ordered', 'recurring_revenue'];
/** What is said of every choice stands in a column of its own, so that they are held against each other line by line. */
const says = computed(() => ['downside', 'success'].filter((key) => props.responses.some((one) => sentenceOf(one[key], locale.value))));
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
    <div class="choices" :style="{ '--columns': says.length }">
      <p class="choices__heads" aria-hidden="true"><span /><span v-for="key in says" :key="key">{{ word(key) }}</span></p>
      <ol>
        <li v-for="one in responses" :key="one.key">
          <div class="choices__name"><h3>{{ sentenceOf(one.title, locale) }}</h3><p>{{ sentenceOf(one.what, locale) }}</p></div>
          <p v-for="key in says" :key="key" class="choices__say"><span class="choices__label">{{ word(key) }}</span>{{ isolateFigures(sentenceOf(one[key], locale) ?? '') }}</p>
          <DecisionBar :acts="actsOn(one)" :act="act" :about="said" @done="(answer) => $emit('chosen', answer.data)" />
        </li>
      </ol>
    </div>
  </CenterRegion>
</template>

<style scoped>
.choices ol { display: grid; margin: 0; padding: 0; list-style: none; }
.choices li { display: grid; gap: var(--space-2); padding-block: var(--space-4); }
.choices p { margin: 0; line-height: var(--leading-body); }
.choices h3 { margin: 0 0 var(--space-1); font-size: var(--type-3); line-height: var(--leading-head); font-weight: var(--weight-name); }
.choices__name p { font-size: var(--type-1); color: var(--text-2); }
.choices__say { font-size: var(--type-1); color: var(--text); }
.choices__label { display: block; color: var(--text-3); }
.choices .choices__heads { display: none; font-size: var(--type-1); color: var(--text-3); }
@media (min-width: 1000px) {
  /* One grid for the heads and every choice, so that each head stands over its own column. */
  .choices { display: grid; grid-template-columns: minmax(0, 5fr) repeat(var(--columns), minmax(0, 4fr)) max-content; column-gap: var(--space-5); }
  .choices ol, .choices li, .choices .choices__heads { display: grid; grid-column: 1 / -1; grid-template-columns: subgrid; align-items: center; }
  .choices li { gap: 0 var(--space-5); }
  .choices .choices__heads { padding-block-end: var(--space-2); }
  .choices__label { position: absolute; inline-size: 1px; block-size: 1px; overflow: hidden; clip-path: inset(50%); }
  .choices__say { position: relative; }
}
</style>
