<script setup>
/*
 * What is owned against what is owed: two bands under each other on one scale, each in the parts the statement gives it, with what it comes
 * to over it. Where the books agree the two are as long as each other, and that is seen at once.
 *
 *     <Sides :label="…" :sides="[{ key, name, total, items: [{ key, name, value, hue }] }]" :say="(value) => '21.5M'" />
 */
import { computed } from 'vue';
import { known } from '../charts/scale.js';
import PartsBand from './PartsBand.vue';

const props = defineProps({
    label: { type: String, required: true },
    sides: { type: Array, required: true },
    say: { type: Function, required: true },
});
const sizeOf = ({ items }) => items.reduce((sum, { value }) => sum + Math.max(0, known(value) ?? 0), 0);
const top = computed(() => Math.max(1e-9, ...props.sides.map(sizeOf)));
</script>

<template>
  <div class="sides" role="group" :aria-label="label">
    <section v-for="side in sides" :key="side.key">
      <p class="sides__is"><strong class="num">{{ say(side.total) }}</strong><span>{{ side.name }}</span></p>
      <PartsBand :label="side.name" :items="side.items" :say="say" :of="sizeOf(side) / top" />
    </section>
  </div>
</template>

<style scoped>
.sides { display: grid; gap: var(--space-5); }
.sides__is { display: flex; flex-wrap: wrap; align-items: baseline; gap: 0 var(--space-3); margin: 0 0 var(--space-2); font-size: var(--type-2); font-weight: var(--weight-word); color: var(--text-2); }
.sides__is strong { font-size: var(--figure-large); font-weight: var(--weight-lead); line-height: var(--leading-tight); color: var(--text); }
.sides :deep(.band__all) { block-size: 44px; }
.sides :deep(.band) { gap: var(--space-2); }
.sides :deep(.band__key strong) { font-size: var(--type-3); }
</style>
