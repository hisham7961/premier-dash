<script setup>
/*
 * The answer a `useResource` holds, or what stands in its place until there is one.
 *
 * An answer already on screen stays there while the same question is asked again, so saving a row
 * does not blank the page around it. A question that has changed has been cleared, and draws the
 * skeleton. A closed page repeats what the server said is missing, where it said so.
 */
import { computed } from 'vue';
import StateBlock from './StateBlock.vue';
import { whyClosed } from '../lib/refusals.js';
import { useI18n } from '../i18n/index.js';

const props = defineProps({
    resource: { type: Object, required: true },
    rows: { type: Number, default: 4 },
});

const { locale } = useI18n();
const state = computed(() => props.resource.state.value);
const why = computed(() => (state.value === 'forbidden' ? whyClosed(props.resource.error?.value, locale.value) : null));
const answered = computed(
    () => props.resource.data.value !== null && (state.value === 'ready' || state.value === 'loading'),
);
</script>

<template>
    <slot v-if="answered" />
    <StateBlock
        v-else
        :state="state === 'idle' ? 'loading' : state"
        :body="why"
        :rows="rows"
        @retry="resource.load()"
    />
</template>
