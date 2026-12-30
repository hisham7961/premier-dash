<script setup>
/*
 * Two amounts that ought to be one, face to face on one scale: each runs from the middle outward, and what the shorter one lacks is hatched
 * at its end. A side nobody has told is an outline as long as the other. The amounts stand over or under it, always.
 *
 *     <Facing one="48.500" other="41.250" hue="azure" />
 */
import { computed } from 'vue';
import Stretch from './Stretch.vue';

const props = defineProps({
    one: { type: [String, Number], default: null },
    other: { type: [String, Number], default: null },
    hue: { type: String, default: 'azure' },
    /** What the gap is: late or owed is coral, on its way or let pass is amber or teal. */
    gap: { type: String, default: 'coral' },
});
const of = (value) => (value === null ? null : Math.abs(Number(value)));
const most = computed(() => Math.max(of(props.one) ?? 0, of(props.other) ?? 0) || 1);
const sides = computed(() => ['one', 'other'].map((key) => {
    const value = of(props[key]);
    const share = value === null ? 0 : (value / most.value) * 100;

    return { key, isUntold: value === null, share, lacks: value === null ? 0 : 100 - share };
}));
</script>

<template>
  <div class="facing" aria-hidden="true">
    <span v-for="side in sides" :key="side.key" :class="`facing__${side.key}`">
      <Stretch v-if="side.isUntold" look="empty" :round="10" class="facing__part" />
      <template v-else>
        <Stretch v-if="side.share > 0" :hue="hue" :round="10" class="facing__part" :style="{ flex: `0 1 ${side.share}%` }" />
        <Stretch v-if="side.lacks > 0" look="open" :hue="gap" :round="10" class="facing__part facing__gap" />
      </template>
    </span>
  </div>
</template>

<style scoped>
.facing { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); grid-template-rows: minmax(0, 1fr); gap: var(--space-1); block-size: var(--facing, 56px); }
.facing span { display: flex; gap: var(--space-1); min-inline-size: 0; }
.facing__one { flex-direction: row-reverse; }
.facing__part { flex: 1 1 0; block-size: 100%; min-inline-size: 4px; }
</style>
