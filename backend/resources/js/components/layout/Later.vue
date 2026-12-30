<!--
  What stands under the first window of a page with much to say. The first window is painted with the figure somebody came for, and this is
  laid out right after it: nobody presses or scrolls for it. A window nobody looks at is never painted, and is filled a moment later.

      <Gripping>…</Gripping>
      <Later>…all that stands under it…</Later>
-->
<script setup>
import { onBeforeUnmount, onMounted, ref } from 'vue';

const isDue = ref(false);
let picture = 0, moment = 0;
const show = () => { isDue.value = true; };
onMounted(() => {
    moment = setTimeout(show, 250);
    // The first picture is painted when what was asked for within it has run; what is asked for from there comes after it.
    picture = requestAnimationFrame(() => { clearTimeout(moment); moment = setTimeout(show, 0); });
});
onBeforeUnmount(() => { cancelAnimationFrame(picture); clearTimeout(moment); });
</script>

<template><slot v-if="isDue" /></template>
