<script setup>
/* Limits that hold now, with what is left of each and when it opens again. Whether one is near its end is the server's word. */
import LimitLine from '../shared/LimitLine.vue';
import { asLength, digitsOfLimit, listed, written } from '../../../lib/workforce/cost.js';
import { formatDate, formatNumber } from '../../../lib/format.js';
import { amidLine, inLocale } from '../../../lib/bilingual.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({
    limits: { type: Array, required: true },
    /** Under the name of its budget already, where only the window tells one from another. */
    named: { type: Boolean, default: false },
});
const { t, tn, locale } = useI18n();

const say = (key, words) => t(`workforce.cost.limits.${key}`, words);
const digits = (one) => digitsOfLimit(one.limit, one.taken, one.left);
const isMoney = (one) => (one.unit ?? 'money') === 'money';
/** What is limited where it is not money, and over which time. The name stands before it where one limit is not told from another by these. */
const labelOf = (one) => {
    const words = [props.named ? null : inLocale(one, 'name', locale.value), one.state === 'not_shown' ? null : t(`workforce.cost.windowNames.${one.window}`), isMoney(one) ? null : t(`workforce.cost.units.${one.unit}`)].filter(Boolean);

    return listed([words[0], ...words.slice(1).map(amidLine)], locale.value);
};
const amount = (one, value) => (isMoney(one) ? written(value, 'USD', locale.value, digits(one)) : one.unit === 'seconds' ? asLength(value, tn) : formatNumber(value, { locale: locale.value }));
function says(one) {
    if (one.state === 'for_each_run') return say('eachRun');
    if (one.begins_again === null) return one.state === 'used_up' ? say('usedUp') : say('leftOver', { amount: amount(one, one.left) });
    const day = formatDate(one.begins_again, locale.value);

    return one.state === 'used_up' ? say('overBy', { day }) : say('left', { amount: amount(one, one.left), day });
}
</script>

<template>
  <ul class="limits">
    <li v-for="one in limits" :key="`${one.budget} ${one.scope} ${one.target} ${one.window} ${one.unit}`">
      <LimitLine v-if="one.state === 'not_shown'" :label="labelOf(one)" :says="say('notShown')" />
      <LimitLine v-else-if="one.state === 'for_each_run'" class="each" :label="labelOf(one)" :says="amount(one, one.limit)">{{ says(one) }}</LimitLine>
      <LimitLine v-else :label="labelOf(one)" :used="one.taken" :limit="one.limit" :currency="isMoney(one) ? 'USD' : null" :decimals="isMoney(one) ? digits(one) : null" :estimated="Number(one.estimated) > 0">
        <strong v-if="one.state === 'near'">{{ say('near') }}</strong> {{ says(one) }}
      </LimitLine>
    </li>
  </ul>
</template>

<style scoped>
.limits { display: grid; grid-template-columns: repeat(auto-fill, minmax(min(100%, 300px), 1fr)); gap: var(--space-4) var(--space-5); margin: 0; padding: 0; list-style: none; }
/* Nothing counts against the most one run may take: its name, its amount and what it says are one line. */
.each { display: flex; flex-wrap: wrap; align-items: baseline; gap: 0 var(--space-3); }
</style>
