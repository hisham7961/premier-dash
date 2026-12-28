<script setup>
/*
 * What this entity's own country gives back of the tax held back on a payment it receives: by which
 * approved rule, out of which tax, and what is left to pay. An amount nobody can know has its reason
 * instead, and a reader without the figures still reads which rule speaks to it.
 */
import { computed } from 'vue';
import FactList from '../FactList.vue';
import { isolateFigures } from '../../figureText.js';
import { amountText, percentText } from '../../../lib/agreements.js';
import { asWritten, inLocale, saidIn } from '../../../lib/bilingual.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({
    /** `treaty.residence_relief.at_home` of an answer about a payment. */
    relief: { type: Object, required: true },
});

const FIGURES = ['tax_here', 'most', 'given_back', 'still_due', 'off_the_rest', 'not_given_back'];
/** Said only where there is something of it. */
const ONLY_IF_ANY = ['off_the_rest', 'not_given_back'];

const { t, locale } = useI18n();
const place = computed(() => asWritten(inLocale(props.relief.place, 'name', locale.value)));
const word = (key, values = {}) => t(`legal.crossBorder.withhold.home.${key}`, { place: place.value, ...values });

const rate = computed(() => {
    const { percent, costs } = props.relief;

    return percent && isolateFigures(costs
        ? word('ofWhatIsLeft', { rate: percentText(percent), costs: amountText(costs, locale.value) })
        : word('ofThePayment', { rate: percentText(percent) }));
});
const figures = computed(() => FIGURES
    .filter((key) => props.relief[key] && (!ONLY_IF_ANY.includes(key) || Number(props.relief[key].amount) !== 0))
    .map((key) => ({ key, label: word(key), value: amountText(props.relief[key], locale.value), note: key === 'tax_here' ? rate.value : null })));
const lines = computed(() => [
    props.relief.rule && word('by', { rule: asWritten(inLocale(props.relief.rule, 'title', locale.value)) }),
    saidIn(props.relief.says, locale.value),
    figures.value.length > 0 && saidIn(props.relief.taken_as, locale.value),
].filter(Boolean));
</script>

<template>
  <section class="here">
    <h4>{{ word('title') }}</h4>
    <FactList v-if="figures.length > 0" class="here__figures" :facts="figures" />
    <p v-for="reason in relief.reasons" :key="reason.key" class="here__why">{{ isolateFigures(inLocale(reason, 'text', locale)) }}</p>
    <p v-for="line in lines" :key="line" class="here__line">{{ isolateFigures(line) }}</p>
  </section>
</template>

<style scoped>
.here { margin-block-start: var(--space-3); padding-block-start: var(--space-3); border-block-start: 1px solid var(--border); }
.here h4 { margin: 0; font-size: var(--type-1); font-weight: 500; color: var(--text); }
.here__figures { max-width: 40rem; margin-block-start: var(--space-2); }
.here__why, .here__line { margin: var(--space-2) 0 0; max-width: 46rem; font-size: var(--type-1); line-height: var(--leading-body); }
.here__why { color: var(--text); }
.here__line { color: var(--text-muted); }
</style>
