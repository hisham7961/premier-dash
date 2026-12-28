<script setup>
/*
 * How good the work of an employee was, in one drawing: on a gauge against its goal where enough was counted for a
 * share, and as dots, so many of so many, where it was not. The words beside it are the measure's own. Where nothing
 * was counted yet there is nothing here.
 */
import { computed } from 'vue';
import Dots from '../../charts/Dots.vue';
import Gauge from '../../charts/Gauge.vue';
import { inLocale } from '../../../lib/bilingual.js';
import { theMeasure } from '../../../lib/workforce/quality.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({
    /** The measures of one employee, as the page of its performance has them. */
    measures: { type: Array, default: () => [] },
    /** In a row the name of the measure stands in the head of the column and is read aloud. */
    short: { type: Boolean, default: false },
});

const { locale } = useI18n();
const one = computed(() => theMeasure(props.measures));
const name = computed(() => inLocale(one.value, 'name', locale.value));
</script>

<template>
  <div v-if="one" class="good">
    <span v-if="short" class="sr-only">{{ name }}</span>
    <Gauge v-if="!short && one.share !== null" bare :label="name" :name="name" :value="one.share" :goal="one.target" kind="percent" :size="220" />
    <Dots v-else bare :label="name" :done="one.numerator" :all="one.denominator" :most="short ? 12 : 60" :name="short ? null : name" />
  </div>
</template>

<style scoped>
.good { min-width: 0; }
</style>
