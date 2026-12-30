<script setup>
/*
 * A distance from plan, with whether it is good news. Over and under are not good and bad: a cost under
 * its plan is welcome and sales under theirs are not, so the figure takes the colour of the server's word
 * on it and never that of its own sign. The word is written out beside the colour.
 */
import { computed } from 'vue';
import MoneyText from './MoneyText.vue';
import { toneOfVariance } from '../lib/metric.js';
import { useI18n } from '../i18n/index.js';
import DirectionMark from './ui/DirectionMark.vue';

const props = defineProps({
    metric: { type: Object, default: null },
    /** true, false, or null where nobody can say. Untyped, so that a missing word is not read as a no. */
    favourable: { default: null },
});

const { t } = useI18n();
const tone = computed(() => toneOfVariance(props.metric, props.favourable));
</script>

<template>
    <MoneyText :metric="metric" signed :tone="tone" />
    <span v-if="tone !== 'neutral'" class="verdict" :class="`verdict--${tone}`">
        <DirectionMark :direction="favourable ? 'up' : 'down'" />
        {{ t(favourable ? 'budgets.favourable' : 'budgets.unfavourable') }}
    </span>
</template>

<style scoped>
.verdict { display: block; font-size: var(--type-0); font-weight: var(--weight-word); }
.verdict--positive { color: var(--positive-text); }
.verdict--danger { color: var(--danger-text); }
</style>
