<script setup>
/* What could be done about it, doing nothing first, each with what speaks against it and how one would see that it worked. Choosing one opens a task and changes nothing by itself. */
import { computed } from 'vue';
import { useRouter } from 'vue-router';
import CenterRegion from '../CenterRegion.vue';
import DecisionBar from '../DecisionBar.vue';
import FactList from '../../legal/FactList.vue';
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
const { t, locale } = useI18n();
const auth = useAuthStore();
const center = useStrategyApi();
const router = useRouter();
const word = (key) => t(`strategy.rivals.answers.${key}`);
const METRICS = ['revenue', 'gross_profit', 'margin_percent', 'qty_ordered', 'recurring_revenue'];
const factsOf = (one) => ['downside', 'success'].map((key) => ({ key, label: word(key), value: sentenceOf(one[key], locale.value), sentence: true }));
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
const done = (answer) => { if (answer?.data) router.push(`/strategy/changes?view=answers&response=${answer.data.id}`); };
</script>

<template>
  <CenterRegion :title="word('title')" :subtitle="word('note')">
    <ol class="choices">
      <li v-for="one in responses" :key="one.key">
        <h3>{{ sentenceOf(one.title, locale) }}</h3>
        <p>{{ sentenceOf(one.what, locale) }}</p>
        <FactList :facts="factsOf(one)" />
        <DecisionBar :acts="actsOn(one)" :act="act" @done="done" />
      </li>
    </ol>
  </CenterRegion>
</template>

<style scoped>
.choices { margin: 0; padding: 0; list-style: none; background: var(--surface); border: 1px solid var(--border); border-radius: var(--radius-lg); }
.choices li { display: grid; gap: 6px; padding: 14px 16px; }
.choices li + li { border-block-start: 1px solid var(--border); }
.choices h3 { margin: 0; font-size: 14.5px; line-height: 1.6; font-weight: 650; }
.choices p { margin: 0; max-width: 46rem; font-size: 14px; line-height: 1.7; }
</style>
