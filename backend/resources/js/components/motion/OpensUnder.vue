<script setup>
/*
 * What a row holds, opened under it: it comes out from beneath the row, and the rows after it make room.
 *
 *     <li>
 *       <button :aria-expanded="isOpen" :aria-controls="id" @click="isOpen = !isOpen">…</button>
 *       <OpensUnder :id="id" :open="isOpen">…</OpensUnder>
 *     </li>
 *
 * It is not there while it is closed, so that nothing in it is read or reached by the keyboard. The button is the
 * page's own. Heights are not worked out frame by frame: the rows stand in their new places at once and move there.
 */
import { nextTick, ref, watch } from 'vue';
import { move, remember } from '../../lib/motion.js';

const props = defineProps({ open: { type: Boolean, default: false } });

const under = ref(null);
watch(() => props.open, async (isOpen) => {
    const settle = remember(under.value?.parentElement?.parentElement);
    await nextTick();
    settle();
    if (isOpen) move(under.value?.firstElementChild, [{ opacity: 0, transform: 'translateY(-8px)' }, { opacity: 1, transform: 'none' }]);
}, { flush: 'pre' });
</script>

<template>
  <div ref="under"><div v-if="open"><slot /></div></div>
</template>
