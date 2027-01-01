<script setup>
/* A result as its own page tells it, where another is judged beside it: what it says first, what is not known, and its parts. */
import { computed } from 'vue';
import ResultOpens from '../work/ResultOpens.vue';
import ResultRest from '../work/ResultRest.vue';
import Untold from '../../ui/Untold.vue';
import { drawnOf, figuresOf, linesOf, untoldIn } from '../../../lib/workforce/resultSays.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({
    /** The `content` of a result in a review, which has the shape of `GET results/{id}`, with `who` made it and `at` what moment. */
    result: { type: Object, required: true },
});
const { t, locale } = useI18n();
const figures = computed(() => figuresOf(props.result));
const leading = computed(() => figures.value.known[0] ?? null);
const untold = computed(() => untoldIn(props.result, figures.value.unknown, locale.value, t('workforce.work.result.asOf')));
</script>

<template>
  <div class="whole">
    <ResultOpens :result="result" :leading="leading" :lines="linesOf(result, figures.known)" :drawn="drawnOf(result, leading)" />
    <Untold v-if="untold.length > 0" :groups="untold" />
    <ResultRest :result="result" :figures="figures.known" :leading="leading" />
  </div>
</template>

<style scoped>
.whole { display: grid; grid-template-columns: minmax(0, 1fr); gap: var(--space-4); }
</style>
