<script setup>
/* Copies what stands beside it. Where the browser gives the page no clipboard there is no button, and the text can be marked. */
import { ref } from 'vue';
import UiButton from './UiButton.vue';

const props = defineProps({
    text: { type: String, required: true },
    label: { type: String, required: true },
    /** What the button says once it is copied. */
    copied: { type: String, required: true },
});

const offered = Boolean(globalThis.navigator?.clipboard);
const done = ref(false);

async function copy() {
    try {
        await navigator.clipboard.writeText(props.text);
        done.value = true;
    } catch {
        // Refused by the browser. What the button says stays as it was, and so it does not say that it was copied.
        done.value = false;
    }
}
</script>

<template>
    <UiButton v-if="offered" size="sm" @click="copy">
        <span aria-live="polite">{{ done ? copied : label }}</span>
    </UiButton>
</template>
