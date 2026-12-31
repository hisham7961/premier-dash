<script setup>
/*
 * What waits, along its days, a line each: the bar runs from the day it was asked to the day it has to be settled, or to today where no day was
 * set, which is hatched. The line across all of them is today. What is past its day is coral. Each name leads to the thing itself.
 */
import { computed } from 'vue';
import OpenableName from '../../OpenableName.vue';
import { formatDate } from '../../../lib/format.js';
import { isolateFigures } from '../../figureText.js';
import { useI18n } from '../../../i18n/index.js';

/** `[{ key, name, to, from, by, says }]`, `from` and `by` as days, `by` null where none was set. */
const props = defineProps({ items: { type: Array, required: true } });
const { t, locale } = useI18n();
const now = Date.now();
const at = (value) => (value ? Date.parse(value) : null);
const span = computed(() => {
    const days = [now, ...props.items.flatMap(({ from, by }) => [at(from), at(by)])].filter((one) => one !== null);
    const [from, to] = [Math.min(...days), Math.max(...days)];

    return { from, to, of: (day) => ((day - from) / Math.max(1, to - from)) * 100 };
});
const written = (day) => formatDate(new Date(day).toISOString().slice(0, 10), locale.value);
const today = computed(() => ({ 'inset-inline-start': `min(100% - 2px, ${span.value.of(now)}%)` }));
const lines = computed(() => props.items.map((one) => {
    const from = span.value.of(at(one.from) ?? now);
    // A day is over when it has ended.
    const isLate = one.by !== null && at(one.by) + 86400000 < now;
    const to = span.value.of(isLate || one.by === null ? now : at(one.by));

    return { ...one, look: isLate ? 'late' : one.by === null ? 'open' : 'due', bar: { 'inset-inline-start': `${from}%`, 'inline-size': `max(6px, ${to - from}%)` } };
}));
</script>

<template>
  <div class="days">
    <ul>
      <li v-for="one in lines" :key="one.key">
        <OpenableName class="days__name" :to="one.to"><bdi>{{ isolateFigures(one.name) }}</bdi></OpenableName>
        <span class="days__track" dir="ltr" aria-hidden="true"><i class="days__bar" :class="`is-${one.look}`" :style="one.bar" /><i class="days__today" :style="today" /></span>
        <span class="days__says">{{ isolateFigures(one.says) }}</span>
      </li>
    </ul>
    <p class="days__feet"><span>{{ written(span.from) }}</span><span class="days__key"><i aria-hidden="true" />{{ t('strategy.plans.list.today') }}</span><span>{{ span.to > now + 86400000 ? written(span.to) : '' }}</span></p>
  </div>
</template>

<style scoped>
.days { container-type: inline-size; display: grid; gap: var(--space-3); }
.days ul { display: grid; gap: var(--space-4); margin: 0; padding: 0; list-style: none; }
.days li { display: grid; grid-template-columns: minmax(0, 1fr); gap: var(--space-1) var(--space-4); align-items: center; }
.days__name { color: inherit; font-size: var(--type-2); line-height: var(--leading-head); font-weight: var(--weight-word); overflow-wrap: anywhere; }
.days__track { position: relative; block-size: 18px; border-radius: var(--corner-mark); background: var(--control); }
.days__track i { position: absolute; }
.days__bar { inset-block: 0; border-radius: var(--corner-mark); background: var(--azure-hue); }
.days__bar.is-late { background: var(--coral-hue); }
.days__bar.is-open { background: var(--hatch); }
.days__today { inset-block: -5px; inline-size: 2px; background: var(--text); }
.days__says { font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-2); }
.days__feet { display: flex; justify-content: space-between; gap: var(--space-3); margin: 0; font-size: var(--type-0); color: var(--text-3); }
/* Time runs from left to right, whichever way the words do. */
[dir='rtl'] .days__feet { flex-direction: row-reverse; }
.days__key { display: inline-flex; align-items: center; gap: var(--space-2); }
.days__key i { inline-size: 2px; block-size: 12px; background: var(--text); }
@container (min-width: 38rem) {
    .days li { grid-template-columns: minmax(0, 4fr) minmax(0, 3fr) minmax(0, 2fr); }
    .days__feet { margin-inline: calc((100% - 2 * var(--space-4)) * 4 / 9 + var(--space-4)) calc((100% - 2 * var(--space-4)) * 2 / 9 + var(--space-4)); }
}
</style>
