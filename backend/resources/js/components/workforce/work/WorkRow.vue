<script setup>
/* One piece of work of any center in a line. One of another center leads to its page there; an order leads to its own. */
import { computed } from 'vue';
import OrderRow from '../shared/OrderRow.vue';
import { rowOf } from '../../../lib/workforce/work.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({
    /** A row of `GET tasks` or of its board. */
    row: { type: Object, required: true },
    compact: { type: Boolean, default: false },
    /** Without who has it, where that is said above. */
    own: { type: Boolean, default: false },
});

const { t } = useI18n();
const order = computed(() => rowOf(props.row, (key) => t(`workforce.work.${key}`)));
</script>

<template>
  <OrderRow :order="order" :compact="compact" :own="own"><slot :order="order" /></OrderRow>
</template>
