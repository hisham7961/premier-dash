<script setup>
/*
 * A price of theirs that moved: what it was and what it is. `bars` lays the two on one scale, for the one that leads; in a row it is one
 * line, the old one quiet and the new one in full. What each is (a list price, a price of an offer) is said where the two differ in it.
 *
 *     <PriceMove :was="{ amount, currency, price_kind }" :is="…" :percent="'-18.6'" bars />
 */
import { computed } from 'vue';
import UiIcon from '../../UiIcon.vue';
import { decimalsOf } from '../../../lib/money.js';
import { distanceOf, moneyOf, wayOf } from '../../../lib/strategy/rivals.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({
    was: { type: Object, default: null },
    is: { type: Object, default: null },
    percent: { type: String, default: null },
    bars: { type: Boolean, default: false },
    /** What the two are, where they are not one price before and after: ours and theirs. */
    names: { type: Array, default: null },
});
const { t, locale } = useI18n();
const written = (money) => moneyOf({ ...money, decimals: money.decimals ?? decimalsOf(money.amount) }, locale.value);
const kindOf = (money) => (money.price_kind && props.was?.price_kind !== props.is?.price_kind ? t(`strategy.rivals.words.price_kinds.${money.price_kind}`) : null);
const both = computed(() => [props.was, props.is].filter((one) => one?.amount !== undefined && one?.amount !== null));
/** Two amounts of one money stand on one scale, and no others. */
const isOneMoney = computed(() => both.value.length === 2 && both.value[0].currency === both.value[1].currency);
const most = computed(() => Math.max(...both.value.map(({ amount }) => Math.abs(Number(amount)))) || 1);
const lines = computed(() => both.value.map((one, at) => ({ key: at, isNow: at === both.value.length - 1, amount: written(one), kind: props.names?.[at] ?? kindOf(one), wide: `${(Math.abs(Number(one.amount)) / most.value) * 100}%` })));
const way = computed(() => (props.percent === null ? null : wayOf(props.percent)));
</script>

<template>
  <div v-if="bars && isOneMoney" class="bars">
    <p v-for="line in lines" :key="line.key" class="bars__line" :class="{ 'bars__line--was': !line.isNow }">
      <span class="bars__say"><b class="num">{{ line.amount }}</b><small v-if="line.kind">{{ line.kind }}</small></span>
      <span class="bars__room" aria-hidden="true"><i :style="{ inlineSize: line.wide }" /></span>
    </p>
  </div>
  <span v-else-if="lines.length > 0" class="move">
    <template v-if="lines.length === 2"><span class="move__was num">{{ lines[0].amount }}</span><UiIcon name="chevron" class="mirror move__to" :size="14" /></template>
    <b class="num">{{ lines.at(-1).amount }}</b>
    <span v-if="way && way !== 'same'" class="move__by" :class="`move__by--${way}`"><i aria-hidden="true">{{ way === 'below' ? '▼' : '▲' }}</i> <span class="num">{{ distanceOf(percent, locale) }}</span></span>
  </span>
</template>

<style scoped>
.bars { display: grid; gap: var(--space-2); }
.bars__line { display: grid; grid-template-columns: max-content minmax(0, 1fr); align-items: center; gap: var(--space-3); margin: 0; }
.bars__say { display: grid; justify-items: start; min-inline-size: 5.5rem; line-height: var(--leading-head); }
.bars__say b { font-size: var(--type-2); font-weight: var(--weight-figure); white-space: nowrap; }
.bars__say small { font-size: var(--type-0); }
.bars__line--was b { font-weight: var(--weight-word); }
.bars__room i { display: block; block-size: 26px; border-radius: 13px; background: currentColor; }
.bars__line--was .bars__room i { opacity: 0.32; }
.move { display: inline-flex; flex-wrap: wrap; align-items: center; gap: 0 var(--space-2); font-size: var(--type-2); }
.move b { font-weight: var(--weight-figure); white-space: nowrap; }
.move__was { color: var(--text-3); white-space: nowrap; }
.move__to { color: var(--text-3); }
.move__by { display: inline-flex; align-items: center; gap: var(--space-1); font-size: var(--type-1); font-weight: var(--weight-name); color: var(--text-2); }
.move__by i { font-size: 0.7em; font-style: normal; }
</style>
