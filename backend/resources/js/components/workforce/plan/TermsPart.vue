<script setup>
/* What a plan may cost, what bounds it, and what it will not do. A cost that is not known is said to be that, and is never nought. */
import { computed } from 'vue';
import SaidLines from '../../strategy/SaidLines.vue';
import { isolateFigures } from '../../figureText.js';
import { inLocale } from '../../../lib/bilingual.js';
import { formatNumber } from '../../../lib/format.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({
    plan: { type: Object, required: true },
    /** The cost is said somewhere else in the same window. */
    rest: { type: Boolean, default: false },
});

const { t, tn, locale } = useI18n();
const word = (key, values) => t(`workforce.chief.terms.${key}`, values);
const bounds = computed(() => {
    const { limits } = props.plan;
    if (!limits) return null;
    const told = Object.fromEntries(['steps', 'at_once', 'attempts'].map((key) => [key, formatNumber(limits[key], { locale: locale.value })]));

    return `${word('most', told)} ${tn('workforce.chief.terms.minutes', Math.round(limits.seconds / 60))}`;
});
</script>

<template>
  <div class="terms">
    <p v-if="!rest"><strong>{{ word('cost') }}</strong> {{ isolateFigures(inLocale(plan.cost, 'text', locale)) }}</p>
    <p v-if="bounds"><strong v-if="!rest">{{ word('limits') }}</strong> {{ isolateFigures(bounds) }}</p>
    <SaidLines :title="word('willNot')" :said="plan.will_not" />
  </div>
</template>

<style scoped>
.terms { display: grid; gap: var(--space-3); }
.terms p { margin: 0; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-muted); }
.terms strong { display: block; font-weight: 500; color: var(--text); }
</style>
