<script setup>
/*
 * A list whose rows go to their new places. Sorted, filtered, decided: what stays moves, what is new appears where
 * it stands, what left fades and the next one steps up. A row that opens in the list pushes the others down.
 *
 *     <MovingRows tag="ul"><li v-for="one in rows" :key="one.id">…</li></MovingRows>
 *
 * The rows need a lasting `key`, or the list says that the third row changed its words and not that it left.
 */
import { onBeforeUpdate, onUpdated, ref } from 'vue';
import { remember } from '../../lib/motion.js';

defineProps({
    tag: { type: String, default: 'ul' },
});

const host = ref(null);
let settle = () => {};
onBeforeUpdate(() => { settle = remember(host.value); });
onUpdated(() => settle());
</script>

<template>
  <component :is="tag" ref="host"><slot /></component>
</template>
