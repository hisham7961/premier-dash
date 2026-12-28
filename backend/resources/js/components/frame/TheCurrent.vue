<script setup>
/* The letter of the house written by a current, over the whole of what it stands in. What is asked stands on `beside`, and the letter takes the room that leaves. */
import { onBeforeUnmount, onMounted, ref } from 'vue';
import { comeIn, draw } from './theCurrent.js';

const props = defineProps({
    /** Finds the element the current leads to. */
    beside: { type: Function, required: true },
});

const host = ref(null);
let [stop, watching, theme] = [() => {}, null, null];

function asked() {
    const box = host.value.getBoundingClientRect();
    const [width, height] = [box.width, box.height];
    const pane = props.beside()?.getBoundingClientRect();
    const rtl = document.documentElement.dir === 'rtl';
    const ratio = Math.min(2, window.devicePixelRatio || 1);
    if (!pane) return { room: { x: 0, y: 0, w: width, h: height }, width, height, toLeft: rtl, ratio };
    // Under it in a small window, at its side in a wide one.
    if (pane.width > width * 0.8) return { room: { x: 0, y: 0, w: width, h: Math.max(120, pane.top - box.top) }, width, height, toLeft: rtl, ratio };
    const left = pane.left - box.left;

    return { room: left > width / 2 ? { x: 0, y: 0, w: left, h: height } : { x: left + pane.width, y: 0, w: width - left - pane.width, h: height }, width, height, toLeft: rtl, ratio };
}

onMounted(() => {
    if (!host.value?.getContext || typeof ResizeObserver === 'undefined') return;
    const still = window.matchMedia('(prefers-reduced-motion: reduce)').matches;
    stop = comeIn(host.value, asked, { still });
    let first = true;
    watching = new ResizeObserver(() => { if (first) { first = false; return; } stop(); draw(host.value, asked()); });
    watching.observe(host.value);
    if (typeof MutationObserver !== 'undefined') theme = new MutationObserver(() => { stop(); requestAnimationFrame(() => host.value && draw(host.value, asked())); });
    theme?.observe(document.documentElement, { attributes: true, attributeFilter: ['data-theme', 'dir'] });
});
onBeforeUnmount(() => { stop(); watching?.disconnect(); theme?.disconnect(); });
</script>

<template><canvas ref="host" class="current" aria-hidden="true" /></template>

<style scoped>
.current { --current-ground: dark; position: absolute; inset: 0; inline-size: 100%; block-size: 100%; pointer-events: none; }
:root[data-theme='light'] .current { --current-ground: light; }
</style>
