<script setup>
/*
 * What is said in passing: it was done, and for a while it can be undone. It goes by itself, and stays for whoever points at it
 * or has the keyboard in it.
 */
import { useUiStore } from '../stores/ui.js';
import { useI18n } from '../i18n/index.js';
import UiIcon from './UiIcon.vue';

const ui = useUiStore();
const { t } = useI18n();
/** A shape beside the colour: nothing is said by colour alone. */
const MARKS = { success: 'done', warning: 'watch', danger: 'alert' };
</script>

<template>
    <TransitionGroup tag="div" name="toast" class="toasts" aria-live="polite" aria-atomic="false">
        <div
            v-for="toast in ui.toasts" :key="toast.id" class="toast ink" :class="`toast--${toast.tone}`"
            @pointerenter="ui.holdToast(toast.id)" @pointerleave="ui.releaseToast(toast.id)" @focusin="ui.holdToast(toast.id)" @focusout="ui.releaseToast(toast.id)"
        >
            <span v-if="MARKS[toast.tone]" class="toast__mark"><UiIcon :name="MARKS[toast.tone]" :size="17" /></span>
            <span class="toast__text">{{ toast.message }}</span>
            <button v-if="toast.act" type="button" class="toast__act" @click="toast.act.run(); ui.dismissToast(toast.id)">{{ toast.act.label }}</button>
            <button type="button" class="toast__close" :aria-label="t('app.close')" @click="ui.dismissToast(toast.id)">
                <UiIcon name="close" :size="16" />
            </button>
        </div>
    </TransitionGroup>
</template>

<style scoped>
.toasts {
    position: fixed;
    inset-block-end: var(--space-5);
    inset-inline: 0;
    display: flex;
    flex-direction: column;
    align-items: center;
    gap: var(--space-2);
    z-index: 80;
    pointer-events: none;
}
/* A black stone in either theme, so that it is never taken for a part of the page. */
.toast {
    pointer-events: auto;
    display: flex;
    align-items: center;
    gap: var(--space-3);
    min-height: 52px;
    max-width: min(560px, calc(100vw - var(--space-6)));
    padding: var(--space-2) var(--space-2) var(--space-2) var(--space-4);
    border-radius: var(--corner-tile);
    background: var(--float);
    color: var(--text);
    box-shadow: inset 0 0 0 1px var(--lit-b), inset 0 1px 0 var(--lit-a), var(--e3);
}
html[dir='rtl'] .toast { padding: var(--space-2) var(--space-4) var(--space-2) var(--space-2); }
/* Over an open sheet it stands at the top of a phone, so that it covers no button at the foot of the sheet. */
@media (max-width: 640px) {
    body:has([aria-modal='true']) .toasts { inset-block: var(--space-4) auto; }
}
.toast__mark { flex: none; display: grid; place-items: center; inline-size: 28px; block-size: 28px; margin-inline-start: calc(-1 * var(--space-2)); border-radius: var(--corner-pill); background: var(--sign); color: var(--on-signal); }
.toast--success { --sign: var(--good); }
.toast--warning { --sign: var(--watch); }
.toast--danger { --sign: var(--critical); }
.toast__text { flex: 1; font-size: var(--type-1); line-height: var(--leading-body); }
.toast__act { flex: none; min-block-size: 36px; padding-inline: var(--space-4); border: 0; border-radius: var(--corner-pill); background: var(--bone); color: var(--on-bone); font: inherit; font-size: var(--type-1); font-weight: var(--weight-name); cursor: pointer; }
.toast__close { flex: none; display: grid; place-items: center; inline-size: 36px; block-size: 36px; border: 0; border-radius: var(--corner-pill); background: transparent; color: var(--text-2); cursor: pointer; }
.toast__close:hover { background: var(--control); color: var(--text); }
.toast :focus-visible { outline: 2px solid var(--text); outline-offset: 2px; border-radius: var(--corner-pill); }
.toast-enter-active { transition: transform var(--time-slow) var(--spring), opacity var(--time-quick) var(--spring); }
.toast-leave-active { transition: opacity var(--time-quick) var(--exit); }
.toast-move { transition: transform var(--time-base) var(--spring); }
.toast-enter-from { transform: translateY(20px); opacity: 0; }
.toast-leave-to { opacity: 0; }
</style>
