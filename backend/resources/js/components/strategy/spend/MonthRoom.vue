<script setup>
/*
 * The money of the month as one room: what is left is full, what has gone is hollow, and what is expected to go before the month ends is
 * hatched. Where nothing may be paid the whole room is hatched. Under it the days of the month, a column for what each cost and a dot for the
 * free pages it read; the days to come are only their marks. A month in which no day has either yet says so in one line.
 *
 *     <MonthRoom :money :days="[{ day, cost, pages }]" :days-left />     as `/budget` answers
 */
import { computed } from 'vue';
import { figure, isolateFigures } from '../../figureText.js';
import { formatDate, formatFacts, formatNumber } from '../../../lib/format.js';
import { formatDecimal } from '../../../lib/money.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({ money: { type: Object, required: true }, days: { type: Array, required: true }, daysLeft: { type: Number, required: true } });
const { t, tn, locale } = useI18n();
const word = (key, values) => t(`strategy.spend.room.${key}`, values);
const amount = (metric) => Number(metric?.value ?? NaN);
const room = computed(() => {
    const limit = amount(props.money.limit);
    if (!(limit > 0)) return null;
    const at = (value) => Math.min(100, (value / limit) * 100);
    const gone = at(limit - amount(props.money.left));
    const due = Number.isFinite(amount(props.money.expected)) ? at(amount(props.money.expected)) : gone;

    return { gone, due: Math.max(0, due - gone) };
});
const most = computed(() => ({ cost: Math.max(0, ...props.days.map(({ cost }) => Number(cost))), pages: Math.max(0, ...props.days.map(({ pages }) => pages)) }));
const drawn = computed(() => props.days.map((one) => ({
    ...one, tall: most.value.cost > 0 && Number(one.cost) > 0 ? `${Math.max(6, (Number(one.cost) / most.value.cost) * 100)}%` : null,
    dot: one.pages > 0 ? `${8 + 14 * Math.sqrt(one.pages / most.value.pages)}px` : null,
    says: `${formatDate(one.day, locale.value)}: ${formatFacts([figure(formatDecimal(one.cost, { decimals: props.money.spent.decimals, locale: locale.value }), 'USD'), tn('strategy.spend.room.pages', one.pages)], locale.value)}`,
})));
const hasCost = computed(() => most.value.cost > 0);
const hasDays = computed(() => hasCost.value || most.value.pages > 0);
const ends = computed(() => (props.days.length > 0 ? [formatNumber(1, { locale: locale.value }), formatNumber(props.days.length + props.daysLeft, { locale: locale.value })] : []));
</script>

<template>
  <figure class="room">
    <div class="room__whole" :class="{ 'is-shut': !room && !money.is_allowed, 'is-open': !room && money.is_allowed }" aria-hidden="true"><template v-if="room"><i :style="{ inlineSize: `${room.gone}%` }" /><i v-if="room.due > 0" class="is-due" :style="{ inlineSize: `max(5px, ${room.due}%)` }" /><i class="is-left" /></template></div>
    <p v-if="drawn.length > 0 && !hasDays" class="room__title">{{ word('noDay') }}</p>
    <template v-else-if="drawn.length > 0">
      <p class="room__title">{{ hasCost ? t('strategy.spend.days.title') : word('readOnly') }}</p>
      <ol :class="{ 'has-cost': hasCost }" :aria-label="t('strategy.spend.days.label')">
        <li v-for="one in drawn" :key="one.day" :title="one.says"><span v-if="hasCost" class="room__column" aria-hidden="true"><i v-if="one.tall" :style="{ blockSize: one.tall }" /></span><b aria-hidden="true"><i v-if="one.dot" :style="{ inlineSize: one.dot, blockSize: one.dot }" /></b><span class="sr-only">{{ isolateFigures(one.says) }}</span></li>
        <li v-for="n in daysLeft" :key="n" class="is-next" aria-hidden="true"><span v-if="hasCost" class="room__column" /><b /></li>
      </ol>
      <p class="room__ends" aria-hidden="true"><span class="num">{{ ends[0] }}</span><span><i />{{ word('dot') }}</span><span class="num">{{ ends[1] }}</span></p>
    </template>
  </figure>
</template>

<style scoped>
.room { display: grid; gap: var(--space-3); margin: auto 0 0; padding-block-start: var(--space-4); min-width: 0; direction: ltr; }
.room__whole { display: flex; gap: var(--space-1); block-size: clamp(56px, 7vw, 88px); }
.room__whole i { flex: none; min-inline-size: 5px; border-radius: var(--corner-mark); box-shadow: inset 0 0 0 2px var(--rest-lit); }
.room__whole .is-due { background: repeating-linear-gradient(135deg, var(--azure-hue) 0 2px, transparent 2px 6px); box-shadow: none; }
.room__whole .is-left { flex: 1 1 0; min-inline-size: 0; border-radius: var(--corner-mark) var(--corner-inner) var(--corner-inner) var(--corner-mark); background: linear-gradient(90deg, var(--azure-deep), var(--azure-lit)); box-shadow: none; }
.room__whole.is-shut { border-radius: var(--corner-inner); background: repeating-linear-gradient(135deg, var(--rest-lit) 0 2px, transparent 2px 8px); }
.room__whole.is-open { border-radius: var(--corner-inner); background: linear-gradient(90deg, var(--azure-deep), transparent); }
.room__title { margin: var(--space-2) 0 0; font-size: var(--type-1); color: var(--text-2); text-align: start; }
[dir='rtl'] .room__title { direction: rtl; }
.room ol { display: flex; gap: 2px; margin: 0; padding: 0; list-style: none; }
.room li { flex: 1 1 0; min-inline-size: 0; }
.room__column { display: flex; align-items: flex-end; block-size: 56px; border-block-end: 2px solid var(--rest-lit); }
.room__column i { display: block; inline-size: 100%; max-inline-size: 16px; margin-inline: auto; border-radius: var(--corner-mark) var(--corner-mark) 0 0; background: var(--azure-hue); }
.room li b { display: grid; place-items: center; block-size: 26px; }
.room li b i { display: block; border-radius: 50%; background: var(--sky-hue); }
.room ol:not(.has-cost) li b { border-block-end: 2px solid var(--rest-lit); }
.room .is-next .room__column, .room ol:not(.has-cost) .is-next b { border-block-end-style: dotted; }
.room__ends { display: flex; justify-content: space-between; margin: calc(-1 * var(--space-2)) 0 0; font-size: var(--type-1); color: var(--text-3); }
.room__ends span { display: inline-flex; align-items: center; gap: var(--space-2); }
.room__ends i { inline-size: 10px; block-size: 10px; border-radius: 50%; background: var(--sky-hue); }
</style>
