<script setup>
/* What the parts of an `AnswerBar` mean, with the counts that stand nowhere else in the window. Where a list can be narrowed to one of them its word leads there. */
import { formatNumber } from '../../../lib/format.js';
import { OTHER_ANSWERS } from '../../../lib/whatApplies.js';
import { useI18n } from '../../../i18n/index.js';

defineProps({
    counts: { type: Object, required: true },
    /** (answer) => the address of the duties with that answer. */
    to: { type: Function, default: () => null },
});
const { t, locale } = useI18n();
const count = (n) => formatNumber(n, { locale: locale.value });
</script>

<template>
  <ul class="key">
    <li v-for="key in ['yes', ...OTHER_ANSWERS]" :key="key" :class="`key--${key}`">
      <i aria-hidden="true" /><component :is="to(key) && counts[key] > 0 ? 'router-link' : 'span'" :to="to(key) ?? undefined">{{ t(`legal.applies.columns.${key}`) }}</component><span v-if="key === 'exempt' || key === 'no'" class="num">{{ count(counts[key]) }}</span>
    </li>
    <li>{{ t('legal.applies.counts.by_a_person') }} <span class="num">{{ count(counts.by_a_person) }}</span></li>
  </ul>
</template>

<style scoped>
.key { display: flex; flex-wrap: wrap; gap: var(--space-1) var(--space-5); margin: var(--space-3) 0 0; padding: 0; list-style: none; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-2); }
.key li { display: inline-flex; align-items: center; gap: var(--space-2); }
.key a { color: inherit; text-underline-offset: 4px; }
.key i { inline-size: 12px; block-size: 12px; border-radius: var(--corner-mark); background: var(--sky); }
.key--unknown i { background: repeating-linear-gradient(135deg, var(--amber) 0 2px, transparent 2px 4px); }
.key--exempt i { background: var(--teal); }
.key--no i { background: var(--up); }
</style>
