<script setup>
/* Up, down or neither, as a shape beside a figure, so that better and worse are read without colour. The sign and the words stand next to it. */
defineProps({
    /** 'up' | 'down' | anything else for neither */
    direction: { type: String, default: null },
});
const SHAPES = { up: 'M5 2 9.4 8.6H.6z', down: 'M5 8.6.6 2h8.8z' };
</script>

<template>
    <svg class="direction" viewBox="0 0 10 10" aria-hidden="true" focusable="false"><path :d="SHAPES[direction] ?? 'M1 4.2h8v1.6H1z'" /></svg>
</template>

<style scoped>
.direction {
    display: inline-block;
    flex: none;
    inline-size: 0.6em;
    block-size: 0.6em;
    fill: currentColor;
}
</style>
