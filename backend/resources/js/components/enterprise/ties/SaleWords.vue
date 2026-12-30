<script setup>
/*
 * One sale by the words different systems have for its money, each as long as its amount on one measure for a currency. They are names of
 * the same money and never added, so no length begins where another ends. What is only expected is hatched; what nobody knows is one line.
 */
import { computed } from 'vue';
import Stretch from '../../marks/Stretch.vue';
import ViewFigure from '../ViewFigure.vue';
import { inOneLine } from '../../../lib/bilingual.js';
import { sentenceOf } from '../../../lib/strategy/words.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({ words: { type: Array, required: true } });
const { t, locale } = useI18n();
const HUES = { ordered: 'violet', invoiced: 'violet', paid: 'azure', given_back: 'coral', paid_out: 'teal', claimed: 'amber' };
const say = (one) => sentenceOf(one, locale.value);
const size = (amount) => Math.abs(Number(amount.value ?? 0));
const most = computed(() => props.words.flatMap(({ amounts }) => amounts).reduce((held, one) => ({ ...held, [one.currency]: Math.max(held[one.currency] ?? 0, size(one)) }), {}));
const rows = computed(() => props.words.filter(({ amounts }) => amounts.length > 0).map((one) => ({ ...one, hue: HUES[one.key] ?? 'sky', look: ['expected', 'estimated', 'forecast'].includes(one.state.key) ? 'open' : 'full' })));
const untold = computed(() => {
    const groups = new Map();
    for (const one of props.words.filter(({ amounts }) => amounts.length === 0)) {
        const why = one.hidden ? t('enterprise.ties.hidden') : say(one.state.title);
        groups.set(why, [...(groups.get(why) ?? []), say(one.title)]);
    }

    return [...groups].map(([why, names]) => ({ why, names: inOneLine(names, locale.value) }));
});
const share = (amount) => (most.value[amount.currency] > 0 ? Math.max(1, (size(amount) / most.value[amount.currency]) * 100) : 1);
</script>

<template>
  <div class="words">
    <dl v-if="rows.length > 0">
      <div v-for="one in rows" :key="one.key">
        <dt>{{ say(one.title) }}<small>{{ say(one.state.title) }}</small></dt>
        <dd v-for="amount in one.amounts" :key="amount.currency">
          <span class="words__bar" aria-hidden="true"><Stretch :look="one.look" :hue="one.hue" :round="6" :style="{ inlineSize: `${share(amount)}%` }" /></span>
          <strong><ViewFigure :metric="amount" /></strong>
        </dd>
      </div>
    </dl>
    <p v-for="one in untold" :key="one.why" class="words__untold">{{ one.names }}: {{ one.why }}</p>
  </div>
</template>

<style scoped>
.words dl { display: grid; gap: var(--space-5); margin: var(--space-3) 0 0; }
.words dt { display: flex; flex-wrap: wrap; align-items: baseline; justify-content: space-between; gap: 0 var(--space-3); font-weight: var(--weight-word); }
.words dt small { font-size: var(--type-1); font-weight: var(--weight-text); color: var(--text-2); }
.words dd { display: grid; grid-template-columns: minmax(0, 1fr) minmax(8em, auto); align-items: center; gap: var(--space-4); margin: var(--space-2) 0 0; }
.words dd strong { text-align: end; }
.words__bar :deep(svg) { block-size: 24px; }
.words__untold { margin: var(--space-4) 0 0; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-2); }
</style>
