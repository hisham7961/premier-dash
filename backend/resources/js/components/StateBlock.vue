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
 * Three sizes: `line` in a sentence, `panel` where a list or a tile would be, `page` where it is all there is and names the page as well. The
 * two larger ones have a drawing of the state (`ui/StateScene.vue`). What the reader can do about it instead goes into the slot.
 *
 * Whatever it was asked for as, where it is all the page has to show it takes the window (`composables/useFirstWindow.js`): its first sentence leads,
 * the drawing stands beside it, the act that begins the page stands under the sentence, and at the foot lies the outline of what the page will show
 * (`ui/FirstShape.vue`; `shape` says which, else the address does). Where the slot offers nothing to do, what the page offers at the end of
 * the row of its pages comes here for as long.
 */
import { computed, getCurrentInstance, inject, onBeforeUnmount, ref, watch } from 'vue';
import { useI18n } from '../i18n/index.js';
import { useFillsDown } from '../composables/useFillsDown.js';
import { useWindowName } from '../composables/useWindowName.js';
import { takeActs, useFirstWindow } from '../composables/useFirstWindow.js';
import { shapeOf } from '../lib/firstShape.js';
import { firstSentence } from '../lib/sentences.js';
import UiButton from './UiButton.vue';
import UiIcon from './UiIcon.vue';
import FirstShape from './ui/FirstShape.vue';
import StateScene from './ui/StateScene.vue';

const props = defineProps({
    state: { type: String, required: true }, // loading | empty | missing | error | forbidden | off | offline | unknown | old | partly
    title: { type: String, default: null },
    body: { type: String, default: null },
    /** What it is said of, over the title: a period, a register, whose it is. */
    over: { type: String, default: null },
    retryable: { type: Boolean, default: true },
    rows: { type: Number, default: 3 },
    /** `line` for a region that says in one sentence what would fill it, `panel` for a list or a tile. */
    depth: { type: String, default: 'panel' },
    /** The third depth: this is all there is on the page, and its title is the title of the page and of its window. */
    page: { type: Boolean, default: false },
    /** The outline under an empty page: `rows`, `days`, `columns`, `matrix`, `cards`, `paper`, `links`, `reading`, `rooms`; `none` for none. */
    shape: { type: String, default: null },
    /** It stays as small as it is where another piece of the page is what leads. */
    stays: { type: Boolean, default: false },
    /** It opens the page whatever stands under it: large, on the ground of a lead, and as high as its words need. */
    leads: { type: Boolean, default: false },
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

/** Under a head that names the page already it says what is the matter and is no second name of it. */
const names = props.page && !inject('page.named', false);
const host = ref(null);
/** While it is on its way, what stands under it in the page waits. */
const coming = ref(null);
useFillsDown(coming);
const acts = ref(null);
const isLine = computed(() => props.depth === 'line' && !props.page);
/** In a line the act stands where the page listens for it; a page with another way out writes that into the slot. */
const isHeard = getCurrentInstance()?.vnode.props?.onRetry !== undefined;
const { room, isLead: isOnPage, isLast, isWholeWindow } = useFirstWindow(host, () => props.state !== 'loading' && !props.stays, () => isLine.value && !props.leads);
const isWhole = computed(() => (room.value !== null || props.leads) && props.state !== 'loading');
const isLead = computed(() => props.leads || isOnPage.value);
/* A register with nothing in it says so once: its count of nought steps back while this has the window. */
const ofRegister = inject('register.nothing', null);
if (ofRegister) watch(isWhole, (is) => { ofRegister.value = is; });
/* And it keeps no place for a count that will not come, however small the message stands that says why. */
const missedBy = inject('register.missed', null);
if (missedBy) {
    watch(() => ['error', 'forbidden', 'offline'].includes(props.state), (is) => { missedBy.value = is; }, { immediate: true });
    onBeforeUnmount(() => { missedBy.value = false; });
}
/** What leads: the title that was given, else the first sentence of what is told, with the rest of it under it. */
const says = computed(() => (isWhole.value && [null, told()].includes(props.title) && told() && (isLine.value || props.state === 'empty') ? firstSentence(told()) : isLine.value && !isWhole.value ? [null, told() || props.title] : [titled(), told()]));
const isLong = computed(() => (says.value[0] ?? '').length > 58);
const outline = computed(() => (room.value !== null && isWholeWindow.value && ['empty', 'off'].includes(props.state) ? props.shape ?? shapeOf(globalThis.location?.pathname ?? '') : 'none'));
/** The acts of the page come here where nothing else is offered: the place is asked once it stands. */
const isTaking = takeActs(computed(() => (isWhole.value && props.state === 'empty' ? acts.value : null)));
</script>

<template>
    <div v-if="state === 'loading'" ref="coming" class="stateblock state--loading" aria-busy="true" :aria-label="t('states.loading')">
        <h1 v-if="names" class="sr-only">{{ titled() }}</h1>
        <div v-for="n in rows" :key="n" class="state__row" :style="{ '--n': n }"><span class="skeleton state__part" /><span class="skeleton state__part" /></div>
    </div>

    <div
        v-else ref="host" class="stateblock" :class="{ 'state--line': isLine && !isWhole, 'state--page': page && !isWhole, 'state--whole': isWhole, 'state--lead': isWhole && isLead, 'state--last': isLast, 'state--opens': isWhole && outline === 'none', ink: isWhole && isLead }"
        :role="isLine ? null : 'status'" :style="isWhole ? { '--room': room === null ? 'auto' : `${room}px` } : null"
    >
        <UiIcon v-if="isLine && !isWhole" :name="MARKS[state] ?? 'info'" :size="16" class="state__sign" />
        <div v-else class="state__icon" :class="`state__icon--${state}`" aria-hidden="true"><StateScene :state="state" :wide="isWhole" /></div>
        <p v-if="over && !isLine" class="state__over">{{ over }}</p>
        <component :is="names ? 'h1' : 'p'" v-if="says[0]" class="t-h3 state__title" :class="{ 'state__title--long': isLong }">
            {{ says[0] }}
        </component>
        <p v-if="says[1]" class="state__body" :class="{ 't-body-sm': !isLine }">
            {{ says[1] }}
        </p>
        <div ref="acts" class="state__acts" :class="{ 'state__acts--taken': isTaking }">
            <template v-if="!isLine"><UiButton v-if="retryable && (state === 'error' || state === 'offline' || state === 'old')" variant="primary" :size="page || isWhole ? 'md' : 'sm'" icon="sync" @click="$emit('retry')">
                {{ t('app.retry') }}
            </UiButton></template>
            <UiButton v-else-if="isHeard && retryable && ['error', 'offline', 'old'].includes(state)" size="sm" @click="$emit('retry')">{{ t('app.retry') }}</UiButton>
            <slot />
        </div>
        <FirstShape v-if="outline !== 'none'" :shape="outline" class="state__shape" />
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
.state--page > .state__acts > :deep(.btn) { margin-block-start: var(--space-5); }

/* What can be done stands in the grid of the block, but where the block has the window: there it is a row of its own. */
.state__acts { display: contents; }
.stateblock:not(.state--line, .state--loading, .state--whole) > .state__acts > :deep(*) { grid-column: 2; }

/* In a piece as narrow as a hand the drawing stands over its words: beside them they would have a word a line. */
@container (max-width: 340px) {
    .stateblock:not(.state--line, .state--loading, .state--whole, .state--page) { grid-template-columns: minmax(0, 1fr); row-gap: var(--space-1); padding-inline: 0; }
    .stateblock:not(.state--line, .state--loading, .state--whole, .state--page) > * { grid-column: 1; }
    .stateblock:not(.state--line, .state--loading, .state--whole, .state--page) > .state__icon { grid-row: auto; inline-size: 144px; justify-self: start; }
    .stateblock:not(.state--line, .state--loading, .state--whole, .state--page) > .state__acts > :deep(*) { grid-column: 1; }
}

/*
 * All the page has to show: the sentence, the drawing beside it as wide as half of it, what begins it, and at the foot the outline of what
 * will stand here. A row is never lower than its words, so that they do not run out over the edge above them. It leads the page, so its ground is the ground of a lead; on a panel that is there already it takes none.
 */
.stateblock.state--whole {
    position: relative;
    grid-template: 'says scene' minmax(min-content, 1fr) 'body scene' auto 'acts scene' minmax(min-content, 1fr) 'shape shape' minmax(0, 0.8fr) / minmax(0, 1fr) minmax(0, 1fr);
    align-items: start;
    align-content: stretch;
    justify-items: stretch;
    gap: 0 var(--space-6);
    block-size: var(--room);
    min-block-size: min-content;
    padding: var(--space-6) var(--space-7) 0;
    overflow: clip;
    color: var(--text);
}
.state--lead.state--last { margin-block-end: calc(var(--space-3) - var(--space-7)); }
.state--lead { border-radius: var(--corner-tile); box-shadow: inset 0 0 0 1px var(--lit-b), var(--sheet-shade); }
.stateblock.state--opens { grid-template: 'says scene' minmax(min-content, 1fr) 'body scene' auto 'acts scene' minmax(min-content, 1fr) / minmax(0, 1fr) minmax(0, 1fr); padding-block-end: var(--space-6); }
/* The line over the title has a row of its own where the piece is no taller than its words. */
.state--opens:has(> .state__over) { padding-block-start: var(--space-8); }
.state--opens > .state__icon { max-inline-size: 460px; justify-self: end; inline-size: 100%; }
.state--whole > .state__icon { grid-area: scene; align-self: center; margin: 0; }
.state__over { margin: 0; font-size: var(--type-1); color: var(--text-2); }
.state--whole > .state__over { position: absolute; grid-area: auto; inset-block-start: var(--space-5); inset-inline-start: var(--space-7); font-size: var(--type-2); font-weight: var(--weight-word); }
.state--whole > .state__title { grid-area: says; align-self: end; max-inline-size: 18ch; font-size: clamp(var(--type-5), 3.4vw, var(--type-6)); font-weight: var(--weight-lead); line-height: var(--leading-head); text-wrap: balance; }
.state--whole > .state__title--long { max-inline-size: 30ch; font-size: var(--type-5); }
.state--whole > .state__title:lang(ar) { line-height: var(--leading-body); }
.state--whole > .state__body { grid-area: body; margin-block-start: var(--space-3); max-inline-size: 46ch; font-size: var(--type-3); line-height: var(--leading-body); color: var(--text-2); }
.state--whole > .state__acts { grid-area: acts; display: flex; flex-wrap: wrap; align-items: center; gap: var(--space-2) var(--space-3); margin-block-start: var(--space-5); }
.state--whole > .state__acts:not(:has(*)) { margin: 0; }
.state--whole > .state__acts > :deep(p) { margin: 0; font-size: var(--type-2); color: var(--text-2); }
.state--whole > .state__acts > :deep(.btn) { margin: 0; min-height: 44px; padding-inline: var(--space-5); }
/* One of them begins the page, and it has the colour of an act: the first of its own, the last of what the page offers in its head, where what adds
   something stands at the end. A page that offers one in that colour itself has said which. */
.state--whole > .state__acts:not(.state__acts--taken, :has(.btn--primary, .btn--signal)) > :deep(:is(.btn, a):first-child),
.state--whole > .state__acts--taken:not(:has(.btn--primary, .btn--signal)) > :deep(:is(.btn, a):last-child) { display: inline-flex; align-items: center; min-height: 44px; padding-inline: var(--space-5); border-radius: var(--corner-pill); background: var(--bone); color: var(--on-bone); font-size: var(--type-1); font-weight: var(--weight-name); text-decoration: none; box-shadow: none; }
.state--whole > .state__shape { grid-area: shape; align-self: stretch; margin-inline: calc(-1 * var(--space-7)); padding-inline: var(--space-7); }
@media (max-width: 720px) {
    .stateblock { grid-template-columns: 88px minmax(0, 1fr); column-gap: var(--space-4); padding: var(--space-4); }
    .state--page { grid-template-columns: minmax(0, 1fr); min-height: 0; padding-block: var(--space-6); }
    .state--page > *, .stateblock.state--page:not(.state--line, .state--loading, .state--whole) > .state__acts > :deep(*) { grid-column: 1; }
    .state--page > .state__icon { grid-row: auto; max-inline-size: 260px; margin-block-end: var(--space-4); }
}
/* In a narrow piece the drawing stands over the words, which would else stand one to a line beside it. */
@container (max-width: 420px) {
    .stateblock:not(.state--line, .state--loading, .state--whole) { grid-template-columns: minmax(0, 1fr); padding-inline: var(--table-inset, 0); }
    .stateblock:not(.state--line, .state--loading, .state--whole) > *, .stateblock:not(.state--line, .state--loading, .state--whole) > .state__acts > :deep(*) { grid-column: 1; }
    .stateblock:not(.state--line, .state--whole) > .state__icon { grid-row: auto; max-inline-size: 176px; margin-block-end: var(--space-3); }
}
/* On a phone the words lead and the drawing lies over the outline, whole, and as high as there is room. */
@media (max-width: 899px) {
    /* It stands in place of a whole page and brings the edges the body of a page would have given it. */
    :is(.shell__content, .center__page) > .stateblock { margin: var(--space-2) var(--space-4) 0; }
    .stateblock.state--whole { grid-template: 'says' auto 'body' auto 'acts' auto 'scene' minmax(110px, 1fr) 'shape' minmax(72px, 0.9fr) / minmax(0, 1fr); gap: 0; padding: var(--space-6) var(--space-5) 0; }
    .stateblock.state--opens { grid-template: 'says' auto 'body' auto 'acts' auto 'scene' minmax(110px, 1fr) / minmax(0, 1fr); padding-block-end: var(--space-4); }
    .state--whole > .state__over { inset-block-start: var(--space-4); inset-inline-start: var(--space-5); font-size: var(--type-1); }
    .stateblock.state--whole:has(> .state__over) { padding-block-start: var(--space-7); }
    .state--whole > .state__title, .state--whole > .state__title--long { max-inline-size: none; font-size: var(--type-5); }
    .state--whole > .state__body { font-size: var(--type-2); }
    .state--whole > .state__icon { align-self: stretch; max-inline-size: 420px; margin-block-start: var(--space-4); justify-self: center; }
    .state--whole > .state__icon > :deep(svg) { block-size: 100%; }
    .state--whole > .state__shape { margin-inline: calc(-1 * var(--space-5)); padding-inline: var(--space-5); }
}
.stateblock:not(.state--line, .state--whole) > .state__acts > :deep(.btn) { margin-block-start: var(--space-3); }
</style>
