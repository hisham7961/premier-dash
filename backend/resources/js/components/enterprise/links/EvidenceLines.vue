<script setup>
/* What speaks for it, or against it: a line each, with what both sides say where they say something. */
import { computed } from 'vue';
import { formatDate } from '../../../lib/format.js';
import { decimalsOf, formatDecimal, formatPercent } from '../../../lib/money.js';
import { sentenceOf } from '../../../lib/strategy/words.js';
import { useI18n } from '../../../i18n/index.js';
import UiIcon from '../../UiIcon.vue';

const props = defineProps({
    lines: { type: Array, required: true },
    against: { type: Boolean, default: false },
    /** Both sides stand beside it already: what they say is for whoever hears the page alone. */
    brief: { type: Boolean, default: false },
    /** What stands beside it already, a name or two: what a line says of the same is for the ear alone, and a number or a day that stands nowhere else is written. */
    beside: { type: Array, default: () => [] },
});
const { t, locale } = useI18n();
const SUM = /^(-?\d+(?:\.\d+)?) ([A-Z]{3})$/;
/** A day and an amount are written the way a person reads them, two amounts to the same place, and everything else as it was told. */
const told = (value, beside) => {
    if (/^\d{4}-\d{2}-\d{2}$/.test(value ?? '')) return formatDate(value, locale.value);
    const [, sum, currency] = SUM.exec(value ?? '') ?? [];
    if (sum === undefined) return value;
    const decimals = Math.max(...[value, beside].map((one) => decimalsOf(SUM.exec(one ?? '')?.[1], 0)));

    return `${formatDecimal(sum, { decimals, locale: locale.value })} ${currency}`;
};
const rows = computed(() => props.lines.map((one) => ({
    ...one, ours: told(one.ours, one.theirs), theirs: told(one.theirs, one.ours), says: sentenceOf(one.title, locale.value), share: one.percent === null ? null : formatPercent(String(one.percent), { locale: locale.value, decimals: 0 }),
    isTold: props.brief || (props.beside.length > 0 && [one.ours, one.theirs].every((value) => value === null || props.beside.some((name) => String(name).toLowerCase() === String(value).toLowerCase()))),
    isOne: one.ours !== null && String(one.ours).toLowerCase() === String(one.theirs).toLowerCase(),
})));
</script>

<template>
  <ul class="lines">
    <li v-for="one in rows" :key="one.code" :class="{ 'lines__against': against }">
      <UiIcon class="lines__mark" :name="against ? 'alert' : 'check'" :size="14" />
      <span class="sr-only">{{ t(against ? 'enterprise.links.speaksAgainst' : 'enterprise.links.speaksFor') }}</span>
      <span>{{ one.says }}<template v-if="one.share"> <bdi class="num">{{ one.share }}</bdi></template>{{ ' ' }}
        <span v-if="one.ours !== null || one.theirs !== null" class="lines__what" :class="{ 'sr-only': one.isTold, 'is-one': one.isOne }">
          <bdi>{{ one.ours ?? t('enterprise.links.nothing') }}</bdi><template v-if="!one.isOne"> / <bdi>{{ one.theirs ?? t('enterprise.links.nothing') }}</bdi></template>
        </span>
      </span>
    </li>
  </ul>
</template>

<style scoped>
.lines { list-style: none; margin: 0; padding: 0; display: grid; gap: var(--space-2); font-size: var(--type-1); line-height: var(--leading-body); }
.lines li { display: grid; grid-template-columns: 16px minmax(0, 1fr); gap: var(--space-2); }
.lines__mark { color: var(--positive-text); font-size: var(--type-0); line-height: var(--leading-read); }
.lines__against .lines__mark { color: var(--warning-text); }
/* On lime and on a block the sign takes the colour of the words. */
:global(.tile--signal .lines__mark.lines__mark), :global(.tile--signal .lines__what.lines__what) { color: inherit; }
.lines__what { display: block; color: var(--text-muted); overflow-wrap: anywhere; }
.lines__what.is-one:not(.sr-only) { display: inline; }
</style>
