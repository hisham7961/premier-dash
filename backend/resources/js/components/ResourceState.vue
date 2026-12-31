<script setup>
/*
 * The answer a `useResource` holds, or what stands in its place until there is one.
 *
 * An answer already on screen stays there while the same question is asked again, so saving a row
 * does not blank the page around it. Where only the page's own narrowing changed, it stands
 * dimmed until the new answer comes. A question about somebody else has been cleared, and draws the
 * skeleton. A closed page repeats what the server said is missing, where it said so. An answer that could
 * not be renewed because nobody could be reached stays, under a line that says it is old.
 */
import { computed } from 'vue';
import AlertBanner from './AlertBanner.vue';
import StateBlock from './StateBlock.vue';
import UiButton from './UiButton.vue';
import { refusalsOf, whyClosed } from '../lib/refusals.js';
import { useAuthStore } from '../stores/auth.js';
import { useI18n } from '../i18n/index.js';

const props = defineProps({
    resource: { type: Object, required: true },
    rows: { type: Number, default: 4 },
    /** It stands in place of the whole page, so what it says until there is an answer names the page. */
    page: { type: Boolean, default: false },
});

const { t, locale } = useI18n();
const auth = useAuthStore();

/** A whole page about one thing that is not there says so. Asking again would not bring it. */
const state = computed(() => (props.page && props.resource.state.value === 'error' && props.resource.error?.value?.status === 404 ? 'missing' : props.resource.state.value));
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
    <div v-if="answered" class="answer" :aria-busy="resource.isEarlier?.value ? 'true' : null">
        <AlertBanner v-if="resource.isOld?.value" :body="t('states.oldAnswer')">
            <template #actions><UiButton variant="secondary" size="sm" @click="resource.load()">{{ t('app.retry') }}</UiButton></template>
        </AlertBanner>
        <slot />
    </div>
    <!-- A page that knows its own shape draws it here (`coming`), with the same state and the same way to ask again. -->
    <!-- In place of the whole page it is one element, like the answer, so that the page can come and go. -->
    <div v-else-if="$slots.coming && page" class="answer"><slot name="coming" :state="state === 'idle' ? 'loading' : state" :closed="closed" :again="() => resource.load()" /></div>
    <slot v-else-if="$slots.coming" name="coming" :state="state === 'idle' ? 'loading' : state" :closed="closed" :again="() => resource.load()" />
    <StateBlock
        v-else
        :state="state === 'idle' ? 'loading' : state"
        :rows="rows"
        :page="page"
        v-bind="closed"
        @retry="resource.load()"
    />
</template>

<style scoped>
/* It is there to say something, and takes no part in how the page is laid out. */
.answer { display: contents; }
.answer[aria-busy='true'] > :slotted(*) { opacity: 0.62; transition: opacity var(--time-quick) var(--exit); }
</style>
