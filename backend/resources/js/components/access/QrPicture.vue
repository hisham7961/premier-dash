<script setup>
/*
 * The picture an authenticator app reads.
 *
 * Drawn from what the server sent as an image and not as markup, so nothing in it can run, and under a
 * name the browser makes up, so what is in it stands in no address.
 */
import { onBeforeUnmount, ref, watch } from 'vue';

const props = defineProps({
    /** The picture itself, as SVG. */
    svg: { type: String, required: true },
    alt: { type: String, required: true },
});

const address = ref(null);

function letGo() {
    if (address.value) URL.revokeObjectURL(address.value);
    address.value = null;
}

watch(() => props.svg, (svg) => {
    letGo();
    address.value = URL.createObjectURL(new Blob([svg], { type: 'image/svg+xml' }));
}, { immediate: true });

onBeforeUnmount(letGo);
</script>

<template>
    <img class="qr" :src="address" :alt="alt" width="200" height="200" />
</template>

<style scoped>
/* White in both themes: an app reads dark on light, and some read nothing else. */
.qr {
    display: block;
    padding: var(--space-2);
    border: 1px solid var(--border);
    border-radius: var(--radius-md);
    background: #fff;
}
</style>
