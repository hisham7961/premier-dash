<script setup>
/* A list with its first rows in view and the others behind one press. A `DataTable` does the same with `most`. */
import MoreRows from './MoreRows.vue';
import { useFirstFew } from '../composables/useFirstFew.js';

const props = defineProps({
    rows: { type: Array, required: true },
    most: { type: Number, default: 10 },
    /** The place in the list of a row that an address names. */
    named: { type: Number, default: -1 },
    inset: { type: Boolean, default: false },
});

const { shown, isLong, all, toggle } = useFirstFew(() => props.rows, () => props.most, () => props.named);
</script>

<template>
  <slot :rows="shown" />
  <MoreRows v-if="isLong" :all="all" :count="rows.length" :inset="inset" @toggle="toggle" />
</template>
