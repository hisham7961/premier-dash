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
 * Old is what was known last, and partly says that some of it is.
 *
 * Three sizes: `line` in a sentence, `panel` where a list or a tile would be, `page` where it is all there is. The two larger ones have
 * a drawing of the state (`ui/StateScene.vue`). What the reader can do about it instead goes into the slot.
 */
import { useI18n } from '../i18n/index.js';
import { useWindowName } from '../composables/useWindowName.js';
import UiButton from './UiButton.vue';
import UiIcon from './UiIcon.vue';
import StateScene from './ui/StateScene.vue';

const props = defineProps({
    state: { type: String, required: true }, // loading | empty | missing | error | forbidden | off | offline | unknown | old | partly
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

const MARKS = { empty: 'nothing', missing: 'search', error: 'alert', forbidden: 'locked', off: 'power', offline: 'offline', unknown: 'definitions', old: 'pending', partly: 'definitions' };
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
    <div v-if="state === 'loading'" class="stateblock state--loading" aria-busy="true" :aria-label="t('states.loading')">
        <h1 v-if="page" class="sr-only">{{ titled() }}</h1>
        <div v-for="n in rows" :key="n" class="state__row" :style="{ '--n': n }"><span class="skeleton state__part" /><span class="skeleton state__part" /></div>
    </div>

    <div v-else-if="depth === 'line'" class="stateblock state--line">
        <UiIcon :name="MARKS[state] ?? 'info'" :size="16" class="state__sign" />
        <p class="state__body">{{ told() }}</p>
        <slot />
    </div>

    <div v-else class="stateblock" :class="{ 'state--page': page }" role="status">
        <div class="state__icon" :class="`state__icon--${state}`" aria-hidden="true"><StateScene :state="state" /></div>
        <component :is="page ? 'h1' : 'p'" class="t-h3 state__title">
            {{ titled() }}
        </component>
        <p v-if="told()" class="t-body-sm state__body">
            {{ told() }}
        </p>
        <UiButton v-if="retryable && (state === 'error' || state === 'offline' || state === 'old')" variant="primary" :size="page ? 'md' : 'sm'" icon="sync" @click="$emit('retry')">
            {{ t('app.retry') }}
        </UiButton>
        <slot />
    </div>
</template>

<style scoped>
/* What stands here instead of what was asked for: its drawing, and beside it what is so and what can be done. */
.stateblock {
    display: grid;
    grid-template-columns: clamp(112px, 18cqi, 176px) minmax(0, 1fr);
    align-items: center;
    align-content: center;
    justify-items: start;
    gap: 0 var(--space-5);
    padding: var(--space-4) var(--space-5);
}
.stateblock > * { grid-column: 2; }
.stateblock > .state__icon { grid-column: 1; grid-row: 1 / span 12; align-self: center; inline-size: 100%; }
.state__title { align-self: end; margin: 0; color: var(--text); font-size: var(--type-3); font-weight: var(--weight-name); }
.state__body { align-self: start; margin: var(--space-1) 0 0; max-width: 58ch; color: var(--text-2); }

/* In the shape of what comes: a name and its figure, row after row, each a little later than the one before. */
.stateblock.state--loading { grid-template-columns: minmax(0, 1fr); justify-items: stretch; gap: var(--space-4); }
.stateblock.state--loading > * { grid-column: 1; }
.state__row { display: flex; justify-content: space-between; gap: var(--space-5); }
.state__part { block-size: 14px; border-radius: var(--corner-pill); animation-delay: calc(var(--n) * 90ms); }
.state__part:first-child { inline-size: calc(46% - var(--n) * 4%); }
.state__part:last-child { inline-size: calc(12% + var(--n) * 1%); }

/* In a line: on the tile the content would have had, and on none of its own within one. */
.state--line {
    display: flex;
    flex-wrap: wrap;
    gap: var(--space-2) var(--space-3);
    padding: var(--space-4) var(--space-5);
    background: linear-gradient(165deg, var(--fill-a, var(--tile)), var(--fill-b, var(--tile)));
    border-radius: var(--corner-tile);
}
.state--line .state__body { flex: 1 1 16rem; max-width: none; font-size: var(--type-1); line-height: var(--leading-body); }
.state__sign { flex: none; color: var(--text-3); }

/* All there is on the page: the drawing takes a side of it. */
.state--page { grid-template-columns: minmax(0, 1.1fr) minmax(0, 1fr); gap: 0 var(--space-7); min-height: calc(100dvh - 180px); max-width: 1040px; margin-inline: auto; padding: var(--space-6) var(--space-5); }
.state--page .state__title { text-wrap: balance; font-size: clamp(var(--type-5), 4vw, var(--type-6)); font-weight: var(--weight-lead); line-height: var(--leading-head); }
/* Two lines of large Arabic want room for the marks over the second. */
.state--page .state__title:lang(ar) { line-height: var(--leading-body); }
.state--page .state__body { margin-block-start: var(--space-3); font-size: var(--type-3); }
.state--page:not(.state--line) > :deep(.btn), .state--page > .btn { margin-block-start: var(--space-5); }
@media (max-width: 720px) {
    .stateblock { grid-template-columns: 88px minmax(0, 1fr); column-gap: var(--space-4); padding: var(--space-4); }
    .state--page { grid-template-columns: minmax(0, 1fr); min-height: 0; padding-block: var(--space-6); }
    .state--page > * { grid-column: 1; }
    .state--page > .state__icon { grid-row: auto; max-inline-size: 260px; margin-block-end: var(--space-4); }
}
/* In a narrow piece the drawing stands over the words, which would else stand one to a line beside it. */
@container (max-width: 420px) {
    .stateblock:not(.state--line, .state--loading) { grid-template-columns: minmax(0, 1fr); padding-inline: var(--table-inset, 0); }
    .stateblock:not(.state--line, .state--loading) > * { grid-column: 1; }
    .stateblock:not(.state--line) > .state__icon { grid-row: auto; max-inline-size: 176px; margin-block-end: var(--space-3); }
}
.stateblock:not(.state--line) > :deep(.btn),
.stateblock:not(.state--line) > .btn { margin-block-start: var(--space-3); }
</style>
