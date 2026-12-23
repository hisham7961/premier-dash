<script setup>
import { onMounted, onBeforeUnmount, ref, watch, nextTick } from 'vue';
import { goesAway, isOnTop, keepTabInside, standsOver } from '../lib/openDialogs.js';
import { useI18n } from '../i18n/index.js';

const props = defineProps({
    open: { type: Boolean, default: false },
    title: { type: String, required: true },
    size: { type: String, default: 'md' }, // sm | md | lg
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

/** The ways out that nobody may have meant, or that take what was written with them. */
function mayGo() {
    return props.lightly || !(typed.value || props.holds) || window.confirm(t('legal.letter.write.leave'));
}

function goAway() {
    if (mayGo()) emit('close');
}

/** A press beside it is more often a slip than a wish, so what is written is not even asked about. */
function pressedBeside() {
    if (props.lightly || !(typed.value || props.holds)) emit('close');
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

// The keyboard goes into the dialog when it opens, so that nobody is left behind it, unless a field
// inside asked for it already. When it closes the keyboard is back where it was.
async function enter() {
    typed.value = false;
    cameFrom = document.activeElement;
    standsOver(dialog);
    document.body.style.overflow = 'hidden';

    await nextTick();
    if (panel.value && !panel.value.contains(document.activeElement)) panel.value.focus();
}

function leave() {
    document.body.style.overflow = goesAway(dialog) ? 'hidden' : '';
    if (cameFrom?.isConnected) cameFrom.focus();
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
        <div v-if="open" class="overlay" :class="{ 'overlay--above': above }" @click.self="pressedBeside">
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
                <header class="panel__head">
                    <h2 class="t-h3 panel__title">{{ title }}</h2>
                    <button type="button" class="panel__close" :aria-label="t('app.close')" @click="goAway">&times;</button>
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
    background: var(--scrim);
    display: flex;
    align-items: flex-end;
    justify-content: center;
    z-index: 60;
    padding: 0;
}
.overlay--above { z-index: 70; }
@media (min-width: 640px) {
    .overlay {
        align-items: center;
        padding: 24px;
    }
}
.panel {
    background: var(--surface);
    width: 100%;
    max-height: 92vh;
    overflow-y: auto;
    border-radius: var(--radius-2xl) var(--radius-2xl) 0 0;
    box-shadow: var(--e3);
    animation: rise var(--motion-settle) var(--enter);
}
@media (min-width: 640px) {
    .panel {
        border-radius: var(--radius-xl);
        max-width: 560px;
    }
    .panel--sm { max-width: 420px; }
    .panel--lg { max-width: 860px; }
}
@keyframes rise {
    from { transform: translateY(16px); opacity: 0; }
    to { transform: translateY(0); opacity: 1; }
}
.panel__head {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 12px;
    padding: 18px 20px 12px;
    border-bottom: 1px solid var(--border);
    position: sticky;
    inset-block-start: 0;
    background: var(--surface);
}
.panel__title { margin: 0; }
.panel__close {
    border: 0;
    background: transparent;
    font-size: 26px;
    line-height: 1;
    color: var(--text-muted);
    cursor: pointer;
    width: 32px;
    height: 32px;
    border-radius: var(--radius-sm);
}
.panel__close:hover { background: var(--surface-sunken); color: var(--text); }
.panel__body { padding: 20px; }
.panel__footer {
    display: flex;
    justify-content: flex-end;
    gap: 8px;
    padding: 14px 20px;
    border-top: 1px solid var(--border);
    background: var(--surface-sunken);
    position: sticky;
    inset-block-end: 0;
}
</style>
