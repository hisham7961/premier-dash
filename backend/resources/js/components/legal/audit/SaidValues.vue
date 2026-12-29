<script setup>
/*
 * What the books say of one thing, each value under its name. Amounts of one currency stand with a bar each, so that two that ought to
 * agree are seen beside each other.
 */
import { computed } from 'vue';

const props = defineProps({
    /** `{ key, label, value, kind, currency, withheld? }` */
    values: { type: Array, required: true },
    /** Said of a value this reader may not see. */
    withheld: { type: String, default: null },
});
const amounts = computed(() => props.values.filter(({ kind, value, withheld }) => kind === 'money' && !withheld && value !== null && Number.isFinite(Number(value))));
const largest = computed(() => Math.max(0, ...amounts.value.map(({ value }) => Math.abs(Number(value)))));
const isMeasured = computed(() => amounts.value.length > 1 && largest.value > 0 && new Set(amounts.value.map(({ currency }) => currency)).size === 1);
const shareOf = (value) => (isMeasured.value && amounts.value.includes(value) ? Math.abs(Number(value.value)) / largest.value : null);
</script>

<template>
  <dl class="values">
    <div v-for="value in values" :key="value.key" :class="{ 'values__measured': shareOf(value) !== null }">
      <dt>{{ value.label }}</dt>
      <dd v-if="value.withheld" class="values__quiet">{{ withheld }}</dd>
      <dd v-else><slot :value="value" /></dd>
      <span v-if="shareOf(value) !== null" class="values__bar" aria-hidden="true"><i :style="{ inlineSize: `${Math.max(1, shareOf(value) * 100)}%` }" /></span>
    </div>
  </dl>
</template>

<style scoped>
.values { display: grid; grid-template-columns: repeat(auto-fill, minmax(min(100%, 15rem), 1fr)); gap: var(--space-3) var(--space-5); margin: 0; }
.values > div { min-inline-size: 0; }
.values__measured { display: grid; grid-column: 1 / -1; grid-template-columns: minmax(0, 1fr) auto; align-items: baseline; gap: 0 var(--space-4); }
.values dt { font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-2); }
.values dd { margin: 0; font-size: var(--type-3); font-weight: var(--weight-name); overflow-wrap: anywhere; }
.values__quiet { font-weight: var(--weight-text); color: var(--text-2); }
.values__bar { grid-column: 1 / -1; block-size: 26px; margin-block-start: var(--space-1); border-radius: var(--corner-small); background: var(--rest); overflow: hidden; }
.values__bar i { display: block; block-size: 100%; border-radius: inherit; background: var(--sky-hue); }
.values__measured + .values__measured .values__bar i { background: var(--amber-hue); }
.values__measured + .values__measured + .values__measured .values__bar i { background: var(--graphite-hue); }
</style>
