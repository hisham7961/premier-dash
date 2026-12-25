<script setup>
/* Limits that hold now, with what is left of each and when it opens again. Whether one is near its end is the server's word. */
import LimitLine from '../shared/LimitLine.vue';
import { digitsFor, listed, written } from '../../../lib/workforce/cost.js';
import { formatDate } from '../../../lib/format.js';
import { amidLine, inLocale } from '../../../lib/bilingual.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({
    limits: { type: Array, required: true },
    /** Under the name of its budget already, where only the window tells one from another. */
    named: { type: Boolean, default: false },
});
const { t, locale } = useI18n();

const say = (key, words) => t(`workforce.cost.limits.${key}`, words);
const digits = (one) => digitsFor(one.limit, one.taken, one.left);
const labelOf = (one) => (props.named ? t(`workforce.cost.windowNames.${one.window}`) : listed([inLocale(one, 'name', locale.value), amidLine(t(`workforce.cost.windowNames.${one.window}`))], locale.value));
function says(one) {
    if (one.state === 'for_each_run') return say('eachRun');
    const day = formatDate(one.begins_again, locale.value);

    return one.state === 'used_up' ? say('overBy', { day }) : say('left', { amount: written(one.left, 'USD', locale.value, digits(one)), day });
}
</script>

<template>
  <ul class="limits">
    <li v-for="one in limits" :key="`${one.budget} ${one.window}`">
      <LimitLine v-if="one.state === 'for_each_run'" :label="labelOf(one)" :says="written(one.limit, 'USD', locale, digits(one))">{{ says(one) }}</LimitLine>
      <LimitLine v-else :label="labelOf(one)" :used="one.taken" :limit="one.limit" currency="USD" :decimals="digits(one)" :estimated="Number(one.estimated) > 0">
        <strong v-if="one.state === 'near'">{{ say('near') }}</strong> {{ says(one) }}
      </LimitLine>
    </li>
  </ul>
</template>

<style scoped>
.limits { display: grid; grid-template-columns: repeat(auto-fill, minmax(min(100%, 300px), 1fr)); gap: 18px 28px; margin: 0; padding: 0; list-style: none; }
</style>
