<script setup>
/* Which month of the office is read, on its own clock: from the first in which anything was taken to the one it is now. */
import { computed, useId } from 'vue';
import BarField from '../../frame/BarField.vue';
import UiField from '../../UiField.vue';
import UiSelect from '../../UiSelect.vue';
import { formatBucket } from '../../../lib/format.js';
import { monthsOf } from '../../../lib/workforce/cost.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({
    /** `{ month, first, now }` of the server, or null while it is asked for: the choice has its place from the first moment. */
    period: { type: Object, default: null },
    /** It chooses for the whole page and stands in the bar with whose figures they are. */
    bar: Boolean,
});
/** The month chosen, or an empty text for the one it is now. */
const emit = defineEmits(['choose']);

const { t, locale } = useI18n();
const id = useId();
const months = computed(() => {
    if (props.period === null) return [];
    const all = monthsOf(props.period);
    // One that somebody wrote into the address is told as well.
    return (all.includes(props.period.month) ? all : [props.period.month, ...all]).map((value) => ({ value, label: formatBucket(`${value}-01`, 'month', locale.value, { long: true }) }));
});
</script>

<template>
  <component :is="bar ? BarField : UiField" :class="{ month: !bar }" :label="t('workforce.cost.month')" :for-id="id" v-bind="bar ? { coming: period === null } : {}">
    <UiSelect :id="id" :model-value="period?.month ?? ''" :options="months" :disabled="period === null" @update:model-value="(month) => emit('choose', month === period.now ? '' : month)" />
  </component>
</template>

<style scoped>
.month { width: 100%; max-width: 240px; }
</style>
