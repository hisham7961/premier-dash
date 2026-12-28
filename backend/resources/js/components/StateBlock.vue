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
import UiIcon from './UiIcon.vue';

const props = defineProps({
    state: { type: String, required: true }, // loading | empty | missing | error | forbidden | off | offline | unknown
    title: { type: String, default: null },
    body: { type: String, default: null },
    retryable: { type: Boolean, default: true },
    rows: { type: Number, default: 3 },
    /** `line` for a region that says in one sentence what would fill it, `panel` for a list or a tile. */
    depth: { type: String, default: 'panel' },
    /** The third depth: this is all there is on the page, and its title is the title of the page and of its window. */
    page: { type: Boolean, default: false },
});
defineEmits(['retry']);

const MARKS = { empty: 'nothing', missing: 'search', error: 'alert', forbidden: 'locked', off: 'power', offline: 'offline', unknown: 'definitions' };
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

    <div v-else-if="depth === 'line'" class="state state--line">
        <UiIcon :name="MARKS[state] ?? 'info'" :size="16" class="state__sign" />
        <p class="state__body">{{ told() }}</p>
        <slot />
    </div>

    <div v-else class="state" :class="{ 'state--page': page }" role="status">
        <div class="state__icon" :class="`state__icon--${state}`" aria-hidden="true">
            <UiIcon :name="MARKS[state] ?? 'info'" :size="page ? 28 : 20" />
        </div>
        <component :is="page ? 'h1' : 'p'" class="t-h3 state__title">
            {{ titled() }}
        </component>
        <p v-if="told()" class="t-body-sm state__body">
            {{ told() }}
        </p>
        <UiButton v-if="retryable && (state === 'error' || state === 'offline')" variant="secondary" size="sm" @click="$emit('retry')">
            {{ t('app.retry') }}
        </UiButton>
        <slot />
    </div>
</template>

<style scoped>
/* What stands here instead of what was asked for. In the text of the page, not in its middle: it is read where the answer would be. */
.state {
    display: grid;
    grid-template-columns: auto minmax(0, 1fr);
    align-items: center;
    justify-items: start;
    gap: var(--space-1) var(--space-3);
    padding: var(--space-5);
}
.state > * { grid-column: 2; }
.state--loading {
    grid-template-columns: minmax(0, 1fr);
    justify-items: stretch;
    gap: var(--space-3);
}
.state.state--loading > * { grid-column: 1; }
.state__row { height: 16px; }
/* The mark of a state is a mark, not a badge: no disc, no tint, the weight of the words beside it. */
.state > .state__icon {
    grid-column: 1;
    grid-row: 1;
    display: grid;
    place-items: center;
    padding-block-start: 0.15em;
    color: var(--text-3);
}
.state > .state__icon--forbidden,
.state > .state__icon--offline { color: var(--watch); }
.state > .state__icon--error { color: var(--critical); }
.state__title {
    margin: 0;
    color: var(--text);
}
.state__body {
    margin: 0;
    color: var(--text-2);
    max-width: 62ch;
}
/* In a line: on the tile the content would have had, and on none of its own within one. */
.state--line {
    display: flex;
    flex-wrap: wrap;
    gap: var(--space-2) var(--space-3);
    padding: var(--space-4) var(--space-5);
    background: var(--tile);
    border-radius: var(--corner-tile);
}
.state--line .state__body { flex: 1 1 16rem; font-size: var(--type-1); line-height: var(--leading-body); }
.state__sign { flex: none; color: var(--text-3); }
/* All there is on the page: larger, and where a page begins. */
.state--page { gap: var(--space-2) var(--space-4); max-width: 720px; padding: var(--space-7) var(--space-5); }
.state--page > .state__icon { grid-row: 1 / span 2; align-self: start; }
.state--page .state__title { font-size: var(--type-4); font-weight: 400; }
.state:not(.state--line) > :deep(.btn),
.state:not(.state--line) > .btn { margin-block-start: var(--space-3); }
</style>
