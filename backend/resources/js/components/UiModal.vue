<script setup>
import { onMounted, onBeforeUnmount, ref, watch, nextTick } from 'vue';
import { goesAway, isOnTop, keepTabInside, standsOver } from '../lib/openDialogs.js';
import { askToLeave } from '../lib/leaving.js';
import { leadBack, placeOf } from '../lib/wayBack.js';
import { useI18n } from '../i18n/index.js';
import UiIcon from './UiIcon.vue';

const props = defineProps({
    open: { type: Boolean, default: false },
    title: { type: String, required: true },
    size: { type: String, default: 'md' }, // sm | md | lg | xl, which holds what is read beside what is written
    /** `side` stands at the end of the window and leaves the page in sight: a record beside its list. In a small window both rise from the foot. */
    place: { type: String, default: 'middle' },
    /** Asked for by another dialog, which stays open beneath it. */
    above: { type: Boolean, default: false },
    /** Something in it would be lost, besides what the dialog itself sees typed. */
    holds: { type: Boolean, default: false },
    /** What is chosen in it is no writing, and goes without a question. */
    lightly: { type: Boolean, default: false },
});
const emit = defineEmits(['close']);

const { t } = useI18n();
const panel = ref(null);
const dialog = {};
let cameFrom = null;

/** Somebody typed or chose something since it opened. */
const typed = ref(false);

/** What was written goes with it, or nothing was. */
const isLight = () => props.lightly || !(typed.value || props.holds);

/** The ways out that nobody may have meant. */
async function goAway() {
    if (isLight() || await askToLeave(props.title)) emit('close');
}

/** A press beside it is more often a slip than a wish, so what is written is not even asked about. */
function pressedBeside() {
    if (isLight()) emit('close');
}

// One press closes one dialog. The one above is already gone when the next one hears of the same press.
function onKeydown(event) {
    if (!props.open || event.defaultPrevented || !isOnTop(dialog)) return;

    if (event.key === 'Escape') {
        event.preventDefault();
        goAway();
    } else if (panel.value) {
        keepTabInside(event, panel.value);
    }
}

/** What lies under an open dialog keeps its place, and a message stands clear of the foot of it (`ToastHost`). */
function holdThePage(isHeld) {
    document.body.style.overflow = isHeld ? 'hidden' : '';
    document.body.classList.toggle('is-under-a-dialog', isHeld);
}

// The keyboard goes into the dialog when it opens, so that nobody is left behind it, unless a field
// inside asked for it already. When it closes the keyboard is back where it was.
async function enter() {
    typed.value = false;
    cameFrom = placeOf(document.activeElement);
    standsOver(dialog);
    holdThePage(true);

    await nextTick();
    if (panel.value && !panel.value.contains(document.activeElement)) panel.value.focus();
}

function leave() {
    holdThePage(goesAway(dialog));
    leadBack(cameFrom);
    cameFrom = null;
}

watch(() => props.open, (isOpen) => (isOpen ? enter() : leave()));

onMounted(() => {
    document.addEventListener('keydown', onKeydown);
    if (props.open) enter();
});

onBeforeUnmount(() => {
    document.removeEventListener('keydown', onKeydown);
    leave();
});
</script>

<template>
    <Teleport to="body">
        <div v-if="open" class="overlay" :class="[`overlay--${place}`, { 'overlay--above': above }]" @click.self="pressedBeside">
            <div
                ref="panel"
                class="panel"
                :class="`panel--${size}`"
                role="dialog"
                aria-modal="true"
                :aria-label="title"
                tabindex="-1"
                @input="typed = true"
                @change="typed = true"
            >
                <span class="panel__grip" aria-hidden="true" />
                <header class="panel__head">
                    <h2 class="panel__title">{{ title }}</h2>
                    <button type="button" class="panel__close" :aria-label="t('app.close')" @click="goAway"><UiIcon name="close" /></button>
                </header>
                <div class="panel__body"><slot /></div>
                <footer v-if="$slots.footer" class="panel__footer"><slot name="footer" :go-away="goAway" /></footer>
            </div>
        </div>
    </Teleport>
</template>

<style scoped>
.overlay {
    position: fixed;
    inset: 0;
    z-index: 60;
    display: flex;
    align-items: flex-end;
    justify-content: center;
    background: var(--scrim);
    animation: come-to-light var(--time-quick) var(--exit);
}
.overlay--above { z-index: 70; }
.panel {
    --table-ground: var(--float);
    /* A window lies higher than a piece, so that the shape of what is awaited wants a step more to be seen on it. */
    --waiting: var(--line);
    --table-inset: var(--space-2);
    --control-ground: var(--up);
    width: 100%;
    max-height: 92dvh;
    overflow-y: auto;
    background: var(--float);
    border-radius: var(--corner-tile) var(--corner-tile) 0 0;
    box-shadow: inset 0 0 0 1px var(--lit-b, transparent), inset 0 1px 0 var(--lit-a, transparent), var(--e3);
    animation: rise var(--time-slow) var(--spring);
}
.panel:focus-visible { outline: none; }
/* What rises from the foot can be taken hold of. */
.panel__grip { display: block; inline-size: 40px; block-size: 5px; margin: var(--space-2) auto 0; border-radius: var(--corner-pill); background: var(--body); }
@media (min-width: 640px) {
    .panel__grip { display: none; }
    .overlay { align-items: center; padding: var(--space-5); }
    .panel { max-width: 580px; border-radius: var(--corner-tile); }
    .panel--sm { max-width: 440px; }
    .panel--lg { max-width: 880px; }
    .panel--xl { max-width: 1180px; }
    .overlay--side { align-items: stretch; justify-content: flex-end; padding: var(--space-3); }
    .overlay--side .panel { display: flex; flex-direction: column; max-height: none; animation-name: slide; }
    .overlay--side .panel__body { flex: 1 0 auto; }
}
@keyframes rise {
    from { transform: translateY(24px); opacity: 0; }
}
@keyframes slide {
    from { transform: translateX(calc(var(--from-side, 1) * 40px)); opacity: 0; }
}
html[dir='rtl'] .overlay--side { --from-side: -1; }
.panel__head {
    position: sticky;
    inset-block-start: 0;
    z-index: 2;
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: var(--space-3);
    padding: var(--space-4) var(--space-4) var(--space-2) var(--space-5);
    background: linear-gradient(var(--float) 72%, transparent);
}
html[dir='rtl'] .panel__head { padding: var(--space-4) var(--space-5) var(--space-2) var(--space-4); }
.panel__title { margin: 0; font-size: var(--type-4); font-weight: var(--weight-figure); line-height: var(--leading-head); overflow-wrap: anywhere; }
.panel__close {
    flex: none;
    display: grid;
    place-items: center;
    width: 42px;
    height: 42px;
    border: 0;
    border-radius: var(--corner-pill);
    background: var(--control);
    color: var(--text);
    cursor: pointer;
    transition: background-color var(--time-quick) var(--spring);
}
.panel__close:hover { background: var(--bone); color: var(--on-bone); }
.panel__close:focus-visible { border-radius: var(--corner-pill); }
.panel__body { padding: var(--space-3) var(--space-5) var(--space-4); }
.panel__footer {
    position: sticky;
    inset-block-end: 0;
    z-index: 2;
    display: flex;
    flex-wrap: wrap;
    align-items: center;
    justify-content: flex-end;
    gap: var(--space-2);
    padding: var(--space-5) var(--space-5) max(var(--space-5), env(safe-area-inset-bottom));
    background: linear-gradient(transparent, var(--float) var(--space-4));
}
/* A question that asks for nothing to be filled in is its name, what follows and the two ways out. */
.panel__body:has(> form:empty:only-child) { display: none; }
.panel__body:has(> form:empty:only-child) + .panel__footer { padding-block-start: 0; }
</style>
