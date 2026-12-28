<script setup>
/*
 * A wall: many answers at once, none of them a card like the next. The first is the great one and stands two rows high with two beside
 * it; what follows shares its rows in turns, seven and five, then five and seven, and one that is left over takes a row to itself.
 *
 *     <Wall :count="panels.length"><template #default="{ index, wide, tall }"><Tile :wide="wide" :tall="tall" … /></template></Wall>
 */
import { computed } from 'vue';
import TileGrid from './TileGrid.vue';

const props = defineProps({ count: { type: Number, required: true } });
const laid = computed(() => Array.from({ length: props.count }, (_, index) => {
    if (props.count === 1) return { index, wide: 12, tall: 1 };
    if (props.count === 2) return { index, wide: index === 0 ? 8 : 4, tall: 1 };
    if (index < 3) return { index, wide: index === 0 ? 8 : 4, tall: index === 0 ? 2 : 1 };
    const left = index - 3, isLast = index === props.count - 1;
    if (left % 2 === 0 && isLast) return { index, wide: 12, tall: 1 };

    return { index, wide: [7, 5, 5, 7][left % 4], tall: 1 };
}));
</script>

<template>
  <TileGrid class="wall"><template v-for="one in laid" :key="one.index"><slot v-bind="one" /></template></TileGrid>
</template>
