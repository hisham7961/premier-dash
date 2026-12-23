<script setup>
/*
 * The states every list and panel must implement: loading, empty, error, forbidden, off, offline,
 * stale and unknown. Putting them in one component is how they stay consistent — and how a
 * forbidden page explains the missing permission instead of pretending the page is missing.
 *
 * Unknown is not empty. Empty says there is nothing; unknown says that nobody can tell yet. Off is
 * neither, and no refusal: the reader may open it, and somebody turned that part of the center off.
 * Missing is a record that is not there, or is another company's: trying again does not bring it.
 *
 * What the reader can do about it instead goes into the slot.
 */
import { useI18n } from '../i18n/index.js';
import { useWindowName } from '../composables/useWindowName.js';
import UiButton from './UiButton.vue';

const props = defineProps({
    state: { type: String, required: true }, // loading | empty | missing | error | forbidden | off | offline | unknown
    title: { type: String, default: null },
    body: { type: String, default: null },
    retryable: { type: Boolean, default: true },
    rows: { type: Number, default: 3 },
    /** Where this is all there is on the page, its title is the title of the page and of its window. */
    page: { type: Boolean, default: false },
});
defineEmits(['retry']);

const { t } = useI18n();

const titled = () => {
    if (props.title !== null) return props.title;
    if (props.state === 'missing') return t('states.notFound');

    return t(props.state === 'loading' ? 'states.loading' : `states.${props.state}Title`);
};
const told = () => props.body ?? (props.state === 'missing' ? t('legal.decision.notHereBody') : t(`states.${props.state}Body`, {}, ''));

if (props.page) useWindowName(() => [titled()]);
</script>

<template>
    <div v-if="state === 'loading'" class="state state--loading" aria-busy="true" :aria-label="t('states.loading')">
        <h1 v-if="page" class="sr-only">{{ titled() }}</h1>
        <div v-for="n in rows" :key="n" class="skeleton state__row" :style="{ width: `${100 - n * 7}%` }" />
    </div>

    <div v-else class="state" role="status">
        <div class="state__icon" :class="`state__icon--${state}`" aria-hidden="true">
            <span v-if="state === 'forbidden'">&#128274;</span>
            <span v-else-if="state === 'error'">&#9888;</span>
            <span v-else-if="state === 'offline'">&#9888;</span>
            <span v-else-if="state === 'unknown'">?</span>
            <span v-else>&#9675;</span>
        </div>
        <component :is="page ? 'h1' : 'p'" class="t-h3 state__title">
            {{ titled() }}
        </component>
        <p class="t-body-sm state__body">
            {{ told() }}
        </p>
        <UiButton v-if="retryable && (state === 'error' || state === 'offline')" variant="secondary" size="sm" @click="$emit('retry')">
            {{ t('app.retry') }}
        </UiButton>
        <slot />
    </div>
</template>

<style scoped>
.state {
    display: flex;
    flex-direction: column;
    align-items: center;
    justify-content: center;
    text-align: center;
    gap: 8px;
    padding: 32px 20px;
}
.state--loading {
    align-items: stretch;
    gap: 10px;
    padding: 16px 0;
}
.state__row {
    height: 14px;
}
.state__icon {
    width: 44px;
    height: 44px;
    border-radius: 999px;
    display: grid;
    place-items: center;
    font-size: 20px;
    background: var(--neutral-tint);
    color: var(--neutral);
}
.state__icon--forbidden { background: var(--warning-tint); color: var(--warning-text); }
.state__icon--error { background: var(--danger-tint); color: var(--danger-text); }
.state__icon--offline { background: var(--warning-tint); color: var(--warning-text); }
.state__title {
    margin: 0;
    color: var(--text);
}
.state__body {
    margin: 0;
    color: var(--text-muted);
    max-width: 46ch;
}
</style>
