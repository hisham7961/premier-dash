<script setup>
/*
 * Where a record is filed: its company, its days, its marks. The margin of a sheet, or a part under it.
 *
 *     <RecordFacts :facts="[{ key: 'date', label: t('orders.date'), value: formatDate(…) }, { key: 'vat', label, value, isMark: true }]" />
 *
 * What the server did not send has no line. A mark (an address, a number, a reference) is read from left to right and
 * breaks where it may. Beside the paper the facts stand one under another; under it they stand next to each other.
 */
import { computed } from 'vue';
import LongValue from '../ui/LongValue.vue';

const props = defineProps({
    /** `[{ key, label, value, isMark? }]`; a slot of the fact's own key draws what is more than words. */
    facts: { type: Array, required: true },
});
const slots = defineSlots();

const said = computed(() => props.facts.filter((fact) => fact && ((fact.value !== null && fact.value !== undefined && fact.value !== '') || slots[fact.key])));
</script>

<template>
  <dl class="facts">
    <div v-for="fact in said" :key="fact.key">
      <dt>{{ fact.label }}</dt>
      <dd><slot :name="fact.key" :fact="fact"><bdi v-if="fact.isMark" dir="ltr"><LongValue :value="String(fact.value)" /></bdi><bdi v-else>{{ fact.value }}</bdi></slot></dd>
    </div>
  </dl>
</template>

<style scoped>
.facts { display: grid; grid-template-columns: repeat(auto-fill, minmax(min(100%, 9.5rem), 1fr)); gap: var(--space-4) var(--space-5); margin: 0; }
.facts > div { min-width: 0; }
.facts dt { font-size: var(--type-0); color: var(--text-3); }
.facts dd { margin: 0; font-size: var(--type-1); color: var(--text); overflow-wrap: anywhere; text-align: start; }
</style>
