<script setup>
/* Copies what stands beside it. Where the browser gives the page no clipboard there is no button, and the text can be marked. */
import { ref } from 'vue';
import UiButton from '../components/UiButton.vue';
import { say } from './language.js';

const props = defineProps({
    text: { type: String, required: true },
    label: { type: String, required: true },
});

const offered = Boolean(navigator.clipboard);
const copied = ref(false);

async function copy() {
    try {
        await navigator.clipboard.writeText(props.text);
        copied.value = true;
    } catch {
        // Refused by the browser. What the button says stays as it was, and so it does not say that it was copied.
        copied.value = false;
    }
}
</script>

<template>
    <UiButton v-if="offered" size="sm" @click="copy">
        <span aria-live="polite">{{ copied ? say('recover.copied') : label }}</span>
    </UiButton>
</template>
