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
import { refusalsOf, whyClosed } from '../lib/refusals.js';
import { useAuthStore } from '../stores/auth.js';
import { useI18n } from '../i18n/index.js';

const props = defineProps({
    resource: { type: Object, required: true },
    rows: { type: Number, default: 4 },
});

const { t, locale } = useI18n();
const auth = useAuthStore();

const state = computed(() => props.resource.state.value);
const answered = computed(
    () => props.resource.data.value !== null && (state.value === 'ready' || state.value === 'loading'),
);
/** Somebody from outside has no role here to be missing a permission. The server says why in its own words. */
const closed = computed(() => {
    if (state.value !== 'forbidden') return {};
    const error = props.resource.error?.value;

    return auth.isFromOutside
        ? { title: t('legal.portal.closed.title'), body: refusalsOf(error, t, locale.value)[0] }
        : { body: whyClosed(error, locale.value) };
});
</script>

<template>
    <slot v-if="answered" />
    <StateBlock
        v-else
        :state="state === 'idle' ? 'loading' : state"
        :rows="rows"
        v-bind="closed"
        @retry="resource.load()"
    />
</template>
