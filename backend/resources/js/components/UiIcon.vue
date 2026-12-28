<script setup>
/*
 * A mark, by the name `lib/icons.js` has it under: `<UiIcon name="finance" :size="18" />`.
 *
 * It takes the colour of the text beside it and is never read out: whatever it stands for is said in words next to it. A name
 * that nobody declared draws nothing at all and says so while the product is being built, because an empty badge looks
 * like a decoration and nobody reports it.
 */
import { computed } from 'vue';
import { ICONS, isMark, OWN } from '../lib/icons.js';

const props = defineProps({
    name: { type: String, required: true },
    size: { type: [Number, String], default: 18 },
});

const declared = computed(() => {
    const known = isMark(props.name);
    // eslint-disable-next-line no-console
    if (!known && import.meta.env?.DEV) console.error(`UiIcon: no mark is declared for "${props.name}"`);

    return known;
});
</script>

<template>
    <component :is="ICONS[name]" v-if="declared && ICONS[name]" class="icon" :size="size" :stroke-width="1.6" aria-hidden="true" focusable="false" />
    <svg
        v-else-if="declared"
        class="icon"
        :width="size"
        :height="size"
        viewBox="0 0 24 24"
        fill="none"
        stroke="currentColor"
        stroke-width="1.6"
        stroke-linecap="round"
        stroke-linejoin="round"
        aria-hidden="true"
        focusable="false"
    >
        <path v-for="(d, i) in OWN[name]" :key="i" :d="d" />
    </svg>
</template>

<style scoped>
.icon {
    display: block;
    flex-shrink: 0;
}
</style>
