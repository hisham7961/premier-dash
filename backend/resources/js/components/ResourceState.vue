<script setup>
/*
 * The answer a `useResource` holds, or what stands in its place until there is one.
 *
 * An answer already on screen stays there while the same question is asked again, so saving a row
 * does not blank the page around it. A question that has changed has been cleared, and draws the
 * skeleton.
 */
import { computed } from 'vue';
import StateBlock from './StateBlock.vue';

const props = defineProps({
    resource: { type: Object, required: true },
    rows: { type: Number, default: 4 },
});

const state = computed(() => props.resource.state.value);
const answered = computed(
    () => props.resource.data.value !== null && (state.value === 'ready' || state.value === 'loading'),
);
</script>

<template>
    <slot v-if="answered" />
    <StateBlock
        v-else
        :state="state === 'idle' ? 'loading' : state"
        :rows="rows"
        @retry="resource.load()"
    />
</template>
