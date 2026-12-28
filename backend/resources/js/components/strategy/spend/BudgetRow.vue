<script setup>
/* One budget in full: for which work, how much, what it pays for, who asked and who decided. */
import { computed } from 'vue';
import StatusChip from '../../StatusChip.vue';
import UiButton from '../../UiButton.vue';
import { amountIn } from '../../../lib/strategy/spend.js';
import { asWritten, inLocale } from '../../../lib/bilingual.js';
import { formatDate, formatList, formatNumber } from '../../../lib/format.js';
import { formatDecimal, decimalsOf } from '../../../lib/money.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({
    budget: { type: Object, required: true },
    /** Every source there is, for their names. */
    sources: { type: Array, default: () => [] },
    mayManage: { type: Boolean, default: false },
    /** Drawn inside the question about it, where nothing is pressed. */
    plain: { type: Boolean, default: false },
});
const emit = defineEmits(['act']);
const { t, locale } = useI18n();

const say = (key, words) => t(`strategy.spend.budgets.${key}`, words);
const written = (amount, currency) => `\u2066${formatDecimal(amount, { decimals: decimalsOf(amount), locale: locale.value })} ${currency}\u2069`;
const tones = { waiting: 'warning', in_force: 'positive' };

const name = computed(() => {
    const { module, watchlist_id: isOfAList, watchlist } = props.budget;
    const work = module ? inLocale(module, 'name', locale.value) : say('all');

    return isOfAList ? say('ofOneList', { work, list: watchlist ? asWritten(inLocale(watchlist, 'name', locale.value)) : say('watchlist') }) : work;
});
const amount = computed(() => (props.budget.month_money === null ? say('noMoney') : say('month', { amount: written(props.budget.month_money, props.budget.currency) })));

const lines = computed(() => {
    const one = props.budget;
    const sourceNamed = (key) => asWritten(inLocale(props.sources.find((source) => source.key === key), 'name', locale.value) ?? key);
    const named = one.paid_sources.map(sourceNamed);
    const inWindow = (window) => t(`strategy.spend.windows.${window}`);
    const inUnit = (unit) => (unit === 'tokens' ? say('tokens') : t(`strategy.spend.units.${unit}`));
    const most = (unit, limit) => (unit === 'tokens' ? formatNumber(limit, { locale: locale.value }) : amountIn(unit, limit, t, locale.value));

    return [
        one.currency !== 'USD' && one.month_usd ? say('inUsd', { amount: written(one.month_usd, 'USD'), date: formatDate(one.rate_on, locale.value) }) : null,
        one.left ? say('left', { amount: written(one.left.value, 'USD') }) : null,
        ...['day', 'run'].map((window) => (one[`${window}_money`] ? `${written(one[`${window}_money`], one.currency)} ${inWindow(window)}` : null)),
        ...Object.entries(one.limits).flatMap(([unit, windows]) => Object.entries(windows).map(([window, limit]) => say('limit', { unit: inUnit(unit), most: most(unit, limit), window: inWindow(window) }))),
        named.length > 0 ? say('paid', { sources: formatList(named, locale.value) }) : null,
        one.provider ? say('onlyFor', { source: sourceNamed(one.provider) }) : null,
        one.priority !== 5 ? t(`strategy.spend.priorities.${one.priority < 5 ? 2 : 8}`) : null,
        one.max_age_seconds ? say('maxAge', { count: formatNumber(Math.round(one.max_age_seconds / 86_400), { locale: locale.value }) }) : null,
        one.from_hour !== null ? say('hours', { from: String(one.from_hour).padStart(2, '0'), to: String(one.until_hour).padStart(2, '0') }) : null,
        one.until ? say('until', { date: formatDate(one.until, locale.value) }) : null,
        t(`strategy.spend.whenUsedUp.${one.when_used_up}`),
    ].filter(Boolean);
});
const history = computed(() => [
    props.budget.asked_by ? say('askedBy', { name: asWritten(props.budget.asked_by), date: formatDate(props.budget.asked_at, locale.value) }) : null,
    props.budget.decided_by ? say('decidedBy', { name: asWritten(props.budget.decided_by), date: formatDate(props.budget.decided_at, locale.value) }) : null,
].filter(Boolean));
const acts = computed(() => {
    if (props.plain) return [];
    const { approval, state } = props.budget;

    return [
        approval?.may_answer ? ['approve', 'approve', 'primary'] : null, approval?.may_answer ? ['refuse', 'refuse', 'secondary'] : null,
        approval?.may_take_back ? ['withdraw', 'takeBack', 'secondary'] : null, state === 'in_force' && props.mayManage ? ['end', 'end', 'secondary'] : null,
    ].filter(Boolean);
});
</script>

<template>
  <component :is="plain ? 'div' : 'li'" class="budget">
    <div class="budget__head">
      <strong>{{ name }}</strong>
      <span class="budget__amount">{{ amount }}</span>
      <StatusChip :tone="tones[budget.state] ?? 'neutral'" :label="say(`states.${budget.state}`)" />
    </div>
    <ul class="budget__lines"><li v-for="line in lines" :key="line">{{ line }}</li></ul>
    <p class="budget__why"><bdi>{{ budget.because }}</bdi></p>
    <p v-for="line in history" :key="line" class="budget__who">{{ line }}</p>
    <div v-if="acts.length > 0" class="budget__acts">
      <UiButton v-for="[what, words, variant] in acts" :key="what" size="sm" :variant="variant" @click="emit('act', what)">{{ say(words) }}</UiButton>
    </div>
  </component>
</template>

<style scoped>
.budget { padding: var(--space-4) 0; border-block-start: 1px solid var(--border); }
.budget__head { display: flex; flex-wrap: wrap; align-items: center; gap: var(--space-2) var(--space-3); font-size: var(--type-2); }
.budget__amount { font-variant-numeric: tabular-nums; }
.budget__lines { margin: var(--space-2) 0 0; padding: 0; list-style: none; display: flex; flex-wrap: wrap; gap: var(--space-1) var(--space-4); color: var(--text-muted); font-size: var(--type-1); line-height: var(--leading-body); }
.budget__why { margin: var(--space-2) 0 0; font-size: var(--type-1); line-height: var(--leading-body); overflow-wrap: anywhere; }
.budget__who { margin: var(--space-1) 0 0; color: var(--text-muted); font-size: var(--type-1); }
.budget__acts { display: flex; flex-wrap: wrap; gap: var(--space-2); margin-block-start: var(--space-2); }
</style>
